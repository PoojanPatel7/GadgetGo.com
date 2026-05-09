<?php
// --- 1. ERROR REPORTING ---
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Start buffering to prevent header errors
ob_start();
session_start();

// --- AUTHENTICATION ---
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

// --- DATABASE CONNECTION ---
require_once 'db.php';

// Verify connection
if (!isset($conn) || $conn->connect_error) {
    die("Database connection failed: " . ($conn->connect_error ?? 'Variable $conn missing'));
}
$conn->set_charset("utf8mb4");

$active_page = 'users';

// --- HELPER FUNCTION: Calculate Estimated Price ---
function calculateEstimatedPrice($conn, $variant_id, $conditions) {
    $result = [
        'price' => 0, 
        'range_lower' => 0, 
        'range_upper' => 0, 
        'error' => ''
    ];

    try {
        $min_price = 10000; 
        $max_price = 10000;
        
        // Base Price Query
        $sql = "SELECT min_price_adjust, max_price_adjust 
                FROM phone_prices 
                WHERE variant_id = ? AND condition_type = 'device_condition' AND condition_value = 'Good'";
        
        $stmt = $conn->prepare($sql);
        
        if ($stmt) {
            $stmt->bind_param("i", $variant_id);
            $stmt->execute();
            $base_price_result = $stmt->get_result();
            $base_price = $base_price_result->fetch_assoc();
            $stmt->close();

            if ($base_price) {
                $min_price = floatval($base_price['min_price_adjust']);
                $max_price = floatval($base_price['max_price_adjust']);
            }
        }

        // Logic Multipliers
        $multipliers = [
            'device_condition' => ['Good' => 1.0, 'Fair' => 0.7, 'Poor' => 0.4],
            'screen_condition' => ['Intact' => 1.0, 'Cracked' => 0.6, 'Broken' => 0.3],
            'speaker_condition' => ['Working' => 1.0, 'Not Working' => 0.8],
            'body_condition' => ['No Scratches' => 1.0, 'Minor Scratches' => 0.8, 'Major Scratches' => 0.5],
            'battery_condition' => ['Good' => 1.0, 'Fair' => 0.7, 'Poor' => 0.4],
            'camera_condition' => ['Working' => 1.0, 'Not Working' => 0.7],
            'button_condition' => ['All Working' => 1.0, 'Some Not Working' => 0.8],
            'battery_life' => ['Above 80%' => 1.0, '50-80%' => 0.7, 'Below 50%' => 0.4],
            'has_charger_box' => ['Yes' => 1.1, 'No' => 0.9]
        ];

        foreach ($conditions as $type => $value) {
            // Check DB for specific adjustment
            $sql_adj = "SELECT min_price_adjust, max_price_adjust FROM phone_prices WHERE variant_id = ? AND condition_type = ? AND condition_value = ?";
            $stmt_adj = $conn->prepare($sql_adj);
            
            if ($stmt_adj) {
                $stmt_adj->bind_param("iss", $variant_id, $type, $value);
                $stmt_adj->execute();
                $p_res = $stmt_adj->get_result()->fetch_assoc();
                $stmt_adj->close();

                if ($p_res) {
                    $min_price = min($min_price, floatval($p_res['min_price_adjust']));
                    $max_price = min($max_price, floatval($p_res['max_price_adjust']));
                    continue; // Skip multiplier if DB value found
                }
            }

            // Fallback to multipliers
            if (isset($multipliers[$type][$value])) {
                $min_price *= $multipliers[$type][$value];
                $max_price *= $multipliers[$type][$value];
            }
        }

        $result['price'] = ($min_price + $max_price) / 2;
        $result['range_lower'] = round($min_price * 0.9, 2);
        $result['range_upper'] = round($max_price * 1.1, 2);
        
    } catch (Exception $e) {
        $result['error'] = 'Calc Error: ' . $e->getMessage();
    }
    
    return $result;
}

