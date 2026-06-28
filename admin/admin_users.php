<?php
// --- 1. ERROR REPORTING & CONFIG ---
session_start();
ob_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

require_once 'db.php';
if (isset($conn) && $conn instanceof mysqli) {
    $conn->set_charset("utf8mb4");
}

$active_page = 'users';

// --- 2. AJAX ENDPOINTS ---
if ($_SERVER['REQUEST_METHOD'] == 'GET' && isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    
    // A) Paginated Users List
    if ($_GET['ajax'] == 'get_users_list') {
        $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
        $limit = 20;
        $offset = ($page - 1) * $limit;
        $search = isset($_GET['search']) ? trim($_GET['search']) : '';
        
        $where = "";
        $params = [];
        $types = "";
        
        if (!empty($search)) {
            $where = "WHERE u_name LIKE ? OR email LIKE ?";
            $searchParam = "%$search%";
            $params = [$searchParam, $searchParam];
            $types = "ss";
        }
        
        // Get total count
        $count_sql = "SELECT COUNT(*) as total FROM user $where";
        $stmt = $conn->prepare($count_sql);
        if (!empty($params) && $stmt) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $total = $stmt->get_result()->fetch_assoc()['total'];
        $stmt->close();
        
        // Get paginated users
        $sql = "SELECT user_id, u_name, email, phone_no, created_at FROM user $where ORDER BY user_id DESC LIMIT ?, ?";
        $stmt = $conn->prepare($sql);
        $types .= "ii";
        $params[] = $offset;
        $params[] = $limit;
        
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            
            // Bundle full profile data into the list to avoid secondary AJAX fetches
            foreach ($users as &$u) {
                $uid = $u['user_id'];
                
                // Addresses
                $addrStmt = $conn->prepare("SELECT * FROM address WHERE user_id = ? ORDER BY add_id DESC");
                if ($addrStmt) {
                    $addrStmt->bind_param("i", $uid);
                    $addrStmt->execute();
                    $u['addresses'] = $addrStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                    $addrStmt->close();
                } else {
                    $u['addresses'] = [];
                }
                
                // Counts
                $u['counts'] = ['orders' => 0, 'sells' => 0];
                
                $orderStmt = $conn->prepare("SELECT COUNT(*) as c FROM orders WHERE user_id = ?");
                if ($orderStmt) {
                    $orderStmt->bind_param("i", $uid);
                    $orderStmt->execute();
                    $u['counts']['orders'] = $orderStmt->get_result()->fetch_assoc()['c'];
                    $orderStmt->close();
                }
                
                $sellStmt = $conn->prepare("SELECT COUNT(*) as c FROM sell_requests WHERE user_id = ?");
                if ($sellStmt) {
                    $sellStmt->bind_param("i", $uid);
                    $sellStmt->execute();
                    $u['counts']['sells'] = $sellStmt->get_result()->fetch_assoc()['c'];
                    $sellStmt->close();
                }
            }
            
            echo json_encode([
                'success' => true,
                'users' => $users,
                'total' => $total,
                'page' => $page,
                'limit' => $limit
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => 'DB Error']);
        }
        exit;
    }
    
        // Removed single user details endpoint to bundle it directly into the list
}

