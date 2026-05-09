<?php
// Start session and output buffering
session_start();
ob_start();

// 1. --- AUTHENTICATION & CONFIG ---
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

// --- DATABASE CONNECTION ---
// Include the external database connection file
require_once 'db.php';

// Set charset to ensure emojis and special characters work correctly
if (isset($conn) && $conn instanceof mysqli) {
    $conn->set_charset("utf8mb4");
}

// Initialize messages
$success_msg = "";
$error_msg = "";

// Handle logout
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: login.php");
    exit();
}

// --- ADDED: Check for admin_sidebar.php ---
$sidebar_path = 'admin_sidebar.php';
if (!file_exists($sidebar_path)) {
    die("Error: `admin_sidebar.php` not found. Please ensure it's in the correct directory.");
}

// --- FIX: Check if columns exist before altering table ---
function columnExists($conn, $table, $column) {
    // Use DATABASE() to get the current database name
    $result = $conn->query("SELECT COUNT(*) as 'exists' 
                           FROM information_schema.columns 
                           WHERE table_schema = DATABASE() 
                           AND table_name = '$table' 
                           AND column_name = '$column'");
    if ($result && $result->fetch_assoc()['exists'] > 0) {
        return true;
    }
    return false;
}

if (!columnExists($conn, 'orders', 'coupon_type')) {
    $conn->query("ALTER TABLE orders ADD COLUMN coupon_type VARCHAR(20) NULL");
}
if (!columnExists($conn, 'orders', 'coupon_id')) {
    $conn->query("ALTER TABLE orders ADD COLUMN coupon_id INT(11) NULL");
}
// --- END FIX ---


// 2. --- AJAX API HANDLERS ---

// Handle POST request to update order status
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['order_id']) && isset($_POST['status'])) {
    ob_end_clean();
    header('Content-Type: application/json; charset=UTF-8');
    
    try {
        $order_id = intval($_POST['order_id']);
        $status = $_POST['status'];
        $valid_statuses = ['Pending', 'Processing', 'Shipped', 'Delivered', 'Cancelled'];
        
        if (!in_array($status, $valid_statuses)) {
            throw new Exception("Invalid status value.");
        }

        $stmt = $conn->prepare("UPDATE orders SET status = ? WHERE order_id = ?");
        $stmt->bind_param("si", $status, $order_id);
        $stmt->execute();
        
        if ($stmt->affected_rows > 0) {
            echo json_encode(['status' => 'success', 'message' => 'Order status updated to ' . $status]);
        } else {
            // This is not an error if the status is the same, so we'll send success but with a different message.
            echo json_encode(['status' => 'success', 'message' => 'Order status is already ' . $status]);
        }
        $stmt->close();
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . htmlspecialchars($e->getMessage())]);
    }
    exit;
}

// 3. --- FULL PAGE LOAD (GET Request) ---

// Fetch orders with coupon details
$orders = [];
$searchable_data = [];
$sql = "
    SELECT o.order_id, o.total_amount, o.order_date, o.status, o.subtotal_amount, o.discount_amount, o.coupon_id, o.coupon_type,
           dc.coupon_id AS dc_coupon_id, dc.coupon_code, dc.discount_type, dc.discount_value, dc.valid_from, dc.valid_until, dc.status AS coupon_status, dc.max_uses, dc.uses_count, dc.min_order_amount,
           u.u_name, u.email, u.phone_no,
           a.add1, a.add2, a.area, a.pincode, a.phone AS address_phone, a.latitude, a.longitude,
           p.payment_id, p.amount AS payment_amount, p.status AS payment_status, p.payment_date,
           oi.order_item_id, oi.device_id, oi.variant_id, oi.quantity, oi.unit_price, oi.total_price,
           d.brand, d.model_name,
           di.color, di.ram, di.storage,
           (SELECT image_data FROM images WHERE device_id = d.device_id AND color = di.color LIMIT 1) AS image_data
    FROM orders o
    JOIN user u ON o.user_id = u.user_id
    JOIN address a ON o.add_id = a.add_id
    LEFT JOIN payment p ON o.order_id = p.order_id
    JOIN order_items oi ON o.order_id = oi.order_id
    JOIN device d ON oi.device_id = d.device_id
    JOIN device_info di ON oi.variant_id = di.device_info_id
    LEFT JOIN discounts_and_coupons dc ON o.coupon_id = dc.coupon_id
    ORDER BY o.order_date DESC, o.order_id, oi.order_item_id
";

