<?php
// ---------------------------------------------------------
// 1. CONFIGURATION & AUTH
// ---------------------------------------------------------
ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();

// Ensure Admin is logged in
if (!isset($_SESSION['username'])) { // Changed to match the sidebar session variable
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
// 2. SET ACTIVE PAGE & INCLUDE SIDEBAR
// ---------------------------------------------------------
$active_page = 'employees'; // This triggers the blue highlight in the sidebar
// Note: Sidebar is included inside the HTML body below

// ---------------------------------------------------------
// 3. EMAIL HELPER FUNCTION
// ---------------------------------------------------------
function sendStatusEmail($toEmail, $toName, $status) {
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = 'panchasarapoojan2004@gmail.com'; // YOUR EMAIL
        $mail->Password = 'dgek oxte mogm lmob'; // YOUR APP PASSWORD
        $mail->SMTPSecure = 'ssl';
        $mail->Port = 465;

        $mail->setFrom('panchasarapoojan2004@gmail.com', 'GadgetGo Admin');
        $mail->addAddress($toEmail, $toName);
        $mail->isHTML(true);

        $subject = "";
        $bodyContent = "";
        $color = "#4f46e5"; // Default Blue

        if ($status === 'Active') {
            $subject = "Account Approved - Welcome to GadgetGo!";
            $color = "#10b981"; // Green
            $bodyContent = "
                <h2 style='color: $color;'>Congratulations!</h2>
                <p>Hi <b>$toName</b>,</p>
                <p>Your agent account has been <b>APPROVED</b>. You are now an active member of our Logistics Fleet.</p>
                <p>Please log in to the app to start receiving tasks.</p>
                <a href='http://gadgetgo.free.nf/employee_login.php' style='background: $color; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; display: inline-block; margin-top: 10px;'>Login Now</a>";
        } elseif ($status === 'Suspended') {
            $subject = "Action Required: Account Suspended";
            $color = "#f59e0b"; // Orange
            $bodyContent = "
                <h2 style='color: $color;'>Account Suspended</h2>
                <p>Hi <b>$toName</b>,</p>
                <p>Your account has been temporarily <b>SUSPENDED</b> by the administrator.</p>
                <p>You will not be able to accept new pickups until this is resolved.</p>
                <p>Please contact support for more details.</p>";
        } elseif ($status === 'Deleted') {
            $subject = "Account Terminated";
            $color = "#ef4444"; // Red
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
// 4. ACTION HANDLER
// ---------------------------------------------------------
$toast_msg = "";
$toast_type = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'];
    $emp_id = intval($_POST['emp_id']);
    
    // Fetch user details BEFORE action (especially for delete)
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
            // Send email FIRST because data will be gone
            $mailSent = sendStatusEmail($emp_email, $emp_name, 'Deleted');
            $conn->query("DELETE FROM employees WHERE emp_id = $emp_id");
            $toast_msg = "Agent Deleted" . ($mailSent ? " & Notified." : ".");
            $toast_type = "error";
        }
    }
}

// ---------------------------------------------------------
// 5. FETCH DATA
// ---------------------------------------------------------
$total_agents = $conn->query("SELECT COUNT(*) FROM employees")->fetch_row()[0];
$pending_req = $conn->query("SELECT COUNT(*) FROM employees WHERE status = 'Pending'")->fetch_row()[0];
$active_agents = $conn->query("SELECT COUNT(*) FROM employees WHERE status = 'Active'")->fetch_row()[0];

