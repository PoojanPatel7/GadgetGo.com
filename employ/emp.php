<?php
// ---------------------------------------------------------
// 1. CONFIGURATION & AUTH
// ---------------------------------------------------------
// Start output buffering IMMEDIATELY to prevent "Network Error"
ob_start();

session_start();
ini_set('display_errors', 0); // Hide PHP warnings from the frontend
error_reporting(E_ALL);

// Helper to send clean JSON
function sendJsonAndExit($data) {
    ob_clean(); // Wipe buffer
    header('Content-Type: application/json');
    echo json_encode($data);
    exit();
}

// Global Exception Handler
set_exception_handler(function($e) {
    sendJsonAndExit(['success' => false, 'msg' => 'System Error: ' . $e->getMessage()]);
});

// Security Check
if (!isset($_SESSION['emp_id'])) { 
    if($_SERVER['REQUEST_METHOD'] === 'POST') {
        sendJsonAndExit(['success' => false, 'msg' => 'Session Expired']);
    }
    header("Location: emp_login.php"); 
    exit(); 
}

require_once 'db.php';
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';
require 'PHPMailer/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$emp_id = $_SESSION['emp_id'];

// Fetch Employee Info
$stmt = $conn->prepare("SELECT name, assigned_city FROM employees WHERE emp_id = ?");
$stmt->bind_param("i", $emp_id);
$stmt->execute();
$empResult = $stmt->get_result();

if ($empResult->num_rows === 0) {
    session_destroy();
    header("Location: emp_login.php"); 
    exit();
}

$emp = $empResult->fetch_assoc();
$emp_name = htmlspecialchars($emp['name']);
$work_area = htmlspecialchars($emp['assigned_city']);

