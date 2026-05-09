<?php
// --- ERROR REPORTING ---
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Start session and output buffering
session_start();
ob_start();

// --- Redirect if not logged in ---
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

// --- Database Connection ---
require_once 'db.php'; 

if (!isset($conn) || $conn->connect_error) {
    die("Error: Database connection failed or variable \$conn not found.");
}

// --- Initialize Data Arrays ---
$data = [
    'stats' => [
        'total_revenue' => 0,
        'total_orders' => 0,
        'total_users' => 0,
        'total_products' => 0,
        'total_discounts' => 0,
        'total_items_in_cart' => 0,
        'pending_sell_requests' => 0,
        'avg_order_value' => 0,
        'total_wishlist' => 0,
        'total_brands' => 0,
        'avg_spec_score' => 0,
        'active_coupons' => 0
    ],
    'trends' => [
        'revenue' => '+12.5%',
        'orders' => '+8.2%',
        'users' => '+15.3%',
        'avg_order' => '+4.1%'
    ],
    'charts' => [
        'sales' => [
            '30days' => [],
            'month' => [],
            'year' => []
        ],
        'revenue_by_brand' => [],
        'sell_conditions' => [],
        'top_devices_revenue' => [],
        'top_cities_revenue' => [],
        'top_cities_orders' => [],
        'top_users_revenue' => [],
        'top_users_orders' => [],
        'top_brands_cart' => [],
        'top_devices_cart' => [],
        'top_brands_wishlist' => [],
        'top_devices_wishlist' => []
    ],
    'lists' => [
        'recent_orders' => [],
        'best_sellers' => [],
        'recent_sell_requests' => [],
        'low_stock_alerts' => [],
        'top_rated_phones' => [],
        'newest_users' => [],
        'top_coupons' => []
    ]
];

// --- Helper Function ---
function fetch_all_data($conn, $sql) {
    $result = $conn->query($sql);
    if ($result) {
        if (method_exists($result, 'fetch_all')) {
            return $result->fetch_all(MYSQLI_ASSOC);
        } else {
            $rows = [];
            while ($row = $result->fetch_assoc()) {
                $rows[] = $row;
            }
            return $rows;
        }
    }
    return [];
}

// --- Fetch Dashboard Core Stats ---
$stats_sql = "SELECT 
                (SELECT SUM(total_amount) FROM orders) as total_revenue,
                (SELECT COUNT(*) FROM orders) as total_orders,
                (SELECT SUM(discount_amount) FROM orders) as total_discounts,
                (SELECT COUNT(*) FROM user) as total_users,
                (SELECT COUNT(*) FROM device) as total_products,
                (SELECT SUM(quantity) FROM cart_items) as total_items_in_cart,
                (SELECT COUNT(*) FROM sell_requests) as pending_sell_requests,
                (SELECT COUNT(*) FROM wishlist) as total_wishlist,
                (SELECT COUNT(DISTINCT brand) FROM device) as total_brands,
                (SELECT AVG(final_score) FROM device_scores) as avg_spec_score,
                (SELECT COUNT(*) FROM discounts_and_coupons WHERE uses_count > 0) as active_coupons
            ";

$stats_result = $conn->query($stats_sql);

if ($stats_result && $stats_result->num_rows > 0) {
    $row = $stats_result->fetch_assoc();
    $data['stats']['total_revenue'] = $row['total_revenue'] ?? 0;
    $data['stats']['total_orders'] = $row['total_orders'] ?? 0;
    $data['stats']['total_discounts'] = $row['total_discounts'] ?? 0;
    $data['stats']['total_users'] = $row['total_users'] ?? 0;
    $data['stats']['total_products'] = $row['total_products'] ?? 0;
    $data['stats']['total_items_in_cart'] = $row['total_items_in_cart'] ?? 0;
    $data['stats']['pending_sell_requests'] = $row['pending_sell_requests'] ?? 0;
    $data['stats']['total_wishlist'] = $row['total_wishlist'] ?? 0;
    $data['stats']['total_brands'] = $row['total_brands'] ?? 0;
    $data['stats']['avg_spec_score'] = $row['avg_spec_score'] ?? 0;
    $data['stats']['active_coupons'] = $row['active_coupons'] ?? 0;
}

if ($data['stats']['total_orders'] > 0) {
    $data['stats']['avg_order_value'] = floatval($data['stats']['total_revenue']) / intval($data['stats']['total_orders']);
}

// --- Fetch Dynamic Chart Data for Time Periods ---
$sql = "SELECT DATE(order_date) as order_day, SUM(total_amount) as daily_revenue FROM orders WHERE order_date >= CURDATE() - INTERVAL 30 DAY GROUP BY order_day ORDER BY order_day ASC";
$data['charts']['sales']['30days'] = fetch_all_data($conn, $sql);

$sql = "SELECT DATE(order_date) as order_day, SUM(total_amount) as daily_revenue FROM orders WHERE MONTH(order_date) = MONTH(CURDATE()) AND YEAR(order_date) = YEAR(CURDATE()) GROUP BY order_day ORDER BY order_day ASC";
$data['charts']['sales']['month'] = fetch_all_data($conn, $sql);

$sql = "SELECT DATE_FORMAT(order_date, '%Y-%m') as order_day, SUM(total_amount) as daily_revenue FROM orders WHERE YEAR(order_date) = YEAR(CURDATE()) GROUP BY order_day ORDER BY order_day ASC";
$data['charts']['sales']['year'] = fetch_all_data($conn, $sql);

// --- New Analytics: Sell Request Conditions ---
$sql = "SELECT COALESCE(device_condition, 'Unknown') as cond, COUNT(*) as cnt FROM sell_requests GROUP BY device_condition";
$data['charts']['sell_conditions'] = fetch_all_data($conn, $sql);

// --- New Analytics: Low Stock Alerts (From device_info) ---
$sql = "SELECT d.brand, d.model_name, di.color, di.ram, di.storage, di.quantity 
        FROM device_info di 
        JOIN device d ON di.device_id = d.device_id 
        WHERE di.quantity <= 5 AND di.type != 'upcoming'
        ORDER BY di.quantity ASC LIMIT 6";
$data['lists']['low_stock_alerts'] = fetch_all_data($conn, $sql);


// --- Fetch Other Chart & List Data ---
$sql = "SELECT d.brand, SUM(oi.total_price) as brand_revenue FROM order_items oi JOIN device d ON oi.device_id = d.device_id JOIN orders o ON oi.order_id = o.order_id GROUP BY d.brand ORDER BY brand_revenue DESC LIMIT 5";
$data['charts']['revenue_by_brand'] = fetch_all_data($conn, $sql);

$sql = "SELECT o.order_id, u.u_name, o.total_amount, o.order_date FROM orders o JOIN user u ON o.user_id = u.user_id ORDER BY o.order_date DESC LIMIT 6";
$data['lists']['recent_orders'] = fetch_all_data($conn, $sql);

$sql = "SELECT d.brand, d.model_name, SUM(oi.quantity) as total_sold FROM order_items oi JOIN device d ON oi.device_id = d.device_id JOIN orders o ON oi.order_id = o.order_id GROUP BY oi.device_id ORDER BY total_sold DESC LIMIT 5";
$data['lists']['best_sellers'] = fetch_all_data($conn, $sql);

$sql = "SELECT sr.request_id, u.u_name, sr.device_condition, sr.created_at FROM sell_requests sr JOIN user u ON sr.user_id = u.user_id ORDER BY sr.created_at DESC LIMIT 6";
$data['lists']['recent_sell_requests'] = fetch_all_data($conn, $sql);

$sql = "SELECT d.brand, d.model_name, ds.final_score FROM device_scores ds JOIN device d ON ds.device_id = d.device_id ORDER BY ds.final_score DESC LIMIT 5";
$data['lists']['top_rated_phones'] = fetch_all_data($conn, $sql);

$sql = "SELECT user_id, u.u_name, u.email, u.created_at FROM user u ORDER BY u.created_at DESC LIMIT 6";
$data['lists']['newest_users'] = fetch_all_data($conn, $sql);

