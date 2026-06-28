<?php
// =========================================================
// 1. CONFIGURATION, SESSION & DATABASE
// =========================================================
ob_start(); 
session_start();
ini_set('display_errors', 0); 
error_reporting(E_ALL);

require_once 'db.php'; 

// --- PHPMailer Integration ---
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';
require 'PHPMailer/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

$active_page = 'admin_sell_requests'; // For admin_sidebar.php

// -- Auth Check -- (Left commented out as requested)
/*
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php"); 
    exit();
}
*/

// --- Helper: Send Professional HTML Email ---
function sendAdminEmail($to, $name, $subject, $content) {
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = 'panchasarapoojan2004@gmail.com'; 
        $mail->Password = 'dgek oxte mogm lmob'; 
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port = 465;

        $mail->setFrom('panchasarapoojan2004@gmail.com', 'GadgetGo Admin');
        $mail->addAddress($to, $name);
        $mail->isHTML(true);
        $mail->Subject = $subject;

        $htmlBody = "
        <div style='font-family: Helvetica, Arial, sans-serif; max-width: 600px; margin: 0 auto; background: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; overflow: hidden;'>
            <div style='background: #1e3a8a; padding: 20px; text-align: center;'>
                <h1 style='color: #ffffff; margin: 0; font-size: 24px; font-weight:bold;'>GadgetGo</h1>
            </div>
            <div style='padding: 30px; color: #374151; line-height: 1.6;'>
                $content
            </div>
            <div style='background: #f9fafb; padding: 15px; text-align: center; font-size: 12px; color: #9ca3af;'>
                &copy; " . date('Y') . " GadgetGo. System Generated.
            </div>
        </div>";

        $mail->Body = $htmlBody;
        $mail->send();
        return true;
    } catch (\Exception $e) { return false; }
}

