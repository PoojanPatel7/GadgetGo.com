<?php
// =========================================================
// 1. CONFIGURATION, SESSION & DATABASE
// =========================================================
ob_start(); 
session_start();
ini_set('display_errors', 1); 
error_reporting(E_ALL);

require_once 'db.php'; 

$active_page = 'admin_sell_devices';

// Handle Delete Request
/*
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_request_id'])) {
    $del_id = intval($_POST['delete_request_id']);
    $conn->query("DELETE FROM sell_request_images WHERE request_id = $del_id");
    $conn->query("DELETE FROM sell_requests WHERE request_id = $del_id");
    header("Location: admin_sell_devices.php?msg=deleted");
    exit;
}
*/

// Fetch all devices from sell_requests
$sql = "SELECT sr.*, 
        b.brand_name, m.model_name, s.series_name, mv.ram, mv.rom, c.color_name,
        u.u_name, u.phone_no, u.email,
        a.add1, a.area, a.pincode,
        e.name as emp_name
        FROM sell_requests sr
        LEFT JOIN model_variants mv ON sr.variant_id = mv.variant_id
        LEFT JOIN models m ON mv.model_id = m.model_id
        LEFT JOIN series s ON m.series_id = s.series_id
        LEFT JOIN brands b ON s.brand_id = b.brand_id
        LEFT JOIN colors c ON sr.color_id = c.color_id
        LEFT JOIN user u ON sr.user_id = u.user_id
        LEFT JOIN address a ON sr.address_id = a.add_id
        LEFT JOIN employees e ON sr.employee_id = e.emp_id
        ORDER BY sr.created_at DESC";