try {
    $result = $conn->query($sql);
    if (!$result) {
        throw new Exception("Query failed: " . $conn->error);
    }
    
    $raw_results = $result->fetch_all(MYSQLI_ASSOC);

    foreach ($raw_results as $row) {
        $order_id = $row['order_id'];
        if (!isset($orders[$order_id])) {
            // Coupon logic
            $coupon_code = 'None';
            $discount_type = 'N/A';
            $discount_value = 'N/A';
            $discount_amount = $row['discount_amount'] ?? 0.00;
            $valid_from = 'N/A';
            $valid_until = 'N/A';
            $coupon_status = 'N/A';
            $max_uses = 'N/A';
            $uses_count = 'N/A';
            $min_order_amount = 'N/A';
            $coupon_id = $row['dc_coupon_id'] ?? null;

            if ($row['coupon_id'] && $row['coupon_code']) {
                $coupon_code = $row['coupon_code'];
                $discount_type = $row['discount_type'];
                $discount_value = $row['discount_type'] === 'percentage' ? $row['discount_value'] . '%' : '₹' . number_format($row['discount_value'], 2);
                $valid_from = $row['valid_from'] ? date('M d, Y', strtotime($row['valid_from'])) : 'N/A';
                $valid_until = $row['valid_until'] ? date('M d, Y', strtotime($row['valid_until'])) : 'N/A';
                $coupon_status = $row['coupon_status'];
                $max_uses = $row['max_uses'] > 0 ? $row['max_uses'] : 'Unlimited';
                $uses_count = $row['uses_count'];
                $min_order_amount = '₹' . number_format($row['min_order_amount'], 2);

                // Update coupon_type and coupon_id in orders table
                // Check if coupon_type is already set to avoid unnecessary updates
                if (empty($row['coupon_type']) && !empty($row['discount_type'])) {
                    $updateStmt = $conn->prepare("UPDATE orders SET coupon_type = ?, coupon_id = ? WHERE order_id = ?");
                    if ($updateStmt) {
                        $updateStmt->bind_param("sii", $row['discount_type'], $row['dc_coupon_id'], $order_id);
                        $updateStmt->execute();
                        $updateStmt->close();
                    }
                }
            }

            $orders[$order_id] = [
                'order_id' => $row['order_id'],
                'user' => [
                    'name' => $row['u_name'],
                    'email' => $row['email'],
                    'phone' => $row['phone_no']
                ],
                'address' => [
                    'add1' => $row['add1'],
                    'add2' => $row['add2'],
                    'area' => $row['area'],
                    'pincode' => $row['pincode'],
                    'phone' => $row['address_phone'],
                    'latitude' => $row['latitude'],
                    'longitude' => $row['longitude']
                ],
                'payment' => [
                    'payment_id' => $row['payment_id'],
                    'amount' => $row['payment_amount'],
                    'status' => $row['payment_status'],
                    'date' => $row['payment_date']
                ],
                'coupon' => [
                    'coupon_id' => $coupon_id,
                    'coupon_code' => $coupon_code,
                    'discount_type' => $discount_type,
                    'discount_value' => $discount_value,
                    'discount_amount' => $discount_amount,
                    'valid_from' => $valid_from,
                    'valid_until' => $valid_until,
                    'status' => $coupon_status,
                    'max_uses' => $max_uses,
                    'uses_count' => $uses_count,
                    'min_order_amount' => $min_order_amount
                ],
                'total_amount' => $row['total_amount'],
                'subtotal_amount' => $row['subtotal_amount'] ?? 0.00,
                'order_date' => $row['order_date'],
                'status' => $row['status'],
                'items' => []
            ];
            
            // Add data to searchable array
            $searchable_data[] = ['value' => (string)$row['order_id'], 'type' => 'Order ID'];
            $searchable_data[] = ['value' => $row['u_name'], 'type' => 'User'];
            $searchable_data[] = ['value' => $row['email'], 'type' => 'Email'];
            $searchable_data[] = ['value' => $row['phone_no'], 'type' => 'Phone'];
            $searchable_data[] = ['value' => $row['order_date'], 'type' => 'Order Date'];
            $searchable_data[] = ['value' => $row['status'], 'type' => 'Status'];
            $searchable_data[] = ['value' => $row['payment_id'] ?? '', 'type' => 'Payment ID'];
            $searchable_data[] = ['value' => $row['payment_status'] ?? '', 'type' => 'Payment Status'];
            $searchable_data[] = ['value' => $row['payment_date'] ?? '', 'type' => 'Payment Date'];
            $searchable_data[] = ['value' => $row['add1'], 'type' => 'Address Line 1'];
            $searchable_data[] = ['value' => $row['add2'], 'type' => 'Address Line 2'];
            $searchable_data[] = ['value' => $row['area'], 'type' => 'Area'];
            $searchable_data[] = ['value' => $row['pincode'], 'type' => 'Pincode'];
            $searchable_data[] = ['value' => $row['address_phone'], 'type' => 'Address Phone'];
            if ($coupon_code !== 'None') {
                $searchable_data[] = ['value' => $coupon_code, 'type' => 'Coupon Code'];
            }
        }
        $orders[$order_id]['items'][] = [
            'device_id' => $row['device_id'],
            'brand' => $row['brand'],
            'model_name' => $row['model_name'],
            'color' => $row['color'],
            'ram' => $row['ram'],
            'storage' => $row['storage'],
            'quantity' => $row['quantity'],
            'unit_price' => $row['unit_price'],
            'total_price' => $row['total_price'],
            'image_data' => $row['image_data']
        ];
        $searchable_data[] = ['value' => $row['brand'], 'type' => 'Brand'];
        $searchable_data[] = ['value' => $row['model_name'], 'type' => 'Model'];
        $searchable_data[] = ['value' => $row['color'], 'type' => 'Color'];
        $searchable_data[] = ['value' => $row['ram'], 'type' => 'RAM'];
        $searchable_data[] = ['value' => $row['storage'], 'type' => 'Storage'];
    }
    
    // Remove duplicates
    $searchable_data = array_values(array_filter(array_map("unserialize", array_unique(array_map("serialize", $searchable_data))), function($item) { return !empty($item['value']); }));

} catch (Exception $e) {
    ob_end_clean();
    die("Query failed: " . $e->getMessage());
}

$conn->close();

// Set active page for sidebar
$active_page = 'orders';
$admin_name = $_SESSION['admin_name'] ?? 'Administrator';
?>

