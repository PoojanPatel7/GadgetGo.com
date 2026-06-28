<?php
// --- ERROR REPORTING (Disable in production) ---
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
ob_start();

// --- Redirect if not logged in ---
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

require_once 'db.php'; 
if (!isset($conn) || $conn->connect_error) {
    die("Database connection failed.");
}

$admin_name = $_SESSION['admin_name'] ?? 'Admin';
$hour = date('H');
$greeting = ($hour < 12) ? "Good Morning" : (($hour < 17) ? "Good Afternoon" : "Good Evening");

// --- Initialize Data Array ---
$data = [
    'stats' => [
        'total_revenue' => 0, 'total_orders' => 0, 'total_users' => 0, 
        'pending_sell_requests' => 0, 'total_products' => 0, 'active_coupons' => 0
    ],
    'trends' => [
        'revenue_monthly' => [], // For Chart.js
        'sell_requests_cond' => [] // For Chart.js
    ],
    'lists' => [
        'recent_orders' => [], 'recent_sell_requests' => [], 'low_stock' => [], 'top_devices' => []
    ]
];

function fetch_safe($conn, $sql) {
    try {
        $result = $conn->query($sql);
        if ($result && $result->num_rows > 0) {
            return $result->fetch_all(MYSQLI_ASSOC);
        }
    } catch (Exception $e) { error_log($e->getMessage()); }
    return [];
}

// 1. Core Stats - FIX: Removed 'status' check from sell_requests to prevent query failure if column is missing.
$stats_query = "SELECT 
    (SELECT COALESCE(SUM(total_amount), 0) FROM orders) as total_revenue,
    (SELECT COUNT(*) FROM orders) as total_orders,
    (SELECT COUNT(*) FROM user) as total_users,
    (SELECT COUNT(*) FROM sell_requests) as pending_sell_requests,
    (SELECT COUNT(*) FROM device) as total_products,
    (SELECT COUNT(*) FROM discounts_and_coupons) as active_coupons
";
$stats_res = fetch_safe($conn, $stats_query);
if(!empty($stats_res)) $data['stats'] = $stats_res[0];

// Calculate Avg Order Value
$avg_order_val = $data['stats']['total_orders'] > 0 ? ($data['stats']['total_revenue'] / $data['stats']['total_orders']) : 0;

// 2. Charts Data (Timeline Selector Logic)
$range = $_GET['range'] ?? '6months';
$revenue_query = "";

switch ($range) {
    case '7days':
        $revenue_query = "SELECT DATE_FORMAT(order_date, '%a') as label, SUM(total_amount) as revenue FROM orders WHERE order_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) GROUP BY DATE(order_date) ORDER BY order_date ASC";
        $range_label = "Last 7 Days";
        break;
    case '30days':
        $revenue_query = "SELECT DATE_FORMAT(order_date, '%b %d') as label, SUM(total_amount) as revenue FROM orders WHERE order_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) GROUP BY DATE(order_date) ORDER BY order_date ASC";
        $range_label = "Last 30 Days";
        break;
    case '1year':
        $revenue_query = "SELECT DATE_FORMAT(order_date, '%b %Y') as label, SUM(total_amount) as revenue FROM orders WHERE order_date >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR) GROUP BY DATE_FORMAT(order_date, '%Y-%m') ORDER BY order_date ASC";
        $range_label = "Last 1 Year";
        break;
    case '6months':
    default:
        $revenue_query = "SELECT DATE_FORMAT(order_date, '%b') as label, SUM(total_amount) as revenue FROM orders WHERE order_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) GROUP BY DATE_FORMAT(order_date, '%Y-%m') ORDER BY order_date ASC";
        $range_label = "Last 6 Months";
        break;
}

$data['trends']['revenue_monthly'] = fetch_safe($conn, $revenue_query);

// Sell Request Conditions
$data['trends']['sell_requests_cond'] = fetch_safe($conn, "SELECT COALESCE(device_condition, 'Unknown') as cond, COUNT(*) as count FROM sell_requests GROUP BY device_condition");

