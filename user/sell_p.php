<?php
// ---------------------------------------------------------
// SERVER-SIDE LOGIC
// ---------------------------------------------------------
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- PHPMailer Configuration ---
// Ensure these files exist in your directory or update the path
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';
require 'PHPMailer/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function logError($error) {
    error_log(date('Y-m-d H:i:s') . " - SellPage Error: $error\n");
}

function getImageMimeType($tmpName) {
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $tmpName);
    finfo_close($finfo);
    return $mime;
}

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Database Connection
require_once 'db.php'; 
// Ensure $conn exists (MySQLi)
if (!isset($conn)) {
    die("Database connection variable \$conn not found in db.php");
}

// -------------------------
// AJAX HANDLERS
// -------------------------

// 1. Get Colors
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['get_colors'])) {
    header('Content-Type: application/json');
    $variant_id = (int)$_POST['variant_id'];
    // Schema: colors joined with variant_colors
    $sql = "SELECT c.color_id, c.color_name 
            FROM colors c 
            JOIN variant_colors vc ON c.color_id = vc.color_id 
            WHERE vc.variant_id = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("i", $variant_id); 
        $stmt->execute();
        echo json_encode(['colors' => $stmt->get_result()->fetch_all(MYSQLI_ASSOC)]);
        $stmt->close();
    } else { 
        echo json_encode(['error' => $conn->error]); 
    }
    exit;
}

// 2. Calculate Price
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['get_price_estimate'])) {
    header('Content-Type: application/json');
    $variant_id = (int)$_POST['variant_id'];
    $conditions = json_decode($_POST['conditions'] ?? '[]', true);

    try {
        $min_p = 0; $max_p = 0;
        
        // Base Price from 'Good' condition
        $stmt = $conn->prepare("SELECT min_price_adjust, max_price_adjust FROM phone_prices WHERE variant_id = ? AND condition_type = 'device_condition' AND condition_value = 'Good'");
        $stmt->bind_param("i", $variant_id); 
        $stmt->execute();
        $base = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($base) { 
            $min_p = floatval($base['min_price_adjust']); 
            $max_p = floatval($base['max_price_adjust']); 
        } else { 
            // Fallback base price if not set in DB
            $min_p = 10000; 
            $max_p = 12000; 
        }

        // Calculation Multipliers (Fallback logic)
        $multipliers = [
            'device_condition' => ['Fair'=>0.75, 'Poor'=>0.4], 
            'screen_condition' => ['Cracked'=>0.6, 'Broken'=>0.3], 
            'has_charger_box' => ['No'=>0.9], 
            'body_condition' => ['Major Scratches' => 0.8], 
            'battery_condition' => ['Poor' => 0.7], 
            'camera_condition' => ['Not Working' => 0.6]
        ];

        foreach ($conditions as $type => $val) {
            // Check DB for specific adjustment
            $stmt = $conn->prepare("SELECT min_price_adjust, max_price_adjust FROM phone_prices WHERE variant_id = ? AND condition_type = ? AND condition_value = ?");
            $stmt->bind_param("iss", $variant_id, $type, $val); 
            $stmt->execute();
            $adj = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($adj && floatval($adj['max_price_adjust']) > 0) { 
                // If DB has specific price, use it (logic: usually lowest price found wins in valuation)
                $min_p = min($min_p, floatval($adj['min_price_adjust'])); 
                $max_p = min($max_p, floatval($adj['max_price_adjust'])); 
            } else { 
                // Apply multiplier if no specific DB override
                if (isset($multipliers[$type][$val])) { 
                    $min_p *= $multipliers[$type][$val]; 
                    $max_p *= $multipliers[$type][$val]; 
                } 
            }
        }
        
        $display_max = round($max_p * 1.05); 
        $display_min = round($min_p * 0.95);
        if($display_max < 500) $display_max = 500; // Minimum floor price
        
        echo json_encode(['min' => $display_min, 'max' => $display_max, 'success' => true]);
    } catch (Exception $e) { 
        echo json_encode(['min' => 0, 'max' => 0, 'success' => false, 'error' => $e->getMessage()]); 
    }
    exit;
}

// 3. Get Addresses
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['get_addresses'])) {
    header('Content-Type: application/json');
    $stmt = $conn->prepare("SELECT add_id, add1, area, pincode FROM address WHERE user_id = ? ORDER BY add_id DESC");
    $stmt->bind_param("i", $user_id); 
    $stmt->execute();
    echo json_encode(['addresses' => $stmt->get_result()->fetch_all(MYSQLI_ASSOC)]);
    exit;
}