// ---------------------------------------------------------
// 2. BACKEND CONTROLLER (AJAX)
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = $_POST['action'] ?? '';

        // --- A. GET REQUEST DETAILS ---
        if ($action === 'get_details') {
            $req_id = intval($_POST['req_id']);
            
            $sql = "SELECT sr.*, b.brand_name, m.model_name, s.series_name, mv.ram, mv.rom, c.color_name, u.u_name 
                    FROM sell_requests sr 
                    LEFT JOIN model_variants mv ON sr.variant_id = mv.variant_id
                    LEFT JOIN models m ON mv.model_id = m.model_id
                    LEFT JOIN series s ON m.series_id = s.series_id
                    LEFT JOIN brands b ON s.brand_id = b.brand_id
                    LEFT JOIN colors c ON sr.color_id = c.color_id
                    LEFT JOIN user u ON sr.user_id = u.user_id
                    WHERE sr.request_id = $req_id";
            
            $res = $conn->query($sql);
            if (!$res) throw new Exception("Database Error: " . $conn->error);
            $row = $res->fetch_assoc();

            $imgSql = "SELECT image_type, image_data FROM sell_request_images WHERE request_id = $req_id";
            $imgRes = $conn->query($imgSql);
            $images = ['front' => null, 'back' => null];
            while($imgRow = $imgRes->fetch_assoc()){
                if($imgRow['image_type'] == 'front') $images['front'] = base64_encode($imgRow['image_data']);
                if($imgRow['image_type'] == 'back') $images['back'] = base64_encode($imgRow['image_data']);
            }

            sendJsonAndExit(['success'=>true, 'data'=>$row, 'images'=>$images]);
        }

        // --- B. BOOK TASK ---
        if ($action === 'book_task') {
            $req_id = intval($_POST['req_id']);
            $chk = $conn->query("SELECT employee_id FROM sell_requests WHERE request_id=$req_id");
            $curr = $chk->fetch_assoc();
            
            if (empty($curr['employee_id'])) {
                $upd = $conn->prepare("UPDATE sell_requests SET employee_id=?, logistics_status='Out for Pickup' WHERE request_id=?");
                $upd->bind_param("ii", $emp_id, $req_id);
                if($upd->execute()){
                    sendJsonAndExit(['success'=>true, 'msg'=>'Task Locked! Check "My Pickups".']);
                } else {
                    throw new Exception("Update failed: " . $conn->error);
                }
            } else {
                sendJsonAndExit(['success'=>false, 'msg'=>'Task already taken.']);
            }
        }

        // --- C. GENERATE OTP (AND UID FOR WALLET) ---
        if ($action === 'generate_otp') {
            $req_id = intval($_POST['req_id']);
            $price = floatval($_POST['price']);
            $method = $_POST['method'];
            $upi_id = isset($_POST['upi_id']) ? trim($_POST['upi_id']) : null;

            // Fetch User Data
            $chkRes = $conn->query("SELECT best_price, u.email, u.u_name FROM sell_requests sr JOIN user u ON sr.user_id=u.user_id WHERE request_id=$req_id");
            if(!$chkRes || $chkRes->num_rows === 0) throw new Exception("Request or User not found");
            $chk = $chkRes->fetch_assoc();
            
            // Validate Price
            if ($price > $chk['best_price']) {
                sendJsonAndExit(['success'=>false, 'msg'=>'Price exceeds limit (Max: ₹'.$chk['best_price'].')']);
            }

            // Validate UPI
            if ($method === 'UPI') {
                if (empty($upi_id) || !preg_match('/^[\w\.\-]+@[\w\.\-]+$/', $upi_id)) {
                    sendJsonAndExit(['success'=>false, 'msg'=>'Invalid UPI ID format']);
                }
            } else {
                $upi_id = null;
            }

            // 1. Generate 6-Digit OTP (Always needed for verification)
            $otp = rand(100000, 999999);
            
            // 2. Generate UID (Only if Wallet)
            $uid = null;
            if ($method === 'Wallet') {
                $is_unique = false;
                $attempts = 0;
                while (!$is_unique && $attempts < 10) {
                    $chars = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
                    $uid_temp = '';
                    for ($i = 0; $i < 16; $i++) { $uid_temp .= $chars[rand(0, strlen($chars) - 1)]; }
                    $check = $conn->query("SELECT request_id FROM sell_requests WHERE transaction_uid = '$uid_temp'");
                    if ($check->num_rows == 0) { $uid = $uid_temp; $is_unique = true; }
                    $attempts++;
                }
            }

            // 3. Update Database (FIXED BIND_PARAM)
            $stmt = $conn->prepare("UPDATE sell_requests SET pickup_otp=?, transaction_uid=?, final_agreed_price=?, payment_method=?, upi_id=? WHERE request_id=?");
            if(!$stmt) throw new Exception("Prepare failed: " . $conn->error);
            
            // FIX: "isdssi" corresponds to:
            // i = integer ($otp)
            // s = string  ($uid - can be null)
            // d = double  ($price)
            // s = string  ($method)
            // s = string  ($upi_id - can be null)
            // i = integer ($req_id)
            $stmt->bind_param("isdssi", $otp, $uid, $price, $method, $upi_id, $req_id);
            
            if ($stmt->execute()) {
                // Email Body
                $payDetail = ($method === 'UPI') ? "UPI ($upi_id)" : $method;
                if ($method === 'Wallet') $payDetail .= " (+2% Bonus)";

                $html = "
                <div style='font-family:Arial,sans-serif; padding:20px; border:1px solid #eee; border-radius:10px; max-width:500px;'>
                    <h2 style='color:#1e3a8a; margin-top:0;'>Verify Pickup</h2>
                    <p>Agent <b>$emp_name</b> is requesting to collect your device.</p>
                    <div style='background:#f8fafc; padding:15px; margin:15px 0; border-radius:5px;'>
                        <p style='margin:5px 0;'><b>Final Price:</b> ₹".number_format($price)."</p>
                        <p style='margin:5px 0;'><b>Payment Method:</b> $payDetail</p>
                    </div>
                    <div style='text-align:center;'>
                        <p style='font-size:12px; color:#666; margin-bottom:5px; text-transform:uppercase;'>Verification OTP</p>
                        <div style='background:#1e293b; color:white; padding:15px; font-size:28px; font-weight:bold; letter-spacing:5px; border-radius:5px;'>$otp</div>
                    </div>
                    <p style='font-size:12px; color:#666; text-align:center; margin-top:15px;'>Share this OTP with the agent.</p>
                </div>";
                
                if(sendEmail($chk['email'], $chk['u_name'], "Pickup Verification OTP", $html)){
                    
                    // Mask Email Logic for Response
                    $emailParts = explode('@', $chk['email']);
                    $namePart = $emailParts[0];
                    $domainPart = $emailParts[1];
                    $len = strlen($namePart);
                    
                    if ($len > 3) {
                        $maskedUser = substr($namePart, 0, 1) . str_repeat('*', $len - 2) . substr($namePart, -1);
                    } else {
                        $maskedUser = substr($namePart, 0, 1) . '**';
                    }
                    $maskedEmail = $maskedUser . '@' . $domainPart;

                    sendJsonAndExit(['success'=>true, 'msg'=>"OTP sent successfully", 'masked_email'=>$maskedEmail]);
                } else {
                    sendJsonAndExit(['success'=>false, 'msg'=>'OTP Generated but Email Failed']);
                }
            } else {
                throw new Exception("Execute failed: " . $stmt->error);
            }
        }

        // --- D. COMPLETE PICKUP ---
        if ($action === 'complete_pickup') {
            $req_id = intval($_POST['req_id']);
            $otp_in = trim($_POST['otp']);

            $req = $conn->query("SELECT * FROM sell_requests WHERE request_id=$req_id")->fetch_assoc();
            
            if ($req && $req['pickup_otp'] == $otp_in) {
                $conn->begin_transaction();
                try {
                    $payout = 'Pending';
                    $finalAmt = $req['final_agreed_price'];
                    $bonus = 0;

                    // Wallet Logic (Uses the stored UID)
                    if ($req['payment_method'] === 'Wallet' && !empty($req['transaction_uid'])) {
                        $bonus = $finalAmt * 0.02;
                        $total = $finalAmt + $bonus;
                        $uid = $req['user_id'];
                        $txnUid = $req['transaction_uid'];

                        $conn->query("INSERT IGNORE INTO user_wallets (user_id, balance) VALUES ($uid, 0)");
                        $conn->query("UPDATE user_wallets SET balance = balance + $total WHERE user_id=$uid");
                        
                        $wRes = $conn->query("SELECT wallet_id FROM user_wallets WHERE user_id=$uid");
                        if($wRes->num_rows > 0){
                            $wid = $wRes->fetch_assoc()['wallet_id'];
                            $desc = "Sale #$req_id (Ref: $txnUid)";
                            $conn->query("INSERT INTO wallet_transactions (wallet_id, amount, type, source, description) VALUES ($wid, $total, 'Credit', 'Sell Request', '$desc')");
                            $payout = 'Paid';
                        }
                    }

                    // Complete & Clear OTP
                    $conn->query("UPDATE sell_requests SET logistics_status='Picked Up', payout_status='$payout', pickup_otp=NULL WHERE request_id=$req_id");
                    $conn->commit();

                    // Receipt Email
                    $uRes = $conn->query("SELECT email, u_name FROM user WHERE user_id={$req['user_id']}");
                    $u = $uRes->fetch_assoc();
                    
                    $payDisplay = "₹".number_format($finalAmt);
                    if($bonus > 0) $payDisplay .= " + ₹".number_format($bonus)." Bonus";
                    
                    $txnRow = "";
                    if ($req['payment_method'] === 'Wallet') {
                        $txnRow = "<tr><td style='color:#64748b; padding:5px;'>transaction Uid</td><td align='right' style='font-weight:bold; font-family:monospace;'>{$req['transaction_uid']}</td></tr>";
                    }

                    $recHtml = "
                    <div style='font-family:sans-serif; max-width:600px; margin:0 auto; border:1px solid #e2e8f0; border-radius:12px; overflow:hidden;'>
                        <div style='background:#10b981; padding:20px; text-align:center; color:white;'>
                            <h2 style='margin:0;'>Pickup Successful</h2>
                            <p style='margin:5px 0 0; opacity:0.9;'>Order #$req_id</p>
                        </div>
                        <div style='padding:30px;'>
                            <p>Hi <b>{$u['u_name']}</b>,</p>
                            <p>Your device has been collected by <b>$emp_name</b>.</p>
                            <table width='100%' style='background:#f1f5f9; border-radius:8px; padding:15px; margin:20px 0;'>
                                <tr><td style='color:#64748b; padding:5px;'>Amount</td><td align='right' style='font-weight:bold;'>$payDisplay</td></tr>
                                <tr><td style='color:#64748b; padding:5px;'>Method</td><td align='right' style='font-weight:bold;'>{$req['payment_method']}</td></tr>
                                $txnRow
                                <tr><td style='color:#64748b; padding:5px;'>Status</td><td align='right' style='font-weight:bold; color:#059669;'>$payout</td></tr>
                            </table>
                        </div>
                    </div>";

                    sendEmail($u['email'], $u['u_name'], "Receipt - Order #$req_id", $recHtml);
                    sendJsonAndExit(['success'=>true, 'msg'=>'Pickup Verified & Completed!']);

                } catch (Exception $e) {
                    $conn->rollback();
                    throw $e;
                }
            } else {
                sendJsonAndExit(['success'=>false, 'msg'=>'Invalid OTP Code']);
            }
        }

    } catch (Throwable $e) {
        sendJsonAndExit(['success' => false, 'msg' => 'System Error: ' . $e->getMessage()]);
    }
}

function sendEmail($to, $name, $sub, $body) {
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = 'panchasarapoojan2004@gmail.com'; // REPLACE
        $mail->Password = 'dgek oxte mogm lmob'; // REPLACE
        $mail->SMTPSecure = 'ssl';
        $mail->Port = 465;
        $mail->SMTPDebug = 0; // Prevent debug output breaking JSON
        $mail->setFrom('panchasarapoojan2004@gmail.com', 'GadgetGo');
        $mail->addAddress($to, $name);
        $mail->isHTML(true);
        $mail->Subject = $sub;
        $mail->Body = $body;
        $mail->send();
        return true;
    } catch (Exception $e) { return false; }
}

