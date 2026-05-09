<?php
// ---------------------------------------------------------
// 1. CONFIGURATION & SESSION
// ---------------------------------------------------------
ob_start(); // Prevents PDF errors
session_start();

// Disable error display to user (keep log enabled)
ini_set('display_errors', 0);
error_reporting(E_ALL);

// Database Connection
$servername = "sql300.infinityfree.com";
$username = "if0_40366701";
$password = "V2rZOHQC5ML7yuN";
$dbname = "if0_40366701_go";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Connection Failed."); }
$conn->set_charset("utf8mb4");

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}
$user_id = $_SESSION['user_id'];

// ---------------------------------------------------------
// 2. PREMIUM PDF GENERATION HANDLER (TCPDF)
// ---------------------------------------------------------
if (isset($_GET['download_pdf']) && isset($_GET['id'])) {
    ob_clean();
    $req_id = (int)$_GET['id'];

    // Fetch Full Data with robust LEFT JOIN
    $sql = "SELECT sr.*, 
            b.brand_name, m.model_name, s.series_name, mv.ram, mv.rom, c.color_name, 
            a.add1, a.area, a.pincode,
            u.u_name, u.email, u.phone_no,
            e.name AS agent_name, e.phone AS agent_phone
            FROM sell_requests sr
            LEFT JOIN model_variants mv ON sr.variant_id = mv.variant_id
            LEFT JOIN models m ON mv.model_id = m.model_id
            LEFT JOIN series s ON m.series_id = s.series_id
            LEFT JOIN brands b ON s.brand_id = b.brand_id
            LEFT JOIN colors c ON sr.color_id = c.color_id
            LEFT JOIN `user` u ON sr.user_id = u.user_id
            LEFT JOIN address a ON sr.address_id = a.add_id
            LEFT JOIN employees e ON sr.employee_id = e.emp_id
            WHERE sr.request_id = ? AND sr.user_id = ?";
            
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $req_id, $user_id);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_assoc();

    // Fetch Images for PDF
    $imgSql = "SELECT image_type, image_data FROM sell_request_images WHERE request_id = ?";
    $imgStmt = $conn->prepare($imgSql);
    $imgStmt->bind_param("i", $req_id);
    $imgStmt->execute();
    $imgRes = $imgStmt->get_result();
    
    $frontImgHtml = '<span style="color:#94a3b8; font-size:9pt;">No Image Provided</span>';
    $backImgHtml = '<span style="color:#94a3b8; font-size:9pt;">No Image Provided</span>';

    while($imgRow = $imgRes->fetch_assoc()) {
        if (!empty($imgRow['image_data'])) {
            $base64 = base64_encode($imgRow['image_data']);
            $imgTag = '<img src="@' . $base64 . '" height="110" style="border:1px solid #e2e8f0; padding:5px;">';
            if($imgRow['image_type'] == 'front') $frontImgHtml = $imgTag;
            if($imgRow['image_type'] == 'back') $backImgHtml = $imgTag;
        }
    }

    if ($data) {
        $tcpdfPath = 'TCPDF-main/tcpdf.php';
        if (!file_exists($tcpdfPath)) { die("Error: TCPDF folder missing."); }
        require_once($tcpdfPath); 

        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('GadgetGo');
        $pdf->SetTitle('Sale_Receipt_GG-' . $req_id);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(15, 20, 15);
        $pdf->AddPage();
        $pdf->SetFont('helvetica', '', 10);

        // Safe Fallbacks for PDF Data
        $orderId = str_pad($req_id, 6, '0', STR_PAD_LEFT);
        $date = !empty($data['created_at']) ? date('d M Y, h:i A', strtotime($data['created_at'])) : 'Unknown Date';
        
        $brand = $data['brand_name'] ?? 'Unknown Brand';
        $model = $data['model_name'] ?? 'Unknown Model';
        $device = htmlspecialchars(trim("$brand $model"));
        
        $ram = $data['ram'] ?? '-';
        $rom = $data['rom'] ?? '-';
        $color = $data['color_name'] ?? 'Unknown Color';
        $specs = "$ram GB RAM / $rom GB / $color";
        
        $rawPrice = !empty($data['final_agreed_price']) && $data['final_agreed_price'] > 0 ? $data['final_agreed_price'] : ($data['best_price'] ?? 0);
        $price = number_format($rawPrice, 2);
        
        // Address Fallbacks
        $add1 = $data['add1'] ?? 'Address Not Provided';
        $areaPin = trim(($data['area'] ?? '') . ' ' . ($data['pincode'] ?? ''));
        $full_address = $add1 . (!empty($areaPin) ? ', ' . $areaPin : '');

        $html = '
        <table cellpadding="0" cellspacing="0" border="0" width="100%">
            <tr>
                <td width="50%">
                    <h1 style="color:#2563eb; font-size: 26pt; font-weight: bold; margin:0;">GadgetGo</h1>
                    <div style="color: #64748b; font-size: 9pt; margin-top: 5px;">
                        Premium Device Trade-In<br>
                        Support: care@gadgetgo.com<br>
                        GSTIN: 22AAAAA0000A1Z5
                    </div>
                </td>
                <td width="50%" align="right">
                    <h2 style="color: #0f172a; font-size: 20pt; margin:0; text-transform:uppercase;">Sale Receipt</h2>
                    <div style="color: #475569; font-size: 10pt; margin-top: 5px;">
                        <b>Request No:</b> GG-SELL-' . $orderId . '<br>
                        <b>Date:</b> ' . $date . '<br>
                        <b style="color: #059669;">Status: ' . strtoupper($data['payout_status'] ?? 'PENDING') . '</b>
                    </div>
                </td>
            </tr>
        </table>
        
        <br><br><br>
        
        <table width="100%" cellpadding="8" style="border: 1px solid #e2e8f0; background-color: #f8fafc;">
            <tr>
                <td width="50%" style="border-right: 1px solid #e2e8f0;">
                    <span style="color: #64748b; font-size: 8pt; font-weight: bold;">SELLER DETAILS:</span><br>
                    <b style="color: #0f172a; font-size: 11pt;">' . htmlspecialchars($data['u_name'] ?? 'Unknown Seller') . '</b><br>
                    <span style="color: #334155;">
                        ' . htmlspecialchars($full_address) . '<br>
                        <b>Phone:</b> ' . htmlspecialchars($data['phone_no'] ?? 'N/A') . '<br>
                        <b>Email:</b> ' . htmlspecialchars($data['email'] ?? 'N/A') . '
                    </span>
                </td>
                <td width="50%">
                    <span style="color: #64748b; font-size: 8pt; font-weight: bold;">DEVICE SPECIFICATIONS:</span><br>
                    <b style="color: #0f172a; font-size: 11pt;">' . $device . '</b><br>
                    <span style="color: #334155;">
                        <b>Configuration:</b> ' . $specs . '<br>
                        <b>Overall Condition:</b> ' . ($data['device_condition'] ?? 'Not Specified') . '<br>
                        <b>Charger Included:</b> ' . (!empty($data['has_charger_box']) ? 'Yes' : 'No') . '
                    </span>
                </td>
            </tr>
        </table>
        
        <br><br>
        <span style="color: #0f172a; font-size: 10pt; font-weight: bold; border-bottom: 2px solid #2563eb;">EVALUATION REPORT & IMAGES</span><br><br>
        
        <table width="100%" cellpadding="8" border="0">
            <tr>
                <td width="40%" align="center" style="background-color: #f8fafc; border: 1px solid #e2e8f0;">
                    ' . $frontImgHtml . '<br><br><b style="color: #475569;">Device Front View</b>
                </td>
                <td width="5%"></td>
                <td width="55%">
                    <table width="100%" cellpadding="6" style="border-collapse: collapse;">
                        <tr style="background-color: #2563eb; color: #ffffff; font-weight: bold;">
                            <td width="50%">Component</td>
                            <td width="50%">Condition Reported</td>
                        </tr>
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="color:#475569;">Screen/Display</td>
                            <td style="color:#0f172a; font-weight:bold;">' . ($data['screen_condition'] ?? 'Not Specified') . '</td>
                        </tr>
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="color:#475569;">Body/Housing</td>
                            <td style="color:#0f172a; font-weight:bold;">' . ($data['body_condition'] ?? 'Not Specified') . '</td>
                        </tr>
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="color:#475569;">Battery Health</td>
                            <td style="color:#0f172a; font-weight:bold;">' . ($data['battery_condition'] ?? 'Not Specified') . '</td>
                        </tr>
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="color:#475569;">Camera Module</td>
                            <td style="color:#0f172a; font-weight:bold;">' . ($data['camera_condition'] ?? 'Not Specified') . '</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
        
        <br><br>
        
        <table width="100%" cellpadding="8">
            <tr>
                <td width="55%">
                    <div style="color: #64748b; font-size: 8pt; line-height: 1.5;">
                        <b>Declaration:</b><br>
                        By proceeding with this sale, the seller confirms ownership of the device and ensures that all personal data has been erased. GadgetGo holds no liability for data left on traded devices.
                    </div>
                </td>
                <td width="45%">
                    <table width="100%" cellpadding="8" style="border: 1px solid #e2e8f0; background-color: #f8fafc;">
                        <tr>
                            <td width="50%" style="color: #475569; font-weight: bold;">Payout Status:</td>
                            <td width="50%" align="right" style="color: #0f172a; font-weight:bold;">' . ($data['payout_status'] ?? 'Pending') . '</td>
                        </tr>
                        <tr>
                            <td style="color: #475569; font-weight: bold;">Transaction Ref:</td>
                            <td align="right" style="color: #0f172a; font-size:9pt;">' . ($data['payment_reference'] ?? 'Awaiting Validation') . '</td>
                        </tr>
                        <tr style="background-color: #2563eb; color: #ffffff;">
                            <td style="font-weight: bold; font-size: 11pt;">Final Valuation:</td>
                            <td align="right" style="font-weight: bold; font-size: 14pt;">Rs. ' . $price . '</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>';

        $pdf->writeHTML($html, true, false, true, false, '');
        ob_end_clean();
        $pdf->Output('GadgetGo_SaleReceipt_' . $req_id . '.pdf', 'D'); 
        exit;
    }
}

