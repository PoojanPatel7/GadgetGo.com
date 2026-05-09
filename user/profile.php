<?php
// -------------------------------------------------------------------------
// 1. SESSION & DATABASE CONNECTION
// -------------------------------------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Include database connection
require_once 'db.php'; // Assumes $conn is mysqli

$user_id = (int)$_SESSION['user_id'];

// -------------------------------------------------------------------------
// 2. FETCH DATA
// -------------------------------------------------------------------------

// A. User Details
$stmt = $conn->prepare("SELECT u_name, email, city, phone_no FROM user WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

// B. Total Orders Count
$stmt = $conn->prepare("SELECT COUNT(*) as total FROM orders WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$orders_count = $stmt->get_result()->fetch_assoc()['total'];
$stmt->close();

// C. Total Sell Requests Count
$stmt = $conn->prepare("SELECT COUNT(*) as total FROM sell_requests WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$sells_count = $stmt->get_result()->fetch_assoc()['total'];
$stmt->close();

// D. Wallet Balance
$stmt = $conn->prepare("SELECT balance FROM user_wallets WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$res = $stmt->get_result();
$wallet_balance = ($res->num_rows > 0) ? $res->fetch_assoc()['balance'] : 0.00;
$stmt->close();

// Initials for Avatar
$initials = strtoupper(substr($user['u_name'], 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Dashboard - GadgetGo</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { 
            font-family: 'Plus Jakarta Sans', sans-serif; 
            background-color: #f8fafc; 
        }
        
        /* Smooth Entrance Animations */
        .fade-in-up { 
            animation: fadeInUp 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards; 
            opacity: 0; 
            transform: translateY(20px); 
        }
        @keyframes fadeInUp { 
            to { opacity: 1; transform: translateY(0); } 
        }
        
        /* Card Hover Effects */
        .hover-card-effect { 
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); 
        }
        .hover-card-effect:hover { 
            transform: translateY(-5px); 
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.05), 0 10px 10px -5px rgba(0, 0, 0, 0.02); 
        }

        /* Wallet Premium Gradient */
        .wallet-gradient { 
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 50%, #334155 100%); 
        }
        
        /* Modal Animation */
        .modal-enter {
            animation: modalPop 0.3s cubic-bezier(0.16, 1, 0.3, 1) forwards;
        }
        @keyframes modalPop {
            0% { opacity: 0; transform: scale(0.95) translateY(10px); }
            100% { opacity: 1; transform: scale(1) translateY(0); }
        }
    </style>
</head>
<body class="flex flex-col min-h-screen text-slate-800 selection:bg-indigo-100 selection:text-indigo-900">

    <?php include 'header.php'; ?>

    <main class="flex-grow pt-24 pb-16 px-4 sm:px-6 lg:px-8 max-w-7xl mx-auto w-full">
        
        <!-- Profile Banner Section -->
        <div class="bg-white rounded-3xl shadow-sm border border-slate-200 overflow-hidden mb-8 fade-in-up" style="animation-delay: 50ms;">
            <!-- Decorative Banner Background -->
            <div class="h-32 sm:h-40 bg-gradient-to-r from-indigo-500 via-purple-500 to-indigo-600 relative overflow-hidden">
                <!-- Abstract circles for decoration -->
                <div class="absolute top-0 right-0 -mr-16 -mt-16 w-64 h-64 rounded-full bg-white opacity-10 blur-2xl"></div>
                <div class="absolute bottom-0 left-0 -ml-16 -mb-16 w-48 h-48 rounded-full bg-indigo-900 opacity-20 blur-xl"></div>
            </div>
            
            <div class="px-6 sm:px-10 pb-8 relative">
                <div class="flex flex-col sm:flex-row items-center sm:items-end sm:justify-between gap-6 -mt-16 sm:-mt-20">
                    
                    <!-- Avatar & Info -->
                    <div class="flex flex-col sm:flex-row items-center sm:items-end gap-6 text-center sm:text-left z-10">
                        <div class="w-28 h-28 sm:w-32 sm:h-32 rounded-full bg-white p-1.5 shadow-lg relative">
                            <div class="w-full h-full rounded-full bg-gradient-to-br from-indigo-500 to-blue-600 flex items-center justify-center text-white text-4xl sm:text-5xl font-bold">
                                <?php echo $initials; ?>
                            </div>
                            <!-- Active Badge -->
                            <div class="absolute bottom-2 right-2 w-5 h-5 bg-green-500 border-4 border-white rounded-full"></div>
                        </div>
                        
                        <div class="pb-2">
                            <p class="text-sm font-semibold text-indigo-600 mb-1">Welcome back,</p>
                            <h1 class="text-3xl font-extrabold text-slate-900 tracking-tight mb-2"><?php echo htmlspecialchars($user['u_name']); ?></h1>
                            <div class="flex flex-wrap justify-center sm:justify-start gap-x-4 gap-y-2 text-sm text-slate-500 font-medium">
                                <span class="flex items-center gap-1.5"><i class="fas fa-envelope text-slate-400"></i> <?php echo htmlspecialchars($user['email']); ?></span>
                                <span class="flex items-center gap-1.5"><i class="fas fa-phone text-slate-400"></i> <?php echo htmlspecialchars($user['phone_no']); ?></span>
                                <span class="flex items-center gap-1.5"><i class="fas fa-map-marker-alt text-slate-400"></i> <?php echo htmlspecialchars($user['city']); ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div class="flex items-center gap-3 pb-2 z-10 w-full sm:w-auto mt-4 sm:mt-0">
                        <a href="edit_profile.php" class="flex-1 sm:flex-none flex items-center justify-center gap-2 px-5 py-2.5 bg-white border border-slate-200 rounded-xl text-slate-700 font-semibold hover:bg-slate-50 hover:border-indigo-200 hover:text-indigo-600 transition-all shadow-sm">
                            <i class="fas fa-pen text-sm"></i> Edit Profile
                        </a>
                        <button onclick="openLogoutModal()" class="flex-1 sm:flex-none flex items-center justify-center gap-2 px-5 py-2.5 bg-white border border-slate-200 rounded-xl text-slate-700 font-semibold hover:bg-rose-50 hover:border-rose-200 hover:text-rose-600 transition-all shadow-sm">
                            <i class="fas fa-sign-out-alt text-sm"></i> Logout
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Dashboard Widgets Grid -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-10">
            
            <!-- Orders Card -->
            <div class="bg-white rounded-3xl p-6 border border-slate-200 hover-card-effect fade-in-up relative overflow-hidden group" style="animation-delay: 150ms;">
                <div class="absolute -right-6 -top-6 text-indigo-50 opacity-[0.03] group-hover:opacity-[0.08] transition-opacity duration-500 transform group-hover:rotate-12 group-hover:scale-110">
                    <i class="fas fa-shopping-bag text-9xl"></i>
                </div>
                
                <div class="relative z-10 flex flex-col h-full justify-between">
                    <div>
                        <div class="w-14 h-14 rounded-2xl bg-indigo-50 text-indigo-600 flex items-center justify-center mb-5 border border-indigo-100 shadow-sm">
                            <i class="fas fa-box-open text-2xl"></i>
                        </div>
                        <h2 class="text-slate-500 font-bold text-xs uppercase tracking-wider mb-2">Total Orders</h2>
                        <div class="flex items-baseline gap-2">
                            <p class="text-4xl font-extrabold text-slate-900 tracking-tight"><?php echo number_format($orders_count); ?></p>
                        </div>
                    </div>
                    
                    <div class="mt-8">
                        <a href="orders.php" class="group/link inline-flex items-center gap-2 text-sm font-bold text-indigo-600 hover:text-indigo-800 transition-colors">
                            View Order History 
                            <i class="fas fa-arrow-right text-xs transform group-hover/link:translate-x-1 transition-transform"></i>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Sell Requests Card -->
            <div class="bg-white rounded-3xl p-6 border border-slate-200 hover-card-effect fade-in-up relative overflow-hidden group" style="animation-delay: 250ms;">
                <div class="absolute -right-6 -top-6 text-emerald-50 opacity-[0.03] group-hover:opacity-[0.08] transition-opacity duration-500 transform group-hover:-rotate-12 group-hover:scale-110">
                    <i class="fas fa-mobile-alt text-9xl"></i>
                </div>
                
                <div class="relative z-10 flex flex-col h-full justify-between">
                    <div>
                        <div class="w-14 h-14 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center mb-5 border border-emerald-100 shadow-sm">
                            <i class="fas fa-hand-holding-dollar text-2xl"></i>
                        </div>
                        <h2 class="text-slate-500 font-bold text-xs uppercase tracking-wider mb-2">Sell Requests</h2>
                        <div class="flex items-baseline gap-2">
                            <p class="text-4xl font-extrabold text-slate-900 tracking-tight"><?php echo number_format($sells_count); ?></p>
                        </div>
                    </div>
                    
                    <div class="mt-8">
                        <a href="sell_requests.php" class="group/link inline-flex items-center gap-2 text-sm font-bold text-emerald-600 hover:text-emerald-800 transition-colors">
                            Check Request Status 
                            <i class="fas fa-arrow-right text-xs transform group-hover/link:translate-x-1 transition-transform"></i>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Wallet Balance Card -->
            <div class="wallet-gradient rounded-3xl p-6 shadow-xl hover-card-effect fade-in-up relative overflow-hidden group text-white border border-slate-700" style="animation-delay: 350ms;">
                <!-- Decorative Glows -->
                <div class="absolute top-0 right-0 w-32 h-32 bg-indigo-500 rounded-full blur-3xl opacity-20 group-hover:opacity-40 transition-opacity duration-500"></div>
                <div class="absolute bottom-0 left-0 w-32 h-32 bg-blue-500 rounded-full blur-3xl opacity-20 group-hover:opacity-40 transition-opacity duration-500"></div>
                
                <div class="absolute -right-4 -bottom-4 opacity-[0.05] group-hover:opacity-[0.1] transition-opacity duration-500 transform group-hover:scale-110">
                    <i class="fas fa-wallet text-9xl text-white"></i>
                </div>
                
                <div class="relative z-10 flex flex-col h-full justify-between">
                    <div>
                        <div class="w-14 h-14 rounded-2xl bg-white/10 backdrop-blur-md flex items-center justify-center text-white mb-5 border border-white/20 shadow-inner">
                            <i class="fas fa-wallet text-2xl"></i>
                        </div>
                        <h2 class="text-slate-300 font-bold text-xs uppercase tracking-wider mb-2">Available Wallet Balance</h2>
                        <div class="flex items-baseline gap-1">
                            <p class="text-4xl font-extrabold text-white tracking-tight">₹<?php echo number_format($wallet_balance, 2); ?></p>
                        </div>
                    </div>
                    
                    <div class="mt-8">
                        <a href="wallet.php" class="group/link inline-flex items-center gap-2 text-sm font-bold text-indigo-200 hover:text-white transition-colors bg-white/5 hover:bg-white/10 px-4 py-2 rounded-lg backdrop-blur-sm border border-white/10 w-max">
                            Manage Funds 
                            <i class="fas fa-arrow-right text-xs transform group-hover/link:translate-x-1 transition-transform"></i>
                        </a>
                    </div>
                </div>
            </div>

        </div>

        <!-- Account Settings Section -->
        <div class="fade-in-up" style="animation-delay: 450ms;">
            <div class="flex items-center gap-3 mb-6 px-2">
                <i class="fas fa-cog text-slate-400 text-xl"></i>
                <h3 class="font-extrabold text-slate-900 text-xl">Account Settings</h3>
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                
                <!-- Setting Tile -->
                <a href="edit_profile.php" class="group flex items-center gap-4 p-5 rounded-2xl bg-white border border-slate-200 hover:border-indigo-300 hover:shadow-md transition-all">
                    <div class="w-12 h-12 rounded-xl bg-slate-50 text-slate-500 flex items-center justify-center group-hover:bg-indigo-50 group-hover:text-indigo-600 transition-colors">
                        <i class="fas fa-user-edit text-lg"></i>
                    </div>
                    <div class="flex-1">
                        <h4 class="font-bold text-slate-800 text-base mb-0.5 group-hover:text-indigo-700 transition-colors">Edit Profile</h4>
                        <p class="text-sm text-slate-500">Update your personal information</p>
                    </div>
                    <div class="text-slate-300 group-hover:text-indigo-400 transform group-hover:translate-x-1 transition-all">
                        <i class="fas fa-chevron-right"></i>
                    </div>
                </a>

                <!-- Setting Tile -->
                <a href="change_password.php" class="group flex items-center gap-4 p-5 rounded-2xl bg-white border border-slate-200 hover:border-indigo-300 hover:shadow-md transition-all">
                    <div class="w-12 h-12 rounded-xl bg-slate-50 text-slate-500 flex items-center justify-center group-hover:bg-indigo-50 group-hover:text-indigo-600 transition-colors">
                        <i class="fas fa-shield-alt text-lg"></i>
                    </div>
                    <div class="flex-1">
                        <h4 class="font-bold text-slate-800 text-base mb-0.5 group-hover:text-indigo-700 transition-colors">Security</h4>
                        <p class="text-sm text-slate-500">Change your account password</p>
                    </div>
                    <div class="text-slate-300 group-hover:text-indigo-400 transform group-hover:translate-x-1 transition-all">
                        <i class="fas fa-chevron-right"></i>
                    </div>
                </a>

                <!-- Setting Tile -->
                <a href="contact.php" class="group flex items-center gap-4 p-5 rounded-2xl bg-white border border-slate-200 hover:border-indigo-300 hover:shadow-md transition-all">
                    <div class="w-12 h-12 rounded-xl bg-slate-50 text-slate-500 flex items-center justify-center group-hover:bg-indigo-50 group-hover:text-indigo-600 transition-colors">
                        <i class="fas fa-headset text-lg"></i>
                    </div>
                    <div class="flex-1">
                        <h4 class="font-bold text-slate-800 text-base mb-0.5 group-hover:text-indigo-700 transition-colors">Help & Support</h4>
                        <p class="text-sm text-slate-500">Get assistance or contact us</p>
                    </div>
                    <div class="text-slate-300 group-hover:text-indigo-400 transform group-hover:translate-x-1 transition-all">
                        <i class="fas fa-chevron-right"></i>
                    </div>
                </a>

            </div>
        </div>

    </main>

    <!-- Refined Logout Modal -->
    <div id="logoutModal" class="fixed inset-0 z-50 hidden">
        <!-- Backdrop -->
        <div class="absolute inset-0 bg-slate-900/40 backdrop-blur-sm transition-opacity" onclick="closeLogoutModal()"></div>
        
        <!-- Modal Content -->
        <div class="relative min-h-screen flex items-center justify-center p-4">
            <div class="bg-white w-full max-w-sm rounded-3xl shadow-2xl p-8 relative z-10 text-center modal-enter">
                
                <div class="absolute top-4 right-4 text-slate-400 hover:text-slate-600 cursor-pointer transition-colors" onclick="closeLogoutModal()">
                    <i class="fas fa-times text-xl"></i>
                </div>

                <div class="w-20 h-20 bg-rose-50 rounded-full flex items-center justify-center mx-auto mb-6 text-rose-500 text-3xl shadow-inner border border-rose-100">
                    <i class="fas fa-sign-out-alt ml-1"></i>
                </div>
                
                <h3 class="text-2xl font-extrabold text-slate-900 mb-2">Ready to leave?</h3>
                <p class="text-slate-500 mb-8 leading-relaxed">Are you sure you want to sign out of your GadgetGo account?</p>
                
                <div class="flex flex-col gap-3">
                    <a href="logout.php" class="w-full py-3.5 rounded-xl bg-rose-600 text-white font-bold hover:bg-rose-700 transition shadow-sm hover:shadow flex items-center justify-center gap-2">
                        Yes, Sign Out
                    </a>
                    <button onclick="closeLogoutModal()" class="w-full py-3.5 rounded-xl bg-slate-50 text-slate-700 font-bold hover:bg-slate-100 transition border border-slate-200">
                        Cancel
                    </button>
                </div>
            </div>
        </div>
    </div>

    <?php include 'footer.php'; ?>

    <script>
        function openLogoutModal() {
            document.getElementById('logoutModal').classList.remove('hidden');
            document.body.style.overflow = 'hidden'; // Prevent background scrolling
        }
        
        function closeLogoutModal() {
            document.getElementById('logoutModal').classList.add('hidden');
            document.body.style.overflow = 'auto'; // Restore background scrolling
        }
    </script>
</body>
</html>
<?php 
if(isset($conn)) {
    $conn->close(); 
}
?>