// =========================================================
// 2. BACKEND API CONTROLLER
// =========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ob_clean();
    header('Content-Type: application/json');
    $action = isset($_POST['action']) ? $_POST['action'] : '';

    try {
        // --- REQUESTS MANAGEMENT ---
        if ($action === 'get_requests') {
            $search = isset($_POST['search']) ? $_POST['search'] : '';
            $userId = isset($_POST['user_id']) ? intval($_POST['user_id']) : 0;
            
            $whereClause = "WHERE 1=1";
            if (!empty($search)) {
                $search = $conn->real_escape_string($search);
                $whereClause .= " AND (sr.request_id LIKE '%$search%' OR u.u_name LIKE '%$search%' OR b.brand_name LIKE '%$search%' OR m.model_name LIKE '%$search%')";
            }
            if ($userId > 0) {
                $whereClause .= " AND sr.user_id = $userId";
            }

            $sql = "SELECT sr.request_id, sr.best_price, sr.final_agreed_price, sr.logistics_status, sr.payout_status, sr.payment_method, sr.created_at,
                    b.brand_name, m.model_name, s.series_name, mv.ram, mv.rom, c.color_name,
                    u.u_name, u.phone_no, a.add1, a.area, a.pincode,
                    e.name as emp_name, e.phone as emp_phone
                    FROM sell_requests sr
                    LEFT JOIN model_variants mv ON sr.variant_id = mv.variant_id
                    LEFT JOIN models m ON mv.model_id = m.model_id
                    LEFT JOIN series s ON m.series_id = s.series_id
                    LEFT JOIN brands b ON s.brand_id = b.brand_id
                    LEFT JOIN colors c ON sr.color_id = c.color_id
                    LEFT JOIN user u ON sr.user_id = u.user_id
                    LEFT JOIN address a ON sr.address_id = a.add_id
                    LEFT JOIN employees e ON sr.employee_id = e.emp_id
                    $whereClause
                    ORDER BY sr.request_id DESC LIMIT 100";
            
            $res = $conn->query($sql);
            $data = [];
            if ($res) {
                while($row = $res->fetch_assoc()) {
                    $data[] = $row;
                }
            }
            
            echo json_encode(['success' => true, 'data' => $data]);
            exit;
        }

        // --- ASSIGN TASK ---
        if ($action === 'assign_task') {
            $req_id = intval($_POST['req_id']);
            $emp_id = intval($_POST['emp_id']);

            $infoSql = "SELECT e.email, e.name, sr.request_id, b.brand_name, m.model_name, a.add1, a.area, a.pincode 
                        FROM employees e, sell_requests sr 
                        JOIN model_variants mv ON sr.variant_id=mv.variant_id 
                        JOIN models m ON mv.model_id=m.model_id 
                        JOIN series s ON m.series_id=s.series_id 
                        JOIN brands b ON s.brand_id=b.brand_id
                        JOIN address a ON sr.address_id=a.add_id
                        WHERE e.emp_id=$emp_id AND sr.request_id=$req_id";
            $infoRes = $conn->query($infoSql);
            if (!$infoRes || $infoRes->num_rows === 0) {
                echo json_encode(['success' => false, 'msg' => 'Invalid assignment data']);
                exit;
            }
            $info = $infoRes->fetch_assoc();

            $stmt = $conn->prepare("UPDATE sell_requests SET employee_id=?, logistics_status='Out for Pickup' WHERE request_id=?");
            if (!$stmt) {
                echo json_encode(['success' => false, 'msg' => 'SQL Prepare Error']);
                exit;
            }
            $stmt->bind_param("ii", $emp_id, $req_id);
            
            if ($stmt->execute()) {
                $emailContent = "
                    <h2 style='color:#1e40af;'>New Pickup Assigned</h2>
                    <p>Hi <b>{$info['name']}</b>,</p>
                    <p>You have been assigned a new pickup task.</p>
                    <div style='background:#f3f4f6; padding:15px; border-radius:8px; margin:15px 0;'>
                        <p style='margin:5px 0;'><b>Order ID:</b> #{$req_id}</p>
                        <p style='margin:5px 0;'><b>Device:</b> {$info['brand_name']} {$info['model_name']}</p>
                        <p style='margin:5px 0;'><b>Location:</b> {$info['add1']}, {$info['area']} - {$info['pincode']}</p>
                    </div>
                    <a href='http://gadgetgo.free.nf/employee_login.php' style='display:inline-block; background:#2563eb; color:white; padding:10px 20px; text-decoration:none; border-radius:5px; font-weight:bold;'>Go to Console</a>
                ";
                sendAdminEmail($info['email'], $info['name'], "New Assignment - Order #$req_id", $emailContent);
                echo json_encode(['success' => true, 'msg' => 'Task assigned successfully']);
            } else {
                echo json_encode(['success' => false, 'msg' => 'Database update failed']);
            }
            exit;
        }
        
        // --- GET ACTIVE EMPLOYEES LIST (needed for assign modal) ---
        if ($action === 'get_active_employees_list') {
            $sql = "SELECT emp_id, name, assigned_city FROM employees WHERE status='Active'";
            $res = $conn->query($sql);
            $data = [];
            if ($res) {
                while($row = $res->fetch_assoc()) {
                    $data[] = $row;
                }
            }
            echo json_encode(['success' => true, 'data' => $data]);
            exit;
        }

    } catch (\Throwable $e) { echo json_encode(['success' => false, 'msg' => 'System error occurred']); exit; }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Sell Requests | GadgetGo Admin</title>
    
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        body { 
            font-family: 'Inter', sans-serif; 
            background-color: #f6f7f9; 
        }
        
        /* --- LAYOUT ADJUSTMENT FOR NEW SIDEBAR --- */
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

        .modal-overlay { background-color: rgba(15, 23, 42, 0.6); backdrop-filter: blur(4px); }
        .modal-enter { animation: zoomIn 0.2s ease-out; }
        @keyframes zoomIn { from{transform:scale(0.95); opacity:0;} to{transform:scale(1); opacity:1;} }
        
        .toast { position: fixed; top: 20px; right: 20px; background: #fff; padding: 16px 24px; border-radius: 12px; box-shadow: 0 10px 30px rgba(0,0,0,0.15); display: flex; align-items: center; gap: 12px; transform: translateX(120%); transition: transform 0.4s cubic-bezier(0.68, -0.55, 0.265, 1.55); z-index: 2000; border-left: 4px solid #10b981; }
        .toast.show { transform: translateX(0); }
        .toast.error { border-left-color: #ef4444; }
        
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
                <h2 class="text-lg font-bold text-slate-800 truncate">Manage Sell Requests</h2>
            </div>
            
            <div class="flex items-center gap-2">
                <div class="w-8 h-8 sm:w-10 sm:h-10 bg-gradient-to-br from-blue-600 to-indigo-600 rounded-full flex items-center justify-center text-white font-bold shadow-lg shadow-blue-200 text-sm sm:text-base">A</div>
            </div>
        </header>

        <main class="flex-1 p-4 sm:p-8 pb-24">
            <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
                <div class="p-6 border-b border-slate-100 flex flex-col sm:flex-row justify-between items-center gap-4">
                    <h3 class="font-bold text-lg text-slate-800">All Sell Requests</h3>
                    <div class="flex gap-2 w-full sm:w-auto">
                        <input type="text" onkeyup="loadRequests(this.value)" id="searchInput" placeholder="Search..." class="bg-slate-50 border border-slate-200 text-sm rounded-lg px-4 py-2 w-full focus:outline-none focus:border-blue-500">
                        <button onclick="loadRequests(document.getElementById('searchInput').value)" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 transition"><i class="fas fa-sync-alt"></i></button>
                    </div>
                </div>
                <div class="overflow-x-auto w-full">
                    <!-- Desktop Table -->
                    <table class="hidden md:table w-full text-sm text-left whitespace-nowrap min-w-[800px]">
                        <thead class="text-xs text-slate-500 uppercase bg-slate-50">
                            <tr>
                                <th class="px-6 py-4">ID</th><th class="px-6 py-4">Device</th><th class="px-6 py-4">Customer</th><th class="px-6 py-4">Address</th>
                                <th class="px-6 py-4">Payment</th><th class="px-6 py-4">Price (Est | Final)</th><th class="px-6 py-4">Status</th><th class="px-6 py-4 text-right">Agent</th>
                            </tr>
                        </thead>
                        <tbody id="all-requests-body" class="divide-y divide-slate-100"></tbody>
                    </table>
                    
                    <!-- Mobile Cards -->
                    <div id="all-requests-mobile" class="md:hidden divide-y divide-slate-100"></div>
                </div>
            </div>
        </main>
    </div>

    <!-- MODALS -->
    <div id="assignModal" class="hidden fixed inset-0 modal-overlay z-[60] flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl w-full max-w-sm p-0 shadow-2xl modal-enter overflow-hidden">
            <div class="bg-blue-600 p-4 text-white text-center relative">
                <button onclick="closeModal('assignModal')" class="absolute top-4 right-4 text-white/80 hover:text-white"><i class="fas fa-times text-lg"></i></button>
                <h3 class="font-bold text-lg">Assign Employee</h3>
                <p class="text-xs opacity-80">Select an active agent for this task</p>
            </div>
            <div class="p-6">
                <div class="bg-slate-50 p-4 rounded-xl border border-slate-100 mb-4 text-sm shadow-sm">
                    <div class="flex justify-between mb-2 pb-2 border-b border-slate-200">
                        <span class="text-slate-500">Device</span>
                        <span class="font-bold text-slate-800 text-right w-32 truncate" id="assignDevice"></span>
                    </div>
                    <div class="flex justify-between mb-2">
                        <span class="text-slate-500">Customer</span>
                        <span class="font-bold text-slate-800 text-right" id="assignCustomer"></span>
                    </div>
                    <div class="flex justify-between mb-2">
                        <span class="text-slate-500">Address</span>
                        <span class="font-bold text-slate-800 text-right truncate w-32" id="assignAddr"></span>
                    </div>
                    <div class="flex justify-between pt-2 border-t border-slate-200 mt-2">
                        <span class="text-slate-500">Est. Payout</span>
                        <span class="font-bold text-emerald-600" id="assignPrice"></span>
                    </div>
                </div>
                <input type="hidden" id="assignReqId">
                <label class="block text-xs font-bold text-slate-500 uppercase mb-1 ml-1">Select Active Agent</label>
                <select id="assignEmpSelect" class="w-full p-3 bg-white border border-slate-200 rounded-lg mb-4 outline-none focus:border-blue-500 text-sm"></select>
                <div class="grid grid-cols-2 gap-3">
                    <button onclick="closeModal('assignModal')" class="py-2.5 rounded-lg border border-slate-200 font-bold text-slate-500 text-sm hover:bg-slate-50 transition">Cancel</button>
                    <button onclick="submitAssignment()" class="py-2.5 rounded-lg bg-blue-600 text-white font-bold text-sm hover:bg-blue-700 shadow-lg transition">Assign Agent</button>
                </div>
            </div>
        </div>
    </div>

    <div id="toast" class="toast"><i class="fas fa-check-circle text-emerald-500 text-xl"></i><div><h4 class="font-bold text-sm text-slate-800">Success</h4><p class="text-xs text-slate-500" id="toastMsg">Action completed.</p></div></div>

    <script>

        // --- UTILS ---
        function showToast(msg, isError = false) { 
            const t = document.getElementById('toast'); 
            document.getElementById('toastMsg').innerText = msg; 
            t.className = isError ? 'toast show error' : 'toast show'; 
            t.querySelector('i').className = isError ? 'fas fa-exclamation-circle text-red-500 text-xl' : 'fas fa-check-circle text-emerald-500 text-xl'; 
            setTimeout(() => t.classList.remove('show'), 3000); 
        }
        function closeModal(id) { document.getElementById(id).classList.add('hidden'); }
        function openModal(id) { document.getElementById(id).classList.remove('hidden'); }

        // --- LOAD REQUESTS ---
        async function loadRequests(query = '') {
            const fd = new FormData(); 
            fd.append('action', 'get_requests'); 
            fd.append('search', query);
            const uid = new URLSearchParams(window.location.search).get('user_id');
            if (uid) fd.append('user_id', uid);
            
            try {
                const res = await fetch('', {method:'POST', body:fd}); 
                const d = await res.json();
                const tbody = document.getElementById('all-requests-body'); 
                tbody.innerHTML = '';
                
                if (!d.data || d.data.length === 0) {
                    tbody.innerHTML = `<tr><td colspan="8" class="px-6 py-12 text-center text-slate-400">No requests found.</td></tr>`;
                    document.getElementById('all-requests-mobile').innerHTML = `<div class="p-12 text-center text-slate-400">No requests found.</div>`;
                    return;
                }

                let desktopHTML = '';
                let mobileHTML = '';

                d.data.forEach(r => {
                    let badge = r.logistics_status === 'Pending' ? 'bg-amber-100 text-amber-700' : (r.logistics_status === 'Out for Pickup' ? 'bg-blue-100 text-blue-700' : (r.logistics_status === 'Picked Up' ? 'bg-indigo-100 text-indigo-700' : 'bg-emerald-100 text-emerald-700'));
                    
                    let mobileBadge = r.logistics_status === 'Pending' ? 'bg-amber-50 text-amber-700 border-amber-200' : (r.logistics_status === 'Out for Pickup' ? 'bg-blue-50 text-blue-700 border-blue-200' : (r.logistics_status === 'Picked Up' ? 'bg-indigo-50 text-indigo-700 border-indigo-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200'));

                    let empDesktop = r.emp_name ? 
                        `<div class="font-bold text-slate-700 text-xs">${r.emp_name}</div><div class="text-[10px] text-slate-400">${r.emp_phone}</div>` : 
                        `<button onclick="openAssignModal(${r.request_id}, '${r.brand_name} ${r.series_name} ${r.model_name}', '${r.u_name}', '${r.add1}, ${r.area}', '${r.best_price}')" class="bg-slate-800 text-white text-[10px] px-3 py-1.5 rounded hover:bg-slate-700 font-bold whitespace-nowrap shadow-sm transition">Assign Agent</button>`;
                    
                    let empMobile = r.emp_name ? 
                        `<div class="mt-3 pt-3 border-t border-slate-100 flex justify-between items-center"><div class="text-[10px] text-slate-400 uppercase font-bold tracking-wider">Agent</div><div class="text-right"><div class="font-bold text-slate-700 text-xs">${r.emp_name}</div><div class="text-[10px] text-slate-400">${r.emp_phone}</div></div></div>` : 
                        `<div class="mt-3"><button onclick="openAssignModal(${r.request_id}, '${r.brand_name} ${r.series_name} ${r.model_name}', '${r.u_name}', '${r.add1}, ${r.area}', '${r.best_price}')" class="w-full bg-slate-800 text-white text-xs py-2.5 rounded-lg hover:bg-slate-700 font-bold shadow-sm transition"><i class="fas fa-user-plus mr-1"></i> Assign Agent</button></div>`;
                    
                    let base = Number(r.final_agreed_price); let displayFinal = base > 0 ? base.toLocaleString() : '-';
                    let bonusTag = ""; 
                    if(r.payment_method === 'Wallet' && base > 0) { displayFinal = (base * 1.02).toLocaleString(undefined, {maximumFractionDigits:0}); bonusTag = "<span class='text-[9px] text-emerald-600 font-bold ml-1'>+2%</span>"; }
                    
                    let payStatus = r.payout_status === 'Paid' ? '<span class="bg-emerald-50 text-emerald-600 px-1.5 py-0.5 rounded text-[9px] font-bold border border-emerald-100">Paid</span>' : '<span class="bg-amber-50 text-amber-600 px-1.5 py-0.5 rounded text-[9px] font-bold border border-amber-100">Pending</span>';
                    let payMethod = r.payment_method ? `<span class="text-[10px] font-medium bg-slate-50 px-1.5 py-0.5 rounded border border-slate-200">${r.payment_method}</span>` : '-';

                    desktopHTML += `
                    <tr class="hover:bg-slate-50 border-b border-slate-100 text-sm transition">
                        <td class="px-6 py-4 font-mono text-xs font-bold text-slate-500">#${r.request_id}</td>
                        <td class="px-6 py-4"><div class="font-bold text-slate-800 text-sm">${r.brand_name} ${r.series_name} ${r.model_name}</div><div class="text-[10px] text-slate-400">${r.ram}/${r.rom} • ${r.color_name}</div></td>
                        <td class="px-6 py-4"><div class="font-bold text-slate-700 text-xs">${r.u_name}</div><div class="text-[10px] text-slate-400">${r.phone_no}</div></td>
                        <td class="px-6 py-4 text-[10px] text-slate-500 max-w-[150px] truncate" title="${r.add1}, ${r.area} - ${r.pincode}">${r.add1}, ${r.area} - ${r.pincode}</td>
                        <td class="px-6 py-4 text-center">${payMethod}</td>
                        <td class="px-6 py-4"><div class="text-[10px] text-slate-400">Est: ₹${Number(r.best_price).toLocaleString()}</div><div class="text-emerald-600 font-bold text-xs">Final: ₹${displayFinal} ${bonusTag}</div></td>
                        <td class="px-6 py-4"><span class="px-2 py-1 rounded text-[10px] font-bold uppercase ${badge}">${r.logistics_status}</span><div class="mt-1">${payStatus}</div></td>
                        <td class="px-6 py-4 text-right">${empDesktop}</td>
                    </tr>`;

                    mobileHTML += `
                    <div class="p-4 bg-white relative overflow-hidden transition">
                        <div class="absolute top-0 right-0 ${mobileBadge} border-b border-l px-3 py-1 rounded-bl-lg text-[9px] font-bold uppercase tracking-wider z-10">
                            ${r.logistics_status}
                        </div>
                        <div class="flex items-center gap-2 mb-2 relative z-0">
                            <span class="font-mono font-bold text-slate-500 bg-slate-50 border border-slate-100 px-2 py-0.5 rounded text-xs shadow-sm">REQ #${r.request_id}</span>
                            ${payStatus}
                            ${r.payment_method ? `<span class="text-[9px] text-slate-500 font-bold border border-slate-200 px-1.5 py-0.5 rounded">${r.payment_method}</span>` : ''}
                        </div>
                        
                        <div class="mb-3">
                            <div class="font-bold text-slate-800 text-base leading-tight mb-0.5">${r.brand_name} ${r.series_name} ${r.model_name}</div>
                            <div class="text-[11px] text-slate-500">${r.ram}/${r.rom} • ${r.color_name}</div>
                        </div>

                        <div class="flex justify-between items-start mb-3 bg-slate-50 p-2.5 rounded-lg border border-slate-100 shadow-sm">
                            <div>
                                <div class="text-[9px] font-bold text-slate-400 uppercase tracking-wider mb-0.5">Customer</div>
                                <div class="font-bold text-slate-700 text-xs">${r.u_name}</div>
                                <div class="text-[10px] text-slate-500">${r.phone_no}</div>
                            </div>
                            <div class="text-right">
                                <div class="text-[9px] font-bold text-slate-400 uppercase tracking-wider mb-0.5">Final Value</div>
                                <div class="text-emerald-600 font-black text-sm">₹${displayFinal} ${bonusTag}</div>
                                <div class="text-[9px] text-slate-400">Est: ₹${Number(r.best_price).toLocaleString()}</div>
                            </div>
                        </div>

                        <div class="text-[10px] text-slate-500 mb-2">
                            <i class="fas fa-map-marker-alt text-slate-400 w-3 text-center mr-1"></i> ${r.add1}, ${r.area} - ${r.pincode}
                        </div>
                        
                        ${empMobile}
                    </div>`;
                });

                tbody.innerHTML = desktopHTML;
                document.getElementById('all-requests-mobile').innerHTML = mobileHTML;
            } catch (e) {
                console.error("Failed to load requests", e);
                showToast("Failed to load data", true);
            }
        }

        // --- ASSIGN MODAL ---
        async function openAssignModal(reqId, device, cust, addr, price) {
            document.getElementById('assignReqId').value = reqId;
            document.getElementById('assignDevice').innerText = device;
            document.getElementById('assignCustomer').innerText = cust;
            document.getElementById('assignAddr').innerText = addr;
            document.getElementById('assignPrice').innerText = '₹' + Number(price).toLocaleString();
            
            try {
                const res = await fetch('', {method:'POST', body:new URLSearchParams({action:'get_active_employees_list'})}); 
                const d = await res.json();
                const sel = document.getElementById('assignEmpSelect'); 
                sel.innerHTML = '<option value="">Select Agent...</option>';
                d.data.forEach(e => { sel.innerHTML += `<option value="${e.emp_id}">${e.name} (${e.assigned_city})</option>`; });
                openModal('assignModal');
            } catch (e) {
                console.error(e);
                showToast("Failed to load agents", true);
            }
        }
        
        async function submitAssignment() {
            const reqId = document.getElementById('assignReqId').value; 
            const empId = document.getElementById('assignEmpSelect').value;
            
            if(!empId) return showToast('Select an agent', true);
            
            const btn = document.querySelector('#assignModal button.bg-blue-600');
            const originalText = btn.innerText;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
            btn.disabled = true;
            
            const fd = new FormData(); 
            fd.append('action','assign_task'); 
            fd.append('req_id', reqId); 
            fd.append('emp_id', empId);
            
            try {
                const res = await fetch('', {method:'POST', body:fd}); 
                const d = await res.json();
                if(d.success) { 
                    showToast(d.msg); 
                    closeModal('assignModal'); 
                    loadRequests(document.getElementById('searchInput').value); 
                } else {
                    showToast(d.msg, true);
                }
            } catch (e) {
                console.error(e);
                showToast("Failed to assign agent", true);
            } finally {
                btn.innerText = originalText;
                btn.disabled = false;
            }
        }

        // INIT
        document.addEventListener('DOMContentLoaded', () => {
            loadRequests();
            
            // Allow checking for search query parameter if coming from dashboard
            const urlParams = new URLSearchParams(window.location.search);
            const searchQuery = urlParams.get('search');
            if (searchQuery) {
                document.getElementById('searchInput').value = searchQuery;
                loadRequests(searchQuery);
            }
        });
    </script>
</body>
</html>