// ---------------------------------------------------------
// 3. DELETE LOGIC (Only if No Agent Assigned)
// ---------------------------------------------------------
$msg = "";
$msg_type = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    $del_id = (int)$_POST['delete_id'];
    
    // Check if Agent Assigned
    $check = $conn->prepare("SELECT employee_id FROM sell_requests WHERE request_id = ? AND user_id = ?");
    $check->bind_param("ii", $del_id, $user_id);
    $check->execute();
    $res = $check->get_result();
    
    if($res->num_rows > 0) {
        $row = $res->fetch_assoc();
        // Allow delete only if employee_id is NULL or 0
        if (empty($row['employee_id']) || $row['employee_id'] == 0) { 
            $conn->query("DELETE FROM sell_request_images WHERE request_id = $del_id");
            $conn->query("DELETE FROM sell_requests WHERE request_id = $del_id");
            $msg = "Sale request has been successfully withdrawn.";
            $msg_type = "success";
        } else {
            $msg = "Withdrawal denied. A GadgetGo agent is already processing this request.";
            $msg_type = "error";
        }
    }
}

// ---------------------------------------------------------
// 4. FETCH ALL DATA (LEFT JOIN = SHOW ALL INCLUDING MISSING DATA)
// ---------------------------------------------------------
$sql = "
    SELECT sr.*, 
           b.brand_name, m.model_name, s.series_name, mv.ram, mv.rom, c.color_name,
           a.add1, a.area, a.pincode, 
           e.name AS agent_name, e.phone AS agent_phone
    FROM sell_requests sr
    LEFT JOIN model_variants mv ON sr.variant_id = mv.variant_id
    LEFT JOIN models m ON mv.model_id = m.model_id
    LEFT JOIN series s ON m.series_id = s.series_id
    LEFT JOIN brands b ON s.brand_id = b.brand_id
    LEFT JOIN colors c ON sr.color_id = c.color_id
    LEFT JOIN address a ON sr.address_id = a.add_id
    LEFT JOIN employees e ON sr.employee_id = e.emp_id
    LEFT JOIN `user` u ON sr.user_id = u.user_id
    WHERE sr.user_id = ?
    ORDER BY sr.created_at DESC
