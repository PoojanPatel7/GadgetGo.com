<?php
session_start();

// Database connection parameters
// Replace with your actual config file if available
/*
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "go";

// Connect to the database
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
*/

include 'db.php';

// Enable debug mode for development (set to false in production)
$is_dev_mode = true;

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login1.php");
    exit();
}

// Check if address is selected and cart exists
if (!isset($_POST['selected_address']) || empty($_SESSION['cart'])) {
    header("Location: checkout.php");
    exit();
}

$add_id = filter_input(INPUT_POST, 'selected_address', FILTER_VALIDATE_INT);
$user_id = $_SESSION['user_id'];
$subtotal = 0;
$discount_amount = 0;
$final_total = 0;
$devices = [];
$out_of_stock_items = [];

// Fetch address details
$sql = "SELECT add_id, add1, add2, area, pincode FROM address WHERE add_id = ? AND user_id = ?";
$stmt = $conn->prepare($sql);
if ($stmt === false) {
    if ($is_dev_mode) error_log("Prepare failed for address query: " . $conn->error);
    die("Error preparing address query.");
}
$stmt->bind_param("ii", $add_id, $user_id);
if (!$stmt->execute()) {
    if ($is_dev_mode) error_log("Execute failed for address query: " . $stmt->error);
    die("Error executing address query.");
}
$address_result = $stmt->get_result();
$address = $address_result->num_rows > 0 ? $address_result->fetch_assoc() : null;
$stmt->close();

if (!$address) {
    header("Location: checkout.php");
    exit();
}

// Fetch cart items and associated images
if (isset($_SESSION['cart']) && is_array($_SESSION['cart']) && count($_SESSION['cart']) > 0) {
    foreach ($_SESSION['cart'] as $cart_item_key => $item) {
        if (!is_array($item) || !isset($item['device_id']) || !isset($item['config']) || !isset($item['quantity'])) {
            if ($is_dev_mode) error_log("Invalid cart item detected in payment: " . print_r($item, true));
            continue;
        }

        $device_id = $item['device_id'];
        $config = $item['config'];
        $quantity = (int)$item['quantity'];

        if (!isset($config['color']) || !isset($config['ram']) || !isset($config['storage'])) {
            if ($is_dev_mode) error_log("Invalid config in cart item: " . print_r($config, true));
            continue;
        }

        // Fetch device details and variant-specific image
        $sql = "
            SELECT 
                d.device_id, 
                d.model_name, 
                d.brand, 
                di.device_info_id, 
                di.price, 
                di.quantity AS stock, 
                i.image_data
            FROM device d
            INNER JOIN device_info di 
                ON d.device_id = di.device_id 
                AND di.color = ? 
                AND di.ram = ? 
                AND di.storage = ?
            LEFT JOIN images i 
                ON d.device_id = i.device_id 
                AND i.color = di.color
            WHERE d.device_id = ?
            LIMIT 1
        ";
        $stmt = $conn->prepare($sql);
        if ($stmt === false) {
            if ($is_dev_mode) error_log("Prepare failed for device query: " . $conn->error);
            continue;
        }
        $stmt->bind_param("siis", $config['color'], $config['ram'], $config['storage'], $device_id);
        if (!$stmt->execute()) {
            if ($is_dev_mode) error_log("Execute failed for device query: " . $stmt->error);
            continue;
        }
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            if ($row['stock'] < $quantity) {
                $out_of_stock_items[] = htmlspecialchars($row['brand'] . ' ' . $row['model_name'] . ' (Requested: ' . $quantity . ', Available: ' . $row['stock'] . ')');
            } else {
                $row['cart_item_key'] = $cart_item_key;
                $row['quantity'] = $quantity;
                $row['config'] = $config;
                $row['item_unit_price'] = (float)$row['price'];
                $row['total_item_price'] = $quantity * $row['item_unit_price'];
                // Validate image_data
                if (!empty($row['image_data'])) {
                    $base64 = base64_encode($row['image_data']);
                    if ($base64 === false) {
                        if ($is_dev_mode) error_log("Failed to encode image_data for device_id: $device_id, color: {$config['color']}");
                        $row['image_data'] = null;
                    } else {
                        $row['image_data'] = $base64;
                    }
                } else {
                    if ($is_dev_mode) error_log("No valid image_data for device_id: $device_id, color: {$config['color']}, ram: {$config['ram']}, storage: {$config['storage']}");
                    $row['image_data'] = null;
                }
                $subtotal += $row['total_item_price'];
                $_SESSION['cart'][$cart_item_key]['price'] = $row['item_unit_price'];
                $devices[] = $row;
            }
        } else {
            if ($is_dev_mode) error_log("No database record found for cart item: device_id=$device_id, color={$config['color']}, ram={$config['ram']}, storage={$config['storage']}");
        }
        $stmt->close();
    }
}

