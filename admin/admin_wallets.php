<?php
// ---------------------------------------------------------
// 1. SYSTEM STABILITY & CONFIG
// ---------------------------------------------------------
// Prevent timeouts on slow email sending
set_time_limit(300); 
// Hide PHP warnings from breaking JSON response
ini_set('display_errors', 0);
error_reporting(E_ALL); 

session_start();

// Security Check
if (!isset($_SESSION['admin_id'])) { header("Location: admin_login.php"); exit(); }

require_once 'db.php';
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';
require 'PHPMailer/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// ---------------------------------------------------------
// 2. PRO EMAIL NOTIFICATION
// ---------------------------------------------------------
function sendAuditEmail($toEmail, $toName, $type, $amount, $newBalance, $source, $reason) {
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = 'panchasarapoojan2004@gmail.com'; // REPLACE
        $mail->Password = 'dgek oxte mogm lmob'; // REPLACE
        $mail->SMTPSecure = 'ssl';
        $mail->Port = 465;
        $mail->Timeout = 10; // Prevent hanging

        $mail->setFrom('panchasarapoojan2004@gmail.com', 'GadgetGo Finance');
        $mail->addAddress($toEmail, $toName);
        $mail->isHTML(true);
        
        $color = ($type == 'Credit') ? '#10b981' : '#ef4444';
        $title = ($type == 'Credit') ? 'Wallet Credited' : 'Wallet Debited';
        $sign = ($type == 'Credit') ? '+' : '-';

        $mail->Subject = "Alert: $title";
        $mail->Body = "
        <div style='font-family:sans-serif;max-width:500px;margin:auto;border:1px solid #e5e7eb;border-radius:12px;overflow:hidden;'>
            <div style='background:#0f172a;padding:20px;text-align:center;color:#fff;font-weight:800;letter-spacing:1px;'>
                GADGETGO WALLET
            </div>
            <div style='padding:30px;background:#fff;'>
                <p style='color:#64748b;font-size:14px;margin:0;'>Hello $toName,</p>
                <div style='margin:20px 0;padding:20px;background:#f8fafc;border-left:5px solid $color;border-radius:8px;'>
                    <p style='color:$color;font-size:28px;font-weight:800;margin:0;'>$sign ₹" . number_format($amount, 2) . "</p>
                    <p style='margin:10px 0 0;font-weight:bold;color:#334155;font-size:14px;'>$source</p>
                    <p style='margin:5px 0 0;color:#64748b;font-size:13px;'>$reason</p>
                </div>
                <p style='text-align:center;font-size:14px;color:#334155;'>Available Balance: <b>₹" . number_format($newBalance, 2) . "</b></p>
            </div>
        </div>";
        $mail->send();
        return true;
    } catch (Exception $e) { return false; }
}