$res = $conn->query($sql);
$devices = [];
if ($res) {
    while($row = $res->fetch_assoc()) {
        $req_id = $row['request_id'];
        
        // Use external script to load images to prevent PHP memory exhaustion
        $row['images'] = [
            'front' => 'get_sell_image.php?id=' . $req_id . '&type=front',
            'back' => 'get_sell_image.php?id=' . $req_id . '&type=back'
        ];
        
        $devices[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Device Condition Reports | GadgetGo Admin</title>
    
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        body { 
            font-family: 'Plus Jakarta Sans', sans-serif; 
            background-color: #f8fafc; 
        }
        
        /* Layout Variables */
        :root {
            --sb-width: 280px;
            --sb-width-collapsed: 92px;
        }

        .main-content {
            margin-left: var(--sb-width);
            transition: margin-left 0.4s cubic-bezier(0.2, 0.8, 0.2, 1);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        @media (max-width: 1024px) { .main-content { margin-left: var(--sb-width-collapsed); } }
        @media (max-width: 767px) { .main-content { margin-left: 0; } .mobile-toggle { display: block; } }

        .device-card {
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .device-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 24px -8px rgba(0,0,0,0.1);
        }
        
        .cond-badge {
            display: inline-flex;
            align-items: center;
            padding: 2px 8px;
            border-radius: 9999px;
            font-size: 0.65rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        .cond-good { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .cond-fair { background: #fef9c3; color: #854d0e; border: 1px solid #fef08a; }
        .cond-poor { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }

        .image-container {
            position: relative;
            width: 100%;
            padding-top: 100%; /* 1:1 Aspect Ratio */
            background: #f1f5f9;
            border-radius: 12px;
            overflow: hidden;
            border: 1px solid #e2e8f0;
        }
        .image-container img {
            position: absolute;
            top: 0; left: 0;
            width: 100%; height: 100%;
            object-fit: contain;
            padding: 1rem;
        }
        
        /* Modals */
        .modal-overlay { background-color: rgba(15, 23, 42, 0.7); backdrop-filter: blur(8px); }
        .modal-content { transition: all 0.3s cubic-bezier(0.34, 1.56, 0.64, 1); transform: scale(0.95); opacity: 0; }
        .modal-overlay.show .modal-content { transform: scale(1); opacity: 1; }

        /* Custom Scrollbar */
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    </style>
</head>
<body>

    <?php include 'admin_sidebar.php'; ?>

    <div class="main-content">
        <!-- Header -->
        <header class="bg-white/80 backdrop-blur-xl border-b border-slate-200/60 h-16 flex items-center justify-between px-4 sm:px-8 shrink-0 z-20 sticky top-0">
            <div class="flex items-center gap-3">
                <button id="mobileSidebarBtn" class="md:hidden text-slate-500 hover:text-blue-600 p-2 rounded-lg bg-slate-50 border border-slate-100 transition-colors">
                    <i class="fas fa-bars text-xl"></i>
                </button>
                <div class="flex flex-col">
                    <h2 class="text-lg font-bold text-slate-800 tracking-tight">Device Condition Reports</h2>
                    <p class="text-[10px] font-semibold text-slate-500 uppercase tracking-wider hidden sm:block">Full details of customer submitted devices</p>
                </div>
            </div>
        </header>

        <!-- Main Content -->
        <main class="flex-1 p-4 sm:p-8 pb-24">
            
            <!-- Top Controls -->
            <div class="mb-6 bg-white p-4 rounded-2xl border border-slate-200 shadow-sm space-y-4">
                
                <!-- Search Section -->
                <div class="relative w-full">
                    <i class="fas fa-search absolute left-4 top-1/2 -translate-y-1/2 text-slate-400 z-20"></i>
                    <input type="text" id="searchInput" autocomplete="off" placeholder="Search by ID, Customer Name, Phone, or Device Model..." class="w-full pl-11 pr-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition-all relative z-10">
                    
                    <!-- Custom Suggestions Dropdown -->
                    <div id="searchSuggestions" class="hidden absolute left-0 right-0 top-full mt-2 bg-white border border-slate-200 rounded-xl shadow-2xl z-[60] max-h-64 overflow-y-auto overflow-x-hidden">
                        <ul id="suggestionList" class="py-2"></ul>
                    </div>
                </div>
                
                <!-- Filters & Sort Section (Separate) -->
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 pt-4 border-t border-slate-100">
                    <div class="flex items-center gap-2">
                        <i class="fas fa-filter text-slate-400 mr-1"></i>
                        <span class="text-xs font-bold text-slate-500 uppercase tracking-wider mr-2">Filter By:</span>
                        <!-- Status Filters -->
                        <div class="flex gap-1 bg-slate-100 p-1 rounded-xl overflow-x-auto">
                            <button class="filter-btn px-4 py-1.5 bg-white text-blue-600 font-bold text-xs rounded-lg shadow-sm whitespace-nowrap transition shrink-0" data-filter="all">All Status</button>
                            <button class="filter-btn px-4 py-1.5 text-slate-500 font-bold text-xs rounded-lg hover:bg-slate-50 hover:text-slate-700 whitespace-nowrap transition shrink-0" data-filter="Pending">Pending</button>
                            <button class="filter-btn px-4 py-1.5 text-slate-500 font-bold text-xs rounded-lg hover:bg-slate-50 hover:text-slate-700 whitespace-nowrap transition shrink-0" data-filter="Picked Up">Completed</button>
                        </div>
                    </div>

                    <div class="flex items-center gap-3 w-full sm:w-auto">
                        <i class="fas fa-sort text-slate-400"></i>
                        <!-- Sorting -->
                        <select id="sortSelect" class="bg-slate-50 border border-slate-200 text-slate-700 text-xs font-bold rounded-xl px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500/20 transition cursor-pointer w-full sm:w-auto">
                            <option value="newest">Sort: Newest First</option>
                            <option value="oldest">Sort: Oldest First</option>
                            <option value="price-high">Price: High to Low</option>
                            <option value="price-low">Price: Low to High</option>
                        </select>
                    </div>
                </div>
            </div>

            <?php 
                $unique_devices = array_unique(array_map(function($d) { return $d['brand_name'] . ' ' . $d['model_name']; }, $devices));
                $unique_customers = array_unique(array_column($devices, 'u_name'));
            ?>
                


            <?php if (isset($_GET['msg']) && $_GET['msg'] === 'deleted'): ?>
            <div class="mb-6 bg-emerald-50 border border-emerald-200 text-emerald-700 px-4 py-3 rounded-xl text-sm font-bold flex items-center justify-between">
                <div><i class="fas fa-check-circle mr-2"></i> Sell Request successfully deleted!</div>
                <button onclick="this.parentElement.remove()"><i class="fas fa-times"></i></button>
            </div>
            <?php endif; ?>

            <?php if (empty($devices)): ?>
                <div class="bg-white rounded-2xl border border-slate-200 p-12 text-center shadow-sm">
                    <div class="w-20 h-20 bg-slate-50 rounded-full flex items-center justify-center mx-auto mb-4 border border-slate-100">
                        <i class="fas fa-mobile-screen text-3xl text-slate-300"></i>
                    </div>
                    <h3 class="text-xl font-bold text-slate-800 mb-2">No Devices Found</h3>
                    <p class="text-slate-500">There are currently no sell requests in the system.</p>
                </div>
            <?php else: ?>
                <?php
                // Condition color mappers defined once outside the loop
                function condClass($val) {
                    $val = strtolower((string)$val);
                    if (strpos($val, 'good') !== false || strpos($val, 'intact') !== false || strpos($val, 'working') !== false || strpos($val, 'no scratch') !== false || strpos($val, 'above') !== false || strpos($val, 'yes') !== false) return 'cond-good';
                    if (strpos($val, 'fair') !== false || strpos($val, 'minor') !== false || strpos($val, 'some') !== false || strpos($val, '50-80') !== false) return 'cond-fair';
                    return 'cond-poor';
                }
                ?>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6" id="deviceGrid">
                    <?php foreach($devices as $d): 
                        $fullName = $d['brand_name'] . ' ' . $d['series_name'] . ' ' . $d['model_name'];
                        
                        // Fallback image logic
                        $frontImg = $d['images']['front'] ?: 'https://via.placeholder.com/300?text=No+Front+Image';
                        $backImg = $d['images']['back'] ?: 'https://via.placeholder.com/300?text=No+Back+Image';
                        
                        // Condition color mappers moved outside loop
                        
                        $statusColor = $d['logistics_status'] === 'Pending' ? 'bg-amber-100 text-amber-700 border-amber-200' : ($d['logistics_status'] === 'Picked Up' ? 'bg-emerald-100 text-emerald-700 border-emerald-200' : 'bg-blue-100 text-blue-700 border-blue-200');
                    ?>
                    <div class="device-card bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden flex flex-col" data-search="<?php echo htmlspecialchars(strtolower($d['request_id'].' '.$fullName.' '.$d['u_name'].' '.$d['phone_no'].' '.$d['email']), ENT_QUOTES, 'UTF-8'); ?>" data-status="<?php echo htmlspecialchars($d['logistics_status'], ENT_QUOTES, 'UTF-8'); ?>" data-price="<?php echo $d['final_agreed_price']; ?>" data-date="<?php echo strtotime($d['created_at']); ?>">
                        
                        <div class="p-4 border-b border-slate-100 bg-slate-50/50 flex justify-between items-center relative">
                            <span class="font-mono text-xs font-bold text-slate-500 px-2 py-1 bg-white border border-slate-200 rounded-md shadow-sm">REQ #<?php echo $d['request_id']; ?></span>
                            <span class="text-[9px] font-bold uppercase tracking-wider px-2 py-1 rounded-md border <?php echo $statusColor; ?>"><?php echo $d['logistics_status']; ?></span>
                        </div>

                        <div class="p-5 flex-1">
                            <div class="flex gap-4 mb-4">
                                <div class="w-20 shrink-0">
                                    <div class="image-container cursor-pointer" onclick="openGallery('<?php echo $frontImg; ?>', '<?php echo $backImg; ?>')">
                                        <img src="<?php echo $frontImg; ?>" alt="Front">
                                        <div class="absolute bottom-1 right-1 bg-slate-800/70 text-white text-[8px] px-1.5 py-0.5 rounded backdrop-blur-sm font-bold"><i class="fas fa-images"></i> 2</div>
                                    </div>
                                </div>
                                <div class="flex-1">
                                    <h3 class="font-bold text-slate-800 text-base leading-tight mb-1"><?php echo htmlspecialchars($fullName); ?></h3>
                                    <p class="text-[10px] font-semibold text-slate-500 uppercase tracking-wider mb-2"><?php echo $d['ram']; ?> / <?php echo $d['rom']; ?> • <?php echo $d['color_name']; ?></p>
                                    
                                    <div class="bg-slate-50 border border-slate-100 rounded-lg p-2 flex flex-col gap-1.5">
                                        <div class="flex justify-between items-center">
                                            <p class="text-[9px] text-slate-400 font-bold uppercase tracking-wider">Est. Price</p>
                                            <p class="text-slate-500 font-bold text-[11px] line-through">₹<?php echo number_format((float)$d['best_price']); ?></p>
                                        </div>
                                        <div class="flex justify-between items-center">
                                            <p class="text-[9px] text-blue-400 font-bold uppercase tracking-wider">Agreed Value</p>
                                            <p class="text-blue-600 font-bold text-[11px]">₹<?php echo number_format((float)$d['final_agreed_price']); ?></p>
                                        </div>
                                        <div class="flex justify-between items-center border-t border-slate-200 pt-1.5 mt-0.5">
                                            <p class="text-[9px] text-emerald-500 font-bold uppercase tracking-wider">Payout <span class="text-[8px] bg-emerald-100 text-emerald-600 px-1 py-0.5 rounded ml-1">+2%</span></p>
                                            <p class="text-emerald-600 font-black text-sm">₹<?php echo number_format(round((float)$d['final_agreed_price'] * 1.02)); ?></p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Conditions Grid -->
                            <div class="grid grid-cols-2 gap-2 mt-4">
                                <div class="bg-slate-50 rounded-lg p-2 border border-slate-100">
                                    <p class="text-[8px] text-slate-400 font-bold uppercase mb-1">Body</p>
                                    <span class="cond-badge <?php echo condClass($d['body_condition']); ?>"><?php echo $d['body_condition']; ?></span>
                                </div>
                                <div class="bg-slate-50 rounded-lg p-2 border border-slate-100">
                                    <p class="text-[8px] text-slate-400 font-bold uppercase mb-1">Screen</p>
                                    <span class="cond-badge <?php echo condClass($d['screen_condition']); ?>"><?php echo $d['screen_condition']; ?></span>
                                </div>
                                <div class="bg-slate-50 rounded-lg p-2 border border-slate-100">
                                    <p class="text-[8px] text-slate-400 font-bold uppercase mb-1">Battery Health</p>
                                    <span class="cond-badge <?php echo condClass($d['battery_life']); ?>"><?php echo $d['battery_life']; ?></span>
                                </div>
                                <div class="bg-slate-50 rounded-lg p-2 border border-slate-100">
                                    <p class="text-[8px] text-slate-400 font-bold uppercase mb-1">Overall</p>
                                    <span class="cond-badge <?php echo condClass($d['device_condition']); ?>"><?php echo $d['device_condition']; ?></span>
                                </div>
                            </div>
                        </div>

                        <div class="p-4 border-t border-slate-100 bg-slate-50 flex justify-between items-center">
                            <div class="flex items-center gap-2">
                                <div class="w-6 h-6 rounded-full bg-blue-100 text-blue-600 flex items-center justify-center text-[10px] font-bold shrink-0">
                                    <?php echo htmlspecialchars(strtoupper(substr($d['u_name'], 0, 1))); ?>
                                </div>
                                <div class="truncate">
                                    <p class="text-xs font-bold text-slate-700 truncate max-w-[120px]"><?php echo htmlspecialchars($d['u_name']); ?></p>
                                </div>
                            </div>
                            <button onclick="viewFullReport(<?php echo htmlspecialchars(json_encode($d), ENT_QUOTES, 'UTF-8'); ?>)" class="text-xs font-bold text-blue-600 hover:text-blue-800 transition">View Report <i class="fas fa-arrow-right text-[10px] ml-1"></i></button>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </main>
    </div>

    <!-- Image Gallery Modal -->
    <div id="galleryModal" class="hidden fixed inset-0 modal-overlay z-[100] flex items-center justify-center p-4">
        <div class="modal-content bg-white rounded-2xl w-full max-w-2xl overflow-hidden shadow-2xl relative">
            <div class="absolute top-4 right-4 z-10">
                <button onclick="closeGallery()" class="w-8 h-8 bg-white/80 backdrop-blur rounded-full flex items-center justify-center text-slate-800 hover:bg-red-50 hover:text-red-600 shadow-sm transition"><i class="fas fa-times"></i></button>
            </div>
            <div class="flex border-b border-slate-100">
                <button onclick="switchTab('front')" id="tab-front" class="flex-1 py-4 text-sm font-bold text-blue-600 border-b-2 border-blue-600 bg-blue-50/50">Front Side</button>
                <button onclick="switchTab('back')" id="tab-back" class="flex-1 py-4 text-sm font-bold text-slate-500 hover:text-slate-800 hover:bg-slate-50">Back Side</button>
            </div>
            <div class="p-8 bg-slate-50 flex items-center justify-center min-h-[400px]">
                <img id="galleryImg" src="" class="max-h-[500px] max-w-full object-contain drop-shadow-xl rounded-lg">
            </div>
        </div>
    </div>

    <!-- Full Report Modal -->
    <div id="reportModal" class="hidden fixed inset-0 modal-overlay z-[90] flex items-center justify-center p-4 sm:p-8">
        <div class="modal-content bg-white rounded-3xl w-full max-w-4xl max-h-[90vh] flex flex-col shadow-2xl">
            <div class="p-6 border-b border-slate-100 flex justify-between items-center bg-slate-50/50 rounded-t-3xl shrink-0">
                <div>
                    <h3 class="text-xl font-bold text-slate-800">Comprehensive Device Report</h3>
                    <p class="text-xs font-semibold text-slate-500 uppercase mt-1">Request <span id="reportReqId" class="text-blue-600"></span> • Created on <span id="reportDate"></span></p>
                </div>
                <div class="flex items-center gap-3">
                    <!-- <button onclick="openDeleteConfirm()" class="w-10 h-10 bg-white border border-slate-200 rounded-full flex items-center justify-center text-red-500 hover:bg-red-50 hover:border-red-200 transition shadow-sm group relative">
                        <i class="fas fa-trash-alt"></i>
                        <span class="absolute -bottom-8 bg-slate-800 text-white text-[10px] px-2 py-1 rounded opacity-0 group-hover:opacity-100 transition whitespace-nowrap">Delete Request</span>
                    </button> -->
                    <button onclick="closeReport()" class="w-10 h-10 bg-white border border-slate-200 rounded-full flex items-center justify-center text-slate-500 hover:bg-slate-100 transition shadow-sm"><i class="fas fa-times"></i></button>
                </div>
            </div>
            
            <div class="p-6 overflow-y-auto flex-1 bg-white">
                
                <!-- Top Section: Device & Financials -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
                    <div class="bg-slate-50 rounded-2xl p-6 border border-slate-100 flex flex-col justify-center">
                        <div class="flex items-start gap-4 mb-4">
                            <div>
                                <h4 class="text-xl font-bold text-slate-800 leading-tight mb-1"><span id="reportBrandSeries" class="font-normal text-slate-600"></span> <span id="reportModel"></span></h4>
                                <p class="text-xs font-bold text-slate-500 mt-2"><span id="reportRamRom" class="bg-slate-200/50 px-2 py-1 rounded text-[11px]"></span> • <span id="reportColor"></span></p>
                            </div>
                        </div>
                        <div class="flex gap-4">
                            <div class="w-24 h-24 bg-white rounded-xl border border-slate-200 flex flex-col items-center justify-center shadow-sm p-2 relative cursor-pointer hover:border-blue-300 transition group" onclick="openGallery(document.getElementById('reportFrontImg').src, document.getElementById('reportBackImg').src, 'front')">
                                <span class="absolute top-1 left-2 text-[8px] font-bold text-slate-400 uppercase tracking-widest">Front</span>
                                <i class="fas fa-search-plus absolute opacity-0 group-hover:opacity-100 text-blue-500 bg-white/80 p-1.5 rounded-full shadow-sm transition"></i>
                                <img id="reportFrontImg" class="w-full h-full object-contain mt-2">
                            </div>
                            <div class="w-24 h-24 bg-white rounded-xl border border-slate-200 flex flex-col items-center justify-center shadow-sm p-2 relative cursor-pointer hover:border-blue-300 transition group" onclick="openGallery(document.getElementById('reportFrontImg').src, document.getElementById('reportBackImg').src, 'back')">
                                <span class="absolute top-1 left-2 text-[8px] font-bold text-slate-400 uppercase tracking-widest">Back</span>
                                <i class="fas fa-search-plus absolute opacity-0 group-hover:opacity-100 text-blue-500 bg-white/80 p-1.5 rounded-full shadow-sm transition"></i>
                                <img id="reportBackImg" class="w-full h-full object-contain mt-2">
                            </div>
                        </div>
                    </div>

                    <div class="bg-gradient-to-br from-slate-800 to-slate-900 rounded-2xl p-6 shadow-lg relative overflow-hidden text-white flex flex-col justify-center">
                        <div class="absolute -right-6 -top-6 w-24 h-24 bg-white/5 rounded-full blur-xl"></div>
                        <div class="flex justify-between items-start mb-2 relative z-10">
                            <div>
                                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Final Agreed Value</p>
                                <h4 class="text-3xl font-black" id="reportPrice"></h4>
                                <p class="text-[10px] text-slate-400 mt-1">Initial Est: <span id="reportEstPrice"></span></p>
                            </div>
                            <div class="bg-emerald-500/20 border border-emerald-500/30 px-3 py-1.5 rounded-xl text-right">
                                <p class="text-[9px] font-bold text-emerald-400 uppercase tracking-wider mb-0.5"><i class="fas fa-gift mr-1"></i>2% Bonus</p>
                                <p class="text-sm font-black text-emerald-300" id="reportBonus"></p>
                            </div>
                        </div>
                        <div class="border-t border-white/10 pt-3 mt-1 relative z-10 flex justify-between items-end">
                            <p class="text-xs font-bold text-slate-300 uppercase tracking-wider">Total Final Payout</p>
                            <h4 class="text-2xl font-black text-emerald-400" id="reportTotalPayout"></h4>
                        </div>
                    </div>
                </div>

                <!-- Middle Section: Customer & Agent -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
                    <div>
                        <h5 class="text-sm font-bold text-slate-800 mb-3 flex items-center gap-2"><i class="fas fa-user text-blue-500"></i> Customer Details</h5>
                        <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm space-y-3">
                            <div class="flex justify-between"><span class="text-xs text-slate-500">Name</span><span class="text-xs font-bold text-slate-800" id="rCustName"></span></div>
                            <div class="flex justify-between"><span class="text-xs text-slate-500">Phone</span><span class="text-xs font-bold text-slate-800" id="rCustPhone"></span></div>
                            <div class="flex justify-between"><span class="text-xs text-slate-500">Email</span><span class="text-xs font-bold text-slate-800" id="rCustEmail"></span></div>
                            <div class="pt-2 border-t border-slate-100 flex justify-between items-start"><span class="text-xs text-slate-500">Address</span><span class="text-xs font-bold text-slate-800 text-right max-w-[60%]" id="rCustAddress"></span></div>
                        </div>
                    </div>
                    <div>
                        <h5 class="text-sm font-bold text-slate-800 mb-3 flex items-center gap-2"><i class="fas fa-truck-fast text-blue-500"></i> Logistics & Status</h5>
                        <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm space-y-3">
                            <div class="flex justify-between items-center"><span class="text-xs text-slate-500">Logistics</span><span class="text-[10px] font-bold uppercase px-2 py-1 rounded" id="rLogStatus"></span></div>
                            <div class="flex justify-between items-center"><span class="text-xs text-slate-500">Payout Status</span><span class="text-[10px] font-bold uppercase px-2 py-1 rounded" id="rPayStatus"></span></div>
                            <div class="flex justify-between"><span class="text-xs text-slate-500">Payment Method</span><span class="text-xs font-bold text-slate-800" id="rPayMethod"></span></div>
                            <div class="pt-2 border-t border-slate-100 flex justify-between items-center"><span class="text-xs text-slate-500">Assigned Agent</span><a href="admin_emp.php" class="text-xs font-bold text-blue-600 hover:text-blue-800 transition underline underline-offset-2 flex items-center gap-1" id="rAgent"></a></div>
                        </div>
                    </div>
                </div>

                <!-- Bottom Section: Detailed Condition Check -->
                <h5 class="text-sm font-bold text-slate-800 mb-3 flex items-center gap-2"><i class="fas fa-clipboard-check text-blue-500"></i> 30-Point Condition Declaration</h5>
                <div class="bg-slate-50 border border-slate-200 rounded-2xl p-6 shadow-inner">
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-y-6 gap-x-4" id="rConditionsGrid">
                        <!-- Filled by JS -->
                    </div>

                    <div class="mt-6 pt-6 border-t border-slate-200">
                        <p class="text-xs font-bold text-slate-500 mb-2">Reason for selling</p>
                        <p class="text-sm text-slate-700 italic bg-white p-4 rounded-xl border border-slate-200 shadow-sm" id="rReason"></p>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal
    <div id="deleteModal" class="hidden fixed inset-0 modal-overlay z-[110] flex items-center justify-center p-4">
        <div class="modal-content bg-white rounded-3xl w-full max-w-2xl overflow-hidden shadow-2xl relative flex flex-col max-h-[90vh]">
            <div class="p-6 border-b border-red-100 bg-red-50/50 flex justify-between items-center shrink-0">
                <div class="flex items-center gap-4">
                    <div class="w-12 h-12 bg-red-100 text-red-500 rounded-full flex items-center justify-center text-xl shadow-inner border border-red-200">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                    <div>
                        <h3 class="text-xl font-black text-slate-800">Confirm Deletion</h3>
                        <p class="text-xs text-red-500 font-bold uppercase tracking-wider">Warning: This action is irreversible</p>
                    </div>
                </div>
                <button type="button" onclick="closeDeleteConfirm()" class="w-8 h-8 flex items-center justify-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-600 transition"><i class="fas fa-times"></i></button>
            </div>
            
            <div class="p-6 overflow-y-auto flex-1 bg-white">
                <p class="text-sm font-bold text-slate-700 mb-4">You are about to permanently delete <strong id="delReqName" class="text-blue-600"></strong>. The following complete record will be erased:</p>
                
                <div class="space-y-4">
                    <div class="bg-slate-50 border border-slate-200 rounded-xl p-4">
                        <h5 class="text-xs font-black text-slate-800 uppercase tracking-wider mb-3 border-b border-slate-200 pb-2"><i class="fas fa-user text-slate-400 mr-2"></i>Customer Information</h5>
                        <div class="grid grid-cols-2 gap-2 text-sm">
                            <div class="text-slate-500">Name: <span id="delCName" class="font-bold text-slate-800"></span></div>
                            <div class="text-slate-500">Phone: <span id="delCPhone" class="font-bold text-slate-800"></span></div>
                            <div class="text-slate-500 col-span-2">Address: <span id="delCAddress" class="font-bold text-slate-800"></span></div>
                        </div>
                    </div>

                    <div class="bg-slate-50 border border-slate-200 rounded-xl p-4">
                        <h5 class="text-xs font-black text-slate-800 uppercase tracking-wider mb-3 border-b border-slate-200 pb-2"><i class="fas fa-mobile-screen text-slate-400 mr-2"></i>Device & Conditions</h5>
                        <div class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                            <div class="text-slate-500">Device: <span id="delDevice" class="font-bold text-slate-800"></span></div>
                            <div class="text-slate-500">Specs: <span id="delSpecs" class="font-bold text-slate-800"></span></div>
                            <div class="text-slate-500">Screen: <span id="delScreen" class="font-bold text-slate-800"></span></div>
                            <div class="text-slate-500">Body: <span id="delBody" class="font-bold text-slate-800"></span></div>
                            <div class="text-slate-500">Battery Health: <span id="delBattLife" class="font-bold text-slate-800"></span></div>
                            <div class="text-slate-500">Overall: <span id="delOverall" class="font-bold text-slate-800"></span></div>
                        </div>
                    </div>

                    <div class="bg-slate-50 border border-slate-200 rounded-xl p-4">
                        <h5 class="text-xs font-black text-slate-800 uppercase tracking-wider mb-3 border-b border-slate-200 pb-2"><i class="fas fa-wallet text-slate-400 mr-2"></i>Financial & Logistics</h5>
                        <div class="grid grid-cols-2 gap-2 text-sm">
                            <div class="text-slate-500">Agreed Price: <span id="delPrice" class="font-black text-emerald-600"></span></div>
                            <div class="text-slate-500">Payment: <span id="delPayment" class="font-bold text-slate-800"></span></div>
                            <div class="text-slate-500">Logistics: <span id="delLogistics" class="font-bold text-slate-800"></span></div>
                            <div class="text-slate-500">Images: <span class="font-bold text-slate-800">2 High-Res Images</span></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="p-6 border-t border-slate-100 bg-slate-50 shrink-0">
                <form method="POST" class="flex gap-3">
                    <input type="hidden" name="delete_request_id" id="deleteReqIdInput">
                    <button type="button" onclick="closeDeleteConfirm()" class="flex-1 py-3 bg-white border border-slate-200 text-slate-600 font-bold rounded-xl hover:bg-slate-100 transition">Cancel</button>
                    <button type="submit" class="flex-1 py-3 bg-red-600 text-white font-bold rounded-xl hover:bg-red-700 shadow-lg shadow-red-500/30 transition flex items-center justify-center gap-2">
                        <i class="fas fa-trash-alt"></i> Yes, Permanently Delete
                    </button>
                </form>
            </div>
        </div>
    </div>
    -->

    <script>
        // Filtering, Search & Sort
        const searchInput = document.getElementById('searchInput');
        const filterBtns = document.querySelectorAll('.filter-btn');
        const sortSelect = document.getElementById('sortSelect');
        const deviceGrid = document.getElementById('deviceGrid');
        let cards = Array.from(document.querySelectorAll('.device-card'));

        let currentFilter = 'all';
        let currentSearch = '';
        let currentSort = 'newest';

        // Custom Search Suggestions
        const uniqueDevices = <?php echo json_encode(array_values($unique_devices)); ?>;
        const uniqueCustomers = <?php echo json_encode(array_values($unique_customers)); ?>;
        const allSuggestions = [...uniqueDevices, ...uniqueCustomers];
        
        searchInput.addEventListener('input', (e) => {
            currentSearch = e.target.value.toLowerCase();
            
            // Handle Custom Suggestion Dropdown
            const suggestionList = document.getElementById('suggestionList');
            const searchSuggestions = document.getElementById('searchSuggestions');
            suggestionList.innerHTML = '';
            
            if (currentSearch.length > 0) {
                const matches = allSuggestions.filter(s => s.toLowerCase().includes(currentSearch)).slice(0, 8);
                if (matches.length > 0) {
                    matches.forEach(m => {
                        const li = document.createElement('li');
                        li.className = 'px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-blue-50 hover:text-blue-700 cursor-pointer transition flex items-center gap-2';
                        li.innerHTML = `<i class="fas fa-search text-slate-300 text-xs"></i> ${m}`;
                        li.onclick = () => {
                            searchInput.value = m;
                            currentSearch = m.toLowerCase();
                            searchSuggestions.classList.add('hidden');
                            applyFilters();
                        };
                        suggestionList.appendChild(li);
                    });
                    searchSuggestions.classList.remove('hidden');
                } else {
                    searchSuggestions.classList.add('hidden');
                }
            } else {
                searchSuggestions.classList.add('hidden');
            }

            applyFilters();
        });

        // Hide suggestions if clicking outside
        document.addEventListener('click', (e) => {
            if (!e.target.closest('#searchInput') && !e.target.closest('#searchSuggestions')) {
                document.getElementById('searchSuggestions').classList.add('hidden');
            }
        });

        function applyFilters() {
            // Sort ALL cards first to maintain consistent DOM order
            cards.sort((a, b) => {
                if (currentSort === 'newest') return parseInt(b.dataset.date) - parseInt(a.dataset.date);
                if (currentSort === 'oldest') return parseInt(a.dataset.date) - parseInt(b.dataset.date);
                if (currentSort === 'price-high') return parseInt(b.dataset.price) - parseInt(a.dataset.price);
                if (currentSort === 'price-low') return parseInt(a.dataset.price) - parseInt(b.dataset.price);
                return 0;
            });

            // Apply visibility and re-append in sorted order
            cards.forEach(card => {
                const text = card.dataset.search;
                const status = card.dataset.status;
                const matchesSearch = currentSearch === '' || text.includes(currentSearch);
                const matchesFilter = currentFilter === 'all' || status === currentFilter;
                
                if(matchesSearch && matchesFilter) {
                    card.style.display = '';
                } else {
                    card.style.display = 'none';
                }
                
                deviceGrid.appendChild(card);
            });
        }

        sortSelect.addEventListener('change', (e) => {
            currentSort = e.target.value;
            applyFilters();
        });

        filterBtns.forEach(btn => {
            btn.addEventListener('click', () => {
                filterBtns.forEach(b => {
                    b.classList.remove('bg-blue-600', 'text-white', 'shadow-md', 'shadow-blue-500/20');
                    b.classList.add('bg-white', 'text-slate-600');
                    if (b.dataset.filter !== 'all') {
                        b.classList.replace('text-white', 'text-slate-500');
                    }
                });
                
                if (btn.dataset.filter === 'all') {
                    btn.classList.add('bg-blue-600', 'text-white', 'shadow-sm');
                    btn.classList.remove('bg-white', 'text-slate-600');
                } else {
                    btn.classList.add('bg-white', 'text-slate-800', 'shadow-sm');
                }
                
                currentFilter = btn.dataset.filter;
                applyFilters();
            });
        });

        // Gallery Modal Logic
        let imgFrontUrl = '';
        let imgBackUrl = '';
        
        function openGallery(front, back, tab = 'front') {
            imgFrontUrl = front;
            imgBackUrl = back;
            document.getElementById('galleryModal').classList.remove('hidden');
            setTimeout(() => document.getElementById('galleryModal').classList.add('show'), 10);
            switchTab(tab);
        }
        function closeGallery() {
            document.getElementById('galleryModal').classList.remove('show');
            setTimeout(() => document.getElementById('galleryModal').classList.add('hidden'), 300);
        }
        function switchTab(tab) {
            const fTab = document.getElementById('tab-front');
            const bTab = document.getElementById('tab-back');
            const img = document.getElementById('galleryImg');
            
            if(tab === 'front') {
                fTab.className = "flex-1 py-4 text-sm font-bold text-blue-600 border-b-2 border-blue-600 bg-blue-50/50 transition";
                bTab.className = "flex-1 py-4 text-sm font-bold text-slate-500 hover:text-slate-800 hover:bg-slate-50 border-b-2 border-transparent transition";
                img.src = imgFrontUrl;
            } else {
                bTab.className = "flex-1 py-4 text-sm font-bold text-blue-600 border-b-2 border-blue-600 bg-blue-50/50 transition";
                fTab.className = "flex-1 py-4 text-sm font-bold text-slate-500 hover:text-slate-800 hover:bg-slate-50 border-b-2 border-transparent transition";
                img.src = imgBackUrl;
            }
        }

        // Full Report Modal Logic
        function viewFullReport(data) {
            const modal = document.getElementById('reportModal');
            
            // Format Data
            document.getElementById('reportReqId').innerText = "#" + data.request_id;
            document.getElementById('reportDate').innerText = new Date(data.created_at).toLocaleDateString('en-IN', {year:'numeric', month:'short', day:'numeric', hour:'2-digit', minute:'2-digit'});
            
            const front = data.images.front || 'https://via.placeholder.com/300?text=No+Image';
            const back = data.images.back || 'https://via.placeholder.com/300?text=No+Image';
            document.getElementById('reportFrontImg').src = front;
            document.getElementById('reportBackImg').src = back;
            
            document.getElementById('reportBrandSeries').innerText = `${data.brand_name} ${data.series_name}`;
            document.getElementById('reportModel').innerText = data.model_name;
            document.getElementById('reportRamRom').innerText = `${data.ram} / ${data.rom}`;
            document.getElementById('reportColor').innerText = data.color_name;
            
            const finalPrice = Number(data.final_agreed_price);
            const bonus = finalPrice * 0.02;
            document.getElementById('reportPrice').innerText = '₹' + finalPrice.toLocaleString();
            document.getElementById('reportEstPrice').innerText = '₹' + Number(data.best_price).toLocaleString();
            document.getElementById('reportBonus').innerText = '+ ₹' + bonus.toLocaleString(undefined, {minimumFractionDigits: 0, maximumFractionDigits: 0});
            document.getElementById('reportTotalPayout').innerText = '₹' + Math.round(finalPrice + bonus).toLocaleString();
            
            document.getElementById('rCustName').innerText = data.u_name;
            document.getElementById('rCustPhone').innerText = data.phone_no;
            document.getElementById('rCustEmail').innerText = data.email || 'N/A';
            document.getElementById('rCustAddress').innerText = `${data.add1}, ${data.area} - ${data.pincode}`;
            
            const logStat = data.logistics_status;
            const logColor = logStat === 'Pending' ? 'bg-amber-100 text-amber-700' : (logStat === 'Picked Up' ? 'bg-emerald-100 text-emerald-700' : 'bg-blue-100 text-blue-700');
            const pEl = document.getElementById('rLogStatus');
            pEl.innerText = logStat; pEl.className = `text-[10px] font-bold uppercase px-2 py-1 rounded ${logColor}`;
            
            const payStat = data.payout_status;
            const payColor = payStat === 'Paid' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700';
            const payEl = document.getElementById('rPayStatus');
            payEl.innerText = payStat; payEl.className = `text-[10px] font-bold uppercase px-2 py-1 rounded ${payColor}`;
            
            document.getElementById('rPayMethod').innerText = data.payment_method || '-';
            
            const rAgent = document.getElementById('rAgent');
            rAgent.innerText = data.emp_name ? data.emp_name + " ↗" : 'Unassigned';
            
            // Build Conditions Grid
            const cGrid = document.getElementById('rConditionsGrid');
            const conds = [
                {label: 'Device', val: data.device_condition, icon: 'mobile-screen'},
                {label: 'Screen', val: data.screen_condition, icon: 'border-none'},
                {label: 'Body', val: data.body_condition, icon: 'shield'},
                {label: 'Battery Health', val: data.battery_life, icon: 'battery-full'},
                {label: 'Battery Issue', val: data.battery_condition, icon: 'bolt'},
                {label: 'Camera', val: data.camera_condition, icon: 'camera'},
                {label: 'Speakers', val: data.speaker_condition, icon: 'volume-high'},
                {label: 'Buttons', val: data.button_condition, icon: 'toggle-on'},
                {label: 'Original Box/Charger', val: data.has_charger_box == 1 ? 'Yes' : 'No', icon: 'box-open'}
            ];
            
            cGrid.innerHTML = '';
            conds.forEach(c => {
                let v = c.val.toLowerCase();
                let colClass = 'text-slate-800';
                if(v.includes('good') || v.includes('intact') || v.includes('working') || v.includes('no scratch') || v.includes('above') || v.includes('yes')) colClass = 'text-emerald-600';
                else if(v.includes('fair') || v.includes('minor') || v.includes('some') || v.includes('50-80')) colClass = 'text-amber-600';
                else colClass = 'text-red-600';
                
                cGrid.innerHTML += `
                    <div>
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1 flex items-center gap-1.5"><i class="fas fa-${c.icon}"></i> ${c.label}</p>
                        <p class="text-sm font-bold ${colClass}">${c.val}</p>
                    </div>
                `;
            });
            
            document.getElementById('rReason').innerText = data.reason_for_selling || 'No reason provided by the customer.';
            
            // Set Delete Info
            /*
            document.getElementById('deleteReqIdInput').value = data.request_id;
            document.getElementById('delReqName').innerText = `Request #${data.request_id} (${data.brand_name} ${data.model_name})`;
            
            document.getElementById('delCName').innerText = data.u_name;
            document.getElementById('delCPhone').innerText = data.phone_no;
            document.getElementById('delCAddress').innerText = `${data.add1}, ${data.area} - ${data.pincode}`;
            
            document.getElementById('delDevice').innerText = `${data.brand_name} ${data.model_name}`;
            document.getElementById('delSpecs').innerText = `${data.ram}GB / ${data.rom}GB, ${data.color_name}`;
            document.getElementById('delScreen').innerText = data.screen_condition;
            document.getElementById('delBody').innerText = data.body_condition;
            document.getElementById('delBattLife').innerText = data.battery_life;
            document.getElementById('delOverall').innerText = data.device_condition;
            
            document.getElementById('delPrice').innerText = '₹' + Number(data.final_agreed_price).toLocaleString();
            document.getElementById('delPayment').innerText = data.payment_method || 'Pending';
            document.getElementById('delLogistics').innerText = data.logistics_status;
            */

            modal.classList.remove('hidden');
            setTimeout(() => modal.classList.add('show'), 10);
        }

        function closeReport() {
            const modal = document.getElementById('reportModal');
            modal.classList.remove('show');
            setTimeout(() => modal.classList.add('hidden'), 300);
        }

        /*
        function openDeleteConfirm() {
            document.getElementById('deleteModal').classList.remove('hidden');
            setTimeout(() => document.getElementById('deleteModal').classList.add('show'), 10);
        }

        function closeDeleteConfirm() {
            document.getElementById('deleteModal').classList.remove('show');
            setTimeout(() => document.getElementById('deleteModal').classList.add('hidden'), 300);
        }
        */
    </script>
</body>
</html>