// --- 3. AJAX POST (Mutations) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_user') {
    ob_end_clean(); 
    header('Content-Type: application/json');
    try {
        $uid = intval($_POST['user_id']);
        $stmt = $conn->prepare("DELETE FROM user WHERE user_id = ?");
        if($stmt) {
            $stmt->bind_param("i", $uid);
            $stmt->execute();
            echo json_encode(['success' => true, 'message' => "User deleted successfully."]);
        } else { throw new Exception("DB Error"); }
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

ob_end_flush();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Users | GadgetGo Admin</title>
    <!-- Map -->
    <script src="https://maps.googleapis.com/maps/api/js?key=AIzaSyCwLbZF2mGLhHynqS11w4WJ9zbLMTi_CME&callback=initMaps" async defer></script>
    <!-- Tailwind CSS -->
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
        body { background-color: #f5f5f7; color: #1d1d1f; -webkit-font-smoothing: antialiased; overflow-x: hidden; }
        
        .glass-panel { background: rgba(255, 255, 255, 0.75); backdrop-filter: saturate(200%) blur(24px); -webkit-backdrop-filter: saturate(200%) blur(24px); border: 1px solid rgba(0, 0, 0, 0.08); box-shadow: 0 10px 40px rgba(0,0,0,0.08); }
        
        /* Grid Cards */
        .glass-card { background: #ffffff; border-radius: 20px; border: 1px solid rgba(0,0,0,0.05); box-shadow: 0 4px 20px rgba(0,0,0,0.04); transition: transform 0.3s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.3s ease; }
        .glass-card:hover { transform: translateY(-4px); box-shadow: 0 12px 30px rgba(0,0,0,0.08); border-color: rgba(0,113,227,0.1); cursor: pointer; }
        
        /* Custom Scrollbar */
        .custom-scroll::-webkit-scrollbar { width: 6px; }
        .custom-scroll::-webkit-scrollbar-track { background: transparent; }
        .custom-scroll::-webkit-scrollbar-thumb { background: #d1d1d6; border-radius: 10px; }
        .custom-scroll::-webkit-scrollbar-thumb:hover { background: #a1a1a6; }

        /* Pagination Buttons */
        .page-btn { width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: 0.8rem; color: #86868b; transition: all 0.2s ease; cursor: pointer; border: 1px solid transparent; }
        .page-btn:hover:not(:disabled) { background: #e8e8ed; color: #1d1d1f; }
        .page-btn:disabled { opacity: 0.4; cursor: not-allowed; }

        /* View Toggle */
        .view-toggle { display: flex; background: #e8e8ed; border-radius: 99px; padding: 4px; box-shadow: inset 0 2px 4px rgba(0,0,0,0.05); }
        .view-btn { padding: 6px 16px; border-radius: 99px; font-size: 0.85rem; font-weight: 600; color: #86868b; transition: all 0.3s ease; cursor: pointer; }
        .view-btn.active { background: #ffffff; color: #1d1d1f; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }

        /* Table */
        .apple-table th { letter-spacing: 0.05em; border-bottom: 1px solid rgba(0,0,0,0.06); }
        .apple-table tr { transition: background-color 0.2s ease; cursor: pointer; }
        .apple-table tr:hover { background-color: #f9fafb; }
        .apple-table tr:last-child td { border-bottom: none; }

        /* Side Panel (Drawer) */
        .drawer-overlay { opacity: 0; visibility: hidden; transition: all 0.3s ease; }
        .drawer-overlay.active { opacity: 1; visibility: visible; }
        .drawer-content { transform: translateX(100%); transition: transform 0.4s cubic-bezier(0.16, 1, 0.3, 1); }
        .drawer-overlay.active .drawer-content { transform: translateX(0); }
        
        /* Standard Modals (Confirmations) */
        .modal-overlay { opacity: 0; visibility: hidden; transition: all 0.3s ease; }
        .modal-overlay.active { opacity: 1; visibility: visible; }
        .modal-content { transform: translateY(100%) scale(0.95); transition: transform 0.4s cubic-bezier(0.16, 1, 0.3, 1), opacity 0.4s ease; opacity: 0; }
        .modal-overlay.active .modal-content { transform: translateY(0) scale(1); opacity: 1; }
        
        #confirmModal .modal-content { transform: scale(0.9); transition: transform 0.3s ease; }
        #confirmModal.active .modal-content { transform: scale(1); }

        .addr-map { width: 100%; height: 200px; border-radius: 12px; pointer-events: auto; }
        
        .animate-fade-in { animation: fadeIn 0.3s ease-in-out; }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
    </style>
</head>
<body class="flex min-h-screen relative">
    
    <!-- Sidebar -->
    <?php include 'admin_sidebar.php'; ?>

    <div class="flex-1 ml-0 lg:ml-[280px] p-4 sm:p-6 lg:p-8 w-full transition-all duration-300">
        
        <!-- Header -->
        <header class="flex flex-col sm:flex-row sm:justify-between sm:items-end gap-4 mb-8">
            <div>
                <button onclick="window.toggleAdminSidebar && window.toggleAdminSidebar()" class="lg:hidden w-10 h-10 mb-4 rounded-full bg-white flex items-center justify-center text-slate-500 shadow-sm border border-slate-100">
                    <i class="fas fa-bars"></i>
                </button>
                <h1 class="text-3xl sm:text-4xl font-black tracking-tight text-apple-900 mb-2">Customers</h1>
                <p class="text-slate-500 font-medium flex items-center gap-2">
                    Manage accounts, addresses, and history. 
                    <span class="bg-apple-blue_light text-apple-blue text-xs font-bold px-2 py-0.5 rounded-md" id="totalUsersBadge">0 Total</span>
                </p>
            </div>
            
            <div class="flex flex-col sm:flex-row gap-4 sm:items-center">
                <!-- Search -->
                <div class="relative min-w-[260px]">
                    <i class="fas fa-search absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"></i>
                    <input type="text" id="userSearch" placeholder="Search name or email..." class="w-full pl-11 pr-4 py-3 bg-white border border-slate-200 rounded-full text-sm font-medium focus:outline-none focus:border-apple-blue focus:ring-4 focus:ring-apple-blue/10 transition-all shadow-sm">
                </div>
                
                <!-- View Toggle -->
                <div class="view-toggle self-start sm:self-auto shrink-0">
                    <button class="view-btn active" id="btnTableView" onclick="setView('table')"><i class="fas fa-list-ul mr-1.5"></i>Table</button>
                    <button class="view-btn" id="btnGridView" onclick="setView('grid')"><i class="fas fa-grid-2 mr-1.5 text-xs"></i><i class="fas fa-th-large mr-1.5"></i>Grid</button>
                </div>
            </div>
        </header>

        <!-- Loader -->
        <div id="mainLoader" class="hidden flex flex-col items-center justify-center py-20">
            <i class="fas fa-circle-notch fa-spin text-3xl text-apple-blue mb-3"></i>
            <p class="text-sm font-bold text-slate-400">Loading Directory...</p>
        </div>

        <!-- Content Area -->
        <div id="contentArea" class="animate-fade-in relative min-h-[400px]">
            
            <!-- Table View -->
            <div id="tableView" class="glass-panel rounded-3xl overflow-hidden mb-6 block">
                <div class="overflow-x-auto custom-scroll">
                    <table class="w-full text-left border-collapse apple-table whitespace-nowrap">
                        <thead>
                            <tr class="bg-slate-50/50">
                                <th class="px-6 py-4 text-xs font-bold text-slate-400 uppercase tracking-widest">ID</th>
                                <th class="px-6 py-4 text-xs font-bold text-slate-400 uppercase tracking-widest">Customer</th>
                                <th class="px-6 py-4 text-xs font-bold text-slate-400 uppercase tracking-widest">Email</th>
                                <th class="px-6 py-4 text-xs font-bold text-slate-400 uppercase tracking-widest">Phone</th>
                                <th class="px-6 py-4 text-xs font-bold text-slate-400 uppercase tracking-widest">Joined</th>
                                <th class="px-6 py-4 text-xs font-bold text-slate-400 uppercase tracking-widest text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody id="tableBody" class="bg-white">
                            <!-- Populated by JS -->
                        </tbody>
                    </table>
                </div>
            </div>
            
            <!-- Grid View -->
            <div id="gridView" class="hidden grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6 mb-6">
                <!-- Populated by JS -->
            </div>

            <!-- Empty State -->
            <div id="emptyState" class="hidden py-20 flex-col items-center justify-center text-center bg-white rounded-3xl border border-slate-100 shadow-sm">
                <div class="w-20 h-20 bg-slate-50 rounded-full flex items-center justify-center mb-4">
                    <i class="fas fa-search text-3xl text-slate-300"></i>
                </div>
                <h3 class="text-xl font-bold text-apple-900 mb-1">No customers found</h3>
                <p class="text-sm text-slate-500">Try adjusting your search criteria.</p>
            </div>

            <!-- Pagination Bar -->
            <div id="paginationBar" class="flex justify-between items-center bg-white border border-slate-100 rounded-2xl p-4 shadow-sm w-full">
                <span class="text-xs sm:text-sm font-bold text-slate-500" id="pageInfo">Showing 0 of 0</span>
                <div class="flex items-center gap-1" id="paginationBtns"></div>
            </div>

        </div>
    </div>

    <!-- ============================================== -->
    <!-- PROFILE DRAWER (SIDE PANEL) -->
    <!-- ============================================== -->
    <div id="profileModal" class="drawer-overlay fixed inset-0 z-[1000] flex justify-end bg-slate-900/60 backdrop-blur-sm">
        <!-- Right Side Panel -->
        <div class="drawer-content w-full sm:w-[480px] lg:w-[600px] h-full bg-white shadow-2xl flex flex-col relative overflow-hidden">
            
            <!-- Modal Loading Overlay -->
            <div id="modalLoader" class="absolute inset-0 bg-white/90 backdrop-blur-md z-50 flex flex-col items-center justify-center hidden">
                <i class="fas fa-circle-notch fa-spin text-4xl text-apple-blue mb-4"></i>
                <p class="font-bold text-slate-500">Loading Profile...</p>
            </div>

            <!-- Header / Cover -->
            <div class="p-6 sm:p-8 border-b border-slate-100 bg-slate-50/50 shrink-0 relative overflow-hidden flex justify-between items-start">
                <div class="absolute -right-20 -top-20 w-80 h-80 bg-apple-blue/10 rounded-full blur-3xl pointer-events-none"></div>
                
                <div class="flex items-center gap-4 sm:gap-5 relative z-10 w-full">
                    <div id="mInitial" class="w-16 h-16 sm:w-20 sm:h-20 rounded-[18px] sm:rounded-[24px] bg-gradient-to-br from-blue-500 to-indigo-600 text-white font-black text-2xl sm:text-3xl flex items-center justify-center shadow-lg shadow-blue-500/30 shrink-0">
                        A
                    </div>
                    <div class="flex-1 min-w-0">
                        <h2 id="mName" class="text-2xl sm:text-3xl font-black text-apple-900 tracking-tight mb-2 truncate">Customer Name</h2>
                        <div class="flex flex-wrap gap-2 text-[11px] sm:text-xs text-slate-600 font-medium">
                            <span class="flex items-center gap-1.5 bg-white px-2 py-1 rounded border border-slate-200 shadow-sm"><i class="fas fa-envelope text-slate-400"></i> <span id="mEmail" class="truncate max-w-[120px] sm:max-w-[200px]"></span></span>
                            <span class="flex items-center gap-1.5 bg-white px-2 py-1 rounded border border-slate-200 shadow-sm"><i class="fas fa-phone text-slate-400"></i> <span id="mPhone"></span></span>
                        </div>
                    </div>
                </div>

                <div class="flex flex-col gap-2 relative z-10 items-end ml-4 shrink-0">
                    <button onclick="closeModal('profileModal')" class="w-10 h-10 rounded-full bg-white border border-slate-200 text-slate-500 flex items-center justify-center hover:bg-slate-50 transition-colors shadow-sm mb-2"><i class="fas fa-times"></i></button>
                    <button onclick="promptDeleteUser()" class="w-10 h-10 bg-white border border-rose-200 text-rose-500 rounded-full flex items-center justify-center hover:bg-rose-50 transition-colors shadow-sm sm:w-auto sm:px-4 sm:py-2 sm:font-bold sm:text-xs sm:rounded-full">
                        <i class="fas fa-trash-alt"></i> <span class="hidden sm:inline sm:ml-2">Delete Account</span>
                    </button>
                </div>
            </div>

            <div class="overflow-y-auto custom-scroll flex-1 p-6 sm:p-8 bg-white">
                
                <!-- Activity Shortcuts -->
                <h3 class="text-xs font-bold text-slate-400 uppercase tracking-widest mb-4">Activity Shortcuts</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-8">
                    <button id="btnOrders" onclick="goToOrders()" class="flex items-center justify-between p-5 rounded-2xl border border-slate-200 bg-slate-50/50 hover:bg-white hover:border-apple-blue hover:shadow-lg hover:-translate-y-1 transition-all group">
                        <div class="flex items-center gap-4">
                            <div class="w-14 h-14 rounded-[16px] bg-apple-blue_light text-apple-blue flex items-center justify-center text-2xl shadow-inner"><i class="fas fa-shopping-bag"></i></div>
                            <div class="text-left">
                                <h4 class="font-bold text-apple-900 text-lg">View Orders</h4>
                                <p class="text-xs font-bold text-slate-500 mt-0.5"><span id="mCountOrders" class="text-apple-blue font-black">0</span> Total</p>
                            </div>
                        </div>
                        <i class="fas fa-chevron-right text-slate-300 group-hover:text-apple-blue transition-colors text-xl"></i>
                    </button>
                    
                    <button id="btnSells" onclick="goToSells()" class="flex items-center justify-between p-5 rounded-2xl border border-slate-200 bg-slate-50/50 hover:bg-white hover:border-emerald-500 hover:shadow-lg hover:-translate-y-1 transition-all group">
                        <div class="flex items-center gap-4">
                            <div class="w-14 h-14 rounded-[16px] bg-emerald-50 text-emerald-500 flex items-center justify-center text-2xl shadow-inner"><i class="fas fa-mobile-alt"></i></div>
                            <div class="text-left">
                                <h4 class="font-bold text-apple-900 text-lg">Sell Requests</h4>
                                <p class="text-xs font-bold text-slate-500 mt-0.5"><span id="mCountSells" class="text-emerald-500 font-black">0</span> Total</p>
                            </div>
                        </div>
                        <i class="fas fa-chevron-right text-slate-300 group-hover:text-emerald-500 transition-colors text-xl"></i>
                    </button>
                </div>

                <!-- Addresses -->
                <h3 class="text-xs font-bold text-slate-400 uppercase tracking-widest mb-4 flex items-center gap-2"><i class="fas fa-map-marker-alt"></i> Saved Addresses</h3>
                <div class="grid grid-cols-1 gap-6" id="mAddrsContainer">
                    <!-- JS Maps injected here -->
                </div>

            </div>
        </div>
    </div>

    <!-- Delete Confirm Modal -->
    <div id="confirmModal" class="modal-overlay fixed inset-0 z-[2000] flex items-center justify-center p-4 bg-black/40 backdrop-blur-md">
        <div class="modal-content w-full max-w-sm bg-white rounded-3xl shadow-2xl p-6 text-center border border-slate-100">
            <div class="w-16 h-16 rounded-full mx-auto mb-4 flex items-center justify-center text-3xl bg-rose-100 text-rose-500 shadow-inner">
                <i class="fas fa-user-times"></i>
            </div>
            <h3 class="text-xl font-black text-apple-900 mb-2 tracking-tight">Delete Account</h3>
            <p class="text-sm text-slate-500 mb-8 leading-relaxed" id="confirmMessage"></p>
            
            <div class="flex flex-col gap-3">
                <button id="confirmBtnAction" class="w-full py-3 rounded-xl font-bold text-white shadow-md transition-all active:scale-95 bg-rose-500 hover:bg-rose-600">Delete</button>
                <button onclick="closeModal('confirmModal')" class="w-full py-3 rounded-xl font-bold text-slate-500 hover:bg-slate-100 transition-colors">Cancel</button>
            </div>
        </div>
    </div>

    <!-- Toast Notification -->
    <div id="toast" class="fixed bottom-6 right-6 z-[4000] transform translate-y-24 opacity-0 transition-all duration-400 flex items-center gap-3 px-5 py-4 rounded-2xl shadow-2xl border bg-white pointer-events-none">
        <i id="tIcon" class="text-xl"></i>
        <p id="tMsg" class="text-sm font-bold text-slate-800"></p>
    </div>

    <!-- ============================================== -->
    <!-- LOGIC -->
    <!-- ============================================== -->
    <script>
        // State
        let currentPage = 1;
        let currentSearch = '';
        let currentView = 'table';
        let searchTimeout = null;
        let currentUser = null; 
        let isFetchingProfile = false;
        let currentTotalPages = 1;
        let globalUsersData = []; // Store bundled users here

        // UI Utils
        function showModal(id) { document.getElementById(id).classList.add('active'); }
        function closeModal(id) { document.getElementById(id).classList.remove('active'); }
        function showToast(msg, ok) {
            const t = document.getElementById('toast');
            document.getElementById('tMsg').innerText = msg;
            document.getElementById('tIcon').className = ok ? 'fas fa-check-circle text-emerald-500' : 'fas fa-exclamation-circle text-rose-500';
            t.className = `fixed bottom-6 right-6 z-[4000] flex items-center gap-3 px-5 py-4 rounded-2xl shadow-2xl border bg-white ${ok ? 'border-emerald-200' : 'border-rose-200'} transition-all duration-400 transform translate-y-0 opacity-100`;
            setTimeout(() => t.className = t.className.replace('translate-y-0 opacity-100', 'translate-y-24 opacity-0 pointer-events-none'), 3000);
        }

        // View Toggle
        function setView(view) {
            currentView = view;
            document.getElementById('btnTableView').classList.toggle('active', view === 'table');
            document.getElementById('btnGridView').classList.toggle('active', view === 'grid');
            
            document.getElementById('tableView').classList.toggle('hidden', view !== 'table');
            document.getElementById('gridView').classList.toggle('hidden', view !== 'grid');
            
            // Re-render based on data
            fetchUsers(true);
        }

        // Fetch paginated data
        function fetchUsers(isToggle = false) {
            if(!isToggle) {
                document.getElementById('mainLoader').classList.remove('hidden');
                document.getElementById('contentArea').classList.add('hidden');
            }
            
            fetch(`admin_users.php?ajax=get_users_list&page=${currentPage}&search=${encodeURIComponent(currentSearch)}`)
            .then(res => res.json())
            .then(data => {
                if(!data.success) return alert('Failed to fetch users.');
                
                globalUsersData = data.users;
                
                if(!isToggle) {
                    document.getElementById('mainLoader').classList.add('hidden');
                    document.getElementById('contentArea').classList.remove('hidden');
                }
                
                document.getElementById('totalUsersBadge').innerText = data.total + ' Total';
                
                if(data.users.length === 0) {
                    document.getElementById('tableView').classList.add('hidden');
                    document.getElementById('gridView').classList.add('hidden');
                    document.getElementById('paginationBar').classList.add('hidden');
                    document.getElementById('emptyState').classList.remove('hidden');
                    document.getElementById('emptyState').classList.add('flex');
                    return;
                }
                
                document.getElementById('emptyState').classList.add('hidden');
                document.getElementById('emptyState').classList.remove('flex');
                document.getElementById('paginationBar').classList.remove('hidden');
                
                if(currentView === 'table') document.getElementById('tableView').classList.remove('hidden');
                else document.getElementById('gridView').classList.remove('hidden');

                // Render Table
                let tHtml = '';
                data.users.forEach(u => {
                    const date = u.created_at ? new Date(u.created_at).toLocaleDateString('en-US', {month:'short', day:'numeric', year:'numeric'}) : '-';
                    tHtml += `
                    <tr onclick="openProfile(${u.user_id})" class="border-b border-slate-100 group">
                        <td class="px-6 py-4 font-mono text-xs font-bold text-slate-400">#${u.user_id}</td>
                        <td class="px-6 py-4">
                            <div class="flex items-center gap-3">
                                <div class="w-8 h-8 rounded-full bg-apple-blue_light text-apple-blue font-bold flex items-center justify-center text-xs shrink-0">${u.u_name.charAt(0).toUpperCase()}</div>
                                <span class="font-bold text-slate-800">${u.u_name}</span>
                            </div>
                        </td>
                        <td class="px-6 py-4 text-sm font-medium text-slate-500">${u.email}</td>
                        <td class="px-6 py-4 text-sm font-medium text-slate-500">${u.phone_no}</td>
                        <td class="px-6 py-4 text-sm font-medium text-slate-500">${date}</td>
                        <td class="px-6 py-4 text-right">
                            <button class="w-8 h-8 rounded-full bg-slate-50 text-slate-400 flex items-center justify-center group-hover:bg-apple-blue group-hover:text-white transition-colors shadow-sm"><i class="fas fa-chevron-right text-xs"></i></button>
                        </td>
                    </tr>`;
                });
                document.getElementById('tableBody').innerHTML = tHtml;

                // Render Grid
                let gHtml = '';
                data.users.forEach(u => {
                    const date = u.created_at ? new Date(u.created_at).toLocaleDateString('en-US', {month:'short', day:'numeric', year:'numeric'}) : '-';
                    gHtml += `
                    <div onclick="openProfile(${u.user_id})" class="glass-card p-6 flex flex-col group relative overflow-hidden">
                        <div class="absolute -right-4 -top-4 w-24 h-24 bg-apple-blue/5 rounded-full blur-2xl pointer-events-none group-hover:bg-apple-blue/10 transition-colors"></div>
                        <div class="flex justify-between items-start mb-4 relative z-10">
                            <div class="w-12 h-12 rounded-full bg-apple-blue_light text-apple-blue font-bold flex items-center justify-center text-lg shrink-0">${u.u_name.charAt(0).toUpperCase()}</div>
                            <span class="font-mono text-xs font-bold text-slate-300">#${u.user_id}</span>
                        </div>
                        <h3 class="text-lg font-black text-apple-900 truncate mb-1 relative z-10">${u.u_name}</h3>
                        <p class="text-xs text-slate-500 font-medium truncate mb-1 relative z-10"><i class="fas fa-envelope mr-1 opacity-50"></i> ${u.email}</p>
                        <p class="text-xs text-slate-500 font-medium truncate mb-4 relative z-10"><i class="fas fa-phone mr-1 opacity-50"></i> ${u.phone_no}</p>
                        
                        <div class="mt-auto pt-4 border-t border-slate-100 flex justify-between items-center relative z-10">
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-widest"><i class="far fa-calendar-alt mr-1"></i> ${date}</span>
                            <div class="w-6 h-6 rounded-full bg-slate-50 flex items-center justify-center text-slate-400 group-hover:bg-apple-blue group-hover:text-white transition-colors"><i class="fas fa-arrow-right text-[10px]"></i></div>
                        </div>
                    </div>`;
                });
                document.getElementById('gridView').innerHTML = gHtml;
                
                // Paginator logic
                const limit = data.limit;
                let totalPages = Math.ceil(data.total / limit);
                if (totalPages < 1) totalPages = 1;
                currentTotalPages = totalPages;
                
                const startIdx = (data.page - 1) * limit + 1;
                const endIdx = Math.min(startIdx + limit - 1, data.total);
                
                document.getElementById('pageInfo').innerText = `Showing ${startIdx}-${endIdx} of ${data.total}`;
                
                let pBtn = '';
                if(totalPages > 1) {
                    pBtn += `<button class="page-btn" onclick="changePage(-1)" ${data.page === 1 ? 'disabled' : ''}><i class="fas fa-chevron-left"></i></button>`;
                    pBtn += `<button class="page-btn" onclick="changePage(1)" ${data.page === totalPages ? 'disabled' : ''}><i class="fas fa-chevron-right"></i></button>`;
                }
                document.getElementById('paginationBtns').innerHTML = pBtn;
            })
            .catch(() => {
                document.getElementById('mainLoader').classList.add('hidden');
            });
        }

        function changePage(delta) {
            const newPage = currentPage + delta;
            if (newPage < 1 || newPage > currentTotalPages) return;
            currentPage = newPage;
            fetchUsers();
        }

        // Live Search Debounce
        document.getElementById('userSearch').addEventListener('input', (e) => {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                currentSearch = e.target.value.trim();
                currentPage = 1;
                fetchUsers();
            }, 300);
        });

        // 3. Open Profile Modal
        function openProfile(uid) {
            // Find user in locally loaded data
            const userObj = globalUsersData.find(u => Number(u.user_id) === Number(uid));
            if (!userObj) {
                alert('User data not found in current page.');
                return;
            }

            // Reset & Show Modal
            document.getElementById('mAddrsContainer').innerHTML = '';
            document.getElementById('modalLoader').classList.add('hidden'); // No loading needed!
            showModal('profileModal');
            
            currentUser = userObj;
            
            // Populate Header
            document.getElementById('mInitial').innerText = currentUser.u_name ? currentUser.u_name.charAt(0).toUpperCase() : 'U';
            document.getElementById('mName').innerText = currentUser.u_name || 'Unknown User';
            document.getElementById('mEmail').innerText = currentUser.email || 'No Email';
            document.getElementById('mPhone').innerText = currentUser.phone_no || 'No Phone';
            document.getElementById('mDate').innerText = currentUser.created_at ? new Date(currentUser.created_at).toLocaleDateString('en-US', {month:'long', day:'numeric', year:'numeric'}) : 'N/A';
            
            // Populate Shortcuts
            document.getElementById('mCountOrders').innerText = currentUser.counts ? currentUser.counts.orders : 0;
            document.getElementById('mCountSells').innerText = currentUser.counts ? currentUser.counts.sells : 0;
            
            // Populate Addresses
            const cont = document.getElementById('mAddrsContainer');
            if(!currentUser.addresses || currentUser.addresses.length === 0) {
                cont.innerHTML = `<div class="col-span-full p-8 text-center bg-slate-50/50 rounded-2xl border border-slate-100"><i class="fas fa-map-marked-alt text-3xl text-slate-300 mb-3"></i><p class="text-sm font-bold text-slate-400">No saved addresses.</p></div>`;
            } else {
                let aHtml = '';
                currentUser.addresses.forEach(a => {
                    aHtml += `
                    <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-sm flex flex-col hover:shadow-md transition-shadow">
                        <div class="flex items-start gap-4 mb-5">
                            <div class="w-12 h-12 rounded-[14px] bg-indigo-50 text-indigo-500 flex items-center justify-center shrink-0 shadow-inner text-xl"><i class="fas fa-home"></i></div>
                            <div>
                                <h4 class="font-bold text-apple-900 text-lg mb-1">${a.area || 'Address'}</h4>
                                <p class="text-sm text-slate-500 leading-relaxed font-medium">
                                    ${a.add1 || ''}<br>
                                    ${a.add2 ? a.add2+'<br>' : ''}
                                    <span class="inline-block mt-1 bg-slate-100 text-slate-600 px-2 py-0.5 rounded text-xs font-bold">PIN: ${a.pincode || 'N/A'}</span>
                                </p>
                            </div>
                        </div>
                        <!-- Map Container -->
                        <div class="relative mt-auto group">
                            <div class="addr-map border border-slate-100 bg-slate-50 shadow-inner overflow-hidden" data-lat="${a.latitude}" data-lng="${a.longitude}"></div>
                            <a href="https://www.google.com/maps/search/?api=1&query=${a.latitude},${a.longitude}" target="_blank" class="absolute bottom-3 right-3 bg-white/90 backdrop-blur text-apple-900 font-bold text-[10px] sm:text-xs px-3 py-1.5 sm:py-2 rounded-lg shadow-md border border-slate-200 hover:bg-apple-blue hover:text-white hover:border-apple-blue transition-colors flex items-center gap-2 opacity-100 sm:opacity-0 sm:group-hover:opacity-100">
                                <i class="fas fa-external-link-alt"></i> Open in Maps
                            </a>
                        </div>
                    </div>`;
                });
                cont.innerHTML = aHtml;
                
                // Initialize maps after injected to DOM
                setTimeout(initMaps, 100);
            }
        }

        function initMaps() {
            if(!window.google) return;
            document.querySelectorAll('.addr-map').forEach(div => {
                const lat = parseFloat(div.dataset.lat);
                const lng = parseFloat(div.dataset.lng);
                if (!isNaN(lat) && !isNaN(lng)) {
                    const center = { lat: lat, lng: lng };
                    // gestureHandling: 'none' locks the map completely!
                    const map = new google.maps.Map(div, { 
                        center: center, 
                        zoom: 15, 
                        disableDefaultUI: true,
                        gestureHandling: 'none', 
                        zoomControl: false
                    });
                    new google.maps.Marker({ position: center, map: map, animation: google.maps.Animation.DROP });
                }
            });
        }

        // Navigation
        function goToOrders() {
            if(currentUser) window.location.href = `admin_orders.php?user_id=${currentUser.user_id}`;
        }
        function goToSells() {
            if(currentUser) window.location.href = `admin_sell_requests.php?user_id=${currentUser.user_id}`;
        }

        // Delete User
        function promptDeleteUser() {
            document.getElementById('confirmMessage').innerHTML = `Are you sure you want to permanently delete <strong>${currentUser.u_name}</strong> and all their data?`;
            showModal('confirmModal');
        }
        
        document.getElementById('confirmBtnAction').onclick = function() {
            const ogHtml = this.innerHTML;
            this.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
            this.disabled = true;

            const formData = new URLSearchParams();
            formData.append('action', 'delete_user');
            formData.append('user_id', currentUser.user_id);

            fetch('admin_users.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: formData.toString() })
            .then(res => res.json())
            .then(data => {
                closeModal('confirmModal');
                showToast(data.message || data.error, data.success);
                if(data.success) {
                    closeModal('profileModal');
                    fetchUsers(); // Refresh list
                }
            })
            .catch(() => alert('Request failed.'))
            .finally(() => { this.innerHTML = ogHtml; this.disabled = false; });
        };

        // Init
        document.addEventListener('DOMContentLoaded', () => fetchUsers());
    </script>
</body>
</html>