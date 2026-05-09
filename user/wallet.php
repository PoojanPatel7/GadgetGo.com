<?php
// ---------------------------------------------------------
// 1. CONFIGURATION & BACKEND LOGIC
// ---------------------------------------------------------
ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();

// Auth Check
if (!isset($_SESSION['user_id'])) { header("Location: login1.php"); exit(); }

require 'db.php'; // Ensure db.php has your $conn connection
$user_id = $_SESSION['user_id'];
$msg = ""; 
$msg_type = "";

// --- A. INITIALIZE WALLET (Create if not exists) ---
$stmt = $conn->prepare("SELECT wallet_id, balance FROM user_wallets WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows === 0) {
    $conn->query("INSERT INTO user_wallets (user_id, balance) VALUES ($user_id, 0.00)");
    $wallet_id = $conn->insert_id;
    $balance = 0.00;
} else {
    $row = $res->fetch_assoc();
    $wallet_id = $row['wallet_id'];
    $balance = $row['balance'];
}
$stmt->close();

// --- B. HANDLE ADD MONEY (Self-Post Logic) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_money') {
    $pay_id = $_POST['razorpay_payment_id'] ?? '';
    $amount = floatval($_POST['amount']); // Amount in Rupees

    if ($amount > 0 && !empty($pay_id)) {
        $conn->begin_transaction();
        try {
            // 1. Update Balance
            $upd = $conn->prepare("UPDATE user_wallets SET balance = balance + ? WHERE wallet_id = ?");
            $upd->bind_param("di", $amount, $wallet_id);
            $upd->execute();
            $upd->close();

            // 2. Log Transaction
            $desc = "Added funds to wallet";
            $log = $conn->prepare("INSERT INTO wallet_transactions (wallet_id, amount, type, source, reference_id, description) VALUES (?, ?, 'Credit', 'Razorpay', ?, ?)");
            $log->bind_param("idss", $wallet_id, $amount, $pay_id, $desc);
            $log->execute();
            $log->close();

            $conn->commit();
            
            // Refresh Data
            $balance += $amount;
            $msg = "Success! ₹" . number_format($amount) . " added to your wallet.";
            $msg_type = "success";
        } catch (Exception $e) {
            $conn->rollback();
            $msg = "Transaction failed. Please contact support.";
            $msg_type = "error";
        }
    } else {
        $msg = "Invalid payment details.";
        $msg_type = "error";
    }
}

// --- C. FETCH USER DETAILS (For Razorpay Prefill) ---
$u = $conn->query("SELECT u_name, email, phone_no FROM user WHERE user_id = $user_id")->fetch_assoc();

