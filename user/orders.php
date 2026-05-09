<?php
// -------------------------------------------------------------------------
// 1. SESSION & DATABASE SETUP
// -------------------------------------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Database Connection
try {
    $db = new PDO('mysql:host=sql300.infinityfree.com;dbname=if0_40366701_go', 'if0_40366701', 'V2rZOHQC5ML7yuN');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

$user_id = (int)$_SESSION['user_id'];

// Fetch User Info
$stmt = $db->prepare("SELECT u_name, email, phone_no, city FROM user WHERE user_id = ?");
$stmt->execute([$user_id]);
$user_info = $stmt->fetch();

// -------------------------------------------------------------------------
// 2. PREMIUM INVOICE GENERATION (TCPDF) - MATCHING UI STYLE
// -------------------------------------------------------------------------
if (isset($_GET['download_bill'])) {
    if (!file_exists('TCPDF-main/tcpdf.php')) {
        die("Error: TCPDF library not found.");
    }
    require_once 'TCPDF-main/tcpdf.php';

    $order_id = (int)$_GET['download_bill'];

    // Fetch Full Order Details for PDF
    $stmt = $db->prepare("
        SELECT o.order_id, o.total_amount, o.order_date, o.status, o.subtotal_amount, o.discount_amount,
               dc.coupon_code,
               oi.quantity, oi.unit_price, 
               d.brand, d.model_name, di.color, di.ram, di.storage,
               p.payment_id, p.status AS payment_status, p.payment_date,
               u.u_name, u.email, u.phone_no, 
               CONCAT(a.add1, ', ', a.add2) AS address_line1,
               CONCAT(a.area, ', ', u.city, ' - ', a.pincode) AS address_line2
        FROM orders o
        JOIN user u ON o.user_id = u.user_id
        JOIN address a ON o.add_id = a.add_id
        JOIN order_items oi ON o.order_id = oi.order_id
        JOIN device d ON oi.device_id = d.device_id
        JOIN device_info di ON oi.variant_id = di.device_info_id
        LEFT JOIN discounts_and_coupons dc ON o.coupon_id = dc.coupon_id
        JOIN payment p ON o.order_id = p.order_id
        WHERE o.user_id = ? AND o.order_id = ?
    ");
    $stmt->execute([$user_id, $order_id]);
    $result = $stmt->fetchAll();

    if (empty($result)) die("Order not found or unauthorized.");

    $row1 = $result[0];

    // --- PDF Configuration ---
    $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
    $pdf->SetCreator('GadgetGo System');
    $pdf->SetTitle('Invoice_GG-ORD-' . $order_id);
    $pdf->SetMargins(15, 20, 15);
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetAutoPageBreak(true, 15);
    $pdf->AddPage();
    $pdf->SetFont('helvetica', '', 10);

    // Build the Premium HTML for TCPDF
    $html = '
    <table cellpadding="0" cellspacing="0" border="0" width="100%">
        <tr>
            <td width="50%">
                <h1 style="color:#2563eb; font-size: 26pt; font-weight: bold; margin:0;">GadgetGo</h1>
                <div style="color: #64748b; font-size: 9pt; margin-top: 5px;">
                    Premium Tech Marketplace<br>
                    Support: care@gadgetgo.com<br>
                    GSTIN: 22AAAAA0000A1Z5
                </div>
            </td>
            <td width="50%" align="right">
                <h2 style="color: #0f172a; font-size: 22pt; margin:0;">TAX INVOICE</h2>
                <div style="color: #475569; font-size: 10pt; margin-top: 5px;">
                    <b>Invoice No:</b> GG-INV-' . $order_id . '<br>
                    <b>Order Date:</b> ' . date('d M Y, h:i A', strtotime($row1['order_date'])) . '<br>
                    <b style="color: #059669;">Status: ' . strtoupper($row1['status']) . '</b>
                </div>
            </td>
        </tr>
    </table>
    
    <br><br><br>
    
    <table width="100%" cellpadding="8" style="border: 1px solid #e2e8f0; background-color: #f8fafc;">
        <tr>
            <td width="50%" style="border-right: 1px solid #e2e8f0;">
                <span style="color: #64748b; font-size: 8pt; font-weight: bold;">BILLED & SHIPPED TO:</span><br>
                <b style="color: #0f172a; font-size: 11pt;">' . htmlspecialchars($row1['u_name']) . '</b><br>
                <span style="color: #334155;">
                    ' . htmlspecialchars($row1['address_line1']) . '<br>
                    ' . htmlspecialchars($row1['address_line2']) . '<br>
                    <b>Phone:</b> ' . htmlspecialchars($row1['phone_no']) . '<br>
                    <b>Email:</b> ' . htmlspecialchars($row1['email']) . '
                </span>
            </td>
            <td width="50%">
                <span style="color: #64748b; font-size: 8pt; font-weight: bold;">PAYMENT DETAILS:</span><br>
                <span style="color: #334155;">
                    <b>Transaction ID:</b> ' . htmlspecialchars($row1['payment_id']) . '<br>
                    <b>Payment Date:</b> ' . date('d M Y, h:i A', strtotime($row1['payment_date'] ?? $row1['order_date'])) . '<br>
                    <b>Method:</b> Secure Online Payment<br>
                    <b>Status:</b> <span style="color: #059669; font-weight: bold;">SUCCESS</span>
                </span>
            </td>
        </tr>
    </table>
    
    <br><br><br>
    
    <table width="100%" cellpadding="10" border="0">
        <tr style="background-color: #2563eb; color: #ffffff; font-weight: bold;">
            <th width="8%" align="center">#</th>
            <th width="45%">Item Description & Specifications</th>
            <th width="12%" align="center">Qty</th>
            <th width="17%" align="right">Unit Price</th>
            <th width="18%" align="right">Total</th>
        </tr>';
    
    $idx = 1;
    foreach ($result as $item) {
        $item_total = $item['quantity'] * $item['unit_price'];
        $html .= '
        <tr style="border-bottom: 1px solid #cbd5e1;">
            <td align="center" style="border-bottom: 1px solid #e2e8f0; color: #475569;">' . $idx++ . '</td>
            <td style="border-bottom: 1px solid #e2e8f0;">
                <b style="color: #0f172a;">' . htmlspecialchars($item['brand'] . ' ' . $item['model_name']) . '</b><br>
                <span style="color: #64748b; font-size: 8pt;">Variant: ' . $item['ram'] . 'GB RAM | ' . $item['storage'] . 'GB | ' . $item['color'] . '</span>
            </td>
            <td align="center" style="border-bottom: 1px solid #e2e8f0; color: #0f172a;">' . $item['quantity'] . '</td>
            <td align="right" style="border-bottom: 1px solid #e2e8f0; color: #0f172a;">Rs. ' . number_format($item['unit_price'], 2) . '</td>
            <td align="right" style="border-bottom: 1px solid #e2e8f0; color: #0f172a; font-weight: bold;">Rs. ' . number_format($item_total, 2) . '</td>
        </tr>';
    }
    
    $html .= '</table>
    
    <br><br>
    
    <table width="100%" cellpadding="6">
        <tr>
            <td width="55%">
                <div style="color: #64748b; font-size: 8pt; line-height: 1.5;">
                    <b>Terms & Conditions:</b><br>
                    1. This is a computer-generated invoice and does not require a physical signature.<br>
                    2. Standard 1-year brand warranty applies to all devices from the date of purchase.<br>
                    3. For return policies, please visit gadgetgo.com/returns within 7 days.
                </div>
            </td>
            <td width="45%">
                <table width="100%" cellpadding="6" style="border: 1px solid #e2e8f0; background-color: #f8fafc;">
                    <tr>
                        <td width="50%" style="color: #475569; font-weight: bold;">Subtotal:</td>
                        <td width="50%" align="right" style="color: #0f172a;">Rs. ' . number_format($row1['subtotal_amount'], 2) . '</td>
                    </tr>';
                    
    if ($row1['discount_amount'] > 0) {
        $html .= '
                    <tr>
                        <td style="color: #059669; font-weight: bold;">Discount Applied:</td>
                        <td align="right" style="color: #059669;">- Rs. ' . number_format($row1['discount_amount'], 2) . '</td>
                    </tr>';
    }
    
    $html .= '
                    <tr>
                        <td style="color: #475569; font-weight: bold;">Shipping Fee:</td>
                        <td align="right" style="color: #059669; font-weight: bold;">FREE</td>
                    </tr>
                    <tr style="background-color: #2563eb; color: #ffffff;">
                        <td style="font-weight: bold; font-size: 12pt;">Grand Total:</td>
                        <td align="right" style="font-weight: bold; font-size: 12pt;">Rs. ' . number_format($row1['total_amount'], 2) . '</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>';

    $pdf->writeHTML($html, true, false, true, false, '');
    $pdf->Output('GadgetGo_Invoice_' . $order_id . '.pdf', 'D');
    exit();
}

// -------------------------------------------------------------------------
// 3. FULL DATA FETCHING FOR UI DASHBOARD
// -------------------------------------------------------------------------
$orders = [];

$sql = "
    SELECT o.order_id, o.total_amount, o.order_date, o.status, o.coupon_id, o.subtotal_amount, o.discount_amount,
            dc.coupon_code,
            d.brand, d.model_name, di.color, di.ram, di.storage, i.image_data,
            oi.quantity, oi.unit_price,
            p.payment_id, p.status as payment_status, p.payment_date,
            a.add1, a.add2, a.area, a.pincode, u.city, u.u_name, u.phone_no, u.email
    FROM orders o
    JOIN order_items oi ON o.order_id = oi.order_id
    JOIN device d ON oi.device_id = d.device_id
    JOIN device_info di ON oi.variant_id = di.device_info_id
    JOIN user u ON o.user_id = u.user_id
    JOIN address a ON o.add_id = a.add_id
    LEFT JOIN images i ON d.device_id = i.device_id AND i.color = di.color
    LEFT JOIN discounts_and_coupons dc ON o.coupon_id = dc.coupon_id
    LEFT JOIN payment p ON o.order_id = p.order_id
    WHERE o.user_id = ?
    ORDER BY o.order_date DESC, o.order_id
";

try {
    $stmt = $db->prepare($sql);
    $stmt->execute([$user_id]);
    $raw_result = $stmt->fetchAll();

    foreach ($raw_result as $row) {
        $oid = $row['order_id'];
        if (!isset($orders[$oid])) {
            $orders[$oid] = [
                'id' => $oid,
                'date' => $row['order_date'],
                'status' => strtolower($row['status']),
                'total' => $row['total_amount'],
                'subtotal' => $row['subtotal_amount'],
                'discount' => $row['discount_amount'],
                'coupon' => $row['coupon_code'] ?? null,
                'payment_id' => $row['payment_id'] ?? 'Pending',
                'payment_date' => $row['payment_date'] ?? $row['order_date'],
                'shipping' => [
                    'name' => $row['u_name'],
                    'phone' => $row['phone_no'],
                    'email' => $row['email'],
                    'line1' => $row['add1'] . ($row['add2'] ? ', ' . $row['add2'] : ''),
                    'line2' => $row['area'] . ', ' . $row['city'] . ' - ' . $row['pincode']
                ],
                'items' => []
            ];
        }
        
        $img = 'https://placehold.co/300x300/f8fafc/94a3b8?text=No+Image';
        if (!empty($row['image_data'])) {
            $img = 'data:image/jpeg;base64,' . base64_encode($row['image_data']);
        }

        $orders[$oid]['items'][] = [
            'name' => $row['brand'] . ' ' . $row['model_name'],
            'specs' => "{$row['ram']}GB RAM | {$row['storage']}GB Storage | {$row['color']}",
            'img' => $img,
            'qty' => $row['quantity'],
            'unit_price' => $row['unit_price'],
            'item_total' => $row['quantity'] * $row['unit_price']
        ];
    }
} catch (PDOException $e) {
    die("Data Error: " . $e->getMessage());
}

// Tracking Helper
function getTrackingSteps($status) {
    $steps = [
        ['status' => 'Order Placed', 'desc' => 'We have received your order', 'icon' => 'fa-box'],
        ['status' => 'Processing', 'desc' => 'Order is being packed', 'icon' => 'fa-gear'],
        ['status' => 'Shipped', 'desc' => 'Handed over to courier', 'icon' => 'fa-truck-fast'],
        ['status' => 'Delivered', 'desc' => 'Package has arrived', 'icon' => 'fa-check-double'],
    ];
    $s = strtolower($status);
    if ($s == 'cancelled') return [['status' => 'Cancelled', 'desc' => 'Order has been voided', 'state' => 'cancelled', 'icon' => 'fa-xmark']];
    
    $status_map = ['placed' => 0, 'processing' => 1, 'shipped' => 2, 'delivered' => 3];
    $curr = isset($status_map[$s]) ? $status_map[$s] : 0;
    
    foreach($steps as $k => $v) {
        if ($k < $curr) $steps[$k]['state'] = 'done';
        elseif ($k == $curr) $steps[$k]['state'] = ($s == 'delivered') ? 'done' : 'active';
        else $steps[$k]['state'] = 'pending';
    }
    return $steps;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Full Order Details | GadgetGo</title>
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
        .timeline-line { position: absolute; left: 1.25rem; top: 2rem; bottom: 2rem; width: 2px; background: #e2e8f0; z-index: 0; }
        @media (max-width: 640px) { .timeline-line { left: 1rem; } }
    </style>
</head>
<body class="flex flex-col min-h-screen text-slate-900 antialiased selection:bg-brand-500 selection:text-white">

    <?php include 'profile_header.php'; ?>

    <main class="flex-grow pt-24 sm:pt-32 pb-16 px-4 sm:px-6 lg:px-8 max-w-7xl mx-auto w-full">
        
        <!-- Page Header -->
        <div class="mb-10 sm:mb-16">
            <h1 class="text-3xl sm:text-5xl font-black text-slate-900 tracking-tight">Order Dashboard</h1>
            <p class="text-slate-500 mt-2 sm:mt-3 font-medium text-lg">Comprehensive details of all your GadgetGo purchases.</p>
        </div>

        <?php if (!empty($orders)): ?>
            <div class="space-y-12 sm:space-y-16">
                <?php foreach ($orders as $order): 
                    // Dynamic styling based on status
                    $st = $order['status'];
                    $theme = match($st) {
                        'delivered' => ['bg' => 'bg-emerald-500', 'text' => 'text-emerald-700', 'light' => 'bg-emerald-50', 'border' => 'border-emerald-200', 'icon' => 'fa-check-circle'],
                        'shipped' => ['bg' => 'bg-brand-500', 'text' => 'text-brand-700', 'light' => 'bg-brand-50', 'border' => 'border-brand-200', 'icon' => 'fa-truck-fast'],
                        'processing' => ['bg' => 'bg-amber-500', 'text' => 'text-amber-700', 'light' => 'bg-amber-50', 'border' => 'border-amber-200', 'icon' => 'fa-box-open'],
                        'cancelled' => ['bg' => 'bg-red-500', 'text' => 'text-red-700', 'light' => 'bg-red-50', 'border' => 'border-red-200', 'icon' => 'fa-xmark-circle'],
                        default => ['bg' => 'bg-slate-500', 'text' => 'text-slate-700', 'light' => 'bg-slate-50', 'border' => 'border-slate-200', 'icon' => 'fa-clock']
                    };
                ?>
                
                <!-- FULL ORDER CARD -->
                <div class="bg-white rounded-[2rem] sm:rounded-[3rem] shadow-xl shadow-slate-200/50 border border-slate-200 overflow-hidden">
                    
                    <!-- 1. Card Header -->
                    <div class="bg-slate-900 px-6 sm:px-10 py-6 sm:py-8 flex flex-col md:flex-row md:items-center justify-between gap-6 relative overflow-hidden">
                        <!-- Abstract Background Detail -->
                        <div class="absolute -right-10 -top-10 w-40 h-40 bg-white/5 rounded-full blur-2xl"></div>
                        <div class="absolute -left-10 -bottom-10 w-40 h-40 bg-brand-500/20 rounded-full blur-2xl"></div>
                        
                        <div class="relative z-10 flex items-center gap-5">
                            <div class="w-14 h-14 rounded-2xl bg-white/10 border border-white/20 flex items-center justify-center text-white backdrop-blur-md">
                                <i class="fa-solid fa-receipt text-2xl"></i>
                            </div>
                            <div>
                                <p class="text-brand-400 font-bold text-sm tracking-widest uppercase mb-1">Order ID</p>
                                <h2 class="text-2xl sm:text-3xl font-black text-white">GG-ORD-<?php echo $order['id']; ?></h2>
                            </div>
                        </div>
                        
                        <div class="relative z-10 flex flex-wrap items-center gap-4 sm:gap-8">
                            <div>
                                <p class="text-slate-400 font-bold text-xs tracking-widest uppercase mb-1">Order Date</p>
                                <p class="text-white font-bold text-lg"><?php echo date('d M Y, h:i A', strtotime($order['date'])); ?></p>
                            </div>
                            <div class="px-5 py-2.5 rounded-xl <?php echo $theme['light']; ?> <?php echo $theme['border']; ?> border flex items-center gap-2">
                                <span class="w-2 h-2 rounded-full <?php echo $theme['bg']; ?> <?php if($st !== 'delivered' && $st !== 'cancelled') echo 'animate-ping'; ?>"></span>
                                <span class="text-sm font-black uppercase tracking-widest <?php echo $theme['text']; ?>"><?php echo ucfirst($st); ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- 2. Card Body Grid -->
                    <div class="p-6 sm:p-10 grid grid-cols-1 xl:grid-cols-12 gap-10">
                        
                        <!-- LEFT PANEL: Items & Details (Takes up 8 columns) -->
                        <div class="xl:col-span-8 space-y-10">
                            
                            <!-- Product List -->
                            <div>
                                <h3 class="text-sm font-black text-slate-400 uppercase tracking-widest mb-6 flex items-center gap-2 border-b border-slate-100 pb-4">
                                    <i class="fa-solid fa-box text-slate-300"></i> Purchased Items
                                </h3>
                                <div class="space-y-4">
                                    <?php foreach ($order['items'] as $item): ?>
                                        <div class="flex flex-col sm:flex-row items-start sm:items-center gap-6 p-5 rounded-3xl bg-slate-50 border border-slate-100 transition-colors hover:border-brand-200 group">
                                            <!-- Product Image -->
                                            <div class="w-full sm:w-28 h-28 bg-white rounded-2xl border border-slate-200 p-2 flex-shrink-0 flex items-center justify-center relative overflow-hidden">
                                                <img src="<?php echo $item['img']; ?>" alt="Product" class="w-full h-full object-contain mix-blend-multiply group-hover:scale-110 transition-transform duration-500">
                                            </div>
                                            
                                            <!-- Product Details -->
                                            <div class="flex-1 min-w-0 w-full">
                                                <h4 class="text-lg sm:text-xl font-extrabold text-slate-900 mb-1 truncate"><?php echo $item['name']; ?></h4>
                                                <p class="text-sm font-semibold text-slate-500 mb-3"><?php echo $item['specs']; ?></p>
                                                
                                                <div class="flex flex-wrap items-center gap-4 text-sm">
                                                    <span class="bg-white border border-slate-200 px-3 py-1.5 rounded-lg font-bold text-slate-700">Qty: <?php echo $item['qty']; ?></span>
                                                    <span class="text-slate-500 font-medium">@ ₹<?php echo number_format($item['unit_price'], 2); ?> each</span>
                                                </div>
                                            </div>

                                            <!-- Product Total -->
                                            <div class="w-full sm:w-auto text-left sm:text-right pt-4 sm:pt-0 border-t sm:border-t-0 sm:border-l border-slate-200 sm:pl-6 mt-2 sm:mt-0">
                                                <p class="text-xs font-bold text-slate-400 uppercase tracking-widest mb-1">Item Total</p>
                                                <p class="text-2xl font-black text-slate-900">₹<?php echo number_format($item['item_total'], 2); ?></p>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <!-- Two Column Grid for Shipping & Payment Details -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                
                                <!-- Shipping Address -->
                                <div class="p-6 rounded-3xl bg-white border-2 border-slate-100 hover:border-slate-200 transition-all">
                                    <div class="w-10 h-10 rounded-full bg-brand-50 text-brand-600 flex items-center justify-center mb-4">
                                        <i class="fa-solid fa-location-dot"></i>
                                    </div>
                                    <h4 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-4">Shipping Details</h4>
                                    <p class="font-bold text-slate-900 text-base mb-1"><?php echo htmlspecialchars($order['shipping']['name']); ?></p>
                                    <p class="text-slate-600 text-sm leading-relaxed mb-4">
                                        <?php echo htmlspecialchars($order['shipping']['line1']); ?><br>
                                        <?php echo htmlspecialchars($order['shipping']['line2']); ?>
                                    </p>
                                    <div class="pt-4 border-t border-slate-100 text-sm font-medium text-slate-600 flex flex-col gap-1">
                                        <span><i class="fa-solid fa-phone w-4 text-slate-400"></i> <?php echo htmlspecialchars($order['shipping']['phone']); ?></span>
                                        <span><i class="fa-solid fa-envelope w-4 text-slate-400"></i> <?php echo htmlspecialchars($order['shipping']['email']); ?></span>
                                    </div>
                                </div>

                                <!-- Payment Details -->
                                <div class="p-6 rounded-3xl bg-white border-2 border-slate-100 hover:border-slate-200 transition-all">
                                    <div class="w-10 h-10 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center mb-4">
                                        <i class="fa-solid fa-credit-card"></i>
                                    </div>
                                    <h4 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-4">Payment Information</h4>
                                    
                                    <div class="space-y-3 text-sm">
                                        <div class="flex justify-between">
                                            <span class="text-slate-500">Method</span>
                                            <span class="font-bold text-slate-900">Online Secure Pay</span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-slate-500">Txn ID</span>
                                            <span class="font-mono font-bold text-slate-900"><?php echo $order['payment_id']; ?></span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-slate-500">Date</span>
                                            <span class="font-medium text-slate-900"><?php echo date('d M Y, h:i A', strtotime($order['payment_date'])); ?></span>
                                        </div>
                                        <div class="pt-3 border-t border-slate-100 flex justify-between items-center">
                                            <span class="text-slate-500">Status</span>
                                            <span class="bg-emerald-100 text-emerald-700 font-bold px-3 py-1 rounded-lg text-xs uppercase tracking-wider"><i class="fa-solid fa-check mr-1"></i> Success</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div>

                        <!-- RIGHT PANEL: Tracking & Billing (Takes up 4 columns) -->
                        <div class="xl:col-span-4 flex flex-col gap-10">
                            
                            <!-- Billing Summary -->
                            <div class="bg-brand-950 rounded-3xl p-6 sm:p-8 text-white relative overflow-hidden shadow-2xl shadow-brand-900/30">
                                <!-- Deco -->
                                <i class="fa-solid fa-file-invoice-dollar absolute -right-6 -bottom-6 text-9xl text-white/5 rotate-12"></i>
                                
                                <h3 class="text-xs font-black text-brand-300 uppercase tracking-widest mb-6 flex items-center gap-2">
                                    <i class="fa-solid fa-calculator"></i> Order Summary
                                </h3>
                                
                                <div class="space-y-4 text-sm relative z-10">
                                    <div class="flex justify-between items-center text-brand-100">
                                        <span>Subtotal (<?php echo count($order['items']); ?> items)</span>
                                        <span class="font-medium text-white">₹<?php echo number_format($order['subtotal'], 2); ?></span>
                                    </div>
                                    
                                    <?php if($order['discount'] > 0): ?>
                                        <div class="flex justify-between items-center text-emerald-300">
                                            <span class="flex items-center gap-2">
                                                Discount <span class="bg-emerald-500/20 px-2 py-0.5 rounded text-[10px] font-black tracking-widest uppercase border border-emerald-500/30"><?php echo $order['coupon']; ?></span>
                                            </span>
                                            <span class="font-bold">- ₹<?php echo number_format($order['discount'], 2); ?></span>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <div class="flex justify-between items-center text-brand-100">
                                        <span>Shipping & Handling</span>
                                        <span class="text-emerald-400 font-bold uppercase text-xs tracking-widest">Free</span>
                                    </div>
                                    
                                    <div class="dashed-line h-4 my-2 opacity-30"></div>
                                    
                                    <div class="flex justify-between items-end pt-2">
                                        <span class="text-xs font-bold text-brand-300 uppercase tracking-widest">Grand Total</span>
                                        <span class="text-4xl font-black tracking-tighter text-white">₹<?php echo number_format($order['total'], 2); ?></span>
                                    </div>
                                </div>

                                <!-- Actions -->
                                <div class="mt-8 space-y-3 relative z-10">
                                    <a href="orders.php?download_bill=<?php echo $order['id']; ?>" class="w-full flex items-center justify-center gap-3 bg-brand-500 hover:bg-brand-400 text-white py-4 rounded-2xl font-black uppercase tracking-widest text-sm transition-colors shadow-lg shadow-brand-500/30">
                                        <i class="fa-solid fa-download"></i> Download Invoice
                                    </a>
                                </div>
                            </div>

                            <!-- Live Tracking Timeline -->
                            <div class="bg-white rounded-3xl p-6 sm:p-8 border-2 border-slate-100">
                                <h3 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-8 flex items-center gap-2">
                                    <i class="fa-solid fa-route"></i> Tracking Status
                                </h3>
                                
                                <div class="relative">
                                    <div class="timeline-line"></div>
                                    <div class="space-y-8 relative z-10">
                                        <?php 
                                        $steps = getTrackingSteps($order['status']);
                                        foreach($steps as $step): 
                                            $state = $step['state']; 
                                            if ($state === 'done') {
                                                $dot = 'bg-brand-500 text-white ring-4 ring-brand-50'; $txt = 'text-slate-900 font-bold';
                                            } elseif ($state === 'active') {
                                                $dot = 'bg-white text-brand-600 border-4 border-brand-500 ring-4 ring-brand-50'; $txt = 'text-brand-600 font-black';
                                            } elseif ($state === 'cancelled') {
                                                $dot = 'bg-red-500 text-white ring-4 ring-red-50'; $txt = 'text-red-600 font-black';
                                            } else {
                                                $dot = 'bg-slate-100 text-slate-400 border-2 border-slate-200'; $txt = 'text-slate-400 font-medium';
                                            }
                                        ?>
                                        <div class="flex items-start gap-4 sm:gap-6">
                                            <div class="w-10 h-10 rounded-full flex items-center justify-center flex-shrink-0 z-10 <?php echo $dot; ?>">
                                                <i class="fa-solid <?php echo $step['icon']; ?> text-sm"></i>
                                            </div>
                                            <div class="pt-1">
                                                <p class="text-base <?php echo $txt; ?>"><?php echo $step['status']; ?></p>
                                                <p class="text-xs font-semibold text-slate-500 mt-1"><?php echo $step['desc']; ?></p>
                                            </div>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

        <?php else: ?>
            <!-- Premium Empty State -->
            <div class="flex flex-col items-center justify-center py-24 sm:py-32 text-center bg-white rounded-[3rem] border border-slate-200 shadow-sm mx-auto w-full">
                <div class="w-32 h-32 sm:w-40 sm:h-40 bg-slate-50 rounded-full flex items-center justify-center mb-8 shadow-inner relative">
                    <i class="fa-solid fa-box-open text-5xl sm:text-6xl text-slate-300"></i>
                </div>
                <h2 class="text-3xl font-extrabold text-slate-900">No Orders Found</h2>
                <p class="text-slate-500 mt-3 mb-10 max-w-md font-medium text-lg leading-relaxed">Your order dashboard is currently empty. Explore our latest premium gadgets and upgrade your tech game.</p>
                <a href="home.php" class="px-10 py-5 bg-brand-600 text-white font-black uppercase tracking-widest text-sm rounded-2xl hover:bg-brand-700 shadow-xl shadow-brand-500/30 transition-all hover:-translate-y-1">
                    Explore Gadgets
                </a>
            </div>
        <?php endif; ?>

    </main>

    <?php include 'footer.php'; ?>

</body>
</html>
<?php $db = null; ?>