";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$requests = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// THEME / BADGE LOGIC WITH SAFE FALLBACKS
function getStatusTheme($req) {
    $payout = $req['payout_status'] ?? '';
    $logistics = $req['logistics_status'] ?? '';
    $employee = $req['employee_id'] ?? null;

    if ($payout === 'Paid') {
        return ['bg' => 'bg-emerald-500', 'text' => 'text-emerald-700', 'light' => 'bg-emerald-50', 'border' => 'border-emerald-200', 'icon' => 'fa-check-circle', 'label' => 'Payment Complete'];
    } 
    elseif ($logistics === 'Picked Up') {
        return ['bg' => 'bg-blue-500', 'text' => 'text-blue-700', 'light' => 'bg-blue-50', 'border' => 'border-blue-200', 'icon' => 'fa-box-open', 'label' => 'Picked Up'];
    }
    elseif (!empty($employee)) {
        return ['bg' => 'bg-purple-500', 'text' => 'text-purple-700', 'light' => 'bg-purple-50', 'border' => 'border-purple-200', 'icon' => 'fa-shipping-fast', 'label' => 'Agent Assigned'];
    } 
    else {
        return ['bg' => 'bg-amber-500', 'text' => 'text-amber-700', 'light' => 'bg-amber-50', 'border' => 'border-amber-200', 'icon' => 'fa-clock', 'label' => 'Evaluating / Incomplete'];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Sell Orders | GadgetGo Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['"Outfit"', 'sans-serif'] },
                    colors: { brand: { 50: '#eff6ff', 100: '#dbeafe', 500: '#3b82f6', 600: '#2563eb', 700: '#1d4ed8', 900: '#1e3a8a', 950: '#172554' } }
                }
            }
        }
    </script>
    <style>
        body { background-color: #f1f5f9; }
        .dashed-line { background-image: linear-gradient(to right, #cbd5e1 50%, rgba(255,255,255,0) 0%); background-position: bottom; background-size: 10px 2px; background-repeat: repeat-x; }
        .condition-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem; }
        @media (max-width: 640px) { .condition-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body class="flex flex-col min-h-screen text-slate-900 antialiased selection:bg-brand-500 selection:text-white">

    <?php include 'profile_header.php'; ?>

    <main class="flex-grow pt-24 sm:pt-32 pb-16 px-4 sm:px-6 lg:px-8 max-w-7xl mx-auto w-full">
        
        <!-- Page Header -->
        <div class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-10 sm:mb-16">
            <div>
                <h1 class="text-3xl sm:text-5xl font-black text-slate-900 tracking-tight">Sell Orders Dashboard</h1>
                <p class="text-slate-500 mt-2 sm:mt-3 font-medium text-lg">Track the evaluation and payout of all your device requests.</p>
            </div>
            <a href="sell_p.php" class="bg-brand-600 hover:bg-brand-700 text-white px-6 py-3.5 rounded-2xl font-black tracking-widest uppercase text-sm shadow-xl shadow-brand-500/30 transition-all hover:-translate-y-1 flex items-center gap-3 w-fit">
                <i class="fas fa-plus"></i> Sell Another Device
            </a>
        </div>

        <!-- Alert Message -->
        <?php if ($msg): ?>
            <div class="mb-10 p-5 rounded-2xl flex items-start gap-4 shadow-sm <?php echo $msg_type == 'success' ? 'bg-emerald-50 border-2 border-emerald-100' : 'bg-rose-50 border-2 border-rose-100'; ?>">
                <div class="w-10 h-10 rounded-full flex items-center justify-center shrink-0 <?php echo $msg_type == 'success' ? 'bg-emerald-200 text-emerald-700' : 'bg-rose-200 text-rose-700'; ?>">
                    <i class="fas <?php echo $msg_type == 'success' ? 'fa-check' : 'fa-exclamation'; ?> text-lg"></i>
                </div>
                <div>
                    <h4 class="font-bold text-slate-900 <?php echo $msg_type == 'success' ? 'text-emerald-900' : 'text-rose-900'; ?>"><?php echo $msg_type == 'success' ? 'Action Successful' : 'Action Denied'; ?></h4>
                    <p class="font-medium <?php echo $msg_type == 'success' ? 'text-emerald-700' : 'text-rose-700'; ?>"><?php echo htmlspecialchars($msg ?? ''); ?></p>
                </div>
            </div>
        <?php endif; ?>

        <?php if (empty($requests)): ?>
            <!-- Premium Empty State -->
            <div class="flex flex-col items-center justify-center py-24 sm:py-32 text-center bg-white rounded-[3rem] border border-slate-200 shadow-sm mx-auto w-full">
                <div class="w-32 h-32 sm:w-40 sm:h-40 bg-slate-50 rounded-full flex items-center justify-center mb-8 shadow-inner relative">
                    <i class="fa-solid fa-mobile-screen-button text-5xl sm:text-6xl text-slate-300"></i>
                    <i class="fa-solid fa-arrow-right-arrow-left absolute -bottom-2 -right-2 text-2xl text-brand-400 bg-white rounded-full p-2 shadow-md"></i>
                </div>
                <h2 class="text-3xl font-extrabold text-slate-900">No Devices Traded Yet</h2>
                <p class="text-slate-500 mt-3 mb-10 max-w-md font-medium text-lg leading-relaxed">Turn your old tech into cash. Start by getting a free valuation for your device today.</p>
                <a href="sell_p.php" class="px-10 py-5 bg-slate-900 text-white font-black uppercase tracking-widest text-sm rounded-2xl hover:bg-slate-800 shadow-xl shadow-slate-900/20 transition-all hover:-translate-y-1">
                    Get Free Valuation
                </a>
            </div>
        <?php else: ?>

            <div class="space-y-12">
                <?php 
                foreach ($requests as $req): 
                    // Robust Data Prep - Handling missing information securely
                    $brand = $req['brand_name'] ?? 'Unknown Brand';
                    $model = $req['model_name'] ?? 'Unknown Model';
                    $series = $req['series_name'] ?? '';
                    $fullDeviceName = trim(preg_replace('/\s+/', ' ', "$brand $series $model"));
                    
                    $ram = $req['ram'] ?? '-';
                    $rom = $req['rom'] ?? '-';
                    $color = $req['color_name'] ?? '-';
                    $specs = "$ram GB RAM | $rom GB Storage | $color";
                    
                    $finalAmt = (!empty($req['final_agreed_price']) && $req['final_agreed_price'] > 0) ? $req['final_agreed_price'] : ($req['best_price'] ?? 0);
                    $priceLabel = (!empty($req['final_agreed_price']) && $req['final_agreed_price'] > 0) ? "Final Deal Valuation" : "Estimated Up to";
                    
                    // Status & Actions
                    $agentAssigned = !empty($req['employee_id']);
                    $can_delete = !$agentAssigned; 
                    $isPaid = (($req['payout_status'] ?? '') === 'Paid');
                    $canCall = $agentAssigned && ($req['logistics_status'] ?? '') != 'Picked Up' && ($req['logistics_status'] ?? '') != 'Completed';
                    
                    $theme = getStatusTheme($req);

                    // Date Fallback
                    $createdAt = !empty($req['created_at']) ? date('d M Y, h:i A', strtotime($req['created_at'])) : 'Date Unknown';

                    // Images Fallbacks
                    $imgSql = "SELECT image_type, image_data FROM sell_request_images WHERE request_id = ?";
                    $imgStmt = $conn->prepare($imgSql);
                    $imgStmt->bind_param("i", $req['request_id']);
                    $imgStmt->execute();
                    $imgRes = $imgStmt->get_result();
                    $frontImg = null; $backImg = null;
                    while($r = $imgRes->fetch_assoc()){
                        if($r['image_type']=='front' && !empty($r['image_data'])) $frontImg = "data:image/jpeg;base64," . base64_encode($r['image_data']);
                        if($r['image_type']=='back' && !empty($r['image_data'])) $backImg = "data:image/jpeg;base64," . base64_encode($r['image_data']);
                    }
                    
                    // Address fallbacks
                    $addressLine1 = !empty($req['add1']) ? $req['add1'] : 'Address Details Not Provided';
                    $addressLine2 = trim(($req['area'] ?? '') . ' ' . ($req['pincode'] ?? ''));
                    if (empty($addressLine2) && empty($req['add1'])) $addressLine2 = 'Please update your request';

                    $safeName = addslashes($fullDeviceName);
                    $safePrice = number_format($finalAmt, 2);
                    $safeImg = $frontImg ? $frontImg : "https://placehold.co/300x300/f8fafc/94a3b8?text=No+Image";
                ?>

                <!-- FULL DASHBOARD CARD -->
                <div class="bg-white rounded-[2rem] sm:rounded-[3rem] shadow-xl shadow-slate-200/50 border border-slate-200 overflow-hidden">
                    
                    <!-- 1. Card Header -->
                    <div class="bg-slate-900 px-6 sm:px-10 py-6 sm:py-8 flex flex-col md:flex-row md:items-center justify-between gap-6 relative overflow-hidden">
                        <div class="absolute -right-10 -top-10 w-40 h-40 bg-white/5 rounded-full blur-2xl"></div>
                        <div class="absolute -left-10 -bottom-10 w-40 h-40 bg-brand-500/20 rounded-full blur-2xl"></div>
                        
                        <div class="relative z-10 flex items-center gap-5">
                            <div class="w-14 h-14 rounded-2xl bg-white/10 border border-white/20 flex items-center justify-center text-white backdrop-blur-md">
                                <i class="fa-solid fa-mobile-retro text-2xl"></i>
                            </div>
                            <div>
                                <p class="text-brand-400 font-bold text-sm tracking-widest uppercase mb-1">Sell Request</p>
                                <h2 class="text-2xl sm:text-3xl font-black text-white">GG-SELL-<?php echo str_pad($req['request_id'], 6, '0', STR_PAD_LEFT); ?></h2>
                            </div>
                        </div>
                        
                        <div class="relative z-10 flex flex-wrap items-center gap-4 sm:gap-8">
                            <div>
                                <p class="text-slate-400 font-bold text-xs tracking-widest uppercase mb-1">Date Submitted</p>
                                <p class="text-white font-bold text-lg"><?php echo $createdAt; ?></p>
                            </div>
                            <div class="px-5 py-2.5 rounded-xl <?php echo $theme['light']; ?> <?php echo $theme['border']; ?> border flex items-center gap-2">
                                <span class="w-2 h-2 rounded-full <?php echo $theme['bg']; ?> <?php if(!$isPaid && $theme['label'] !== 'Evaluating / Incomplete') echo 'animate-ping'; ?>"></span>
                                <span class="text-sm font-black uppercase tracking-widest <?php echo $theme['text']; ?>"><?php echo $theme['label']; ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- 2. Card Body Grid -->
                    <div class="p-6 sm:p-10 grid grid-cols-1 lg:grid-cols-12 gap-10">
                        
                        <!-- LEFT PANEL: Device & Condition (Takes up 7 columns) -->
                        <div class="lg:col-span-7 space-y-10">
                            
                            <!-- Device Header & Images -->
                            <div class="flex flex-col sm:flex-row gap-6 sm:gap-8 items-start sm:items-center">
                                <!-- Image Group -->
                                <div class="flex gap-3 shrink-0">
                                    <div class="w-24 h-24 sm:w-32 sm:h-32 bg-slate-50 rounded-2xl border-2 border-slate-100 flex items-center justify-center relative overflow-hidden group">
                                        <?php if($frontImg): ?>
                                            <img src="<?php echo $frontImg; ?>" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500">
                                        <?php else: ?>
                                            <i class="fa-solid fa-image text-3xl text-slate-300"></i>
                                        <?php endif; ?>
                                        <div class="absolute bottom-0 inset-x-0 bg-slate-900/60 backdrop-blur-sm py-1 text-center text-[10px] font-bold text-white uppercase tracking-widest">Front</div>
                                    </div>
                                    <div class="w-24 h-24 sm:w-32 sm:h-32 bg-slate-50 rounded-2xl border-2 border-slate-100 flex items-center justify-center relative overflow-hidden group">
                                        <?php if($backImg): ?>
                                            <img src="<?php echo $backImg; ?>" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500">
                                        <?php else: ?>
                                            <i class="fa-solid fa-image text-3xl text-slate-300"></i>
                                        <?php endif; ?>
                                        <div class="absolute bottom-0 inset-x-0 bg-slate-900/60 backdrop-blur-sm py-1 text-center text-[10px] font-bold text-white uppercase tracking-widest">Back</div>
                                    </div>
                                </div>
                                
                                <!-- Title & Price -->
                                <div class="w-full">
                                    <h3 class="text-2xl font-black text-slate-900 mb-2 leading-tight"><?php echo htmlspecialchars($fullDeviceName); ?></h3>
                                    <p class="text-sm font-medium text-slate-500 mb-4"><?php echo htmlspecialchars($specs); ?></p>
                                    
                                    <div class="bg-brand-50 border border-brand-100 rounded-2xl p-4 w-fit">
                                        <p class="text-xs font-black text-brand-600 uppercase tracking-widest mb-1"><?php echo $priceLabel; ?></p>
                                        <p class="text-3xl font-black text-brand-700 tracking-tighter">₹<?php echo number_format($finalAmt, 2); ?></p>
                                    </div>
                                </div>
                            </div>

                            <!-- Detailed Condition Matrix -->
                            <div>
                                <h4 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-4 border-b border-slate-100 pb-2">Device Condition Matrix</h4>
                                <div class="condition-grid">
                                    <div class="bg-white border border-slate-200 rounded-xl p-3 flex justify-between items-center">
                                        <span class="text-sm font-bold text-slate-500">Overall State</span>
                                        <span class="text-sm font-black text-slate-900"><?php echo htmlspecialchars($req['device_condition'] ?? 'Not Specified'); ?></span>
                                    </div>
                                    <div class="bg-white border border-slate-200 rounded-xl p-3 flex justify-between items-center">
                                        <span class="text-sm font-bold text-slate-500">Display / Screen</span>
                                        <span class="text-sm font-black text-slate-900"><?php echo htmlspecialchars($req['screen_condition'] ?? 'Not Specified'); ?></span>
                                    </div>
                                    <div class="bg-white border border-slate-200 rounded-xl p-3 flex justify-between items-center">
                                        <span class="text-sm font-bold text-slate-500">Body / Housing</span>
                                        <span class="text-sm font-black text-slate-900"><?php echo htmlspecialchars($req['body_condition'] ?? 'Not Specified'); ?></span>
                                    </div>
                                    <div class="bg-white border border-slate-200 rounded-xl p-3 flex justify-between items-center">
                                        <span class="text-sm font-bold text-slate-500">Battery Health</span>
                                        <span class="text-sm font-black text-slate-900"><?php echo htmlspecialchars($req['battery_condition'] ?? 'Not Specified'); ?></span>
                                    </div>
                                    <div class="bg-white border border-slate-200 rounded-xl p-3 flex justify-between items-center">
                                        <span class="text-sm font-bold text-slate-500">Camera Module</span>
                                        <span class="text-sm font-black text-slate-900"><?php echo htmlspecialchars($req['camera_condition'] ?? 'Not Specified'); ?></span>
                                    </div>
                                    <div class="bg-white border border-slate-200 rounded-xl p-3 flex justify-between items-center">
                                        <span class="text-sm font-bold text-slate-500">Charger / Box</span>
                                        <span class="text-sm font-black text-slate-900"><?php echo !empty($req['has_charger_box']) ? 'Included' : 'Not Included'; ?></span>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Address -->
                            <div>
                                <h4 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-3">Pickup Address</h4>
                                <div class="bg-slate-50 rounded-2xl p-5 border border-slate-100 flex items-start gap-4">
                                    <i class="fa-solid fa-map-location-dot text-xl text-slate-400 pt-1"></i>
                                    <p class="text-sm font-medium text-slate-600 leading-relaxed">
                                        <?php echo htmlspecialchars($addressLine1); ?><br>
                                        <?php echo htmlspecialchars($addressLine2); ?>
                                    </p>
                                </div>
                            </div>

                        </div>

                        <!-- RIGHT PANEL: Agent, Payment & Actions (Takes up 5 columns) -->
                        <div class="lg:col-span-5 flex flex-col gap-6">
                            
                            <!-- Agent Card -->
                            <div class="bg-white rounded-3xl p-6 sm:p-8 border-2 border-slate-100 shadow-lg shadow-slate-100/50">
                                <div class="w-12 h-12 rounded-full bg-indigo-50 text-indigo-600 flex items-center justify-center mb-5">
                                    <i class="fa-solid fa-user-tie text-xl"></i>
                                </div>
                                <h4 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-4">Assigned Agent</h4>
                                
                                <?php if($agentAssigned): ?>
                                    <p class="font-black text-slate-900 text-xl mb-1"><?php echo htmlspecialchars($req['agent_name'] ?? 'Agent Assigned'); ?></p>
                                    <p class="text-slate-500 font-medium text-sm mb-6">Will contact you for device evaluation and pickup.</p>
                                    
                                    <?php if($canCall && !empty($req['agent_phone'])): ?>
                                        <a href="tel:<?php echo $req['agent_phone']; ?>" class="w-full flex items-center justify-center gap-3 bg-indigo-600 hover:bg-indigo-700 text-white py-4 rounded-2xl font-black uppercase tracking-widest text-sm transition-all shadow-lg shadow-indigo-500/30">
                                            <i class="fa-solid fa-phone"></i> Call Agent
                                        </a>
                                    <?php else: ?>
                                        <div class="w-full flex items-center justify-center gap-2 bg-slate-100 text-slate-400 py-3.5 rounded-2xl font-bold uppercase tracking-widest text-xs">
                                            <i class="fa-solid fa-check"></i> Pickup Completed
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <div class="py-6 text-center border-2 border-dashed border-slate-200 rounded-2xl">
                                        <i class="fa-solid fa-hourglass-half text-2xl text-slate-300 mb-2"></i>
                                        <p class="font-bold text-slate-600 text-sm">Awaiting Agent Assignment</p>
                                        <p class="text-xs text-slate-400 mt-1">Usually takes 1-2 hours</p>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- Payment Card -->
                            <div class="bg-slate-900 rounded-3xl p-6 sm:p-8 text-white relative overflow-hidden shadow-xl">
                                <i class="fa-solid fa-money-bill-transfer absolute -right-4 -bottom-4 text-8xl text-white/5 rotate-12"></i>
                                <h4 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-5 relative z-10">Payout Information</h4>
                                
                                <div class="space-y-4 relative z-10">
                                    <div class="flex justify-between items-center border-b border-white/10 pb-4">
                                        <span class="text-sm font-medium text-slate-400">Status</span>
                                        <?php if($isPaid): ?>
                                            <span class="bg-emerald-500/20 text-emerald-400 border border-emerald-500/30 font-black px-3 py-1 rounded-lg text-[10px] uppercase tracking-widest"><i class="fa-solid fa-check mr-1"></i> Transferred</span>
                                        <?php else: ?>
                                            <span class="bg-amber-500/20 text-amber-400 border border-amber-500/30 font-black px-3 py-1 rounded-lg text-[10px] uppercase tracking-widest"><i class="fa-solid fa-clock mr-1"></i> Pending Verification</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="flex justify-between items-center text-sm">
                                        <span class="text-slate-400">Method</span>
                                        <span class="font-bold"><?php echo htmlspecialchars($req['payment_method'] ?? 'UPI / Bank Transfer'); ?></span>
                                    </div>
                                    <div class="flex justify-between items-center text-sm">
                                        <span class="text-slate-400">Reference ID</span>
                                        <span class="font-mono text-xs font-bold text-brand-300"><?php echo htmlspecialchars($req['payment_reference'] ?? 'Awaiting Validation'); ?></span>
                                    </div>
                                </div>
                            </div>

                            <!-- Actions -->
                            <div class="flex gap-4 mt-auto">
                                <a href="?download_pdf=1&id=<?php echo $req['request_id']; ?>" target="_blank" class="flex-1 flex flex-col items-center justify-center gap-1 bg-white border-2 border-slate-200 hover:border-brand-500 text-slate-700 hover:text-brand-600 py-4 rounded-2xl font-black uppercase tracking-widest text-xs transition-colors shadow-sm group">
                                    <i class="fa-solid fa-file-pdf text-lg text-slate-400 group-hover:text-brand-500 mb-1"></i>
                                    Download PDF
                                </a>
                                
                                <?php if ($can_delete): ?>
                                    <button onclick="openCancelModal('<?php echo $req['request_id']; ?>', '<?php echo $safeName; ?>', '<?php echo $safePrice; ?>', '<?php echo $safeImg; ?>')" class="flex-1 flex flex-col items-center justify-center gap-1 bg-white border-2 border-rose-100 hover:border-rose-500 hover:bg-rose-50 text-rose-600 py-4 rounded-2xl font-black uppercase tracking-widest text-xs transition-colors shadow-sm">
                                        <i class="fa-solid fa-trash-can text-lg mb-1"></i>
                                        Withdraw
                                    </button>
                                <?php else: ?>
                                    <div class="flex-1 flex flex-col items-center justify-center gap-1 bg-slate-50 border-2 border-slate-100 text-slate-400 py-4 rounded-2xl font-black uppercase tracking-widest text-xs opacity-70 cursor-not-allowed" title="Agent assigned. Cannot withdraw.">
                                        <i class="fa-solid fa-lock text-lg mb-1"></i>
                                        Locked
                                    </div>
                                <?php endif; ?>
                            </div>

                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

        <?php endif; ?>
    </main>

    <!-- PREMIUM CANCEL MODAL -->
    <div id="cancelModal" class="fixed inset-0 z-[100] hidden">
        <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-md transition-opacity" onclick="closeCancelModal()"></div>
        <div class="relative min-h-screen flex items-center justify-center p-4">
            <div class="bg-white w-full max-w-md rounded-[2.5rem] shadow-2xl p-8 relative z-10 transform transition-all">
                
                <div class="absolute -top-12 left-1/2 -translate-x-1/2 w-24 h-24 bg-white rounded-full p-2 shadow-xl">
                    <div class="w-full h-full bg-rose-50 rounded-full flex items-center justify-center border-2 border-rose-100 text-rose-500 text-3xl">
                        <i class="fas fa-triangle-exclamation"></i>
                    </div>
                </div>

                <div class="text-center mt-10 mb-8">
                    <h3 class="text-2xl font-black text-slate-900 mb-2">Withdraw Request?</h3>
                    <p class="text-sm text-slate-500 font-medium px-4">Are you sure you want to cancel selling this device? This action is permanent.</p>
                </div>
                
                <div class="bg-slate-50 border-2 border-slate-100 rounded-2xl p-4 flex gap-5 mb-8">
                    <div class="w-20 h-20 bg-white border border-slate-200 rounded-xl flex flex-shrink-0 items-center justify-center p-2 relative overflow-hidden">
                        <img id="modalImg" src="" class="w-full h-full object-contain">
                    </div>
                    <div class="flex flex-col justify-center">
                        <div id="modalName" class="font-black text-slate-800 text-base leading-tight mb-2"></div>
                        <div class="bg-rose-100 text-rose-700 text-[10px] font-black uppercase tracking-widest px-2 py-1 rounded w-fit">Valued at ₹<span id="modalPrice"></span></div>
                    </div>
                </div>
                
                <form method="POST" class="w-full">
                    <input type="hidden" name="delete_id" id="modalDeleteId">
                    <div class="flex flex-col gap-3">
                        <button type="submit" class="w-full py-4 rounded-2xl bg-rose-600 hover:bg-rose-700 text-white font-black uppercase tracking-widest text-sm shadow-xl shadow-rose-500/30 transition-all active:scale-95">Yes, Withdraw Request</button>
                        <button type="button" onclick="closeCancelModal()" class="w-full py-4 rounded-2xl border-2 border-slate-200 text-slate-600 font-black uppercase tracking-widest text-sm hover:bg-slate-50 hover:text-slate-900 transition-colors">No, Keep It</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <?php include 'footer.php'; ?>

    <script>
        function openCancelModal(id, name, price, img) {
            document.getElementById('modalDeleteId').value = id;
            document.getElementById('modalName').textContent = name;
            document.getElementById('modalPrice').textContent = price;
            
            const imgElem = document.getElementById('modalImg');
            if(img && img !== '' && !img.includes('No+Image')) { 
                imgElem.src = img; 
                imgElem.style.display = 'block'; 
            } else { 
                imgElem.style.display = 'none'; 
            }
            
            const modal = document.getElementById('cancelModal');
            modal.classList.remove('hidden');
            // Small delay for entrance animation
            setTimeout(() => {
                modal.querySelector('.bg-white').classList.add('scale-100');
                modal.querySelector('.bg-white').classList.remove('scale-95', 'opacity-0');
            }, 10);
        }

        function closeCancelModal() {
            const modal = document.getElementById('cancelModal');
            modal.querySelector('.bg-white').classList.remove('scale-100');
            modal.querySelector('.bg-white').classList.add('scale-95', 'opacity-0');
            setTimeout(() => {
                modal.classList.add('hidden');
            }, 200);
        }
    </script>
</body>
</html>