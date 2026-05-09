<?php
// -------------------------------------------------------------------------
// 1. PHP LOGIC & DATABASE
// -------------------------------------------------------------------------

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

require_once 'db.php';

$user_id = (int)$_SESSION['user_id'];

// Fetch User Info for Sidebar
$stmt = $conn->prepare("SELECT u_name, email, city FROM user WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user_info = $stmt->get_result()->fetch_assoc();
$stmt->close();

$u_name = $user_info['u_name'] ?? 'User';
$email = $user_info['email'] ?? '';
$city = $user_info['city'] ?? '';

// Initialize state
$step = 1; // 1 = Verify Current, 2 = Set New
$msg = $error = "";

// -------------------------------------------------------------------------
// HANDLE FORM SUBMISSIONS
// -------------------------------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // --- ACTION: VERIFY CURRENT PASSWORD ---
    if (isset($_POST['action']) && $_POST['action'] === 'verify_current') {
        $current_password = $_POST['current_password'] ?? '';

        $stmt = $conn->prepare("SELECT password FROM user WHERE user_id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $db_hash = $res->fetch_column();
        $stmt->close();

        if ($db_hash && password_verify($current_password, $db_hash)) {
            // Password verified! Set session flag and move to Step 2
            $_SESSION['pwd_verified'] = true; 
            $_SESSION['pwd_verify_time'] = time();
            $step = 2;
        } else {
            $error = "Incorrect current password.";
            $step = 1;
        }
    }

    // --- ACTION: UPDATE NEW PASSWORD ---
    elseif (isset($_POST['action']) && $_POST['action'] === 'update_password') {
        // Security Check: Must have passed Step 1 recently
        if (!isset($_SESSION['pwd_verified']) || (time() - $_SESSION['pwd_verify_time'] > 300)) {
            // Session expired or bypassed (5 min limit)
            $error = "Session expired. Please verify your current password again.";
            $step = 1;
            unset($_SESSION['pwd_verified']);
        } else {
            $new_password = $_POST['new_password'] ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';

            if (strlen($new_password) < 8) {
                $error = "New password must be at least 8 characters.";
                $step = 2; // Stay on step 2
            } elseif ($new_password !== $confirm_password) {
                $error = "New passwords do not match.";
                $step = 2; // Stay on step 2
            } else {
                // Update Database
                $new_hash = password_hash($new_password, PASSWORD_DEFAULT);
                $update = $conn->prepare("UPDATE user SET password = ? WHERE user_id = ?");
                $update->bind_param("si", $new_hash, $user_id);
                
                if ($update->execute()) {
                    $msg = "Password changed successfully.";
                    $step = 1; // Reset to start
                    unset($_SESSION['pwd_verified']); // Clear security flag

                    // Send Security Email
                    $to = $email;
                    $subject = "Security Alert: Password Changed - GadgetGo";
                    $message = "Hello $u_name,\n\nYour password was successfully changed.\nIf this wasn't you, contact support immediately.";
                    $headers = "From: no-reply@gadgetgo.com";
                    @mail($to, $subject, $message, $headers);
                } else {
                    $error = "Database error. Please try again.";
                    $step = 2;
                }
                $update->close();
            }
        }
    }
} else {
    // If not a POST request, clear any verification flags for security
    unset($_SESSION['pwd_verified']);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password - GadgetGo</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #f8fafc; }
        .fade-in { animation: fadeIn 0.5s ease-out; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        .input-group-icon { position: absolute; left: 1rem; top: 50%; transform: translateY(-50%); color: #94a3b8; transition: color 0.2s; }
        .form-input:focus ~ .input-group-icon { color: #2563eb; }
        .eye-toggle { position: absolute; right: 1rem; top: 50%; transform: translateY(-50%); cursor: pointer; color: #94a3b8; transition: color 0.2s; }
        .eye-toggle:hover { color: #475569; }
    </style>
</head>
<body class="text-slate-800">

    <?php include 'header.php'; ?>

    <main class="min-h-screen py-10 px-4 sm:px-6 lg:px-8 mt-12">
        <div class="max-w-6xl mx-auto fade-in">
            <nav class="flex mb-8 text-sm text-slate-500">
                <ol class="inline-flex items-center space-x-1 md:space-x-3">
                    <li class="inline-flex items-center"><a href="home.php" class="hover:text-blue-600">Home</a></li>
                    <li><i class="fa-solid fa-chevron-right text-xs mx-2"></i></li>
                    <li class="inline-flex items-center"><a href="profile.php" class="hover:text-blue-600">My Profile</a></li>
                    <li><i class="fa-solid fa-chevron-right text-xs mx-2"></i></li>
                    <li class="text-slate-800 font-semibold">Change Password</li>
                </ol>
            </nav>

            <div class="grid grid-cols-1 md:grid-cols-12 gap-8">
                
                <div class="md:col-span-4 lg:col-span-3">
                    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden sticky top-24">
                        <div class="h-24 bg-gradient-to-r from-blue-600 to-blue-400"></div>
                        <div class="px-6 pb-6 text-center relative">
                            <div class="w-24 h-24 mx-auto -mt-12 bg-white rounded-full p-1.5 shadow-md">
                                <div class="w-full h-full bg-slate-100 rounded-full flex items-center justify-center text-blue-600 text-3xl font-bold uppercase">
                                    <?php echo substr($u_name, 0, 1); ?>
                                </div>
                            </div>
                            <h2 class="mt-3 text-xl font-bold text-slate-800"><?php echo htmlspecialchars($u_name); ?></h2>
                            <p class="text-sm text-slate-500 mb-4"><?php echo htmlspecialchars($city); ?></p>
                            <div class="border-t border-slate-100 pt-4 flex flex-col gap-2">
                                <a href="profile.php" class="w-full py-2 px-4 rounded-lg text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-blue-600 text-left flex items-center gap-3">
                                    <i class="fa-regular fa-user w-5 text-center"></i> Overview
                                </a>
                                <a href="edit_profile.php" class="w-full py-2 px-4 rounded-lg text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-blue-600 text-left flex items-center gap-3">
                                    <i class="fa-solid fa-pen-to-square w-5 text-center"></i> Edit Details
                                </a>
                                <a href="change_password.php" class="w-full py-2 px-4 rounded-lg text-sm font-medium bg-blue-50 text-blue-600 text-left flex items-center gap-3">
                                    <i class="fa-solid fa-key w-5 text-center"></i> Security
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="md:col-span-8 lg:col-span-9">
                    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-6 sm:p-8">
                        
                        <div class="mb-8">
                            <h1 class="text-2xl font-bold text-slate-800">Change Password</h1>
                            <p class="text-slate-500 text-sm mt-1">Manage your account security.</p>
                        </div>

                        <?php if ($msg): ?>
                            <div class="mb-6 p-4 rounded-xl bg-emerald-50 border border-emerald-100 text-emerald-700 flex items-center gap-3 fade-in">
                                <i class="fa-solid fa-circle-check text-xl"></i>
                                <div><p class="font-semibold text-sm">Success</p><p class="text-xs"><?php echo htmlspecialchars($msg); ?></p></div>
                            </div>
                        <?php endif; ?>

                        <?php if ($error): ?>
                            <div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-100 text-red-700 flex items-center gap-3 fade-in">
                                <i class="fa-solid fa-circle-exclamation text-xl"></i>
                                <div><p class="font-semibold text-sm">Error</p><p class="text-xs"><?php echo htmlspecialchars($error); ?></p></div>
                            </div>
                        <?php endif; ?>

                        <?php if ($step === 1): ?>
                            <div class="fade-in">
                                <div class="bg-blue-50 border border-blue-100 rounded-xl p-4 mb-6 text-sm text-blue-800 flex items-start gap-3">
                                    <i class="fa-solid fa-shield-halved mt-0.5"></i>
                                    <div>
                                        <p class="font-semibold">Verify your identity</p>
                                        <p class="text-xs opacity-80">To set a new password, please enter your current password first.</p>
                                    </div>
                                </div>

                                <form method="post" action="change_password.php">
                                    <input type="hidden" name="action" value="verify_current">
                                    
                                    <div class="mb-6">
                                        <label for="current_password" class="block text-sm font-medium text-slate-700 mb-1.5">Current Password</label>
                                        <div class="relative">
                                            <i class="fa-solid fa-lock input-group-icon"></i>
                                            <input type="password" name="current_password" id="current_password" 
                                                   class="form-input w-full pl-10 pr-10 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition-all placeholder-slate-400" 
                                                   placeholder="Enter your current password" required autofocus>
                                            <i class="fa-regular fa-eye eye-toggle" onclick="togglePwd('current_password', this)"></i>
                                        </div>
                                    </div>

                                    <div class="flex items-center justify-end">
                                        <button type="submit" class="px-6 py-2.5 rounded-xl text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 shadow-lg shadow-blue-500/30 transition-all flex items-center gap-2">
                                            Verify Password <i class="fa-solid fa-arrow-right"></i>
                                        </button>
                                    </div>
                                </form>
                            </div>
                        <?php endif; ?>

                        <?php if ($step === 2): ?>
                            <div class="fade-in">
                                <div class="bg-emerald-50 border border-emerald-100 rounded-xl p-4 mb-6 text-sm text-emerald-800 flex items-start gap-3">
                                    <i class="fa-solid fa-lock-open mt-0.5"></i>
                                    <div>
                                        <p class="font-semibold">Identity Verified</p>
                                        <p class="text-xs opacity-80">You can now set a new password for your account.</p>
                                    </div>
                                </div>

                                <form method="post" action="change_password.php" id="newPwdForm" class="space-y-6">
                                    <input type="hidden" name="action" value="update_password">

                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                        <div>
                                            <label for="new_password" class="block text-sm font-medium text-slate-700 mb-1.5">New Password</label>
                                            <div class="relative">
                                                <i class="fa-solid fa-key input-group-icon"></i>
                                                <input type="password" name="new_password" id="new_password" 
                                                       class="form-input w-full pl-10 pr-10 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition-all placeholder-slate-400" 
                                                       placeholder="Min 8 characters" required autofocus>
                                                <i class="fa-regular fa-eye eye-toggle" onclick="togglePwd('new_password', this)"></i>
                                            </div>
                                            <div id="len-feedback" class="text-xs mt-1.5 h-4"></div>
                                        </div>

                                        <div>
                                            <label for="confirm_password" class="block text-sm font-medium text-slate-700 mb-1.5">Confirm Password</label>
                                            <div class="relative">
                                                <i class="fa-solid fa-check-double input-group-icon"></i>
                                                <input type="password" name="confirm_password" id="confirm_password" 
                                                       class="form-input w-full pl-10 pr-10 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition-all placeholder-slate-400" 
                                                       placeholder="Retype new password" required>
                                                <i class="fa-regular fa-eye eye-toggle" onclick="togglePwd('confirm_password', this)"></i>
                                            </div>
                                            <div id="match-feedback" class="text-xs mt-1.5 h-4"></div>
                                        </div>
                                    </div>

                                    <div class="pt-4 border-t border-slate-100 flex items-center justify-end gap-3">
                                        <a href="change_password.php" class="px-5 py-2.5 rounded-xl text-sm font-semibold text-slate-600 hover:bg-slate-100 transition-colors">Cancel</a>
                                        <button type="submit" class="px-6 py-2.5 rounded-xl text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 shadow-lg shadow-blue-500/30 transition-all">
                                            Update Password
                                        </button>
                                    </div>
                                </form>
                            </div>
                        <?php endif; ?>

                    </div>
                </div>
            </div>
        </div>
    </main>

    <?php include 'footer.php'; ?>

    <script>
        // Toggle Password Visibility
        function togglePwd(id, icon) {
            const input = document.getElementById(id);
            if (input.type === "password") {
                input.type = "text";
                icon.classList.remove("fa-eye");
                icon.classList.add("fa-eye-slash");
            } else {
                input.type = "password";
                icon.classList.remove("fa-eye-slash");
                icon.classList.add("fa-eye");
            }
        }

        // Live Validation (Only active on Step 2)
        document.addEventListener('DOMContentLoaded', () => {
            const newPwd = document.getElementById('new_password');
            const confirmPwd = document.getElementById('confirm_password');
            const lenFeedback = document.getElementById('len-feedback');
            const matchFeedback = document.getElementById('match-feedback');
            const form = document.getElementById('newPwdForm');

            // If we are not on step 2, these elements won't exist
            if (!newPwd) return;

            function validate() {
                let valid = true;
                const val = newPwd.value;
                const conf = confirmPwd.value;

                // Length Check
                if (val.length > 0) {
                    if (val.length < 8) {
                        lenFeedback.textContent = "Password is too short (min 8 chars)";
                        lenFeedback.className = "text-xs mt-1.5 h-4 text-red-500";
                        newPwd.classList.add('border-red-500', 'bg-red-50');
                        newPwd.classList.remove('border-emerald-500', 'bg-emerald-50');
                        valid = false;
                    } else {
                        lenFeedback.textContent = "Length is good";
                        lenFeedback.className = "text-xs mt-1.5 h-4 text-emerald-500";
                        newPwd.classList.remove('border-red-500', 'bg-red-50');
                        newPwd.classList.add('border-emerald-500', 'bg-emerald-50');
                    }
                }

                // Match Check
                if (conf.length > 0) {
                    if (val !== conf) {
                        matchFeedback.textContent = "Passwords do not match";
                        matchFeedback.className = "text-xs mt-1.5 h-4 text-red-500";
                        confirmPwd.classList.add('border-red-500', 'bg-red-50');
                        confirmPwd.classList.remove('border-emerald-500', 'bg-emerald-50');
                        valid = false;
                    } else {
                        matchFeedback.textContent = "Passwords match";
                        matchFeedback.className = "text-xs mt-1.5 h-4 text-emerald-500";
                        confirmPwd.classList.remove('border-red-500', 'bg-red-50');
                        confirmPwd.classList.add('border-emerald-500', 'bg-emerald-50');
                    }
                }

                return valid;
            }

            newPwd.addEventListener('input', validate);
            confirmPwd.addEventListener('input', validate);

            form.addEventListener('submit', (e) => {
                if (!validate() || newPwd.value.length < 8 || newPwd.value !== confirmPwd.value) {
                    e.preventDefault();
                    alert("Please ensure your new password is at least 8 characters and matches the confirmation.");
                }
            });
        });
    </script>
</body>
</html>
<?php
if(isset($conn)) $conn->close();
?>