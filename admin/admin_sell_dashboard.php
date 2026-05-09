<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
ob_start();
session_start();
require_once 'db.php';
$active_page = 'admin_sell_dashboard';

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

$total_req = getStat($conn, "SELECT COUNT(*) FROM sell_requests");
$pending_req = getStat($conn, "SELECT COUNT(*) FROM sell_requests WHERE logistics_status='Pending'");
$completed_req = getStat($conn, "SELECT COUNT(*) FROM sell_requests WHERE logistics_status='Picked Up'");
$total_payout = getStat($conn, "SELECT SUM(final_agreed_price) FROM sell_requests WHERE payout_status='Paid'");
$pending_payout = getStat($conn, "SELECT SUM(final_agreed_price) FROM sell_requests WHERE payout_status='Pending' AND logistics_status='Picked Up'");

// Time-based greeting
date_default_timezone_set('Asia/Kolkata');
$hour = date('H');
if ($hour < 12) $greeting = "Good Morning";
elseif ($hour < 17) $greeting = "Good Afternoon";
else $greeting = "Good Evening";

$date_string = date('l, F j, Y');

// Get recent 10
$recent = $conn->query("SELECT sr.request_id, u.u_name, u.phone_no, sr.best_price, sr.created_at, sr.logistics_status FROM sell_requests sr JOIN user u ON sr.user_id=u.user_id ORDER BY sr.created_at DESC LIMIT 10");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sell Dashboard | GadgetGo</title>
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
                <div class="flex flex-col">
                    <h2 class="text-lg font-bold text-slate-800 leading-tight"><?php echo $greeting; ?>, Admin!</h2>
                    <span class="text-[10px] text-slate-400 font-medium hidden sm:block"><?php echo $date_string; ?></span>
                </div>
            </div>
            <div class="flex items-center gap-4">
                <div class="text-right hidden sm:block">
                    <p class="text-xs font-bold text-slate-800">System Admin</p>
                    <p class="text-[10px] text-emerald-500 font-bold"><i class="fas fa-circle text-[8px] mr-1"></i>Online</p>
                </div>
                <div class="w-8 h-8 sm:w-10 sm:h-10 bg-gradient-to-br from-blue-600 to-indigo-600 rounded-full flex items-center justify-center text-white font-bold shadow-lg shadow-blue-200 ring-2 ring-white cursor-pointer hover:scale-105 transition">A</div>
            </div>
        </header>

        <main class="flex-1 p-4 sm:p-8">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                <!-- Card 1 -->
                <div class="bg-gradient-to-br from-blue-500 to-blue-600 rounded-2xl p-6 shadow-lg shadow-blue-200 relative overflow-hidden group">
                    <div class="absolute -right-6 -top-6 w-24 h-24 bg-white/20 rounded-full blur-2xl group-hover:scale-150 transition duration-700"></div>
                    <div class="relative z-10 flex justify-between items-start mb-4">
                        <div class="w-10 h-10 rounded-xl bg-white/20 backdrop-blur-sm text-white flex items-center justify-center text-lg shadow-inner"><i class="fas fa-mobile-alt"></i></div>
                        <span class="bg-white/20 text-white text-[10px] font-bold px-2 py-1 rounded-full backdrop-blur-sm border border-white/20">+12% this week</span>
                    </div>
                    <div class="relative z-10">
                        <p class="text-blue-100 text-xs font-medium uppercase tracking-wider mb-1">Total Requests</p>
                        <h3 class="text-3xl font-black text-white"><?php echo number_format((float)$total_req); ?></h3>
                    </div>
                </div>

                <!-- Card 2 -->
                <div class="bg-gradient-to-br from-amber-500 to-orange-500 rounded-2xl p-6 shadow-lg shadow-amber-200 relative overflow-hidden group">
                    <div class="absolute -right-6 -top-6 w-24 h-24 bg-white/20 rounded-full blur-2xl group-hover:scale-150 transition duration-700"></div>
                    <div class="relative z-10 flex justify-between items-start mb-4">
                        <div class="w-10 h-10 rounded-xl bg-white/20 backdrop-blur-sm text-white flex items-center justify-center text-lg shadow-inner"><i class="fas fa-clock"></i></div>
                        <span class="bg-white/20 text-white text-[10px] font-bold px-2 py-1 rounded-full backdrop-blur-sm border border-white/20">Action Needed</span>
                    </div>
                    <div class="relative z-10">
                        <p class="text-amber-100 text-xs font-medium uppercase tracking-wider mb-1">Pending Pickups</p>
                        <h3 class="text-3xl font-black text-white"><?php echo number_format((float)$pending_req); ?></h3>
                    </div>
                </div>

                <!-- Card 3 -->
                <div class="bg-gradient-to-br from-emerald-500 to-teal-500 rounded-2xl p-6 shadow-lg shadow-emerald-200 relative overflow-hidden group">
                    <div class="absolute -right-6 -top-6 w-24 h-24 bg-white/20 rounded-full blur-2xl group-hover:scale-150 transition duration-700"></div>
                    <div class="relative z-10 flex justify-between items-start mb-4">
                        <div class="w-10 h-10 rounded-xl bg-white/20 backdrop-blur-sm text-white flex items-center justify-center text-lg shadow-inner"><i class="fas fa-check-circle"></i></div>
                        <span class="bg-white/20 text-white text-[10px] font-bold px-2 py-1 rounded-full backdrop-blur-sm border border-white/20">Steady</span>
                    </div>
                    <div class="relative z-10">
                        <p class="text-emerald-100 text-xs font-medium uppercase tracking-wider mb-1">Completed Pickups</p>
                        <h3 class="text-3xl font-black text-white"><?php echo number_format((float)$completed_req); ?></h3>
                    </div>
                </div>

                <!-- Card 4 -->
                <div class="bg-gradient-to-br from-indigo-500 to-purple-600 rounded-2xl p-6 shadow-lg shadow-indigo-200 relative overflow-hidden group">
                    <div class="absolute -right-6 -top-6 w-24 h-24 bg-white/20 rounded-full blur-2xl group-hover:scale-150 transition duration-700"></div>
                    <div class="relative z-10 flex justify-between items-start mb-4">
                        <div class="w-10 h-10 rounded-xl bg-white/20 backdrop-blur-sm text-white flex items-center justify-center text-lg shadow-inner"><i class="fas fa-wallet"></i></div>
                        <span class="bg-white/20 text-white text-[10px] font-bold px-2 py-1 rounded-full backdrop-blur-sm border border-white/20">All Time</span>
                    </div>
                    <div class="relative z-10">
                        <p class="text-indigo-100 text-xs font-medium uppercase tracking-wider mb-1">Total Payouts</p>
                        <h3 class="text-3xl font-black text-white">₹<?php echo number_format((float)$total_payout); ?></h3>
                    </div>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="flex flex-wrap gap-3 mb-8">
                <a href="admin_sell_requests.php" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2.5 rounded-xl text-sm font-bold shadow-lg shadow-blue-200 transition flex items-center gap-2"><i class="fas fa-tasks"></i> Manage Requests</a>
                <a href="admin_sell_finance.php" class="bg-indigo-600 hover:bg-indigo-700 text-white px-5 py-2.5 rounded-xl text-sm font-bold shadow-lg shadow-indigo-200 transition flex items-center gap-2"><i class="fas fa-wallet"></i> Process Payouts</a>
                <a href="admin_emp.php" class="bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 px-5 py-2.5 rounded-xl text-sm font-bold shadow-sm transition flex items-center gap-2"><i class="fas fa-users"></i> Field Agents</a>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
                <!-- Left col: Recent Requests -->
                <div class="lg:col-span-2 bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden flex flex-col">
                    <div class="p-5 sm:p-6 border-b border-slate-100 flex justify-between items-center bg-slate-50/50">
                        <h3 class="font-bold text-lg text-slate-800">Recent Activity</h3>
                        <a href="admin_sell_requests.php" class="text-xs font-bold text-blue-600 hover:text-blue-800 bg-blue-50 hover:bg-blue-100 px-3 py-1.5 rounded-lg transition">View All</a>
                    </div>
                    <div class="flex-1 overflow-x-auto w-full">
                        <!-- Desktop Table -->
                        <table class="hidden md:table w-full text-sm text-left whitespace-nowrap min-w-full">
                            <thead class="text-xs text-slate-400 uppercase bg-white border-b border-slate-100">
                                <tr><th class="px-6 py-4 font-bold">Request ID</th><th class="px-6 py-4 font-bold">Customer</th><th class="px-6 py-4 font-bold">Est. Value</th><th class="px-6 py-4 font-bold">Status</th><th class="px-6 py-4 font-bold">Date</th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-50">
                                <?php if($recent) { mysqli_data_seek($recent, 0); while($r = $recent->fetch_assoc()) { 
                                    $st = $r['logistics_status'];
                                    $bg = 'bg-slate-100 text-slate-600';
                                    if($st == 'Pending') $bg = 'bg-amber-100 text-amber-700';
                                    if($st == 'Out for Pickup') $bg = 'bg-blue-100 text-blue-700';
                                    if($st == 'Picked Up') $bg = 'bg-emerald-100 text-emerald-700';
                                    if($st == 'Cancelled') $bg = 'bg-red-100 text-red-700';
                                ?>
                                <tr class="hover:bg-slate-50 transition cursor-pointer" onclick="window.location='admin_sell_requests.php'">
                                    <td class="px-6 py-4 font-mono font-bold text-slate-500">#<?php echo $r['request_id']; ?></td>
                                    <td class="px-6 py-4">
                                        <div class="font-bold text-slate-800"><?php echo htmlspecialchars($r['u_name']); ?></div>
                                        <div class="text-[10px] text-slate-400"><?php echo htmlspecialchars($r['phone_no']); ?></div>
                                    </td>
                                    <td class="px-6 py-4 text-emerald-600 font-bold">₹<?php echo number_format((float)$r['best_price']); ?></td>
                                    <td class="px-6 py-4"><span class="px-2.5 py-1 <?php echo $bg; ?> text-[10px] font-bold rounded uppercase tracking-wider"><?php echo $st; ?></span></td>
                                    <td class="px-6 py-4 text-slate-500 text-xs font-medium"><?php echo date('M d, Y', strtotime($r['created_at'])); ?></td>
                                </tr>
                                <?php } } ?>
                            </tbody>
                        </table>
                        
                        <!-- Mobile Cards -->
                        <div class="md:hidden divide-y divide-slate-100">
                            <?php if($recent) { mysqli_data_seek($recent, 0); while($r = $recent->fetch_assoc()) { 
                                $st = $r['logistics_status'];
                                $bg = 'bg-slate-100 text-slate-600 border border-slate-200';
                                if($st == 'Pending') $bg = 'bg-amber-50 text-amber-700 border border-amber-200';
                                if($st == 'Out for Pickup') $bg = 'bg-blue-50 text-blue-700 border border-blue-200';
                                if($st == 'Picked Up') $bg = 'bg-emerald-50 text-emerald-700 border border-emerald-200';
                                if($st == 'Cancelled') $bg = 'bg-red-50 text-red-700 border border-red-200';
                            ?>
                            <div class="p-4 hover:bg-slate-50 transition relative overflow-hidden" onclick="window.location='admin_sell_requests.php'">
                                <div class="absolute top-0 right-0 <?php echo $bg; ?> px-3 py-1 rounded-bl-lg text-[9px] font-bold uppercase tracking-wider !border-t-0 !border-r-0">
                                    <?php echo $st; ?>
                                </div>
                                <div class="font-mono font-bold text-slate-500 bg-slate-50 border border-slate-100 px-2 py-0.5 rounded text-xs shadow-sm inline-block mb-3">REQ #<?php echo $r['request_id']; ?></div>
                                <div class="flex justify-between items-end">
                                    <div>
                                        <div class="font-bold text-slate-800 text-sm"><?php echo htmlspecialchars($r['u_name']); ?></div>
                                        <div class="text-[11px] text-slate-500 mb-2"><?php echo htmlspecialchars($r['phone_no']); ?></div>
                                        <div class="text-[10px] font-medium text-slate-400">Date: <?php echo date('M d, Y', strtotime($r['created_at'])); ?></div>
                                    </div>
                                    <div class="text-right">
                                        <div class="text-[9px] font-bold text-slate-400 uppercase tracking-wider mb-0.5">Est. Value</div>
                                        <div class="text-emerald-600 font-black text-lg leading-none">₹<?php echo number_format((float)$r['best_price']); ?></div>
                                    </div>
                                </div>
                            </div>
                            <?php } } ?>
                        </div>
                    </div>
                </div>

                <!-- Right col: Quick Finance Overview -->
                <div class="flex flex-col gap-6">
                    <div class="bg-gradient-to-br from-slate-800 to-slate-900 rounded-2xl p-6 shadow-lg relative overflow-hidden group">
                        <div class="absolute -right-6 -top-6 w-24 h-24 bg-white/10 rounded-full blur-xl group-hover:scale-150 transition duration-700"></div>
                        <h4 class="text-slate-400 text-xs font-bold uppercase tracking-wider mb-4 relative z-10">Pending Payouts</h4>
                        <div class="text-3xl font-black text-white relative z-10 mb-1">₹<?php echo number_format((float)$pending_payout); ?></div>
                        <p class="text-slate-400 text-xs relative z-10 mb-6">Awaiting manual processing</p>
                        <a href="admin_sell_finance.php" class="block w-full py-3 bg-white/10 hover:bg-white/20 text-white text-center rounded-xl text-sm font-bold backdrop-blur-sm transition relative z-10 border border-white/5">Process Now</a>
                    </div>
                    
                    <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-100 flex-1">
                        <h4 class="text-slate-800 font-bold mb-5 flex items-center justify-between">
                            <span>Operations</span>
                            <i class="fas fa-chart-pie text-slate-300"></i>
                        </h4>
                        <div class="space-y-5">
                            <?php 
                                $total = $total_req ?: 1; // avoid division by zero
                                $pct_completed = round(($completed_req / $total) * 100);
                                $pct_pending = round(($pending_req / $total) * 100);
                            ?>
                            <div>
                                <div class="flex justify-between text-xs mb-2">
                                    <span class="font-bold text-slate-600">Completed Pickups</span>
                                    <span class="font-bold text-emerald-600"><?php echo $pct_completed; ?>%</span>
                                </div>
                                <div class="w-full bg-slate-100 rounded-full h-2">
                                    <div class="bg-emerald-500 h-2 rounded-full" style="width: <?php echo $pct_completed; ?>%"></div>
                                </div>
                            </div>
                            <div>
                                <div class="flex justify-between text-xs mb-2">
                                    <span class="font-bold text-slate-600">Pending Pickups</span>
                                    <span class="font-bold text-amber-600"><?php echo $pct_pending; ?>%</span>
                                </div>
                                <div class="w-full bg-slate-100 rounded-full h-2">
                                    <div class="bg-amber-500 h-2 rounded-full" style="width: <?php echo $pct_pending; ?>%"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</body>
</html>