// ---------------------------------------------------------
// 3. FETCH DATA (HTML Rendering)
// ---------------------------------------------------------
$cols = "sr.*, b.brand_name, m.model_name, s.series_name, mv.ram, mv.rom, c.color_name, 
         a.add1, a.area, a.pincode, u.u_name, u.phone_no";

$joins = "FROM sell_requests sr
          LEFT JOIN model_variants mv ON sr.variant_id = mv.variant_id
          LEFT JOIN models m ON mv.model_id = m.model_id
          LEFT JOIN series s ON m.series_id = s.series_id
          LEFT JOIN brands b ON s.brand_id = b.brand_id
          LEFT JOIN colors c ON sr.color_id = c.color_id
          LEFT JOIN address a ON sr.address_id = a.add_id
          LEFT JOIN `user` u ON sr.user_id = u.user_id";

// Queries
$sql_open = "SELECT $cols $joins WHERE sr.best_price > 0 
             AND sr.logistics_status = 'Pending' 
             AND (sr.employee_id IS NULL OR sr.employee_id = 0)
             AND (a.area LIKE '%$work_area%' OR a.add1 LIKE '%$work_area%')
             ORDER BY sr.created_at DESC";
$open_reqs = $conn->query($sql_open);

$sql_mine = "SELECT $cols $joins WHERE sr.employee_id = $emp_id 
             AND sr.logistics_status != 'Picked Up' 
             AND sr.logistics_status != 'Completed'
             ORDER BY sr.request_id ASC";
$my_jobs = $conn->query($sql_mine);

$sql_hist = "SELECT $cols $joins WHERE sr.employee_id = $emp_id 
             AND (sr.logistics_status = 'Picked Up' OR sr.logistics_status = 'Completed')
             ORDER BY sr.request_id DESC LIMIT 50";