// Calculate discount and final total
$applied_coupon = $_SESSION['applied_coupon'] ?? null;
if ($applied_coupon && $subtotal >= $applied_coupon['min_order_amount']) {
    if ($applied_coupon['discount_type'] === 'percentage') {
        $discount_amount = ($subtotal * $applied_coupon['discount_value']) / 100;
    } else {
        $discount_amount = min($applied_coupon['discount_value'], $subtotal);
    }
}
$final_total = $subtotal - $discount_amount;

// Redirect if no valid devices or out of stock
if (empty($devices) || !empty($out_of_stock_items)) {
    if ($is_dev_mode && !empty($out_of_stock_items)) {
        error_log("Out of stock items detected: " . implode(', ', $out_of_stock_items));
    }
    header("Location: checkout.php");
    exit();
}

// Fetch user details for payment
$sql = "SELECT u_name, email, phone_no FROM user WHERE user_id = ?";
$stmt = $conn->prepare($sql);
if ($stmt === false) {
    if ($is_dev_mode) error_log("Prepare failed for user query: " . $conn->error);
    die("Error preparing user query.");
}
$stmt->bind_param("i", $user_id);
if (!$stmt->execute()) {
    if ($is_dev_mode) error_log("Execute failed for user query: " . $stmt->error);
    die("Error executing user query.");
}
$user_result = $stmt->get_result();
$user = $user_result->num_rows > 0 ? $user_result->fetch_assoc() : null;
$stmt->close();

if (!$user) {
    die("User not found. Please log in again.");
}

// Store totals in session
$_SESSION['subtotal_amount'] = $subtotal;
$_SESSION['discount_amount'] = $discount_amount;
$_SESSION['total_price'] = $final_total;

$conn->close();

// Calculate estimated delivery date (7 days from now)
$estimated_delivery = date('F j, Y', strtotime('+7 days'));

