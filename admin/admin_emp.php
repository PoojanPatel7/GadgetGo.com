<?php
// ---------------------------------------------------------
// 1. CONFIGURATION & AUTH
// ---------------------------------------------------------
ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();

if (!isset($_SESSION['username'])) { 
    header("Location: admin_login.php"); exit();
}

require 'db.php';

// PHPMailer Setup
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';
require 'PHPMailer/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// ---------------------------------------------------------
// 2. SET ACTIVE PAGE
// ---------------------------------------------------------
$active_page = 'employees';

// ---------------------------------------------------------
// 3. AJAX FETCHER (For Agent Info Modal)
// ---------------------------------------------------------
if (isset($_GET['action']) && $_GET['action'] === 'get_agent_info') {
    $emp_id = intval($_GET['emp_id']);
    
    // Fetch Agent details
    $stmt = $conn->prepare("SELECT * FROM employees WHERE emp_id = ?");
    $stmt->bind_param("i", $emp_id);
    $stmt->execute();
    $agent = $stmt->get_result()->fetch_assoc();
    
    // Fetch Assigned Requests
    $tasks = [];
    if ($agent) {
        $req_sql = "SELECT sr.request_id, sr.best_price, sr.logistics_status, sr.created_at, 
                    b.brand_name, m.model_name, mv.ram, mv.rom,
                    u.u_name, u.phone_no, a.add1, a.area, a.pincode 
                    FROM sell_requests sr
                    LEFT JOIN model_variants mv ON sr.variant_id = mv.variant_id
                    LEFT JOIN models m ON mv.model_id = m.model_id
                    LEFT JOIN series s ON m.series_id = s.series_id
                    LEFT JOIN brands b ON s.brand_id = b.brand_id
                    LEFT JOIN user u ON sr.user_id = u.user_id
                    LEFT JOIN address a ON sr.address_id = a.add_id
                    WHERE sr.employee_id = ? 
                    ORDER BY sr.created_at DESC";
        if ($stmt2 = $conn->prepare($req_sql)) {
            $stmt2->bind_param("i", $emp_id);
            $stmt2->execute();
            $res2 = $stmt2->get_result();
            while($r = $res2->fetch_assoc()) {
                $tasks[] = $r;
            }
        }
    }
    
    echo json_encode(['success' => true, 'agent' => $agent, 'tasks' => $tasks]);
    exit;
}

// ---------------------------------------------------------
// 4. EMAIL HELPER FUNCTION
// ---------------------------------------------------------
function sendStatusEmail($toEmail, $toName, $status) {
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = 'panchasarapoojan2004@gmail.com'; 
        $mail->Password = 'dgek oxte mogm lmob'; 
        $mail->SMTPSecure = 'ssl';
        $mail->Port = 465;

        $mail->setFrom('panchasarapoojan2004@gmail.com', 'GadgetGo Admin');
        $mail->addAddress($toEmail, $toName);
        $mail->isHTML(true);

        $subject = "";
        $bodyContent = "";
        $color = "#4f46e5";

        if ($status === 'Active') {
            $subject = "Account Approved - Welcome to GadgetGo!";
            $color = "#10b981";
            $bodyContent = "
                <h2 style='color: $color;'>Congratulations!</h2>
                <p>Hi <b>$toName</b>,</p>
                <p>Your agent account has been <b>APPROVED</b>. You are now an active member of our Logistics Fleet.</p>
                <p>Please log in to the app to start receiving tasks.</p>
                <a href='http://gadgetgo.free.nf/employee_login.php' style='background: $color; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; display: inline-block; margin-top: 10px;'>Login Now</a>";
        } elseif ($status === 'Suspended') {
            $subject = "Action Required: Account Suspended";
            $color = "#f59e0b";
            $bodyContent = "
                <h2 style='color: $color;'>Account Suspended</h2>
                <p>Hi <b>$toName</b>,</p>
                <p>Your account has been temporarily <b>SUSPENDED</b> by the administrator.</p>
                <p>You will not be able to accept new pickups until this is resolved.</p>
                <p>Please contact support for more details.</p>";
        } elseif ($status === 'Deleted') {
            $subject = "Account Terminated";
            $color = "#ef4444";
            $bodyContent = "
                <h2 style='color: $color;'>Account Terminated</h2>
                <p>Hi <b>$toName</b>,</p>
                <p>Your GadgetGo agent account has been permanently <b>DELETED</b>.</p>
                <p>If you believe this is an error, please contact HR.</p>";
        }

        $mail->Subject = $subject;
        $mail->Body = "
            <div style='font-family: Helvetica, Arial, sans-serif; padding: 20px; border: 1px solid #e5e7eb; border-radius: 10px; max-width: 600px; margin: 0 auto;'>
                $bodyContent
                <hr style='margin-top: 30px; border: 0; border-top: 1px solid #eee;'>
                <p style='font-size: 12px; color: #999; text-align: center;'>&copy; " . date('Y') . " GadgetGo Logistics</p>
            </div>";
        
        $mail->send();
        return true;
    } catch (Exception $e) {
        return false;
    }
}