$history_jobs = $conn->query($sql_hist);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Console | GadgetGo</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1.6.0/dist/confetti.browser.min.js"></script>
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #f8fafc; }
        .glass-panel { background: white; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05); transition: all 0.2s; }
        .glass-panel:hover { box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.08); border-color: #cbd5e1; transform: translateY(-2px); }
        .modal-enter { animation: slideUp 0.3s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
        @keyframes slideUp { from { transform: translateY(100%); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
        
        .check-card input:checked + div { border-color: #10b981; background-color: #ecfdf5; color: #065f46; }
        .check-card input:checked + div .icon { opacity: 1; transform: scale(1); background-color: #10b981; border-color: #10b981; color: white; }
        .check-card input:disabled + div { opacity: 0.6; cursor: not-allowed; filter: grayscale(1); }

        .toast { position: fixed; bottom: 20px; left: 50%; transform: translateX(-50%) translateY(100px); background: #1e293b; color: white; padding: 12px 24px; border-radius: 50px; font-size: 14px; transition: 0.4s cubic-bezier(0.68, -0.55, 0.27, 1.55); opacity: 0; z-index: 100; box-shadow: 0 10px 25px rgba(0,0,0,0.2); font-weight: 600; display: flex; align-items: center; gap: 10px; width: max-content; }
        .toast.show { transform: translateX(-50%) translateY(0); opacity: 1; }
        .toast.success i { color: #4ade80; }
        .toast.error i { color: #f87171; }
        
        .nav-btn.active { background-color: #0f172a; color: white; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1); }
        .nav-btn.inactive { color: #64748b; background-color: transparent; }
        .nav-btn.inactive:hover { background-color: #f1f5f9; }
        
        .locked-input { background-color: #f1f5f9; color: #64748b; border-color: #e2e8f0; pointer-events: none; }
    </style>
</head>
<body class="min-h-screen pb-24">

    <header class="sticky top-0 z-30 bg-white/90 backdrop-blur-md border-b border-slate-200 px-4 py-3 flex justify-between items-center shadow-sm">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 bg-slate-900 text-white rounded-xl flex items-center justify-center font-bold text-sm shadow-md">
                <?php echo strtoupper(substr($emp_name, 0, 1)); ?>
            </div>
            <div>
                <h1 class="text-sm font-bold text-slate-900 leading-tight"><?php echo explode(' ', $emp_name)[0]; ?>'s Console</h1>
                <p class="text-[10px] font-bold text-emerald-600 uppercase tracking-wide flex items-center gap-1">
                    <i class="fas fa-map-marker-alt"></i> <?php echo $work_area; ?>
                </p>
            </div>
        </div>
        <button onclick="openLogoutModal()" class="w-9 h-9 bg-slate-50 flex items-center justify-center text-slate-400 hover:text-red-500 hover:bg-red-50 rounded-lg transition"><i class="fas fa-power-off"></i></button>
    </header>

    <main class="container mx-auto px-4 py-6 max-w-3xl">
        
        <div class="grid grid-cols-3 bg-white p-1.5 rounded-xl shadow-sm border border-slate-200 mb-6 sticky top-20 z-20 gap-1">
            <button onclick="toggleTab('find')" id="btn-find" class="nav-btn active py-2.5 rounded-lg text-xs sm:text-sm font-bold transition-all">
                Find Tasks <span class="bg-white/20 px-1.5 py-0.5 rounded text-[10px] ml-1 opacity-70"><?php echo $open_reqs->num_rows; ?></span>
            </button>
            <button onclick="toggleTab('my')" id="btn-my" class="nav-btn inactive py-2.5 rounded-lg text-xs sm:text-sm font-bold transition-all">
                My Pickups <span class="bg-slate-200 text-slate-600 px-1.5 py-0.5 rounded text-[10px] ml-1"><?php echo $my_jobs->num_rows; ?></span>
            </button>
            <button onclick="toggleTab('hist')" id="btn-hist" class="nav-btn inactive py-2.5 rounded-lg text-xs sm:text-sm font-bold transition-all">
                History
            </button>
        </div>

        <div id="tab-find" class="space-y-5">
            <?php if ($open_reqs->num_rows > 0): ?>
                <?php while ($req = $open_reqs->fetch_assoc()): 
                    $deviceFull = trim("{$req['brand_name']} {$req['series_name']} {$req['model_name']}");
                    $specs = "{$req['ram']}GB / {$req['rom']}GB • {$req['color_name']}";
                    $addrEncoded = urlencode("{$req['add1']}, {$req['area']}, {$req['pincode']}");
                    $fullAddrDisplay = "{$req['add1']}, {$req['area']} - {$req['pincode']}";
                    $reqJson = htmlspecialchars(json_encode($req), ENT_QUOTES, 'UTF-8');
                ?>
                <div class="glass-panel rounded-2xl overflow-hidden relative group">
                    <div class="px-5 py-3 bg-slate-50 border-b border-slate-100 flex justify-between items-center">
                        <div class="text-[10px] font-mono text-slate-500 font-bold">
                            REQ #<?php echo str_pad($req['request_id'], 5, '0', STR_PAD_LEFT); ?>
                            <span class="mx-1 text-slate-300">|</span> 
                            <?php echo date('d M, h:i A', strtotime($req['created_at'])); ?>
                        </div>
                        <span class="bg-emerald-100 text-emerald-700 text-[9px] font-bold px-2 py-1 rounded uppercase tracking-wide border border-emerald-200">Open</span>
                    </div>

                    <div class="p-5">
                        <div class="flex flex-col sm:flex-row gap-5">
                            <div class="flex-1">
                                <h3 class="font-bold text-slate-800 text-lg leading-tight mb-1"><?php echo $deviceFull; ?></h3>
                                <p class="text-xs text-slate-500 font-medium mb-3"><?php echo $specs; ?></p>
                                
                                <div class="bg-slate-50 p-3 rounded-lg border border-slate-100 mb-3 flex items-start gap-2">
                                    <i class="fas fa-map-pin text-red-500 mt-0.5 text-xs shrink-0"></i>
                                    <div class="text-xs text-slate-600 font-medium leading-relaxed"><?php echo $fullAddrDisplay; ?></div>
                                </div>

                                <div class="text-[10px] text-slate-400 font-bold uppercase mb-1">Estimated Offer</div>
                                <div class="text-2xl font-extrabold text-blue-600">₹<?php echo number_format($req['best_price']); ?></div>
                            </div>

                            <div class="sm:w-1/3 flex flex-col gap-3">
                                <div class="h-24 bg-slate-100 rounded-xl relative overflow-hidden border border-slate-200">
                                    <iframe class="w-full h-full grayscale opacity-75" loading="lazy" src="https://maps.google.com/maps?q=<?php echo $addrEncoded; ?>&t=&z=14&ie=UTF8&iwloc=&output=embed"></iframe>
                                </div>
                                <button onclick="openBookingConfirm(<?php echo $reqJson; ?>)" class="w-full bg-slate-900 text-white py-2.5 rounded-lg font-bold text-xs shadow-lg hover:bg-slate-800 transition active:scale-95 flex items-center justify-center gap-2">
                                    Accept Job <i class="fas fa-arrow-right"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="text-center py-16 bg-white rounded-2xl border border-dashed border-slate-300">
                    <div class="w-16 h-16 bg-slate-50 rounded-full flex items-center justify-center mx-auto mb-4 text-slate-300 text-2xl"><i class="fas fa-search-location"></i></div>
                    <h3 class="font-bold text-slate-600">No New Tasks</h3>
                    <p class="text-xs text-slate-400 mt-1">Check back later for requests in <?php echo $work_area; ?></p>
                </div>
            <?php endif; ?>
        </div>

        <div id="tab-my" class="space-y-5 hidden">
            <?php if ($my_jobs->num_rows > 0): ?>
                <?php while ($req = $my_jobs->fetch_assoc()): 
                    $deviceFull = trim("{$req['brand_name']} {$req['series_name']} {$req['model_name']}");
                    $specs = "{$req['ram']}GB / {$req['rom']}GB • {$req['color_name']}";
                    $addrEncoded = urlencode("{$req['add1']}, {$req['area']}, {$req['pincode']}");
                    $customerName = htmlspecialchars($req['u_name']);
                    $reqDate = date('d M Y', strtotime($req['created_at']));
                ?>
                <div class="glass-panel rounded-2xl overflow-hidden border-l-4 border-l-blue-600">
                    <div class="px-5 py-3 bg-slate-50 border-b border-slate-100 flex justify-between items-center">
                        <div class="text-[10px] font-mono text-slate-500 font-bold">REQ #<?php echo str_pad($req['request_id'], 5, '0', STR_PAD_LEFT); ?></div>
                        <span class="bg-blue-100 text-blue-700 text-[9px] font-bold px-2 py-1 rounded uppercase tracking-wide border border-blue-200">Locked</span>
                    </div>
                    <div class="p-5">
                        <div class="flex justify-between items-start mb-4">
                            <div>
                                <h3 class="font-bold text-slate-800 text-lg leading-tight mb-1"><?php echo $deviceFull; ?></h3>
                                <p class="text-xs text-slate-500 font-medium"><?php echo $specs; ?></p>
                            </div>
                            <a href="tel:<?php echo $req['phone_no']; ?>" class="w-10 h-10 rounded-full bg-green-50 text-green-600 flex items-center justify-center border border-green-100 shadow-sm hover:bg-green-600 hover:text-white transition">
                                <i class="fas fa-phone"></i>
                            </a>
                        </div>
                        <div class="flex items-center gap-4 text-xs text-slate-600 font-medium mb-3 bg-slate-50 p-2 rounded-lg border border-slate-100">
                            <div class="flex items-center gap-1.5"><i class="fas fa-user-circle text-blue-500"></i> <?php echo $customerName; ?></div>
                            <div class="flex items-center gap-1.5"><i class="fas fa-calendar-alt text-blue-500"></i> <?php echo $reqDate; ?></div>
                        </div>
                        <div class="bg-slate-50 p-3 rounded-lg border border-slate-100 mb-4 flex items-start gap-2">
                            <i class="fas fa-location-dot text-red-500 mt-0.5 text-xs"></i>
                            <div class="text-xs text-slate-600 font-medium leading-relaxed">
                                <?php echo "{$req['add1']}, {$req['area']} - {$req['pincode']}"; ?>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <a href="https://www.google.com/maps/dir/?api=1&destination=<?php echo $addrEncoded; ?>" target="_blank" class="flex items-center justify-center gap-2 bg-white border border-slate-200 text-slate-700 py-3 rounded-xl font-bold text-xs uppercase hover:bg-slate-50 transition">
                                <i class="fas fa-directions text-blue-500 text-lg"></i> Navigate
                            </a>
                            <button onclick="openHandover(<?php echo $req['request_id']; ?>)" class="flex items-center justify-center gap-2 bg-blue-600 text-white py-3 rounded-xl font-bold text-xs uppercase shadow-lg hover:bg-blue-700 transition active:scale-95">
                                <i class="fas fa-box-open text-lg"></i> Handover
                            </button>
                        </div>
                    </div>
                </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="text-center py-16 bg-white rounded-2xl border border-dashed border-slate-300">
                    <div class="w-16 h-16 bg-slate-50 rounded-full flex items-center justify-center mx-auto mb-4 text-slate-300 text-2xl"><i class="fas fa-clipboard-list"></i></div>
                    <h3 class="font-bold text-slate-600">No Active Jobs</h3>
                    <p class="text-xs text-slate-400 mt-1">Go to "Find Tasks" to pick up work.</p>
                </div>
            <?php endif; ?>
        </div>

        <div id="tab-hist" class="space-y-5 hidden">
            <?php if ($history_jobs->num_rows > 0): ?>
                <?php while ($req = $history_jobs->fetch_assoc()): 
                    $deviceFull = trim("{$req['brand_name']} {$req['series_name']} {$req['model_name']}");
                    $payStatus = $req['payout_status'] == 'Paid' ? 'text-emerald-600' : 'text-amber-600';
                    $fullAddr = "{$req['add1']}, {$req['area']} - {$req['pincode']}";
                    $dateCompleted = date('d M Y, h:i A', strtotime($req['created_at'])); 
                    $methodDisplay = $req['payment_method'];
                    if($methodDisplay === 'UPI' && !empty($req['upi_id'])) $methodDisplay .= " ({$req['upi_id']})";
                    
                    $uidDisplay = "N/A";
                    if ($methodDisplay === 'Wallet' && !empty($req['transaction_uid'])) {
                        $uidDisplay = $req['transaction_uid'];
                    }
                ?>
                <div class="glass-panel rounded-2xl overflow-hidden opacity-90 relative">
                    <div class="p-5">
                        <div class="flex justify-between items-start mb-2">
                            <div>
                                <h3 class="font-bold text-slate-700 text-base leading-tight"><?php echo $deviceFull; ?></h3>
                                <div class="text-[10px] text-slate-400 font-bold mt-1">ID: #<?php echo str_pad($req['request_id'], 5, '0', STR_PAD_LEFT); ?></div>
                            </div>
                            <div class="text-right">
                                <div class="text-lg font-extrabold text-slate-800">₹<?php echo number_format($req['final_agreed_price']); ?></div>
                                <div class="text-[9px] font-bold uppercase <?php echo $payStatus; ?>"><?php echo $req['payout_status']; ?></div>
                            </div>
                        </div>
                        <div class="bg-slate-50 rounded-lg p-3 border border-slate-100 mt-2">
                            <div class="flex items-start gap-2 text-xs text-slate-600 mb-2">
                                <i class="fas fa-map-pin text-slate-400 mt-0.5"></i>
                                <span class="leading-tight"><?php echo $fullAddr; ?></span>
                            </div>
                            <?php if($uidDisplay !== 'N/A'): ?>
                            <div class="text-[10px] font-mono text-slate-500 bg-white border border-slate-100 p-1.5 rounded mb-2">
                                Wallet Ref: <?php echo $uidDisplay; ?>
                            </div>
                            <?php endif; ?>
                            <div class="flex justify-between text-xs text-slate-500 border-t border-slate-200 pt-2">
                                <div><i class="fas fa-calendar text-slate-400 mr-1"></i> <?php echo $dateCompleted; ?></div>
                                <div><i class="fas fa-wallet text-slate-400 mr-1"></i> <?php echo $methodDisplay; ?></div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="text-center py-16 bg-white rounded-2xl border border-dashed border-slate-300">
                    <div class="w-16 h-16 bg-slate-50 rounded-full flex items-center justify-center mx-auto mb-4 text-slate-300 text-2xl"><i class="fas fa-history"></i></div>
                    <h3 class="font-bold text-slate-600">No History Yet</h3>
                    <p class="text-xs text-slate-400 mt-1">Completed jobs appear here.</p>
                </div>
            <?php endif; ?>
        </div>

    </main>

    <div id="bookingModal" class="fixed inset-0 z-50 hidden flex items-center justify-center px-4">
        <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm" onclick="closeModal('bookingModal')"></div>
        <div class="bg-white w-full max-w-sm rounded-2xl p-6 shadow-2xl relative z-10 modal-enter text-center">
            <div class="w-14 h-14 bg-blue-50 text-blue-600 rounded-full flex items-center justify-center mx-auto mb-4 text-xl shadow-inner"><i class="fas fa-lock"></i></div>
            <h3 class="font-extrabold text-xl text-slate-800">Confirm Booking?</h3>
            <p class="text-sm text-slate-500 mt-2">You are committing to visit this customer in <b class="text-slate-800"><?php echo $work_area; ?></b>.</p>
            <div class="mt-5 bg-slate-50 border border-slate-100 p-3 rounded-xl text-left">
                <p class="text-[10px] font-bold text-slate-400 uppercase">Device</p>
                <p class="text-sm font-bold text-slate-700 truncate" id="bkDevice"></p>
                <p class="text-[10px] font-bold text-slate-400 uppercase mt-2">Payout Limit</p>
                <p class="text-sm font-bold text-blue-600">Up to ₹<span id="bkPrice"></span></p>
            </div>
            <div class="grid grid-cols-2 gap-3 mt-6">
                <button onclick="closeModal('bookingModal')" class="py-3 rounded-xl border border-slate-200 font-bold text-slate-500 text-xs hover:bg-slate-50">Cancel</button>
                <button onclick="submitBooking()" class="py-3 rounded-xl bg-blue-600 text-white font-bold text-xs shadow-lg hover:bg-blue-700">Confirm Job</button>
            </div>
        </div>
    </div>

    <div id="handoverModal" class="fixed inset-0 z-50 hidden flex items-end sm:items-center justify-center">
        <div class="absolute inset-0 bg-slate-900/80 backdrop-blur-sm transition-opacity" onclick="closeModal('handoverModal')"></div>
        <div class="bg-white w-full sm:max-w-md sm:rounded-2xl rounded-t-3xl h-[92vh] sm:h-[85vh] flex flex-col relative z-10 modal-enter shadow-2xl">
            <div class="p-5 border-b border-slate-100 flex justify-between items-center bg-white rounded-t-3xl sticky top-0 z-20">
                <div>
                    <h3 class="font-extrabold text-lg text-slate-800">Verify & Collect</h3>
                    <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider">Order #<span id="hoReqId"></span></p>
                </div>
                <button onclick="closeModal('handoverModal')" class="w-8 h-8 bg-slate-50 rounded-full text-slate-400 hover:text-red-500 hover:bg-red-50 transition"><i class="fas fa-times"></i></button>
            </div>

            <div class="flex-1 overflow-y-auto p-6 space-y-8 bg-white relative">
                <div id="hoLoader" class="absolute inset-0 bg-white z-10 flex items-center justify-center flex-col">
                    <i class="fas fa-circle-notch fa-spin text-3xl text-blue-600 mb-3"></i>
                    <span class="text-xs font-bold text-slate-400 uppercase">Loading Details...</span>
                </div>

                <div id="step1">
                    <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-3">Device Images</h4>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="bg-slate-50 rounded-lg border border-slate-200 aspect-[4/3] flex items-center justify-center relative overflow-hidden">
                            <img id="hoImgFront" class="w-full h-full object-contain">
                            <span class="absolute bottom-0 left-0 bg-black/60 text-white text-[9px] px-1.5 py-0.5 rounded-tr">Front</span>
                        </div>
                        <div class="bg-slate-50 rounded-lg border border-slate-200 aspect-[4/3] flex items-center justify-center relative overflow-hidden">
                            <img id="hoImgBack" class="w-full h-full object-contain">
                            <span class="absolute bottom-0 left-0 bg-black/60 text-white text-[9px] px-1.5 py-0.5 rounded-tr">Back</span>
                        </div>
                    </div>
                </div>

                <div id="step2">
                    <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-3 flex items-center gap-2"><span class="w-5 h-5 rounded-full bg-slate-100 text-slate-500 flex items-center justify-center text-[10px]">1</span> Physical Inspection</h4>
                    <div id="hoChecklist" class="space-y-2"></div>
                </div>

                <div id="step3">
                    <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-3 flex items-center gap-2"><span class="w-5 h-5 rounded-full bg-slate-100 text-slate-500 flex items-center justify-center text-[10px]">2</span> Final Price Negotiation</h4>
                    <div class="relative group">
                        <span class="absolute left-4 top-1/2 -translate-y-1/2 text-slate-400 font-bold text-lg">₹</span>
                        <input type="number" id="finalPriceInput" oninput="validateHandover()" class="w-full bg-slate-50 border border-slate-200 rounded-xl py-3.5 pl-8 pr-4 text-xl font-bold text-slate-800 focus:outline-none focus:border-blue-500 focus:bg-white transition" placeholder="0">
                    </div>
                    <div class="text-[10px] font-bold text-red-500 hidden items-center gap-1 mt-1" id="priceWarning">
                        <i class="fas fa-ban"></i> Max approved: ₹<span id="hoMaxPrice"></span>
                    </div>
                </div>

                <div id="step4">
                    <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-3 flex items-center gap-2"><span class="w-5 h-5 rounded-full bg-slate-100 text-slate-500 flex items-center justify-center text-[10px]">3</span> Customer Payment</h4>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="check-card cursor-pointer">
                            <input type="radio" name="pay_method" value="UPI" class="hidden peer" onchange="toggleUPI(); validateHandover()">
                            <div class="p-3 rounded-xl border border-slate-200 text-center peer-checked:border-blue-600 peer-checked:bg-blue-50 transition h-full flex flex-col justify-center relative">
                                <div class="w-4 h-4 rounded-full border border-slate-300 absolute top-2 right-2 flex items-center justify-center icon opacity-0 transition bg-blue-600 border-none text-white text-[8px]"><i class="fas fa-check"></i></div>
                                <i class="fas fa-university text-lg mb-1 text-slate-400 peer-checked:text-blue-600"></i>
                                <span class="text-xs font-bold text-slate-600">UPI / Cash</span>
                            </div>
                        </label>
                        <label class="check-card cursor-pointer">
                            <input type="radio" name="pay_method" value="Wallet" class="hidden peer" onchange="toggleUPI(); validateHandover()">
                            <div class="p-3 rounded-xl border border-slate-200 text-center peer-checked:border-emerald-500 peer-checked:bg-emerald-50 transition border-dashed border-2 relative">
                                <span class="absolute -top-2 left-1/2 -translate-x-1/2 bg-emerald-500 text-white text-[8px] font-bold px-1.5 py-0.5 rounded shadow-sm">+2% BONUS</span>
                                <div class="w-4 h-4 rounded-full border border-slate-300 absolute top-2 right-2 flex items-center justify-center icon opacity-0 transition bg-emerald-600 border-none text-white text-[8px]"><i class="fas fa-check"></i></div>
                                <i class="fas fa-wallet text-lg mb-1 text-slate-400 peer-checked:text-emerald-500"></i>
                                <span class="text-xs font-bold text-slate-600">Go Wallet</span>
                            </div>
                        </label>
                    </div>
                    <div id="upiInputBox" class="mt-3 hidden">
                        <label class="text-[10px] font-bold text-slate-500 uppercase">Customer UPI ID</label>
                        <input type="text" id="upiIdInput" oninput="validateHandover()" class="w-full bg-slate-50 border border-slate-200 rounded-lg py-2.5 px-3 text-sm font-bold text-slate-800 focus:outline-none focus:border-blue-500 transition mt-1" placeholder="e.g. user@bank">
                    </div>
                </div>

                <div class="bg-slate-50 p-4 rounded-xl border border-slate-200 hidden" id="otpSection">
                    <div class="flex justify-between items-center mb-2">
                        <label class="text-[10px] font-bold text-slate-500 uppercase">Verification OTP (6-Digits)</label>
                        <button id="resendBtn" onclick="resendOTP()" disabled class="text-[10px] font-bold text-slate-400">Resend in <span id="timer">30</span>s</button>
                    </div>
                    <input type="text" id="otpInput" class="w-full text-center text-2xl font-mono font-bold tracking-[0.5em] bg-white border border-slate-300 rounded-lg py-3 focus:border-emerald-500 outline-none shadow-sm text-slate-800" placeholder="000000" maxlength="6">
                    <div class="text-[10px] text-center text-slate-400 mt-2 flex items-center justify-center gap-1">
                        <i class="fas fa-envelope"></i> 
                        Sent to: <span id="otpEmailDisplay" class="font-bold text-slate-600">...</span>
                    </div>
                </div>
            </div>

            <div class="p-5 border-t border-slate-100 bg-white sticky bottom-0 rounded-b-2xl">
                <button id="sendOtpBtn" onclick="generateOTP()" disabled class="w-full bg-slate-900 disabled:bg-slate-200 disabled:text-slate-400 text-white py-3.5 rounded-xl font-bold text-sm shadow-xl flex justify-center items-center gap-2 transition-all opacity-50 cursor-not-allowed">
                    <span>Complete Steps to Unlock</span> <i class="fas fa-lock text-xs"></i>
                </button>
                <button id="verifyBtn" onclick="openFinalConfirm()" class="w-full bg-emerald-500 hover:bg-emerald-600 text-white py-3.5 rounded-xl font-bold text-sm shadow-lg shadow-emerald-200 hidden transition-all">
                    Verify & Complete <i class="fas fa-check-circle ml-1"></i>
                </button>
            </div>
        </div>
    </div>

    <div id="finalConfirmModal" class="fixed inset-0 z-[60] hidden flex items-center justify-center px-4">
        <div class="absolute inset-0 bg-slate-900/80 backdrop-blur-sm"></div>
        <div class="bg-white w-full max-w-sm rounded-2xl overflow-hidden shadow-2xl relative z-10 modal-enter">
            <div class="bg-slate-900 p-4 text-center">
                <h3 class="font-bold text-white text-lg">Confirm Pickup</h3>
                <p class="text-xs text-slate-400">Review details carefully</p>
            </div>
            <div class="p-6 space-y-4 text-sm">
                <div class="space-y-2">
                    <div class="flex justify-between text-xs">
                        <span class="text-slate-500">Device</span>
                        <span class="font-bold text-slate-800 text-right w-1/2 truncate" id="fcDevice"></span>
                    </div>
                    <div class="flex justify-between text-xs">
                        <span class="text-slate-500">Customer</span>
                        <span class="font-bold text-slate-800" id="fcCustomer"></span>
                    </div>
                    <div class="flex justify-between text-xs">
                        <span class="text-slate-500">Payment</span>
                        <span class="font-bold text-slate-800" id="fcMethod"></span>
                    </div>
                </div>
                <div class="bg-emerald-50 border border-emerald-100 p-3 rounded-lg flex justify-between items-center">
                    <span class="text-xs font-bold text-emerald-700 uppercase">Total Payout</span>
                    <span class="text-xl font-extrabold text-emerald-600" id="fcPrice"></span>
                </div>
                <div class="grid grid-cols-2 gap-3 pt-2">
                    <button onclick="closeModal('finalConfirmModal')" class="py-3 rounded-xl border border-slate-200 font-bold text-slate-500 text-xs">Back</button>
                    <button onclick="submitPickup()" class="py-3 rounded-xl bg-emerald-600 text-white font-bold text-xs shadow-lg">Confirm Completion</button>
                </div>
            </div>
        </div>
    </div>

    <div id="logoutModal" class="fixed inset-0 z-[70] hidden flex items-center justify-center px-4">
        <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm" onclick="closeModal('logoutModal')"></div>
        <div class="bg-white w-full max-w-xs rounded-2xl p-6 shadow-2xl relative z-10 modal-enter text-center">
            <div class="w-12 h-12 bg-red-50 text-red-500 rounded-full flex items-center justify-center mx-auto mb-3 text-lg"><i class="fas fa-sign-out-alt"></i></div>
            <h3 class="font-bold text-lg text-slate-800">Log Out?</h3>
            <p class="text-xs text-slate-500 mb-5">You will return to the login screen.</p>
            <div class="grid grid-cols-2 gap-3">
                <button onclick="closeModal('logoutModal')" class="py-2.5 rounded-lg border border-slate-200 font-bold text-slate-500 text-xs hover:bg-slate-50">Cancel</button>
                <a href="logout.php" class="py-2.5 rounded-lg bg-red-500 text-white font-bold text-xs shadow-lg hover:bg-red-600 flex items-center justify-center">Logout</a>
            </div>
        </div>
    </div>

    <div id="toast" class="toast"><i class="fas fa-info-circle"></i> <span>Message</span></div>

    <input type="hidden" id="actReqId"><input type="hidden" id="actMax"><input type="hidden" id="actDevName"><input type="hidden" id="actCustName">

    <script>
        // --- UTILS ---
        function showToast(msg, type='success') {
            const t = document.getElementById('toast');
            t.className = `toast show ${type}`;
            t.querySelector('span').innerText = msg;
            t.querySelector('i').className = type === 'success' ? 'fas fa-check-circle' : 'fas fa-exclamation-triangle';
            setTimeout(() => t.className = 'toast', 3000);
        }

        function toggleTab(tab) {
            ['find','my','hist'].forEach(t => {
                document.getElementById('tab-'+t).classList.add('hidden');
                const btn = document.getElementById('btn-'+t);
                btn.className = "nav-btn inactive py-2.5 rounded-lg text-xs sm:text-sm font-bold transition-all";
            });
            document.getElementById('tab-'+tab).classList.remove('hidden');
            document.getElementById('btn-'+tab).className = "nav-btn active py-2.5 rounded-lg text-xs sm:text-sm font-bold transition-all";
        }

        function closeModal(id) { document.getElementById(id).classList.add('hidden'); }
        function openLogoutModal() { document.getElementById('logoutModal').classList.remove('hidden'); }

        // --- BOOKING LOGIC ---
        function openBookingConfirm(req) {
            document.getElementById('actReqId').value = req.request_id;
            document.getElementById('bkDevice').innerText = `${req.brand_name} ${req.series_name} ${req.model_name}`;
            document.getElementById('bkPrice').innerText = Number(req.best_price).toLocaleString();
            document.getElementById('bookingModal').classList.remove('hidden');
        }

        async function submitBooking() {
            const id = document.getElementById('actReqId').value;
            const fd = new FormData(); fd.append('action', 'book_task'); fd.append('req_id', id);
            try {
                const res = await fetch('', {method:'POST', body:fd});
                const text = await res.text();
                const data = JSON.parse(text);
                closeModal('bookingModal');
                if(data.success) { showToast(data.msg); setTimeout(() => location.reload(), 1500); }
                else { showToast(data.msg, 'error'); }
            } catch(e) { showToast('Connection Error', 'error'); }
        }

        // --- HANDOVER LOGIC ---
        async function openHandover(reqId) {
            document.getElementById('handoverModal').classList.remove('hidden');
            document.getElementById('hoLoader').classList.remove('hidden');

            const fd = new FormData(); fd.append('action', 'get_details'); fd.append('req_id', reqId);
            try {
                const res = await fetch('', {method:'POST', body:fd});
                const d = await res.json();
                const req = d.data;
                const imgs = d.images;

                document.getElementById('actReqId').value = req.request_id;
                document.getElementById('actMax').value = req.best_price;
                document.getElementById('actDevName').value = `${req.brand_name} ${req.series_name} ${req.model_name}`;
                document.getElementById('actCustName').value = req.u_name;
                document.getElementById('hoReqId').innerText = req.request_id;
                document.getElementById('hoMaxPrice').innerText = Number(req.best_price).toLocaleString();
                document.getElementById('finalPriceInput').value = req.best_price;

                unlockHandoverUI();

                document.getElementById('hoImgFront').src = imgs.front ? 'data:image/jpeg;base64,'+imgs.front : '';
                document.getElementById('hoImgBack').src = imgs.back ? 'data:image/jpeg;base64,'+imgs.back : '';

                // Reset UI
                document.getElementById('otpSection').classList.add('hidden');
                document.getElementById('sendOtpBtn').classList.remove('hidden');
                document.getElementById('verifyBtn').classList.add('hidden');
                document.getElementById('otpInput').value = '';
                document.getElementById('upiInputBox').classList.add('hidden');
                document.getElementById('upiIdInput').value = '';
                document.getElementById('otpEmailDisplay').innerText = '...';

                const list = document.getElementById('hoChecklist');
                list.innerHTML = '';
                const condMap = {'screen_condition':'Screen','body_condition':'Body','camera_condition':'Camera','battery_condition':'Battery Health','has_charger_box':'Charger/Box'};

                for (const [key, label] of Object.entries(condMap)) {
                    let val = req[key];
                    if(key === 'has_charger_box') val = (val == 1) ? 'Yes' : 'No';
                    if(val) {
                        list.innerHTML += `
                        <label class="check-card cursor-pointer block">
                            <input type="checkbox" class="hidden peer" onchange="validateHandover()">
                            <div class="p-3 rounded-xl border border-slate-200 flex items-center gap-3 transition">
                                <div class="w-5 h-5 rounded border-2 border-slate-300 flex items-center justify-center icon opacity-0 transition bg-emerald-500 border-none text-white text-[10px]"><i class="fas fa-check"></i></div>
                                <div class="flex-1">
                                    <span class="text-[10px] font-bold text-slate-400 uppercase block">${label}</span>
                                    <span class="text-xs font-bold text-slate-700">${val.replace('?', '')}</span>
                                </div>
                            </div>
                        </label>`;
                    }
                }
                document.getElementById('hoLoader').classList.add('hidden');
                validateHandover();
            } catch(e) {
                showToast('Error Loading Data', 'error');
            }
        }

        function toggleUPI() {
            const method = document.querySelector('input[name="pay_method"]:checked').value;
            if(method === 'UPI') document.getElementById('upiInputBox').classList.remove('hidden');
            else document.getElementById('upiInputBox').classList.add('hidden');
        }

        function validateHandover() {
            const allCheckboxes = document.querySelectorAll('#hoChecklist input[type="checkbox"]');
            const checkedCheckboxes = document.querySelectorAll('#hoChecklist input[type="checkbox"]:checked');
            const isAllChecked = allCheckboxes.length > 0 && allCheckboxes.length === checkedCheckboxes.length;
            
            const priceVal = parseFloat(document.getElementById('finalPriceInput').value);
            const maxPrice = parseFloat(document.getElementById('actMax').value);
            const isPriceValid = priceVal > 0 && priceVal <= maxPrice;

            const paymentMethod = document.querySelector('input[name="pay_method"]:checked');
            let isMethodValid = !!paymentMethod;
            if (isMethodValid && paymentMethod.value === 'UPI') {
                const upiVal = document.getElementById('upiIdInput').value;
                const upiRegex = /^[\w.-]+@[\w.-]+$/; 
                if (!upiRegex.test(upiVal)) isMethodValid = false;
            }

            const priceWarning = document.getElementById('priceWarning');
            if (priceVal > maxPrice) {
                priceWarning.classList.remove('hidden'); priceWarning.classList.add('flex');
            } else {
                priceWarning.classList.add('hidden'); priceWarning.classList.remove('flex');
            }

            const btn = document.getElementById('sendOtpBtn');
            if (isAllChecked && isPriceValid && isMethodValid) {
                btn.disabled = false;
                btn.classList.remove('opacity-50', 'cursor-not-allowed');
                btn.innerHTML = '<span>Generate Verification OTP</span> <i class="fas fa-key text-xs"></i>';
            } else {
                btn.disabled = true;
                btn.classList.add('opacity-50', 'cursor-not-allowed');
                btn.innerHTML = '<span>Complete Steps to Unlock</span> <i class="fas fa-lock text-xs"></i>';
            }
        }

        function lockHandoverUI() {
            document.querySelectorAll('#hoChecklist input').forEach(el => el.disabled = true);
            document.getElementById('finalPriceInput').classList.add('locked-input');
            document.querySelectorAll('input[name="pay_method"]').forEach(el => el.disabled = true);
            document.getElementById('upiIdInput').classList.add('locked-input');
        }

        function unlockHandoverUI() {
            document.querySelectorAll('#hoChecklist input').forEach(el => el.disabled = false);
            document.getElementById('finalPriceInput').classList.remove('locked-input');
            document.querySelectorAll('input[name="pay_method"]').forEach(el => el.disabled = false);
            document.getElementById('upiIdInput').classList.remove('locked-input');
        }

        let timerInt;
        async function generateOTP() {
            const btn = document.getElementById('sendOtpBtn');
            btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending OTP...';

            const fd = new FormData();
            fd.append('action', 'generate_otp');
            fd.append('req_id', document.getElementById('actReqId').value);
            fd.append('price', document.getElementById('finalPriceInput').value);
            fd.append('method', document.querySelector('input[name="pay_method"]:checked').value);
            fd.append('upi_id', document.getElementById('upiIdInput').value);

            try {
                const res = await fetch('', {method:'POST', body:fd});
                // Check if response is JSON, otherwise throw error text
                const text = await res.text();
                let data;
                try {
                    data = JSON.parse(text);
                } catch (e) {
                    console.error("Server Response:", text);
                    throw new Error("Invalid Server Response");
                }

                if(data.success) {
                    showToast(data.msg);
                    lockHandoverUI(); 
                    btn.classList.add('hidden');
                    document.getElementById('otpSection').classList.remove('hidden');
                    document.getElementById('verifyBtn').classList.remove('hidden');
                    document.getElementById('otpEmailDisplay').innerText = data.masked_email;
                    startTimer();
                } else {
                    showToast(data.msg, 'error');
                    btn.disabled = false; btn.innerText = 'Generate Verification OTP';
                }
            } catch(e) { 
                console.error(e);
                showToast(e.message, 'error'); 
                btn.disabled = false;
                btn.innerHTML = '<span>Generate Verification OTP</span> <i class="fas fa-key text-xs"></i>';
            }
        }

        function startTimer() {
            let sec = 30;
            const span = document.getElementById('timer');
            const btn = document.getElementById('resendBtn');
            btn.disabled = true; btn.classList.add('text-slate-400'); btn.classList.remove('text-blue-600');
            
            clearInterval(timerInt);
            timerInt = setInterval(() => {
                sec--; span.innerText = sec;
                if(sec <= 0) {
                    clearInterval(timerInt);
                    btn.disabled = false; btn.classList.remove('text-slate-400'); btn.classList.add('text-blue-600');
                    btn.innerText = "Resend OTP";
                } else {
                    btn.innerHTML = `Resend in <span id="timer">${sec}</span>s`;
                }
            }, 1000);
        }

        async function resendOTP() {
            const btn = document.getElementById('resendBtn');
            btn.innerText = "Sending...";
            await generateOTP();
        }

        function openFinalConfirm() {
            const otp = document.getElementById('otpInput').value.trim();
            if(otp.length !== 6) { showToast('Enter 6-digit OTP', 'error'); return; }

            document.getElementById('fcDevice').innerText = document.getElementById('actDevName').value;
            document.getElementById('fcCustomer').innerText = document.getElementById('actCustName').value;
            
            let method = document.querySelector('input[name="pay_method"]:checked').value;
            if (method === 'UPI') {
                const upiVal = document.getElementById('upiIdInput').value;
                method = `UPI (${upiVal})`;
            } else if (method === 'Wallet') {
                method = 'GadgetGo Wallet';
            }
            document.getElementById('fcMethod').innerText = method;
            document.getElementById('fcPrice').innerText = '₹' + Number(document.getElementById('finalPriceInput').value).toLocaleString();
            document.getElementById('finalConfirmModal').classList.remove('hidden');
        }

        async function submitPickup() {
            const id = document.getElementById('actReqId').value;
            const otp = document.getElementById('otpInput').value.trim();
            
            const fd = new FormData();
            fd.append('action', 'complete_pickup');
            fd.append('req_id', id);
            fd.append('otp', otp);

            try {
                const res = await fetch('', {method:'POST', body:fd});
                const data = await res.json();
                if(data.success) {
                    closeModal('finalConfirmModal');
                    closeModal('handoverModal');
                    confetti({ particleCount: 150, spread: 70, origin: { y: 0.6 } });
                    showToast(data.msg);
                    setTimeout(() => location.reload(), 2000);
                } else {
                    showToast(data.msg, 'error');
                    closeModal('finalConfirmModal');
                }
            } catch(e) { showToast('System Error', 'error'); }
        }
    </script>
</body>
</html>