// 2. --- AJAX API HANDLER ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    while (ob_get_level()) ob_end_clean(); // Clear buffer for clean JSON
    header('Content-Type: application/json');
    
    try {
        if ($_POST['action'] === 'delete_user') {
            $uid = intval($_POST['user_id']);
            $stmt = $conn->prepare("DELETE FROM user WHERE user_id = ?");
            if($stmt) {
                $stmt->bind_param("i", $uid);
                $stmt->execute();
                echo json_encode(['success' => true, 'message' => "User deleted."]);
            } else { throw new Exception("DB Error: ".$conn->error); }
        }
        elseif ($_POST['action'] === 'update_order_status') {
            $order_id = intval($_POST['order_id']);
            $status = $_POST['status'];
            $stmt = $conn->prepare("UPDATE orders SET status = ? WHERE order_id = ?");
            if($stmt) {
                $stmt->bind_param("si", $status, $order_id);
                $stmt->execute();
                echo json_encode(['success' => true, 'message' => "Order updated."]);
            } else { throw new Exception("DB Error: ".$conn->error); }
        }
        elseif (in_array($_POST['action'], ['approve_sell', 'reject_sell', 'update_sell_price'])) {
            $request_id = intval($_POST['request_id']);
            $stmt = false;
            
            if ($_POST['action'] == 'approve_sell') {
                $best_price = floatval($_POST['best_price']);
                $stmt = $conn->prepare("UPDATE sell_requests SET status = 'Approved', best_price = ? WHERE request_id = ?");
                if($stmt) $stmt->bind_param("di", $best_price, $request_id);
            } 
            elseif ($_POST['action'] == 'reject_sell') {
                $stmt = $conn->prepare("UPDATE sell_requests SET status = 'Rejected', best_price = NULL WHERE request_id = ?");
                if($stmt) $stmt->bind_param("i", $request_id);
            } 
            elseif ($_POST['action'] == 'update_sell_price') {
                $new_price = floatval($_POST['new_price']);
                $stmt = $conn->prepare("UPDATE sell_requests SET best_price = ? WHERE request_id = ? AND status = 'Approved'");
                if($stmt) $stmt->bind_param("di", $new_price, $request_id);
            }

            if ($stmt && $stmt->execute()) {
                echo json_encode(['success' => true, 'message' => "Success."]);
            } else {
                echo json_encode(['success' => false, 'error' => "DB Error: " . $conn->error]);
            }
        }
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// 3. --- DATA FETCHING ---

// Fetch Users List
$users_list = [];
$search_query = isset($_GET['search']) ? $_GET['search'] : '';
$users_sql = "SELECT user_id, u_name, email, phone_no FROM user ORDER BY user_id DESC";

if (!empty($search_query)) {
    $search_term = "%" . $search_query . "%";
    $stmt = $conn->prepare("SELECT user_id, u_name, email, phone_no FROM user WHERE u_name LIKE ? OR email LIKE ? ORDER BY user_id DESC");
    if ($stmt) {
        $stmt->bind_param("ss", $search_term, $search_term);
        $stmt->execute();
        $users_list = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
} else {
    $res = $conn->query($users_sql);
    if($res) $users_list = $res->fetch_all(MYSQLI_ASSOC);
}
$total_users = count($users_list);

// Fetch Selected User Data
$selected_user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;
$user = null;
$orders = [];
$sell_requests = [];
$addresses = [];

if ($selected_user_id > 0) {
    // 1. User Profile
    $stmt = $conn->prepare("SELECT * FROM user WHERE user_id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $selected_user_id);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }

    if ($user) {
        // 2. Orders
        $o_sql = "
            SELECT o.*, 
                   dc.coupon_code, dc.discount_value, dc.discount_type,
                   p.payment_id, p.amount as payment_amount, p.status as payment_status,
                   a.add1, a.add2, a.area, a.pincode, a.phone as addr_phone, a.latitude, a.longitude
            FROM orders o
            LEFT JOIN discounts_and_coupons dc ON o.coupon_id = dc.coupon_id
            LEFT JOIN payment p ON o.order_id = p.order_id
            LEFT JOIN address a ON o.add_id = a.add_id
            WHERE o.user_id = ?
            ORDER BY o.order_date DESC
        ";
        $stmt = $conn->prepare($o_sql);
        if ($stmt) {
            $stmt->bind_param("i", $selected_user_id);
            $stmt->execute();
            $orders_raw = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            foreach ($orders_raw as $row) {
                // Ensure defaults to prevent array key errors
                $row['status'] = $row['status'] ?? 'Pending'; 
                $row['coupon_code'] = $row['coupon_code'] ?? 'None';
                $row['discount_amount'] = $row['discount_amount'] ?? 0.00;
                $row['total_amount'] = $row['total_amount'] ?? 0.00;
                $row['subtotal_amount'] = $row['subtotal_amount'] ?? ($row['total_amount'] + $row['discount_amount']);

                // Fetch Order Items
                $i_sql = "
                    SELECT oi.*, d.brand, d.model_name, di.color, di.ram, di.storage,
                    (SELECT image_data FROM images WHERE device_id = d.device_id AND color = di.color LIMIT 1) as image_data
                    FROM order_items oi
                    JOIN device d ON oi.device_id = d.device_id
                    JOIN device_info di ON oi.variant_id = di.device_info_id
                    WHERE oi.order_id = ?
                ";
                $istmt = $conn->prepare($i_sql);
                $row['items'] = [];
                $row['search_string'] = $row['order_id'] . ' ' . $row['status']; // Build search string

                if ($istmt) {
                    $istmt->bind_param("i", $row['order_id']);
                    $istmt->execute();
                    $items = $istmt->get_result()->fetch_all(MYSQLI_ASSOC);
                    $row['items'] = $items;
                    
                    // Add item details to search string
                    foreach($items as $itm) {
                        $row['search_string'] .= ' ' . ($itm['brand'] ?? '') . ' ' . ($itm['model_name'] ?? '');
                    }
                    $istmt->close();
                }
                
                $orders[] = $row;
            }
        }

        // 3. Sell Requests
        $sr_sql = "
            SELECT sr.*, b.brand_name, m.model_name, s.series_name, mv.ram, mv.rom, c.color_name,
                   a.add1 as sr_add1, a.area as sr_area, a.pincode as sr_pincode,
                   e.name as emp_name
            FROM sell_requests sr
            JOIN model_variants mv ON sr.variant_id = mv.variant_id
            JOIN models m ON mv.model_id = m.model_id
            JOIN series s ON m.series_id = s.series_id
            JOIN brands b ON s.brand_id = b.brand_id
            JOIN colors c ON sr.color_id = c.color_id
            LEFT JOIN address a ON sr.address_id = a.add_id
            LEFT JOIN employees e ON sr.employee_id = e.emp_id
            WHERE sr.user_id = ?
            ORDER BY sr.request_id DESC
        ";
        $stmt = $conn->prepare($sr_sql);
        if ($stmt) {
            $stmt->bind_param("i", $selected_user_id);
            $stmt->execute();
            $sr_raw = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            foreach ($sr_raw as $req) {
                // Ensure defaults
                $req['status'] = $req['status'] ?? 'Pending';
                
                // Images (only check if they exist to save memory)
                $req['images'] = [];
                $img_stmt = $conn->prepare("SELECT image_type FROM sell_request_images WHERE request_id = ?");
                if ($img_stmt) {
                    $img_stmt->bind_param("i", $req['request_id']);
                    $img_stmt->execute();
                    $req['images'] = $img_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                    $img_stmt->close();
                }

                $conditions = [
                    'device_condition' => $req['device_condition'] ?? '',
                    'screen_condition' => $req['screen_condition'] ?? '',
                    'speaker_condition' => $req['speaker_condition'] ?? '',
                    'body_condition' => $req['body_condition'] ?? '',
                    'battery_condition' => $req['battery_condition'] ?? '',
                    'camera_condition' => $req['camera_condition'] ?? '',
                    'button_condition' => $req['button_condition'] ?? '',
                    'battery_life' => $req['battery_life'] ?? '',
                    'has_charger_box' => ($req['has_charger_box'] ?? 0) ? 'Yes' : 'No'
                ];
                $req['price_info'] = calculateEstimatedPrice($conn, $req['variant_id'], $conditions);
                $sell_requests[] = $req;
            }
        }

        // 4. Addresses
        $stmt = $conn->prepare("SELECT * FROM address WHERE user_id = ? ORDER BY add_id DESC");
        if ($stmt) {
            $stmt->bind_param("i", $selected_user_id);
            $stmt->execute();
            $addresses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
    }
}
$conn->close();
?>

<!DOCTYPE html>
<html lang="en" class="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management - Admin</title>
    <script src="https://maps.googleapis.com/maps/api/js?key=AIzaSyCwLbZF2mGLhHynqS11w4WJ9zbLMTi_CME&callback=initMaps" async defer></script>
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
                    colors: { primary: {"50":"#eff6ff","100":"#dbeafe","200":"#bfdbfe","300":"#93c5fd","400":"#60a5fa","500":"#3b82f6","600":"#2563eb","700":"#1d4ed8","800":"#1e40af","900":"#1e3a8a","950":"#172554"} }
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
        .sidebar-transition { transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
        .sidebar-overlay { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(4px); z-index: 40; opacity: 0; visibility: hidden; transition: all 0.3s ease; }
        .sidebar-overlay.active { opacity: 1; visibility: visible; }
        
        .tab-btn { position: relative; }
        .tab-btn::after {
            content: ''; position: absolute; bottom: -1px; left: 0; width: 100%; height: 2px;
            background: transparent; transition: background 0.3s;
        }
        .tab-btn.active::after { background: #10b981; }
        .tab-btn.active { color: #10b981; font-weight: 700; }
        .tab-pane { display: none; animation: fadeIn 0.3s ease-in-out; }
        .tab-pane.active { display: block; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        
        .addr-map { width: 100%; height: 250px; border-radius: 12px; }
        .custom-scroll::-webkit-scrollbar { width: 6px; }
        .custom-scroll::-webkit-scrollbar-track { background: transparent; }
        .custom-scroll::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        .dark .custom-scroll::-webkit-scrollbar-thumb { background: #475569; }
        
        .cond-badge {
            display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 9999px;
            font-size: 0.65rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em;
        }
        .cond-good { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .cond-fair { background: #fef9c3; color: #854d0e; border: 1px solid #fef08a; }
        .cond-poor { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        .dark .cond-good { background: rgba(22, 101, 52, 0.3); color: #86efac; border-color: rgba(22, 101, 52, 0.5); }
        .dark .cond-fair { background: rgba(133, 77, 14, 0.3); color: #fde047; border-color: rgba(133, 77, 14, 0.5); }
        .dark .cond-poor { background: rgba(153, 27, 27, 0.3); color: #fca5a5; border-color: rgba(153, 27, 27, 0.5); }
    </style>
</head>
<body class="bg-slate-50 dark:bg-slate-900 text-slate-800 dark:text-slate-200 min-h-screen flex flex-col font-sans transition-colors duration-200">
    <?php include 'admin_sidebar.php'; ?>
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <div class="sidebar-transition lg:pl-[280px] flex flex-col min-h-screen w-full relative z-10">
        
        <header class="sticky top-0 z-30 bg-white/80 dark:bg-slate-900/80 backdrop-blur-xl border-b border-slate-200 dark:border-slate-800 h-16 sm:h-20 flex items-center justify-between px-4 sm:px-8">
            <div class="flex items-center gap-4">
                <button id="mobileMenuBtn" class="lg:hidden w-10 h-10 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 flex items-center justify-center hover:bg-emerald-500 hover:text-white transition-colors">
                    <i class="fas fa-bars"></i>
                </button>
                <div>
                    <h2 class="text-lg sm:text-xl font-extrabold text-slate-900 dark:text-white leading-tight">User Management</h2>
                    <p class="text-xs font-medium text-slate-500 dark:text-slate-400 hidden sm:block">Manage customer accounts, orders, and sell requests</p>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <button onclick="window.location.reload()" class="w-10 h-10 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 hover:bg-emerald-50 hover:text-emerald-600 border border-slate-200 dark:border-slate-700 flex items-center justify-center transition-colors">
                    <i class="fas fa-sync-alt"></i>
                </button>
                <button id="themeToggleBtn" class="w-10 h-10 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 hover:bg-emerald-50 hover:text-emerald-600 border border-slate-200 dark:border-slate-700 flex items-center justify-center transition-colors">
                    <i class="fas fa-moon hidden dark:block"></i>
                    <i class="fas fa-sun block dark:hidden"></i>
                </button>
            </div>
        </header>

        <main class="p-4 sm:p-6 lg:p-8 flex-1 flex flex-col lg:flex-row gap-6">
            
            <!-- Left Panel: User List -->
            <div class="w-full lg:w-80 shrink-0 flex flex-col gap-4">
                <div class="glass-card rounded-3xl p-5 shadow-sm flex flex-col lg:h-[calc(100vh-8rem)] lg:sticky lg:top-24">
                    <div class="flex justify-between items-center mb-4">
                        <h3 class="font-extrabold text-lg text-slate-800 dark:text-white">Customers</h3>
                        <span class="bg-blue-100 dark:bg-blue-900/30 text-blue-700 dark:text-blue-400 text-xs font-bold px-2 py-1 rounded-full border border-blue-200 dark:border-blue-800"><?php echo $total_users; ?> Total</span>
                    </div>
                    
                    <form method="GET" class="relative mb-4">
                        <i class="fas fa-search absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"></i>
                        <input type="text" name="search" placeholder="Search users..." value="<?php echo htmlspecialchars($search_query); ?>" class="w-full pl-10 pr-4 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 text-slate-800 dark:text-slate-200">
                    </form>

                    <div class="flex-1 overflow-y-auto custom-scroll pr-2 space-y-2">
                        <?php if (empty($users_list)): ?>
                            <div class="text-center py-8">
                                <i class="fas fa-users-slash text-3xl text-slate-300 dark:text-slate-600 mb-2"></i>
                                <p class="text-slate-500 text-sm font-medium">No users found.</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($users_list as $u): 
                                $isActive = $selected_user_id == $u['user_id'];
                                $activeClass = $isActive ? 'bg-emerald-50 border-emerald-200 dark:bg-emerald-900/20 dark:border-emerald-800 shadow-sm' : 'bg-transparent border-transparent hover:bg-slate-50 dark:hover:bg-slate-800 hover:border-slate-200 dark:hover:border-slate-700';
                            ?>
                            <a href="?user_id=<?php echo $u['user_id']; ?>" class="flex items-center gap-3 p-3 rounded-xl border transition-all cursor-pointer <?php echo $activeClass; ?>">
                                <div class="w-10 h-10 rounded-full <?php echo $isActive ? 'bg-emerald-500 text-white' : 'bg-slate-200 dark:bg-slate-700 text-slate-600 dark:text-slate-300'; ?> flex items-center justify-center font-bold shrink-0">
                                    <?php echo strtoupper(substr($u['u_name'], 0, 1)); ?>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <p class="font-bold text-sm text-slate-800 dark:text-slate-200 truncate <?php echo $isActive ? 'text-emerald-700 dark:text-emerald-400' : ''; ?>"><?php echo htmlspecialchars($u['u_name']); ?></p>
                                    <p class="text-xs text-slate-500 truncate"><?php echo htmlspecialchars($u['email']); ?></p>
                                </div>
                            </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Right Panel: User Details -->
            <div class="flex-1 min-w-0 flex flex-col gap-6">
                <?php if (!$user): ?>
                    <div class="glass-card rounded-3xl p-12 shadow-sm flex-1 flex flex-col items-center justify-center text-center h-full">
                        <div class="w-24 h-24 bg-slate-100 dark:bg-slate-800 rounded-full flex items-center justify-center mb-6 shadow-inner">
                            <i class="fas fa-user-circle text-5xl text-slate-300 dark:text-slate-600"></i>
                        </div>
                        <h2 class="text-2xl font-extrabold text-slate-800 dark:text-white mb-2">Select a Customer</h2>
                        <p class="text-slate-500 dark:text-slate-400 max-w-sm">Choose a customer from the sidebar to view their complete profile, order history, and sell requests.</p>
                    </div>
                <?php else: ?>
                    
                    <!-- Profile Header -->
                    <div class="glass-card rounded-3xl p-6 shadow-sm relative overflow-hidden">
                        <div class="absolute top-0 right-0 w-64 h-64 bg-emerald-500/5 dark:bg-emerald-500/10 rounded-full blur-3xl -mr-10 -mt-10 pointer-events-none"></div>
                        
                        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-6 relative z-10">
                            <div class="flex items-center gap-5">
                                <div class="w-20 h-20 rounded-2xl bg-gradient-to-br from-emerald-400 to-emerald-600 text-white font-extrabold text-3xl flex items-center justify-center shadow-lg shadow-emerald-500/30 shrink-0">
                                    <?php echo strtoupper(substr($user['u_name'], 0, 1)); ?>
                                </div>
                                <div>
                                    <h1 class="text-2xl font-extrabold text-slate-900 dark:text-white mb-1"><?php echo htmlspecialchars($user['u_name']); ?></h1>
                                    <div class="flex flex-col sm:flex-row gap-2 sm:gap-4 text-sm text-slate-600 dark:text-slate-400 font-medium">
                                        <span class="flex items-center gap-1.5"><i class="fas fa-envelope text-slate-400"></i> <?php echo htmlspecialchars($user['email']); ?></span>
                                        <span class="flex items-center gap-1.5"><i class="fas fa-phone text-slate-400"></i> <?php echo htmlspecialchars($user['phone_no']); ?></span>
                                    </div>
                                </div>
                            </div>
                            
                            <button onclick="confirmDeleteUser(<?php echo $user['user_id']; ?>)" class="px-4 py-2.5 bg-rose-50 hover:bg-rose-100 text-rose-600 dark:bg-rose-900/20 dark:hover:bg-rose-900/40 dark:text-rose-400 border border-rose-200 dark:border-rose-800/50 rounded-xl font-bold text-sm transition-colors flex items-center gap-2 shadow-sm whitespace-nowrap">
                                <i class="fas fa-trash-alt"></i> Delete Account
                            </button>
                        </div>
                        
                        <div class="grid grid-cols-3 gap-4 mt-8 pt-6 border-t border-slate-200 dark:border-slate-700 relative z-10">
                            <div class="text-center px-4">
                                <span class="block text-2xl font-black text-slate-800 dark:text-white"><?php echo count($orders); ?></span>
                                <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Orders</span>
                            </div>
                            <div class="text-center px-4 border-l border-slate-200 dark:border-slate-700">
                                <span class="block text-2xl font-black text-emerald-600 dark:text-emerald-400"><?php echo count($sell_requests); ?></span>
                                <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Sells</span>
                            </div>
                            <div class="text-center px-4 border-l border-slate-200 dark:border-slate-700">
                                <span class="block text-2xl font-black text-blue-600 dark:text-blue-400"><?php echo count($addresses); ?></span>
                                <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Addresses</span>
                            </div>
                        </div>
                    </div>

                    <!-- Details Tabs -->
                    <div class="glass-card rounded-3xl shadow-sm flex flex-col flex-1 overflow-hidden">
                        
                        <div class="flex overflow-x-auto border-b border-slate-200 dark:border-slate-700 bg-white/50 dark:bg-slate-800/50 px-6 pt-4 gap-6 custom-scroll">
                            <button class="tab-btn active pb-4 text-sm font-semibold text-slate-500 hover:text-slate-800 dark:hover:text-slate-200 whitespace-nowrap transition-colors flex items-center gap-2" onclick="setTab('orders', this)">
                                <i class="fas fa-shopping-bag"></i> Orders (<?php echo count($orders); ?>)
                            </button>
                            <button class="tab-btn pb-4 text-sm font-semibold text-slate-500 hover:text-slate-800 dark:hover:text-slate-200 whitespace-nowrap transition-colors flex items-center gap-2" onclick="setTab('sells', this)">
                                <i class="fas fa-mobile-alt"></i> Sell Requests (<?php echo count($sell_requests); ?>)
                            </button>
                            <button class="tab-btn pb-4 text-sm font-semibold text-slate-500 hover:text-slate-800 dark:hover:text-slate-200 whitespace-nowrap transition-colors flex items-center gap-2" onclick="setTab('addrs', this)">
                                <i class="fas fa-map-marker-alt"></i> Addresses (<?php echo count($addresses); ?>)
                            </button>
                        </div>

                        <div class="p-6 bg-slate-50/50 dark:bg-slate-900/50 flex-1">
                            
                            <!-- Orders Tab -->
                            <div id="orders" class="tab-pane active">
                                <div class="mb-4 relative">
                                    <i class="fas fa-search absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"></i>
                                    <input type="text" class="w-full pl-10 pr-4 py-2.5 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500/20 text-slate-800 dark:text-slate-200" placeholder="Search orders..." onkeyup="filterItems('orders', this.value)">
                                </div>
                                
                                <div class="list-container space-y-4">
                                    <?php if(empty($orders)): ?>
                                        <div class="text-center py-10">
                                            <div class="w-16 h-16 bg-slate-100 dark:bg-slate-800 rounded-full flex items-center justify-center mx-auto mb-3"><i class="fas fa-box-open text-2xl text-slate-300 dark:text-slate-600"></i></div>
                                            <p class="text-slate-500 font-medium text-sm">No orders found.</p>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php foreach($orders as $o): 
                                        $statusClass = '';
                                        switch(strtolower($o['status'])) {
                                            case 'pending': $statusClass = 'bg-amber-100 text-amber-700 border-amber-200 dark:bg-amber-900/30 dark:text-amber-400 dark:border-amber-800'; break;
                                            case 'processing': $statusClass = 'bg-blue-100 text-blue-700 border-blue-200 dark:bg-blue-900/30 dark:text-blue-400 dark:border-blue-800'; break;
                                            case 'shipped': $statusClass = 'bg-indigo-100 text-indigo-700 border-indigo-200 dark:bg-indigo-900/30 dark:text-indigo-400 dark:border-indigo-800'; break;
                                            case 'delivered': $statusClass = 'bg-emerald-100 text-emerald-700 border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-400 dark:border-emerald-800'; break;
                                            case 'cancelled': $statusClass = 'bg-rose-100 text-rose-700 border-rose-200 dark:bg-rose-900/30 dark:text-rose-400 dark:border-rose-800'; break;
                                            default: $statusClass = 'bg-slate-100 text-slate-700 border-slate-200';
                                        }
                                    ?>
                                    <div class="search-item bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl overflow-hidden shadow-sm" data-search="<?php echo strtolower($o['search_string']); ?>">
                                        <div class="p-4 border-b border-slate-100 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-900/50 flex flex-wrap justify-between items-center gap-3">
                                            <div>
                                                <h3 class="font-bold text-slate-800 dark:text-white">Order #<?php echo $o['order_id']; ?></h3>
                                                <p class="text-xs text-slate-500 dark:text-slate-400 font-medium"><i class="far fa-calendar-alt"></i> <?php echo date('M d, Y', strtotime($o['order_date'])); ?></p>
                                            </div>
                                            <div class="flex items-center gap-2">
                                                <?php if($o['coupon_code'] !== 'None'): ?>
                                                    <span class="px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider bg-indigo-100 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-800 rounded-md"><i class="fas fa-ticket-alt"></i> <?php echo htmlspecialchars($o['coupon_code']); ?></span>
                                                <?php endif; ?>
                                                <span class="px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider border rounded-md <?php echo $statusClass; ?>"><?php echo $o['status']; ?></span>
                                            </div>
                                        </div>
                                        
                                        <div class="p-4 lg:p-5 flex flex-col lg:flex-row gap-6">
                                            <div class="flex-1 space-y-4">
                                                <div class="bg-slate-50 dark:bg-slate-900/50 p-4 rounded-xl border border-slate-100 dark:border-slate-700/50">
                                                    <p class="text-xs font-bold text-slate-500 uppercase tracking-wider mb-2 flex items-center gap-2"><i class="fas fa-map-marker-alt text-emerald-500"></i> Delivery Address</p>
                                                    <p class="text-sm text-slate-700 dark:text-slate-300 font-medium"><?php echo htmlspecialchars(($o['add1'] ?? '') . ', ' . ($o['area'] ?? '') . ' - ' . ($o['pincode'] ?? '')); ?></p>
                                                    <p class="text-xs text-slate-500 mt-1"><i class="fas fa-phone mr-1"></i> <?php echo htmlspecialchars($o['addr_phone'] ?? 'N/A'); ?></p>
                                                </div>
                                                
                                                <div class="grid grid-cols-2 gap-4">
                                                    <div class="bg-slate-50 dark:bg-slate-900/50 p-3 rounded-xl border border-slate-100 dark:border-slate-700/50">
                                                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Payment</p>
                                                        <p class="text-sm font-bold text-slate-800 dark:text-white"><?php echo htmlspecialchars($o['payment_status'] ?: 'N/A'); ?></p>
                                                        <p class="text-[10px] text-slate-500 font-mono mt-1 truncate" title="<?php echo htmlspecialchars($o['payment_id'] ?: ''); ?>"><?php echo htmlspecialchars($o['payment_id'] ?: '-'); ?></p>
                                                    </div>
                                                    <div class="bg-slate-50 dark:bg-slate-900/50 p-3 rounded-xl border border-slate-100 dark:border-slate-700/50">
                                                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Coupon Used</p>
                                                        <p class="text-sm font-bold text-slate-800 dark:text-white"><?php echo htmlspecialchars($o['coupon_code']); ?></p>
                                                        <?php if($o['discount_amount'] > 0): ?>
                                                            <p class="text-[10px] font-bold text-emerald-600 dark:text-emerald-400 mt-1">-₹<?php echo number_format($o['discount_amount'], 2); ?></p>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <div class="flex-1 flex flex-col">
                                                <p class="text-xs font-bold text-slate-500 uppercase tracking-wider mb-3">Order Items</p>
                                                <div class="space-y-3 mb-4 flex-1">
                                                    <?php foreach($o['items'] as $item): ?>
                                                    <div class="flex gap-3 bg-slate-50 dark:bg-slate-900/30 p-2.5 rounded-xl border border-slate-100 dark:border-slate-700/50">
                                                        <div class="w-12 h-12 bg-white dark:bg-slate-800 rounded-lg p-1 border border-slate-200 dark:border-slate-700 shrink-0 flex items-center justify-center cursor-pointer" onclick="viewImg('<?php echo !empty($item['image_data']) ? 'data:image/jpeg;base64,'.base64_encode($item['image_data']) : ''; ?>')">
                                                            <?php if (!empty($item['image_data'])): ?>
                                                                <img src="data:image/jpeg;base64,<?php echo base64_encode($item['image_data']); ?>" class="w-full h-full object-contain">
                                                            <?php else: ?>
                                                                <i class="fas fa-mobile-alt text-slate-300"></i>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="flex-1 min-w-0">
                                                            <p class="text-sm font-bold text-slate-800 dark:text-slate-200 truncate"><?php echo htmlspecialchars(($item['brand'] ?? '').' '.($item['model_name'] ?? '')); ?></p>
                                                            <p class="text-[10px] font-medium text-slate-500 mt-0.5"><?php echo htmlspecialchars($item['ram'] ?? ''); ?>GB / <?php echo htmlspecialchars($item['storage'] ?? ''); ?>GB / <?php echo htmlspecialchars($item['color'] ?? ''); ?></p>
                                                        </div>
                                                        <div class="text-right shrink-0">
                                                            <p class="text-sm font-black text-slate-900 dark:text-white">₹<?php echo number_format($item['total_price'] ?? 0, 2); ?></p>
                                                            <p class="text-[10px] font-bold text-slate-400">Qty: <?php echo $item['quantity'] ?? 1; ?></p>
                                                        </div>
                                                    </div>
                                                    <?php endforeach; ?>
                                                </div>
                                                
                                                <div class="border-t border-slate-100 dark:border-slate-700 pt-3 mt-auto">
                                                    <div class="flex justify-between text-xs mb-1 text-slate-500 font-medium"><span>Subtotal</span> <span>₹<?php echo number_format($o['subtotal_amount'], 2); ?></span></div>
                                                    <div class="flex justify-between text-xs mb-1 text-emerald-600 font-medium"><span>Discount</span> <span>-₹<?php echo number_format($o['discount_amount'], 2); ?></span></div>
                                                    <div class="flex justify-between text-base font-black text-slate-900 dark:text-white mt-2 pt-2 border-t border-slate-100 dark:border-slate-700"><span>Total</span> <span>₹<?php echo number_format($o['total_amount'], 2); ?></span></div>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="p-4 bg-slate-50 dark:bg-slate-800/80 border-t border-slate-200 dark:border-slate-700 flex gap-3">
                                            <?php if ($o['status'] == 'Pending'): ?>
                                                <button class="flex-1 py-2 bg-emerald-500 hover:bg-emerald-600 text-white font-bold rounded-xl text-sm transition shadow-sm" onclick="modalOrder(<?php echo $o['order_id']; ?>, 'Processing')">Approve Order</button>
                                                <button class="flex-1 py-2 bg-white dark:bg-slate-700 border border-slate-200 dark:border-slate-600 text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-900/30 font-bold rounded-xl text-sm transition" onclick="modalOrder(<?php echo $o['order_id']; ?>, 'Cancelled')">Cancel</button>
                                            <?php elseif ($o['status'] == 'Processing'): ?>
                                                <button class="flex-1 py-2 bg-blue-500 hover:bg-blue-600 text-white font-bold rounded-xl text-sm transition shadow-sm" onclick="modalOrder(<?php echo $o['order_id']; ?>, 'Shipped')">Mark Shipped</button>
                                                <button class="flex-1 py-2 bg-white dark:bg-slate-700 border border-slate-200 dark:border-slate-600 text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-900/30 font-bold rounded-xl text-sm transition" onclick="modalOrder(<?php echo $o['order_id']; ?>, 'Cancelled')">Cancel</button>
                                            <?php elseif ($o['status'] == 'Shipped'): ?>
                                                <button class="flex-1 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl text-sm transition shadow-sm" onclick="modalOrder(<?php echo $o['order_id']; ?>, 'Delivered')">Mark Delivered</button>
                                            <?php else: ?>
                                                <div class="flex-1 py-2 text-center text-sm font-bold text-slate-400 bg-slate-100 dark:bg-slate-800/50 rounded-xl"><i class="fas fa-lock mr-1"></i> No Actions Required</div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            
                            <!-- Sell Requests Tab -->
                            <div id="sells" class="tab-pane">
                                <div class="mb-4 relative">
                                    <i class="fas fa-search absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"></i>
                                    <input type="text" class="w-full pl-10 pr-4 py-2.5 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500/20 text-slate-800 dark:text-slate-200" placeholder="Search requests..." onkeyup="filterItems('sells', this.value)">
                                </div>
                                
                                <div class="list-container">
                                    <?php if(empty($sell_requests)): ?>
                                        <div class="text-center py-10">
                                            <div class="w-16 h-16 bg-slate-100 dark:bg-slate-800 rounded-full flex items-center justify-center mx-auto mb-3"><i class="fas fa-mobile-screen text-2xl text-slate-300 dark:text-slate-600"></i></div>
                                            <p class="text-slate-500 font-medium text-sm">No sell requests found.</p>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php 
                                        if (!function_exists('condClass')) {
                                            function condClass($val) {
                                                $val = strtolower((string)$val);
                                                if (strpos($val, 'good') !== false || strpos($val, 'intact') !== false || strpos($val, 'working') !== false || strpos($val, 'no scratch') !== false || strpos($val, 'above') !== false || strpos($val, 'yes') !== false) return 'cond-good';
                                                if (strpos($val, 'fair') !== false || strpos($val, 'minor') !== false || strpos($val, 'some') !== false || strpos($val, '50-80') !== false) return 'cond-fair';
                                                return 'cond-poor';
                                            }
                                        }
                                    ?>
                                    
                                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
                                    <?php foreach($sell_requests as $sr): 
                                        $front_image = null; $back_image = null;
                                        foreach ($sr['images'] as $img) {
                                            if ($img['image_type'] == 'front') $front_image = $img;
                                            if ($img['image_type'] == 'back') $back_image = $img;
                                        }
                                        $search_str = strtolower(($sr['request_id'] ?? '') . ' ' . ($sr['brand_name'] ?? '') . ' ' . ($sr['model_name'] ?? '') . ' ' . ($sr['status'] ?? ''));
                                        $fullName = ($sr['brand_name'] ?? '') . ' ' . ($sr['series_name'] ?? '') . ' ' . ($sr['model_name'] ?? '');
                                        
                                        $statusColor = '';
                                        switch(strtolower($sr['status'] ?? '')) {
                                            case 'pending': $statusColor = 'bg-amber-100 text-amber-700 border-amber-200'; break;
                                            case 'approved': $statusColor = 'bg-emerald-100 text-emerald-700 border-emerald-200'; break;
                                            case 'rejected': $statusColor = 'bg-rose-100 text-rose-700 border-rose-200'; break;
                                            default: $statusColor = 'bg-blue-100 text-blue-700 border-blue-200';
                                        }
                                        
                                        $logStatus = $sr['logistics_status'] ?? 'Pending';
                                        $logColor = $logStatus === 'Pending' ? 'bg-amber-100 text-amber-700 border-amber-200' : ($logStatus === 'Picked Up' ? 'bg-emerald-100 text-emerald-700 border-emerald-200' : 'bg-blue-100 text-blue-700 border-blue-200');
                                        
                                        $finalPrice = floatval($sr['final_agreed_price'] ?? 0);
                                        $bestPrice = floatval($sr['best_price'] ?? 0);
                                        $bonus = round($finalPrice * 0.02);
                                        $totalPayout = $finalPrice + $bonus;
                                        
                                        $frontSrc = '';
                                        $backSrc = '';
                                        foreach ($sr['images'] as $img) {
                                            if ($img['image_type'] == 'front') $frontSrc = "get_sell_image.php?id=" . $sr['request_id'] . "&type=front";
                                            if ($img['image_type'] == 'back') $backSrc = "get_sell_image.php?id=" . $sr['request_id'] . "&type=back";
                                        }
                                    ?>
                                    <!-- EXACT same card structure as admin_sell_devices.php -->
                                    <div class="search-item bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-sm overflow-hidden flex flex-col transition-all duration-300 hover:-translate-y-1 hover:shadow-lg" data-search="<?php echo $search_str; ?>">
                                        
                                        <!-- Header -->
                                        <div class="p-4 border-b border-slate-100 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-900/50 flex justify-between items-center relative">
                                            <span class="font-mono text-xs font-bold text-slate-500 dark:text-slate-400 px-2 py-1 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-md shadow-sm">REQ #<?php echo $sr['request_id']; ?></span>
                                            <span class="text-[9px] font-bold uppercase tracking-wider px-2 py-1 rounded-md border <?php echo $statusColor; ?>"><?php echo $sr['status']; ?></span>
                                        </div>

                                        <!-- Body -->
                                        <div class="p-5 flex-1">
                                            <div class="flex gap-4 mb-4">
                                                <!-- Image -->
                                                <div class="w-20 shrink-0">
                                                    <div class="relative w-full" style="padding-top:100%; background:#f1f5f9; border-radius:12px; overflow:hidden; border:1px solid #e2e8f0;">
                                                        <?php if(!empty($frontSrc)): ?>
                                                            <img src="<?php echo $frontSrc; ?>" alt="Front" style="position:absolute;top:0;left:0;width:100%;height:100%;object-fit:contain;padding:0.75rem;" class="cursor-pointer" onclick="viewImg('<?php echo $frontSrc; ?>')">
                                                        <?php else: ?>
                                                            <div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;" class="text-slate-300 dark:text-slate-600"><i class="fas fa-mobile-screen text-2xl"></i></div>
                                                        <?php endif; ?>
                                                        <div style="position:absolute;bottom:4px;right:4px;" class="bg-slate-800/70 text-white text-[8px] px-1.5 py-0.5 rounded backdrop-blur-sm font-bold cursor-pointer" onclick="viewImg('<?php echo $backSrc; ?>')"><i class="fas fa-images"></i> 2</div>
                                                    </div>
                                                </div>
                                                <!-- Info -->
                                                <div class="flex-1 min-w-0">
                                                    <h3 class="font-bold text-slate-800 dark:text-white text-base leading-tight mb-1"><?php echo htmlspecialchars($fullName); ?></h3>
                                                    <p class="text-[10px] font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2"><?php echo $sr['ram']; ?> / <?php echo $sr['rom']; ?> &bull; <?php echo $sr['color_name']; ?></p>
                                                    
                                                    <div class="bg-slate-50 dark:bg-slate-900/50 border border-slate-100 dark:border-slate-700/50 rounded-lg p-2 flex flex-col gap-1.5">
                                                        <div class="flex justify-between items-center">
                                                            <p class="text-[9px] text-slate-400 font-bold uppercase tracking-wider">Est. Price</p>
                                                            <p class="text-slate-500 font-bold text-[11px] line-through">₹<?php echo number_format($bestPrice); ?></p>
                                                        </div>
                                                        <div class="flex justify-between items-center">
                                                            <p class="text-[9px] text-blue-400 font-bold uppercase tracking-wider">Agreed Value</p>
                                                            <p class="text-blue-600 dark:text-blue-400 font-bold text-[11px]">₹<?php echo number_format($finalPrice); ?></p>
                                                        </div>
                                                        <div class="flex justify-between items-center border-t border-slate-200 dark:border-slate-700 pt-1.5 mt-0.5">
                                                            <p class="text-[9px] text-emerald-500 font-bold uppercase tracking-wider">Payout <span class="text-[8px] bg-emerald-100 dark:bg-emerald-900/30 text-emerald-600 dark:text-emerald-400 px-1 py-0.5 rounded ml-1">+2%</span></p>
                                                            <p class="text-emerald-600 dark:text-emerald-400 font-black text-sm">₹<?php echo number_format($totalPayout); ?></p>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <!-- Conditions Grid -->
                                            <div class="grid grid-cols-2 gap-2 mt-4">
                                                <div class="bg-slate-50 dark:bg-slate-900/50 rounded-lg p-2 border border-slate-100 dark:border-slate-700/50">
                                                    <p class="text-[8px] text-slate-400 font-bold uppercase mb-1">Body</p>
                                                    <span class="cond-badge <?php echo condClass($sr['body_condition']); ?>"><?php echo $sr['body_condition']; ?></span>
                                                </div>
                                                <div class="bg-slate-50 dark:bg-slate-900/50 rounded-lg p-2 border border-slate-100 dark:border-slate-700/50">
                                                    <p class="text-[8px] text-slate-400 font-bold uppercase mb-1">Screen</p>
                                                    <span class="cond-badge <?php echo condClass($sr['screen_condition']); ?>"><?php echo $sr['screen_condition']; ?></span>
                                                </div>
                                                <div class="bg-slate-50 dark:bg-slate-900/50 rounded-lg p-2 border border-slate-100 dark:border-slate-700/50">
                                                    <p class="text-[8px] text-slate-400 font-bold uppercase mb-1">Battery Health</p>
                                                    <span class="cond-badge <?php echo condClass($sr['battery_life']); ?>"><?php echo $sr['battery_life']; ?></span>
                                                </div>
                                                <div class="bg-slate-50 dark:bg-slate-900/50 rounded-lg p-2 border border-slate-100 dark:border-slate-700/50">
                                                    <p class="text-[8px] text-slate-400 font-bold uppercase mb-1">Overall</p>
                                                    <span class="cond-badge <?php echo condClass($sr['device_condition']); ?>"><?php echo $sr['device_condition']; ?></span>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Footer -->
                                        <div class="p-4 border-t border-slate-100 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/80 flex justify-between items-center">
                                            <?php if(!empty($sr['emp_name'])): ?>
                                            <div class="flex items-center gap-2">
                                                <div class="w-6 h-6 rounded-full bg-blue-100 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 flex items-center justify-center text-[10px] font-bold shrink-0"><?php echo strtoupper(substr($sr['emp_name'], 0, 1)); ?></div>
                                                <p class="text-xs font-bold text-slate-700 dark:text-slate-300 truncate max-w-[120px]"><?php echo htmlspecialchars($sr['emp_name']); ?></p>
                                            </div>
                                            <?php else: ?>
                                            <div class="flex items-center gap-2">
                                                <div class="w-6 h-6 rounded-full bg-slate-100 dark:bg-slate-700 text-slate-400 flex items-center justify-center text-[10px] font-bold shrink-0">?</div>
                                                <p class="text-xs font-bold text-slate-400 truncate">Unassigned</p>
                                            </div>
                                            <?php endif; ?>
                                            <button onclick='viewSellReport(<?php echo json_encode([
                                                "request_id" => $sr["request_id"],
                                                "brand_name" => $sr["brand_name"] ?? "",
                                                "series_name" => $sr["series_name"] ?? "",
                                                "model_name" => $sr["model_name"] ?? "",
                                                "ram" => $sr["ram"], "rom" => $sr["rom"],
                                                "color_name" => $sr["color_name"] ?? "",
                                                "best_price" => $bestPrice,
                                                "final_agreed_price" => $finalPrice,
                                                "status" => $sr["status"],
                                                "logistics_status" => $logStatus,
                                                "payout_status" => $sr["payout_status"] ?? "Pending",
                                                "payment_method" => $sr["payment_method"] ?? "",
                                                "emp_name" => $sr["emp_name"] ?? "",
                                                "created_at" => $sr["created_at"] ?? "",
                                                "sr_add1" => $sr["sr_add1"] ?? "",
                                                "sr_area" => $sr["sr_area"] ?? "",
                                                "sr_pincode" => $sr["sr_pincode"] ?? "",
                                                "device_condition" => $sr["device_condition"] ?? "",
                                                "screen_condition" => $sr["screen_condition"] ?? "",
                                                "body_condition" => $sr["body_condition"] ?? "",
                                                "battery_life" => $sr["battery_life"] ?? "",
                                                "battery_condition" => $sr["battery_condition"] ?? "",
                                                "camera_condition" => $sr["camera_condition"] ?? "",
                                                "speaker_condition" => $sr["speaker_condition"] ?? "",
                                                "button_condition" => $sr["button_condition"] ?? "",
                                                "has_charger_box" => $sr["has_charger_box"] ?? 0,
                                                "reason_for_selling" => $sr["reason_for_selling"] ?? "",
                                                "any_damage" => $sr["any_damage"] ?? "",
                                                "front_src" => $frontSrc,
                                                "back_src" => $backSrc
                                            ], JSON_HEX_APOS | JSON_HEX_QUOT); ?>)' class="text-xs font-bold text-blue-600 dark:text-blue-400 hover:text-blue-800 dark:hover:text-blue-300 transition">View Report <i class="fas fa-arrow-right text-[10px] ml-1"></i></button>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Addresses Tab -->
                            <div id="addrs" class="tab-pane">
                                <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
                                    <?php if(empty($addresses)): ?>
                                        <div class="col-span-full text-center py-10">
                                            <div class="w-16 h-16 bg-slate-100 dark:bg-slate-800 rounded-full flex items-center justify-center mx-auto mb-3"><i class="fas fa-map-marked-alt text-2xl text-slate-300 dark:text-slate-600"></i></div>
                                            <p class="text-slate-500 font-medium text-sm">No saved addresses.</p>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php foreach($addresses as $addr): ?>
                                    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-5 shadow-sm flex flex-col">
                                        <div class="flex items-start gap-3 mb-4">
                                            <div class="w-10 h-10 rounded-full bg-blue-50 dark:bg-blue-900/30 text-blue-500 flex items-center justify-center shrink-0"><i class="fas fa-home"></i></div>
                                            <div>
                                                <h4 class="font-bold text-slate-800 dark:text-white"><?php echo htmlspecialchars($addr['area']); ?></h4>
                                                <p class="text-sm text-slate-500 dark:text-slate-400 leading-relaxed mt-1">
                                                    <?php echo htmlspecialchars($addr['add1']); ?><br>
                                                    <?php if(!empty($addr['add2'])) echo htmlspecialchars($addr['add2']).'<br>'; ?>
                                                    <strong>PIN:</strong> <?php echo $addr['pincode']; ?>
                                                </p>
                                            </div>
                                        </div>
                                        <div id="map-<?php echo $addr['add_id']; ?>" class="addr-map border border-slate-200 dark:border-slate-700 mt-auto" data-lat="<?php echo $addr['latitude']; ?>" data-lng="<?php echo $addr['longitude']; ?>"></div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <!-- Modals -->
    <div class="modal-overlay fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-50 flex items-center justify-center p-4 transition-all duration-300 opacity-0 pointer-events-none" id="deleteUserModal">
        <div class="bg-white dark:bg-slate-800 rounded-3xl p-6 w-full max-w-sm shadow-2xl transform scale-95 transition-transform duration-300" id="duModalContent">
            <div class="w-16 h-16 rounded-full bg-rose-100 dark:bg-rose-900/30 text-rose-500 flex items-center justify-center text-2xl mx-auto mb-4"><i class="fas fa-user-times"></i></div>
            <h3 class="text-xl font-extrabold text-center text-slate-900 dark:text-white mb-2">Delete Account</h3>
            <p class="text-center text-sm text-slate-500 dark:text-slate-400 mb-6">Are you sure you want to delete <strong class="text-slate-700 dark:text-slate-200"><?php echo htmlspecialchars($user['u_name'] ?? ''); ?></strong>? All associated data will be removed.</p>
            <div class="flex gap-3">
                <button class="flex-1 py-3 bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300 font-bold rounded-xl hover:bg-slate-200 dark:hover:bg-slate-600 transition" onclick="closeModals()">Cancel</button>
                <button class="flex-1 py-3 bg-rose-500 text-white font-bold rounded-xl hover:bg-rose-600 shadow-lg shadow-rose-500/30 transition" id="confirmDeleteUserBtn">Delete</button>
            </div>
        </div>
    </div>

    <div class="modal-overlay fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-50 flex items-center justify-center p-4 transition-all duration-300 opacity-0 pointer-events-none" id="orderModal">
        <div class="bg-white dark:bg-slate-800 rounded-3xl p-6 w-full max-w-sm shadow-2xl transform scale-95 transition-transform duration-300" id="oModalContent">
            <div class="w-16 h-16 rounded-full bg-blue-100 dark:bg-blue-900/30 text-blue-500 flex items-center justify-center text-2xl mx-auto mb-4"><i class="fas fa-sync-alt"></i></div>
            <h3 class="text-xl font-extrabold text-center text-slate-900 dark:text-white mb-2">Update Order</h3>
            <p class="text-center text-sm text-slate-500 dark:text-slate-400 mb-6" id="omText">Confirm status update?</p>
            <div class="flex gap-3">
                <button class="flex-1 py-3 bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300 font-bold rounded-xl hover:bg-slate-200 dark:hover:bg-slate-600 transition" onclick="closeModals()">Cancel</button>
                <button class="flex-1 py-3 bg-blue-500 text-white font-bold rounded-xl hover:bg-blue-600 shadow-lg shadow-blue-500/30 transition" id="omConfirm">Confirm</button>
            </div>
        </div>
    </div>

    <div class="modal-overlay fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-50 flex items-center justify-center p-4 transition-all duration-300 opacity-0 pointer-events-none" id="sellModal">
        <div class="bg-white dark:bg-slate-800 rounded-3xl p-6 w-full max-w-sm shadow-2xl transform scale-95 transition-transform duration-300" id="sModalContent">
            <div class="w-16 h-16 rounded-full bg-emerald-100 dark:bg-emerald-900/30 text-emerald-500 flex items-center justify-center text-2xl mx-auto mb-4" id="smIcon"><i class="fas fa-check"></i></div>
            <h3 class="text-xl font-extrabold text-center text-slate-900 dark:text-white mb-2" id="smTitle">Update Request</h3>
            <p class="text-center text-sm text-slate-500 dark:text-slate-400 mb-4" id="smDesc">Details</p>
            
            <div id="smPriceGroup" class="mb-6 relative">
                <span class="absolute left-4 top-1/2 -translate-y-1/2 font-bold text-slate-400">₹</span>
                <input type="number" id="smPrice" class="w-full pl-8 pr-4 py-3 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl font-bold text-slate-800 dark:text-white focus:outline-none focus:ring-2 focus:ring-emerald-500" placeholder="Final Price">
                <p id="smError" class="text-xs text-rose-500 font-bold mt-2 text-center hidden">Invalid price</p>
            </div>
            
            <div class="flex gap-3">
                <button class="flex-1 py-3 bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300 font-bold rounded-xl hover:bg-slate-200 dark:hover:bg-slate-600 transition" onclick="closeModals()">Cancel</button>
                <button class="flex-1 py-3 bg-emerald-500 text-white font-bold rounded-xl hover:bg-emerald-600 shadow-lg shadow-emerald-500/30 transition" id="smConfirm">Confirm</button>
            </div>
        </div>
    </div>

    <!-- Sell Report Modal -->
    <div id="sellReportModal" class="modal-overlay fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[60] flex items-center justify-center p-4 sm:p-8 transition-all duration-300 opacity-0 pointer-events-none">
        <div class="bg-white dark:bg-slate-800 rounded-3xl w-full max-w-4xl max-h-[90vh] flex flex-col shadow-2xl transform scale-95 transition-transform duration-300" id="srModalContent">
            <div class="p-6 border-b border-slate-100 dark:border-slate-700 flex justify-between items-center bg-slate-50/50 dark:bg-slate-900/50 rounded-t-3xl shrink-0">
                <div>
                    <h3 class="text-xl font-bold text-slate-800 dark:text-white">Comprehensive Device Report</h3>
                    <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase mt-1">Request <span id="srReqId" class="text-blue-600 dark:text-blue-400"></span> &bull; <span id="srDate"></span></p>
                </div>
                <button onclick="closeSellReport()" class="w-10 h-10 bg-white dark:bg-slate-700 border border-slate-200 dark:border-slate-600 rounded-full flex items-center justify-center text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-600 transition shadow-sm"><i class="fas fa-times"></i></button>
            </div>
            <div class="p-6 overflow-y-auto flex-1 custom-scroll">
                <!-- Device & Financials -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
                    <div class="bg-slate-50 dark:bg-slate-900/50 rounded-2xl p-6 border border-slate-100 dark:border-slate-700/50">
                        <h4 class="text-xl font-bold text-slate-800 dark:text-white leading-tight mb-1"><span id="srBrand" class="font-normal text-slate-600 dark:text-slate-400"></span> <span id="srModel"></span></h4>
                        <p class="text-xs font-bold text-slate-500 dark:text-slate-400 mt-2 mb-4"><span id="srSpecs" class="bg-slate-200/50 dark:bg-slate-800 px-2 py-1 rounded text-[11px]"></span> &bull; <span id="srColor"></span></p>
                        <div class="flex gap-4">
                            <div class="w-24 h-24 bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 flex flex-col items-center justify-center shadow-sm p-2 relative cursor-pointer hover:border-blue-300 transition" onclick="viewImg(document.getElementById('srFrontImg').src)">
                                <span class="absolute top-1 left-2 text-[8px] font-bold text-slate-400 uppercase tracking-widest">Front</span>
                                <img id="srFrontImg" class="w-full h-full object-contain mt-2">
                            </div>
                            <div class="w-24 h-24 bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 flex flex-col items-center justify-center shadow-sm p-2 relative cursor-pointer hover:border-blue-300 transition" onclick="viewImg(document.getElementById('srBackImg').src)">
                                <span class="absolute top-1 left-2 text-[8px] font-bold text-slate-400 uppercase tracking-widest">Back</span>
                                <img id="srBackImg" class="w-full h-full object-contain mt-2">
                            </div>
                        </div>
                    </div>
                    <div class="bg-gradient-to-br from-slate-800 to-slate-900 rounded-2xl p-6 shadow-lg relative overflow-hidden text-white flex flex-col justify-center">
                        <div class="absolute -right-6 -top-6 w-24 h-24 bg-white/5 rounded-full blur-xl"></div>
                        <div class="flex justify-between items-start mb-2 relative z-10">
                            <div>
                                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Final Agreed Value</p>
                                <h4 class="text-3xl font-black" id="srPrice"></h4>
                                <p class="text-[10px] text-slate-400 mt-1">Initial Est: <span id="srEstPrice"></span></p>
                            </div>
                            <div class="bg-emerald-500/20 border border-emerald-500/30 px-3 py-1.5 rounded-xl text-right">
                                <p class="text-[9px] font-bold text-emerald-400 uppercase tracking-wider mb-0.5"><i class="fas fa-gift mr-1"></i>2% Bonus</p>
                                <p class="text-sm font-black text-emerald-300" id="srBonus"></p>
                            </div>
                        </div>
                        <div class="border-t border-white/10 pt-3 mt-1 relative z-10 flex justify-between items-end">
                            <p class="text-xs font-bold text-slate-300 uppercase tracking-wider">Total Final Payout</p>
                            <h4 class="text-2xl font-black text-emerald-400" id="srTotalPayout"></h4>
                        </div>
                    </div>
                </div>
                <!-- Logistics -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
                    <div>
                        <h5 class="text-sm font-bold text-slate-800 dark:text-white mb-3 flex items-center gap-2"><i class="fas fa-map-marker-alt text-blue-500"></i> Pickup Address</h5>
                        <div class="bg-white dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-xl p-4 shadow-sm space-y-3">
                            <div class="flex justify-between"><span class="text-xs text-slate-500">Address</span><span class="text-xs font-bold text-slate-800 dark:text-slate-200 text-right max-w-[60%]" id="srAddress"></span></div>
                        </div>
                    </div>
                    <div>
                        <h5 class="text-sm font-bold text-slate-800 dark:text-white mb-3 flex items-center gap-2"><i class="fas fa-truck-fast text-blue-500"></i> Logistics & Status</h5>
                        <div class="bg-white dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-xl p-4 shadow-sm space-y-3">
                            <div class="flex justify-between items-center"><span class="text-xs text-slate-500">Logistics</span><span class="text-[10px] font-bold uppercase px-2 py-1 rounded" id="srLogStatus"></span></div>
                            <div class="flex justify-between items-center"><span class="text-xs text-slate-500">Payout Status</span><span class="text-[10px] font-bold uppercase px-2 py-1 rounded" id="srPayStatus"></span></div>
                            <div class="flex justify-between"><span class="text-xs text-slate-500">Payment Method</span><span class="text-xs font-bold text-slate-800 dark:text-slate-200" id="srPayMethod"></span></div>
                            <div class="pt-2 border-t border-slate-100 dark:border-slate-700 flex justify-between items-center"><span class="text-xs text-slate-500">Assigned Agent</span><span class="text-xs font-bold text-blue-600 dark:text-blue-400" id="srAgent"></span></div>
                        </div>
                    </div>
                </div>
                <!-- Conditions -->
                <h5 class="text-sm font-bold text-slate-800 dark:text-white mb-3 flex items-center gap-2"><i class="fas fa-clipboard-check text-blue-500"></i> Condition Declaration</h5>
                <div class="bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-2xl p-6">
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-y-6 gap-x-4" id="srCondGrid"></div>
                    <div class="mt-6 pt-6 border-t border-slate-200 dark:border-slate-700">
                        <p class="text-xs font-bold text-slate-500 dark:text-slate-400 mb-2">Reason for selling</p>
                        <p class="text-sm text-slate-700 dark:text-slate-300 italic bg-white dark:bg-slate-800 p-4 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm" id="srReason"></p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Image Modal -->
    <div id="imgModal" class="fixed inset-0 z-[100] flex items-center justify-center opacity-0 pointer-events-none transition-all duration-300 p-4">
        <div class="absolute inset-0 bg-black/80 backdrop-blur-md" onclick="closeModals()"></div>
        <div class="relative z-10 max-w-4xl w-full">
            <button onclick="closeModals()" class="absolute -top-12 right-0 w-10 h-10 bg-white/10 hover:bg-white/20 text-white rounded-full flex items-center justify-center transition-colors backdrop-blur-md">
                <i class="fas fa-times"></i>
            </button>
            <img id="fullImg" src="" class="w-full h-auto max-h-[85vh] object-contain rounded-2xl shadow-2xl">
        </div>
    </div>

    <!-- Toast -->
    <div id="toast" class="fixed bottom-6 right-6 z-[100] transform translate-y-24 opacity-0 transition-all duration-400 flex items-center gap-3 px-5 py-4 rounded-2xl shadow-2xl border pointer-events-none bg-white dark:bg-slate-800">
        <i id="tIcon" class="text-xl"></i>
        <p id="tMsg" class="text-sm font-bold text-slate-800 dark:text-white"></p>
    </div>

    <script>
        // UI Logics
        const html = document.documentElement;
        document.getElementById('themeToggleBtn').onclick = () => {
            html.classList.toggle('dark');
            localStorage.setItem('theme', html.classList.contains('dark') ? 'dark' : 'light');
            setTimeout(initMaps, 100); // Re-render maps on theme change if needed
        };

        const sb = document.getElementById('adminSidebar');
        const ov = document.getElementById('sidebarOverlay');
        const mobileBtn = document.getElementById('mobileMenuBtn');
        const toggleMenu = () => {
            sb.classList.toggle('active'); ov.classList.toggle('active');
            document.body.style.overflow = sb.classList.contains('active') ? 'hidden' : '';
        };
        if(mobileBtn) mobileBtn.onclick = toggleMenu;
        if(ov) ov.onclick = toggleMenu;

        function setTab(id, btn) {
            document.querySelectorAll('.tab-pane').forEach(el => el.classList.remove('active'));
            document.querySelectorAll('.tab-btn').forEach(el => {
                el.classList.remove('active');
                el.classList.add('text-slate-500');
                el.classList.remove('text-slate-800', 'dark:text-white');
            });
            document.getElementById(id).classList.add('active');
            btn.classList.add('active');
            btn.classList.remove('text-slate-500');
            btn.classList.add('text-slate-800', 'dark:text-white');
            if(id === 'addrs') setTimeout(initMaps, 100);
        }

        // Map setup
        let mapsInitialized = false;
        function initMaps() {
            if(!window.google || !document.getElementById('addrs').classList.contains('active')) return;
            const darkStyle = [
                {elementType: 'geometry', stylers: [{color: '#242f3e'}]},
                {elementType: 'labels.text.stroke', stylers: [{color: '#242f3e'}]},
                {elementType: 'labels.text.fill', stylers: [{color: '#746855'}]},
                {featureType: 'administrative.locality', elementType: 'labels.text.fill', stylers: [{color: '#d59563'}]},
                {featureType: 'road', elementType: 'geometry', stylers: [{color: '#38414e'}]},
                {featureType: 'road', elementType: 'geometry.stroke', stylers: [{color: '#212a37'}]},
                {featureType: 'road', elementType: 'labels.text.fill', stylers: [{color: '#9ca5b3'}]},
                {featureType: 'water', elementType: 'geometry', stylers: [{color: '#17263c'}]}
            ];
            
            const isDark = document.documentElement.classList.contains('dark');

            document.querySelectorAll('.addr-map').forEach(div => {
                const lat = parseFloat(div.dataset.lat);
                const lng = parseFloat(div.dataset.lng);
                if (!isNaN(lat) && !isNaN(lng)) {
                    const center = { lat: lat, lng: lng };
                    const map = new google.maps.Map(div, { 
                        center: center, 
                        zoom: 15, 
                        disableDefaultUI: true,
                        styles: isDark ? darkStyle : []
                    });
                    new google.maps.Marker({ position: center, map: map, animation: google.maps.Animation.DROP });
                }
            });
        }

        function filterItems(type, term) {
            term = term.toLowerCase();
            const container = document.querySelector(`#${type} .list-container`);
            container.querySelectorAll('.search-item').forEach(item => {
                const searchData = item.dataset.search || '';
                item.style.display = searchData.includes(term) ? 'block' : 'none';
            });
        }

        function showToast(msg, ok) {
            const t = document.getElementById('toast');
            document.getElementById('tMsg').innerText = msg;
            const i = document.getElementById('tIcon');
            i.className = ok ? 'fas fa-check-circle text-emerald-500' : 'fas fa-exclamation-circle text-rose-500';
            t.className = `fixed bottom-6 right-6 z-[100] flex items-center gap-3 px-5 py-4 rounded-2xl shadow-2xl border bg-white dark:bg-slate-800 ${ok ? 'border-emerald-200 dark:border-emerald-900/50' : 'border-rose-200 dark:border-rose-900/50'} transition-all duration-400 transform translate-y-0 opacity-100`;
            setTimeout(() => t.className = t.className.replace('translate-y-0 opacity-100', 'translate-y-24 opacity-0 pointer-events-none'), 3000);
        }

        function viewImg(src) {
            if(!src) return;
            document.getElementById('fullImg').src = src;
            const m = document.getElementById('imgModal');
            m.classList.remove('opacity-0', 'pointer-events-none');
        }

        function closeModals() { 
            document.querySelectorAll('.modal-overlay').forEach(el => {
                el.classList.add('opacity-0', 'pointer-events-none');
                const content = el.querySelector('div[id$="ModalContent"]');
                if(content) {
                    content.classList.remove('scale-100');
                    content.classList.add('scale-95');
                }
            });
            document.getElementById('imgModal').classList.add('opacity-0', 'pointer-events-none');
            // Also reset sell report modal
            const srm = document.getElementById('srModalContent');
            if(srm) { srm.classList.remove('scale-100'); srm.classList.add('scale-95'); }
        }
        
        function openModal(id) {
            const el = document.getElementById(id);
            el.classList.remove('opacity-0', 'pointer-events-none');
            const content = el.querySelector('div[id$="ModalContent"]');
            if(content) {
                setTimeout(() => {
                    content.classList.remove('scale-95');
                    content.classList.add('scale-100');
                }, 10);
            }
        }

        let delId;
        function confirmDeleteUser(id) { delId = id; openModal('deleteUserModal'); }
        document.getElementById('confirmDeleteUserBtn').onclick = () => {
            $.post('admin_users.php', {action:'delete_user', user_id:delId}, res => {
                closeModals();
                showToast(res.message || res.error, res.success);
                if(res.success) setTimeout(() => window.location.href='admin_users.php', 1500);
            }, 'json');
        };

        let sId, sAct, minP, maxP;
        function modalSell(act, id, min=0, max=0) {
            sId = id; sAct = act + '_sell'; minP = min; maxP = max;
            const tit = document.getElementById('smTitle');
            const desc = document.getElementById('smDesc');
            const grp = document.getElementById('smPriceGroup');
            const inp = document.getElementById('smPrice');
            const btn = document.getElementById('smConfirm');
            const icon = document.getElementById('smIcon');
            
            inp.value = '';
            document.getElementById('smError').classList.add('hidden');
            
            if(act === 'approve') {
                tit.innerText = 'Approve Request';
                desc.innerText = `Enter price between ₹${min} - ₹${max}`;
                grp.classList.remove('hidden');
                const rowInp = document.getElementById('p_'+id);
                if(rowInp && rowInp.value) inp.value = rowInp.value;
                
                btn.className = "flex-1 py-3 bg-emerald-500 text-white font-bold rounded-xl hover:bg-emerald-600 shadow-lg shadow-emerald-500/30 transition";
                icon.className = "w-16 h-16 rounded-full bg-emerald-100 dark:bg-emerald-900/30 text-emerald-500 flex items-center justify-center text-2xl mx-auto mb-4";
                icon.innerHTML = '<i class="fas fa-check"></i>';
            } else if (act === 'update') {
                tit.innerText = 'Update Price';
                sAct = 'update_sell_price';
                desc.innerText = `New price range: ₹${min} - ₹${max}`;
                grp.classList.remove('hidden');
                
                btn.className = "flex-1 py-3 bg-blue-500 text-white font-bold rounded-xl hover:bg-blue-600 shadow-lg shadow-blue-500/30 transition";
                icon.className = "w-16 h-16 rounded-full bg-blue-100 dark:bg-blue-900/30 text-blue-500 flex items-center justify-center text-2xl mx-auto mb-4";
                icon.innerHTML = '<i class="fas fa-pen"></i>';
            } else {
                tit.innerText = 'Reject Request';
                desc.innerText = 'Are you sure? This action cannot be undone.';
                grp.classList.add('hidden');
                
                btn.className = "flex-1 py-3 bg-rose-500 text-white font-bold rounded-xl hover:bg-rose-600 shadow-lg shadow-rose-500/30 transition";
                icon.className = "w-16 h-16 rounded-full bg-rose-100 dark:bg-rose-900/30 text-rose-500 flex items-center justify-center text-2xl mx-auto mb-4";
                icon.innerHTML = '<i class="fas fa-times"></i>';
            }
            openModal('sellModal');
        }

        document.getElementById('smConfirm').onclick = () => {
            let data = { action: sAct, request_id: sId };
            if (sAct !== 'reject_sell') {
                let p = parseFloat(document.getElementById('smPrice').value);
                if(!p || p <= 0 || p < minP || p > maxP) {
                    document.getElementById('smError').classList.remove('hidden');
                    return;
                }
                if(sAct === 'approve_sell') data.best_price = p; else data.new_price = p;
            }
            $.post('admin_users.php', data, res => {
                closeModals();
                showToast(res.message || res.error, res.success);
                if(res.success) setTimeout(() => location.reload(), 1500);
            }, 'json');
        };

        let oId, oStat;
        function modalOrder(id, stat) {
            oId = id; oStat = stat;
            document.getElementById('omText').innerHTML = `Change Order <strong>#${id}</strong> status to <strong class="text-blue-500">${stat}</strong>?`;
            openModal('orderModal');
        }
        document.getElementById('omConfirm').onclick = () => {
            $.post('admin_users.php', {action:'update_order_status', order_id:oId, status:oStat}, res => {
                closeModals();
                showToast(res.message, res.success);
                if(res.success) setTimeout(() => location.reload(), 1500);
            }, 'json');
        };

        // Sell Report Modal
        function viewSellReport(d) {
            document.getElementById('srReqId').innerText = '#' + d.request_id;
            document.getElementById('srDate').innerText = d.created_at ? new Date(d.created_at).toLocaleDateString('en-IN', {year:'numeric', month:'short', day:'numeric'}) : 'N/A';
            document.getElementById('srBrand').innerText = d.brand_name + ' ' + d.series_name;
            document.getElementById('srModel').innerText = d.model_name;
            document.getElementById('srSpecs').innerText = d.ram + 'GB / ' + d.rom + 'GB';
            document.getElementById('srColor').innerText = d.color_name;
            document.getElementById('srFrontImg').src = d.front_src || '';
            document.getElementById('srBackImg').src = d.back_src || '';

            const fp = Number(d.final_agreed_price) || 0;
            const bonus = Math.round(fp * 0.02);
            document.getElementById('srPrice').innerText = '₹' + fp.toLocaleString();
            document.getElementById('srEstPrice').innerText = '₹' + Number(d.best_price).toLocaleString();
            document.getElementById('srBonus').innerText = '+ ₹' + bonus.toLocaleString();
            document.getElementById('srTotalPayout').innerText = '₹' + (fp + bonus).toLocaleString();

            document.getElementById('srAddress').innerText = [d.sr_add1, d.sr_area, d.sr_pincode].filter(Boolean).join(', ') || 'N/A';

            const ls = d.logistics_status || 'Pending';
            const lc = ls === 'Pending' ? 'bg-amber-100 text-amber-700' : (ls === 'Picked Up' ? 'bg-emerald-100 text-emerald-700' : 'bg-blue-100 text-blue-700');
            const lEl = document.getElementById('srLogStatus');
            lEl.innerText = ls; lEl.className = 'text-[10px] font-bold uppercase px-2 py-1 rounded ' + lc;

            const ps = d.payout_status || 'Pending';
            const pc = ps === 'Paid' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700';
            const pEl = document.getElementById('srPayStatus');
            pEl.innerText = ps; pEl.className = 'text-[10px] font-bold uppercase px-2 py-1 rounded ' + pc;

            document.getElementById('srPayMethod').innerText = d.payment_method || '-';
            document.getElementById('srAgent').innerText = d.emp_name || 'Unassigned';

            const cGrid = document.getElementById('srCondGrid');
            const conds = [
                {label:'Device', val:d.device_condition, icon:'mobile-screen'},
                {label:'Screen', val:d.screen_condition, icon:'border-none'},
                {label:'Body', val:d.body_condition, icon:'shield'},
                {label:'Battery Health', val:d.battery_life, icon:'battery-full'},
                {label:'Battery Issue', val:d.battery_condition, icon:'bolt'},
                {label:'Camera', val:d.camera_condition, icon:'camera'},
                {label:'Speakers', val:d.speaker_condition, icon:'volume-high'},
                {label:'Buttons', val:d.button_condition, icon:'toggle-on'},
                {label:'Box/Charger', val:d.has_charger_box == 1 ? 'Yes' : 'No', icon:'box-open'}
            ];
            cGrid.innerHTML = '';
            conds.forEach(c => {
                let v = (c.val || '').toLowerCase();
                let col = 'text-slate-800 dark:text-slate-200';
                if(v.includes('good')||v.includes('intact')||v.includes('working')||v.includes('no scratch')||v.includes('above')||v.includes('yes')) col='text-emerald-600 dark:text-emerald-400';
                else if(v.includes('fair')||v.includes('minor')||v.includes('some')||v.includes('50-80')) col='text-amber-600 dark:text-amber-400';
                else if(v) col='text-red-600 dark:text-red-400';
                cGrid.innerHTML += `<div><p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1 flex items-center gap-1.5"><i class="fas fa-${c.icon}"></i> ${c.label}</p><p class="text-sm font-bold ${col}">${c.val || 'N/A'}</p></div>`;
            });

            document.getElementById('srReason').innerText = d.reason_for_selling || 'No reason provided.';

            const modal = document.getElementById('sellReportModal');
            modal.classList.remove('opacity-0', 'pointer-events-none');
            setTimeout(() => { document.getElementById('srModalContent').classList.remove('scale-95'); document.getElementById('srModalContent').classList.add('scale-100'); }, 10);
        }

        function closeSellReport() {
            document.getElementById('srModalContent').classList.remove('scale-100');
            document.getElementById('srModalContent').classList.add('scale-95');
            setTimeout(() => { document.getElementById('sellReportModal').classList.add('opacity-0', 'pointer-events-none'); }, 200);
        }
    </script>
</body>
</html>