$sql = "SELECT coupon_code, uses_count FROM discounts_and_coupons WHERE uses_count > 0 ORDER BY uses_count DESC LIMIT 5";
$data['lists']['top_coupons'] = fetch_all_data($conn, $sql);

$sql = "SELECT d.model_name, SUM(oi.total_price) as revenue FROM order_items oi JOIN device d ON oi.device_id = d.device_id JOIN orders o ON oi.order_id = o.order_id GROUP BY oi.device_id ORDER BY revenue DESC LIMIT 5";
$data['charts']['top_devices_revenue'] = fetch_all_data($conn, $sql);

$sql = "SELECT a.area, SUM(o.total_amount) as revenue FROM orders o JOIN address a ON o.add_id = a.add_id GROUP BY a.area ORDER BY revenue DESC LIMIT 5";
$data['charts']['top_cities_revenue'] = fetch_all_data($conn, $sql);

$sql = "SELECT u.u_name, SUM(o.total_amount) as revenue FROM orders o JOIN user u ON o.user_id = u.user_id GROUP BY o.user_id ORDER BY revenue DESC LIMIT 5";
$data['charts']['top_users_revenue'] = fetch_all_data($conn, $sql);

$sql = "SELECT d.brand, SUM(c.quantity) as cart_count FROM cart_items c JOIN device d ON c.device_id = d.device_id GROUP BY d.brand ORDER BY cart_count DESC LIMIT 5";
$data['charts']['top_brands_cart'] = fetch_all_data($conn, $sql);

$active_page = 'dashboard';
$admin_name = $_SESSION['admin_name'] ?? 'Administrator';

// Determine greeting
$hour = date('H');
if ($hour < 12) $greeting = "Good Morning";
elseif ($hour < 17) $greeting = "Good Afternoon";
else $greeting = "Good Evening";

// Reusable UI Component for small lists
function render_mini_list($title, $icon, $items, $name_key, $value_key, $prefix = '', $suffix = '', $isCurrency = false) {
    echo '<div class="bg-white/90 dark:bg-gray-800/90 backdrop-blur-xl rounded-3xl p-6 shadow-xl shadow-slate-200/50 dark:shadow-none border border-white dark:border-gray-700 hover:-translate-y-1 transition-transform duration-300 flex flex-col h-full">';
    echo '<h3 class="text-base font-extrabold text-slate-800 dark:text-gray-100 mb-4 flex items-center gap-2 border-b border-slate-100 dark:border-gray-700 pb-3 shrink-0">';
    echo '<div class="w-8 h-8 rounded-lg bg-emerald-50 dark:bg-emerald-900/30 flex items-center justify-center"><i class="' . $icon . ' text-emerald-600 dark:text-emerald-400"></i></div> ' . $title . '</h3>';
    
    if (empty($items)) {
        echo '<div class="flex-1 flex items-center justify-center"><p class="text-slate-400 text-sm text-center py-6 font-medium">No data available yet.</p></div>';
    } else {
        echo '<div class="space-y-4 flex-1">';
        foreach ($items as $item) {
            $name = htmlspecialchars($item[$name_key] ?? 'Unknown');
            if ($name_key === 'model_name' && isset($item['brand'])) {
                $name = htmlspecialchars($item['brand']) . ' ' . $name;
            }
            $val = floatval($item[$value_key]);
            $displayVal = $isCurrency ? number_format($val, 2) : number_format($val);
            
            echo '<div class="flex items-center justify-between group cursor-pointer">';
            echo '<div class="flex items-center gap-3 overflow-hidden">';
            echo '<div class="w-8 h-8 rounded-full bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300 flex items-center justify-center text-xs font-bold flex-shrink-0 group-hover:bg-emerald-500 group-hover:text-white transition-colors">' . strtoupper(substr($name, 0, 1)) . '</div>';
            echo '<span class="text-sm font-bold text-slate-700 dark:text-slate-300 truncate group-hover:text-emerald-600 dark:group-hover:text-emerald-400 transition-colors">' . $name . '</span>';
            echo '</div>';
            echo '<span class="text-sm font-extrabold text-slate-900 dark:text-white bg-slate-50 dark:bg-slate-700 px-3 py-1 rounded-lg border border-slate-100 dark:border-slate-600">' . $prefix . $displayVal . $suffix . '</span>';
            echo '</div>';
        }
        echo '</div>';
    }
    echo '</div>';
}
?>

<!DOCTYPE html>
<html lang="en" class="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | GadgetGo</title>
    
    <!-- Fonts & Icons -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    fontFamily: { sans: ['Plus Jakarta Sans', 'sans-serif'] },
                    colors: {
                        brand: { 50: '#eff6ff', 100: '#dbeafe', 500: '#3b82f6', 600: '#2563eb', 900: '#1e3a8a' },
                        emerald: { 50: '#ecfdf5', 400: '#34d399', 500: '#10b981', 600: '#059669', 900: '#064e3b' }
                    }
                }
            }
        }
        if (localStorage.getItem('theme') === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    </script>

    <style>
        :root {
            --sb-width: 280px;
        }
        
        body { 
            font-family: 'Plus Jakarta Sans', sans-serif; 
            background-color: #f8fafc;
            background-image: radial-gradient(#cbd5e1 1px, transparent 1px);
            background-size: 24px 24px;
        }
        html.dark body {
            background-color: #0f172a;
            background-image: radial-gradient(#334155 1px, transparent 1px);
        }
        
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        html.dark ::-webkit-scrollbar-thumb { background: #475569; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

        .admin-wrapper {
            padding-left: var(--sb-width);
            transition: padding-left 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .chart-container { position: relative; height: 340px; width: 100%; }
        .chart-container-sm { position: relative; height: 260px; width: 100%; }

        /* Mobile Sidebar Overlay */
        .sidebar-overlay {
            position: fixed; inset: 0; background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(4px);
            z-index: 40; opacity: 0; pointer-events: none; transition: opacity 0.3s ease;
        }
        .sidebar-overlay.active { opacity: 1; pointer-events: auto; }

        @media (max-width: 1024px) {
            .admin-wrapper { padding-left: 0; }
            #adminSidebar { transform: translateX(-100%); transition: transform 0.3s ease; z-index: 50; position: fixed; }
            #adminSidebar.active { transform: translateX(0); }
        }

        /* Pulse Animation */
        .status-pulse { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); animation: pulse-green 2s infinite; }
        @keyframes pulse-green {
            0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
            70% { transform: scale(1); box-shadow: 0 0 0 10px rgba(16, 185, 129, 0); }
            100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
        }
        
        .status-pulse-red { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.7); animation: pulse-red 2s infinite; }
        @keyframes pulse-red {
            0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.7); }
            70% { transform: scale(1); box-shadow: 0 0 0 10px rgba(239, 68, 68, 0); }
            100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(239, 68, 68, 0); }
        }

        /* Toast */
        #toastNotification { transition: all 0.4s cubic-bezier(0.68, -0.55, 0.265, 1.55); }
    </style>
