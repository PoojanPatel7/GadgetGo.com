<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
ob_start();
session_start();
require_once 'db.php';
$active_page = 'admin_sell_finance';

if (!function_exists('getStat')) {
    function getStat($conn, $query) {
        $res = $conn->query($query);
        if ($res) {
            $row = $res->fetch_row();
            return ($row && isset($row[0])) ? $row[0] : 0;
        }
        return 0;
    }
}

// Stats
$total_paid = getStat($conn, "SELECT SUM(final_agreed_price) FROM sell_requests WHERE payout_status='Paid'");
$pending_pay = getStat($conn, "SELECT SUM(final_agreed_price) FROM sell_requests WHERE payout_status='Pending' AND logistics_status='Picked Up'");

$upi_payouts = getStat($conn, "SELECT SUM(final_agreed_price) FROM sell_requests WHERE payout_status='Paid' AND payment_method='UPI'");
$wallet_payouts = getStat($conn, "SELECT SUM(final_agreed_price * 1.02) FROM sell_requests WHERE payout_status='Paid' AND payment_method='Wallet'");

// Fetch all paid requests
$payoutsData = array();
$paid_requests = $conn->query("SELECT sr.request_id, sr.final_agreed_price, sr.payment_method, sr.payout_status, u.u_name, u.phone_no, sr.created_at FROM sell_requests sr JOIN user u ON sr.user_id=u.user_id WHERE sr.payout_status='Paid' ORDER BY sr.request_id DESC");
if($paid_requests) {
    while($r = $paid_requests->fetch_assoc()) {
        $payoutsData[] = $r;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finance | GadgetGo Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f6f7f9; }
        :root { --sb-width: 270px; --sb-width-collapsed: 92px; }
        .main-content { margin-left: var(--sb-width); transition: margin-left 0.3s ease; min-height: 100vh; display: flex; flex-direction: column; }
        @media (max-width: 1024px) { .main-content { margin-left: var(--sb-width-collapsed); } }
        @media (max-width: 767px) { .main-content { margin-left: 0; } .mobile-toggle { display: block; } }
    </style>
</head>
<body>
    <?php include 'admin_sidebar.php'; ?>
    <div class="main-content">
        <header class="bg-white/90 backdrop-blur-md border-b border-gray-200 h-16 flex items-center justify-between px-4 sm:px-8 shrink-0 z-20 sticky top-0">
            <div class="flex items-center gap-3">
                <button id="mobileSidebarBtn" class="mobile-toggle text-slate-500 hover:text-blue-600 p-2 rounded-lg bg-slate-50"><i class="fas fa-bars text-xl"></i></button>
                <h2 class="text-lg font-bold text-slate-800">Finance & Payouts</h2>
            </div>
            <div class="w-8 h-8 sm:w-10 sm:h-10 bg-gradient-to-br from-blue-600 to-indigo-600 rounded-full flex items-center justify-center text-white font-bold shadow-lg shadow-blue-200">A</div>
        </header>

        <main class="flex-1 p-4 sm:p-8">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-100">
                    <p class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-1">Total Paid Out</p>
                    <h3 class="text-2xl font-black text-emerald-600">₹<?php echo number_format((float)$total_paid); ?></h3>
                </div>
                <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-100">
                    <p class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-1">Pending Payouts</p>
                    <h3 class="text-2xl font-black text-amber-600">₹<?php echo number_format((float)$pending_pay); ?></h3>
                </div>
                <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-100">
                    <p class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-1">UPI Payments</p>
                    <h3 class="text-2xl font-black text-blue-600">₹<?php echo number_format((float)$upi_payouts); ?></h3>
                </div>
                <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-100">
                    <p class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-1">Wallet Credits (Inc. Bonus)</p>
                    <h3 class="text-2xl font-black text-indigo-600">₹<?php echo number_format((float)$wallet_payouts); ?></h3>
                </div>
            </div>

            <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
                <div class="p-4 sm:p-6 border-b border-slate-100 flex flex-col sm:flex-row gap-4 justify-between items-start sm:items-center">
                    <h3 class="font-bold text-lg text-slate-800 shrink-0">Payout History</h3>
                    <div class="flex flex-col sm:flex-row gap-3 w-full sm:w-auto">
                        <div class="relative w-full sm:w-56">
                            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
                            <input type="text" id="searchPayouts" placeholder="Search customer, phone, ID..." class="w-full bg-slate-50 border border-slate-200 rounded-lg pl-9 pr-4 py-2 text-sm focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 transition">
                        </div>
                        <select id="filterMethod" class="w-full sm:w-auto bg-slate-50 border border-slate-200 rounded-lg px-4 py-2 text-sm focus:outline-none focus:border-blue-500 cursor-pointer">
                            <option value="all">All Methods</option>
                            <option value="UPI">UPI</option>
                            <option value="Wallet">Wallet</option>
                            <option value="Cash">Cash</option>
                            <option value="Bank">Bank Transfer</option>
                        </select>
                        <select id="sortPayouts" class="w-full sm:w-auto bg-slate-50 border border-slate-200 rounded-lg px-4 py-2 text-sm focus:outline-none focus:border-blue-500 cursor-pointer">
                            <option value="date_desc">Newest First</option>
                            <option value="date_asc">Oldest First</option>
                            <option value="amt_desc">High Amount First</option>
                            <option value="amt_asc">Low Amount First</option>
                        </select>
                    </div>
                </div>
                
                <!-- Desktop Header -->
                <div class="hidden md:grid grid-cols-5 gap-4 px-6 py-4 bg-slate-50 text-xs font-bold text-slate-500 uppercase tracking-wider">
                    <div>ID</div><div>Customer</div><div>Method</div><div>Amount</div><div>Date</div>
                </div>
                
                <div id="payoutList" class="divide-y divide-slate-100">
                    <!-- Populated by JS -->
                </div>
            </div>
        </main>
    </div>

    <script>

        // Parse JSON data safely
        const payoutsData = <?php echo json_encode($payoutsData); ?> || [];

        const searchInput = document.getElementById('searchPayouts');
        const filterMethod = document.getElementById('filterMethod');
        const sortSelect = document.getElementById('sortPayouts');
        const listContainer = document.getElementById('payoutList');

        function renderPayouts() {
            let filtered = payoutsData.filter(p => {
                const term = searchInput.value.toLowerCase();
                const matchesSearch = 
                    (p.request_id && p.request_id.toString().includes(term)) ||
                    (p.u_name && p.u_name.toLowerCase().includes(term)) ||
                    (p.phone_no && p.phone_no.includes(term));
                
                const methodVal = filterMethod.value;
                const matchesMethod = methodVal === 'all' || (p.payment_method && p.payment_method.includes(methodVal));

                return matchesSearch && matchesMethod;
            });

            const sortVal = sortSelect.value;
            filtered.sort((a, b) => {
                let amtA = parseFloat(a.final_agreed_price) || 0;
                let amtB = parseFloat(b.final_agreed_price) || 0;
                if(a.payment_method === 'Wallet') amtA *= 1.02;
                if(b.payment_method === 'Wallet') amtB *= 1.02;

                let dateA = new Date(a.created_at).getTime();
                let dateB = new Date(b.created_at).getTime();

                if(sortVal === 'amt_desc') return amtB - amtA;
                if(sortVal === 'amt_asc') return amtA - amtB;
                if(sortVal === 'date_asc') return dateA - dateB;
                return dateB - dateA; // date_desc default
            });

            if(filtered.length === 0) {
                listContainer.innerHTML = `<div class="p-8 text-center text-slate-500">No payouts match your criteria.</div>`;
                return;
            }

            let html = '';
            filtered.forEach(r => {
                let amt = parseFloat(r.final_agreed_price) || 0;
                let bonus = "";
                if(r.payment_method === 'Wallet') {
                    amt *= 1.02;
                    bonus = `<span class="text-[10px] text-emerald-600 ml-1 bg-emerald-50 px-1.5 py-0.5 rounded">+2% bonus</span>`;
                }
                
                const dateObj = new Date(r.created_at);
                const dateStr = dateObj.toLocaleDateString('en-US', {month: 'short', day: 'numeric', year: 'numeric'}) + ' ' + 
                                dateObj.toLocaleTimeString('en-US', {hour: '2-digit', minute: '2-digit', hour12: false});

                let methodBadgeBg = 'bg-slate-100 border border-slate-200 text-slate-600';
                if(r.payment_method === 'UPI') methodBadgeBg = 'bg-blue-50 border border-blue-200 text-blue-700';
                else if(r.payment_method === 'Wallet') methodBadgeBg = 'bg-indigo-50 border border-indigo-200 text-indigo-700';
                else if(r.payment_method === 'Cash') methodBadgeBg = 'bg-emerald-50 border border-emerald-200 text-emerald-700';
                else if(r.payment_method === 'Bank Transfer' || r.payment_method === 'Bank') methodBadgeBg = 'bg-purple-50 border border-purple-200 text-purple-700';
                
                html += `
                <!-- MOBILE VIEW (Hidden on Desktop) -->
                <div class="md:hidden bg-white border border-slate-200 rounded-xl p-4 mb-4 shadow-sm relative overflow-hidden">
                    <div class="absolute top-0 right-0 ${methodBadgeBg} px-3 py-1 rounded-bl-lg text-[10px] font-bold uppercase tracking-wider !border-t-0 !border-r-0">
                        ${r.payment_method || 'N/A'}
                    </div>
                    
                    <div class="flex justify-between items-center mb-3">
                        <span class="font-mono font-bold text-slate-500 bg-slate-50 border border-slate-100 px-2 py-0.5 rounded text-xs shadow-sm">REQ #${r.request_id}</span>
                    </div>

                    <div class="flex items-start gap-3 mb-4">
                        <div class="w-10 h-10 rounded-full bg-slate-50 border border-slate-100 flex items-center justify-center text-slate-400 shrink-0 shadow-sm">
                            <i class="fas fa-user"></i>
                        </div>
                        <div class="pt-0.5">
                            <div class="font-bold text-slate-800 text-sm leading-tight">${r.u_name || 'Unknown'}</div>
                            <div class="text-[11px] text-slate-500 mt-0.5">${r.phone_no || 'N/A'}</div>
                        </div>
                    </div>

                    <div class="border-t border-slate-100 pt-3 flex justify-between items-end">
                        <div>
                            <div class="text-[9px] font-bold text-slate-400 uppercase tracking-wider mb-0.5">Payout Amount</div>
                            <div class="text-emerald-600 font-black text-xl leading-none">₹${Math.round(amt).toLocaleString('en-IN')}</div>
                            ${bonus ? `<div class="mt-1">${bonus}</div>` : ''}
                        </div>
                        <div class="text-[10px] font-medium text-slate-400 text-right">
                            ${dateStr}
                        </div>
                    </div>
                </div>

                <!-- DESKTOP VIEW (Hidden on Mobile) -->
                <div class="hidden md:grid grid-cols-5 gap-4 px-6 py-4 hover:bg-slate-50 items-center transition border-b border-slate-50">
                    <span class="font-mono font-bold text-slate-500 text-sm">#${r.request_id}</span>
                    <div>
                        <div class="font-bold text-slate-800 text-sm">${r.u_name || 'Unknown'}</div>
                        <div class="text-[10px] text-slate-400">${r.phone_no || 'N/A'}</div>
                    </div>
                    <div><span class="px-2.5 py-1 ${methodBadgeBg} shadow-sm text-xs font-bold rounded uppercase tracking-wider">${r.payment_method || 'N/A'}</span></div>
                    <div class="text-emerald-600 font-black text-sm">₹${Math.round(amt).toLocaleString('en-IN')}${bonus}</div>
                    <span class="text-slate-500 text-xs font-medium">${dateStr}</span>
                </div>
                `;
            });

            listContainer.innerHTML = html;
        }

        // Attach event listeners
        searchInput.addEventListener('input', renderPayouts);
        filterMethod.addEventListener('change', renderPayouts);
        sortSelect.addEventListener('change', renderPayouts);

        // Initial render
        renderPayouts();
    </script>
</body>
</html>
