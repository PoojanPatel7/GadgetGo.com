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

// 2. --- CSRF TOKEN ---
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Initialize messages
$message = '';
$message_type = '';

// 3. --- AJAX API HANDLERS ---
if (isset($_GET['action']) && $_GET['action'] == 'get_details') {
    header('Content-Type: application/json');
    $coupon_id = (int)$_GET['id'];
    $stmt = $conn->prepare("SELECT * FROM discounts_and_coupons WHERE coupon_id = ?");
    $stmt->bind_param("i", $coupon_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    echo json_encode($data ?: null);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ob_end_clean();
    header('Content-Type: application/json');

    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        echo json_encode(['success' => false, 'error' => 'Invalid CSRF token. Please refresh the page.']);
        exit;
    }

    $action = $_POST['action'] ?? '';

    try {
        if ($action == 'add_coupon' || $action == 'update_coupon') {
            $coupon_id = (int)($_POST['coupon_id'] ?? 0);
            $coupon_code = trim($_POST['coupon_code']);
            $discount_type = $_POST['discount_type'];
            $discount_value = floatval($_POST['discount_value']);
            $valid_from = $_POST['valid_from'];
            $valid_until = $_POST['valid_until'];
            $status = $_POST['status'];
            $max_uses = (int)$_POST['max_uses'];
            $min_order_amount = floatval($_POST['min_order_amount']);
            $device_id = (!empty($_POST['device_id'])) ? (int)$_POST['device_id'] : null;

            if (empty($coupon_code) || empty($discount_type) || $discount_value <= 0 || empty($valid_from) || empty($valid_until) || empty($status)) {
                throw new Exception("Please fill all required fields.");
            }
            if ($valid_until < $valid_from) {
                throw new Exception("Valid 'Until' date must be after 'From' date.");
            }

            if ($action == 'add_coupon') {
                $stmt = $conn->prepare("INSERT INTO discounts_and_coupons (coupon_code, discount_type, discount_value, valid_from, valid_until, status, max_uses, min_order_amount, device_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("ssdsssidi", $coupon_code, $discount_type, $discount_value, $valid_from, $valid_until, $status, $max_uses, $min_order_amount, $device_id);
                $message = "Coupon added successfully!";
            } else {
                $stmt = $conn->prepare("UPDATE discounts_and_coupons SET coupon_code = ?, discount_type = ?, discount_value = ?, valid_from = ?, valid_until = ?, status = ?, max_uses = ?, min_order_amount = ?, device_id = ? WHERE coupon_id = ?");
                $stmt->bind_param("ssdsssidii", $coupon_code, $discount_type, $discount_value, $valid_from, $valid_until, $status, $max_uses, $min_order_amount, $device_id, $coupon_id);
                $message = "Coupon updated successfully!";
            }
            $stmt->execute();
            $stmt->close();
            echo json_encode(['success' => true, 'message' => $message]);
        
        } elseif ($action == 'delete_coupon') {
            $coupon_id = (int)$_POST['id'];
            if ($coupon_id > 0) {
                $stmt = $conn->prepare("DELETE FROM discounts_and_coupons WHERE coupon_id = ?");
                $stmt->bind_param("i", $coupon_id);
                $stmt->execute();
                $stmt->close();
                echo json_encode(['success' => true, 'message' => 'Coupon deleted successfully!']);
            } else {
                throw new Exception("Invalid coupon ID.");
            }
        
        } elseif ($action == 'activate_all') {
            $conn->query("UPDATE discounts_and_coupons SET status = 'active' WHERE valid_until >= CURDATE()");
            echo json_encode(['success' => true, 'message' => 'All valid coupons activated.']);
        
        } elseif ($action == 'deactivate_all') {
            $conn->query("UPDATE discounts_and_coupons SET status = 'inactive'");
            echo json_encode(['success' => true, 'message' => 'All coupons deactivated.']);
        }

    } catch (Exception $e) {
        http_response_code(400);
        $error_message = $e->getMessage();
        if (preg_match("/Duplicate entry/i", $error_message)) {
            $error_message = "Error: A coupon with this code already exists.";
        }
        echo json_encode(['success' => false, 'error' => $error_message]);
    }
    exit;
}

// 4. --- FULL PAGE LOAD (GET Request) ---
$devices = $conn->query("SELECT device_id, brand, model_name FROM device ORDER BY brand, model_name")->fetch_all(MYSQLI_ASSOC);

// Fetch ALL Coupons to be handled by JS
$coupons_result = $conn->query("
    SELECT dc.*, d.brand, d.model_name
    FROM discounts_and_coupons dc
    LEFT JOIN device d ON dc.device_id = d.device_id
    ORDER BY dc.valid_until DESC
");
$all_coupons = $coupons_result ? $coupons_result->fetch_all(MYSQLI_ASSOC) : [];

$active_page = 'admin_discounts';
$admin_name = $_SESSION['admin_name'] ?? 'Administrator';

$conn->close();
ob_end_flush();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Coupons | GadgetGo Admin</title>
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@700&display=swap" rel="stylesheet">
    <!-- Confetti JS -->
    <script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1.6.0/dist/confetti.browser.min.js"></script>

    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { 
                        sans: ['Inter', 'sans-serif'],
                        mono: ['JetBrains Mono', 'monospace'] 
                    },
                    colors: {
                        apple: { 50: '#f5f5f7', 100: '#e8e8ed', 800: '#1d1d1f', 900: '#000000', blue: '#0071e3', blue_light: '#e8f0fe' }
                    }
                }
            }
        }
    </script>
    <style>
        body { background-color: #f5f5f7; color: #1d1d1f; -webkit-font-smoothing: antialiased; }
        
        .animate-fade-in { animation: fadeIn 0.4s cubic-bezier(0.16, 1, 0.3, 1) forwards; opacity: 0; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }

        /* --- Apple View Toggle --- */
        .view-toggle { display: flex; background: #e8e8ed; border-radius: 99px; padding: 4px; box-shadow: inset 0 2px 4px rgba(0,0,0,0.05); }
        .view-btn { padding: 6px 16px; border-radius: 99px; font-size: 0.85rem; font-weight: 600; color: #86868b; transition: all 0.3s ease; cursor: pointer; }
        .view-btn.active { background: #ffffff; color: #1d1d1f; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }

        /* --- Apple Modal Styles --- */
        .modal-overlay { opacity: 0; visibility: hidden; transition: all 0.3s ease; }
        .modal-overlay.active { opacity: 1; visibility: visible; }
        .modal-content { transform: translateY(100%) scale(0.95); transition: transform 0.4s cubic-bezier(0.16, 1, 0.3, 1), opacity 0.4s ease; opacity: 0; }
        .modal-overlay.active .modal-content { transform: translateY(0) scale(1); opacity: 1; }
        
        #confirmModal .modal-content { transform: scale(0.9); }
        #confirmModal.active .modal-content { transform: scale(1); }

        /* --- Custom Ticket Shape for Modal --- */
        .modal-ticket-shape {
            mask-image: radial-gradient(circle at 0px 50%, transparent 16px, black 17px), radial-gradient(circle at 100% 50%, transparent 16px, black 17px);
            mask-size: 51% 100%, 51% 100%;
            mask-position: left, right;
            mask-repeat: no-repeat;
            -webkit-mask-image: -webkit-radial-gradient(circle at 0px 50%, transparent 16px, black 17px), -webkit-radial-gradient(circle at 100% 50%, transparent 16px, black 17px);
            -webkit-mask-size: 51% 100%, 51% 100%;
            -webkit-mask-position: left, right;
            -webkit-mask-repeat: no-repeat;
        }

        /* --- Coupon Ticket Design (Grid View) --- */
        .coupon-ticket {
            background: #ffffff;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            display: flex;
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(0,0,0,0.04);
            transition: transform 0.3s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.3s ease;
            cursor: pointer;
        }
        .coupon-ticket:hover {
            transform: translateY(-5px) scale(1.01);
            box-shadow: 0 15px 40px rgba(0,113,227,0.15);
        }
        
        .coupon-divider {
            position: relative;
            width: 0;
            border-left: 2px dashed #e8e8ed;
            margin: 16px 0;
        }
        .coupon-divider::before, .coupon-divider::after {
            content: '';
            position: absolute;
            width: 20px;
            height: 20px;
            background-color: #f5f5f7;
            border-radius: 50%;
            left: -11px;
            box-shadow: inset 0px 4px 6px -2px rgba(0,0,0,0.05);
        }
        .coupon-divider::before { top: -26px; }
        .coupon-divider::after { bottom: -26px; box-shadow: inset 0px -4px 6px -2px rgba(0,0,0,0.05); }

        .coupon-active { border-left: 6px solid #0071e3; }
        .coupon-inactive { border-left: 6px solid #e8e8ed; opacity: 0.7; }

        /* --- Pagination Buttons --- */
        .page-btn { width: 36px; height: 36px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: 0.85rem; color: #86868b; transition: all 0.2s ease; cursor: pointer; border: 1px solid transparent; }
        .page-btn:hover:not(:disabled) { background: #e8e8ed; color: #1d1d1f; }
        .page-btn.active { background: #0071e3; color: #ffffff; box-shadow: 0 4px 12px rgba(0,113,227,0.3); border-color: #0071e3; }
        .page-btn:disabled { opacity: 0.4; cursor: not-allowed; }

        /* --- Custom Table Styling --- */
        .apple-table th { letter-spacing: 0.05em; border-bottom: 1px solid rgba(0,0,0,0.06); }
        .apple-table tr { border-bottom: 1px solid rgba(0,0,0,0.04); transition: background-color 0.2s; }
        .apple-table tr:hover { background-color: rgba(0,113,227,0.02); }
        .apple-table tr:last-child { border-bottom: none; }
    </style>
</head>
<body class="flex min-h-screen relative">

    <!-- Sidebar -->
    <?php include 'admin_sidebar.php'; ?>

    <!-- Main Content -->
    <div class="flex-1 ml-0 lg:ml-[280px] p-6 lg:p-10 w-full overflow-x-hidden transition-all duration-300 flex flex-col">
        
        <!-- Header -->
        <header class="flex flex-col xl:flex-row justify-between items-start xl:items-center mb-10 animate-fade-in gap-6 relative z-[150]">
            <button onclick="window.toggleAdminSidebar && window.toggleAdminSidebar()" class="lg:hidden absolute top-0 right-0 bg-white w-10 h-10 rounded-full flex items-center justify-center text-slate-500 hover:text-apple-blue shadow-sm border border-slate-100">
                <i class="fas fa-bars"></i>
            </button>
            
            <div>
                <h1 class="text-3xl font-bold tracking-tight text-apple-900 mb-1">Discounts & Promos</h1>
                <p class="text-slate-500 font-medium text-sm">Manage and track your digital coupons.</p>
            </div>
            
            <div class="flex flex-col sm:flex-row items-center gap-4 w-full xl:w-auto relative">
                
                <!-- Search with Autocomplete -->
                <div class="relative w-full sm:w-64" id="searchContainer">
                    <i class="fas fa-search absolute left-4 top-1/2 transform -translate-y-1/2 text-slate-400"></i>
                    <input type="text" id="searchInput" placeholder="Search codes..." class="w-full bg-white border border-slate-200 text-sm rounded-full pl-10 pr-4 py-2.5 focus:outline-none focus:ring-2 focus:ring-apple-blue focus:border-transparent shadow-sm transition-all" autocomplete="off">
                    
                    <!-- Autocomplete Dropdown -->
                    <div id="searchSuggestions" class="absolute left-0 top-full mt-2 w-full bg-white/95 backdrop-blur-xl border border-slate-100 rounded-2xl shadow-xl overflow-hidden z-[100] opacity-0 invisible transform -translate-y-2 transition-all duration-200 max-h-[300px] overflow-y-auto">
                        <!-- Suggestions injected here -->
                    </div>
                </div>

                <!-- View Toggle -->
                <div class="view-toggle">
                    <button class="view-btn active" id="btnGrid" onclick="setView('grid')"><i class="fas fa-th-large mr-1"></i> Grid</button>
                    <button class="view-btn" id="btnTable" onclick="setView('table')"><i class="fas fa-list mr-1"></i> Table</button>
                </div>

                <div class="flex gap-3 ml-0 sm:ml-2">
                    <button onclick="showActivateModal()" class="w-10 h-10 sm:w-auto sm:h-auto sm:px-5 sm:py-2.5 rounded-full bg-white border border-slate-200 text-sm font-semibold text-slate-600 shadow-sm hover:shadow-md transition-all flex items-center justify-center" title="Activate All">
                        <i class="fas fa-check-circle text-emerald-500 sm:mr-1"></i> <span class="hidden sm:inline">Activate All</span>
                    </button>
                    <button onclick="showDeactivateModal()" class="w-10 h-10 sm:w-auto sm:h-auto sm:px-5 sm:py-2.5 rounded-full bg-white border border-slate-200 text-sm font-semibold text-slate-600 shadow-sm hover:shadow-md transition-all flex items-center justify-center" title="Deactivate All">
                        <i class="fas fa-times-circle text-rose-500 sm:mr-1"></i> <span class="hidden sm:inline">Deactivate All</span>
                    </button>
                    <button onclick="showAddModal()" class="w-10 h-10 sm:w-auto sm:h-auto sm:px-6 sm:py-2.5 rounded-full bg-apple-blue text-white text-sm font-bold shadow-md hover:shadow-lg hover:bg-blue-600 transition-all active:scale-95 flex items-center justify-center" title="New Coupon">
                        <i class="fas fa-plus sm:mr-2"></i> <span class="hidden sm:inline">New Coupon</span>
                    </button>
                </div>
            </div>
        </header>

        <!-- Dynamic Container for Grid or Table -->
        <div id="couponsContainer" class="animate-fade-in flex-1">
            <!-- Content injected by JS -->
        </div>

        <!-- Pagination Controls -->
        <div class="flex flex-col sm:flex-row justify-between items-center mt-10 border-t border-slate-200 pt-6 animate-fade-in pb-10">
            <span class="text-sm text-slate-500 font-medium mb-4 sm:mb-0" id="paginationInfo">Showing 0 of 0</span>
            <div class="flex gap-2" id="paginationControls">
                <!-- Pagination Buttons injected here -->
            </div>
        </div>
        
    </div>

    <!-- ==== Add/Update Coupon Modal (Ticket Styled) ==== -->
    <div id="couponModal" class="modal-overlay fixed inset-0 z-[1000] flex items-center justify-center p-4 sm:p-6 bg-slate-900/60 backdrop-blur-sm">
        <div class="modal-content w-full max-w-2xl bg-white shadow-2xl flex flex-col relative border border-slate-100 modal-ticket-shape overflow-hidden" style="border-radius: 24px;">
            
            <!-- Modal Header -->
            <div class="flex justify-between items-center p-6 border-b-2 border-dashed border-slate-200 bg-slate-50">
                <div class="flex items-center gap-3">
                    <div id="modalIcon" class="w-12 h-12 rounded-xl bg-indigo-100 text-indigo-500 flex items-center justify-center text-xl shadow-inner"><i class="fas fa-ticket-alt"></i></div>
                    <div>
                        <h2 class="text-2xl font-black text-apple-900 tracking-tight" id="modalTitle">Create Coupon</h2>
                        <p class="text-xs font-semibold text-slate-400 uppercase tracking-widest mt-1">Digital Ticket</p>
                    </div>
                </div>
                <button onclick="closeModal('couponModal')" class="w-10 h-10 rounded-full bg-slate-200 text-slate-600 flex items-center justify-center hover:bg-slate-300 transition-colors shadow-sm">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            
            <!-- Modal Body -->
            <div class="p-6 md:p-8 overflow-y-auto max-h-[70vh]">
                <form id="couponForm">
                    <input type="hidden" name="action" id="formAction" value="add_coupon">
                    <input type="hidden" name="coupon_id" id="coupon_id" value="">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    
                    <!-- Code & Status -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5 mb-6">
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase tracking-wide mb-2">Promo Code <span class="text-rose-500">*</span></label>
                            <input type="text" name="coupon_code" id="coupon_code" class="w-full bg-slate-50 border-2 border-slate-200 rounded-xl px-4 py-3 font-mono font-bold text-indigo-600 text-lg uppercase focus:outline-none focus:border-indigo-400 focus:bg-white transition-all shadow-inner" placeholder="e.g. SUMMER50" required>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase tracking-wide mb-2">Status <span class="text-rose-500">*</span></label>
                            <select name="status" id="status" class="w-full bg-slate-50 border-2 border-slate-200 rounded-xl px-4 py-3 font-bold text-slate-700 focus:outline-none focus:border-apple-blue focus:bg-white transition-all appearance-none cursor-pointer shadow-inner" required>
                                <option value="active">Active (Live)</option>
                                <option value="inactive">Inactive (Disabled)</option>
                            </select>
                        </div>
                    </div>
                    
                    <!-- Value & Type -->
                    <div class="bg-indigo-50/50 p-6 rounded-2xl border-2 border-indigo-100/50 mb-6">
                        <label class="block text-xs font-bold text-indigo-400 uppercase tracking-wide mb-4"><i class="fas fa-tag mr-1"></i> Discount Details</label>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                            <div>
                                <label class="block text-[11px] font-bold text-slate-500 mb-1">Type <span class="text-rose-500">*</span></label>
                                <select name="discount_type" id="discount_type" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-2.5 font-bold text-slate-700 focus:outline-none focus:border-indigo-400 transition-all appearance-none cursor-pointer" required>
                                    <option value="fixed">Fixed Amount (₹)</option>
                                    <option value="percentage">Percentage (%)</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-500 mb-1">Value <span class="text-rose-500">*</span></label>
                                <input type="number" name="discount_value" id="discount_value" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-2.5 font-black text-apple-900 focus:outline-none focus:border-indigo-400 transition-all" step="0.01" min="0" placeholder="e.g. 500" required>
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-500 mb-1">Min. Order Amount (₹)</label>
                                <input type="number" name="min_order_amount" id="min_order_amount" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-2.5 font-bold text-slate-700 focus:outline-none focus:border-indigo-400 transition-all" step="0.01" min="0" value="0">
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-500 mb-1">Max Uses (0 = ∞)</label>
                                <input type="number" name="max_uses" id="max_uses" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-2.5 font-bold text-slate-700 focus:outline-none focus:border-indigo-400 transition-all" min="0" value="0">
                            </div>
                        </div>
                    </div>

                    <!-- Target Device -->
                    <div class="mb-6">
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wide mb-2">Target Product</label>
                        <select name="device_id" id="device_id" class="w-full bg-slate-50 border-2 border-slate-200 rounded-xl px-4 py-3 font-bold text-slate-700 focus:outline-none focus:border-apple-blue focus:bg-white transition-all appearance-none cursor-pointer shadow-inner">
                            <option value="">🎯 Global (Applies to all products)</option>
                            <?php foreach ($devices as $device): ?>
                                <option value="<?php echo $device['device_id']; ?>">
                                    📱 <?php echo htmlspecialchars($device['brand'] . ' ' . $device['model_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Dates -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5 mb-2">
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase tracking-wide mb-2"><i class="far fa-calendar-check mr-1"></i> Valid From <span class="text-rose-500">*</span></label>
                            <input type="date" name="valid_from" id="valid_from" class="w-full bg-slate-50 border-2 border-slate-200 rounded-xl px-4 py-3 font-bold text-slate-700 focus:outline-none focus:border-apple-blue focus:bg-white transition-all cursor-pointer shadow-inner" required>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase tracking-wide mb-2"><i class="far fa-calendar-times mr-1"></i> Valid Until <span class="text-rose-500">*</span></label>
                            <input type="date" name="valid_until" id="valid_until" class="w-full bg-slate-50 border-2 border-slate-200 rounded-xl px-4 py-3 font-bold text-slate-700 focus:outline-none focus:border-apple-blue focus:bg-white transition-all cursor-pointer shadow-inner" required>
                        </div>
                    </div>
                </form>
            </div>
            
            <!-- Modal Footer -->
            <div class="p-6 bg-slate-50 border-t-2 border-dashed border-slate-200 flex justify-between items-center">
                <!-- Delete Button Container (Only visible when editing) -->
                <div id="deleteBtnContainer">
                    <button type="button" class="px-4 py-2 rounded-xl text-rose-500 font-bold hover:bg-rose-100 transition-colors flex items-center hidden" id="modalDeleteBtn">
                        <i class="fas fa-trash-alt mr-2"></i> Delete
                    </button>
                </div>
                
                <div class="flex gap-3">
                    <button type="button" class="px-6 py-2.5 rounded-full font-bold text-slate-500 hover:bg-slate-200 transition-colors" onclick="closeModal('couponModal')">Cancel</button>
                    <button type="submit" form="couponForm" class="px-6 py-2.5 rounded-full bg-apple-900 text-white font-black tracking-wide shadow-lg hover:bg-black transition-all active:scale-95 flex items-center" id="modalSubmitBtn">
                        <i class="fas fa-save mr-2"></i> Save Ticket
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- ==== Custom Confirm Modal ==== -->
    <div id="confirmModal" class="modal-overlay fixed inset-0 z-[2000] flex items-center justify-center p-4 bg-black/40 backdrop-blur-md">
        <div class="modal-content w-full max-w-sm bg-white rounded-3xl shadow-2xl p-6 text-center border border-slate-100">
            <div id="confirmIcon" class="w-16 h-16 rounded-full mx-auto mb-4 flex items-center justify-center text-3xl"></div>
            <h3 class="text-xl font-bold text-apple-900 mb-2" id="confirmTitle">Confirm Action</h3>
            <p class="text-sm text-slate-500 mb-8 leading-relaxed" id="confirmMessage">Are you sure?</p>
            
            <div class="flex flex-col gap-3">
                <button id="confirmBtnAction" class="w-full py-3 rounded-xl font-bold text-white shadow-md transition-all active:scale-95">Confirm</button>
                <button onclick="closeModal('confirmModal')" class="w-full py-3 rounded-xl font-bold text-slate-500 hover:bg-slate-100 transition-colors">Cancel</button>
            </div>
        </div>
    </div>

    <!-- Advanced JS Engine -->
    <script>
        const allCoupons = <?php echo json_encode($all_coupons); ?>;
        let filteredCoupons = [...allCoupons];
        let currentPage = 1;
        const itemsPerPage = 20;
        let currentView = 'grid'; // 'grid' or 'table'
        let currentAction = null;

        // --- Initialization ---
        document.addEventListener('DOMContentLoaded', () => {
            renderPage();
            setupSearch();
        });

        // --- View Toggling ---
        function setView(view) {
            currentView = view;
            document.getElementById('btnGrid').classList.toggle('active', view === 'grid');
            document.getElementById('btnTable').classList.toggle('active', view === 'table');
            renderPage();
        }

        // --- Rendering Logic ---
        function renderPage() {
            const container = document.getElementById('couponsContainer');
            
            if (filteredCoupons.length === 0) {
                container.innerHTML = `
                    <div class="py-20 flex flex-col items-center justify-center bg-white rounded-3xl border border-slate-100 shadow-sm">
                        <i class="fas fa-ticket-alt text-5xl text-slate-200 mb-4"></i>
                        <h3 class="text-xl font-bold text-slate-500">No Coupons Found</h3>
                        <p class="text-sm text-slate-400 mt-2">Try adjusting your search criteria or create a new coupon.</p>
                        <button onclick="showAddModal()" class="mt-6 px-6 py-2.5 rounded-full bg-apple-blue text-white font-bold shadow-md hover:bg-blue-600 transition-colors">Create Coupon</button>
                    </div>`;
                updatePagination();
                return;
            }

            // Calculate pagination bounds
            const totalPages = Math.ceil(filteredCoupons.length / itemsPerPage);
            if (currentPage > totalPages) currentPage = totalPages;
            if (currentPage < 1) currentPage = 1;
            
            const startIdx = (currentPage - 1) * itemsPerPage;
            const endIdx = startIdx + itemsPerPage;
            const pageData = filteredCoupons.slice(startIdx, endIdx);

            if (currentView === 'grid') {
                renderGrid(container, pageData);
            } else {
                renderTable(container, pageData);
            }

            updatePagination();
        }

        function formatDisplayValues(coupon) {
            const target = (coupon.device_id && coupon.brand && coupon.model_name) 
                ? `${coupon.brand} ${coupon.model_name}` 
                : 'Global Store';
            const isActive = coupon.status === 'active';
            const valText = coupon.discount_type === 'percentage' 
                ? `${coupon.discount_value}%` 
                : `₹${parseFloat(coupon.discount_value).toLocaleString()}`;
            const usesText = `${coupon.uses_count} / ${(coupon.max_uses > 0 ? coupon.max_uses : '∞')}`;
            const escapedCode = coupon.coupon_code.replace(/'/g, "\\'");
            return { target, isActive, valText, usesText, escapedCode };
        }

        function renderGrid(container, data) {
            let html = '<div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">';
            
            data.forEach(coupon => {
                const { target, isActive, valText, usesText, escapedCode } = formatDisplayValues(coupon);
                const dateStr = new Date(coupon.valid_until).toLocaleDateString('en-US', {month: 'short', day: 'numeric', year: 'numeric'});
                
                html += `
                <div class="coupon-ticket ${isActive ? 'coupon-active' : 'coupon-inactive'} group" onclick="showUpdateModal(${coupon.coupon_id}, '${escapedCode}')">
                    <div class="flex-1 p-5 flex flex-col justify-between">
                        <div>
                            <div class="flex justify-between items-start mb-2">
                                <span class="px-2.5 py-1 rounded-md text-[10px] font-bold uppercase tracking-wide ${isActive ? 'bg-emerald-50 text-emerald-600 border border-emerald-100' : 'bg-slate-100 text-slate-500'}">
                                    ${coupon.status}
                                </span>
                                <span class="text-xs font-semibold text-slate-400 bg-slate-50 px-2 py-1 rounded-lg">
                                    <i class="fas fa-crosshairs text-[10px] mr-1"></i> ${target}
                                </span>
                            </div>
                            <h3 class="text-3xl font-black text-apple-900 mt-3 tracking-tight">${valText} <span class="text-lg font-bold text-slate-400">OFF</span></h3>
                            <p class="text-sm font-medium text-slate-500 mt-1">Min. Order: ₹${parseFloat(coupon.min_order_amount).toLocaleString()}</p>
                        </div>
                        <div class="mt-6 flex gap-4 text-xs font-medium text-slate-400">
                            <div><i class="fas fa-users mr-1"></i> ${usesText}</div>
                            <div><i class="far fa-clock mr-1"></i> Exp: ${dateStr}</div>
                        </div>
                    </div>
                    <div class="coupon-divider"></div>
                    <div class="w-24 sm:w-32 bg-slate-50/50 flex flex-col items-center justify-center p-3 transition-colors hover:bg-slate-100/70" onclick="copyCode(event, '${escapedCode}', this)">
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1 text-center">Promo Code</p>
                        <div class="font-mono text-lg font-black text-indigo-600 text-center break-all leading-tight code-text transition-all">${coupon.coupon_code}</div>
                        <div class="text-[10px] text-slate-400 font-medium mt-3 flex items-center justify-center gap-1">
                            <i class="far fa-copy"></i> Click to copy
                        </div>
                    </div>
                </div>`;
            });
            html += '</div>';
            container.innerHTML = html;
        }

        function renderTable(container, data) {
            let html = `
            <div class="bg-white rounded-3xl shadow-sm border border-slate-100 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left apple-table">
                        <thead>
                            <tr class="bg-slate-50/50">
                                <th class="py-4 px-6 text-[10px] font-bold text-slate-400 uppercase tracking-widest">Status</th>
                                <th class="py-4 px-6 text-[10px] font-bold text-slate-400 uppercase tracking-widest">Promo Code</th>
                                <th class="py-4 px-6 text-[10px] font-bold text-slate-400 uppercase tracking-widest">Discount</th>
                                <th class="py-4 px-6 text-[10px] font-bold text-slate-400 uppercase tracking-widest">Target</th>
                                <th class="py-4 px-6 text-[10px] font-bold text-slate-400 uppercase tracking-widest">Uses</th>
                                <th class="py-4 px-6 text-[10px] font-bold text-slate-400 uppercase tracking-widest">Valid Until</th>
                                <th class="py-4 px-6 text-[10px] font-bold text-slate-400 uppercase tracking-widest text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="text-sm font-medium text-slate-600">`;
            
            data.forEach(coupon => {
                const { target, isActive, valText, usesText, escapedCode } = formatDisplayValues(coupon);
                const dateStr = new Date(coupon.valid_until).toLocaleDateString('en-US', {month: 'short', day: 'numeric', year: 'numeric'});
                
                html += `
                <tr class="hover:bg-slate-50 transition-colors">
                    <td class="py-4 px-6">
                        <span class="px-2.5 py-1 rounded-md text-[10px] font-bold uppercase tracking-wide ${isActive ? 'bg-emerald-50 text-emerald-600' : 'bg-slate-100 text-slate-500'}">${coupon.status}</span>
                    </td>
                    <td class="py-4 px-6">
                        <span class="font-mono font-bold text-indigo-600 bg-indigo-50 px-2 py-1 rounded cursor-pointer hover:bg-indigo-100 transition-colors" onclick="copyCodeTable(event, '${escapedCode}', this)" title="Click to copy">${coupon.coupon_code}</span>
                    </td>
                    <td class="py-4 px-6">
                        <span class="font-black text-apple-900">${valText}</span>
                        <div class="text-xs text-slate-400">Min: ₹${parseFloat(coupon.min_order_amount).toLocaleString()}</div>
                    </td>
                    <td class="py-4 px-6 text-xs">${target}</td>
                    <td class="py-4 px-6 text-xs">${usesText}</td>
                    <td class="py-4 px-6 text-xs">${dateStr}</td>
                    <td class="py-4 px-6 text-right">
                        <button class="w-8 h-8 rounded-full bg-slate-100 text-apple-blue hover:bg-apple-blue hover:text-white transition-colors mr-1" onclick="showUpdateModal(${coupon.coupon_id}, '${escapedCode}')"><i class="fas fa-pencil-alt text-xs"></i></button>
                        <button class="w-8 h-8 rounded-full bg-slate-100 text-rose-500 hover:bg-rose-500 hover:text-white transition-colors" onclick="promptDelete(${coupon.coupon_id}, '${escapedCode}')"><i class="fas fa-trash text-xs"></i></button>
                    </td>
                </tr>`;
            });
            html += `</tbody></table></div></div>`;
            container.innerHTML = html;
        }

        function updatePagination() {
            const totalItems = filteredCoupons.length;
            const totalPages = Math.ceil(totalItems / itemsPerPage);
            
            const startIdx = totalItems === 0 ? 0 : ((currentPage - 1) * itemsPerPage) + 1;
            const endIdx = Math.min(currentPage * itemsPerPage, totalItems);
            
            document.getElementById('paginationInfo').innerText = `Showing ${startIdx} to ${endIdx} of ${totalItems} coupons`;
            
            const controls = document.getElementById('paginationControls');
            let btnHtml = '';
            
            if (totalPages > 1) {
                btnHtml += `<button class="px-4 py-2 rounded-xl bg-white border border-slate-200 text-sm font-semibold text-slate-600 hover:bg-slate-50 transition-colors shadow-sm ${currentPage === 1 ? 'opacity-50 cursor-not-allowed' : ''}" onclick="goToPage(${currentPage - 1})" ${currentPage === 1 ? 'disabled' : ''}>Previous</button>`;
                btnHtml += `<button class="px-4 py-2 rounded-xl bg-white border border-slate-200 text-sm font-semibold text-slate-600 hover:bg-slate-50 transition-colors shadow-sm ${currentPage === totalPages ? 'opacity-50 cursor-not-allowed' : ''}" onclick="goToPage(${currentPage + 1})" ${currentPage === totalPages ? 'disabled' : ''}>Next</button>`;
            }
            controls.innerHTML = btnHtml;
        }

        function goToPage(page) {
            const totalPages = Math.ceil(filteredCoupons.length / itemsPerPage);
            if (page >= 1 && page <= totalPages) {
                currentPage = page;
                renderPage();
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        }

        // --- Copy to Clipboard ---
        function copyCode(e, code, btnEl) {
            e.stopPropagation(); 
            navigator.clipboard.writeText(code).then(() => {
                const codeDiv = btnEl.querySelector('.code-text');
                const originalText = codeDiv.innerHTML;
                codeDiv.innerHTML = '<span class="text-emerald-500 flex items-center justify-center gap-1 text-base"><i class="fas fa-check-circle"></i> Copied</span>';
                setTimeout(() => { codeDiv.innerHTML = originalText; }, 1500);
            });
        }
        function copyCodeTable(e, code, spanEl) {
            e.stopPropagation();
            navigator.clipboard.writeText(code).then(() => {
                const originalText = spanEl.innerText;
                spanEl.innerHTML = '<i class="fas fa-check"></i> Copied';
                spanEl.classList.replace('text-indigo-600', 'text-emerald-600');
                spanEl.classList.replace('bg-indigo-50', 'bg-emerald-50');
                setTimeout(() => { 
                    spanEl.innerText = originalText; 
                    spanEl.classList.replace('text-emerald-600', 'text-indigo-600');
                    spanEl.classList.replace('bg-emerald-50', 'bg-indigo-50');
                }, 1500);
            });
        }

        // --- Search Logic ---
        function setupSearch() {
            const input = document.getElementById('searchInput');
            const dropdown = document.getElementById('searchSuggestions');

            input.addEventListener('input', (e) => {
                const term = e.target.value.toLowerCase().trim();
                
                if (term === '') {
                    filteredCoupons = [...allCoupons];
                    dropdown.classList.remove('opacity-100', 'visible');
                    dropdown.classList.add('opacity-0', 'invisible');
                } else {
                    // Filter logic
                    filteredCoupons = allCoupons.filter(c => 
                        c.coupon_code.toLowerCase().includes(term) ||
                        c.status.toLowerCase().includes(term) ||
                        c.discount_type.toLowerCase().includes(term)
                    );
                    
                    // Show suggestions
                    let limit = Math.min(filteredCoupons.length, 5);
                    if (limit > 0) {
                        let html = '<div class="p-2 flex flex-col gap-1">';
                        for(let i=0; i<limit; i++) {
                            const c = filteredCoupons[i];
                            html += `
                            <div class="flex items-center justify-between p-3 hover:bg-slate-50 rounded-xl cursor-pointer transition-colors" onclick="selectSuggestion('${c.coupon_code}')">
                                <div>
                                    <div class="font-mono font-bold text-indigo-600 text-sm">${c.coupon_code}</div>
                                    <div class="text-[10px] text-slate-400 font-medium uppercase tracking-wider">${c.discount_type} - ${c.status}</div>
                                </div>
                                <i class="fas fa-arrow-right text-slate-300 text-xs"></i>
                            </div>`;
                        }
                        html += '</div>';
                        dropdown.innerHTML = html;
                        dropdown.classList.remove('opacity-0', 'invisible');
                        dropdown.classList.add('opacity-100', 'visible');
                    } else {
                        dropdown.innerHTML = '<div class="p-4 text-center text-sm text-slate-400 font-medium">No coupons found</div>';
                        dropdown.classList.remove('opacity-0', 'invisible');
                        dropdown.classList.add('opacity-100', 'visible');
                    }
                }
                currentPage = 1;
                renderPage();
            });

            // Close dropdown on outside click
            document.addEventListener('click', (e) => {
                if (!document.getElementById('searchContainer').contains(e.target)) {
                    dropdown.classList.remove('opacity-100', 'visible');
                    dropdown.classList.add('opacity-0', 'invisible');
                }
            });
        }
        function selectSuggestion(code) {
            document.getElementById('searchInput').value = code;
            document.getElementById('searchInput').dispatchEvent(new Event('input'));
            document.getElementById('searchSuggestions').classList.remove('opacity-100', 'visible');
            document.getElementById('searchSuggestions').classList.add('opacity-0', 'invisible');
        }

        // --- Modal Handlers ---
        function showModal(id) {
            document.getElementById(id).classList.add('active');
            if(id === 'couponModal') document.body.style.overflow = 'hidden';
        }
        function closeModal(id) {
            document.getElementById(id).classList.remove('active');
            if(id === 'couponModal') document.body.style.overflow = '';
        }

        // --- Form Resets ---
        function showAddModal() {
            document.getElementById('couponForm').reset();
            document.getElementById('formAction').value = 'add_coupon';
            document.getElementById('modalTitle').innerText = 'Create New Ticket';
            document.getElementById('modalIcon').className = 'w-12 h-12 rounded-xl bg-indigo-100 text-indigo-500 flex items-center justify-center text-xl shadow-inner';
            document.getElementById('modalIcon').innerHTML = '<i class="fas fa-ticket-alt"></i>';
            document.getElementById('modalSubmitBtn').innerHTML = '<i class="fas fa-plus mr-2"></i> Create Ticket';
            
            document.getElementById('modalDeleteBtn').classList.add('hidden');
            document.getElementById('modalDeleteBtn').onclick = null;
            
            showModal('couponModal');
        }

        function showUpdateModal(id, code) {
            document.getElementById('couponForm').reset();
            document.getElementById('formAction').value = 'update_coupon';
            document.getElementById('coupon_id').value = id;
            document.getElementById('modalTitle').innerText = 'Edit Ticket';
            document.getElementById('modalIcon').className = 'w-12 h-12 rounded-xl bg-apple-blue_light text-apple-blue flex items-center justify-center text-xl shadow-inner';
            document.getElementById('modalIcon').innerHTML = '<i class="fas fa-pencil-alt"></i>';
            document.getElementById('modalSubmitBtn').innerHTML = '<i class="fas fa-save mr-2"></i> Update Ticket';

            const deleteBtn = document.getElementById('modalDeleteBtn');
            deleteBtn.classList.remove('hidden');
            deleteBtn.onclick = function() {
                closeModal('couponModal');
                setTimeout(() => promptDelete(id, code), 300);
            };

            const data = allCoupons.find(c => c.coupon_id == id);
            if(data) {
                document.getElementById('coupon_code').value = data.coupon_code;
                document.getElementById('discount_type').value = data.discount_type;
                document.getElementById('discount_value').value = data.discount_value;
                document.getElementById('valid_from').value = data.valid_from;
                document.getElementById('valid_until').value = data.valid_until;
                document.getElementById('status').value = data.status;
                document.getElementById('max_uses').value = data.max_uses;
                document.getElementById('min_order_amount').value = data.min_order_amount;
                document.getElementById('device_id').value = data.device_id || '';
                showModal('couponModal');
            } else {
                alert("Error loading data.");
            }
        }

        // --- Actions ---
        function promptDelete(id, code) {
            currentAction = { action: 'delete_coupon', id: id };
            document.getElementById('confirmTitle').innerText = 'Delete Coupon';
            document.getElementById('confirmMessage').innerHTML = `Are you sure you want to permanently delete the coupon <strong class="text-rose-500 font-mono">${code}</strong>?`;
            
            const icon = document.getElementById('confirmIcon');
            icon.className = 'w-16 h-16 rounded-full mx-auto mb-4 flex items-center justify-center text-3xl bg-rose-100 text-rose-500 shadow-inner';
            icon.innerHTML = '<i class="fas fa-trash-alt"></i>';
            
            const btn = document.getElementById('confirmBtnAction');
            btn.className = 'w-full py-3 rounded-xl font-bold text-white shadow-md transition-all active:scale-95 bg-rose-500 hover:bg-rose-600';
            btn.onclick = executeAction;
            
            showModal('confirmModal');
        }

        function showActivateModal() {
            currentAction = { action: 'activate_all' };
            document.getElementById('confirmTitle').innerText = 'Activate All Coupons';
            document.getElementById('confirmMessage').innerText = 'This will immediately set all unexpired coupons to Active status.';
            
            const icon = document.getElementById('confirmIcon');
            icon.className = 'w-16 h-16 rounded-full mx-auto mb-4 flex items-center justify-center text-3xl bg-emerald-100 text-emerald-500 shadow-inner';
            icon.innerHTML = '<i class="fas fa-check-double"></i>';
            
            const btn = document.getElementById('confirmBtnAction');
            btn.className = 'w-full py-3 rounded-xl font-bold text-white shadow-md transition-all active:scale-95 bg-emerald-500 hover:bg-emerald-600';
            btn.onclick = executeAction;
            
            showModal('confirmModal');
        }
        
        function showDeactivateModal() {
            currentAction = { action: 'deactivate_all' };
            document.getElementById('confirmTitle').innerText = 'Deactivate All Coupons';
            document.getElementById('confirmMessage').innerText = 'This will instantly pause ALL coupons from being used.';
            
            const icon = document.getElementById('confirmIcon');
            icon.className = 'w-16 h-16 rounded-full mx-auto mb-4 flex items-center justify-center text-3xl bg-rose-100 text-rose-500 shadow-inner';
            icon.innerHTML = '<i class="fas fa-ban"></i>';
            
            const btn = document.getElementById('confirmBtnAction');
            btn.className = 'w-full py-3 rounded-xl font-bold text-white shadow-md transition-all active:scale-95 bg-rose-500 hover:bg-rose-600';
            btn.onclick = executeAction;
            
            showModal('confirmModal');
        }

        function executeAction() {
            if(!currentAction) return;
            const btn = document.getElementById('confirmBtnAction');
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
            btn.disabled = true;

            const formData = new URLSearchParams();
            formData.append('action', currentAction.action);
            if(currentAction.id) formData.append('id', currentAction.id);
            formData.append('csrf_token', '<?php echo $_SESSION['csrf_token']; ?>');

            fetch('admin_discounts.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: formData.toString()
            })
            .then(res => res.json())
            .then(data => {
                if(data.success) {
                    window.location.reload();
                } else {
                    alert('Error: ' + data.error);
                }
            })
            .catch(() => alert('Request failed.'))
            .finally(() => { btn.disabled = false; closeModal('confirmModal'); });
        }

        // --- Form Submission ---
        document.getElementById('couponForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const btn = document.getElementById('modalSubmitBtn');
            const originalHTML = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Saving...';
            btn.disabled = true;

            const formData = new URLSearchParams(new FormData(this));

            fetch('admin_discounts.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: formData.toString()
            })
            .then(res => res.json())
            .then(data => {
                if(data.success) {
                    closeModal('couponModal');
                    if(document.getElementById('formAction').value === 'add_coupon') {
                        triggerConfetti();
                        setTimeout(() => window.location.reload(), 2000);
                    } else {
                        window.location.reload();
                    }
                } else {
                    alert('Error: ' + data.error);
                    btn.innerHTML = originalHTML;
                    btn.disabled = false;
                }
            })
            .catch(() => {
                alert('Request failed.');
                btn.innerHTML = originalHTML;
                btn.disabled = false;
            });
        });

        // --- Celebration Animation ---
        function triggerConfetti() {
            var duration = 2000;
            var animationEnd = Date.now() + duration;
            var defaults = { startVelocity: 30, spread: 360, ticks: 60, zIndex: 9999 };
            function randomInRange(min, max) { return Math.random() * (max - min) + min; }
            var interval = setInterval(function() {
              var timeLeft = animationEnd - Date.now();
              if (timeLeft <= 0) return clearInterval(interval);
              var particleCount = 50 * (timeLeft / duration);
              confetti(Object.assign({}, defaults, { particleCount, origin: { x: randomInRange(0.1, 0.3), y: Math.random() - 0.2 } }));
              confetti(Object.assign({}, defaults, { particleCount, origin: { x: randomInRange(0.7, 0.9), y: Math.random() - 0.2 } }));
            }, 250);
        }
    </script>
</body>
</html>