</head>
<body class="text-slate-800 dark:text-slate-200 transition-colors duration-200 min-h-screen flex flex-col">

    <?php include 'admin_sidebar.php'; ?>
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <div class="admin-wrapper min-h-screen flex flex-col relative z-10">
        
        <!-- Top Navigation Bar -->
        <header class="sticky top-0 z-30 bg-white/80 dark:bg-slate-900/80 backdrop-blur-xl border-b border-slate-200 dark:border-slate-800 h-20 flex items-center justify-between px-4 sm:px-8 transition-colors duration-200">
            <div class="flex items-center gap-4">
                <button id="mobileMenuBtn" class="lg:hidden w-10 h-10 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 flex items-center justify-center hover:bg-emerald-500 hover:text-white transition-colors focus:outline-none">
                    <i class="fas fa-bars text-lg"></i>
                </button>
                <div class="hidden md:flex flex-col">
                    <div class="flex items-center gap-3">
                        <h2 class="text-lg font-extrabold text-slate-900 dark:text-white leading-tight"><?php echo $greeting; ?>, <?php echo htmlspecialchars(explode(' ', trim($admin_name))[0]); ?>! 👋</h2>
                        <span id="liveClock" class="text-xs font-bold bg-slate-100 dark:bg-slate-800 text-emerald-600 dark:text-emerald-400 px-2 py-1 rounded border border-slate-200 dark:border-slate-700 hidden lg:inline-block">--:--:--</span>
                    </div>
                    <p class="text-xs font-medium text-slate-500 dark:text-slate-400 mt-0.5">Here is what's happening with your store today.</p>
                </div>
            </div>

            <div class="flex items-center gap-3 sm:gap-5">
                <!-- Global Search -->
                <div class="hidden lg:flex items-center bg-slate-100 dark:bg-slate-800 px-4 py-2.5 rounded-full border border-transparent focus-within:border-emerald-500 focus-within:bg-white dark:focus-within:bg-slate-900 transition-all shadow-inner relative">
                    <i class="fas fa-search text-slate-400 text-sm"></i>
                    <input type="text" id="globalSearchInput" placeholder="Search orders, devices..." class="bg-transparent border-none outline-none text-sm font-medium ml-3 w-48 lg:w-64 text-slate-700 dark:text-slate-200 placeholder-slate-400">
                    <div id="searchTooltip" class="absolute top-12 left-0 w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-xl z-50 p-3 hidden opacity-0 transition-opacity">
                        <p class="text-xs text-slate-500 dark:text-slate-400 font-bold mb-2 uppercase tracking-wider">Quick Search Tips</p>
                        <p class="text-xs text-slate-600 dark:text-slate-300 mb-1">Type <strong>#ORD-</strong> to find an order</p>
                        <p class="text-xs text-slate-600 dark:text-slate-300 mb-1">Type <strong>#REQ-</strong> to find a sell request</p>
                        <p class="text-xs text-slate-600 dark:text-slate-300">Press <kbd class="px-1.5 py-0.5 bg-slate-100 dark:bg-slate-700 rounded text-slate-500 font-mono text-[10px]">Enter</kbd> to search globally</p>
                    </div>
                </div>

                <button onclick="window.location.reload()" title="Refresh Dashboard" class="text-slate-500 hover:text-emerald-600 dark:text-slate-400 dark:hover:text-emerald-400 transition-colors w-10 h-10 rounded-full flex items-center justify-center bg-slate-100 dark:bg-slate-800 hover:bg-emerald-50 border border-slate-200 dark:border-slate-700 group shadow-sm">
                    <i class="fas fa-sync-alt group-hover:rotate-180 transition-transform duration-500"></i>
                </button>

                <button id="themeToggleBtn" class="text-slate-500 hover:text-emerald-600 dark:text-slate-400 dark:hover:text-emerald-400 transition-colors w-10 h-10 rounded-full flex items-center justify-center bg-slate-100 dark:bg-slate-800 hover:bg-emerald-50 border border-slate-200 dark:border-slate-700">
                    <i class="fas fa-moon hidden dark:block"></i>
                    <i class="fas fa-sun block dark:hidden"></i>
                </button>
                
                <div class="relative">
                    <button class="text-slate-500 hover:text-emerald-600 dark:text-slate-400 transition-colors w-10 h-10 rounded-full flex items-center justify-center bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 relative">
                        <i class="fas fa-bell"></i>
                        <?php $notifCount = count($data['lists']['low_stock_alerts']) + ($data['stats']['pending_sell_requests'] > 0 ? 1 : 0); ?>
                        <?php if($notifCount > 0): ?>
                        <span class="absolute 0 top-0 right-0 bg-red-500 text-white text-[10px] font-bold h-4 w-4 rounded-full flex items-center justify-center border-2 border-white dark:border-slate-900"><?php echo $notifCount; ?></span>
                        <?php endif; ?>
                    </button>
                </div>

                <div class="h-8 w-px bg-slate-200 dark:bg-slate-700 hidden sm:block"></div>

                <div class="flex items-center gap-3 cursor-pointer group bg-slate-50 dark:bg-slate-800 py-1.5 px-2 pr-4 rounded-full border border-slate-200 dark:border-slate-700 hover:border-emerald-500 transition-all">
                    <img src="https://ui-avatars.com/api/?name=<?php echo urlencode($admin_name); ?>&background=10b981&color=fff&rounded=true&bold=true" alt="Admin" class="h-8 w-8 rounded-full shadow-sm">
                    <div class="hidden md:block text-sm">
                        <p class="font-extrabold text-slate-800 dark:text-slate-200 leading-none"><?php echo htmlspecialchars($admin_name); ?></p>
                    </div>
                    <i class="fas fa-chevron-down text-xs text-slate-400 group-hover:text-emerald-500 transition-colors ml-1"></i>
                </div>
            </div>
        </header>

        <!-- Main Dashboard Content -->
        <main class="flex-1 p-4 sm:p-6 lg:p-8 overflow-x-hidden">
            
            <!-- Quick System Health Ribbon -->
            <div class="flex flex-wrap gap-3 mb-6">
                <div class="flex-1 min-w-[140px] bg-white/60 dark:bg-slate-800/60 backdrop-blur border border-slate-200 dark:border-slate-700 px-4 py-3 rounded-2xl flex items-center gap-3 shadow-sm">
                    <div class="w-8 h-8 rounded-full bg-blue-50 dark:bg-blue-900/30 flex items-center justify-center text-blue-500"><i class="fas fa-heart"></i></div>
                    <div><p class="text-[10px] font-bold text-slate-400 uppercase tracking-wide">Wishlists</p><p class="text-sm font-black text-slate-800 dark:text-white"><?php echo number_format($data['stats']['total_wishlist']); ?></p></div>
                </div>
                <div class="flex-1 min-w-[140px] bg-white/60 dark:bg-slate-800/60 backdrop-blur border border-slate-200 dark:border-slate-700 px-4 py-3 rounded-2xl flex items-center gap-3 shadow-sm">
                    <div class="w-8 h-8 rounded-full bg-indigo-50 dark:bg-indigo-900/30 flex items-center justify-center text-indigo-500"><i class="fas fa-mobile-alt"></i></div>
                    <div><p class="text-[10px] font-bold text-slate-400 uppercase tracking-wide">Brands</p><p class="text-sm font-black text-slate-800 dark:text-white"><?php echo number_format($data['stats']['total_brands']); ?></p></div>
                </div>
                <div class="flex-1 min-w-[140px] bg-white/60 dark:bg-slate-800/60 backdrop-blur border border-slate-200 dark:border-slate-700 px-4 py-3 rounded-2xl flex items-center gap-3 shadow-sm">
                    <div class="w-8 h-8 rounded-full bg-amber-50 dark:bg-amber-900/30 flex items-center justify-center text-amber-500"><i class="fas fa-star"></i></div>
                    <div><p class="text-[10px] font-bold text-slate-400 uppercase tracking-wide">Avg Spec Score</p><p class="text-sm font-black text-slate-800 dark:text-white"><?php echo round($data['stats']['avg_spec_score'], 1); ?> / 100</p></div>
                </div>
                <div class="flex-1 min-w-[140px] bg-white/60 dark:bg-slate-800/60 backdrop-blur border border-slate-200 dark:border-slate-700 px-4 py-3 rounded-2xl flex items-center gap-3 shadow-sm">
                    <div class="w-8 h-8 rounded-full bg-emerald-50 dark:bg-emerald-900/30 flex items-center justify-center text-emerald-500"><i class="fas fa-ticket-alt"></i></div>
                    <div><p class="text-[10px] font-bold text-slate-400 uppercase tracking-wide">Active Coupons</p><p class="text-sm font-black text-slate-800 dark:text-white"><?php echo number_format($data['stats']['active_coupons']); ?></p></div>
                </div>
            </div>

            <!-- Action Bar -->
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-8 gap-4 bg-white/60 dark:bg-slate-800/60 backdrop-blur-md p-4 rounded-3xl border border-white dark:border-slate-700 shadow-sm">
                <div class="flex gap-2 w-full sm:w-auto overflow-x-auto pb-2 sm:pb-0">
                    <button onclick="window.location.href='md.php';" class="shrink-0 bg-slate-900 dark:bg-emerald-600 text-white px-5 py-2.5 rounded-xl text-sm font-bold flex items-center gap-2 hover:bg-emerald-600 dark:hover:bg-emerald-500 transition-all shadow-lg hover:-translate-y-0.5">
                        <i class="fas fa-plus"></i> Add Product
                    </button>
                    <button onclick="window.location.href='admin_discounts.php';" class="shrink-0 bg-white dark:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-600 px-5 py-2.5 rounded-xl text-sm font-bold flex items-center gap-2 hover:border-emerald-500 hover:text-emerald-600 transition-all shadow-sm hover:-translate-y-0.5 group">
                        <i class="fas fa-tags group-hover:text-emerald-500 transition-colors"></i> Add Coupon
                    </button>
                </div>
                <button onclick="triggerExport(event)" class="shrink-0 bg-emerald-50 dark:bg-emerald-900/30 text-emerald-600 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800 px-5 py-2.5 rounded-xl text-sm font-bold flex items-center gap-2 hover:bg-emerald-600 hover:text-white transition-all shadow-sm group">
                    <i class="fas fa-cloud-download-alt group-hover:animate-bounce"></i> Export Report
                </button>
            </div>

            <!-- KPI Cards Row -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                <!-- Total Revenue -->
                <div class="bg-white/90 dark:bg-slate-800/90 backdrop-blur-xl rounded-[2rem] p-6 shadow-xl shadow-slate-200/50 dark:shadow-none border border-white dark:border-slate-700 relative overflow-hidden group hover:-translate-y-1 transition-transform duration-300">
                    <div class="absolute -right-6 -top-6 w-24 h-24 bg-emerald-500/10 rounded-full blur-2xl group-hover:bg-emerald-500/20 transition-all"></div>
                    <div class="flex justify-between items-start relative z-10">
                        <div>
                            <p class="text-sm font-bold text-slate-500 dark:text-slate-400 mb-1 uppercase tracking-wider">Total Revenue</p>
                            <h3 class="text-3xl font-black text-slate-900 dark:text-white tracking-tight">₹<?php echo number_format($data['stats']['total_revenue']); ?></h3>
                        </div>
                        <div class="w-12 h-12 rounded-2xl bg-emerald-100 dark:bg-emerald-900/40 flex items-center justify-center text-emerald-600 dark:text-emerald-400 text-xl shadow-inner">
                            <i class="fas fa-wallet"></i>
                        </div>
                    </div>
                    <div class="mt-5 flex items-center text-sm font-medium bg-slate-50 dark:bg-slate-900/50 inline-flex px-3 py-1.5 rounded-lg border border-slate-100 dark:border-slate-700 relative z-10">
                        <span class="text-emerald-500 flex items-center"><i class="fas fa-arrow-up mr-1.5 text-xs"></i> <?php echo $data['trends']['revenue']; ?></span>
                        <span class="text-slate-400 ml-2">vs last month</span>
                    </div>
                </div>

                <!-- Total Orders -->
                <div class="bg-white/90 dark:bg-slate-800/90 backdrop-blur-xl rounded-[2rem] p-6 shadow-xl shadow-slate-200/50 dark:shadow-none border border-white dark:border-slate-700 relative overflow-hidden group hover:-translate-y-1 transition-transform duration-300">
                    <div class="absolute -right-6 -top-6 w-24 h-24 bg-blue-500/10 rounded-full blur-2xl group-hover:bg-blue-500/20 transition-all"></div>
                    <div class="flex justify-between items-start relative z-10">
                        <div>
                            <p class="text-sm font-bold text-slate-500 dark:text-slate-400 mb-1 uppercase tracking-wider">Total Orders</p>
                            <h3 class="text-3xl font-black text-slate-900 dark:text-white tracking-tight"><?php echo number_format($data['stats']['total_orders']); ?></h3>
                        </div>
                        <div class="w-12 h-12 rounded-2xl bg-blue-100 dark:bg-blue-900/40 flex items-center justify-center text-blue-600 dark:text-blue-400 text-xl shadow-inner">
                            <i class="fas fa-box-open"></i>
                        </div>
                    </div>
                    <div class="mt-5 flex items-center text-sm font-medium bg-slate-50 dark:bg-slate-900/50 inline-flex px-3 py-1.5 rounded-lg border border-slate-100 dark:border-slate-700 relative z-10">
                        <span class="text-emerald-500 flex items-center"><i class="fas fa-arrow-up mr-1.5 text-xs"></i> <?php echo $data['trends']['orders']; ?></span>
                        <span class="text-slate-400 ml-2">vs last month</span>
                    </div>
                </div>

                <!-- Customers -->
                <div class="bg-white/90 dark:bg-slate-800/90 backdrop-blur-xl rounded-[2rem] p-6 shadow-xl shadow-slate-200/50 dark:shadow-none border border-white dark:border-slate-700 relative overflow-hidden group hover:-translate-y-1 transition-transform duration-300">
                    <div class="absolute -right-6 -top-6 w-24 h-24 bg-purple-500/10 rounded-full blur-2xl group-hover:bg-purple-500/20 transition-all"></div>
                    <div class="flex justify-between items-start relative z-10">
                        <div>
                            <p class="text-sm font-bold text-slate-500 dark:text-slate-400 mb-1 uppercase tracking-wider">Total Customers</p>
                            <h3 class="text-3xl font-black text-slate-900 dark:text-white tracking-tight"><?php echo number_format($data['stats']['total_users']); ?></h3>
                        </div>
                        <div class="w-12 h-12 rounded-2xl bg-purple-100 dark:bg-purple-900/40 flex items-center justify-center text-purple-600 dark:text-purple-400 text-xl shadow-inner">
                            <i class="fas fa-users"></i>
                        </div>
                    </div>
                    <div class="mt-5 flex items-center text-sm font-medium bg-slate-50 dark:bg-slate-900/50 inline-flex px-3 py-1.5 rounded-lg border border-slate-100 dark:border-slate-700 relative z-10">
                        <span class="text-emerald-500 flex items-center"><i class="fas fa-arrow-up mr-1.5 text-xs"></i> <?php echo $data['trends']['users']; ?></span>
                        <span class="text-slate-400 ml-2">vs last month</span>
                    </div>
                </div>

                <!-- Sell Requests (Actionable metric) -->
                <div class="bg-slate-900 dark:bg-emerald-900 rounded-[2rem] p-6 shadow-xl shadow-slate-900/20 dark:shadow-none border border-slate-800 dark:border-emerald-800 relative overflow-hidden group hover:-translate-y-1 transition-transform duration-300">
                    <div class="absolute -right-6 -top-6 w-24 h-24 bg-emerald-500/30 rounded-full blur-2xl transition-all"></div>
                    <div class="flex justify-between items-start relative z-10">
                        <div>
                            <p class="text-sm font-bold text-slate-400 dark:text-emerald-300 mb-1 uppercase tracking-wider">Pending Sell Req.</p>
                            <h3 class="text-3xl font-black text-white tracking-tight"><?php echo number_format($data['stats']['pending_sell_requests']); ?></h3>
                        </div>
                        <div class="w-12 h-12 rounded-2xl bg-white/10 flex items-center justify-center text-white text-xl backdrop-blur-sm border border-white/10 <?php echo $data['stats']['pending_sell_requests'] > 0 ? 'status-pulse' : ''; ?>">
                            <i class="fas fa-recycle"></i>
                        </div>
                    </div>
                    <div class="mt-5 relative z-10">
                        <a href="admin_sell_requests.php" class="text-sm font-bold text-white hover:text-emerald-300 flex items-center transition-colors">
                            Review Requests <i class="fas fa-arrow-right ml-2 text-xs"></i>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Main Charts Row -->
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-8">
                <!-- Revenue Over Time (Dynamic) -->
                <div class="bg-white/90 dark:bg-slate-800/90 backdrop-blur-xl rounded-[2rem] p-6 md:p-8 shadow-xl shadow-slate-200/50 dark:shadow-none border border-white dark:border-slate-700 xl:col-span-2">
                    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 pb-4 border-b border-slate-100 dark:border-slate-700 gap-4">
                        <div>
                            <h3 class="text-xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2"><i class="fas fa-chart-area text-emerald-500"></i> Revenue Overview</h3>
                            <p class="text-sm font-medium text-slate-500 dark:text-slate-400 mt-1">Sales performance tracking</p>
                        </div>
                        <select id="salesPeriodSelect" class="bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-200 rounded-xl text-sm font-bold px-4 py-2.5 focus:ring-2 focus:ring-emerald-500 focus:outline-none cursor-pointer shadow-sm">
                            <option value="30days">Last 30 Days</option>
                            <option value="month">This Month</option>
                            <option value="year">This Year</option>
                        </select>
                    </div>
                    <div class="chart-container">
                        <canvas id="salesChart"></canvas>
                    </div>
                </div>

                <!-- Sell Requests Conditions Donut -->
                <div class="bg-white/90 dark:bg-slate-800/90 backdrop-blur-xl rounded-[2rem] p-6 md:p-8 shadow-xl shadow-slate-200/50 dark:shadow-none border border-white dark:border-slate-700">
                    <div class="mb-6 pb-4 border-b border-slate-100 dark:border-slate-700">
                        <h3 class="text-xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2"><i class="fas fa-laptop-medical text-amber-500"></i> Sell Conditions</h3>
                        <p class="text-sm font-medium text-slate-500 dark:text-slate-400 mt-1">Forecast refurbishment needs</p>
                    </div>
                    <div class="chart-container flex justify-center items-center">
                        <canvas id="sellConditionsChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Interactive Tables Row 1: Operations -->
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-6 mb-8">
                <!-- Recent Orders Table -->
                <div class="bg-white/90 dark:bg-slate-800/90 backdrop-blur-xl rounded-[2rem] shadow-xl shadow-slate-200/50 dark:shadow-none border border-white dark:border-slate-700 overflow-hidden flex flex-col">
                    <div class="p-6 md:p-8 border-b border-slate-100 dark:border-slate-700 flex justify-between items-center bg-slate-50/50 dark:bg-slate-900/30">
                        <h3 class="text-xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2"><i class="fas fa-shopping-cart text-purple-500"></i> Recent Orders</h3>
                        <a href="admin_orders.php" class="text-sm font-bold text-emerald-600 dark:text-emerald-400 hover:text-emerald-700 dark:hover:text-emerald-300 bg-emerald-50 dark:bg-emerald-900/30 px-4 py-2 rounded-lg transition-colors">View All</a>
                    </div>
                    <div class="overflow-x-auto flex-1 p-2">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="text-xs font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500 border-b border-slate-100 dark:border-slate-700">
                                    <th class="px-6 py-4">Order ID</th>
                                    <th class="px-6 py-4">Customer</th>
                                    <th class="px-6 py-4">Date</th>
                                    <th class="px-6 py-4 text-right">Amount</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50">
                                <?php if (empty($data['lists']['recent_orders'])): ?>
                                    <tr><td colspan="4" class="px-6 py-10 text-center text-slate-500 font-medium">No recent orders found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($data['lists']['recent_orders'] as $order): ?>
                                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/30 transition-colors group">
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <a href="admin_orders.php?search=<?php echo $order['order_id']; ?>" class="text-sm font-black text-slate-900 dark:text-white group-hover:text-emerald-600 dark:group-hover:text-emerald-400 transition-colors">#ORD-<?php echo str_pad($order['order_id'], 4, '0', STR_PAD_LEFT); ?></a>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="flex items-center gap-3">
                                                <div class="h-9 w-9 rounded-full bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300 flex items-center justify-center font-bold text-sm shadow-inner group-hover:bg-emerald-100 group-hover:text-emerald-700 transition-colors">
                                                    <?php echo strtoupper(substr($order['u_name'], 0, 1)); ?>
                                                </div>
                                                <span class="text-sm font-bold text-slate-700 dark:text-slate-200"><?php echo htmlspecialchars($order['u_name']); ?></span>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-slate-500 dark:text-slate-400">
                                            <?php echo date('M d, Y', strtotime($order['order_date'])); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-right font-black text-emerald-600 dark:text-emerald-400 bg-emerald-50/0 group-hover:bg-emerald-50 dark:group-hover:bg-emerald-900/20 transition-colors rounded-l-xl">
                                            ₹<?php echo number_format($order['total_amount'], 2); ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Recent Sell Requests -->
                <div class="bg-white/90 dark:bg-slate-800/90 backdrop-blur-xl rounded-[2rem] shadow-xl shadow-slate-200/50 dark:shadow-none border border-white dark:border-slate-700 overflow-hidden flex flex-col">
                    <div class="p-6 md:p-8 border-b border-slate-100 dark:border-slate-700 flex justify-between items-center bg-slate-50/50 dark:bg-slate-900/30">
                        <h3 class="text-xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2"><i class="fas fa-recycle text-emerald-500"></i> Sell Requests</h3>
                        <a href="admin_sell_requests.php" class="text-sm font-bold text-emerald-600 dark:text-emerald-400 hover:text-emerald-700 dark:hover:text-emerald-300 bg-emerald-50 dark:bg-emerald-900/30 px-4 py-2 rounded-lg transition-colors">View All</a>
                    </div>
                    <div class="overflow-x-auto flex-1 p-2">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="text-xs font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500 border-b border-slate-100 dark:border-slate-700">
                                    <th class="px-6 py-4">Req ID</th>
                                    <th class="px-6 py-4">User</th>
                                    <th class="px-6 py-4">Condition</th>
                                    <th class="px-6 py-4 text-right">Date</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50">
                                <?php if (empty($data['lists']['recent_sell_requests'])): ?>
                                    <tr><td colspan="4" class="px-6 py-10 text-center text-slate-500 font-medium">No sell requests found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($data['lists']['recent_sell_requests'] as $req): ?>
                                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/30 transition-colors group">
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <a href="admin_sell_requests.php?search=<?php echo $req['request_id']; ?>" class="text-sm font-black text-slate-900 dark:text-white group-hover:text-emerald-600 dark:group-hover:text-emerald-400 transition-colors">#REQ-<?php echo str_pad($req['request_id'], 4, '0', STR_PAD_LEFT); ?></a>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-slate-700 dark:text-slate-200">
                                            <?php echo htmlspecialchars($req['u_name']); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <?php 
                                                $cond = $req['device_condition'] ?? 'Unknown';
                                                $bg = 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-600';
                                                if(stripos($cond, 'Good') !== false || $cond == 'Flawless') $bg = 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-400 dark:border-emerald-800';
                                                if(stripos($cond, 'Fair') !== false) $bg = 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-900/30 dark:text-amber-400 dark:border-amber-800';
                                                if(stripos($cond, 'Poor') !== false || $cond == 'Broken') $bg = 'bg-red-50 text-red-700 border-red-200 dark:bg-red-900/30 dark:text-red-400 dark:border-red-800';
                                            ?>
                                            <span class="px-3 py-1.5 rounded-lg text-xs font-bold border <?php echo $bg; ?>">
                                                <?php echo htmlspecialchars($cond); ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-right font-medium text-slate-500 dark:text-slate-400">
                                            <?php echo date('M d', strtotime($req['created_at'])); ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Interactive Tables Row 2: Inventory & Users -->
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-6 mb-8">
                <!-- Critical Low Stock Alerts -->
                <div class="bg-white/90 dark:bg-slate-800/90 backdrop-blur-xl rounded-[2rem] shadow-xl shadow-slate-200/50 dark:shadow-none border border-white dark:border-slate-700 overflow-hidden flex flex-col">
                    <div class="p-6 md:p-8 border-b border-slate-100 dark:border-slate-700 flex justify-between items-center bg-red-50/50 dark:bg-red-900/10">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-full bg-red-100 dark:bg-red-900/40 flex items-center justify-center text-red-600 dark:text-red-400 <?php echo count($data['lists']['low_stock_alerts']) > 0 ? 'status-pulse-red' : ''; ?>">
                                <i class="fas fa-exclamation-triangle"></i>
                            </div>
                            <h3 class="text-xl font-extrabold text-slate-900 dark:text-white">Low Stock Alerts</h3>
                        </div>
                    </div>
                    <div class="overflow-x-auto flex-1 p-2">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="text-xs font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500 border-b border-slate-100 dark:border-slate-700">
                                    <th class="px-6 py-4">Device</th>
                                    <th class="px-6 py-4">Spec/Color</th>
                                    <th class="px-6 py-4 text-right">Stock Left</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50">
                                <?php if (empty($data['lists']['low_stock_alerts'])): ?>
                                    <tr><td colspan="3" class="px-6 py-10 text-center text-emerald-500 font-bold"><i class="fas fa-check-circle mr-2"></i>Inventory looks healthy.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($data['lists']['low_stock_alerts'] as $stock): ?>
                                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/30 transition-colors group">
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="text-sm font-black text-slate-900 dark:text-white">
                                                <?php echo htmlspecialchars($stock['brand'] . ' ' . $stock['model_name']); ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="text-xs font-bold text-slate-500 dark:text-slate-400 bg-slate-100 dark:bg-slate-800 px-2 py-1 rounded border border-slate-200 dark:border-slate-700">
                                                <?php echo htmlspecialchars($stock['ram'] . ' / ' . $stock['storage'] . ' | ' . $stock['color']); ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-right">
                                            <?php 
                                                $q = $stock['quantity'];
                                                $badgeClass = $q <= 2 ? 'bg-red-100 text-red-700 border-red-200 dark:bg-red-900/30 dark:text-red-400 dark:border-red-800' : 'bg-amber-100 text-amber-700 border-amber-200 dark:bg-amber-900/30 dark:text-amber-400 dark:border-amber-800';
                                            ?>
                                            <span class="px-3 py-1.5 rounded-lg text-xs font-black border <?php echo $badgeClass; ?>">
                                                <?php echo $q; ?> Left
                                            </span>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Newest Users Table -->
                <div class="bg-white/90 dark:bg-slate-800/90 backdrop-blur-xl rounded-[2rem] shadow-xl shadow-slate-200/50 dark:shadow-none border border-white dark:border-slate-700 overflow-hidden flex flex-col">
                    <div class="p-6 md:p-8 border-b border-slate-100 dark:border-slate-700 flex justify-between items-center bg-slate-50/50 dark:bg-slate-900/30">
                        <h3 class="text-xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2"><i class="fas fa-user-plus text-blue-500"></i> Newest Signups</h3>
                    </div>
                    <div class="overflow-x-auto flex-1 p-2">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="text-xs font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500 border-b border-slate-100 dark:border-slate-700">
                                    <th class="px-6 py-4">User</th>
                                    <th class="px-6 py-4">Email</th>
                                    <th class="px-6 py-4 text-right">Joined</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50">
                                <?php if (empty($data['lists']['newest_users'])): ?>
                                    <tr><td colspan="3" class="px-6 py-10 text-center text-slate-500 font-medium">No recent users.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($data['lists']['newest_users'] as $user): ?>
                                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/30 transition-colors group">
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="flex items-center gap-3">
                                                <div class="h-9 w-9 rounded-full bg-blue-50 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 flex items-center justify-center font-bold text-sm shadow-inner group-hover:bg-blue-500 group-hover:text-white transition-colors">
                                                    <?php echo strtoupper(substr($user['u_name'], 0, 1)); ?>
                                                </div>
                                                <span class="text-sm font-bold text-slate-900 dark:text-white">
                                                    <?php echo htmlspecialchars($user['u_name']); ?>
                                                </span>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="text-xs font-medium text-slate-500 dark:text-slate-400">
                                                <?php echo htmlspecialchars($user['email']); ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-right">
                                            <span class="text-xs font-bold text-slate-400 dark:text-slate-500 bg-slate-50 dark:bg-slate-800 px-2 py-1 rounded">
                                                <?php echo date('M d, Y', strtotime($user['created_at'])); ?>
                                            </span>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Secondary Analytics Row -->
            <h2 class="text-2xl font-black text-slate-900 dark:text-white mb-6 mt-12 flex items-center gap-3"><i class="fas fa-layer-group text-slate-400"></i> Deep Analytics</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-6 mb-8">
                <div class="bg-white/90 dark:bg-slate-800/90 backdrop-blur-xl rounded-3xl p-6 shadow-xl shadow-slate-200/50 dark:shadow-none border border-white dark:border-slate-700 hover:-translate-y-1 transition-transform">
                    <h3 class="text-xs font-extrabold text-slate-400 uppercase tracking-widest mb-6 text-center">Top Devices by Rev</h3>
                    <div class="chart-container-sm"><canvas id="deviceRevChart"></canvas></div>
                </div>
                <div class="bg-white/90 dark:bg-slate-800/90 backdrop-blur-xl rounded-3xl p-6 shadow-xl shadow-slate-200/50 dark:shadow-none border border-white dark:border-slate-700 hover:-translate-y-1 transition-transform">
                    <h3 class="text-xs font-extrabold text-slate-400 uppercase tracking-widest mb-6 text-center">Top Cities by Rev</h3>
                    <div class="chart-container-sm"><canvas id="cityRevChart"></canvas></div>
                </div>
                <div class="bg-white/90 dark:bg-slate-800/90 backdrop-blur-xl rounded-3xl p-6 shadow-xl shadow-slate-200/50 dark:shadow-none border border-white dark:border-slate-700 hover:-translate-y-1 transition-transform">
                    <h3 class="text-xs font-extrabold text-slate-400 uppercase tracking-widest mb-6 text-center">Top Users by Rev</h3>
                    <div class="chart-container-sm"><canvas id="userRevChart"></canvas></div>
                </div>
                <div class="bg-white/90 dark:bg-slate-800/90 backdrop-blur-xl rounded-3xl p-6 shadow-xl shadow-slate-200/50 dark:shadow-none border border-white dark:border-slate-700 hover:-translate-y-1 transition-transform">
                    <h3 class="text-xs font-extrabold text-slate-400 uppercase tracking-widest mb-6 text-center">Top Brands in Cart</h3>
                    <div class="chart-container-sm"><canvas id="brandCartChart"></canvas></div>
                </div>
            </div>

            <!-- Mini Lists Row -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
                <?php render_mini_list('Best Sellers', 'fas fa-fire', $data['lists']['best_sellers'], 'model_name', 'total_sold', '', ' units'); ?>
                <?php render_mini_list('Top Rated Specs', 'fas fa-star', $data['lists']['top_rated_phones'], 'model_name', 'final_score', '', ' pts'); ?>
                <?php render_mini_list('Active Coupons', 'fas fa-ticket-alt', $data['lists']['top_coupons'], 'coupon_code', 'uses_count', '', ' uses'); ?>
            </div>

            <!-- Footer -->
            <footer class="mt-12 py-8 text-center text-sm font-medium text-slate-400 dark:text-slate-500 border-t border-slate-200 dark:border-slate-800">
                &copy; <?php echo date('Y'); ?> GadgetGo Store Admin. Designed with <i class="fas fa-heart text-red-500 mx-1"></i> for the planet.
            </footer>
        </main>
    </div>

    <!-- Toast Notification -->
    <div id="toastNotification" class="fixed bottom-6 left-1/2 -translate-x-1/2 bg-slate-900 text-white px-6 py-4 rounded-full shadow-2xl flex items-center gap-3 z-[100] translate-y-24 opacity-0 font-bold border border-slate-700">
        <i id="toastIcon" class="fas fa-check-circle text-emerald-400 text-lg"></i>
        <span id="toastMessage">Action successful</span>
    </div>

    <!-- Script for Charts and Interactions -->
    <script>
    document.addEventListener('DOMContentLoaded', () => {
        
        // --- Mobile Sidebar Toggle Logic ---
        const mobileMenuBtn = document.getElementById('mobileMenuBtn');
        const sidebar = document.getElementById('adminSidebar') || document.querySelector('aside');
        const overlay = document.getElementById('sidebarOverlay');

        if (mobileMenuBtn && sidebar && overlay) {
            const toggleMenu = () => {
                sidebar.classList.toggle('active');
                overlay.classList.toggle('active');
                document.body.style.overflow = sidebar.classList.contains('active') ? 'hidden' : '';
            };
            mobileMenuBtn.addEventListener('click', toggleMenu);
            overlay.addEventListener('click', toggleMenu);
        }

        // --- Theme Toggle Logic ---
        const themeBtn = document.getElementById('themeToggleBtn');
        const html = document.documentElement;

        themeBtn.addEventListener('click', () => {
            html.classList.toggle('dark');
            localStorage.setItem('theme', html.classList.contains('dark') ? 'dark' : 'light');
            updateChartTheme(); 
        });

        // --- Export CSV Logic ---
        window.triggerExport = function(event) {
            const btn = event.currentTarget;
            const originalHTML = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Generating...';
            btn.disabled = true;
            
            setTimeout(() => {
                let csvContent = "data:text/csv;charset=utf-8,";
                csvContent += "GadgetGo Admin Dashboard Export\n";
                csvContent += `Generated On,${new Date().toLocaleString()}\n\n`;
                
                csvContent += "--- Core Metrics ---\n";
                csvContent += "Metric,Value\n";
                csvContent += `Total Revenue,₹${allData.stats.total_revenue}\n`;
                csvContent += `Total Orders,${allData.stats.total_orders}\n`;
                csvContent += `Total Users,${allData.stats.total_users}\n`;
                csvContent += `Pending Sell Requests,${allData.stats.pending_sell_requests}\n`;
                csvContent += `Total Wishlist,${allData.stats.total_wishlist}\n`;
                csvContent += `Active Coupons,${allData.stats.active_coupons}\n\n`;

                csvContent += "--- Top 5 Best Sellers ---\n";
                csvContent += "Brand,Model,Units Sold\n";
                allData.lists.best_sellers.forEach(i => {
                    csvContent += `"${i.brand}","${i.model_name}",${i.total_sold}\n`;
                });
                
                const encodedUri = encodeURI(csvContent);
                const link = document.createElement("a");
                link.setAttribute("href", encodedUri);
                link.setAttribute("download", `gadgetgo_report_${new Date().toISOString().split('T')[0]}.csv`);
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);

                btn.innerHTML = originalHTML;
                btn.disabled = false;
                showToast('Report generated and downloaded successfully!');
            }, 800);
        };

        function showToast(message, isError = false) {
            const toast = document.getElementById('toastNotification');
            document.getElementById('toastMessage').innerText = message;
            document.getElementById('toastIcon').className = isError ? 'fas fa-exclamation-circle text-red-400 text-lg' : 'fas fa-check-circle text-emerald-400 text-lg';
            
            toast.classList.remove('translate-y-24', 'opacity-0');
            setTimeout(() => {
                toast.classList.add('translate-y-24', 'opacity-0');
            }, 3000);
        }

        // --- Chart Configuration Setup ---
        const allData = <?php echo json_encode($data); ?>;
        const charts = [];
        let mainSalesChartInstance = null;

        const getThemeColors = () => {
            const isDark = document.documentElement.classList.contains('dark');
            return {
                text: isDark ? '#94a3b8' : '#64748b',    // slate-400 : slate-500
                grid: isDark ? '#334155' : '#f1f5f9',    // slate-700 : slate-100
                tooltipBg: isDark ? '#0f172a' : '#ffffff',
                tooltipText: isDark ? '#f8fafc' : '#0f172a',
                border: isDark ? '#1e293b' : '#ffffff'
            };
        };

        // Brand colors (Tailwind palette)
        const colors = {
            emerald: { fill: 'rgba(16, 185, 129, 0.2)', stroke: '#10b981', solid: '#10b981' },
            blue: { fill: 'rgba(59, 130, 246, 0.2)', stroke: '#3b82f6', solid: '#3b82f6' },
            purple: { fill: 'rgba(139, 92, 246, 0.2)', stroke: '#8b5cf6', solid: '#8b5cf6' },
            amber: { fill: 'rgba(245, 158, 11, 0.2)', stroke: '#f59e0b', solid: '#f59e0b' },
            rose: { fill: 'rgba(244, 63, 94, 0.2)', stroke: '#f43f5e', solid: '#f43f5e' },
            indigo: { fill: 'rgba(99, 102, 241, 0.2)', stroke: '#6366f1', solid: '#6366f1' },
            red: { fill: 'rgba(239, 68, 68, 0.2)', stroke: '#ef4444', solid: '#ef4444' }
        };
        const paletteSolid = [colors.emerald.solid, colors.blue.solid, colors.purple.solid, colors.amber.solid, colors.rose.solid, colors.indigo.solid];

        // Custom condition colors logic
        function getConditionColor(cond) {
            const lower = String(cond).toLowerCase();
            if (lower.includes('good') || lower.includes('flawless')) return colors.emerald.solid;
            if (lower.includes('fair')) return colors.amber.solid;
            if (lower.includes('poor') || lower.includes('broken')) return colors.red.solid;
            return colors.indigo.solid; // default
        }


        // --- Dynamic Sales Chart Function ---
        const salesCtx = document.getElementById('salesChart');
        
        function renderSalesChart(period) {
            if(!salesCtx) return;
            const dataSet = allData.charts.sales[period] || [];
            
            let labels = [];
            let values = [];
            
            if (dataSet.length > 0) {
                if (period === 'year') {
                    labels = dataSet.map(item => {
                        const d = new Date(item.order_day + '-01');
                        return d.toLocaleDateString('en-US', { month: 'short' });
                    });
                } else {
                    labels = dataSet.map(item => new Date(item.order_day).toLocaleDateString('en-US', { month: 'short', day: 'numeric' }));
                }
                values = dataSet.map(item => item.daily_revenue);
            } else {
                 labels = ['No Data'];
                 values = [0];
            }

            const ctx = salesCtx.getContext('2d');
            let gradient = ctx.createLinearGradient(0, 0, 0, 300);
            gradient.addColorStop(0, colors.emerald.fill);
            gradient.addColorStop(1, 'rgba(16, 185, 129, 0)');

            if (mainSalesChartInstance) {
                mainSalesChartInstance.destroy();
            }

            mainSalesChartInstance = new Chart(salesCtx, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [{
                        label: 'Revenue (₹)',
                        data: values,
                        borderColor: colors.emerald.stroke,
                        backgroundColor: gradient,
                        borderWidth: 3,
                        fill: true,
                        tension: 0.4, 
                        pointBackgroundColor: '#ffffff',
                        pointBorderColor: colors.emerald.stroke,
                        pointBorderWidth: 2,
                        pointRadius: 4,
                        pointHoverRadius: 6
                    }]
                },
                options: getLineChartOptions()
            });
            
            const index = charts.findIndex(c => c.canvas.id === 'salesChart');
            if (index > -1) charts[index] = mainSalesChartInstance;
            else charts.push(mainSalesChartInstance);
            
            updateChartTheme(); 
        }

        renderSalesChart('30days');

        document.getElementById('salesPeriodSelect')?.addEventListener('change', (e) => {
            renderSalesChart(e.target.value);
        });


        // --- Chart: Revenue By Brand Donut ---
        const brandRevCtx = document.getElementById('brandRevenueChart');
        if (brandRevCtx && allData.charts.revenue_by_brand.length > 0) {
            const labels = allData.charts.revenue_by_brand.map(i => i.brand);
            const values = allData.charts.revenue_by_brand.map(i => i.brand_revenue);
            
            const c = new Chart(brandRevCtx, {
                type: 'doughnut',
                data: {
                    labels: labels,
                    datasets: [{
                        data: values,
                        backgroundColor: paletteSolid,
                        borderWidth: 0,
                        hoverOffset: 5
                    }]
                },
                options: getDonutChartOptions()
            });
            charts.push(c);
        }

        // --- New Chart: Sell Conditions Donut ---
        const sellCondCtx = document.getElementById('sellConditionsChart');
        if (sellCondCtx && allData.charts.sell_conditions.length > 0) {
            const labels = allData.charts.sell_conditions.map(i => i.cond);
            const values = allData.charts.sell_conditions.map(i => i.cnt);
            const bgColors = labels.map(l => getConditionColor(l));
            
            const c = new Chart(sellCondCtx, {
                type: 'doughnut',
                data: {
                    labels: labels,
                    datasets: [{
                        data: values,
                        backgroundColor: bgColors,
                        borderWidth: 0,
                        hoverOffset: 5
                    }]
                },
                options: getDonutChartOptions()
            });
            charts.push(c);
        } else if (sellCondCtx) {
            sellCondCtx.parentElement.innerHTML = '<p class="text-slate-400 font-medium text-sm text-center">No sell requests data yet.</p>';
        }

        // --- Helper function for small bar charts ---
        function createBarChart(canvasId, labels, values, colorObj) {
            const ctx = document.getElementById(canvasId);
            if (!ctx || labels.length === 0) {
                if(ctx) ctx.parentElement.innerHTML = '<p class="text-slate-400 font-medium text-xs mt-10">Not enough data.</p>';
                return;
            }
            
            const c = new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: labels,
                    datasets: [{
                        data: values,
                        backgroundColor: colorObj.solid,
                        borderRadius: 6,
                        borderSkipped: false
                    }]
                },
                options: getBarChartOptions()
            });
            charts.push(c);
        }

        // Create secondary charts
        createBarChart('deviceRevChart', 
            allData.charts.top_devices_revenue.map(i => i.model_name.substring(0,10)+'...'), 
            allData.charts.top_devices_revenue.map(i => i.revenue), 
            colors.blue
        );
        createBarChart('cityRevChart', 
            allData.charts.top_cities_revenue.map(i => i.area), 
            allData.charts.top_cities_revenue.map(i => i.revenue), 
            colors.purple
        );
        createBarChart('userRevChart', 
            allData.charts.top_users_revenue.map(i => i.u_name.split(' ')[0]), 
            allData.charts.top_users_revenue.map(i => i.revenue), 
            colors.amber
        );
        createBarChart('brandCartChart', 
            allData.charts.top_brands_cart.map(i => i.brand), 
            allData.charts.top_brands_cart.map(i => i.cart_count), 
            colors.rose
        );

        // --- Options Generators for dark mode reactivity ---
        function getLineChartOptions() {
            const theme = getThemeColors();
            return {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: theme.tooltipBg,
                        titleColor: theme.tooltipText,
                        bodyColor: theme.tooltipText,
                        padding: 12,
                        cornerRadius: 12,
                        displayColors: false,
                        callbacks: { label: (ctx) => '₹' + Number(ctx.raw).toLocaleString() }
                    }
                },
                scales: {
                    x: { grid: { display: false }, ticks: { color: theme.text, maxTicksLimit: 7, font: {family: 'Plus Jakarta Sans', weight: '600'} } },
                    y: { grid: { color: theme.grid, drawBorder: false }, ticks: { color: theme.text, font: {family: 'Plus Jakarta Sans', weight: '600'}, callback: (val) => '₹' + (val >= 1000 ? (val/1000)+'k' : val) } }
                }
            };
        }

        function getBarChartOptions() {
            const theme = getThemeColors();
            return {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false }, tooltip: { backgroundColor: theme.tooltipBg, titleColor: theme.tooltipText, bodyColor: theme.tooltipText, cornerRadius: 8 } },
                scales: {
                    x: { grid: { display: false }, ticks: { color: theme.text, font: { size: 10, family: 'Plus Jakarta Sans', weight: 'bold' } } },
                    y: { display: false } 
                }
            };
        }

        function getDonutChartOptions() {
            const theme = getThemeColors();
            return {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '75%',
                plugins: {
                    legend: { position: 'bottom', labels: { color: theme.text, padding: 20, usePointStyle: true, pointStyle: 'circle', font: {family: 'Plus Jakarta Sans', weight: 'bold'} } },
                    tooltip: { backgroundColor: theme.tooltipBg, titleColor: theme.tooltipText, bodyColor: theme.tooltipText, cornerRadius: 12 }
                }
            };
        }

        // --- Theme Update function for Charts ---
        function updateChartTheme() {
            const theme = getThemeColors();
            charts.forEach(chart => {
                if(!chart) return;
                if(chart.options.plugins.tooltip) {
                    chart.options.plugins.tooltip.backgroundColor = theme.tooltipBg;
                    chart.options.plugins.tooltip.titleColor = theme.tooltipText;
                    chart.options.plugins.tooltip.bodyColor = theme.tooltipText;
                }
                if(chart.options.plugins.legend && chart.options.plugins.legend.labels) {
                    chart.options.plugins.legend.labels.color = theme.text;
                }
                if(chart.options.scales.x) {
                    chart.options.scales.x.ticks.color = theme.text;
                }
                if(chart.options.scales.y && chart.options.scales.y.display !== false) {
                    chart.options.scales.y.ticks.color = theme.text;
                    chart.options.scales.y.grid.color = theme.grid;
                }
                if (chart.config.type === 'doughnut') {
                    chart.data.datasets[0].borderColor = theme.border;
                    chart.data.datasets[0].borderWidth = 3;
                }
                chart.update();
            });
        }
        
        updateChartTheme();

        // --- Live Clock Setup ---
        function updateClock() {
            const now = new Date();
            let hours = now.getHours();
            let minutes = now.getMinutes();
            let seconds = now.getSeconds();
            let ampm = hours >= 12 ? 'PM' : 'AM';
            
            hours = hours % 12;
            hours = hours ? hours : 12;
            minutes = minutes < 10 ? '0' + minutes : minutes;
            seconds = seconds < 10 ? '0' + seconds : seconds;
            
            const timeString = hours + ':' + minutes + ':' + seconds + ' ' + ampm;
            const clockEl = document.getElementById('liveClock');
            if(clockEl) {
                clockEl.textContent = timeString;
            }
        }
        setInterval(updateClock, 1000);
        updateClock();

        // --- Search Bar Enhancements ---
        const searchInput = document.getElementById('globalSearchInput');
        const searchTooltip = document.getElementById('searchTooltip');
        
        if(searchInput && searchTooltip) {
            searchInput.addEventListener('focus', () => {
                searchTooltip.classList.remove('hidden');
                setTimeout(() => searchTooltip.classList.remove('opacity-0'), 10);
            });
            searchInput.addEventListener('blur', () => {
                searchTooltip.classList.add('opacity-0');
                setTimeout(() => searchTooltip.classList.add('hidden'), 300);
            });
            searchInput.addEventListener('keypress', (e) => {
                if(e.key === 'Enter') {
                    const val = searchInput.value.trim();
                    if(val) {
                        if(val.toUpperCase().startsWith('#ORD-')) {
                            window.location.href = `admin_orders.php?search=${val.replace('#ORD-', '').replace('#ord-', '')}`;
                        } else if(val.toUpperCase().startsWith('#REQ-')) {
                            window.location.href = `admin_sell_requests.php?search=${val.replace('#REQ-', '').replace('#req-', '')}`;
                        } else {
                            // General search fallback to orders or products
                            window.location.href = `admin_orders.php?search=${encodeURIComponent(val)}`;
                        }
                    }
                }
            });
        }
    </script>
</body>
</html>
<?php
ob_end_flush();
?>