<!DOCTYPE html>
<html lang="en" class="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Order Management</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    fontFamily: { sans: ['"Plus Jakarta Sans"', 'sans-serif'] },
                    colors: { 
                        primary: {"50":"#eff6ff","100":"#dbeafe","200":"#bfdbfe","300":"#93c5fd","400":"#60a5fa","500":"#3b82f6","600":"#2563eb","700":"#1d4ed8","800":"#1e40af","900":"#1e3a8a","950":"#172554"} 
                    }
                }
            }
        }
        if (localStorage.getItem('theme') === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <style>
        .glass-card {
            background: rgba(255, 255, 255, 0.7);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.3);
        }
        .dark .glass-card {
            background: rgba(30, 41, 59, 0.7);
            border: 1px solid rgba(255, 255, 255, 0.05);
        }
        .order-card-hover:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 24px -8px rgba(0,0,0,0.15);
        }
        .dark .order-card-hover:hover {
            box-shadow: 0 12px 24px -8px rgba(0,0,0,0.5);
        }
        
        /* Sidebar transition */
        .sidebar-transition { transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
        .sidebar-overlay {
            position: fixed; inset: 0; background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(4px);
            z-index: 40; opacity: 0; visibility: hidden; transition: all 0.3s ease;
        }
        .sidebar-overlay.active { opacity: 1; visibility: visible; }
    </style>
</head>
<body class="bg-slate-50 dark:bg-slate-900 text-slate-800 dark:text-slate-200 transition-colors duration-200 min-h-screen flex flex-col font-sans">

    <?php include 'admin_sidebar.php'; ?>
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <div class="sidebar-transition lg:pl-[280px] flex flex-col min-h-screen w-full relative z-10">
        
        <!-- Header -->
        <header class="sticky top-0 z-30 bg-white/80 dark:bg-slate-900/80 backdrop-blur-xl border-b border-slate-200 dark:border-slate-800 h-20 flex items-center justify-between px-4 sm:px-8 transition-colors duration-200">
            <div class="flex items-center gap-4">
                <button id="mobileMenuBtn" class="lg:hidden w-10 h-10 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 flex items-center justify-center hover:bg-emerald-500 hover:text-white transition-colors focus:outline-none">
                    <i class="fas fa-bars text-lg"></i>
                </button>
                <div class="hidden md:flex flex-col">
                    <h2 class="text-lg font-extrabold text-slate-900 dark:text-white leading-tight">Order Management</h2>
                    <p class="text-xs font-medium text-slate-500 dark:text-slate-400 mt-0.5">Process and track customer orders</p>
                </div>
            </div>

            <div class="flex items-center gap-3 sm:gap-5">
                

                <button onclick="window.location.reload()" title="Refresh" class="text-slate-500 hover:text-emerald-600 dark:text-slate-400 dark:hover:text-emerald-400 transition-colors w-10 h-10 rounded-full flex items-center justify-center bg-slate-100 dark:bg-slate-800 hover:bg-emerald-50 border border-slate-200 dark:border-slate-700 shadow-sm">
                    <i class="fas fa-sync-alt"></i>
                </button>
                
                <button id="themeToggleBtn" class="text-slate-500 hover:text-emerald-600 dark:text-slate-400 dark:hover:text-emerald-400 transition-colors w-10 h-10 rounded-full flex items-center justify-center bg-slate-100 dark:bg-slate-800 hover:bg-emerald-50 border border-slate-200 dark:border-slate-700">
                    <i class="fas fa-moon hidden dark:block"></i>
                    <i class="fas fa-sun block dark:hidden"></i>
                </button>
            </div>
        </header>

        <!-- Main Content -->
        <main class="p-4 sm:p-8 flex-1">
            
            <!-- Controls Bar -->
            <div class="flex flex-col xl:flex-row justify-between items-start xl:items-center mb-8 gap-4 glass-card p-4 rounded-3xl shadow-sm relative z-20">
                <div class="flex items-center gap-4 w-full xl:w-auto">
                    <div class="w-12 h-12 shrink-0 rounded-full bg-emerald-100 dark:bg-emerald-900/30 text-emerald-600 dark:text-emerald-400 flex items-center justify-center text-xl shadow-inner">
                        <i class="fas fa-box"></i>
                    </div>
                    <div>
                        <h3 class="text-2xl font-extrabold text-slate-900 dark:text-white"><span id="orderCountDisplay"><?php echo count($orders); ?></span> Orders</h3>
                        <p class="text-sm font-medium text-slate-500 dark:text-slate-400">Manage your orders</p>
                    </div>
                </div>
                
                <div class="flex flex-col sm:flex-row gap-3 w-full xl:w-auto relative">
                    <!-- Search with Suggestions -->
                    <div class="relative w-full sm:w-64 lg:w-80 group">
                        <div class="flex items-center bg-white dark:bg-slate-900 px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 focus-within:border-emerald-500 focus-within:ring-2 focus-within:ring-emerald-500/20 transition-all shadow-sm">
                            <i class="fas fa-search text-slate-400"></i>
                            <input type="text" id="searchInput" placeholder="Search user, ID, phone..." autocomplete="off" class="bg-transparent border-none outline-none text-sm font-medium ml-3 w-full text-slate-700 dark:text-slate-200 placeholder-slate-400">
                        </div>
                        <!-- Suggestions Dropdown -->
                        <div id="searchSuggestions" class="absolute left-0 right-0 top-full mt-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-xl overflow-hidden z-50 hidden max-h-60 overflow-y-auto">
                            <!-- JS injected suggestions -->
                        </div>
                    </div>
                    
                    <!-- Filter Dropdown -->
                    <div class="relative">
                        <select id="statusFilter" class="w-full sm:w-auto bg-white dark:bg-slate-900 px-4 py-2.5 pr-8 rounded-xl border border-slate-200 dark:border-slate-700 text-sm font-medium text-slate-700 dark:text-slate-200 focus:outline-none focus:border-emerald-500 shadow-sm appearance-none cursor-pointer">
                            <option value="all">All Statuses</option>
                            <option value="pending">Pending</option>
                            <option value="processing">Processing</option>
                            <option value="shipped">Shipped</option>
                            <option value="delivered">Delivered</option>
                            <option value="cancelled">Cancelled</option>
                        </select>
                        <i class="fas fa-chevron-down text-xs text-slate-400 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                    </div>
                    
                    <!-- Sort Dropdown -->
                    <div class="relative">
                        <select id="sortOrders" class="w-full sm:w-auto bg-white dark:bg-slate-900 px-4 py-2.5 pr-8 rounded-xl border border-slate-200 dark:border-slate-700 text-sm font-medium text-slate-700 dark:text-slate-200 focus:outline-none focus:border-emerald-500 shadow-sm appearance-none cursor-pointer">
                            <option value="newest">Newest First</option>
                            <option value="oldest">Oldest First</option>
                            <option value="price-high">Highest Amount</option>
                            <option value="price-low">Lowest Amount</option>
                        </select>
                        <i class="fas fa-chevron-down text-xs text-slate-400 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                    </div>
                </div>
            </div>

            <!-- Orders Grid -->
            <?php if ($orders): ?>
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6" id="ordersGrid">
                    <?php foreach ($orders as $order_id => $order): ?>
                        <div class="order-card glass-card rounded-2xl overflow-hidden order-card-hover transition-all duration-300 flex flex-col" data-status="<?php echo strtolower($order['status']); ?>" data-timestamp="<?php echo strtotime($order['order_date']); ?>" data-amount="<?php echo $order['total_amount']; ?>" data-search="<?php echo htmlspecialchars(implode(' ', array_filter([
                            $order['order_id'], $order['user']['name'], $order['user']['email'], $order['user']['phone'],
                            $order['order_date'], $order['status'], $order['payment']['payment_id'] ?? '',
                            $order['payment']['status'] ?? '', $order['address']['add1'],
                            $order['address']['area'], $order['address']['pincode'],
                            $order['coupon']['coupon_code'],
                            implode(' ', array_map(function($item) {
                                return implode(' ', array_filter([$item['brand'], $item['model_name'], $item['color'], $item['ram'], $item['storage']]));
                            }, $order['items']))
                        ], function($value) { return !empty($value); }))); ?>">
                            
                            <!-- Card Header -->
                            <div class="p-5 border-b border-slate-200 dark:border-slate-700 bg-white/40 dark:bg-slate-800/40 flex justify-between items-center">
                                <div>
                                    <h3 class="text-lg font-bold text-slate-900 dark:text-white">Order #<?php echo htmlspecialchars($order['order_id']); ?></h3>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 font-medium"><i class="far fa-calendar-alt mr-1"></i> <?php echo date('M d, Y h:i A', strtotime($order['order_date'])); ?></p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <?php if ($order['coupon']['coupon_code'] !== 'None'): ?>
                                        <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-indigo-100 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-800" title="Coupon: <?php echo htmlspecialchars($order['coupon']['coupon_code']); ?>">
                                            <i class="fas fa-ticket-alt"></i>
                                        </span>
                                    <?php endif; ?>
                                    
                                    <?php 
                                        $statusClass = '';
                                        switch(strtolower($order['status'])) {
                                            case 'pending': $statusClass = 'bg-amber-100 text-amber-700 border-amber-200 dark:bg-amber-900/30 dark:text-amber-400 dark:border-amber-800'; break;
                                            case 'processing': $statusClass = 'bg-blue-100 text-blue-700 border-blue-200 dark:bg-blue-900/30 dark:text-blue-400 dark:border-blue-800'; break;
                                            case 'shipped': $statusClass = 'bg-indigo-100 text-indigo-700 border-indigo-200 dark:bg-indigo-900/30 dark:text-indigo-400 dark:border-indigo-800'; break;
                                            case 'delivered': $statusClass = 'bg-emerald-100 text-emerald-700 border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-400 dark:border-emerald-800'; break;
                                            case 'cancelled': $statusClass = 'bg-rose-100 text-rose-700 border-rose-200 dark:bg-rose-900/30 dark:text-rose-400 dark:border-rose-800'; break;
                                            default: $statusClass = 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:border-slate-700';
                                        }
                                    ?>
                                    <span class="px-3 py-1 rounded-full text-xs font-bold border <?php echo $statusClass; ?>">
                                        <?php echo htmlspecialchars($order['status']); ?>
                                    </span>
                                </div>
                            </div>
                            
                            <!-- Card Body -->
                            <div class="p-5 flex-1 flex flex-col gap-4">
                                <!-- User & Address -->
                                <div class="bg-slate-50 dark:bg-slate-800/50 rounded-xl p-4 border border-slate-100 dark:border-slate-700/50">
                                    <div class="flex items-center gap-2 mb-3 text-emerald-600 dark:text-emerald-400 font-bold text-sm">
                                        <i class="fas fa-user-circle"></i> Customer Details
                                    </div>
                                    <p class="text-sm font-semibold text-slate-800 dark:text-slate-200"><?php echo htmlspecialchars($order['user']['name']); ?></p>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1"><i class="fas fa-envelope w-4"></i> <?php echo htmlspecialchars($order['user']['email']); ?></p>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1"><i class="fas fa-phone w-4"></i> <?php echo htmlspecialchars($order['user']['phone']); ?></p>
                                    
                                    <div class="mt-3 pt-3 border-t border-slate-200 dark:border-slate-700">
                                        <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
                                            <i class="fas fa-map-marker-alt w-4 text-slate-400"></i> 
                                            <?php echo htmlspecialchars($order['address']['add1'] . ', ' . $order['address']['add2']); ?><br>
                                            <span class="ml-4"><?php echo htmlspecialchars($order['address']['area'] . ' - ' . $order['address']['pincode']); ?></span>
                                        </p>
                                        <?php if ($order['address']['latitude'] && $order['address']['longitude']): ?>
                                            <a href="https://www.google.com/maps?q=<?php echo $order['address']['latitude']; ?>,<?php echo $order['address']['longitude']; ?>" target="_blank" class="text-xs text-emerald-600 hover:text-emerald-700 dark:text-emerald-400 dark:hover:text-emerald-300 font-medium inline-block mt-2 ml-4 transition-colors">
                                                <i class="fas fa-external-link-alt mr-1"></i> View on Map
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <!-- Payment Info -->
                                <div class="grid grid-cols-2 gap-3">
                                    <div class="bg-slate-50 dark:bg-slate-800/50 rounded-xl p-3 border border-slate-100 dark:border-slate-700/50">
                                        <p class="text-[10px] uppercase tracking-wider font-bold text-slate-400 mb-1">Payment Status</p>
                                        <p class="text-sm font-semibold text-slate-800 dark:text-slate-200"><?php echo htmlspecialchars($order['payment']['status'] ?: 'Pending'); ?></p>
                                        <?php if($order['payment']['payment_id']): ?>
                                        <p class="text-[10px] text-slate-500 mt-1 font-mono truncate" title="<?php echo htmlspecialchars($order['payment']['payment_id']); ?>"><?php echo htmlspecialchars($order['payment']['payment_id']); ?></p>
                                        <?php endif; ?>
                                    </div>
                                    <div class="bg-slate-50 dark:bg-slate-800/50 rounded-xl p-3 border border-slate-100 dark:border-slate-700/50">
                                        <p class="text-[10px] uppercase tracking-wider font-bold text-slate-400 mb-1">Coupon Used</p>
                                        <p class="text-sm font-semibold text-slate-800 dark:text-slate-200"><?php echo htmlspecialchars($order['coupon']['coupon_code']); ?></p>
                                        <?php if($order['coupon']['discount_amount'] > 0): ?>
                                        <p class="text-[10px] text-emerald-600 dark:text-emerald-400 mt-1 font-bold">-₹<?php echo number_format($order['coupon']['discount_amount'], 2); ?> off</p>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <!-- Order Items -->
                                <div>
                                    <div class="flex items-center gap-2 mb-3 text-slate-700 dark:text-slate-300 font-bold text-sm">
                                        <i class="fas fa-shopping-bag"></i> Order Items
                                    </div>
                                    <div class="flex flex-col gap-3">
                                    <?php foreach ($order['items'] as $item): ?>
                                        <div class="flex items-center gap-3 bg-white dark:bg-slate-800 p-3 rounded-xl border border-slate-200 dark:border-slate-700">
                                            <div class="w-14 h-14 rounded-lg bg-slate-50 dark:bg-slate-900 flex items-center justify-center p-1 border border-slate-100 dark:border-slate-800 shrink-0 cursor-pointer hover:scale-105 transition-transform" 
                                                 onclick="openImageModal('<?php echo $item['image_data'] ? 'data:image/jpeg;base64,' . base64_encode($item['image_data']) : ''; ?>')">
                                                <?php if ($item['image_data']): ?>
                                                    <img src="data:image/jpeg;base64,<?php echo base64_encode($item['image_data']); ?>" alt="Device" class="w-full h-full object-contain drop-shadow-md">
                                                <?php else: ?>
                                                    <i class="fas fa-mobile-alt text-slate-300 text-xl"></i>
                                                <?php endif; ?>
                                            </div>
                                            <div class="flex-1 min-w-0">
                                                <p class="text-sm font-bold text-slate-800 dark:text-slate-200 truncate" title="<?php echo htmlspecialchars($item['brand'] . ' ' . $item['model_name']); ?>">
                                                    <?php echo htmlspecialchars($item['brand'] . ' ' . $item['model_name']); ?>
                                                </p>
                                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                                    <?php echo htmlspecialchars($item['ram']); ?>GB / <?php echo htmlspecialchars($item['storage']); ?>GB / <span class="capitalize"><?php echo htmlspecialchars($item['color']); ?></span>
                                                </p>
                                            </div>
                                            <div class="text-right shrink-0">
                                                <p class="text-sm font-extrabold text-slate-900 dark:text-white">₹<?php echo number_format($item['total_price'], 2); ?></p>
                                                <p class="text-[10px] font-bold text-slate-500">Qty: <?php echo $item['quantity']; ?></p>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                    </div>
                                </div>
                                
                                <!-- Totals -->
                                <div class="mt-auto pt-4 border-t border-slate-200 dark:border-slate-700">
                                    <div class="flex justify-between items-center mb-1">
                                        <span class="text-xs font-semibold text-slate-500">Subtotal</span>
                                        <span class="text-xs font-bold text-slate-700 dark:text-slate-300">₹<?php echo number_format($order['subtotal_amount'], 2); ?></span>
                                    </div>
                                    <?php if($order['coupon']['discount_amount'] > 0): ?>
                                    <div class="flex justify-between items-center mb-1">
                                        <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400">Discount</span>
                                        <span class="text-xs font-bold text-emerald-600 dark:text-emerald-400">- ₹<?php echo number_format($order['coupon']['discount_amount'], 2); ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <div class="flex justify-between items-center mt-2">
                                        <span class="text-sm font-extrabold text-slate-900 dark:text-white">Total</span>
                                        <span class="text-lg font-black text-emerald-600 dark:text-emerald-400">₹<?php echo number_format($order['total_amount'], 2); ?></span>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Card Actions -->
                            <div class="p-4 bg-slate-50 dark:bg-slate-800/80 border-t border-slate-200 dark:border-slate-700 mt-auto">
                                <div class="flex flex-col gap-2">
                                    <?php if ($order['status'] == 'Pending'): ?>
                                        <button onclick="confirmStatusUpdate(<?php echo $order['order_id']; ?>, 'Processing', this)" class="w-full py-2.5 bg-emerald-500 hover:bg-emerald-600 text-white font-bold rounded-xl text-sm transition-all shadow-sm hover:shadow-emerald-500/30 flex items-center justify-center gap-2">
                                            <i class="fas fa-check-circle"></i> Approve Order
                                        </button>
                                        <button onclick="confirmStatusUpdate(<?php echo $order['order_id']; ?>, 'Cancelled', this)" class="w-full py-2 bg-white dark:bg-slate-800 text-rose-500 border border-rose-200 dark:border-rose-900/50 hover:bg-rose-50 dark:hover:bg-rose-900/30 font-bold rounded-xl text-sm transition-all flex items-center justify-center gap-2">
                                            <i class="fas fa-times-circle"></i> Cancel Order
                                        </button>
                                    <?php elseif ($order['status'] == 'Processing'): ?>
                                        <button onclick="confirmStatusUpdate(<?php echo $order['order_id']; ?>, 'Shipped', this)" class="w-full py-2.5 bg-blue-500 hover:bg-blue-600 text-white font-bold rounded-xl text-sm transition-all shadow-sm hover:shadow-blue-500/30 flex items-center justify-center gap-2">
                                            <i class="fas fa-truck"></i> Mark as Shipped
                                        </button>
                                        <button onclick="confirmStatusUpdate(<?php echo $order['order_id']; ?>, 'Cancelled', this)" class="w-full py-2 bg-white dark:bg-slate-800 text-rose-500 border border-rose-200 dark:border-rose-900/50 hover:bg-rose-50 dark:hover:bg-rose-900/30 font-bold rounded-xl text-sm transition-all flex items-center justify-center gap-2">
                                            <i class="fas fa-times-circle"></i> Cancel Order
                                        </button>
                                    <?php elseif ($order['status'] == 'Shipped'): ?>
                                        <button onclick="confirmStatusUpdate(<?php echo $order['order_id']; ?>, 'Delivered', this)" class="w-full py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl text-sm transition-all shadow-sm hover:shadow-emerald-600/30 flex items-center justify-center gap-2">
                                            <i class="fas fa-box-open"></i> Mark as Delivered
                                        </button>
                                    <?php else: ?>
                                        <div class="w-full py-2.5 bg-slate-100 dark:bg-slate-800 text-slate-400 dark:text-slate-500 font-bold rounded-xl text-sm flex items-center justify-center gap-2 cursor-not-allowed border border-slate-200 dark:border-slate-700">
                                            <i class="fas fa-lock"></i> No Actions Available
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <div id="noResultsMsg" class="hidden py-16 flex flex-col items-center justify-center">
                    <div class="w-24 h-24 bg-slate-100 dark:bg-slate-800 rounded-full flex items-center justify-center mb-4 shadow-inner">
                        <i class="fas fa-search text-4xl text-slate-300 dark:text-slate-600"></i>
                    </div>
                    <h3 class="text-xl font-bold text-slate-700 dark:text-slate-300 mb-2">No orders found</h3>
                    <p class="text-slate-500 dark:text-slate-400 text-sm">Try adjusting your search terms.</p>
                </div>
                
            <?php else: ?>
                <div class="py-20 flex flex-col items-center justify-center glass-card rounded-3xl">
                    <div class="w-24 h-24 bg-slate-100 dark:bg-slate-800 rounded-full flex items-center justify-center mb-6 shadow-inner">
                        <i class="fas fa-box-open text-4xl text-slate-300 dark:text-slate-600"></i>
                    </div>
                    <h3 class="text-2xl font-extrabold text-slate-800 dark:text-white mb-2">No Orders Yet</h3>
                    <p class="text-slate-500 dark:text-slate-400 text-center max-w-md">When customers place orders, they will appear here for processing.</p>
                </div>
            <?php endif; ?>
        </main>
    </div>

    <!-- Status Update Modal -->
    <div id="statusModal" class="fixed inset-0 z-[100] flex items-center justify-center opacity-0 pointer-events-none transition-all duration-300 px-4">
        <div class="absolute inset-0 bg-slate-900/40 backdrop-blur-sm" onclick="closeStatusModal()"></div>
        <div class="bg-white dark:bg-slate-800 w-full max-w-md rounded-3xl shadow-2xl overflow-hidden relative z-10 transform scale-95 transition-transform duration-300" id="statusModalContent">
            <div class="p-6">
                <div class="w-12 h-12 rounded-2xl bg-indigo-100 dark:bg-indigo-900/30 text-indigo-600 dark:text-indigo-400 flex items-center justify-center text-xl mb-4" id="modalIconBox">
                    <i class="fas fa-sync-alt" id="modalIcon"></i>
                </div>
                <h3 class="text-xl font-extrabold text-slate-900 dark:text-white mb-2">Confirm Status Update</h3>
                <p class="text-sm text-slate-500 dark:text-slate-400 mb-6">Are you sure you want to change the status of <strong class="text-slate-700 dark:text-slate-200" id="modalOrderLabel">Order #---</strong> to <strong class="text-indigo-600 dark:text-indigo-400" id="modalStatusLabel">---</strong>?</p>
                
                <div class="flex gap-3">
                    <button onclick="closeStatusModal()" class="flex-1 px-4 py-3 bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-200 font-bold rounded-xl transition-colors text-sm">Cancel</button>
                    <button id="modalConfirmBtn" class="flex-1 px-4 py-3 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-xl transition-colors shadow-lg shadow-indigo-600/30 text-sm flex items-center justify-center gap-2">
                        <span>Confirm Update</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Image Modal -->
    <div id="imageModal" class="fixed inset-0 z-[100] flex items-center justify-center opacity-0 pointer-events-none transition-all duration-300 p-4">
        <div class="absolute inset-0 bg-black/80 backdrop-blur-md" onclick="closeImageModal()"></div>
        <div class="relative z-10 max-w-4xl w-full">
            <button onclick="closeImageModal()" class="absolute -top-12 right-0 w-10 h-10 bg-white/10 hover:bg-white/20 text-white rounded-full flex items-center justify-center transition-colors backdrop-blur-md">
                <i class="fas fa-times"></i>
            </button>
            <img id="expandedImg" src="" class="w-full h-auto max-h-[85vh] object-contain rounded-2xl shadow-2xl">
        </div>
    </div>

    <!-- Toast Notification -->
    <div id="toast" class="fixed bottom-6 right-6 z-[100] transform translate-y-24 opacity-0 transition-all duration-400 flex items-center gap-3 px-5 py-4 rounded-2xl shadow-2xl border pointer-events-none max-w-sm w-full sm:w-auto">
        <i id="toastIcon" class="text-xl"></i>
        <p id="toastMessage" class="text-sm font-bold"></p>
    </div>

    <script>
        // --- Sidebar & Mobile Menu ---
        const sidebar = document.getElementById('adminSidebar');
        const overlay = document.getElementById('sidebarOverlay');
        const mobileMenuBtn = document.getElementById('mobileMenuBtn');
        
        if (mobileMenuBtn && sidebar && overlay) {
            const toggleMenu = () => {
                sidebar.classList.toggle('active');
                overlay.classList.toggle('active');
                document.body.style.overflow = sidebar.classList.contains('active') ? 'hidden' : '';
            };
            mobileMenuBtn.addEventListener('click', toggleMenu);
            overlay.addEventListener('click', toggleMenu);
        }

        // --- Theme Toggle ---
        const themeBtn = document.getElementById('themeToggleBtn');
        const html = document.documentElement;
        if(themeBtn) {
            themeBtn.addEventListener('click', () => {
                html.classList.toggle('dark');
                localStorage.setItem('theme', html.classList.contains('dark') ? 'dark' : 'light');
            });
        }

        // --- Search, Filter & Sort Functionality ---
        const searchInput = document.getElementById('searchInput');
        const searchSuggestions = document.getElementById('searchSuggestions');
        const statusFilter = document.getElementById('statusFilter');
        const sortOrders = document.getElementById('sortOrders');
        const ordersGrid = document.getElementById('ordersGrid');
        const noRes = document.getElementById('noResultsMsg');
        const orderCountDisplay = document.getElementById('orderCountDisplay');
        
        let allCards = [];
        if (ordersGrid) {
            allCards = Array.from(ordersGrid.querySelectorAll('.order-card'));
        }

        function updateDisplay() {
            if (!ordersGrid) return;
            
            const term = searchInput.value.toLowerCase();
            const statusTerm = statusFilter.value;
            const sortVal = sortOrders.value;
            
            let visibleCount = 0;
            
            // Filter
            let filteredCards = allCards.filter(card => {
                const searchData = card.getAttribute('data-search').toLowerCase();
                const cardStatus = card.getAttribute('data-status');
                
                const matchesSearch = term === '' || searchData.includes(term);
                const matchesStatus = statusTerm === 'all' || cardStatus === statusTerm;
                
                if (matchesSearch && matchesStatus) {
                    return true;
                }
                return false;
            });
            
            // Sort
            filteredCards.sort((a, b) => {
                if (sortVal === 'newest') {
                    return parseInt(b.getAttribute('data-timestamp')) - parseInt(a.getAttribute('data-timestamp'));
                } else if (sortVal === 'oldest') {
                    return parseInt(a.getAttribute('data-timestamp')) - parseInt(b.getAttribute('data-timestamp'));
                } else if (sortVal === 'price-high') {
                    return parseFloat(b.getAttribute('data-amount')) - parseFloat(a.getAttribute('data-amount'));
                } else if (sortVal === 'price-low') {
                    return parseFloat(a.getAttribute('data-amount')) - parseFloat(b.getAttribute('data-amount'));
                }
                return 0;
            });
            
            // Apply DOM changes
            allCards.forEach(card => card.style.display = 'none'); // Hide all first
            
            // Append back in sorted order
            filteredCards.forEach(card => {
                ordersGrid.appendChild(card);
                card.style.display = 'flex';
                visibleCount++;
            });
            
            if (orderCountDisplay) orderCountDisplay.textContent = visibleCount;
            
            if (visibleCount === 0) {
                noRes.classList.remove('hidden');
                ordersGrid.classList.add('hidden');
            } else {
                noRes.classList.add('hidden');
                ordersGrid.classList.remove('hidden');
            }
        }
        
        // Suggestion generator
        function updateSuggestions(term) {
            if (!term || term.length < 2 || !ordersGrid) {
                if (searchSuggestions) searchSuggestions.classList.add('hidden');
                return;
            }
            
            // Collect unique matches (simple heuristic)
            let matches = new Set();
            allCards.forEach(card => {
                const searchData = card.getAttribute('data-search');
                // Extract possible suggestive words (name, id, phone)
                const parts = searchData.split(' ');
                parts.forEach(p => {
                    if (p.toLowerCase().includes(term) && p.length > 2) {
                        matches.add(p);
                    }
                });
            });
            
            const matchesArr = Array.from(matches).slice(0, 5); // top 5
            
            if (matchesArr.length > 0 && searchSuggestions) {
                searchSuggestions.innerHTML = matchesArr.map(match => `
                    <div class="px-4 py-2.5 hover:bg-slate-50 dark:hover:bg-slate-700/50 cursor-pointer text-sm font-medium text-slate-700 dark:text-slate-300 transition-colors suggestion-item">
                        <i class="fas fa-search text-slate-400 text-xs mr-2"></i> ${match}
                    </div>
                `).join('');
                
                searchSuggestions.classList.remove('hidden');
                
                // Add click handlers
                document.querySelectorAll('.suggestion-item').forEach(item => {
                    item.addEventListener('click', function() {
                        searchInput.value = this.innerText.trim();
                        searchSuggestions.classList.add('hidden');
                        updateDisplay();
                    });
                });
            } else if (searchSuggestions) {
                searchSuggestions.classList.add('hidden');
            }
        }

        if (searchInput && statusFilter && sortOrders) {
            searchInput.addEventListener('input', function(e) {
                updateDisplay();
                updateSuggestions(e.target.value.toLowerCase());
            });
            
            // Hide suggestions on outside click
            document.addEventListener('click', function(e) {
                if (searchSuggestions && !searchInput.contains(e.target) && !searchSuggestions.contains(e.target)) {
                    searchSuggestions.classList.add('hidden');
                }
            });
            
            // Show suggestions on focus
            searchInput.addEventListener('focus', function(e) {
                updateSuggestions(e.target.value.toLowerCase());
            });
            
            statusFilter.addEventListener('change', updateDisplay);
            sortOrders.addEventListener('change', updateDisplay);
            
            // Auto-search if query param present
            const urlParams = new URLSearchParams(window.location.search);
            if(urlParams.has('search')) {
                searchInput.value = urlParams.get('search');
            }
            if(urlParams.has('status')) {
                const validStatuses = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];
                if(validStatuses.includes(urlParams.get('status').toLowerCase())) {
                    statusFilter.value = urlParams.get('status').toLowerCase();
                }
            }
            
            // Initial render
            updateDisplay();
        }

        // --- Modal Logic ---
        let currentOrderId = null;
        let currentStatus = null;

        function confirmStatusUpdate(orderId, newStatus, btnElement) {
            currentOrderId = orderId;
            currentStatus = newStatus;
            
            document.getElementById('modalOrderLabel').textContent = `Order #${orderId}`;
            const statusLabel = document.getElementById('modalStatusLabel');
            statusLabel.textContent = newStatus;
            
            const modalBox = document.getElementById('statusModalContent');
            const iconBox = document.getElementById('modalIconBox');
            const icon = document.getElementById('modalIcon');
            const confirmBtn = document.getElementById('modalConfirmBtn');
            
            // Reset classes
            iconBox.className = 'w-12 h-12 rounded-2xl flex items-center justify-center text-xl mb-4 ';
            confirmBtn.className = 'flex-1 px-4 py-3 font-bold rounded-xl transition-colors shadow-lg text-sm flex items-center justify-center gap-2 text-white ';
            
            // Set dynamic colors
            if(newStatus === 'Cancelled') {
                statusLabel.className = 'text-rose-600 dark:text-rose-400';
                iconBox.classList.add('bg-rose-100', 'dark:bg-rose-900/30', 'text-rose-600', 'dark:text-rose-400');
                icon.className = 'fas fa-times-circle';
                confirmBtn.classList.add('bg-rose-600', 'hover:bg-rose-700', 'shadow-rose-600/30');
            } else if(newStatus === 'Processing' || newStatus === 'Delivered') {
                statusLabel.className = 'text-emerald-600 dark:text-emerald-400';
                iconBox.classList.add('bg-emerald-100', 'dark:bg-emerald-900/30', 'text-emerald-600', 'dark:text-emerald-400');
                icon.className = newStatus === 'Delivered' ? 'fas fa-box-open' : 'fas fa-check-circle';
                confirmBtn.classList.add('bg-emerald-600', 'hover:bg-emerald-700', 'shadow-emerald-600/30');
            } else { // Shipped
                statusLabel.className = 'text-blue-600 dark:text-blue-400';
                iconBox.classList.add('bg-blue-100', 'dark:bg-blue-900/30', 'text-blue-600', 'dark:text-blue-400');
                icon.className = 'fas fa-truck';
                confirmBtn.classList.add('bg-blue-600', 'hover:bg-blue-700', 'shadow-blue-600/30');
            }
            
            const modal = document.getElementById('statusModal');
            modal.classList.remove('opacity-0', 'pointer-events-none');
            setTimeout(() => { modalBox.classList.remove('scale-95'); }, 10);
        }

        function closeStatusModal() {
            const modal = document.getElementById('statusModal');
            const modalBox = document.getElementById('statusModalContent');
            modalBox.classList.add('scale-95');
            setTimeout(() => { modal.classList.add('opacity-0', 'pointer-events-none'); }, 300);
            currentOrderId = null;
            currentStatus = null;
        }

        // --- Execute Update (AJAX) ---
        document.getElementById('modalConfirmBtn').addEventListener('click', function() {
            if(!currentOrderId || !currentStatus) return;
            
            const btn = this;
            const originalHTML = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Updating...';
            btn.disabled = true;
            
            $.ajax({
                url: '', 
                type: 'POST',
                data: { order_id: currentOrderId, status: currentStatus },
                dataType: 'json',
                success: function(res) {
                    closeStatusModal();
                    if(res.status === 'success') {
                        showToast(res.message, 'success');
                        setTimeout(() => window.location.reload(), 1000);
                    } else {
                        showToast(res.message, 'error');
                        btn.innerHTML = originalHTML;
                        btn.disabled = false;
                    }
                },
                error: function(xhr) {
                    closeStatusModal();
                    const msg = xhr.responseJSON?.message || 'Update failed.';
                    showToast(msg, 'error');
                    btn.innerHTML = originalHTML;
                    btn.disabled = false;
                }
            });
        });

        // --- Image Modal ---
        function openImageModal(src) {
            if(!src) return;
            document.getElementById('expandedImg').src = src;
            const modal = document.getElementById('imageModal');
            modal.classList.remove('opacity-0', 'pointer-events-none');
        }
        function closeImageModal() {
            document.getElementById('imageModal').classList.add('opacity-0', 'pointer-events-none');
        }

        // --- Toast System ---
        function showToast(message, type = 'success') {
            const toast = document.getElementById('toast');
            const toastMsg = document.getElementById('toastMessage');
            const toastIcon = document.getElementById('toastIcon');
            
            toast.className = `fixed bottom-6 right-6 z-[100] transition-all duration-400 flex items-center gap-3 px-5 py-4 rounded-2xl shadow-2xl border max-w-sm w-full sm:w-auto transform`;
            
            if (type === 'success') {
                toast.classList.add('bg-emerald-50', 'dark:bg-emerald-900/40', 'border-emerald-200', 'dark:border-emerald-800', 'text-emerald-700', 'dark:text-emerald-400');
                toastIcon.className = 'fas fa-check-circle text-emerald-500';
            } else {
                toast.classList.add('bg-rose-50', 'dark:bg-rose-900/40', 'border-rose-200', 'dark:border-rose-800', 'text-rose-700', 'dark:text-rose-400');
                toastIcon.className = 'fas fa-exclamation-circle text-rose-500';
            }
            
            toastMsg.textContent = message;
            
            // Show
            requestAnimationFrame(() => {
                toast.classList.remove('translate-y-24', 'opacity-0');
            });
            
            // Hide
            setTimeout(() => {
                toast.classList.add('translate-y-24', 'opacity-0');
            }, 3000);
        }
    </script>
</body>
</html>