// ---------------------------------------------------------
// 5. ACTION HANDLER
// ---------------------------------------------------------
$toast_msg = "";
$toast_type = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'];
    $emp_id = intval($_POST['emp_id']);
    
    $stmt = $conn->prepare("SELECT name, email FROM employees WHERE emp_id = ?");
    $stmt->bind_param("i", $emp_id);
    $stmt->execute();
    $emp_data = $stmt->get_result()->fetch_assoc();
    
    if ($emp_data) {
        $emp_name = $emp_data['name'];
        $emp_email = $emp_data['email'];
        $mailSent = false;

        if ($action === 'approve') {
            $conn->query("UPDATE employees SET status = 'Active' WHERE emp_id = $emp_id");
            $mailSent = sendStatusEmail($emp_email, $emp_name, 'Active');
            $toast_msg = "Agent Approved" . ($mailSent ? " & Email Sent." : " (Mail Failed).");
            $toast_type = "success";
        } elseif ($action === 'suspend') {
            $conn->query("UPDATE employees SET status = 'Suspended' WHERE emp_id = $emp_id");
            $mailSent = sendStatusEmail($emp_email, $emp_name, 'Suspended');
            $toast_msg = "Agent Suspended" . ($mailSent ? " & Email Sent." : ".");
            $toast_type = "warning";
        } elseif ($action === 'delete') {
            $mailSent = sendStatusEmail($emp_email, $emp_name, 'Deleted');
            $conn->query("DELETE FROM employees WHERE emp_id = $emp_id");
            $toast_msg = "Agent Deleted" . ($mailSent ? " & Notified." : ".");
            $toast_type = "error";
        }
    }
}

// ---------------------------------------------------------
// 6. FETCH DATA
// ---------------------------------------------------------
$total_agents = $conn->query("SELECT COUNT(*) FROM employees")->fetch_row()[0];
$pending_req = $conn->query("SELECT COUNT(*) FROM employees WHERE status = 'Pending'")->fetch_row()[0];
$active_agents = $conn->query("SELECT COUNT(*) FROM employees WHERE status = 'Active'")->fetch_row()[0];