// 3. Lists Data
$data['lists']['recent_orders'] = fetch_safe($conn, "SELECT o.order_id, u.u_name, o.total_amount, o.order_date FROM orders o JOIN user u ON o.user_id = u.user_id ORDER BY o.order_date DESC LIMIT 5");
$data['lists']['recent_sell_requests'] = fetch_safe($conn, "SELECT s.request_id, u.u_name, d.model_name, s.device_condition, s.created_at FROM sell_requests s JOIN user u ON s.user_id = u.user_id JOIN model_variants mv ON s.variant_id = mv.variant_id JOIN models m ON mv.model_id = m.model_id JOIN series ser ON m.series_id = ser.series_id JOIN brands b ON ser.brand_id = b.brand_id JOIN device d ON d.model_name = m.model_name ORDER BY s.created_at DESC LIMIT 5");
$data['lists']['low_stock'] = fetch_safe($conn, "SELECT d.brand, d.model_name, di.color, di.storage, di.quantity FROM device_info di JOIN device d ON di.device_id = d.device_id WHERE di.quantity <= 5 AND di.type != 'upcoming' ORDER BY di.quantity ASC LIMIT 5");

// Safely JSON encode for JS
$chart_data_json = json_encode($data['trends'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Dashboard | GadgetGo Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: {
                        apple: { 50: '#f5f5f7', 100: '#e8e8ed', 800: '#1d1d1f', 900: '#000000', blue: '#0066cc', blue_light: '#e8f0fe' }
                    },
                    boxShadow: {
                        'apple': '0 4px 24px rgba(0,0,0,0.04)',
                        'apple-hover': '0 10px 40px rgba(0,0,0,0.08)'
                    }
                }
            }
        }
    </script>
    <style>
        body { background-color: #f5f5f7; color: #1d1d1f; -webkit-font-smoothing: antialiased; }
        .glass-panel { background: rgba(255, 255, 255, 0.7); backdrop-filter: saturate(180%) blur(20px); -webkit-backdrop-filter: saturate(180%) blur(20px); border: 1px solid rgba(255, 255, 255, 0.4); }
        .glass-card { background: #ffffff; border-radius: 24px; box-shadow: 0 4px 24px rgba(0,0,0,0.04); transition: transform 0.3s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.3s ease; }
        .glass-card:hover { transform: translateY(-4px); box-shadow: 0 10px 40px rgba(0,0,0,0.08); }
        .hide-scrollbar::-webkit-scrollbar { display: none; }
        .animate-fade-in { animation: fadeIn 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards; opacity: 0; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        /* Reset anchor text styles for cards */
        a.glass-card { display: block; text-decoration: none; color: inherit; }
    </style>
</head>
<body class="flex min-h-screen">

    <!-- Sidebar -->
    <?php include 'admin_sidebar.php'; ?>

    <!-- Main Content -->
    <div class="flex-1 ml-0 lg:ml-[280px] p-6 lg:p-10 w-full overflow-x-hidden transition-all duration-300">
        
        <!-- Header -->
        <header class="flex flex-col md:flex-row justify-between items-start md:items-end mb-10 animate-fade-in gap-4 relative">
            <!-- Mobile Menu Button (Only visible on small screens) -->
            <button onclick="window.toggleAdminSidebar && window.toggleAdminSidebar()" class="lg:hidden absolute top-0 right-0 bg-white w-10 h-10 rounded-full flex items-center justify-center text-slate-500 hover:text-apple-blue shadow-sm border border-slate-100">
                <i class="fas fa-bars"></i>
            </button>
            
            <div class="pr-12 lg:pr-0">
                <h1 class="text-4xl font-bold tracking-tight text-apple-900 mb-1"><?php echo $greeting; ?>, <?php echo htmlspecialchars($admin_name); ?>.</h1>
                <p class="text-slate-500 font-medium">Here's a comprehensive overview of your GadgetGo ecosystem.</p>
            </div>
            <div class="flex gap-4">
                <div class="bg-white rounded-full px-5 py-2.5 shadow-sm border border-slate-100 flex items-center gap-3 text-sm font-medium text-slate-600">
                    <i class="fas fa-calendar-day text-apple-blue"></i> <?php echo date('l, F j, Y'); ?>
                </div>
                <button onclick="window.location.reload()" class="bg-white w-10 h-10 rounded-full flex items-center justify-center text-slate-400 hover:text-apple-blue shadow-sm border border-slate-100 transition-colors cursor-pointer">
                    <i class="fas fa-sync-alt"></i>
                </button>
            </div>
        </header>

        <!-- Top KPI Grid (6 Cards) -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6 mb-10">
            <!-- Revenue -->
            <a href="admin_orders.php" class="glass-card p-6 animate-fade-in group cursor-pointer" style="animation-delay: 0.1s;">
                <div class="flex justify-between items-start mb-4">
                    <div class="w-10 h-10 rounded-full bg-apple-blue_light text-apple-blue flex items-center justify-center text-lg group-hover:scale-110 transition-transform"><i class="fas fa-indian-rupee-sign"></i></div>
                    <span class="text-apple-blue opacity-0 group-hover:opacity-100 transition-opacity"><i class="fas fa-arrow-right"></i></span>
                </div>
                <p class="text-sm font-semibold text-slate-500 uppercase tracking-wide mb-1">Total Revenue</p>
                <h2 class="text-3xl font-bold text-apple-900 tracking-tight">₹<?php echo number_format($data['stats']['total_revenue']); ?></h2>
            </a>
            
            <!-- Orders -->
            <a href="admin_orders.php" class="glass-card p-6 animate-fade-in group cursor-pointer" style="animation-delay: 0.15s;">
                <div class="flex justify-between items-start mb-4">
                    <div class="w-10 h-10 rounded-full bg-purple-50 text-purple-600 flex items-center justify-center text-lg group-hover:scale-110 transition-transform"><i class="fas fa-box"></i></div>
                    <span class="text-purple-600 opacity-0 group-hover:opacity-100 transition-opacity"><i class="fas fa-arrow-right"></i></span>
                </div>
                <p class="text-sm font-semibold text-slate-500 uppercase tracking-wide mb-1">Total Orders</p>
                <h2 class="text-3xl font-bold text-apple-900 tracking-tight"><?php echo number_format($data['stats']['total_orders']); ?></h2>
            </a>

            <!-- Users -->
            <a href="admin_users.php" class="glass-card p-6 animate-fade-in group cursor-pointer" style="animation-delay: 0.2s;">
                <div class="flex justify-between items-start mb-4">
                    <div class="w-10 h-10 rounded-full bg-orange-50 text-orange-500 flex items-center justify-center text-lg group-hover:scale-110 transition-transform"><i class="fas fa-users"></i></div>
                    <span class="text-orange-500 opacity-0 group-hover:opacity-100 transition-opacity"><i class="fas fa-arrow-right"></i></span>
                </div>
                <p class="text-sm font-semibold text-slate-500 uppercase tracking-wide mb-1">Active Users</p>
                <h2 class="text-3xl font-bold text-apple-900 tracking-tight"><?php echo number_format($data['stats']['total_users']); ?></h2>
            </a>

            <!-- Trade-ins -->
            <a href="admin_sell_requests.php" class="glass-card p-6 animate-fade-in relative overflow-hidden group cursor-pointer" style="animation-delay: 0.25s;">
                <div class="absolute -right-6 -top-6 w-32 h-32 bg-emerald-50 rounded-full blur-2xl -z-10"></div>
                <div class="flex justify-between items-start mb-4 relative z-10">
                    <div class="w-10 h-10 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center text-lg shadow-sm group-hover:scale-110 transition-transform"><i class="fas fa-recycle"></i></div>
                    <span class="text-emerald-600 opacity-0 group-hover:opacity-100 transition-opacity"><i class="fas fa-arrow-right"></i></span>
                </div>
                <p class="text-sm font-semibold text-slate-500 uppercase tracking-wide mb-1 relative z-10">Trade-in Requests</p>
                <div class="flex justify-between items-end relative z-10">
                    <h2 class="text-3xl font-bold text-apple-900 tracking-tight"><?php echo number_format($data['stats']['pending_sell_requests']); ?></h2>
                </div>
            </a>

            <!-- Average Order Value -->
            <div class="glass-card p-6 animate-fade-in" style="animation-delay: 0.3s;">
                <div class="flex justify-between items-start mb-4">
                    <div class="w-10 h-10 rounded-full bg-blue-50 text-blue-500 flex items-center justify-center text-lg"><i class="fas fa-chart-pie"></i></div>
                </div>
                <p class="text-sm font-semibold text-slate-500 uppercase tracking-wide mb-1">Avg. Order Value</p>
                <h2 class="text-3xl font-bold text-apple-900 tracking-tight">₹<?php echo number_format($avg_order_val); ?></h2>
            </div>

            <!-- Total Products & Coupons -->
            <div class="glass-card p-6 animate-fade-in flex flex-col justify-between" style="animation-delay: 0.35s;">
                <div>
                    <div class="flex justify-between items-center mb-2">
                        <p class="text-sm font-semibold text-slate-500 uppercase tracking-wide">Catalog Size</p>
                        <a href="md.php" class="w-8 h-8 rounded-full bg-slate-50 text-slate-400 flex items-center justify-center text-sm hover:bg-slate-100 transition-colors"><i class="fas fa-mobile-screen"></i></a>
                    </div>
                    <h2 class="text-2xl font-bold text-apple-900 tracking-tight mb-4"><?php echo number_format($data['stats']['total_products']); ?> <span class="text-sm text-slate-400 font-medium">devices</span></h2>
                </div>
                <div class="pt-4 border-t border-slate-100">
                    <div class="flex justify-between items-center">
                        <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide">Active Coupons</p>
                        <a href="admin_discounts.php" class="text-lg font-bold text-apple-900 tracking-tight hover:text-apple-blue transition-colors"><?php echo number_format($data['stats']['active_coupons']); ?></a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts Section -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-10">
            <!-- Main Line Chart -->
            <div class="glass-card p-6 lg:col-span-2 animate-fade-in flex flex-col" style="animation-delay: 0.4s;">
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 gap-4">
                    <h3 class="text-lg font-bold text-apple-900">Revenue Overview</h3>
                    <form id="rangeForm" method="GET" action="admin_dashboard.php" class="relative">
                        <select name="range" onchange="document.getElementById('rangeForm').submit();" class="appearance-none bg-slate-50 border border-slate-200 text-slate-700 text-sm font-medium rounded-full px-4 py-2 pr-8 focus:outline-none focus:ring-2 focus:ring-apple-blue focus:border-transparent cursor-pointer shadow-sm hover:bg-slate-100 transition-colors">
                            <option value="7days" <?php if($range=='7days') echo 'selected'; ?>>Last 7 Days</option>
                            <option value="30days" <?php if($range=='30days') echo 'selected'; ?>>Last 30 Days</option>
                            <option value="6months" <?php if($range=='6months') echo 'selected'; ?>>Last 6 Months</option>
                            <option value="1year" <?php if($range=='1year') echo 'selected'; ?>>Last 1 Year</option>
                        </select>
                        <i class="fas fa-chevron-down absolute right-3 top-1/2 transform -translate-y-1/2 text-slate-400 pointer-events-none text-xs"></i>
                    </form>
                </div>
                <div class="h-[300px] w-full flex-1"><canvas id="revenueChart"></canvas></div>
            </div>
            
            <!-- Doughnut Chart -->
            <div class="glass-card p-6 animate-fade-in" style="animation-delay: 0.45s;">
                <h3 class="text-lg font-bold text-apple-900 mb-6">Trade-in Conditions</h3>
                <div class="h-[250px] w-full flex items-center justify-center"><canvas id="conditionChart"></canvas></div>
                <p class="text-center text-xs text-slate-400 mt-4 font-medium">Based on all-time sell requests</p>
            </div>
        </div>

        <!-- Data Tables Section -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-10">
            
            <!-- Recent Orders -->
            <div class="glass-card animate-fade-in flex flex-col" style="animation-delay: 0.5s;">
                <div class="p-6 border-b border-slate-100 flex justify-between items-center">
                    <h3 class="text-lg font-bold text-apple-900">Recent Orders</h3>
                    <a href="admin_orders.php" class="text-sm font-medium text-apple-blue hover:underline">View All</a>
                </div>
                <div class="p-0 flex-1 overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50/50 text-[11px] font-bold text-slate-400 uppercase tracking-wider">
                                <th class="p-4 pl-6">Order ID</th>
                                <th class="p-4">Customer</th>
                                <th class="p-4 text-right pr-6">Amount</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if(empty($data['lists']['recent_orders'])): ?>
                                <tr><td colspan="3" class="p-6 text-center text-slate-500 font-medium">No recent orders.</td></tr>
                            <?php else: ?>
                                <?php foreach($data['lists']['recent_orders'] as $order): ?>
                                <tr class="hover:bg-slate-50/50 transition-colors cursor-pointer" onclick="window.location='admin_orders.php?search=<?php echo $order['order_id']; ?>'">
                                    <td class="p-4 pl-6 font-medium text-slate-700">#ORD-<?php echo $order['order_id']; ?></td>
                                    <td class="p-4 text-slate-600">
                                        <div class="flex items-center gap-3">
                                            <div class="w-7 h-7 rounded-full bg-slate-200 flex items-center justify-center text-xs font-bold text-slate-600"><?php echo strtoupper(substr($order['u_name'] ?? 'U', 0, 1)); ?></div>
                                            <?php echo htmlspecialchars($order['u_name'] ?? 'Unknown'); ?>
                                        </div>
                                    </td>
                                    <td class="p-4 pr-6 text-right font-bold text-apple-900">₹<?php echo number_format($order['total_amount']); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Low Stock Alerts -->
            <div class="glass-card animate-fade-in flex flex-col" style="animation-delay: 0.55s;">
                <div class="p-6 border-b border-slate-100 flex justify-between items-center">
                    <h3 class="text-lg font-bold text-apple-900">Inventory Alerts</h3>
                    <span class="text-xs font-bold bg-red-100 text-red-600 px-2 py-1 rounded-md">Low Stock</span>
                </div>
                <div class="p-0 flex-1 overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50/50 text-[11px] font-bold text-slate-400 uppercase tracking-wider">
                                <th class="p-4 pl-6">Device</th>
                                <th class="p-4">Variant</th>
                                <th class="p-4 text-right pr-6">Qty</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if(empty($data['lists']['low_stock'])): ?>
                                <tr><td colspan="3" class="p-6 text-center text-emerald-500 font-medium"><i class="fas fa-check-circle mr-2"></i> Inventory is healthy.</td></tr>
                            <?php else: ?>
                                <?php foreach($data['lists']['low_stock'] as $item): ?>
                                <tr class="hover:bg-slate-50/50 transition-colors cursor-pointer" onclick="window.location='md.php?search=<?php echo urlencode($item['model_name']); ?>'">
                                    <td class="p-4 pl-6 font-semibold text-slate-800"><?php echo htmlspecialchars($item['brand'] . ' ' . $item['model_name']); ?></td>
                                    <td class="p-4 text-slate-500 text-sm"><?php echo htmlspecialchars($item['color'] . ', ' . $item['storage']); ?></td>
                                    <td class="p-4 pr-6 text-right">
                                        <span class="font-bold <?php echo $item['quantity'] == 0 ? 'text-red-500' : 'text-amber-500'; ?>"><?php echo $item['quantity']; ?> left</span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>

    <!-- Chart Configuration Script -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Safely parse injected JSON data
            const rawData = '<?php echo $chart_data_json; ?>';
            let chartData = null;
            try { chartData = JSON.parse(rawData); } catch(e) { console.error("Chart data parse error", e); }

            if(chartData) {
                // Global Chart Defaults
                Chart.defaults.font.family = "'Inter', sans-serif";
                Chart.defaults.color = '#94a3b8';
                Chart.defaults.scale.grid.color = '#f1f5f9';

                // --- 1. Revenue Line Chart ---
                const revCtx = document.getElementById('revenueChart').getContext('2d');
                if(chartData.revenue_monthly.length > 0) {
                    const labels = chartData.revenue_monthly.map(d => d.label);
                    const values = chartData.revenue_monthly.map(d => parseFloat(d.revenue));
                    
                    // Create gradient
                    const gradient = revCtx.createLinearGradient(0, 0, 0, 300);
                    gradient.addColorStop(0, 'rgba(0, 102, 204, 0.2)');
                    gradient.addColorStop(1, 'rgba(0, 102, 204, 0)');

                    new Chart(revCtx, {
                        type: 'line',
                        data: {
                            labels: labels,
                            datasets: [{
                                label: 'Revenue (₹)',
                                data: values,
                                borderColor: '#0066cc',
                                backgroundColor: gradient,
                                borderWidth: 3,
                                pointBackgroundColor: '#ffffff',
                                pointBorderColor: '#0066cc',
                                pointBorderWidth: 2,
                                pointRadius: 4,
                                pointHoverRadius: 6,
                                fill: true,
                                tension: 0.4 // Smooth curves (Apple style)
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: { display: false },
                                tooltip: {
                                    backgroundColor: 'rgba(29, 29, 31, 0.9)',
                                    padding: 12,
                                    titleFont: { size: 13, weight: 'bold' },
                                    bodyFont: { size: 14 },
                                    displayColors: false,
                                    cornerRadius: 8,
                                    callbacks: { label: function(context) { return '₹' + context.parsed.y.toLocaleString(); } }
                                }
                            },
                            scales: {
                                x: { grid: { display: false } },
                                y: { border: { display: false }, ticks: { callback: function(value) { return '₹' + (value/1000) + 'k'; } } }
                            }
                        }
                    });
                } else {
                    document.getElementById('revenueChart').parentElement.innerHTML = '<div class="h-full flex items-center justify-center text-slate-400 font-medium">No revenue data available for selected period</div>';
                }

                // --- 2. Trade-in Conditions Doughnut Chart ---
                const condCtx = document.getElementById('conditionChart').getContext('2d');
                if(chartData.sell_requests_cond.length > 0) {
                    const labels = chartData.sell_requests_cond.map(d => d.cond);
                    const values = chartData.sell_requests_cond.map(d => parseInt(d.count));
                    
                    // Apple-like color palette
                    const colors = ['#34c759', '#ff9500', '#ff3b30', '#5ac8fa', '#5856d6'];

                    new Chart(condCtx, {
                        type: 'doughnut',
                        data: {
                            labels: labels,
                            datasets: [{
                                data: values,
                                backgroundColor: colors,
                                borderWidth: 2,
                                borderColor: '#ffffff',
                                hoverOffset: 4
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            cutout: '70%',
                            plugins: {
                                legend: { position: 'bottom', labels: { usePointStyle: true, padding: 20, font: { size: 12, weight: '500' } } },
                                tooltip: {
                                    backgroundColor: 'rgba(29, 29, 31, 0.9)',
                                    padding: 10,
                                    cornerRadius: 8,
                                    callbacks: { label: function(context) { return ' ' + context.parsed + ' Requests'; } }
                                }
                            }
                        }
                    });
                } else {
                    document.getElementById('conditionChart').parentElement.innerHTML = '<div class="h-full flex items-center justify-center text-slate-400 font-medium">No trade-in data available</div>';
                }
            }
        });
    </script>
</body>
</html>