// ---------------------------------------------------------
// 3. BACKEND AJAX API
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    ob_clean(); 
    header('Content-Type: application/json');
    $action = $_POST['action'];

    try {
        // A. FETCH WALLET UI
        if ($action === 'fetch_wallet_details') {
            $wid = intval($_POST['wallet_id']);
            
            // Get User & Transactions
            $u = $conn->query("SELECT u.u_name, u.phone_no, w.balance FROM user u JOIN user_wallets w ON u.user_id = w.user_id WHERE w.wallet_id = $wid")->fetch_assoc();
            $history = $conn->query("SELECT * FROM wallet_transactions WHERE wallet_id = $wid ORDER BY created_at DESC LIMIT 50")->fetch_all(MYSQLI_ASSOC);

            ob_start(); ?>
            
            <div class="flex flex-col h-full">
                <div class="p-6 bg-white border-b border-slate-100 flex-shrink-0 z-20">
                    <button onclick="hideDetails()" class="lg:hidden mb-4 flex items-center gap-2 text-slate-400 font-bold text-xs uppercase tracking-widest hover:text-blue-600 transition">
                        <i class="fas fa-chevron-left"></i> Back to Users
                    </button>

                    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
                        <div>
                            <h2 class="text-2xl font-black text-slate-800 tracking-tight"><?php echo $u['u_name']; ?></h2>
                            <div class="flex items-center gap-2 mt-1">
                                <span class="bg-slate-100 text-slate-500 px-2 py-0.5 rounded text-[10px] font-bold uppercase"><i class="fas fa-phone mr-1"></i> <?php echo $u['phone_no']; ?></span>
                                <span class="bg-slate-100 text-slate-500 px-2 py-0.5 rounded text-[10px] font-bold uppercase">ID: <?php echo str_pad($wid, 4, '0', STR_PAD_LEFT); ?></span>
                            </div>
                        </div>
                        <div class="text-left md:text-right w-full md:w-auto bg-slate-50 p-4 rounded-xl md:bg-transparent md:p-0">
                            <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest">Available Funds</p>
                            <p class="text-3xl font-black text-emerald-600">₹<?php echo number_format($u['balance']); ?></p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3 mt-6">
                        <button onclick="openModal('Credit', <?php echo $wid; ?>)" class="bg-emerald-600 hover:bg-emerald-700 text-white py-3 rounded-xl text-xs font-bold uppercase tracking-widest shadow-lg shadow-emerald-100 transition active:scale-95 flex items-center justify-center gap-2">
                            <i class="fas fa-plus"></i> Credit
                        </button>
                        <button onclick="openModal('Debit', <?php echo $wid; ?>)" class="bg-red-600 hover:bg-red-700 text-white py-3 rounded-xl text-xs font-bold uppercase tracking-widest shadow-lg shadow-red-100 transition active:scale-95 flex items-center justify-center gap-2">
                            <i class="fas fa-minus"></i> Debit
                        </button>
                    </div>
                </div>

                <div class="flex-1 overflow-y-auto p-4 md:p-6 bg-slate-50/50">
                    <h3 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-4 ml-1">Recent Activity</h3>
                    
                    <?php if(empty($history)): ?>
                        <div class="flex flex-col items-center justify-center py-20 opacity-50">
                            <i class="fas fa-receipt text-4xl mb-3 text-slate-300"></i>
                            <p class="text-xs font-bold text-slate-400 uppercase">No Transactions Yet</p>
                        </div>
                    <?php else: ?>
                        <div class="space-y-3">
                            <?php foreach($history as $tx): 
                                $isCredit = $tx['type'] == 'Credit'; 
                                $icon = $isCredit ? 'fa-arrow-down' : 'fa-arrow-up';
                                $bg = $isCredit ? 'bg-emerald-100 text-emerald-600' : 'bg-red-100 text-red-600';
                            ?>
                            <div class="bg-white p-4 rounded-xl border border-slate-100 shadow-sm flex flex-col md:flex-row md:items-center gap-4 hover:shadow-md transition group">
                                <div class="flex items-center gap-4 w-full md:w-auto">
                                    <div class="w-10 h-10 rounded-full flex items-center justify-center flex-shrink-0 <?php echo $bg; ?>">
                                        <i class="fas <?php echo $icon; ?>"></i>
                                    </div>
                                    <div class="flex-1 md:w-32">
                                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wide"><?php echo date('d M Y', strtotime($tx['created_at'])); ?></p>
                                        <p class="text-xs font-bold text-slate-700"><?php echo date('h:i A', strtotime($tx['created_at'])); ?></p>
                                    </div>
                                </div>

                                <div class="flex-1 border-t md:border-t-0 border-slate-100 pt-3 md:pt-0 mt-2 md:mt-0">
                                    <div class="flex justify-between items-center mb-1">
                                        <span class="text-[10px] font-black uppercase px-2 py-0.5 rounded bg-slate-100 text-slate-600"><?php echo $tx['source']; ?></span>
                                        <span class="text-[10px] font-mono text-slate-300 md:hidden">#<?php echo $tx['trans_id']; ?></span>
                                    </div>
                                    <p class="text-xs text-slate-500 font-medium line-clamp-1"><?php echo $tx['description']; ?></p>
                                </div>

                                <div class="flex justify-between items-center md:block text-right border-t md:border-t-0 border-slate-100 pt-3 md:pt-0 mt-2 md:mt-0">
                                    <span class="text-lg font-black <?php echo $isCredit ? 'text-emerald-600' : 'text-slate-800'; ?>">
                                        <?php echo ($isCredit ? '+' : '-') . ' ₹' . number_format($tx['amount']); ?>
                                    </span>
                                    <div class="flex gap-2 justify-end mt-1 md:opacity-0 group-hover:opacity-100 transition-opacity">
                                        <button onclick="reverseTx(<?php echo $tx['trans_id'].','.$wid; ?>)" class="text-[10px] bg-orange-50 text-orange-600 px-2 py-1 rounded font-bold hover:bg-orange-100">Reverse</button>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php echo json_encode(['html' => ob_get_clean()]);
            exit;
        }

        // B. ADJUST FUNDS
        if ($action === 'manual_adjust') {
            $wid = intval($_POST['wallet_id']);
            $amt = floatval($_POST['amount']);
            $type = $_POST['type'];
            $src = trim($conn->real_escape_string($_POST['source']));
            $reason = trim($conn->real_escape_string($_POST['reason']));

            if($amt <= 0 || empty($src) || empty($reason)) throw new Exception("All fields are mandatory.");

            $conn->begin_transaction();
            try {
                $op = ($type == 'Credit') ? "+" : "-";
                $conn->query("UPDATE user_wallets SET balance = balance $op $amt WHERE wallet_id = $wid");
                $stmt = $conn->prepare("INSERT INTO wallet_transactions (wallet_id, amount, type, source, description, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
                $stmt->bind_param("idsss", $wid, $amt, $type, $src, $reason);
                $stmt->execute();
                
                $u = $conn->query("SELECT u.u_name, u.email, w.balance FROM user u JOIN user_wallets w ON u.user_id = w.user_id WHERE w.wallet_id = $wid")->fetch_assoc();
                $conn->commit();

                // Send Email
                sendAuditEmail($u['email'], $u['u_name'], $type, $amt, $u['balance'], $src, $reason);
                echo json_encode(['success' => true, 'msg' => 'Success! Transaction recorded & User notified.']);
            } catch (Exception $e) { $conn->rollback(); throw $e; }
            exit;
        }

        // C. REVERSE
        if ($action === 'reverse_tx') {
            $tx_id = intval($_POST['tx_id']);
            $wid = intval($_POST['wallet_id']);
            $old = $conn->query("SELECT * FROM wallet_transactions WHERE trans_id = $tx_id")->fetch_assoc();
            
            $rev_type = ($old['type'] == 'Credit') ? 'Debit' : 'Credit';
            $rev_amt = $old['amount'];
            $reason = "Reversal: Correction for TX #$tx_id";

            $conn->begin_transaction();
            try {
                $op = ($rev_type == 'Credit') ? "+" : "-";
                $conn->query("UPDATE user_wallets SET balance = balance $op $rev_amt WHERE wallet_id = $wid");
                $stmt = $conn->prepare("INSERT INTO wallet_transactions (wallet_id, amount, type, source, description, reference_id, created_at) VALUES (?, ?, ?, 'Admin Reversal', ?, ?, NOW())");
                $ref = "REV-".$tx_id;
                $stmt->bind_param("idsss", $wid, $rev_amt, $rev_type, $reason, $ref);
                $stmt->execute();
                
                $u = $conn->query("SELECT u.u_name, u.email, w.balance FROM user u JOIN user_wallets w ON u.user_id = w.user_id WHERE w.wallet_id = $wid")->fetch_assoc();
                $conn->commit();

                sendAuditEmail($u['email'], $u['u_name'], $rev_type, $rev_amt, $u['balance'], 'Reversal', $reason);
                echo json_encode(['success' => true, 'msg' => 'Reversed & Email Sent']);
            } catch (Exception $e) { $conn->rollback(); throw $e; }
            exit;
        }

    } catch (Exception $e) { echo json_encode(['success' => false, 'msg' => $e->getMessage()]); exit; }
}