$sql = "SELECT * FROM employees ORDER BY CASE WHEN status = 'Pending' THEN 0 ELSE 1 END, created_at DESC";
$employees = $conn->query($sql);
$employees_data = array();
if ($employees) {
    while($r = $employees->fetch_assoc()) {
        $employees_data[] = $r;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Field Agents | GadgetGo Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f6f7f9; }
        :root { --sb-width: 270px; --sb-width-collapsed: 92px; }
        .main-content { margin-left: var(--sb-width); transition: margin-left 0.3s ease; min-height: 100vh; display: flex; flex-direction: column; }
        @media (max-width: 1024px) { .main-content { margin-left: var(--sb-width-collapsed); } }
        @media (max-width: 767px) { .main-content { margin-left: 0; } }
        .badge { padding: 4px 10px; border-radius: 99px; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; white-space: nowrap; }
        .badge-pending { background: #fff7ed; color: #c2410c; border: 1px solid #ffedd5; }
        .badge-active { background: #f0fdf4; color: #15803d; border: 1px solid #dcfce7; }
        .badge-suspended { background: #fef2f2; color: #b91c1c; border: 1px solid #fee2e2; }
        .toast { position: fixed; bottom: 20px; right: 20px; z-index: 2100; transform: translateY(100px); opacity: 0; transition: all 0.4s cubic-bezier(0.68, -0.55, 0.27, 1.55); }
        .toast.show { transform: translateY(0); opacity: 1; }
        .mobile-toggle { display: none; }
        @media (max-width: 767px) { .mobile-toggle { display: block; } }
        
        /* Agent Info Modal Slide Animation */
        #infoPanel { transform: translateX(100%); transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
        #infoPanel.show { transform: translateX(0); }
    </style>
</head>
<body>
    <?php include 'admin_sidebar.php'; ?>
    <div class="main-content">
        <header class="bg-white/90 backdrop-blur-md border-b border-gray-200 h-16 flex items-center justify-between px-4 sm:px-8 shrink-0 z-20 sticky top-0">
            <div class="flex items-center gap-3">
                <button id="mobileSidebarBtn" class="mobile-toggle text-slate-500 hover:text-blue-600 p-2 rounded-lg bg-slate-50"><i class="fas fa-bars text-xl"></i></button>
                <h2 class="text-lg font-bold text-slate-800 truncate">Field Agents</h2>
            </div>
            <div class="flex items-center gap-3">
                <div class="relative hidden md:block">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
                    <input type="text" id="searchInput" placeholder="Search (Name, City, Phone)..." class="pl-9 pr-4 py-2 rounded-lg border border-slate-200 bg-slate-50 text-sm focus:outline-none focus:border-blue-500 w-64 transition">
                </div>
                <select id="filterStatus" class="hidden md:block bg-slate-50 border border-slate-200 text-slate-600 text-sm rounded-lg px-3 py-2 focus:outline-none focus:border-blue-500 shadow-sm cursor-pointer hover:bg-white transition">
                    <option value="All">All Status</option>
                    <option value="Active">Active</option>
                    <option value="Pending">Pending</option>
                    <option value="Suspended">Suspended</option>
                </select>
                <select id="sortSelect" class="hidden md:block bg-slate-50 border border-slate-200 text-slate-600 text-sm rounded-lg px-3 py-2 focus:outline-none focus:border-blue-500 shadow-sm cursor-pointer hover:bg-white transition">
                    <option value="new">Newest First</option>
                    <option value="old">Oldest First</option>
                    <option value="name_asc">Name A-Z</option>
                    <option value="name_desc">Name Z-A</option>
                </select>
            </div>
        </header>

        <div class="flex-1 p-4 sm:p-8 pb-24">
            <div class="md:hidden flex flex-col gap-3 mb-6">
                <div class="relative">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
                    <input type="text" id="mobileSearchInput" placeholder="Search agents..." class="pl-9 pr-4 py-2.5 rounded-xl border border-slate-200 bg-white w-full shadow-sm text-sm focus:outline-none focus:border-blue-500">
                </div>
                <div class="flex gap-3">
                    <select id="mobileFilterStatus" class="flex-1 bg-white border border-slate-200 text-slate-600 text-sm rounded-xl px-3 py-2.5 shadow-sm focus:outline-none focus:border-blue-500">
                        <option value="All">All Status</option>
                        <option value="Active">Active</option>
                        <option value="Pending">Pending</option>
                        <option value="Suspended">Suspended</option>
                    </select>
                    <select id="mobileSortSelect" class="flex-1 bg-white border border-slate-200 text-slate-600 text-sm rounded-xl px-3 py-2.5 shadow-sm focus:outline-none focus:border-blue-500">
                        <option value="new">Newest First</option>
                        <option value="old">Oldest First</option>
                        <option value="name_asc">Name A-Z</option>
                        <option value="name_desc">Name Z-A</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-8">
                <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-100 flex items-center justify-between">
                    <div><p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest">Total Agents</p><h3 class="text-2xl font-bold text-slate-800"><?php echo $total_agents; ?></h3></div>
                    <div class="w-10 h-10 bg-slate-50 rounded-xl flex items-center justify-center text-slate-400"><i class="fas fa-users"></i></div>
                </div>
                <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-100 flex items-center justify-between">
                    <div><p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest">Pending Approval</p><h3 class="text-2xl font-bold text-orange-600"><?php echo $pending_req; ?></h3></div>
                    <div class="w-10 h-10 bg-orange-50 text-orange-500 rounded-xl flex items-center justify-center text-slate-400"><i class="fas fa-clock"></i></div>
                </div>
                <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-100 flex items-center justify-between">
                    <div><p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest">Active Fleet</p><h3 class="text-2xl font-bold text-emerald-600"><?php echo $active_agents; ?></h3></div>
                    <div class="w-10 h-10 bg-emerald-50 text-emerald-500 rounded-xl flex items-center justify-center text-slate-400"><i class="fas fa-check-circle"></i></div>
                </div>
            </div>

            <!-- Agent Grid -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5" id="agentGrid">
                <!-- Rendered dynamically by Javascript -->
            </div>
        </div>
    </div>

    <!-- Agent Info Panel (Slide-Over) -->
    <div id="infoOverlay" class="fixed inset-0 bg-slate-900/40 hidden z-[2000] backdrop-blur-sm transition-opacity" onclick="closeAgentInfo()"></div>
    <div id="infoPanel" class="fixed top-0 right-0 h-full w-full max-w-md bg-white shadow-2xl z-[2010] flex flex-col overflow-hidden">
        <div class="p-5 flex justify-between items-center border-b border-slate-100 bg-slate-50">
            <h3 class="font-bold text-lg text-slate-800">Agent Details</h3>
            <button onclick="closeAgentInfo()" class="text-slate-400 hover:text-slate-700 w-8 h-8 flex justify-center items-center rounded-full hover:bg-slate-200 transition"><i class="fas fa-times"></i></button>
        </div>
        
        <div id="infoLoader" class="flex-1 flex flex-col justify-center items-center">
            <i class="fas fa-circle-notch fa-spin text-3xl text-blue-500 mb-3"></i>
            <p class="text-sm text-slate-500">Loading Agent Profile...</p>
        </div>

        <div id="infoContent" class="flex-1 overflow-y-auto hidden">
            <!-- Profile Header -->
            <div class="p-6 text-center border-b border-slate-100 relative bg-slate-50/50">
                <div id="agentBadge" class="absolute top-6 right-6 badge"></div>
                <div id="agentInitials" class="w-20 h-20 rounded-full bg-white text-blue-600 flex items-center justify-center font-bold text-3xl border border-blue-100 shadow-sm mx-auto mb-4"></div>
                <h2 id="agentName" class="text-xl font-bold text-slate-800 mb-1"></h2>
                <p id="agentId" class="text-xs text-slate-400 font-mono"></p>
                <div id="agentControls" class="mt-6 flex gap-2 justify-center">
                    <!-- Buttons injected via JS -->
                </div>
            </div>

            <!-- Profile Info -->
            <div class="p-6 border-b border-slate-100">
                <h4 class="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-4">Contact & Assignment</h4>
                <div class="space-y-4">
                    <div class="flex items-center gap-4">
                        <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-500 flex items-center justify-center shrink-0"><i class="fas fa-envelope"></i></div>
                        <div class="min-w-0">
                            <p class="text-[10px] text-slate-400 uppercase font-bold">Email Address</p>
                            <p id="agentEmail" class="text-sm font-medium text-slate-700 truncate"></p>
                        </div>
                    </div>
                    <div class="flex items-center gap-4">
                        <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-500 flex items-center justify-center shrink-0"><i class="fas fa-phone"></i></div>
                        <div>
                            <p class="text-[10px] text-slate-400 uppercase font-bold">Phone Number</p>
                            <p id="agentPhone" class="text-sm font-medium text-slate-700"></p>
                        </div>
                    </div>
                    <div class="flex items-center gap-4">
                        <div class="w-10 h-10 rounded-xl bg-indigo-50 text-indigo-500 flex items-center justify-center shrink-0"><i class="fas fa-map-marker-alt"></i></div>
                        <div>
                            <p class="text-[10px] text-slate-400 uppercase font-bold">Assigned Zone</p>
                            <p id="agentZone" class="text-sm font-medium text-slate-700"></p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Assigned Tasks -->
            <div class="p-6 bg-slate-50 min-h-[300px]">
                <div class="flex justify-between items-center mb-4">
                    <h4 class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Assigned Tasks</h4>
                    <span class="bg-blue-100 text-blue-700 px-2 py-0.5 rounded text-xs font-bold" id="taskCount">0</span>
                </div>
                <div id="taskList" class="space-y-3">
                    <!-- Tasks injected via JS -->
                </div>
            </div>
        </div>
    </div>

    <!-- Action Confirmation Modal -->
    <div id="modal" class="fixed inset-0 bg-slate-900/60 hidden z-[3000] flex items-center justify-center p-4 backdrop-blur-sm">
        <div class="bg-white rounded-2xl shadow-2xl p-6 w-full max-w-sm transform scale-95 opacity-0 transition-all duration-300" id="modalBox">
            <div class="w-12 h-12 rounded-full flex items-center justify-center text-xl mb-4 mx-auto" id="modalIcon"></div>
            <h3 class="text-lg font-bold text-center text-slate-800 mb-2" id="modalTitle">Confirm</h3>
            <p class="text-sm text-center text-slate-500 mb-6 px-4" id="modalDesc">Are you sure?</p>
            <form method="POST" class="flex gap-3">
                <input type="hidden" name="action" id="formAction">
                <input type="hidden" name="emp_id" id="formId">
                <button type="button" onclick="closeModal()" class="flex-1 py-3 rounded-xl border border-slate-200 text-slate-600 font-bold hover:bg-slate-50 text-sm">Cancel</button>
                <button type="submit" class="flex-1 py-3 rounded-xl text-white font-bold shadow-lg text-sm transition" id="modalBtn">Confirm</button>
            </form>
        </div>
    </div>

    <?php if($toast_msg): ?>
    <div id="toast" class="toast bg-white pl-4 pr-6 py-4 rounded-xl shadow-2xl border-l-4 <?php echo $toast_type=='success'?'border-emerald-500':($toast_type=='warning'?'border-amber-500':'border-red-500'); ?> flex items-center gap-4">
        <div class="w-8 h-8 rounded-full flex items-center justify-center text-sm <?php echo $toast_type=='success'?'bg-emerald-100 text-emerald-600':($toast_type=='warning'?'bg-amber-100 text-amber-600':'bg-red-100 text-red-600'); ?>">
            <i class="fas <?php echo $toast_type=='success'?'fa-check':($toast_type=='warning'?'fa-exclamation':'fa-times'); ?>"></i>
        </div>
        <div>
            <h4 class="font-bold text-slate-800 text-sm"><?php echo ucfirst($toast_type); ?></h4>
            <p class="text-xs text-slate-500"><?php echo $toast_msg; ?></p>
        </div>
    </div>
    <?php endif; ?>

    <script>


        const agentsData = <?php echo json_encode($employees_data); ?> || [];

        const searchInput = document.getElementById('searchInput');
        const mobileSearchInput = document.getElementById('mobileSearchInput');
        const filterStatus = document.getElementById('filterStatus');
        const mobileFilterStatus = document.getElementById('mobileFilterStatus');
        const sortSelect = document.getElementById('sortSelect');
        const mobileSortSelect = document.getElementById('mobileSortSelect');
        const agentGrid = document.getElementById('agentGrid');

        function renderAgents() {
            // sync desktop/mobile inputs
            const isMobile = window.innerWidth < 768;
            const query = (isMobile ? mobileSearchInput.value : searchInput.value).toLowerCase();
            const statusVal = isMobile ? mobileFilterStatus.value : filterStatus.value;
            const sortVal = isMobile ? mobileSortSelect.value : sortSelect.value;

            // filter
            let filtered = agentsData.filter(a => {
                let matchQ = !query || 
                             (a.name && a.name.toLowerCase().includes(query)) ||
                             (a.email && a.email.toLowerCase().includes(query)) ||
                             (a.phone && a.phone.toLowerCase().includes(query)) ||
                             (a.assigned_city && a.assigned_city.toLowerCase().includes(query)) ||
                             (a.emp_id && a.emp_id.toString().includes(query));
                
                let matchStatus = (statusVal === 'All') || (a.status === statusVal);

                return matchQ && matchStatus;
            });

            // sort
            filtered.sort((a, b) => {
                let dateA = a.created_at ? new Date(a.created_at).getTime() : 0;
                let dateB = b.created_at ? new Date(b.created_at).getTime() : 0;
                if(sortVal === 'new') return dateB - dateA;
                if(sortVal === 'old') return dateA - dateB;
                if(sortVal === 'name_asc') return (a.name || '').localeCompare(b.name || '');
                if(sortVal === 'name_desc') return (b.name || '').localeCompare(a.name || '');
                return 0;
            });

            if(filtered.length === 0) {
                agentGrid.innerHTML = `
                    <div class="col-span-full bg-white rounded-2xl border border-slate-200 p-12 text-center flex flex-col items-center shadow-sm">
                        <div class="w-16 h-16 bg-slate-50 border border-slate-100 rounded-full flex items-center justify-center text-slate-300 text-2xl mb-4"><i class="fas fa-user-slash"></i></div>
                        <p class="text-slate-500 font-medium">No agents found matching your criteria.</p>
                    </div>`;
                return;
            }

            let html = '';
            filtered.forEach(row => {
                let initial = (row.name || '?').substring(0, 1).toUpperCase();
                let status_badge = 'badge-suspended';
                if(row.status === 'Pending') status_badge = 'badge-pending';
                if(row.status === 'Active') status_badge = 'badge-active';

                html += `
                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5 hover:shadow-md hover:border-blue-200 transition search-item flex flex-col cursor-pointer group" onclick="openAgentInfo(${row.emp_id})">
                    <div class="flex justify-between items-start mb-4">
                        <div class="w-12 h-12 rounded-full bg-slate-50 text-blue-600 flex items-center justify-center font-bold text-lg border border-slate-200 group-hover:bg-blue-50 transition shadow-sm">
                            ${initial}
                        </div>
                        <span class="badge ${status_badge}">${row.status}</span>
                    </div>
                    <div class="mb-4">
                        <h3 class="font-bold text-slate-800 text-lg line-clamp-1" title="${row.name || ''}">${row.name || 'Unknown'}</h3>
                        <p class="text-[11px] text-slate-400 font-mono">ID: #${row.emp_id}</p>
                    </div>
                    <div class="space-y-2.5 mb-5 flex-1">
                        <div class="text-[13px] text-slate-600 flex items-center gap-2.5"><i class="fas fa-envelope text-slate-300 w-4 text-center"></i> <span class="truncate">${row.email || 'N/A'}</span></div>
                        <div class="text-[13px] text-slate-600 flex items-center gap-2.5"><i class="fas fa-phone text-slate-300 w-4 text-center"></i> <span>${row.phone || 'N/A'}</span></div>
                        <div class="text-[13px] text-slate-600 flex items-center gap-2.5"><i class="fas fa-map-marker-alt text-slate-300 w-4 text-center"></i> <span class="font-medium text-slate-700">${row.assigned_city || 'N/A'}</span></div>
                    </div>
                    <div class="pt-4 border-t border-slate-100 flex justify-between items-center mt-auto">
                        <span class="text-[10px] text-slate-400 font-medium uppercase tracking-wider">Tap for info</span>
                        <button class="w-8 h-8 rounded-full bg-slate-50 flex items-center justify-center text-blue-500 group-hover:bg-blue-500 group-hover:text-white transition shadow-sm border border-slate-100 group-hover:border-blue-500">
                            <i class="fas fa-arrow-right text-sm"></i>
                        </button>
                    </div>
                </div>`;
            });
            agentGrid.innerHTML = html;
        }

        [searchInput, mobileSearchInput].forEach(el => {
            if(el) {
                el.addEventListener('input', (e) => {
                    if(e.target === searchInput && mobileSearchInput) mobileSearchInput.value = searchInput.value;
                    else if(searchInput) searchInput.value = mobileSearchInput.value;
                    renderAgents();
                });
            }
        });

        [filterStatus, mobileFilterStatus].forEach(el => {
            if(el) {
                el.addEventListener('change', (e) => {
                    if(e.target === filterStatus && mobileFilterStatus) mobileFilterStatus.value = filterStatus.value;
                    else if(filterStatus) filterStatus.value = mobileFilterStatus.value;
                    renderAgents();
                });
            }
        });

        [sortSelect, mobileSortSelect].forEach(el => {
            if(el) {
                el.addEventListener('change', (e) => {
                    if(e.target === sortSelect && mobileSortSelect) mobileSortSelect.value = sortSelect.value;
                    else if(sortSelect) sortSelect.value = mobileSortSelect.value;
                    renderAgents();
                });
            }
        });

        document.addEventListener('DOMContentLoaded', renderAgents);

        // Modal Logic
        const modal = document.getElementById('modal');
        const modalBox = document.getElementById('modalBox');

        function confirmAction(action, id) {
            closeAgentInfo(); // Close slide panel if open
            
            document.getElementById('formAction').value = action;
            document.getElementById('formId').value = id;
            
            let title, desc, btnText, btnClass, iconHTML, iconClass;
            if(action === 'approve') {
                title = "Approve Agent?"; desc = "This will activate the account and send a Welcome Email."; btnText = "Approve Access";
                btnClass = "bg-emerald-600 hover:bg-emerald-700 shadow-emerald-600/30"; iconClass = "bg-emerald-50 text-emerald-600"; iconHTML = '<i class="fas fa-user-check"></i>';
            } else if (action === 'delete') {
                title = "Terminate Account?"; desc = "User will be deleted and receive a Termination Email."; btnText = "Delete Permanently";
                btnClass = "bg-red-600 hover:bg-red-700 shadow-red-600/30"; iconClass = "bg-red-50 text-red-600"; iconHTML = '<i class="fas fa-user-times"></i>';
            } else if (action === 'suspend') {
                title = "Suspend Access?"; desc = "User will be blocked and receive a Suspension Email."; btnText = "Suspend Now";
                btnClass = "bg-amber-500 hover:bg-amber-600 shadow-amber-500/30"; iconClass = "bg-amber-50 text-amber-600"; iconHTML = '<i class="fas fa-ban"></i>';
            }

            document.getElementById('modalTitle').innerText = title;
            document.getElementById('modalDesc').innerText = desc;
            document.getElementById('modalBtn').innerText = btnText;
            document.getElementById('modalBtn').className = "flex-1 py-3 rounded-xl text-white font-bold shadow-lg transition text-sm " + btnClass;
            document.getElementById('modalIcon').className = "w-12 h-12 rounded-full flex items-center justify-center text-xl mb-4 mx-auto " + iconClass;
            document.getElementById('modalIcon').innerHTML = iconHTML;

            modal.classList.remove('hidden');
            setTimeout(() => { modalBox.classList.remove('scale-95', 'opacity-0'); modalBox.classList.add('scale-100', 'opacity-100'); }, 10);
        }

        function closeModal() {
            modalBox.classList.remove('scale-100', 'opacity-100'); modalBox.classList.add('scale-95', 'opacity-0');
            setTimeout(() => modal.classList.add('hidden'), 300);
        }

        // Side Panel Logic
        const infoPanel = document.getElementById('infoPanel');
        const infoOverlay = document.getElementById('infoOverlay');
        const infoLoader = document.getElementById('infoLoader');
        const infoContent = document.getElementById('infoContent');

        function openAgentInfo(empId) {
            infoOverlay.classList.remove('hidden');
            infoPanel.classList.add('show');
            infoLoader.classList.remove('hidden');
            infoContent.classList.add('hidden');

            fetch(`admin_emp.php?action=get_agent_info&emp_id=${empId}`)
                .then(res => res.json())
                .then(data => {
                    if(data.success) {
                        const agent = data.agent;
                        const tasks = data.tasks;

                        document.getElementById('agentInitials').innerText = agent.name.charAt(0).toUpperCase();
                        document.getElementById('agentName').innerText = agent.name;
                        document.getElementById('agentId').innerText = 'System ID: #' + agent.emp_id;
                        document.getElementById('agentEmail').innerText = agent.email;
                        document.getElementById('agentPhone').innerText = agent.phone;
                        document.getElementById('agentZone').innerText = agent.assigned_city;

                        const badge = document.getElementById('agentBadge');
                        badge.innerText = agent.status;
                        badge.className = 'absolute top-6 right-6 badge ' + (agent.status==='Pending'?'badge-pending':(agent.status==='Active'?'badge-active':'badge-suspended'));

                        // Controls
                        let controlsHtml = '';
                        if(agent.status === 'Pending') {
                            controlsHtml += `<button onclick="confirmAction('approve', ${agent.emp_id})" class="bg-emerald-50 text-emerald-600 hover:bg-emerald-100 px-4 py-2 rounded-lg text-xs font-bold border border-emerald-100 transition">Approve</button>`;
                            controlsHtml += `<button onclick="confirmAction('delete', ${agent.emp_id})" class="bg-red-50 text-red-600 hover:bg-red-100 px-4 py-2 rounded-lg text-xs font-bold border border-red-100 transition">Delete</button>`;
                        } else if(agent.status === 'Active') {
                            controlsHtml += `<button onclick="confirmAction('suspend', ${agent.emp_id})" class="bg-amber-50 text-amber-600 hover:bg-amber-100 px-4 py-2 rounded-lg text-xs font-bold border border-amber-100 transition">Suspend</button>`;
                            controlsHtml += `<button onclick="confirmAction('delete', ${agent.emp_id})" class="bg-red-50 text-red-600 hover:bg-red-100 px-4 py-2 rounded-lg text-xs font-bold border border-red-100 transition">Delete</button>`;
                        } else {
                            controlsHtml += `<button onclick="confirmAction('approve', ${agent.emp_id})" class="bg-emerald-50 text-emerald-600 hover:bg-emerald-100 px-4 py-2 rounded-lg text-xs font-bold border border-emerald-100 transition">Re-Activate</button>`;
                            controlsHtml += `<button onclick="confirmAction('delete', ${agent.emp_id})" class="bg-red-50 text-red-600 hover:bg-red-100 px-4 py-2 rounded-lg text-xs font-bold border border-red-100 transition">Delete</button>`;
                        }
                        document.getElementById('agentControls').innerHTML = controlsHtml;

                        // Tasks
                        document.getElementById('taskCount').innerText = tasks.length;
                        let taskHtml = '';
                        if(tasks.length === 0) {
                            taskHtml = `<div class="text-center py-8 border-2 border-dashed border-slate-200 rounded-xl"><p class="text-slate-400 text-sm font-medium">No tasks assigned yet</p></div>`;
                        } else {
                            tasks.forEach(t => {
                                let statusCol = 'text-slate-500 bg-slate-100';
                                if(t.logistics_status === 'Picked Up') statusCol = 'text-emerald-700 bg-emerald-100 font-bold';
                                else if(t.logistics_status === 'Out for Pickup') statusCol = 'text-amber-700 bg-amber-100 font-bold';
                                
                                let deviceName = (t.brand_name && t.model_name) ? `${t.brand_name} ${t.model_name}` : 'Unknown Device';
                                let variantStr = (t.ram && t.rom) ? `(${t.ram}GB/${t.rom}GB)` : '';
                                let fullAddress = [t.add1, t.area, t.pincode].filter(Boolean).join(', ');
                                if(!fullAddress) fullAddress = 'Address not provided';

                                taskHtml += `
                                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm hover:border-blue-200 transition flex flex-col gap-3">
                                    <div class="flex justify-between items-start">
                                        <div>
                                            <span class="text-[10px] font-bold text-slate-400 bg-slate-100 px-2 py-0.5 rounded uppercase">REQ #${t.request_id}</span>
                                            <h4 class="font-bold text-sm text-slate-800 mt-1.5 line-clamp-1">${deviceName} ${variantStr}</h4>
                                        </div>
                                        <div class="text-right shrink-0">
                                            <p class="font-bold text-base text-slate-800">₹${t.best_price}</p>
                                            <span class="inline-block px-2 py-0.5 rounded text-[9px] uppercase tracking-wider mt-1 ${statusCol}">${t.logistics_status}</span>
                                        </div>
                                    </div>
                                    
                                    <div class="bg-slate-50 rounded-lg p-3 space-y-2 border border-slate-100">
                                        <div class="flex items-start gap-2">
                                            <i class="fas fa-user text-slate-400 text-xs mt-0.5 w-3 text-center"></i>
                                            <div class="flex-1 min-w-0">
                                                <p class="text-xs text-slate-700 font-medium truncate">${t.u_name}</p>
                                                <p class="text-[11px] text-slate-500">${t.phone_no}</p>
                                            </div>
                                        </div>
                                        <div class="flex items-start gap-2">
                                            <i class="fas fa-map-marker-alt text-slate-400 text-xs mt-0.5 w-3 text-center"></i>
                                            <p class="text-xs text-slate-600 flex-1 leading-snug">${fullAddress}</p>
                                        </div>
                                    </div>
                                </div>`;
                            });
                        }
                        document.getElementById('taskList').innerHTML = taskHtml;

                        infoLoader.classList.add('hidden');
                        infoContent.classList.remove('hidden');
                    }
                });
        }

        function closeAgentInfo() {
            infoPanel.classList.remove('show');
            setTimeout(() => infoOverlay.classList.add('hidden'), 300);
        }

        // Toast
        const toast = document.getElementById('toast');
        if(toast) {
            setTimeout(() => toast.classList.add('show'), 100);
            setTimeout(() => { toast.classList.remove('show'); setTimeout(() => toast.remove(), 500); }, 4000);
        }
    </script>
</body>
</html>