// --- D. FETCH HISTORY ---
$hist_sql = "SELECT * FROM wallet_transactions WHERE wallet_id = $wallet_id ORDER BY created_at DESC LIMIT 20";
$history = $conn->query($hist_sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Wallet | GadgetGo</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #f8fafc; }
        
        /* Glassmorphism Card */
        .wallet-card {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            position: relative; overflow: hidden; color: white; border-radius: 24px;
            box-shadow: 0 20px 25px -5px rgba(15, 23, 42, 0.1), 0 10px 10px -5px rgba(15, 23, 42, 0.04);
        }
        .wallet-card::after {
            content: ''; position: absolute; top: 0; right: 0; bottom: 0; left: 0;
            background: radial-gradient(circle at top right, rgba(255,255,255,0.1), transparent 40%);
            pointer-events: none;
        }
        
        /* Animations */
        .fade-in { animation: fadeIn 0.5s ease-out; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        
        .loader { border: 3px solid #f3f3f3; border-top: 3px solid #3b82f6; border-radius: 50%; width: 24px; height: 24px; animation: spin 1s linear infinite; display: none; }
        @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
    </style>
</head>
<body class="bg-slate-50 min-h-screen">

    <?php include 'header.php'; ?>

    <main class="max-w-5xl mx-auto px-4 py-8 fade-in">
        
        <div class="flex flex-col md:flex-row justify-between items-center mb-8 gap-4">
            <div>
                <h1 class="text-3xl font-extrabold text-slate-900 tracking-tight">Digital Wallet</h1>
                <p class="text-slate-500 text-sm font-medium mt-1">Manage your funds securely</p>
            </div>
            <a href="profile.php" class="text-sm font-bold text-slate-500 hover:text-blue-600 transition flex items-center gap-2">
                <i class="fas fa-arrow-left"></i> Back to Profile
            </a>
        </div>

        <?php if($msg): ?>
            <div class="mb-6 p-4 rounded-xl flex items-center gap-3 shadow-sm <?php echo $msg_type=='success'?'bg-emerald-50 text-emerald-700 border border-emerald-200':'bg-red-50 text-red-700 border border-red-200'; ?>">
                <i class="fas <?php echo $msg_type=='success'?'fa-check-circle':'fa-exclamation-triangle'; ?> text-xl"></i>
                <span class="font-bold text-sm"><?php echo $msg; ?></span>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            
            <div class="lg:col-span-1 space-y-6">
                
                <div class="wallet-card p-8">
                    <div class="flex justify-between items-start mb-8">
                        <div>
                            <p class="text-slate-400 text-xs font-bold uppercase tracking-widest mb-1">Total Balance</p>
                            <h2 class="text-4xl font-extrabold tracking-tight">₹<?php echo number_format($balance, 2); ?></h2>
                        </div>
                        <div class="w-12 h-12 bg-white/10 rounded-2xl flex items-center justify-center backdrop-blur-sm border border-white/10">
                            <i class="fas fa-wallet text-xl"></i>
                        </div>
                    </div>
                    <div class="flex items-center justify-between text-xs font-mono text-slate-400 border-t border-white/10 pt-4">
                        <span>ID: GG-<?php echo str_pad($wallet_id, 4, '0', STR_PAD_LEFT); ?></span>
                        <span class="text-emerald-400 flex items-center gap-1"><i class="fas fa-circle text-[6px]"></i> Active</span>
                    </div>
                </div>

                <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200">
                    <h3 class="font-bold text-slate-800 mb-4 flex items-center gap-2">
                        <i class="fas fa-plus-circle text-blue-600"></i> Add Funds
                    </h3>
                    
                    <div class="space-y-4">
                        <div class="relative">
                            <span class="absolute left-4 top-1/2 -translate-y-1/2 text-slate-400 font-bold">₹</span>
                            <input type="number" id="addAmount" class="w-full pl-9 pr-4 py-3 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 outline-none focus:border-blue-500 focus:bg-white transition placeholder:text-slate-300" placeholder="0.00">
                        </div>

                        <div class="flex gap-2">
                            <button onclick="setAmt(500)" class="flex-1 py-2 bg-slate-100 rounded-lg text-xs font-bold text-slate-600 hover:bg-blue-50 hover:text-blue-600 transition">+500</button>
                            <button onclick="setAmt(1000)" class="flex-1 py-2 bg-slate-100 rounded-lg text-xs font-bold text-slate-600 hover:bg-blue-50 hover:text-blue-600 transition">+1k</button>
                            <button onclick="setAmt(5000)" class="flex-1 py-2 bg-slate-100 rounded-lg text-xs font-bold text-slate-600 hover:bg-blue-50 hover:text-blue-600 transition">+5k</button>
                        </div>

                        <button id="payBtn" class="w-full bg-slate-900 text-white py-3.5 rounded-xl font-bold text-sm shadow-lg shadow-slate-900/20 hover:bg-slate-800 active:scale-95 transition flex justify-center items-center gap-2">
                            <span>Proceed to Pay</span>
                            <div class="loader" id="btnLoader"></div>
                        </button>
                    </div>
                </div>
            </div>

            <div class="lg:col-span-2">
                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 h-full flex flex-col overflow-hidden">
                    <div class="p-6 border-b border-slate-100 flex justify-between items-center bg-white sticky top-0 z-10">
                        <h3 class="font-bold text-slate-800 text-lg">Transaction History</h3>
                        <button onclick="location.reload()" class="text-slate-400 hover:text-blue-600 p-2 rounded-full hover:bg-slate-50 transition"><i class="fas fa-sync-alt"></i></button>
                    </div>

                    <div class="flex-1 overflow-y-auto p-2 space-y-1 max-h-[600px]">
                        <?php if($history->num_rows > 0): ?>
                            <?php while($row = $history->fetch_assoc()): 
                                $isCredit = $row['type'] === 'Credit';
                                $icon = $isCredit ? 'fa-arrow-down' : 'fa-arrow-up';
                                $iconBg = $isCredit ? 'bg-emerald-100 text-emerald-600' : 'bg-red-100 text-red-600';
                                $amtColor = $isCredit ? 'text-emerald-600' : 'text-slate-800';
                                $sign = $isCredit ? '+' : '-';
                            ?>
                            <div class="p-4 hover:bg-slate-50 rounded-xl transition flex items-center justify-between group border border-transparent hover:border-slate-100">
                                <div class="flex items-center gap-4">
                                    <div class="w-10 h-10 rounded-full <?php echo $iconBg; ?> flex items-center justify-center text-sm shadow-sm group-hover:scale-110 transition">
                                        <i class="fas <?php echo $icon; ?>"></i>
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-slate-800 text-sm"><?php echo htmlspecialchars($row['source']); ?></h4>
                                        <p class="text-xs text-slate-400 mt-0.5"><?php echo date('M d, Y • h:i A', strtotime($row['created_at'])); ?></p>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <span class="block font-bold text-base <?php echo $amtColor; ?>"><?php echo $sign; ?> ₹<?php echo number_format($row['amount']); ?></span>
                                    <span class="text-[10px] font-bold text-slate-300 uppercase tracking-wider"><?php echo $row['type']; ?></span>
                                </div>
                            </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div class="flex flex-col items-center justify-center h-64 text-center">
                                <div class="w-16 h-16 bg-slate-50 rounded-full flex items-center justify-center mb-3 text-slate-300 text-2xl">
                                    <i class="fas fa-receipt"></i>
                                </div>
                                <p class="text-slate-500 font-medium">No transactions yet</p>
                                <p class="text-xs text-slate-400 mt-1">Add money to get started</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

        </div>
    </main>

    <form id="paymentForm" method="POST" style="display:none;">
        <input type="hidden" name="action" value="add_money">
        <input type="hidden" name="razorpay_payment_id" id="rzp_id">
        <input type="hidden" name="amount" id="rzp_amount">
    </form>

    <script>
        function setAmt(val) {
            document.getElementById('addAmount').value = val;
        }

        document.getElementById('payBtn').onclick = function(e){
            e.preventDefault();
            var amt = document.getElementById('addAmount').value;
            var btn = document.getElementById('payBtn');
            var loader = document.getElementById('btnLoader');

            if(!amt || amt < 1) { 
                alert("Please enter a valid amount (Min ₹1)"); 
                return; 
            }

            // Disable button & show loader
            btn.disabled = true;
            btn.classList.add('opacity-75');
            loader.style.display = 'block';

            var options = {
                "key": "YOUR_RAZORPAY_KEY_ID", // REPLACE WITH YOUR ACTUAL KEY
                "amount": amt * 100, // Amount in paise
                "currency": "INR",
                "name": "GadgetGo Wallet",
                "description": "Add Funds to Wallet",
                "image": "https://cdn-icons-png.flaticon.com/512/2331/2331941.png", // Wallet Icon
                "handler": function (response){
                    // On Success: Submit hidden form
                    document.getElementById('rzp_id').value = response.razorpay_payment_id;
                    document.getElementById('rzp_amount').value = amt;
                    document.getElementById('paymentForm').submit();
                },
                "prefill": {
                    "name": "<?php echo $u['u_name']; ?>",
                    "email": "<?php echo $u['email']; ?>",
                    "contact": "<?php echo $u['phone_no']; ?>"
                },
                "theme": { "color": "#0f172a" },
                "modal": {
                    "ondismiss": function(){
                        // Reset button if user closes modal
                        btn.disabled = false;
                        btn.classList.remove('opacity-75');
                        loader.style.display = 'none';
                    }
                }
            };
            
            var rzp1 = new Razorpay(options);
            
            rzp1.on('payment.failed', function (response){
                alert("Payment Failed: " + response.error.description);
                btn.disabled = false;
                btn.classList.remove('opacity-75');
                loader.style.display = 'none';
            });
            
            rzp1.open();
        }
    </script>

</body>
</html>