// 4. Final Submit & Email
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_final_order'])) {
    header('Content-Type: application/json');

    $vid = $_POST['variant_id']; 
    $cid = $_POST['color_id']; 
    $aid = $_POST['address_id'];
    $cond = isset($_POST['conditions']) ? json_decode($_POST['conditions'], true) : [];
    $reason = $_POST['reason_for_selling'] ?? '';
    $price = $_POST['final_price'] ?? 0; 

    // Defaults mapping to Enum values
    $device_cond = $cond['device_condition'] ?? 'Good';
    $screen_cond = $cond['screen_condition'] ?? 'Intact';
    $speaker_cond = $cond['speaker_condition'] ?? 'Working';
    $body_cond = $cond['body_condition'] ?? 'No Scratches';
    $battery_cond = $cond['battery_condition'] ?? 'Good';
    $camera_cond = $cond['camera_condition'] ?? 'Working';
    $button_cond = $cond['button_condition'] ?? 'All Working';
    $hasBox = (isset($cond['has_charger_box']) && $cond['has_charger_box'] == 'Yes') ? 1 : 0;
    $bat_life = $cond['battery_life'] ?? 'Above 80%';
    
    $conn->begin_transaction();

    try {
        // Insert into sell_requests
        $sql = "INSERT INTO sell_requests (user_id, variant_id, color_id, device_condition, screen_condition, speaker_condition, body_condition, battery_condition, camera_condition, button_condition, has_charger_box, battery_life, reason_for_selling, best_price, address_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
        $stmt = $conn->prepare($sql);
        
        // Fixed type string: 15 variables -> iiisssssssissdi (d for decimal price)
        $stmt->bind_param("iiisssssssissdi", $user_id, $vid, $cid, $device_cond, $screen_cond, $speaker_cond, $body_cond, $battery_cond, $camera_cond, $button_cond, $hasBox, $bat_life, $reason, $price, $aid);
        
        if (!$stmt->execute()) {
            throw new Exception("Execute failed: " . $stmt->error);
        }
        $reqId = $stmt->insert_id;
        $stmt->close();

        // Handle Images
        $imgSql = "INSERT INTO sell_request_images (request_id, image_type, image_name, image_data) VALUES (?,?,?,?)";
        $imgStmt = $conn->prepare($imgSql);
        $front_img_content = null; 
        $back_img_content = null; 
        $front_mime = null; 
        $back_mime = null;

        if(isset($_FILES['front_image']) && $_FILES['front_image']['error'] === UPLOAD_ERR_OK) {
            $tmp = $_FILES['front_image']['tmp_name'];
            $front_img_content = fread(fopen($tmp, 'rb'), filesize($tmp));
            $front_mime = getImageMimeType($tmp);
            $name = basename($_FILES['front_image']['name']);
            $type = 'front';
            // Send binary data in chunks using send_long_data if large, but for standard phones simple bind works usually for < 4MB
            $imgStmt->bind_param("isss", $reqId, $type, $name, $front_img_content);
            $imgStmt->execute();
        }
        if(isset($_FILES['back_image']) && $_FILES['back_image']['error'] === UPLOAD_ERR_OK) {
            $tmp = $_FILES['back_image']['tmp_name'];
            $back_img_content = fread(fopen($tmp, 'rb'), filesize($tmp));
            $back_mime = getImageMimeType($tmp);
            $name = basename($_FILES['back_image']['name']);
            $type = 'back';
            $imgStmt->bind_param("isss", $reqId, $type, $name, $back_img_content);
            $imgStmt->execute();
        }
        $imgStmt->close();

        // Fetch Data for Email
        $uStmt = $conn->prepare("SELECT u_name, email FROM user WHERE user_id = ?");
        $uStmt->bind_param("i", $user_id); $uStmt->execute();
        $user = $uStmt->get_result()->fetch_assoc();
        $uStmt->close();

        $dStmt = $conn->prepare("SELECT b.brand_name, s.series_name, m.model_name, mv.ram, mv.rom, c.color_name FROM model_variants mv JOIN models m ON mv.model_id = m.model_id JOIN series s ON m.series_id = s.series_id JOIN brands b ON s.brand_id = b.brand_id JOIN colors c ON c.color_id = ? WHERE mv.variant_id = ?");
        $dStmt->bind_param("ii", $cid, $vid); $dStmt->execute();
        $device = $dStmt->get_result()->fetch_assoc();
        $dStmt->close();

        $fullDeviceName = $device['brand_name'] . ' ' . $device['series_name'] . ' ' . $device['model_name'] . ' (' . $device['ram'] . 'GB/' . $device['rom'] . 'GB)';

        $aStmt = $conn->prepare("SELECT add1, area, pincode FROM address WHERE add_id = ?");
        $aStmt->bind_param("i", $aid); $aStmt->execute();
        $addr = $aStmt->get_result()->fetch_assoc();
        $aStmt->close();

        $conn->commit(); 

        // --- EMAIL SENDING ---
        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = 'smtp.gmail.com';
            $mail->SMTPAuth = true;
            $mail->Username = 'panchasarapoojan2004@gmail.com';
            $mail->Password = 'dgek oxte mogm lmob'; // Ideally move this to config
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            $mail->Port = 465;

            $mail->setFrom('panchasarapoojan2004@gmail.com', 'GadgetGo');
            $mail->addAddress($user['email'], $user['u_name']);
            $mail->isHTML(true);
            $mail->Subject = "Sell Request #{$reqId} Submitted - GadgetGo";

            $fid = 'front_img'; $bid = 'back_img';
            if($front_img_content) $mail->addStringEmbeddedImage($front_img_content, $fid, 'front.jpg', 'base64', $front_mime);
            if($back_img_content) $mail->addStringEmbeddedImage($back_img_content, $bid, 'back.jpg', 'base64', $back_mime);

            $condHtml = '<ul style="padding-left: 0; color: #4b5563; font-size: 13px; list-style-type: none; margin: 0;">';
            foreach($cond as $k => $v) { 
                $niceKey = ucwords(str_replace(['_condition', '_'], [' ', ' '], $k)); 
                $condHtml .= "<li style='margin-bottom: 6px; border-bottom: 1px dashed #e5e7eb; padding-bottom: 4px; display: flex; justify-content: space-between;'><span style='color: #64748b;'>$niceKey</span><span style='font-weight: 600; color: #1f2937;'>$v</span></li>"; 
            }
            $condHtml .= '</ul>';

            $html = "
            <!DOCTYPE html>
            <html lang='en'>
            <head>
                <style>
                    body { font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; background-color: #f1f5f9; margin:0; padding: 20px; color: #1f2937; }
                    .container { max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; border: 1px solid #e2e8f0; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
                    .header { background: #ffffff; padding: 25px 30px; text-align: center; border-bottom: 1px solid #f1f5f9; }
                    .brand-logo { color: #2563eb; font-weight: 900; font-size: 26px; text-decoration: none; letter-spacing: -0.5px; }
                    .content { padding: 30px 25px; }
                    .price-card { background: #eff6ff; border: 1px dashed #3b82f6; border-radius: 8px; padding: 20px; text-align: center; margin-bottom: 15px; }
                    .price-amount { font-size: 32px; font-weight: 800; color: #1e3a8a; }
                    .req-id { display: inline-block; background: #f8fafc; color: #64748b; font-size: 11px; font-weight: 600; padding: 4px 12px; border-radius: 20px; border: 1px solid #e2e8f0; }
                    .section-head { font-size: 12px; font-weight: 700; color: #9ca3af; text-transform: uppercase; margin-bottom: 8px; letter-spacing: 0.5px; }
                    .info-card { background: #f9fafb; border: 1px solid #f3f4f6; border-radius: 8px; padding: 15px; margin-bottom: 20px; }
                    .info-row { font-size: 13px; margin-bottom: 6px; display: block; color: #4b5563; }
                    .footer { background: #f9fafb; text-align: center; padding: 20px; font-size: 11px; color: #9ca3af; border-top: 1px solid #f3f4f6; }
                </style>
            </head>
            <body>
                <div class='container'>
                    <div class='header'><span class='brand-logo'>GadgetGo</span></div>
                    <div class='content'>
                        <div style='text-align:center; margin-bottom: 8px; font-size: 18px; font-weight: 700;'>Sell Request Submitted</div>
                        <p style='text-align:center; font-size: 14px; color: #64748b; margin-bottom: 25px;'>Hi <strong>{$user['u_name']}</strong>, your request is locked in.</p>
                        
                        <div class='price-card'>
                            <span style='color: #2563eb; font-size: 11px; font-weight: 700; text-transform: uppercase;'>Get Up To</span><br>
                            <span class='price-amount'>&#8377;" . number_format($price) . "</span>
                        </div>
                        
                        <div style='text-align:center; margin-bottom: 30px;'><span class='req-id'>Request ID: #{$reqId}</span></div>

                        <div class='section-head'>Device Details</div>
                        <div class='info-card'>
                            <div class='info-row'><strong>Device:</strong> {$fullDeviceName}</div>
                            <div class='info-row'><strong>Address:</strong> {$addr['add1']}, {$addr['area']} - {$addr['pincode']}</div>
                        </div>
                        
                        <div class='section-head'>Condition Report</div>
                        <div class='info-card'>{$condHtml}</div>
                    </div>
                    <div class='footer'>&copy; " . date('Y') . " GadgetGo. All rights reserved.</div>
                </div>
            </body>
            </html>";

            $mail->Body = $html;
            $mail->send();
        } catch (Exception $e) { logError("Mail Error: " . $mail->ErrorInfo); }

        echo json_encode(['success' => true, 'request_id' => $reqId, 'address' => $addr, 'full_device_name' => $fullDeviceName]);

    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['error' => "Processing failed: " . $e->getMessage()]);
    }
    exit;
}

// -------------------------
// Initial Data Load
// -------------------------
$brands = $conn->query("SELECT brand_id, brand_name FROM brands")->fetch_all(MYSQLI_ASSOC);
$series = $conn->query("SELECT series_id, brand_id, series_name FROM series")->fetch_all(MYSQLI_ASSOC);
$models = $conn->query("SELECT model_id, series_id, model_name FROM models")->fetch_all(MYSQLI_ASSOC);
$variants = $conn->query("SELECT variant_id, model_id, ram, rom FROM model_variants")->fetch_all(MYSQLI_ASSOC);

$stmt = $conn->prepare("SELECT add_id, add1, area, pincode FROM address WHERE user_id = ? ORDER BY add_id DESC");
$stmt->bind_param("i", $user_id); 
$stmt->execute();
$addresses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Mapping for brand logos fallback
$brand_images_fallback = [
    'Apple' => 'https://s3ng.cashify.in/cashify/brand/img/xhdpi/2e7cdc22-5a5f.jpg?w=200',
    'Google' => 'https://s3ng.cashify.in/cashify/brand/img/xhdpi/dacc50a2-77a9.jpg?w=200',
    'Mi' => 'https://s3ng.cashify.in/cashify/brand/img/xhdpi/cb96df6e-080f.jpg?w=200',
    'Motorola' => 'https://s3ng.cashify.in/cashify/brand/img/xhdpi/1dcd7fda-0141.jpg?w=200',
    'Nokia' => 'https://s3ng.cashify.in/cashify/brand/img/xhdpi/fef4e5ae-6507.jpg?w=200',
    'Nothing' => 'https://s3ng.cashify.in/cashify/brand/img/xhdpi/06bc74db-4d38.jpg?w=200',
    'OnePlus' => 'https://s3ng.cashify.in/cashify/brand/img/xhdpi/dfb6c340-010f.jpg?w=200',
    'Oppo' => 'https://s3ng.cashify.in/cashify/brand/img/xhdpi/ac5c9a7b-76b5.jpg?w=200',
    'Poco' => 'https://s3ng.cashify.in/cashify/brand/img/xhdpi/3e072dc2-6d7b.jpg?w=200',
    'Realme' => 'https://s3ng.cashify.in/cashify/brand/img/xhdpi/0124cc45-3a6c.jpg?w=200',
    'Samsung' => 'https://s3ng.cashify.in/cashify/brand/img/xhdpi/406a512d-e8dd.jpg?w=200',
    'Sony' => 'sony.png',
    'Vivo' => 'https://s3ng.cashify.in/cashify/brand/img/xhdpi/20922c34-8afc.jpg?w=200',
    'Xiaomi' => 'https://s3ng.cashify.in/cashify/brand/img/xhdpi/cb96df6e-080f.jpg?w=200'
];

$condition_types = [
    'device_condition' => ['Good' => ['icon'=>'fas fa-check-circle','color'=>'text-emerald-500','desc'=>'Minimal wear'], 'Fair' => ['icon'=>'fas fa-exclamation-circle','color'=>'text-amber-500','desc'=>'Moderate wear'], 'Poor' => ['icon'=>'fas fa-times-circle','color'=>'text-red-500','desc'=>'Heavy wear']],
    'screen_condition' => ['Intact' => ['icon'=>'fas fa-mobile-alt','color'=>'text-emerald-500','desc'=>'No cracks'], 'Cracked' => ['icon'=>'fas fa-bolt','color'=>'text-amber-500','desc'=>'Glass cracked'], 'Broken' => ['icon'=>'fas fa-ban','color'=>'text-red-500','desc'=>'Display issues']],
    'speaker_condition' => ['Working' => ['icon'=>'fas fa-volume-up','color'=>'text-emerald-500','desc'=>'Clear sound'], 'Not Working' => ['icon'=>'fas fa-volume-mute','color'=>'text-red-500','desc'=>'No sound']],
    'body_condition' => ['No Scratches' => ['icon'=>'fas fa-shield-alt','color'=>'text-emerald-500','desc'=>'Clean body'], 'Minor Scratches' => ['icon'=>'fas fa-eraser','color'=>'text-amber-500','desc'=>'Light marks'], 'Major Scratches' => ['icon'=>'fas fa-tools','color'=>'text-red-500','desc'=>'Dents/Damage']],
    'battery_condition' => ['Good' => ['icon'=>'fas fa-battery-full','color'=>'text-emerald-500','desc'=>'Normal drain'], 'Fair' => ['icon'=>'fas fa-battery-half','color'=>'text-amber-500','desc'=>'Fast drain'], 'Poor' => ['icon'=>'fas fa-battery-empty','color'=>'text-red-500','desc'=>'Service needed']],
    'camera_condition' => ['Working' => ['icon'=>'fas fa-camera','color'=>'text-emerald-500','desc'=>'Clear photos'], 'Not Working' => ['icon'=>'fas fa-video-slash','color'=>'text-red-500','desc'=>'Blurry/Broken']],
    'button_condition' => ['All Working' => ['icon'=>'fas fa-toggle-on','color'=>'text-emerald-500','desc'=>'Responsive'], 'Some Not Working' => ['icon'=>'fas fa-toggle-off','color'=>'text-red-500','desc'=>'Hard to press']],
    'has_charger_box' => ['Yes' => ['icon'=>'fas fa-box-open','color'=>'text-emerald-500','desc'=>'Original Box'], 'No' => ['icon'=>'fas fa-times','color'=>'text-slate-400','desc'=>'Phone Only']],
    'battery_life' => ['Above 80%' => ['icon'=>'fas fa-battery-full','color'=>'text-emerald-500','desc'=>'Healthy'], '50-80%' => ['icon'=>'fas fa-battery-quarter','color'=>'text-amber-500','desc'=>'Average'], 'Below 50%' => ['icon'=>'fas fa-battery-empty','color'=>'text-red-500','desc'=>'Degraded']]
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sell Your Phone | GadgetGo</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f8fafc; }
        .fade-in { animation: fadeIn 0.4s ease-out forwards; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        
        .card-select { transition: all 0.2s ease-in-out; border: 1px solid #e2e8f0; }
        .card-select:hover { transform: translateY(-3px); box-shadow: 0 8px 15px -3px rgba(0, 0, 0, 0.05); border-color: #3b82f6; }
        .card-select.selected { border-color: #2563eb; background-color: #eff6ff; box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.2); }
        .card-select.selected .check-mark { opacity: 1; transform: scale(1); }
        .check-mark { transform: scale(0.5); transition: all 0.2s ease-out; }
        
        .img-fit { object-fit: contain; width: 100%; height: 100%; }
        .modal-overlay { background-color: rgba(15, 23, 42, 0.9); backdrop-filter: blur(4px); }
        
        .checkmark-circle { width: 80px; height: 80px; position: relative; display: inline-block; vertical-align: top; }
        .checkmark-circle .background { width: 80px; height: 80px; border-radius: 50%; background: #10b981; position: absolute; }
        .checkmark-circle .checkmark.draw:after { animation-delay: 100ms; animation-duration: 1s; animation-timing-function: ease; animation-name: checkmark; transform: scaleX(-1) rotate(135deg); }
        .checkmark-circle .checkmark:after { opacity: 1; height: 40px; width: 20px; transform-origin: left top; border-right: 4px solid white; border-top: 4px solid white; content: ''; left: 22px; top: 40px; position: absolute; }
        @keyframes checkmark { 0% { height: 0; width: 0; opacity: 1; } 20% { height: 0; width: 20px; opacity: 1; } 40% { height: 40px; width: 20px; opacity: 1; } 100% { height: 40px; width: 20px; opacity: 1; } }
        
        .modal-scroll { max-height: 70vh; overflow-y: auto; scrollbar-width: thin; }

        .sidebar-step { transition: all 0.3s ease; }
        .sidebar-step.active .step-icon { background-color: #2563eb; border-color: #2563eb; color: white; transform: scale(1.1); box-shadow: 0 0 10px rgba(37, 99, 235, 0.3); }
        .sidebar-step.active .step-text { color: #2563eb; font-weight: 700; transform: translateX(5px); }
        .sidebar-step.completed .step-icon { background-color: #10b981; border-color: #10b981; color: white; }
        .sidebar-step.completed .step-text { color: #10b981; }
        
        #mobileProgressFill { transition: width 0.5s cubic-bezier(0.4, 0, 0.2, 1); }
    </style>
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen flex flex-col">

    <!-- Using profile_header.php as requested -->
    <?php include 'profile_header.php'; ?>

    <main class="flex-grow container mx-auto px-4 py-8 max-w-7xl">
        
        <!-- Intro Section -->
        <div id="introPage" class="fade-in max-w-4xl mx-auto py-12">
            <div class="text-center mb-16">
                <h1 class="text-4xl md:text-5xl font-extrabold text-slate-900 mb-6 leading-tight">Turn Your Old Device into <span class="text-blue-600">Instant Cash</span></h1>
                <p class="text-lg text-slate-500 max-w-2xl mx-auto">Get the best price for your smartphone in 3 simple steps. Safe, secure, and instant.</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-8 mb-16">
                <div class="bg-white p-8 rounded-2xl shadow-sm border border-slate-100 text-center hover:shadow-lg transition-shadow">
                    <div class="w-16 h-16 bg-blue-50 rounded-full flex items-center justify-center mx-auto mb-6 text-blue-600 text-2xl animate-bounce"><i class="fas fa-calculator"></i></div>
                    <h3 class="text-xl font-bold text-slate-800 mb-2">Check Price</h3>
                    <p class="text-slate-500 text-sm">Select your device and answer a few questions to get an instant quote.</p>
                </div>
                <div class="bg-white p-8 rounded-2xl shadow-sm border border-slate-100 text-center hover:shadow-lg transition-shadow">
                    <div class="w-16 h-16 bg-blue-50 rounded-full flex items-center justify-center mx-auto mb-6 text-blue-600 text-2xl animate-bounce" style="animation-delay: 0.1s"><i class="fas fa-calendar-check"></i></div>
                    <h3 class="text-xl font-bold text-slate-800 mb-2">Schedule Pickup</h3>
                    <p class="text-slate-500 text-sm">Book a free pickup from your home or office at your convenience.</p>
                </div>
                <div class="bg-white p-8 rounded-2xl shadow-sm border border-slate-100 text-center hover:shadow-lg transition-shadow">
                    <div class="w-16 h-16 bg-blue-50 rounded-full flex items-center justify-center mx-auto mb-6 text-blue-600 text-2xl animate-bounce" style="animation-delay: 0.2s"><i class="fas fa-wallet"></i></div>
                    <h3 class="text-xl font-bold text-slate-800 mb-2">Get Paid</h3>
                    <p class="text-slate-500 text-sm">Receive instant cash or bank transfer at the time of pickup.</p>
                </div>
            </div>

            <div class="text-center">
                <button onclick="startSelling()" class="bg-blue-600 hover:bg-blue-700 text-white font-bold text-lg px-12 py-4 rounded-full shadow-xl transition-transform hover:scale-105 flex items-center justify-center mx-auto gap-3">
                    Start Selling <i class="fas fa-arrow-right"></i>
                </button>
                <p class="mt-4 text-xs text-slate-400">By starting, you agree to our Terms of Service</p>
            </div>
        </div>

        <!-- Wizard Section -->
        <div id="wizardSection" class="hidden">
            <div id="mainHeader" class="text-center mb-8 fade-in">
                <h1 class="text-3xl font-bold text-slate-900">Sell Your Device</h1>
                <p class="text-slate-500 mt-2">Get accurate valuation in 3 steps</p>
                
                <div class="block md:hidden mt-6 px-4">
                    <div class="w-full bg-slate-200 h-2 rounded-full overflow-hidden">
                        <div id="mobileProgressFill" class="bg-blue-600 h-full rounded-full w-[14%]"></div>
                    </div>
                    <div class="flex justify-between text-[10px] text-slate-400 mt-1 uppercase font-bold tracking-wider">
                        <span>Brand</span>
                        <span>Details</span>
                        <span>Done</span>
                    </div>
                </div>
            </div>

            <div id="wizardContainer" class="flex flex-col md:flex-row gap-8 fade-in">
                <div class="hidden md:block w-72 shrink-0">
                    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-6 sticky top-24">
                        <h3 class="font-bold text-slate-800 mb-6 text-lg">Your Progress</h3>
                        <div class="space-y-0 relative">
                            <div class="absolute left-4 top-0 bottom-0 w-0.5 bg-slate-100 -z-10"></div>
                            <?php 
                            $steps = ['Brand', 'Series', 'Model', 'Variant', 'Color', 'Condition', 'Details'];
                            foreach($steps as $idx => $label): $num = $idx + 1; 
                            ?>
                            <div class="flex items-center gap-4 py-3 sidebar-step" id="step-<?php echo $num; ?>">
                                <div class="step-icon w-8 h-8 rounded-full border-2 border-slate-200 bg-white flex items-center justify-center font-bold text-sm text-slate-400 transition-all z-10">
                                    <?php echo $num; ?>
                                </div>
                                <span class="step-text font-medium text-sm text-slate-400 transition-all"><?php echo $label; ?></span>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="flex-grow">
                    <div class="bg-white rounded-2xl shadow-lg border border-slate-100 p-6 md:p-10 min-h-[600px] relative">
                        <form id="sellForm" enctype="multipart/form-data">
                            
                            <!-- Step 1: Brand -->
                            <div class="step-content fade-in" data-step="1">
                                <h2 class="text-2xl font-bold text-slate-800 mb-6 pb-4 border-b">Select Brand</h2>
                                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-5">
                                    <?php foreach ($brands as $b): 
                                        $img = isset($brand_images_fallback[$b['brand_name']]) ? $brand_images_fallback[$b['brand_name']] : 'https://via.placeholder.com/150';
                                    ?>
                                        <div onclick="selectBrand(this, '<?php echo $b['brand_id']; ?>', '<?php echo $b['brand_name']; ?>', '<?php echo $img; ?>')" 
                                             class="card-select bg-white p-4 rounded-2xl cursor-pointer flex flex-col items-center justify-center h-44 relative group">
                                            <div class="check-mark absolute top-3 right-3 opacity-0 text-blue-600"><i class="fas fa-check-circle text-xl"></i></div>
                                            <div class="h-20 w-full flex items-center justify-center mb-3">
                                                <img src="<?php echo $img; ?>" class="img-fit group-hover:scale-110 transition-transform">
                                            </div>
                                            <span class="font-semibold text-slate-700 text-sm"><?php echo $b['brand_name']; ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <!-- Steps 2-5 filled via JS -->
                            <div class="step-content hidden fade-in" data-step="2"><div class="flex justify-between items-center mb-6 pb-4 border-b"><h2 class="text-2xl font-bold text-slate-800" id="headerSeries">Select Series</h2><button type="button" onclick="prevStep()" class="text-slate-500 hover:text-blue-600 font-medium"><i class="fas fa-arrow-left mr-1"></i> Back</button></div><div id="seriesGrid" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-5"></div></div>
                            <div class="step-content hidden fade-in" data-step="3"><div class="flex justify-between items-center mb-6 pb-4 border-b"><h2 class="text-2xl font-bold text-slate-800" id="headerModel">Select Model</h2><button type="button" onclick="prevStep()" class="text-slate-500 hover:text-blue-600 font-medium"><i class="fas fa-arrow-left mr-1"></i> Back</button></div><div id="modelGrid" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-5"></div></div>
                            <div class="step-content hidden fade-in" data-step="4"><div class="flex justify-between items-center mb-6 pb-4 border-b"><h2 class="text-2xl font-bold text-slate-800" id="headerVariant">Select Variant</h2><button type="button" onclick="prevStep()" class="text-slate-500 hover:text-blue-600 font-medium"><i class="fas fa-arrow-left mr-1"></i> Back</button></div><div id="variantGrid" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-5"></div></div>
                            <div class="step-content hidden fade-in" data-step="5"><div class="flex justify-between items-center mb-6 pb-4 border-b"><h2 class="text-2xl font-bold text-slate-800" id="headerColor">Select Color</h2><button type="button" onclick="prevStep()" class="text-slate-500 hover:text-blue-600 font-medium"><i class="fas fa-arrow-left mr-1"></i> Back</button></div><div id="colorGrid" class="grid grid-cols-2 sm:grid-cols-4 gap-5"></div></div>
                            
                            <!-- Step 6: Conditions -->
                            <div class="step-content hidden fade-in" data-step="6">
                                <div class="flex justify-between items-center mb-6 pb-4 border-b">
                                    <h2 class="text-2xl font-bold text-slate-800">Device Condition</h2>
                                    <button type="button" onclick="prevStep()" class="text-slate-500 hover:text-blue-600 font-medium"><i class="fas fa-arrow-left mr-1"></i> Back</button>
                                </div>
                                <div id="conditionWizardContainer" class="max-w-4xl mx-auto py-4">
                                    <?php foreach($condition_types as $key => $opts): ?>
                                    <div class="condition-slide hidden" data-key="<?php echo $key; ?>">
                                        <h3 class="text-xl font-semibold text-blue-900 mb-8 text-center capitalize"><?php echo str_replace('_', ' ', $key); ?>?</h3>
                                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                                            <?php foreach($opts as $val => $details): ?>
                                                <div onclick="selectCondition('<?php echo $key; ?>', '<?php echo $val; ?>', this)" 
                                                     class="card-select bg-white p-6 rounded-2xl cursor-pointer text-center group h-full flex flex-col items-center justify-center min-h-[160px]">
                                                    <div class="w-16 h-16 rounded-full bg-slate-50 group-hover:bg-blue-50 flex items-center justify-center mb-4 transition-colors"><i class="<?php echo $details['icon']; ?> text-3xl <?php echo $details['color']; ?>"></i></div>
                                                    <span class="block font-bold text-slate-700 text-lg mb-1"><?php echo $val; ?></span>
                                                    <span class="block text-xs text-slate-500 px-2"><?php echo $details['desc']; ?></span>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <!-- Step 7: Verification -->
                            <div class="step-content hidden fade-in" data-step="7">
                                <div class="flex justify-between items-center mb-6 pb-4 border-b">
                                    <h2 class="text-2xl font-bold text-slate-800">Final Verification</h2>
                                    <button type="button" onclick="prevStep()" class="text-slate-500 hover:text-blue-600 font-medium"><i class="fas fa-arrow-left mr-1"></i> Back</button>
                                </div>
                                <div class="grid grid-cols-1 lg:grid-cols-2 gap-10">
                                    <div class="space-y-6">
                                        <div><label class="block text-sm font-bold text-slate-700 mb-2">Why are you selling?</label><textarea name="reason_for_selling" id="reason" rows="3" class="w-full p-4 border border-slate-300 rounded-xl focus:border-blue-500 outline-none"></textarea></div>
                                        <div>
                                            <label class="block text-sm font-bold text-slate-700 mb-2">Pickup Address</label>
                                            <select name="address_id" id="addressSelect" onchange="checkAddressAction(this)" class="w-full p-4 border border-slate-300 rounded-xl bg-white">
                                                <option value="">Select Address</option><option value="new" class="font-bold text-blue-600">+ Add / Manage Address</option>
                                                <?php foreach($addresses as $addr): ?><option value="<?php echo $addr['add_id']; ?>"><?php echo htmlspecialchars($addr['add1'] . ', ' . $addr['area']); ?></option><?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-bold text-slate-700 mb-4">Device Photos</label>
                                        <div class="grid grid-cols-2 gap-4">
                                            <label class="cursor-pointer block h-40 border-2 border-dashed border-slate-300 rounded-xl flex flex-col items-center justify-center hover:bg-blue-50 hover:border-blue-400 transition-all relative overflow-hidden" id="frontBox">
                                                <i class="fas fa-camera text-3xl text-slate-400 mb-2"></i><span class="text-xs text-slate-500 font-medium">Front Side</span>
                                                <input type="file" name="front_image" class="hidden" onchange="previewImg(this, 'frontBox', 'frontPreview')"><img id="frontPreview" class="absolute inset-0 w-full h-full object-contain hidden bg-slate-100">
                                            </label>
                                            <label class="cursor-pointer block h-40 border-2 border-dashed border-slate-300 rounded-xl flex flex-col items-center justify-center hover:bg-blue-50 hover:border-blue-400 transition-all relative overflow-hidden" id="backBox">
                                                <i class="fas fa-camera text-3xl text-slate-400 mb-2"></i><span class="text-xs text-slate-500 font-medium">Back Side</span>
                                                <input type="file" name="back_image" class="hidden" onchange="previewImg(this, 'backBox', 'backPreview')"><img id="backPreview" class="absolute inset-0 w-full h-full object-contain hidden bg-slate-100">
                                            </label>
                                        </div>
                                    </div>
                                </div>
                                <div class="mt-10 pt-6 border-t flex justify-end">
                                    <button type="button" onclick="showEstimateModal()" class="w-full md:w-auto bg-blue-600 text-white font-bold px-10 py-4 rounded-xl shadow-lg hover:bg-blue-700 transition-all flex items-center justify-center gap-3">
                                        <span>Get Price Estimate</span> <i class="fas fa-arrow-right"></i>
                                    </button>
                                </div>
                            </div>

                            <!-- Hidden Inputs -->
                            <input type="hidden" name="brand_id" id="h_brand">
                            <input type="hidden" name="series_id" id="h_series">
                            <input type="hidden" name="model_id" id="h_model">
                            <input type="hidden" name="variant_id" id="h_variant">
                            <input type="hidden" name="color_id" id="h_color">
                            <input type="hidden" name="final_price" id="h_final_price">
                            <input type="hidden" name="conditions_json" id="h_conditions">
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Success Screen -->
        <div id="successView" class="hidden max-w-2xl mx-auto bg-white rounded-3xl shadow-2xl overflow-hidden mt-8 fade-in border border-slate-200">
             <div class="bg-emerald-500 p-8 text-center text-white">
                <div class="checkmark-circle"><div class="background"></div><div class="checkmark draw"></div></div>
                <h2 class="text-3xl font-bold mt-4">Success!</h2>
                <p class="text-emerald-5 opacity-90">Request placed & email sent.</p>
             </div>
             <div class="p-8">
                 <div class="text-center mb-6">
                     <p class="text-slate-500 text-sm font-bold uppercase tracking-wide">Estimated Price (Up To)</p>
                     <p id="successPrice" class="text-3xl font-bold text-slate-800 mt-2">₹0</p>
                 </div>

                 <div class="grid grid-cols-3 gap-2 bg-blue-50 border border-blue-100 rounded-xl p-4 mb-6">
                    <div class="text-center border-r border-blue-100 last:border-0">
                        <div class="w-10 h-10 bg-white text-blue-600 rounded-full flex items-center justify-center mx-auto mb-2 shadow-sm font-bold border border-blue-200">1</div>
                        <p class="text-xs font-bold text-slate-700">Request</p>
                        <p class="text-[10px] text-slate-500">Details Received</p>
                    </div>
                    <div class="text-center border-r border-blue-100 last:border-0">
                        <div class="w-10 h-10 bg-white text-blue-600 rounded-full flex items-center justify-center mx-auto mb-2 shadow-sm font-bold border border-blue-200">2</div>
                        <p class="text-xs font-bold text-slate-700">Pickup</p>
                        <p class="text-[10px] text-slate-500">7-14 Days</p>
                    </div>
                    <div class="text-center">
                        <div class="w-10 h-10 bg-white text-blue-600 rounded-full flex items-center justify-center mx-auto mb-2 shadow-sm font-bold border border-blue-200">3</div>
                        <p class="text-xs font-bold text-slate-700">Paid</p>
                        <p class="text-[10px] text-slate-500">Cash / UPI / Wallet</p>
                    </div>
                 </div>
                 
                 <div class="grid grid-cols-2 gap-4 mb-6">
                     <div class="h-32 rounded-xl border border-slate-200 bg-slate-50 relative overflow-hidden"><img id="successImgFront" class="w-full h-full object-contain"></div>
                     <div class="h-32 rounded-xl border border-slate-200 bg-slate-50 relative overflow-hidden"><img id="successImgBack" class="w-full h-full object-contain"></div>
                 </div>

                 <div class="bg-slate-50 rounded-2xl p-6 border border-slate-100 space-y-3 text-sm">
                     <div class="flex justify-between border-b border-slate-200 pb-2"><span class="text-slate-500">Request ID</span><span id="successID" class="font-mono font-bold text-slate-700">#</span></div>
                     <div class="flex justify-between border-b border-slate-200 pb-2"><span class="text-slate-500">Device</span><span id="successDevice" class="font-medium text-slate-700 text-right"></span></div>
                     <div class="flex justify-between border-b border-slate-200 pb-2"><span class="text-slate-500">Address</span><span id="successAddress" class="font-medium text-slate-700 text-right max-w-[60%]"></span></div>
                     <div class="mt-4 pt-2">
                        <p class="text-slate-500 font-bold mb-2">Conditions Reported:</p>
                        <div id="successConditionList" class="grid grid-cols-2 gap-2"></div>
                     </div>
                 </div>

                 <div class="mt-8 flex gap-4 justify-center">
                     <button onclick="window.location.reload()" class="bg-blue-600 text-white px-6 py-3 rounded-xl font-medium hover:bg-blue-700 shadow-md">Sell Another</button>
                     <a href="profile.php" class="bg-slate-800 text-white px-6 py-3 rounded-xl font-medium hover:bg-slate-700 shadow-md">My Profile</a>
                 </div>
             </div>
        </div>
    </main>

    <!-- Estimate Modal -->
    <div id="estimateModal" class="hidden fixed inset-0 modal-overlay z-[60] flex items-center justify-center p-4">
        <div class="bg-white rounded-3xl shadow-2xl w-full max-w-4xl overflow-hidden transform transition-all flex flex-col h-auto max-h-[90vh]">
            <div class="bg-gradient-to-r from-blue-600 to-indigo-600 p-5 text-white flex justify-between items-center">
                <h3 class="text-xl font-bold">Valuation Summary</h3>
                <button onclick="closeModal('estimateModal')" class="text-white hover:bg-white/20 rounded-full w-8 h-8 flex items-center justify-center"><i class="fas fa-times"></i></button>
            </div>
            <div class="p-0 modal-scroll flex-grow">
                <div id="loadingSpinner" class="hidden py-20 text-center">
                     <i class="fas fa-circle-notch fa-spin text-4xl text-blue-500 mb-4"></i>
                     <p class="text-slate-500">Calculating based on your inputs...</p>
                </div>
                <div id="priceContent" class="hidden">
                    <div class="grid grid-cols-1 md:grid-cols-2 border-b border-slate-200">
                        <div class="p-8 bg-slate-50 flex flex-col justify-center border-r border-slate-200 order-2 md:order-1">
                             <p class="text-slate-500 text-sm font-bold uppercase tracking-wide mb-2">Estimated Value</p>
                             <div class="text-4xl font-extrabold text-slate-900 mb-2 flex items-baseline gap-2">
                                <span class="text-lg text-slate-500 font-medium">Get Up To</span>
                                ₹<span id="maxPriceDisplay">0</span>
                             </div>
                             <span class="text-sm text-slate-400 mb-6">Based on provided condition</span>
                             
                             <div class="flex items-start gap-3 mb-6">
                                <input type="checkbox" id="acceptConditions" class="mt-1 w-5 h-5 text-blue-600 rounded cursor-pointer" onchange="toggleConfirmBtn()">
                                <label for="acceptConditions" class="text-sm text-slate-600 cursor-pointer">
                                    I accept the <a href="javascript:void(0)" onclick="openTerms()" class="text-blue-600 underline">Terms of Service</a> & declare details are accurate.
                                </label>
                             </div>

                             <button id="btnConfirm" disabled onclick="confirmSellRequest()" class="w-full bg-blue-600 text-white font-bold py-4 rounded-xl hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed transition-all shadow-lg flex items-center justify-center gap-2">
                                <span>Confirm Sale</span> <i class="fas fa-arrow-right"></i>
                             </button>
                        </div>
                        <div class="p-8 order-1 md:order-2">
                            <h4 class="font-bold text-slate-800 mb-4 border-b pb-2">Your Declaration</h4>
                            <div class="flex gap-4 mb-6">
                                <img id="modalImgFront" class="w-20 h-20 md:w-24 md:h-24 object-contain bg-slate-100 rounded-lg border">
                                <img id="modalImgBack" class="w-20 h-20 md:w-24 md:h-24 object-contain bg-slate-100 rounded-lg border">
                            </div>
                            <div class="space-y-3">
                                <div class="flex justify-between text-sm"><span class="text-slate-500">Device</span><span class="font-semibold text-slate-800 text-right" id="modalDeviceTitle"></span></div>
                                <div class="flex justify-between text-sm"><span class="text-slate-500">Variant</span><span class="font-semibold text-slate-800 text-right" id="modalVariantTitle"></span></div>
                                <hr class="border-slate-100 my-2">
                                <div id="modalConditionList" class="grid grid-cols-2 gap-x-2 gap-y-2 text-xs md:text-sm"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Terms Modal -->
    <div id="termsModal" class="hidden fixed inset-0 modal-overlay z-[80] flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl overflow-hidden flex flex-col h-[70vh]">
            <div class="p-4 border-b bg-slate-50 flex justify-between items-center">
                <h3 class="font-bold text-lg text-slate-800">Terms of Service</h3>
                <button onclick="closeModal('termsModal')" class="text-slate-500 hover:text-red-500"><i class="fas fa-times text-xl"></i></button>
            </div>
            <div class="p-8 overflow-y-auto text-sm text-slate-600 space-y-6">
                <!-- Terms Content -->
                <div><h4 class="font-bold text-slate-800 mb-1">1. Valuation & Quote Validity</h4><p>The price displayed on the website ("Get Up To") is a provisional estimate based on your declaration. This quote is valid for 7 days. The final price is subject to physical verification by our executive at the time of pickup. GadgetGo reserves the right to re-quote if the actual condition differs from the online declaration.</p></div>
                <div><h4 class="font-bold text-slate-800 mb-1">2. Physical Inspection Policy</h4><p>Our executive will perform a rigorous 30-point check including: Screen (pixels, touch, cracks), Body (dents, bent frame), Camera (focus, dust), Battery health, Sensors, Connectivity (Wi-Fi/Bluetooth), and Buttons. Any discrepancies found during this audit will lead to an instant revised quote, which you can choose to accept or reject on the spot.</p></div>
                <div><h4 class="font-bold text-slate-800 mb-1">3. Ownership & Indemnity</h4><p>You solemnly declare that you are the sole legal owner of the device being sold. The device must not be stolen, blacklisted, or involved in any illegal activity. You agree to indemnify and hold GadgetGo harmless against any claims, losses, or legal actions arising from the sale of this device.</p></div>
                <div><h4 class="font-bold text-slate-800 mb-1">4. Data Privacy & Wiping</h4><p>It is your sole responsibility to back up and permanently wipe all personal data from the device before handover. Please factory reset the device and remove all linked accounts (iCloud, Google, Samsung, Mi). GadgetGo is not liable for any data loss or misuse of data left on the device post-handover.</p></div>
                <div><h4 class="font-bold text-slate-800 mb-1">5. Payment & Logistics</h4><p><strong>Pickup Timeline:</strong> 7 to 14 working days from request date. <br><strong>Payment Mode:</strong> Instant Cash, UPI, or Wallet transfer upon successful verification and handover.</p></div>
                <div><h4 class="font-bold text-slate-800 mb-1">6. Dispute Resolution</h4><p>All disputes arising out of this transaction are subject to the exclusive jurisdiction of the courts in Ahmedabad, Gujarat, India.</p></div>
            </div>
            <div class="p-4 border-t bg-slate-50 text-right">
                <button onclick="closeModal('termsModal')" class="bg-blue-600 text-white px-8 py-2 rounded-lg font-medium hover:bg-blue-700 transition">I Understand & Agree</button>
            </div>
        </div>
    </div>

    <!-- Address Modal -->
    <div id="addressModal" class="hidden fixed inset-0 modal-overlay z-[70] flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-4xl overflow-hidden h-[85vh] flex flex-col">
            <div class="p-4 border-b flex justify-between items-center bg-slate-50"><h3 class="text-lg font-bold">Manage Addresses</h3><button onclick="closeAddressModal()" class="text-slate-500 hover:text-red-600"><i class="fas fa-times text-xl"></i></button></div>
            <iframe src="address.php" class="w-full flex-grow border-0" id="addrFrame"></iframe>
        </div>
    </div>

    <?php include 'footer.php'; ?>

    <script>
        const seriesData = <?php echo json_encode($series); ?>;
        const modelData = <?php echo json_encode($models); ?>;
        const variantData = <?php echo json_encode($variants); ?>;
        const conditionKeys = <?php echo json_encode(array_keys($condition_types)); ?>;
        
        let currentStep = 1;
        let selections = { brandName: '', brandImg: '', seriesName: '', modelName: '', variantName: '', colorName: '', conditions: {} };
        let currentConditionIndex = 0;
        let finalMax = 0;

        function startSelling() {
            document.getElementById('introPage').classList.add('hidden');
            document.getElementById('wizardSection').classList.remove('hidden');
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function updateUI() {
            document.querySelectorAll('.step-content').forEach(el => el.classList.add('hidden'));
            document.querySelector(`.step-content[data-step="${currentStep}"]`).classList.remove('hidden');
            
            if(currentStep === 2) document.getElementById('headerSeries').innerHTML = `Select Series for <span class="text-indigo-600 font-bold">${selections.brandName}</span>`;
            if(currentStep === 3) document.getElementById('headerModel').innerHTML = `Select Model for <span class="text-indigo-600 font-bold">${selections.brandName} ${selections.seriesName}</span>`;
            if(currentStep === 4) document.getElementById('headerVariant').innerHTML = `Select Variant for <span class="text-indigo-600 font-bold">${selections.brandName} ${selections.seriesName} ${selections.modelName}</span>`;
            if(currentStep === 5) document.getElementById('headerColor').innerHTML = `Select Color for <span class="text-indigo-600 font-bold">${selections.brandName} ${selections.seriesName} ${selections.modelName} (${selections.variantName})</span>`;
            
            const totalSteps = 7;
            const progressPercent = (currentStep / totalSteps) * 100;
            document.getElementById('mobileProgressFill').style.width = progressPercent + '%';

            for(let i = 1; i <= totalSteps; i++) {
                const el = document.getElementById('step-' + i);
                if(el) {
                    el.classList.remove('active', 'completed');
                    const icon = el.querySelector('.step-icon');
                    if(i < currentStep) {
                        el.classList.add('completed');
                        icon.innerHTML = '<i class="fas fa-check"></i>';
                    } else if (i === currentStep) {
                        el.classList.add('active');
                        icon.innerHTML = i;
                    } else {
                        icon.innerHTML = i;
                    }
                }
            }
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function nextStep() { currentStep++; updateUI(); }
        function prevStep() {
            if(currentStep === 6 && currentConditionIndex > 0) {
                document.querySelectorAll('.condition-slide')[currentConditionIndex].classList.add('hidden');
                currentConditionIndex--;
                document.querySelectorAll('.condition-slide')[currentConditionIndex].classList.remove('hidden');
                return;
            }
            if(currentStep > 1) { currentStep--; if(currentStep === 6) { currentConditionIndex = conditionKeys.length - 1; document.querySelectorAll('.condition-slide').forEach(el => el.classList.add('hidden')); document.querySelectorAll('.condition-slide')[currentConditionIndex].classList.remove('hidden'); } updateUI(); }
        }

        function highlightCard(element) { Array.from(element.parentElement.children).forEach(sib => sib.classList.remove('selected')); element.classList.add('selected'); }

        // Selection Functions
        function selectBrand(el, id, name, img) { highlightCard(el); document.getElementById('h_brand').value = id; selections.brandName = name; selections.brandImg = img; const grid = document.getElementById('seriesGrid'); grid.innerHTML = ''; seriesData.filter(s => s.brand_id == id).forEach(s => { grid.innerHTML += `<div onclick="selectSeries(this, '${s.series_id}', '${s.series_name}')" class="card-select bg-white p-4 rounded-2xl cursor-pointer flex flex-col items-center justify-center h-44 group relative"><div class="check-mark absolute top-3 right-3 opacity-0 text-blue-600"><i class="fas fa-check-circle text-xl"></i></div><div class="h-16 w-full flex items-center justify-center mb-3"><img src="${selections.brandImg}" class="img-fit opacity-90"></div><span class="text-xs text-slate-400">${selections.brandName}</span><span class="font-bold text-slate-800 text-lg">${s.series_name}</span></div>`; }); setTimeout(nextStep, 300); }
        function selectSeries(el, id, name) { highlightCard(el); document.getElementById('h_series').value = id; selections.seriesName = name; const grid = document.getElementById('modelGrid'); grid.innerHTML = ''; modelData.filter(m => m.series_id == id).forEach(m => { grid.innerHTML += `<div onclick="selectModel(this, '${m.model_id}', '${m.model_name}')" class="card-select bg-white p-4 rounded-2xl cursor-pointer flex flex-col items-center justify-center h-44 group relative"><div class="check-mark absolute top-3 right-3 opacity-0 text-blue-600"><i class="fas fa-check-circle text-xl"></i></div><div class="h-16 w-full flex items-center justify-center mb-3"><img src="${selections.brandImg}" class="img-fit opacity-80"></div><span class="font-bold text-slate-800 text-center">${m.model_name}</span></div>`; }); setTimeout(nextStep, 300); }
        function selectModel(el, id, name) { highlightCard(el); document.getElementById('h_model').value = id; selections.modelName = name; const grid = document.getElementById('variantGrid'); grid.innerHTML = ''; variantData.filter(v => v.model_id == id).forEach(v => { grid.innerHTML += `<div onclick="selectVariant(this, '${v.variant_id}', '${v.ram}/${v.rom}')" class="card-select bg-white p-4 rounded-2xl cursor-pointer flex flex-col items-center justify-center h-44 group relative"><div class="check-mark absolute top-3 right-3 opacity-0 text-blue-600"><i class="fas fa-check-circle text-xl"></i></div><div class="h-12 w-full flex items-center justify-center mb-3"><img src="${selections.brandImg}" class="img-fit opacity-60"></div><span class="font-bold text-slate-800 text-xl">${v.ram} / ${v.rom}</span><span class="text-xs text-slate-500 mt-1 bg-slate-100 px-2 py-1 rounded">GB Storage</span></div>`; }); setTimeout(nextStep, 300); }
        function selectVariant(el, id, name) { highlightCard(el); document.getElementById('h_variant').value = id; selections.variantName = name; const grid = document.getElementById('colorGrid'); grid.innerHTML = '<div class="col-span-full py-12 text-center"><i class="fas fa-circle-notch fa-spin text-blue-500 text-3xl"></i></div>'; let fd = new FormData(); fd.append('get_colors', '1'); fd.append('variant_id', id); fetch('', { method: 'POST', body: fd }).then(r => r.json()).then(data => { grid.innerHTML = ''; if(!data.colors || data.colors.length === 0) { grid.innerHTML = `<div class="col-span-full text-center py-10"><i class="fas fa-calendar-times text-4xl text-slate-300 mb-3"></i><h3 class="text-xl font-bold text-slate-600">Coming Soon</h3><button type="button" onclick="prevStep()" class="text-blue-600 font-bold mt-4">Go Back</button></div>`; return; } data.colors.forEach(c => { grid.innerHTML += `<div onclick="selectColor(this, '${c.color_id}', '${c.color_name}')" class="card-select bg-white p-4 rounded-2xl cursor-pointer flex flex-col items-center justify-center h-32 group relative"><div class="check-mark absolute top-3 right-3 opacity-0 text-blue-600"><i class="fas fa-check-circle text-xl"></i></div><div class="w-10 h-10 rounded-full border border-slate-200 shadow-sm mb-3" style="background-color: ${c.color_name.toLowerCase()}"></div><span class="font-medium text-slate-700">${c.color_name}</span></div>`; }); }); setTimeout(nextStep, 300); }
        function selectColor(el, id, name) { highlightCard(el); document.getElementById('h_color').value = id; selections.colorName = name; currentConditionIndex = 0; document.querySelectorAll('.condition-slide').forEach(s => s.classList.add('hidden')); document.querySelectorAll('.condition-slide')[0].classList.remove('hidden'); setTimeout(nextStep, 300); }
        function selectCondition(key, val, el) { highlightCard(el); selections.conditions[key] = val; const slides = document.querySelectorAll('.condition-slide'); slides[currentConditionIndex].classList.add('hidden'); currentConditionIndex++; if(currentConditionIndex < slides.length) { setTimeout(() => slides[currentConditionIndex].classList.remove('hidden'), 200); } else { setTimeout(() => nextStep(), 200); } }
        function previewImg(input, boxId, imgId) { if (input.files && input.files[0]) { const reader = new FileReader(); reader.onload = function(e) { const img = document.getElementById(imgId); img.src = e.target.result; img.classList.remove('hidden'); document.getElementById(boxId).classList.add('border-blue-500'); if(boxId === 'frontBox') selections.frontImg = e.target.result; if(boxId === 'backBox') selections.backImg = e.target.result; }; reader.readAsDataURL(input.files[0]); } }

        function showEstimateModal() {
            if(!document.getElementById('reason').value || !document.getElementById('addressSelect').value) { alert("Please fill Reason and Address."); return; }
            if(!selections.frontImg || !selections.backImg) { alert("Please upload Front and Back images."); return; }
            document.getElementById('estimateModal').classList.remove('hidden'); document.getElementById('loadingSpinner').classList.remove('hidden'); document.getElementById('priceContent').classList.add('hidden');
            document.getElementById('modalDeviceTitle').innerText = `${selections.brandName} ${selections.seriesName} ${selections.modelName}`;
            document.getElementById('modalVariantTitle').innerText = `${selections.variantName} | ${selections.colorName}`;
            document.getElementById('modalImgFront').src = selections.frontImg; document.getElementById('modalImgBack').src = selections.backImg;
            const condList = document.getElementById('modalConditionList'); condList.innerHTML = '';
            for (const [key, value] of Object.entries(selections.conditions)) { let niceKey = key.replace('_condition', '').replace('has_charger_box', 'Box').replace('_', ' ').toUpperCase(); condList.innerHTML += `<div class="flex justify-between border-b border-slate-50 pb-1"><span class="text-slate-400 font-medium">${niceKey}</span><span class="text-slate-700 font-bold text-right">${value}</span></div>`; }
            let fd = new FormData(); fd.append('get_price_estimate', '1'); fd.append('variant_id', document.getElementById('h_variant').value); fd.append('conditions', JSON.stringify(selections.conditions));
            fetch('', { method: 'POST', body: fd }).then(r => r.json()).then(data => {
                document.getElementById('loadingSpinner').classList.add('hidden'); document.getElementById('priceContent').classList.remove('hidden');
                if(data.success) { document.getElementById('maxPriceDisplay').innerText = data.max.toLocaleString(); document.getElementById('h_final_price').value = data.max; finalMax = data.max; } else { document.getElementById('maxPriceDisplay').innerText = "Err"; }
            });
        }
        function confirmSellRequest() {
            const btn = document.getElementById('btnConfirm'); const originalText = btn.innerHTML; btn.innerHTML = '<i class="fas fa-circle-notch fa-spin"></i> Processing'; btn.disabled = true;
            let fd = new FormData(document.getElementById('sellForm')); fd.append('submit_final_order', '1'); fd.append('conditions', JSON.stringify(selections.conditions));
            fetch('', { method: 'POST', body: fd }).then(r => r.json()).then(data => {
                if(data.success) {
                    closeModal('estimateModal'); document.getElementById('mainHeader').classList.add('hidden'); document.getElementById('wizardContainer').classList.add('hidden'); document.getElementById('successView').classList.remove('hidden');
                    document.getElementById('successPrice').innerText = '₹' + finalMax.toLocaleString();
                    document.getElementById('successID').innerText = '#' + String(data.request_id).padStart(6, '0');
                    if(data.full_device_name) { document.getElementById('successDevice').innerText = data.full_device_name; }
                    else { document.getElementById('successDevice').innerText = `${selections.brandName} ${selections.modelName} (${selections.variantName})`; }
                    
                    document.getElementById('successAddress').innerText = data.address.area + ', ' + data.address.pincode;
                    document.getElementById('successImgFront').src = selections.frontImg; document.getElementById('successImgBack').src = selections.backImg;
                    const scList = document.getElementById('successConditionList'); scList.innerHTML = '';
                    for (const [key, value] of Object.entries(selections.conditions)) { let niceKey = key.replace('_condition', '').replace('has_charger_box', 'Box').replace('_', ' ').toUpperCase(); scList.innerHTML += `<div class="text-xs bg-slate-100 p-2 rounded"><span class="block text-slate-400 text-[10px]">${niceKey}</span><span class="font-semibold text-slate-700">${value}</span></div>`; }
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                } else { alert('Error: ' + data.error); btn.innerHTML = originalText; btn.disabled = false; }
            });
        }
        function openTerms() { document.getElementById('termsModal').classList.remove('hidden'); }
        function closeModal(id) { document.getElementById(id).classList.add('hidden'); }
        function checkAddressAction(select) { if(select.value === 'new') { document.getElementById('addressModal').classList.remove('hidden'); document.getElementById('addrFrame').src = 'address.php'; select.value = ""; } }
        function closeAddressModal() { document.getElementById('addressModal').classList.add('hidden'); let fd = new FormData(); fd.append('get_addresses', '1'); fetch('', { method: 'POST', body: fd }).then(r => r.json()).then(data => { const select = document.getElementById('addressSelect'); select.innerHTML = '<option value="">Select Address</option><option value="new" class="font-bold text-blue-600">+ Add / Manage Address</option>'; data.addresses.forEach(addr => { let opt = document.createElement('option'); opt.value = addr.add_id; opt.text = `${addr.add1}, ${addr.area}`; select.add(opt); }); if(data.addresses.length > 0) select.value = data.addresses[0].add_id; }); }
        function toggleConfirmBtn() { document.getElementById('btnConfirm').disabled = !document.getElementById('acceptConditions').checked; }
    </script>
</body>
</html>