// ---------------------------------------------------------
// 4. MAIN PAGE RENDER
// ---------------------------------------------------------
$stats = $conn->query("SELECT SUM(balance) as total, COUNT(*) as count FROM user_wallets")->fetch_assoc();
$users = $conn->query("SELECT u.u_name, u.email, w.wallet_id, w.balance FROM user u JOIN user_wallets w ON u.user_id = w.user_id ORDER BY w.updated_at DESC");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Wallet Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: #f8fafc; height: 100vh; overflow: hidden; display: flex; }
        
        /* Responsive Split Layout */
        .sidebar { width: 100%; max-width: 400px; background: #fff; border-right: 1px solid #e2e8f0; display: flex; flex-direction: column; z-index: 20; }
        .main-stage { flex: 1; position: relative; background: #f1f5f9; overflow: hidden; }
        
        /* Mobile Overlay Behavior */
        @media (max-width: 1024px) {
            .sidebar { width: 100%; max-width: none; }
            .main-stage { position: fixed; inset: 0; transform: translateX(100%); transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1); z-index: 50; }
            .main-stage.open { transform: translateX(0); }
        }

        .user-item { padding: 16px; border-bottom: 1px solid #f1f5f9; cursor: pointer; transition: 0.2s; border-left: 4px solid transparent; }
        .user-item:hover { background: #f8fafc; }
        .user-item.active { background: #eff6ff; border-left-color: #3b82f6; }
        
        .animate-fade-in { animation: fadeIn 0.4s ease-out; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
    </style>
</head>
<body>

    <div class="sidebar shadow-xl z-20">
        <div class="p-6 border-b border-slate-100 bg-white z-10">
            <div class="flex justify-between items-center mb-6">
                <h1 class="text-xl font-black text-slate-800 tracking-tighter italic"><i class="fas fa-wallet text-blue-600 mr-2"></i>FINANCE</h1>
                <div class="text-right">
                    <p class="text-[9px] font-bold text-slate-400 uppercase tracking-wider">Total Float</p>
                    <p class="text-lg font-black text-slate-800">₹<?php echo number_format($stats['total'] ?? 0); ?></p>
                </div>
            </div>
            <div class="relative">
                <i class="fas fa-search absolute left-4 top-3.5 text-slate-300 text-sm"></i>
                <input type="text" id="search" placeholder="Search user..." class="w-full pl-11 pr-4 py-3 bg-slate-50 border border-slate-100 rounded-xl text-sm font-bold focus:outline-none focus:border-blue-500 transition-all">
            </div>
        </div>
        <div class="flex-1 overflow-y-auto" id="userList">
            <?php while($u = $users->fetch_assoc()): ?>
            <div class="user-item group" onclick="loadWallet(<?php echo $u['wallet_id']; ?>, this)" data-search="<?php echo strtolower($u['u_name'].$u['email']); ?>">
                <div class="flex justify-between items-center">
                    <div>
                        <h4 class="font-bold text-slate-700 text-sm group-hover:text-blue-600 transition-colors"><?php echo $u['u_name']; ?></h4>
                        <p class="text-xs text-slate-400 mt-0.5 truncate w-40"><?php echo $u['email']; ?></p>
                    </div>
                    <span class="text-sm font-black text-slate-900 bg-slate-50 px-2 py-1 rounded">₹<?php echo number_format($u['balance']); ?></span>
                </div>
            </div>
            <?php endwhile; ?>
        </div>
    </div>

    <div class="main-stage" id="detailPanel">
        <div id="detailContent" class="h-full flex flex-col items-center justify-center text-slate-300">
            <div class="w-20 h-20 bg-white rounded-full flex items-center justify-center shadow-sm mb-4"><i class="fas fa-search-dollar text-3xl opacity-20"></i></div>
            <p class="font-black text-xs uppercase tracking-widest opacity-40">Select a wallet to audit</p>
        </div>
    </div>

    <div id="modal" class="fixed inset-0 bg-slate-900/80 z-[100] hidden flex items-center justify-center p-4 backdrop-blur-sm">
        <div class="bg-white w-full max-w-sm rounded-3xl overflow-hidden shadow-2xl animate-fade-in transform scale-100 transition-all">
            <div id="mHead" class="p-6 text-white flex justify-between items-center">
                <h3 class="font-black uppercase tracking-widest text-xs" id="mTitle">Transaction</h3>
                <button onclick="$('#modal').addClass('hidden')" class="opacity-50 hover:opacity-100"><i class="fas fa-times"></i></button>
            </div>
            <div class="p-6 space-y-4">
                <input type="hidden" id="mWid"><input type="hidden" id="mType">
                <div>
                    <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest">Amount (₹)</label>
                    <input type="number" id="mAmt" class="w-full p-4 bg-slate-50 border border-slate-100 rounded-xl font-black text-2xl text-slate-800 focus:outline-none focus:border-blue-500 mt-1" placeholder="0.00" oninput="checkForm()">
                </div>
                <div>
                    <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest">Source / Type</label>
                    <input type="text" id="mSrc" class="w-full p-3 bg-slate-50 border border-slate-100 rounded-xl text-xs font-bold mt-1" placeholder="e.g. Refund, Bonus" oninput="checkForm()">
                </div>
                <div>
                    <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest">Audit Reason</label>
                    <textarea id="mReas" rows="2" class="w-full p-3 bg-slate-50 border border-slate-100 rounded-xl text-xs mt-1" placeholder="Detailed explanation..." oninput="checkForm()"></textarea>
                </div>
                <button onclick="submitTx()" id="mBtn" disabled class="w-full py-4 rounded-xl font-black text-xs uppercase tracking-widest text-white opacity-50 cursor-not-allowed transition shadow-lg mt-2">Confirm & Send Email</button>
            </div>
        </div>
    </div>

    <script>
        function loadWallet(id, el) {
            $('.user-item').removeClass('active'); $(el).addClass('active');
            $('#detailContent').html('<div class="h-full flex items-center justify-center"><i class="fas fa-circle-notch fa-spin text-4xl text-blue-500"></i></div>');
            
            // Slide in on Mobile
            if($(window).width() <= 1024) $('#detailPanel').addClass('open');

            $.post('', { action: 'fetch_wallet_details', wallet_id: id }, function(res) {
                $('#detailContent').html(res.html);
            }, 'json');
        }

        function hideDetails() { $('#detailPanel').removeClass('open'); }

        function openModal(type, wid) {
            $('#mWid').val(wid); $('#mType').val(type);
            $('#mTitle').text(type + ' Adjustment');
            $('#mAmt, #mSrc, #mReas').val('');
            
            const color = type == 'Credit' ? '#10b981' : '#ef4444';
            $('#mHead, #mBtn').css('background', color);
            
            $('#modal').removeClass('hidden').addClass('flex');
            checkForm();
        }

        function checkForm() {
            const valid = $('#mAmt').val() > 0 && $('#mSrc').val() && $('#mReas').val();
            $('#mBtn').prop('disabled', !valid).css('opacity', valid ? 1 : 0.5).css('cursor', valid ? 'pointer' : 'not-allowed');
        }

        function submitTx() {
            $('#mBtn').text('Processing...').prop('disabled', true);
            const data = {
                action: 'manual_adjust',
                wallet_id: $('#mWid').val(),
                amount: $('#mAmt').val(),
                type: $('#mType').val(),
                source: $('#mSrc').val(),
                reason: $('#mReas').val()
            };
            $.post('', data, function(res) {
                alert(res.msg);
                if(res.success) loadWallet($('#mWid').val(), $('.user-item.active'));
                $('#modal').addClass('hidden');
            }, 'json');
        }

        function reverseTx(txId, wid) {
            if(!confirm("Reverse this transaction? User will be notified.")) return;
            $.post('', { action: 'reverse_tx', tx_id: txId, wallet_id: wid }, function(res) {
                alert(res.msg);
                if(res.success) loadWallet(wid, $('.user-item.active'));
            }, 'json');
        }

        $('#search').on('keyup', function() {
            var v = $(this).val().toLowerCase();
            $('.user-item').filter(function() { $(this).toggle($(this).data('search').indexOf(v) > -1) });
        });
    </script>
</body>
</html>