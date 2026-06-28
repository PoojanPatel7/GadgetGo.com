<?php
// Start session and output buffering
session_start();
ob_start();

// 1. --- AUTHENTICATION & CONFIG ---
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

require_once 'db.php';
if (isset($conn) && $conn instanceof mysqli) {
    $conn->set_charset("utf8mb4");
}

// Ensure columns exist (legacy fix from original file)
function columnExists($conn, $table, $column) {
    $result = $conn->query("SELECT COUNT(*) as 'exists' 
                           FROM information_schema.columns 
                           WHERE table_schema = DATABASE() 
                           AND table_name = '$table' 
                           AND column_name = '$column'");
    if ($result && $result->fetch_assoc()['exists'] > 0) return true;
    return false;
}
if (!columnExists($conn, 'orders', 'coupon_type')) $conn->query("ALTER TABLE orders ADD COLUMN coupon_type VARCHAR(20) NULL");
if (!columnExists($conn, 'orders', 'coupon_id')) $conn->query("ALTER TABLE orders ADD COLUMN coupon_id INT(11) NULL");

// 2. --- AJAX API HANDLERS ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['order_id']) && isset($_POST['status'])) {
    ob_end_clean();
    header('Content-Type: application/json; charset=UTF-8');
    try {
        $order_id = intval($_POST['order_id']);
        $status = $_POST['status'];
        $valid_statuses = ['Pending', 'Processing', 'Shipped', 'Delivered', 'Cancelled'];
        if (!in_array($status, $valid_statuses)) throw new Exception("Invalid status value.");

        $stmt = $conn->prepare("UPDATE orders SET status = ? WHERE order_id = ?");
        $stmt->bind_param("si", $status, $order_id);
        $stmt->execute();
        
        if ($stmt->affected_rows > 0) {
            echo json_encode(['status' => 'success', 'message' => 'Order status updated to ' . $status]);
        } else {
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
$orders = [];
$where_clause = "";
$params = [];
$types = "";

if (isset($_GET['user_id']) && is_numeric($_GET['user_id'])) {
    $where_clause = "WHERE o.user_id = ?";
    $params[] = intval($_GET['user_id']);
    $types = "i";
}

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
    $where_clause
    ORDER BY o.order_date DESC, o.order_id, oi.order_item_id
";

try {
    $stmt = $conn->prepare($sql);
    if (!$stmt) throw new Exception("Query preparation failed: " . $conn->error);
    
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    
    if (!$stmt->execute()) throw new Exception("Query execution failed: " . $stmt->error);
    
    $result = $stmt->get_result();
    $raw_results = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($raw_results as $row) {
        $order_id = $row['order_id'];
        if (!isset($orders[$order_id])) {
            $coupon_code = 'None';
            $discount_amount = $row['discount_amount'] ?? 0.00;
            if ($row['coupon_id'] && $row['coupon_code']) {
                $coupon_code = $row['coupon_code'];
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
                    'phone' => $row['address_phone']
                ],
                'payment' => [
                    'payment_id' => $row['payment_id'],
                    'status' => $row['payment_status']
                ],
                'coupon' => [
                    'coupon_code' => $coupon_code,
                    'discount_amount' => $discount_amount
                ],
                'total_amount' => $row['total_amount'],
                'subtotal_amount' => $row['subtotal_amount'] ?? 0.00,
                'order_date' => $row['order_date'],
                'status' => $row['status'],
                'items' => []
            ];
        }
        $orders[$order_id]['items'][] = [
            'brand' => $row['brand'],
            'model_name' => $row['model_name'],
            'color' => $row['color'],
            'ram' => $row['ram'],
            'storage' => $row['storage'],
            'quantity' => $row['quantity'],
            'unit_price' => $row['unit_price'],
            'total_price' => $row['total_price'],
            'image_data' => $row['image_data'] ? base64_encode($row['image_data']) : ''
        ];
    }
} catch (Exception $e) {
    die("Query failed: " . $e->getMessage());
}
$conn->close();

$active_page = 'admin_orders';
$admin_name = $_SESSION['admin_name'] ?? 'Admin';

$orders_json = json_encode(array_values($orders));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Orders | GadgetGo Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: {
                        apple: { 50: '#f5f5f7', 100: '#e8e8ed', 800: '#1d1d1f', 900: '#000000', blue: '#0071e3', blue_light: '#e8f0fe' }
                    }
                }
            }
        }
    </script>
    <style>
        body { background-color: #f5f5f7; color: #1d1d1f; -webkit-font-smoothing: antialiased; }
        .glass-panel { background: rgba(255, 255, 255, 0.75); backdrop-filter: saturate(200%) blur(24px); -webkit-backdrop-filter: saturate(200%) blur(24px); border: 1px solid rgba(0, 0, 0, 0.08); box-shadow: 0 10px 40px rgba(0,0,0,0.08); }
        .glass-card { background: #ffffff; border-radius: 20px; border: 1px solid rgba(0,0,0,0.05); box-shadow: 0 4px 20px rgba(0,0,0,0.04); transition: transform 0.3s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.3s ease; }
        .glass-card:hover { transform: translateY(-4px); box-shadow: 0 12px 30px rgba(0,0,0,0.08); border-color: rgba(0,113,227,0.1); }
        
        .animate-fade-in { animation: fadeIn 0.4s cubic-bezier(0.16, 1, 0.3, 1) forwards; opacity: 0; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        
        .view-toggle { display: flex; background: #e8e8ed; border-radius: 99px; padding: 4px; box-shadow: inset 0 2px 4px rgba(0,0,0,0.05); }
        .view-btn { padding: 6px 16px; border-radius: 99px; font-size: 0.85rem; font-weight: 600; color: #86868b; transition: all 0.3s ease; cursor: pointer; }
        .view-btn.active { background: #ffffff; color: #1d1d1f; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }

        .status-badge { padding: 4px 12px; border-radius: 99px; font-size: 0.75rem; font-weight: 700; display: inline-block; }
        .status-pending { background: #fff3cd; color: #856404; }
        .status-processing { background: #cce5ff; color: #004085; }
        .status-shipped { background: #d4edda; color: #155724; }
        .status-delivered { background: #d1e7dd; color: #0f5132; }
        .status-cancelled { background: #f8d7da; color: #721c24; }
        
        /* Modal Transitions */
        .modal-overlay { opacity: 0; visibility: hidden; transition: all 0.3s ease; }
        .modal-overlay.active { opacity: 1; visibility: visible; }
        .modal-content { transform: translateY(100%) scale(0.95); transition: transform 0.4s cubic-bezier(0.16, 1, 0.3, 1), opacity 0.4s ease; opacity: 0; }
        .modal-overlay.active .modal-content { transform: translateY(0) scale(1); opacity: 1; }
        
        /* Confirm Modal Transitions */
        #confirmModal .modal-content { transform: scale(0.9); }
        #confirmModal.active .modal-content { transform: scale(1); }

        /* Custom Table Styling */
        .apple-table th { letter-spacing: 0.05em; border-bottom: 1px solid rgba(0,0,0,0.06); }
        .apple-table tr:last-child td { border-bottom: none; }
        
        /* Pagination */
        .page-btn { width: 36px; height: 36px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: 0.85rem; color: #86868b; transition: all 0.2s ease; cursor: pointer; border: 1px solid transparent; }
        .page-btn:hover:not(:disabled) { background: #e8e8ed; color: #1d1d1f; }
        .page-btn.active { background: #0071e3; color: #ffffff; box-shadow: 0 4px 12px rgba(0,113,227,0.3); border-color: #0071e3; }
        .page-btn:disabled { opacity: 0.4; cursor: not-allowed; }
    </style>
</head>
<body class="flex min-h-screen relative">

    <!-- Sidebar -->
    <?php include 'admin_sidebar.php'; ?>

    <!-- Main Content -->
    <div class="flex-1 ml-0 lg:ml-[280px] p-6 lg:p-10 w-full overflow-x-hidden transition-all duration-300">
        
        <!-- Header -->
        <header class="flex flex-col md:flex-row justify-between items-start md:items-center mb-8 animate-fade-in gap-4 relative z-[150]">
            <button onclick="window.toggleAdminSidebar && window.toggleAdminSidebar()" class="lg:hidden absolute top-0 right-0 bg-white w-10 h-10 rounded-full flex items-center justify-center text-slate-500 hover:text-apple-blue shadow-sm border border-slate-100">
                <i class="fas fa-bars"></i>
            </button>
            
            <div>
                <h1 class="text-3xl font-bold tracking-tight text-apple-900 mb-1">Orders</h1>
                <p class="text-slate-500 font-medium text-sm">Manage and track customer purchases.</p>
            </div>
            
            <div class="flex flex-col sm:flex-row gap-4 items-center w-full md:w-auto mt-4 md:mt-0 relative">
                <!-- Search with Autocomplete -->
                <div class="relative w-full sm:w-64" id="searchContainer">
                    <i class="fas fa-search absolute left-4 top-1/2 transform -translate-y-1/2 text-slate-400"></i>
                    <input type="text" id="searchInput" placeholder="Search orders..." class="w-full bg-white border border-slate-200 text-sm rounded-full pl-10 pr-4 py-2.5 focus:outline-none focus:ring-2 focus:ring-apple-blue focus:border-transparent shadow-sm transition-all" autocomplete="off">
                    
                    <!-- Autocomplete Dropdown -->
                    <div id="searchSuggestions" class="absolute left-0 top-full mt-2 w-full bg-white/95 backdrop-blur-xl border border-slate-100 rounded-2xl shadow-xl overflow-hidden z-[100] opacity-0 invisible transform -translate-y-2 transition-all duration-200 max-h-[300px] overflow-y-auto">
                        <!-- Suggestions injected here -->
                    </div>
                </div>
                
                <!-- Custom Status Dropdown -->
                <div class="relative w-full sm:w-auto" id="customStatusDropdown">
                    <button id="statusDropdownBtn" class="w-full flex items-center justify-between gap-3 bg-white border border-slate-200 text-sm font-semibold rounded-full pl-5 pr-4 py-2.5 focus:outline-none focus:ring-2 focus:ring-apple-blue shadow-sm hover:shadow-md transition-all text-slate-700 min-w-[160px]">
                        <span id="statusDropdownText">All Statuses</span>
                        <i class="fas fa-chevron-down text-xs text-slate-400"></i>
                    </button>
                    <!-- Dropdown Menu -->
                    <div id="statusDropdownMenu" class="absolute right-0 top-full mt-2 w-full min-w-[160px] bg-white/90 backdrop-blur-xl border border-slate-100 rounded-2xl shadow-xl overflow-hidden z-50 opacity-0 invisible transform -translate-y-2 transition-all duration-200">
                        <div class="p-2 flex flex-col gap-1">
                            <button class="status-option w-full text-left px-4 py-2 text-sm font-medium text-slate-700 hover:bg-apple-blue hover:text-white rounded-xl transition-colors" data-value="all">All Statuses</button>
                            <button class="status-option w-full text-left px-4 py-2 text-sm font-medium text-slate-700 hover:bg-apple-blue hover:text-white rounded-xl transition-colors" data-value="pending">Pending</button>
                            <button class="status-option w-full text-left px-4 py-2 text-sm font-medium text-slate-700 hover:bg-apple-blue hover:text-white rounded-xl transition-colors" data-value="processing">Processing</button>
                            <button class="status-option w-full text-left px-4 py-2 text-sm font-medium text-slate-700 hover:bg-apple-blue hover:text-white rounded-xl transition-colors" data-value="shipped">Shipped</button>
                            <button class="status-option w-full text-left px-4 py-2 text-sm font-medium text-slate-700 hover:bg-apple-blue hover:text-white rounded-xl transition-colors" data-value="delivered">Delivered</button>
                            <button class="status-option w-full text-left px-4 py-2 text-sm font-medium text-slate-700 hover:bg-apple-blue hover:text-white rounded-xl transition-colors" data-value="cancelled">Cancelled</button>
                        </div>
                    </div>
                </div>

                <!-- View Toggle -->
                <div class="view-toggle">
                    <div class="view-btn" id="btnGrid" onclick="setView('grid')"><i class="fas fa-th-large mr-1"></i> Grid</div>
                    <div class="view-btn active" id="btnTable" onclick="setView('table')"><i class="fas fa-list mr-1"></i> Table</div>
                </div>
            </div>
        </header>

        <!-- Dynamic Content Container -->
        <div id="ordersContainer" class="animate-fade-in" style="animation-delay: 0.1s;"></div>
        
        <!-- Pagination Controls -->
        <div id="paginationControls" class="mt-6 flex justify-center items-center gap-2 animate-fade-in" style="animation-delay: 0.2s;">
            <!-- Injected dynamically -->
        </div>
        
    </div>

    <!-- Full View Order Modal -->
    <div id="orderModal" class="modal-overlay fixed inset-0 z-[1000] flex items-end sm:items-center justify-center p-0 sm:p-6 bg-black/40 backdrop-blur-sm">
        <div class="modal-content w-full max-w-4xl max-h-[90vh] bg-white rounded-t-3xl sm:rounded-3xl shadow-2xl flex flex-col overflow-hidden relative border border-slate-100">
            <!-- Modal Header -->
            <div class="flex justify-between items-center p-6 border-b border-slate-100 bg-slate-50/50">
                <div>
                    <h2 class="text-2xl font-bold text-apple-900" id="modalOrderId">Order #---</h2>
                    <p class="text-sm font-medium text-slate-500 mt-1" id="modalOrderDate">---</p>
                </div>
                <div class="flex items-center gap-4">
                    <span id="modalOrderStatus" class="status-badge">---</span>
                    <button onclick="closeModal()" class="w-8 h-8 rounded-full bg-slate-200 text-slate-600 flex items-center justify-center hover:bg-slate-300 transition-colors">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>
            
            <!-- Modal Body (Scrollable) -->
            <div class="p-6 overflow-y-auto flex-1 bg-white">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <!-- Left Column: Items -->
                    <div class="lg:col-span-2">
                        <h3 class="text-lg font-bold text-apple-900 mb-4 border-b pb-2">Order Items</h3>
                        <div class="flex flex-col gap-4" id="modalItemsList">
                            <!-- Items injected here -->
                        </div>
                    </div>
                    
                    <!-- Right Column: Details -->
                    <div class="flex flex-col gap-6">
                        <!-- Customer -->
                        <div class="glass-panel p-5 rounded-2xl shadow-none">
                            <h4 class="text-sm font-bold text-slate-400 uppercase tracking-wider mb-3">Customer</h4>
                            <p class="font-bold text-apple-900 mb-1" id="modalCustName">---</p>
                            <p class="text-sm text-slate-600 mb-1"><i class="fas fa-envelope w-5 text-slate-400"></i> <span id="modalCustEmail">---</span></p>
                            <p class="text-sm text-slate-600"><i class="fas fa-phone w-5 text-slate-400"></i> <span id="modalCustPhone">---</span></p>
                        </div>
                        
                        <!-- Shipping -->
                        <div class="glass-panel p-5 rounded-2xl shadow-none">
                            <h4 class="text-sm font-bold text-slate-400 uppercase tracking-wider mb-3">Shipping</h4>
                            <p class="text-sm text-slate-700 leading-relaxed" id="modalShipping">---</p>
                        </div>
                        
                        <!-- Coupon Display -->
                        <div id="modalCouponContainer" class="hidden relative overflow-hidden bg-indigo-50 border border-indigo-100 p-4 rounded-2xl">
                            <div class="absolute -right-4 -top-4 text-indigo-100 opacity-50"><i class="fas fa-tag text-6xl"></i></div>
                            <h4 class="text-xs font-bold text-indigo-400 uppercase tracking-wider mb-1 relative z-10">Promo Applied</h4>
                            <p class="font-black text-indigo-700 text-lg relative z-10 font-mono tracking-widest" id="modalCouponCode">---</p>
                        </div>

                        <!-- Summary -->
                        <div class="glass-panel p-5 rounded-2xl bg-slate-50 border-none shadow-none">
                            <h4 class="text-sm font-bold text-slate-400 uppercase tracking-wider mb-3">Summary</h4>
                            <div class="flex justify-between text-sm mb-2 text-slate-600">
                                <span>Subtotal</span>
                                <span class="font-bold">₹<span id="modalSubtotal">0</span></span>
                            </div>
                            <div class="flex justify-between text-sm mb-3 text-emerald-600" id="modalDiscountRow">
                                <span>Discount</span>
                                <span class="font-bold">-₹<span id="modalDiscount">0</span></span>
                            </div>
                            <div class="flex justify-between text-lg mb-4 text-apple-900 font-bold border-t pt-3 border-slate-200">
                                <span>Total</span>
                                <span>₹<span id="modalTotal">0</span></span>
                            </div>
                            <div class="text-xs text-slate-500 font-medium text-center bg-white py-2 rounded-lg border border-slate-100">
                                <i class="fas fa-credit-card mr-1 text-slate-400"></i> Payment: <span id="modalPaymentStatus" class="font-bold uppercase">---</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Modal Footer (Actions) -->
            <div class="p-6 bg-slate-50 border-t border-slate-100 flex flex-wrap gap-3 justify-end" id="modalActions">
                <!-- Actions injected based on status -->
            </div>
        </div>
    </div>

    <!-- Custom Confirmation Modal -->
    <div id="confirmModal" class="modal-overlay fixed inset-0 z-[3000] flex items-center justify-center p-4 bg-black/40 backdrop-blur-md">
        <div class="modal-content w-full max-w-sm bg-white rounded-3xl shadow-2xl p-6 text-center border border-slate-100">
            <div id="confirmIcon" class="w-16 h-16 rounded-full mx-auto mb-4 flex items-center justify-center text-2xl">
                <!-- Icon injected -->
            </div>
            <h3 class="text-xl font-bold text-apple-900 mb-2" id="confirmTitle">Confirm Action</h3>
            <p class="text-sm text-slate-500 mb-8 leading-relaxed" id="confirmMessage">Are you sure?</p>
            
            <div class="flex flex-col gap-3">
                <button id="confirmBtnAction" class="w-full py-3 rounded-xl font-bold text-white shadow-md transition-all active:scale-95">Confirm</button>
                <button onclick="closeConfirmModal()" class="w-full py-3 rounded-xl font-bold text-slate-500 hover:bg-slate-100 transition-colors">Cancel</button>
            </div>
        </div>
    </div>

    <!-- JS Logic -->
    <script>
        const rawOrders = <?php echo $orders_json; ?>;
        let currentView = 'table';
        let currentSearch = '';
        let currentStatus = 'all';
        
        // Pagination state
        let currentPage = 1;
        const itemsPerPage = 20;

        // --- Custom Dropdown Logic ---
        const dropdownBtn = document.getElementById('statusDropdownBtn');
        const dropdownMenu = document.getElementById('statusDropdownMenu');
        const dropdownText = document.getElementById('statusDropdownText');
        
        dropdownBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            dropdownMenu.classList.toggle('opacity-0');
            dropdownMenu.classList.toggle('invisible');
            dropdownMenu.classList.toggle('-translate-y-2');
        });
        
        document.addEventListener('click', () => {
            dropdownMenu.classList.add('opacity-0', 'invisible', '-translate-y-2');
        });

        document.querySelectorAll('.status-option').forEach(opt => {
            opt.addEventListener('click', (e) => {
                currentStatus = e.target.getAttribute('data-value');
                dropdownText.innerText = e.target.innerText;
                currentPage = 1; // Reset to page 1 on filter
                render();
            });
        });

        // --- Search Suggestions Logic ---
        const searchInput = document.getElementById('searchInput');
        const suggestionsBox = document.getElementById('searchSuggestions');
        
        searchInput.addEventListener('input', (e) => {
            currentSearch = e.target.value;
            currentPage = 1; // Reset page
            
            // Show suggestions
            if (currentSearch.length > 1) {
                let sMatches = rawOrders.filter(o => {
                    const s = currentSearch.toLowerCase();
                    return o.order_id.toString().includes(s) || 
                           o.user.name.toLowerCase().includes(s) || 
                           (o.coupon.coupon_code && o.coupon.coupon_code.toLowerCase().includes(s));
                }).slice(0, 5); // top 5
                
                if (sMatches.length > 0) {
                    let sHtml = '<div class="p-2 flex flex-col gap-1">';
                    sMatches.forEach(m => {
                        sHtml += `
                            <div class="px-4 py-2 hover:bg-slate-50 cursor-pointer rounded-xl transition-colors flex justify-between items-center" onclick="openModal(${m.order_id}); searchSuggestions.classList.add('opacity-0', 'invisible')">
                                <div>
                                    <p class="text-sm font-bold text-apple-900">${m.user.name}</p>
                                    <p class="text-xs text-slate-500">Order #${m.order_id} &bull; ${new Date(m.order_date).toLocaleDateString()}</p>
                                </div>
                                <span class="text-[10px] font-bold px-2 py-1 bg-slate-100 rounded text-slate-500 uppercase">Match</span>
                            </div>
                        `;
                    });
                    sHtml += '</div>';
                    suggestionsBox.innerHTML = sHtml;
                    suggestionsBox.classList.remove('opacity-0', 'invisible', '-translate-y-2');
                } else {
                    suggestionsBox.classList.add('opacity-0', 'invisible', '-translate-y-2');
                }
            } else {
                suggestionsBox.classList.add('opacity-0', 'invisible', '-translate-y-2');
            }
            
            render();
        });

        document.addEventListener('click', (e) => {
            if(!document.getElementById('searchContainer').contains(e.target)) {
                suggestionsBox.classList.add('opacity-0', 'invisible', '-translate-y-2');
            }
        });

        // --- Render Functions (Pagination & Clean Table) ---
        function render() {
            const container = document.getElementById('ordersContainer');
            const paginationBox = document.getElementById('paginationControls');
            
            // 1. Filter Data
            let filtered = rawOrders.filter(o => {
                const searchStr = currentSearch.toLowerCase();
                const itemsMatch = o.items.some(i => 
                    i.brand.toLowerCase().includes(searchStr) || 
                    i.model_name.toLowerCase().includes(searchStr) ||
                    i.color.toLowerCase().includes(searchStr)
                );
                
                const matchSearch = 
                    o.order_id.toString().includes(searchStr) ||
                    o.user.name.toLowerCase().includes(searchStr) ||
                    o.user.email.toLowerCase().includes(searchStr) ||
                    o.user.phone.toLowerCase().includes(searchStr) ||
                    new Date(o.order_date).toLocaleDateString().includes(searchStr) ||
                    (o.coupon.coupon_code && o.coupon.coupon_code.toLowerCase().includes(searchStr)) ||
                    itemsMatch;
                
                const matchStatus = currentStatus === 'all' || o.status.toLowerCase() === currentStatus.toLowerCase();
                return matchSearch && matchStatus;
            });

            if (filtered.length === 0) {
                container.innerHTML = `
                    <div class="py-20 flex flex-col items-center justify-center glass-panel rounded-3xl">
                        <i class="fas fa-box-open text-4xl text-slate-300 mb-4"></i>
                        <h3 class="text-xl font-bold text-slate-600">No Orders Found</h3>
                        <p class="text-slate-400 mt-2">Try adjusting your filters or search term.</p>
                    </div>`;
                paginationBox.innerHTML = '';
                return;
            }

            // 2. Pagination Slice
            const totalPages = Math.ceil(filtered.length / itemsPerPage);
            if (currentPage > totalPages) currentPage = totalPages;
            
            const startIdx = (currentPage - 1) * itemsPerPage;
            const paginatedData = filtered.slice(startIdx, startIdx + itemsPerPage);

            // 3. Render Views
            if (currentView === 'grid') {
                let html = '<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-6">';
                paginatedData.forEach(o => {
                    const statusClass = 'status-' + o.status.toLowerCase();
                    html += `
                        <div class="glass-card p-6 cursor-pointer flex flex-col relative" onclick="openModal(${o.order_id})">
                            <div class="flex justify-between items-start mb-4">
                                <div>
                                    <h3 class="text-lg font-bold text-apple-900">Order #${o.order_id}</h3>
                                    <p class="text-xs font-medium text-slate-500 mt-1">${new Date(o.order_date).toLocaleDateString('en-US', {month:'short', day:'numeric', year:'numeric'})}</p>
                                </div>
                                <span class="status-badge ${statusClass}">${o.status}</span>
                            </div>
                            
                            <div class="flex items-center gap-3 mb-4 p-3 bg-slate-50 rounded-xl border border-slate-100">
                                <div class="w-10 h-10 rounded-full bg-slate-200 flex items-center justify-center text-slate-600 font-bold uppercase shrink-0">
                                    ${o.user.name.charAt(0)}
                                </div>
                                <div class="truncate">
                                    <p class="text-sm font-bold text-slate-800 truncate">${o.user.name}</p>
                                    <p class="text-xs text-slate-500">${o.items.length} item(s)</p>
                                </div>
                            </div>

                            <div class="mt-auto flex justify-between items-end border-t border-slate-100 pt-4">
                                <span class="text-xs font-bold text-apple-blue uppercase tracking-wider hover:underline">View Details <i class="fas fa-arrow-right ml-1"></i></span>
                                <span class="text-xl font-black text-apple-900">₹${Number(o.total_amount).toLocaleString()}</span>
                            </div>
                        </div>
                    `;
                });
                html += '</div>';
                container.innerHTML = html;
            } else {
                // Table View - Cleaned up and spacious
                let html = `
                <div class="glass-panel rounded-3xl overflow-hidden shadow-sm border border-slate-200/50">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse apple-table whitespace-nowrap">
                            <thead>
                                <tr class="bg-slate-50/80 text-[10px] font-bold text-slate-500 uppercase tracking-wider border-b border-slate-200">
                                    <th class="p-4 pl-6 min-w-[120px]">Order ID</th>
                                    <th class="p-4 min-w-[200px]">Customer</th>
                                    <th class="p-4 min-w-[120px]">Subtotal</th>
                                    <th class="p-4 min-w-[120px]">Discount</th>
                                    <th class="p-4 min-w-[140px]">Total Paid</th>
                                    <th class="p-4 min-w-[130px]">Payment</th>
                                    <th class="p-4 text-right pr-6 min-w-[140px]">Fulfillment</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100/50 bg-white/70">`;
                
                paginatedData.forEach(o => {
                    const statusClass = 'status-' + o.status.toLowerCase();
                    const discountText = Number(o.coupon.discount_amount) > 0 ? `-₹${Number(o.coupon.discount_amount).toLocaleString()}` : '—';
                    const discClass = Number(o.coupon.discount_amount) > 0 ? 'text-emerald-500 font-bold' : 'text-slate-300';
                    const payStatusClass = o.payment.status === 'success' ? 'bg-emerald-50 text-emerald-600 border border-emerald-200' : 'bg-amber-50 text-amber-600 border border-amber-200';
                    
                    html += `
                        <tr class="hover:bg-slate-50/80 transition-colors cursor-pointer group" onclick="openModal(${o.order_id})">
                            <td class="p-4 pl-6">
                                <span class="font-bold text-apple-900 text-sm">#${o.order_id}</span>
                                <p class="text-[11px] text-slate-400 mt-1">${new Date(o.order_date).toLocaleDateString()}</p>
                            </td>
                            <td class="p-4">
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 rounded-full bg-slate-100 flex items-center justify-center text-slate-500 font-bold text-xs uppercase shrink-0">${o.user.name.charAt(0)}</div>
                                    <div class="truncate">
                                        <p class="text-sm font-bold text-slate-800 truncate">${o.user.name}</p>
                                        <p class="text-[11px] text-slate-500 truncate">${o.items.length} item(s)</p>
                                    </div>
                                </div>
                            </td>
                            <td class="p-4 text-slate-600 font-medium text-sm">₹${Number(o.subtotal_amount).toLocaleString()}</td>
                            <td class="p-4 text-sm ${discClass}">${discountText}</td>
                            <td class="p-4 font-black text-apple-900 text-sm">₹${Number(o.total_amount).toLocaleString()}</td>
                            <td class="p-4">
                                <span class="px-2.5 py-1 rounded-md text-[10px] font-bold uppercase tracking-wide ${payStatusClass}">${o.payment.status || 'Pending'}</span>
                            </td>
                            <td class="p-4 text-right pr-6"><span class="status-badge ${statusClass}">${o.status}</span></td>
                        </tr>
                    `;
                });
                html += `</tbody></table></div></div>`;
                container.innerHTML = html;
            }

            // 4. Render Pagination Controls
            if (totalPages > 1) {
                let pHtml = `
                    <button class="page-btn mr-2" ${currentPage === 1 ? 'disabled' : ''} onclick="goToPage(${currentPage - 1})">
                        <i class="fas fa-chevron-left"></i>
                    </button>
                `;
                
                // Show max 5 pages numbers for cleanliness
                let startPage = Math.max(1, currentPage - 2);
                let endPage = Math.min(totalPages, startPage + 4);
                if (endPage - startPage < 4) {
                    startPage = Math.max(1, endPage - 4);
                }

                if (startPage > 1) {
                    pHtml += `<button class="page-btn" onclick="goToPage(1)">1</button>`;
                    if (startPage > 2) pHtml += `<span class="px-1 text-slate-400">...</span>`;
                }

                for (let i = startPage; i <= endPage; i++) {
                    pHtml += `<button class="page-btn ${i === currentPage ? 'active' : ''}" onclick="goToPage(${i})">${i}</button>`;
                }

                if (endPage < totalPages) {
                    if (endPage < totalPages - 1) pHtml += `<span class="px-1 text-slate-400">...</span>`;
                    pHtml += `<button class="page-btn" onclick="goToPage(${totalPages})">${totalPages}</button>`;
                }

                pHtml += `
                    <button class="page-btn ml-2" ${currentPage === totalPages ? 'disabled' : ''} onclick="goToPage(${currentPage + 1})">
                        <i class="fas fa-chevron-right"></i>
                    </button>
                `;
                paginationBox.innerHTML = pHtml;
            } else {
                paginationBox.innerHTML = '';
            }
        }

        window.goToPage = function(page) {
            currentPage = page;
            render();
            // Scroll smoothly to top of orders
            document.querySelector('.view-toggle').scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        window.setView = function(view) {
            currentView = view;
            currentPage = 1; // Reset to page 1 on view change
            document.getElementById('btnGrid').classList.toggle('active', view === 'grid');
            document.getElementById('btnTable').classList.toggle('active', view === 'table');
            render();
        }

        // --- Modal Logic ---
        window.openModal = function(id) {
            const order = rawOrders.find(o => o.order_id == id);
            if(!order) return;

            document.getElementById('modalOrderId').innerText = `Order #${order.order_id}`;
            document.getElementById('modalOrderDate').innerText = new Date(order.order_date).toLocaleString('en-US', { dateStyle: 'medium', timeStyle: 'short' });
            
            const badge = document.getElementById('modalOrderStatus');
            badge.className = `status-badge status-${order.status.toLowerCase()}`;
            badge.innerText = order.status;

            document.getElementById('modalCustName').innerText = order.user.name;
            document.getElementById('modalCustEmail').innerText = order.user.email;
            document.getElementById('modalCustPhone').innerText = order.user.phone;
            
            document.getElementById('modalShipping').innerHTML = `${order.address.add1}<br>${order.address.add2 ? order.address.add2 + '<br>' : ''}${order.address.area} - ${order.address.pincode}<br><i class="fas fa-phone text-xs mt-1"></i> ${order.address.phone}`;

            // Items
            let itemsHtml = '';
            order.items.forEach(i => {
                const imgTag = i.image_data ? `<img src="data:image/jpeg;base64,${i.image_data}" class="w-full h-full object-contain">` : `<div class="w-full h-full bg-slate-100 flex items-center justify-center text-slate-300"><i class="fas fa-mobile-alt"></i></div>`;
                itemsHtml += `
                    <div class="flex items-center gap-4 p-3 border border-slate-100 rounded-xl hover:bg-slate-50 transition-colors">
                        <div class="w-16 h-16 shrink-0 p-1 bg-white rounded-lg border border-slate-100 shadow-sm">${imgTag}</div>
                        <div class="flex-1">
                            <p class="font-bold text-sm text-apple-900">${i.brand} ${i.model_name}</p>
                            <p class="text-xs text-slate-500">${i.ram}GB / ${i.storage}GB / <span class="capitalize">${i.color}</span></p>
                        </div>
                        <div class="text-right shrink-0">
                            <p class="font-bold text-apple-900 text-sm">₹${Number(i.total_price).toLocaleString()}</p>
                            <p class="text-xs text-slate-400 font-medium">Qty: ${i.quantity}</p>
                        </div>
                    </div>
                `;
            });
            document.getElementById('modalItemsList').innerHTML = itemsHtml;

            // Finance & Coupon
            document.getElementById('modalSubtotal').innerText = Number(order.subtotal_amount).toLocaleString();
            document.getElementById('modalTotal').innerText = Number(order.total_amount).toLocaleString();
            
            const discRow = document.getElementById('modalDiscountRow');
            const couponBox = document.getElementById('modalCouponContainer');
            
            if (Number(order.coupon.discount_amount) > 0) {
                discRow.style.display = 'flex';
                document.getElementById('modalDiscount').innerText = Number(order.coupon.discount_amount).toLocaleString();
                
                // Show Prominent Coupon Box
                couponBox.classList.remove('hidden');
                document.getElementById('modalCouponCode').innerText = order.coupon.coupon_code;
            } else {
                discRow.style.display = 'none';
                couponBox.classList.add('hidden');
            }

            document.getElementById('modalPaymentStatus').innerText = order.payment.status || 'Pending';
            document.getElementById('modalPaymentStatus').className = `font-bold uppercase tracking-wider text-[11px] ml-1 ${order.payment.status === 'success' ? 'text-emerald-600' : 'text-amber-500'}`;

            // Actions based on status
            const actionsDiv = document.getElementById('modalActions');
            let actionsHtml = '';
            const btnClass = "px-6 py-2.5 rounded-full text-sm font-bold transition-colors shadow-sm focus:outline-none";
            
            if (order.status === 'Pending') {
                actionsHtml = `
                    <button onclick="promptConfirmAction(${order.order_id}, 'Cancelled')" class="${btnClass} bg-white text-rose-500 border border-rose-200 hover:bg-rose-50">Cancel Order</button>
                    <button onclick="promptConfirmAction(${order.order_id}, 'Processing')" class="${btnClass} bg-apple-blue text-white hover:opacity-90">Approve & Process</button>
                `;
            } else if (order.status === 'Processing') {
                actionsHtml = `
                    <button onclick="promptConfirmAction(${order.order_id}, 'Shipped')" class="${btnClass} bg-indigo-500 text-white hover:opacity-90">Mark as Shipped</button>
                `;
            } else if (order.status === 'Shipped') {
                actionsHtml = `
                    <button onclick="promptConfirmAction(${order.order_id}, 'Delivered')" class="${btnClass} bg-emerald-500 text-white hover:opacity-90">Mark as Delivered</button>
                `;
            } else {
                actionsHtml = `<p class="text-sm font-bold text-slate-400 w-full text-right py-2"><i class="fas fa-lock mr-1"></i> Order Closed</p>`;
            }
            actionsDiv.innerHTML = actionsHtml;

            document.getElementById('orderModal').classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        window.closeModal = function() {
            document.getElementById('orderModal').classList.remove('active');
            document.body.style.overflow = '';
        }

        // --- Custom Confirmation Modal Logic ---
        let currentConfirmAction = null;
        const confirmModal = document.getElementById('confirmModal');

        window.promptConfirmAction = function(id, newStatus) {
            currentConfirmAction = { id, newStatus };
            
            const title = document.getElementById('confirmTitle');
            const msg = document.getElementById('confirmMessage');
            const icon = document.getElementById('confirmIcon');
            const btn = document.getElementById('confirmBtnAction');
            
            title.innerText = `Update Order #${id}`;
            msg.innerHTML = `Are you sure you want to change the status of this order to <span class="font-bold text-slate-800">${newStatus}</span>?`;
            
            // Style based on action
            if (newStatus === 'Cancelled') {
                icon.className = 'w-16 h-16 rounded-full mx-auto mb-4 flex items-center justify-center text-3xl bg-rose-100 text-rose-500';
                icon.innerHTML = '<i class="fas fa-exclamation-triangle"></i>';
                btn.className = 'w-full py-3 rounded-xl font-bold text-white shadow-md transition-all active:scale-95 bg-rose-500 hover:bg-rose-600';
            } else if (newStatus === 'Delivered') {
                icon.className = 'w-16 h-16 rounded-full mx-auto mb-4 flex items-center justify-center text-3xl bg-emerald-100 text-emerald-500';
                icon.innerHTML = '<i class="fas fa-check-circle"></i>';
                btn.className = 'w-full py-3 rounded-xl font-bold text-white shadow-md transition-all active:scale-95 bg-emerald-500 hover:bg-emerald-600';
            } else {
                icon.className = 'w-16 h-16 rounded-full mx-auto mb-4 flex items-center justify-center text-3xl bg-apple-blue_light text-apple-blue';
                icon.innerHTML = '<i class="fas fa-info-circle"></i>';
                btn.className = 'w-full py-3 rounded-xl font-bold text-white shadow-md transition-all active:scale-95 bg-apple-blue hover:bg-blue-600';
            }
            
            // Set up listener just for this action
            btn.onclick = () => {
                executeConfirmAction();
            };

            // Don't close background modal, just show confirm over it
            confirmModal.classList.add('active');
        }

        window.closeConfirmModal = function() {
            confirmModal.classList.remove('active');
            currentConfirmAction = null;
        }

        window.executeConfirmAction = function() {
            if(!currentConfirmAction) return;
            const { id, newStatus } = currentConfirmAction;
            
            const btn = document.getElementById('confirmBtnAction');
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
            btn.disabled = true;

            fetch('admin_orders.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `order_id=${id}&status=${newStatus}`
            })
            .then(res => res.json())
            .then(data => {
                if(data.status === 'success') {
                    const o = rawOrders.find(x => x.order_id == id);
                    if(o) o.status = newStatus;
                    closeConfirmModal();
                    closeModal(); // close full view
                    render();     // re-render table to reflect new status
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(err => {
                alert('Request failed');
                console.error(err);
            })
            .finally(() => {
                btn.disabled = false;
            });
        }

        // Init with Table View
        render();

    </script>
</body>
</html>