// Fetch employees sorted by Pending first
$sql = "SELECT * FROM employees ORDER BY CASE WHEN status = 'Pending' THEN 0 ELSE 1 END, created_at DESC";
$employees = $conn->query($sql);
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
        body { 
            font-family: 'Inter', sans-serif; 
            background-color: #f6f7f9; /* Match sidebar bg var */
        }
        
        /* --- LAYOUT ADJUSTMENT FOR NEW SIDEBAR --- */
        /* These variables must match the sidebar.php CSS */
        :root {
            --sb-width: 270px;
            --sb-width-collapsed: 92px;
        }

        .main-content {
            margin-left: var(--sb-width);
            transition: margin-left 0.3s ease;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        /* Tablet/Small Laptop */
        @media (max-width: 1024px) {
            .main-content {
                margin-left: var(--sb-width-collapsed);
            }
        }

        /* Mobile */
        @media (max-width: 767px) {
            .main-content {
                margin-left: 0;
            }
        }

        /* --- EXISTING STYLES --- */
        .badge { padding: 4px 10px; border-radius: 99px; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; white-space: nowrap; }
        .badge-pending { background: #fff7ed; color: #c2410c; border: 1px solid #ffedd5; }
        .badge-active { background: #f0fdf4; color: #15803d; border: 1px solid #dcfce7; }
        .badge-suspended { background: #fef2f2; color: #b91c1c; border: 1px solid #fee2e2; }

        /* Toast Animation */
        .toast { position: fixed; bottom: 20px; right: 20px; z-index: 2100; transform: translateY(100px); opacity: 0; transition: all 0.4s cubic-bezier(0.68, -0.55, 0.27, 1.55); }
        .toast.show { transform: translateY(0); opacity: 1; }
        
        .table-container { overflow-x: auto; -webkit-overflow-scrolling: touch; }
        
        /* Sidebar Toggle Button for Mobile (Replaces old header button) */
        .mobile-toggle { display: none; }
        @media (max-width: 767px) { .mobile-toggle { display: block; } }
    </style>
</head>
<body>

    <?php include 'admin_sidebar.php'; ?>

    <div class="main-content">
        
        <header class="bg-white/90 backdrop-blur-md border-b border-gray-200 h-16 flex items-center justify-between px-4 sm:px-8 shrink-0 z-20 sticky top-0">
            <div class="flex items-center gap-3">
                <button id="mobileSidebarBtn" class="mobile-toggle text-slate-500 hover:text-blue-600 p-2 rounded-lg bg-slate-50">
                    <i class="fas fa-bars text-xl"></i>
                </button>
                <h2 class="text-lg font-bold text-slate-800 truncate">Field Agents</h2>
            </div>
            
            <div class="flex items-center gap-2">
                <div class="relative hidden sm:block">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
                    <input type="text" id="searchInput" placeholder="Search..." class="pl-9 pr-4 py-2 rounded-lg border border-slate-200 bg-slate-50 text-sm focus:outline-none focus:border-blue-500 w-48 lg:w-64 transition">
                </div>
                </div>
        </header>

        <div class="flex-1 p-4 sm:p-8 pb-24">
            
            <div class="sm:hidden mb-6 relative">
                 <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
                 <input type="text" id="mobileSearchInput" placeholder="Search agents..." class="pl-9 pr-4 py-3 rounded-xl border border-slate-200 bg-white w-full shadow-sm">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-8">
                <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-100 flex items-center justify-between group hover:border-blue-200 transition">
                    <div>
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest">Total</p>
                        <h3 class="text-2xl font-bold text-slate-800"><?php echo $total_agents; ?></h3>
                    </div>
                    <div class="w-10 h-10 bg-slate-50 rounded-xl flex items-center justify-center text-slate-400 group-hover:bg-blue-50 group-hover:text-blue-600 transition"><i class="fas fa-users"></i></div>
                </div>
                <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-100 flex items-center justify-between group hover:border-orange-200 transition">
                    <div>
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest">Pending</p>
                        <h3 class="text-2xl font-bold text-orange-600"><?php echo $pending_req; ?></h3>
                    </div>
                    <div class="w-10 h-10 bg-slate-50 rounded-xl flex items-center justify-center text-slate-400 group-hover:bg-orange-50 group-hover:text-orange-600 transition"><i class="fas fa-clock"></i></div>
                </div>
                <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-100 flex items-center justify-between group hover:border-emerald-200 transition">
                    <div>
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest">Active</p>
                        <h3 class="text-2xl font-bold text-emerald-600"><?php echo $active_agents; ?></h3>
                    </div>
                    <div class="w-10 h-10 bg-slate-50 rounded-xl flex items-center justify-center text-slate-400 group-hover:bg-emerald-50 group-hover:text-emerald-600 transition"><i class="fas fa-check-circle"></i></div>
                </div>
            </div>

            <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-5 border-b border-slate-100 flex justify-between items-center bg-slate-50/50">
                    <h3 class="font-bold text-slate-800 text-sm sm:text-base">Agents Directory</h3>
                    <button onclick="location.reload()" class="text-slate-400 hover:text-blue-600 p-2"><i class="fas fa-sync-alt"></i></button>
                </div>
                
                <div class="table-container">
                    <table class="w-full text-left border-collapse min-w-[600px]">
                        <thead>
                            <tr class="text-[11px] font-bold text-slate-400 uppercase border-b border-slate-100 bg-slate-50/50">
                                <th class="px-6 py-4">Agent Name</th>
                                <th class="px-6 py-4">Contact Info</th>
                                <th class="px-6 py-4">Assigned Zone</th>
                                <th class="px-6 py-4">Status</th>
                                <th class="px-6 py-4 text-right">Controls</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            <?php if ($employees) { while($row = $employees->fetch_assoc()) { 
                                $initial = strtoupper(substr($row['name'], 0, 1));
                                if ($row['status'] === 'Pending') {
                                    $status_badge = 'badge-pending';
                                } elseif ($row['status'] === 'Active') {
                                    $status_badge = 'badge-active';
                                } else {
                                    $status_badge = 'badge-suspended';
                                }
                            ?>
                            <tr class="hover:bg-slate-50 transition group search-item">
                                <td class="px-6 py-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-full bg-slate-100 text-slate-600 flex items-center justify-center font-bold text-xs border border-slate-200">
                                            <?php echo $initial; ?>
                                        </div>
                                        <div>
                                            <p class="font-bold text-slate-800 text-sm"><?php echo htmlspecialchars($row['name']); ?></p>
                                            <p class="text-[10px] text-slate-400 font-mono">ID: <?php echo $row['emp_id']; ?></p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="flex flex-col gap-1">
                                        <span class="text-xs text-slate-600 flex items-center gap-2"><i class="fas fa-envelope text-slate-300 w-3"></i> <?php echo htmlspecialchars($row['email']); ?></span>
                                        <span class="text-xs text-slate-600 flex items-center gap-2"><i class="fas fa-phone text-slate-300 w-3"></i> <?php echo htmlspecialchars($row['phone']); ?></span>
                                    </div>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-white border border-slate-200 rounded-md text-xs font-medium text-slate-600">
                                        <i class="fas fa-map-marker-alt text-slate-300"></i> <?php echo htmlspecialchars($row['assigned_city']); ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="badge <?php echo $status_badge; ?>"><?php echo $row['status']; ?></span>
                                </td>
                                <td class="px-6 py-4 text-right whitespace-nowrap">
                                    <?php if($row['status'] === 'Pending'): ?>
                                        <button onclick="confirmAction('approve', <?php echo $row['emp_id']; ?>)" class="bg-emerald-50 text-emerald-600 hover:bg-emerald-100 hover:text-emerald-700 px-3 py-1.5 rounded-lg text-xs font-bold transition mr-1 border border-emerald-100 shadow-sm">
                                            Approve
                                        </button>
                                        <button onclick="confirmAction('delete', <?php echo $row['emp_id']; ?>)" class="text-slate-300 hover:text-red-500 p-1.5 transition">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    <?php else: ?>
                                        <?php if($row['status'] === 'Active'): ?>
                                            <button onclick="confirmAction('suspend', <?php echo $row['emp_id']; ?>)" class="text-amber-500 hover:bg-amber-50 p-2 rounded-lg transition" title="Suspend"><i class="fas fa-pause"></i></button>
                                        <?php else: ?>
                                            <button onclick="confirmAction('approve', <?php echo $row['emp_id']; ?>)" class="text-emerald-500 hover:bg-emerald-50 p-2 rounded-lg transition" title="Re-Activate"><i class="fas fa-play"></i></button>
                                        <?php endif; ?>
                                        <button onclick="confirmAction('delete', <?php echo $row['emp_id']; ?>)" class="text-slate-300 hover:text-red-500 p-2 rounded-lg transition ml-1" title="Delete"><i class="fas fa-trash-alt"></i></button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php } } ?>
                        </tbody>
                    </table>
                </div>
                
                <?php if($employees->num_rows == 0): ?>
                    <div class="p-12 text-center flex flex-col items-center">
                        <div class="w-16 h-16 bg-slate-50 rounded-full flex items-center justify-center text-slate-300 text-2xl mb-4"><i class="fas fa-user-slash"></i></div>
                        <p class="text-slate-400 font-medium">No agents found.</p>
                        <p class="text-xs text-slate-300 mt-1">New registrations will appear here.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div id="modal" class="fixed inset-0 bg-slate-900/60 hidden z-[2050] flex items-center justify-center p-4 backdrop-blur-sm">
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
        <div class="w-8 h-8 rounded-full <?php echo $toast_type=='success'?'bg-emerald-100 text-emerald-600':($toast_type=='warning'?'bg-amber-100 text-amber-600':'bg-red-100 text-red-600'); ?> flex items-center justify-center text-sm">
            <i class="fas <?php echo $toast_type=='success'?'fa-check':($toast_type=='warning'?'fa-exclamation':'fa-times'); ?>"></i>
        </div>
        <div>
            <h4 class="font-bold text-slate-800 text-sm"><?php echo ucfirst($toast_type); ?></h4>
            <p class="text-xs text-slate-500"><?php echo $toast_msg; ?></p>
        </div>
    </div>
    <?php endif; ?>

    <script>
        // --- 1. MOBILE SIDEBAR TOGGLE ---
        // This button now controls the included sidebar's class
        const mobileBtn = document.getElementById('mobileSidebarBtn');
        const adminSidebar = document.getElementById('adminSidebar'); // ID from sidebar.php

        if(mobileBtn && adminSidebar) {
            mobileBtn.addEventListener('click', (e) => {
                e.stopPropagation(); // Prevent immediate closing
                adminSidebar.classList.toggle('show');
            });

            // Close sidebar when clicking outside on mobile
            document.addEventListener('click', (e) => {
                if (window.innerWidth < 767 && adminSidebar.classList.contains('show')) {
                    if (!adminSidebar.contains(e.target) && e.target !== mobileBtn) {
                        adminSidebar.classList.remove('show');
                    }
                }
            });
        }

        // --- 2. SEARCH FUNCTION ---
        function filterRows(val) {
            let filter = val.toLowerCase();
            document.querySelectorAll('.search-item').forEach(row => {
                let text = row.innerText.toLowerCase();
                row.style.display = text.includes(filter) ? '' : 'none';
            });
        }
        document.getElementById('searchInput').addEventListener('keyup', (e) => filterRows(e.target.value));
        document.getElementById('mobileSearchInput').addEventListener('keyup', (e) => filterRows(e.target.value));

        // --- 3. MODAL LOGIC ---
        const modal = document.getElementById('modal');
        const modalBox = document.getElementById('modalBox');

        function confirmAction(action, id) {
            document.getElementById('formAction').value = action;
            document.getElementById('formId').value = id;
            
            let title, desc, btnText, btnClass, iconHTML, iconClass;
            
            if(action === 'approve') {
                title = "Approve Agent?";
                desc = "This will activate the account and send a Welcome Email.";
                btnText = "Approve Access";
                btnClass = "bg-emerald-600 hover:bg-emerald-700 shadow-emerald-600/30";
                iconClass = "bg-emerald-50 text-emerald-600";
                iconHTML = '<i class="fas fa-user-check"></i>';
            } else if (action === 'delete') {
                title = "Terminate Account?";
                desc = "User will be deleted and receive a Termination Email.";
                btnText = "Delete Permanently";
                btnClass = "bg-red-600 hover:bg-red-700 shadow-red-600/30";
                iconClass = "bg-red-50 text-red-600";
                iconHTML = '<i class="fas fa-user-times"></i>';
            } else if (action === 'suspend') {
                title = "Suspend Access?";
                desc = "User will be blocked and receive a Suspension Email.";
                btnText = "Suspend Now";
                btnClass = "bg-amber-500 hover:bg-amber-600 shadow-amber-500/30";
                iconClass = "bg-amber-50 text-amber-600";
                iconHTML = '<i class="fas fa-ban"></i>';
            }

            document.getElementById('modalTitle').innerText = title;
            document.getElementById('modalDesc').innerText = desc;
            
            const btn = document.getElementById('modalBtn');
            btn.innerText = btnText;
            btn.className = "flex-1 py-3 rounded-xl text-white font-bold shadow-lg transition text-sm " + btnClass;
            
            const ico = document.getElementById('modalIcon');
            ico.className = "w-12 h-12 rounded-full flex items-center justify-center text-xl mb-4 mx-auto " + iconClass;
            ico.innerHTML = iconHTML;

            modal.classList.remove('hidden');
            setTimeout(() => {
                modalBox.classList.remove('scale-95', 'opacity-0');
                modalBox.classList.add('scale-100', 'opacity-100');
            }, 10);
        }

        function closeModal() {
            modalBox.classList.remove('scale-100', 'opacity-100');
            modalBox.classList.add('scale-95', 'opacity-0');
            setTimeout(() => modal.classList.add('hidden'), 300);
        }

        // --- 4. TOAST INIT ---
        const toast = document.getElementById('toast');
        if(toast) {
            setTimeout(() => toast.classList.add('show'), 100);
            setTimeout(() => {
                toast.classList.remove('show');
                setTimeout(() => toast.remove(), 500);
            }, 4000);
        }
    </script>
</body>
</html>