// URL for the fallback image
$imageUrl = "https://placehold.co/200x200/f8fafc/cbd5e1?text=No+Image";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Secure Payment - GadgetGo</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: {
                        brand: { 50: '#eff6ff', 100: '#dbeafe', 500: '#3b82f6', 600: '#2563eb', 700: '#1d4ed8', 900: '#1e3a8a' }
                    },
                    animation: {
                        'fade-up': 'fadeUp 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards',
                        'pulse-slow': 'pulse 3s cubic-bezier(0.4, 0, 0.6, 1) infinite',
                        'slide-in': 'slideIn 0.5s cubic-bezier(0.16, 1, 0.3, 1) forwards'
                    },
                    keyframes: {
                        fadeUp: { '0%': { opacity: '0', transform: 'translateY(20px)' }, '100%': { opacity: '1', transform: 'translateY(0)' } },
                        slideIn: { '0%': { opacity: '0', transform: 'translateX(20px)' }, '100%': { opacity: '1', transform: 'translateX(0)' } }
                    }
                }
            }
        }
    </script>
    <style>
        body { background-color: #f4f7f6; color: #1e293b; }
        .glass-panel { background: rgba(255, 255, 255, 0.9); backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px); border: 1px solid rgba(255, 255, 255, 0.5); }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background-color: #cbd5e1; border-radius: 20px; }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover { background-color: #94a3b8; }
        
        .modal-backdrop { display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(8px); z-index: 9999; justify-content: center; align-items: center; opacity: 0; transition: opacity 0.4s ease; }
        .modal-backdrop.show { display: flex; opacity: 1; }
        
        .receipt-modal { background: #ffffff; padding: 0; border-radius: 1.5rem; text-align: left; width: 90%; max-width: 450px; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.3); transform: scale(0.95) translateY(20px); opacity: 0; transition: all 0.4s cubic-bezier(0.16, 1, 0.3, 1); overflow: hidden; }
        .modal-backdrop.show .receipt-modal { transform: scale(1) translateY(0); opacity: 1; }
        
        .success-icon-wrapper { animation: bounceIn 0.8s cubic-bezier(0.68, -0.55, 0.265, 1.55) forwards; animation-delay: 0.2s; opacity: 0; transform: scale(0); }
        @keyframes bounceIn { 0% { transform: scale(0); opacity: 0; } 50% { transform: scale(1.2); opacity: 1; } 100% { transform: scale(1); opacity: 1; } }
        
        .loader-ring { border: 4px solid rgba(37, 99, 235, 0.1); border-top: 4px solid #2563eb; border-radius: 50%; width: 60px; height: 60px; animation: spin 1s cubic-bezier(0.4, 0, 0.2, 1) infinite; }
        @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
        
        .toast { position: fixed; top: 24px; right: 24px; padding: 1rem 1.5rem; border-radius: 0.75rem; color: white; opacity: 0; transform: translateY(-20px); transition: all 0.3s cubic-bezier(0.16, 1, 0.3, 1); z-index: 10000; box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1); font-weight: 500; display: flex; align-items: center; gap: 0.75rem; }
        .toast.show { opacity: 1; transform: translateY(0); }
        .toast.success { background-color: #10b981; }
        .toast.error { background-color: #ef4444; }
        
        .payment-radio:checked + div { border-color: #2563eb; background-color: #eff6ff; }
        .payment-radio:checked + div .radio-inner { background-color: #2563eb; border-color: #2563eb; }
        .payment-radio:checked + div .radio-inner::after { content: ''; display: block; width: 8px; height: 8px; background: white; border-radius: 50%; }

        .modal-content { transform: scale(0.95); transition: transform 0.3s cubic-bezier(0.16, 1, 0.3, 1); }
    </style>
</head>
<body class="antialiased selection:bg-brand-100 selection:text-brand-900 flex flex-col min-h-screen">

    <?php include 'header.php'; ?>

    <main class="flex-grow container mx-auto px-4 sm:px-6 lg:px-8 py-8 lg:py-12 max-w-7xl">
        <!-- Premium Progress Steps -->
        <div class="mb-10 max-w-2xl mx-auto animate-fade-up" style="animation-delay: 0.1s;">
            <div class="flex items-center justify-between relative px-4">
                <div class="absolute left-10 right-10 top-1/2 -translate-y-1/2 h-1 bg-gray-200 -z-10 rounded-full"></div>
                <div class="absolute left-10 top-1/2 -translate-y-1/2 h-1 bg-brand-600 -z-10 rounded-full transition-all duration-700 w-[100%]"></div>
                
                <div class="flex flex-col items-center gap-3 cursor-pointer" onclick="window.location.href='cart.php'">
                    <div class="w-12 h-12 rounded-full bg-brand-600 text-white flex items-center justify-center shadow-lg z-10 ring-4 ring-white hover:bg-brand-700 transition-colors">
                        <i class="fas fa-check text-lg"></i>
                    </div>
                    <span class="text-xs font-bold text-brand-600 uppercase tracking-widest">Cart</span>
                </div>
                
                <div class="flex flex-col items-center gap-3 cursor-pointer" onclick="window.location.href='checkout.php'">
                    <div class="w-12 h-12 rounded-full bg-brand-600 text-white flex items-center justify-center shadow-lg z-10 ring-4 ring-white hover:bg-brand-700 transition-colors">
                        <i class="fas fa-check text-lg"></i>
                    </div>
                    <span class="text-xs font-bold text-brand-600 uppercase tracking-widest">Details</span>
                </div>
                
                <div class="flex flex-col items-center gap-3 relative">
                    <div class="w-12 h-12 rounded-full bg-brand-600 text-white flex items-center justify-center shadow-lg shadow-brand-500/40 z-10 ring-4 ring-white">
                        <i class="fas fa-shield-check text-lg"></i>
                    </div>
                    <span class="text-xs font-bold text-slate-900 uppercase tracking-widest">Payment</span>
                    <div class="absolute top-0 w-12 h-12 bg-brand-500 rounded-full animate-ping opacity-20 -z-10"></div>
                </div>
            </div>
        </div>

        <section id="payment-section" class="max-w-6xl mx-auto">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-10">
                
                <div class="lg:col-span-7 xl:col-span-8 space-y-8">
                    <!-- Delivery Address Summary -->
                    <div class="glass-panel rounded-[2rem] shadow-sm p-6 sm:p-8 animate-fade-up flex flex-col sm:flex-row items-start justify-between gap-6" style="animation-delay: 0.2s;">
                        <div class="flex gap-5">
                            <div class="w-12 h-12 rounded-full bg-brand-50 text-brand-600 flex items-center justify-center flex-shrink-0 text-xl">
                                <i class="fas fa-map-marked-alt"></i>
                            </div>
                            <div>
                                <h3 class="text-xs font-bold text-slate-400 uppercase tracking-widest mb-1">Delivering To</h3>
                                <p class="font-extrabold text-slate-900 text-lg mb-1"><?php echo htmlspecialchars($user['u_name']); ?></p>
                                <p class="text-sm text-slate-600 leading-relaxed max-w-sm">
                                    <?php echo htmlspecialchars($address['add1']); ?>
                                    <?php if (!empty($address['add2'])) echo ', ' . htmlspecialchars($address['add2']); ?><br>
                                    <?php echo htmlspecialchars($address['area']); ?>, <?php echo htmlspecialchars($address['pincode']); ?>
                                </p>
                                <p class="text-sm text-slate-600 mt-2 font-medium">
                                    <i class="fas fa-phone-alt text-slate-400 mr-1.5"></i> <?php echo htmlspecialchars($user['phone_no']); ?>
                                </p>
                            </div>
                        </div>
                        <a href="checkout.php" class="text-sm font-semibold text-brand-600 hover:text-brand-800 bg-brand-50 hover:bg-brand-100 px-4 py-2 rounded-xl transition-colors sm:whitespace-nowrap">Edit Details</a>
                    </div>

                    <!-- Payment Method Section -->
                    <div class="glass-panel rounded-[2rem] shadow-sm p-6 sm:p-8 animate-fade-up" style="animation-delay: 0.3s;">
                        <div class="flex items-center gap-3 mb-6 border-b border-gray-100 pb-5">
                            <div class="w-10 h-10 rounded-full bg-green-50 text-green-600 flex items-center justify-center text-lg">
                                <i class="fas fa-lock"></i>
                            </div>
                            <div>
                                <h2 class="text-xl font-extrabold text-slate-900">Secure Payment</h2>
                                <p class="text-xs font-medium text-slate-500 mt-0.5">Choose your preferred gateway</p>
                            </div>
                        </div>
                        
                        <div class="space-y-4 mb-8">
                            <!-- Razorpay Option -->
                            <label class="relative cursor-pointer group block">
                                <input type="radio" name="payment_method" value="razorpay" class="peer sr-only payment-radio">
                                <div class="p-5 rounded-2xl border-2 border-slate-200 transition-all duration-300 flex items-center gap-4 bg-white relative overflow-hidden shadow-sm hover:border-brand-300">
                                    <div class="w-5 h-5 border-2 border-slate-300 rounded-full flex items-center justify-center radio-inner transition-colors z-10 flex-shrink-0"></div>
                                    <div class="flex-1 z-10 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                        <div>
                                            <span class="block font-bold text-slate-900 text-base">Online Payment (Razorpay)</span>
                                            <span class="block text-slate-500 text-xs mt-0.5">UPI, Cards, Wallets, NetBanking</span>
                                        </div>
                                        <div class="flex gap-2 text-2xl text-slate-400">
                                            <i class="fab fa-cc-visa text-[#1A1F71]"></i>
                                            <i class="fab fa-cc-mastercard text-[#EB001B]"></i>
                                            <img src="https://upload.wikimedia.org/wikipedia/commons/e/e1/UPI-Logo-vector.svg" class="h-6 object-contain opacity-70 grayscale" alt="UPI">
                                        </div>
                                    </div>
                                </div>
                            </label>

                            <!-- Test Gateway Option -->
                            <label class="relative cursor-pointer group block">
                                <input type="radio" name="payment_method" value="test" checked class="peer sr-only payment-radio">
                                <div class="p-5 rounded-2xl border-2 border-slate-200 transition-all duration-300 flex items-center gap-4 bg-white relative overflow-hidden shadow-sm hover:border-brand-300">
                                    <div class="w-5 h-5 border-2 border-slate-300 rounded-full flex items-center justify-center radio-inner transition-colors z-10 flex-shrink-0"></div>
                                    <div class="flex-1 z-10 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                        <div>
                                            <span class="block font-bold text-slate-900 text-base">Test Gateway (Simulated)</span>
                                            <span class="block text-slate-500 text-xs mt-0.5">Authorized developer test gateway</span>
                                        </div>
                                        <div class="flex gap-2 text-2xl text-brand-500">
                                            <i class="fas fa-vial"></i>
                                        </div>
                                    </div>
                                </div>
                            </label>
                            
                            <!-- COD Option -->
                            <label class="relative cursor-pointer group block opacity-60">
                                <input type="radio" name="payment_method" disabled class="peer sr-only">
                                <div class="p-5 rounded-2xl border-2 border-slate-200 flex items-center gap-4 bg-slate-50 relative overflow-hidden">
                                    <div class="w-5 h-5 border-2 border-slate-300 rounded-full flex items-center justify-center flex-shrink-0"></div>
                                    <div class="flex-1 flex items-center justify-between">
                                        <div>
                                            <span class="block font-bold text-slate-700 text-base">Cash on Delivery</span>
                                            <span class="block text-slate-500 text-xs mt-0.5">Currently unavailable for this pin code</span>
                                        </div>
                                        <i class="fas fa-money-bill-wave text-xl text-slate-400"></i>
                                    </div>
                                </div>
                            </label>
                        </div>

                        <!-- Pay Button -->
                        <button id="pay-btn" class="w-full py-4.5 bg-slate-900 hover:bg-brand-600 text-white text-lg font-bold rounded-xl shadow-xl shadow-slate-900/20 hover:shadow-brand-500/40 hover:-translate-y-0.5 active:translate-y-0 transition-all duration-300 flex items-center justify-center gap-3 relative overflow-hidden group">
                            <i class="fas fa-shield-alt relative z-10 text-sm opacity-80 group-hover:scale-110 transition-transform"></i>
                            <span class="relative z-10 py-2">Pay Rs. <?php echo number_format($final_total, 2); ?> Securely</span>
                            <div class="absolute inset-0 h-full w-0 bg-white/20 transition-[width] group-hover:w-full ease-out duration-300"></div>
                        </button>
                        
                        <div class="mt-6 flex flex-wrap items-center justify-center gap-6 text-xs font-bold text-slate-400 uppercase tracking-widest">
                            <span class="flex items-center gap-1.5"><i class="fas fa-lock text-slate-300"></i> 256-bit SSL</span>
                            <span class="flex items-center gap-1.5"><i class="fas fa-check-shield text-slate-300"></i> McAfee Secure</span>
                        </div>
                    </div>
                </div>

                <!-- Sidebar: Order Summary -->
                <div class="lg:col-span-5 xl:col-span-4 animate-fade-up" style="animation-delay: 0.4s;">
                    <div class="glass-panel rounded-[2rem] shadow-xl border border-white/60 p-6 sm:p-8 lg:sticky lg:top-28">
                        <h3 class="text-xl font-extrabold text-slate-900 mb-6 flex items-center gap-2">
                            <i class="fas fa-receipt text-slate-400"></i> Order Summary
                        </h3>
                        
                        <div class="space-y-4 mb-6 max-h-[320px] overflow-y-auto pr-2 custom-scrollbar border-b border-gray-100 pb-6">
                            <?php foreach ($devices as $device): ?>
                                <div class="flex gap-4 group">
                                    <div class="w-20 h-20 bg-white rounded-xl border border-gray-100 flex items-center justify-center flex-shrink-0 shadow-sm p-2 group-hover:border-brand-200 transition-colors relative">
                                        <img src="<?php echo !empty($device['image_data']) ? 'data:image/jpeg;base64,' . htmlspecialchars($device['image_data']) : htmlspecialchars($imageUrl); ?>" 
                                             alt="<?php echo htmlspecialchars($device['model_name']); ?>" 
                                             class="w-full h-full object-contain mix-blend-multiply">
                                        <div class="absolute -top-2 -right-2 bg-slate-800 text-white text-[10px] font-bold w-5 h-5 rounded-full flex items-center justify-center shadow-sm">
                                            <?php echo htmlspecialchars($device['quantity']); ?>
                                        </div>
                                    </div>
                                    <div class="flex-grow min-w-0 py-1 flex flex-col justify-between">
                                        <div>
                                            <p class="text-sm font-bold text-slate-900 truncate leading-tight"><?php echo htmlspecialchars($device['brand'] . ' ' . $device['model_name']); ?></p>
                                            <p class="text-[11px] font-medium text-slate-500 mt-1">
                                                <?php echo htmlspecialchars($device['config']['color']); ?> • <?php echo htmlspecialchars($device['config']['storage']); ?>
                                            </p>
                                        </div>
                                        <p class="text-sm font-extrabold text-slate-800">Rs. <?php echo number_format($device['total_item_price'], 2); ?></p>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="space-y-3 text-sm font-medium text-slate-600">
                            <div class="flex justify-between">
                                <span>Subtotal</span>
                                <span class="text-slate-900 font-bold">Rs. <?php echo number_format($subtotal, 2); ?></span>
                            </div>
                            <?php if ($discount_amount > 0): ?>
                                <div class="flex justify-between text-brand-600">
                                    <div class="flex items-center gap-1.5">
                                        <span>Discount</span>
                                        <span class="bg-brand-100 text-brand-700 text-[9px] px-1.5 py-0.5 rounded font-bold uppercase tracking-wider border border-brand-200"><?php echo htmlspecialchars($applied_coupon['code'] ?? ''); ?></span>
                                    </div>
                                    <span class="font-bold">-Rs. <?php echo number_format($discount_amount, 2); ?></span>
                                </div>
                            <?php endif; ?>
                            <div class="flex justify-between">
                                <span>Shipping</span>
                                <span class="text-green-600 font-bold uppercase tracking-wider text-xs">Free</span>
                            </div>
                            
                            <div class="pt-4 mt-2 border-t border-dashed border-gray-200">
                                <div class="flex justify-between items-end">
                                    <span class="font-bold text-slate-800 text-base">Total to Pay</span>
                                    <div class="text-right">
                                        <span class="text-3xl font-black text-slate-900 tracking-tight">Rs. <?php echo number_format($final_total, 2); ?></span>
                                    </div>
                                </div>
                                <p class="text-[10px] text-right text-slate-400 uppercase tracking-widest mt-1">Includes GST</p>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </section>
    </main>
    
    <!-- Cinematic Loading Overlay -->
    <div class="modal-backdrop" id="loading-overlay">
        <div class="text-center bg-white/90 backdrop-blur-xl p-10 rounded-[2rem] shadow-2xl border border-white flex flex-col items-center transform transition-transform scale-100">
            <div class="loader-ring mb-6"></div>
            <h3 class="text-xl font-extrabold text-slate-900 tracking-tight">Processing Payment</h3>
            <p class="text-sm font-medium text-slate-500 mt-2 max-w-[250px]">Please do not hit back or close this window...</p>
        </div>
    </div>

    <!-- Simulated Test Gateway Modal -->
    <div class="modal-backdrop" id="test-gateway-modal">
        <div class="bg-white rounded-[2rem] shadow-2xl p-8 max-w-sm w-[90%] text-center relative modal-content">
            <div class="w-16 h-16 bg-blue-50 border-4 border-blue-100 rounded-full flex items-center justify-center mx-auto mb-4 text-brand-600 shadow-inner">
                <i class="fas fa-lock text-2xl"></i>
            </div>
            <h4 class="text-xl font-extrabold text-slate-900 mb-2">Test Gateway</h4>
            <p class="text-sm font-medium text-slate-500 mb-6 leading-relaxed">Enter developer security PIN to simulate a successful transaction. Incorrect PIN will simulate a failure.</p>
            
            <input type="password" id="test-pin-input" class="w-full text-center text-3xl tracking-[0.5em] font-bold border-2 border-slate-200 rounded-xl py-3 mb-6 focus:border-brand-500 focus:ring-4 focus:ring-brand-500/20 focus:outline-none transition-all" placeholder="****" maxlength="4">
            
            <div class="flex gap-3">
                <button id="test-cancel-btn" class="w-1/2 py-3.5 bg-slate-100 text-slate-700 font-bold rounded-xl hover:bg-slate-200 transition-colors shadow-sm">Cancel</button>
                <button id="test-submit-btn" class="w-1/2 py-3.5 bg-brand-600 text-white font-bold rounded-xl hover:bg-brand-700 transition-colors shadow-lg shadow-brand-500/30">Submit</button>
            </div>
        </div>
    </div>

    <!-- Cinematic Success Receipt Modal -->
    <div class="modal-backdrop" id="confirmation-overlay">
        <div class="receipt-modal">
            <div class="h-4 w-full bg-[url('data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIyMCIgaGVpZ2h0PSIxMCI+PGNpcmNsZSBjeD0iMTAiIGN5PSIwIiByPSIxMCIgZmlsbD0iI2Y0ZjdmNiIvPjwvc3ZnPg==')] bg-repeat-x rotate-180"></div>
            
            <div class="p-8 text-center bg-brand-50/30">
                <div class="success-icon-wrapper w-20 h-20 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-5 shadow-inner">
                    <i class="fas fa-check text-4xl text-green-500"></i>
                </div>
                <h2 class="text-2xl font-extrabold text-slate-900 mb-1">Payment Successful!</h2>
                <p class="text-sm font-medium text-slate-500">Your order has been placed securely.</p>
            </div>
            
            <div class="px-8 pb-8 pt-2">
                <div class="border-t border-dashed border-slate-300 pt-6 space-y-4">
                    <div class="flex justify-between items-center text-sm">
                        <span class="text-slate-500 font-medium">Transaction ID</span>
                        <span class="font-mono font-bold text-slate-800 bg-slate-100 px-2 py-1 rounded" id="order-id">PENDING</span>
                    </div>
                    <div class="flex justify-between items-center text-sm">
                        <span class="text-slate-500 font-medium">Amount Paid</span>
                        <span class="font-extrabold text-brand-600 text-base">Rs. <?php echo number_format($final_total, 2); ?></span>
                    </div>
                    <div class="flex justify-between items-center text-sm">
                        <span class="text-slate-500 font-medium">Est. Delivery</span>
                        <span class="font-bold text-slate-800 flex items-center gap-1.5"><i class="fas fa-truck-fast text-green-500"></i> <?php echo htmlspecialchars($estimated_delivery); ?></span>
                    </div>
                </div>

                <div class="mt-8 pt-4 border-t border-slate-100 flex justify-center">
                    <div class="flex items-center gap-2 text-xs font-bold text-slate-400">
                        <i class="fas fa-circle-notch fa-spin"></i> Redirecting to dashboard...
                    </div>
                </div>
            </div>
            
            <div class="h-4 w-full bg-[url('data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIyMCIgaGVpZ2h0PSIxMCI+PGNpcmNsZSBjeD0iMTAiIGN5PSIwIiByPSIxMCIgZmlsbD0iI2Y0ZjdmNiIvPjwvc3ZnPg==')] bg-repeat-x"></div>
        </div>
    </div>

    <!-- Error Modal -->
    <div id="message-modal-overlay" class="modal-backdrop">
        <div class="bg-white rounded-[2rem] shadow-2xl p-8 max-w-sm w-[90%] text-center relative modal-content">
            <div class="w-16 h-16 bg-red-50 border-4 border-red-100 rounded-full flex items-center justify-center mx-auto mb-4 text-red-500 shadow-inner">
                <i class="fas fa-times text-2xl"></i>
            </div>
            <h4 id="modal-title" class="text-xl font-extrabold text-slate-900 mb-2"></h4>
            <p id="modal-message" class="text-sm font-medium text-slate-500 mb-8 leading-relaxed"></p>
            <button id="modal-close-btn" class="w-full py-3.5 bg-slate-900 text-white font-bold rounded-xl hover:bg-slate-800 transition-colors shadow-lg">Try Again</button>
        </div>
    </div>

    <div id="toast" class="toast"></div>

    <?php include 'footer.php'; ?>

    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
    <script>
        function showCustomModal(title, message) {
            const modalOverlay = document.getElementById('message-modal-overlay');
            const modalContent = modalOverlay.querySelector('.modal-content');
            
            document.getElementById('modal-title').textContent = title;
            document.getElementById('modal-message').textContent = message;
            
            modalOverlay.classList.add('show');
            setTimeout(() => modalContent.classList.replace('scale-95', 'scale-100'), 10);
            
            document.getElementById('modal-close-btn').onclick = () => hideCustomModal(); 
        }

        function hideCustomModal() {
            const modalOverlay = document.getElementById('message-modal-overlay');
            const modalContent = modalOverlay.querySelector('.modal-content');
            
            modalContent.classList.replace('scale-100', 'scale-95');
            setTimeout(() => modalOverlay.classList.remove('show'), 300);
        }
        
        let toastTimeout;
        const showToast = (message, type = 'success') => {
            const toast = document.getElementById('toast');
            toast.innerHTML = type === 'success' 
                ? `<i class="fas fa-check-circle text-lg"></i> <span>${message}</span>`
                : `<i class="fas fa-exclamation-circle text-lg"></i> <span>${message}</span>`;
            toast.className = `toast show ${type}`;
            clearTimeout(toastTimeout);
            toastTimeout = setTimeout(() => {
                toast.classList.remove('show');
            }, 3000);
        };

        // --- Shared Payment Processor Function ---
        function processPaymentSuccess(paymentId) {
            document.getElementById('loading-overlay').classList.add('show'); 
            
            fetch('process_payment.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    payment_id: paymentId,
                    add_id: '<?php echo $add_id; ?>',
                    subtotal_amount: <?php echo $subtotal; ?>,
                    discount_amount: <?php echo $discount_amount; ?>,
                    total_amount: <?php echo $final_total; ?>,
                    devices: <?php echo json_encode($devices); ?>
                })
            })
            .then(response => {
                document.getElementById('loading-overlay').classList.remove('show'); 
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    document.getElementById('order-id').textContent = data.order_id;
                    document.getElementById('confirmation-overlay').classList.add('show'); 
                    showToast('Payment successful! Order placed.', 'success');
                    
                    setTimeout(() => {
                        window.location.href = 'payment_confirmation.php?order_id=' + data.order_id;
                    }, 5000); 
                } else {
                    showCustomModal('Payment Failed', data.message || 'Order processing failed. Please try again.');
                    showToast(data.message || 'Order processing failed.', 'error');
                }
            })
            .catch(error => {
                document.getElementById('loading-overlay').classList.remove('show'); 
                showCustomModal('Error', 'An error occurred during payment processing. Please try again.');
                showToast('Error processing payment. Please try again.', 'error');
                console.error('Error:', error);
            });
        }

        // --- Razorpay Options ---
        var rawAmount = <?php echo (float)$final_total; ?>;
        var rzpAmount = Math.max(100, Math.round(rawAmount * 100));

        var options = {
            "key": "rzp_test_1DP5mmOlF5G5ag", 
            "amount": rzpAmount,
            "currency": "INR",
            "name": "GadgetGo",
            "description": "Test Transaction",
            "handler": function (response) {
                processPaymentSuccess(response.razorpay_payment_id);
            },
            "prefill": {
                "name": "<?php echo !empty($user['u_name']) ? htmlspecialchars($user['u_name']) : 'Test User'; ?>",
                "email": "<?php echo !empty($user['email']) ? htmlspecialchars($user['email']) : 'test@example.com'; ?>",
                "contact": "<?php echo !empty($user['phone_no']) ? htmlspecialchars($user['phone_no']) : '9999999999'; ?>"
            },
            "theme": { "color": "#2563eb" } 
        };

        // --- Master Pay Button Click Handler ---
        document.getElementById('pay-btn').onclick = function(e) {
            e.preventDefault(); 
            const selectedMethod = document.querySelector('input[name="payment_method"]:checked').value;

            if (selectedMethod === 'razorpay') {
                // Initialize real Razorpay
                var rzp = new Razorpay(options);
                rzp.on('payment.failed', function (response){
                    showCustomModal('Payment Failed', response.error.description || 'Your payment was declined by the bank.');
                });
                rzp.open();
            } else if (selectedMethod === 'test') {
                // Open our custom Simulated Test Gateway Modal
                const testModal = document.getElementById('test-gateway-modal');
                const testContent = testModal.querySelector('.modal-content');
                document.getElementById('test-pin-input').value = ''; // clear previous pin
                
                testModal.classList.add('show');
                setTimeout(() => testContent.classList.replace('scale-95', 'scale-100'), 10);
            }
        };

        // --- Test Gateway Modal Logic ---
        document.getElementById('test-cancel-btn').onclick = function() {
            const testModal = document.getElementById('test-gateway-modal');
            const testContent = testModal.querySelector('.modal-content');
            
            testContent.classList.replace('scale-100', 'scale-95');
            setTimeout(() => testModal.classList.remove('show'), 300);
            
            setTimeout(() => {
                showCustomModal('Payment Cancelled', 'You cancelled the test payment.');
            }, 350);
        };

        document.getElementById('test-submit-btn').onclick = function() {
            const pin = document.getElementById('test-pin-input').value;
            const testModal = document.getElementById('test-gateway-modal');
            const testContent = testModal.querySelector('.modal-content');
            
            // Close the modal
            testContent.classList.replace('scale-100', 'scale-95');
            setTimeout(() => testModal.classList.remove('show'), 300);

            // Check PIN logic
            if (pin === '9009') {
                // Simulate a tiny delay for "banking validation"
                document.getElementById('loading-overlay').classList.add('show');
                setTimeout(() => {
                    document.getElementById('loading-overlay').classList.remove('show');
                    const mockPaymentId = 'pay_test_' + Math.random().toString(36).substring(2, 10);
                    processPaymentSuccess(mockPaymentId);
                }, 800);
            } else {
                // Invalid PIN
                setTimeout(() => {
                    showCustomModal('Payment Failed', 'Invalid security PIN entered. The bank declined the test transaction.');
                }, 350);
            }
        };

    </script>
</body>
</html>