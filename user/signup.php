<?php
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- 1. CONFIGURATION ---
require 'db.php'; 
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';
require 'PHPMailer/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// --- 2. AJAX HANDLER ---
if (isset($_POST['ajax_check_field']) && isset($_POST['ajax_check_value'])) {
    $field = $_POST['ajax_check_field'];
    $value = trim($_POST['ajax_check_value']);
    $response = ['valid' => false, 'message' => 'Error'];

    if ($conn->connect_error) {
        $response['message'] = 'Database error';
    } else {
        if ($field === 'username') {
            $stmt = $conn->prepare("SELECT user_id FROM user WHERE u_name = ?");
            $stmt->bind_param("s", $value);
            $stmt->execute();
            if ($stmt->get_result()->num_rows > 0) {
                $response['valid'] = false;
                $response['message'] = 'Username is taken';
            } else {
                $response['valid'] = true;
                $response['message'] = 'Username is available';
            }
        } elseif ($field === 'email') {
            $stmt = $conn->prepare("SELECT user_id FROM user WHERE email = ?");
            $stmt->bind_param("s", $value);
            $stmt->execute();
            if ($stmt->get_result()->num_rows > 0) {
                $response['valid'] = false;
                $response['message'] = 'Email is already registered';
            } else {
                $response['valid'] = true;
                $response['message'] = 'Email is valid';
            }
        }
    }
    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

// --- 3. SESSION RESET ---
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    unset($_SESSION['step1_completed'], $_SESSION['step1_data'], $_SESSION['step2_completed'], $_SESSION['step2_data'], $_SESSION['otp']);
}
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$signup_error = '';
$signup_success = false;

// --- 4. EMAIL FUNCTION ---
function sendEmail($to, $subject, $body) {
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = 'panchasarapoojan2004@gmail.com'; 
        $mail->Password = 'dgek oxte mogm lmob'; 
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port = 465;
        $mail->setFrom('panchasarapoojan2004@gmail.com', 'GadgetGo');
        $mail->addAddress($to);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $body;
        $mail->send();
        return true;
    } catch (Exception $e) {
        return false;
    }
}

// --- 5. FORM LOGIC ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($_POST['ajax_check_field'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) die("CSRF validation failed.");

    // STEP 1
    if (isset($_POST['form_type']) && $_POST['form_type'] == 'step1') {
        $u_name = filter_var(trim($_POST['u_name']), FILTER_SANITIZE_STRING);
        $password = $_POST['password'];
        $confirm_password = $_POST['confirm_password'];

        $stmt = $conn->prepare("SELECT user_id FROM user WHERE u_name = ?");
        $stmt->bind_param("s", $u_name);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $signup_error = "Username already exists.";
        } elseif ($password !== $confirm_password) {
            $signup_error = "Passwords do not match.";
        } elseif (strlen($password) < 8) {
            $signup_error = "Password is too short.";
        } else {
            $_SESSION['step1_data'] = ['u_name' => $u_name, 'password' => $password];
            $_SESSION['step1_completed'] = true;
        }
    }

    // STEP 2
    if (isset($_POST['form_type']) && $_POST['form_type'] == 'step2') {
        $email = filter_var(trim($_POST['email']), FILTER_SANITIZE_EMAIL);
        $city = filter_var(trim($_POST['city']), FILTER_SANITIZE_STRING);
        $phone_no = filter_var(trim($_POST['phone_no']), FILTER_SANITIZE_STRING);

        $stmt = $conn->prepare("SELECT user_id FROM user WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $signup_error = "Email already registered.";
        } else {
            $otp = rand(100000, 999999);
            $otpBody = "
            <div style='font-family: Arial, sans-serif; max-width: 500px; margin: auto; padding: 20px; border: 1px solid #e0e0e0; border-radius: 10px;'>
                <h2 style='color: #3b82f6; text-align: center;'>Verify Your Email</h2>
                <p style='text-align: center; color: #555;'>Your One-Time Password (OTP) is:</p>
                <div style='background-color: #f3f4f6; padding: 15px; text-align: center; border-radius: 5px; margin: 20px 0;'>
                    <span style='font-size: 32px; font-weight: bold; letter-spacing: 5px; color: #333;'>$otp</span>
                </div>
            </div>";
            
            if (sendEmail($email, "GadgetGo Verification Code", $otpBody)) {
                $_SESSION['step2_data'] = ['email' => $email, 'city' => $city, 'phone_no' => $phone_no];
                $_SESSION['otp'] = $otp;
                $_SESSION['step2_completed'] = true;
            } else {
                $signup_error = "Failed to send OTP email.";
            }
        }
    }

    // STEP 3
    if (isset($_POST['form_type']) && $_POST['form_type'] == 'step3') {
        if (trim($_POST['otp_code']) == $_SESSION['otp']) {
            $u = $_SESSION['step1_data']['u_name'];
            $p = password_hash($_SESSION['step1_data']['password'], PASSWORD_DEFAULT);
            $e = $_SESSION['step2_data']['email'];
            $c = $_SESSION['step2_data']['city'];
            $ph = $_SESSION['step2_data']['phone_no'];

            $stmt = $conn->prepare("INSERT INTO user (u_name, password, email, city, phone_no) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("sssss", $u, $p, $e, $c, $ph);
            
            if ($stmt->execute()) {
                $signup_success = true;
                
                // --- NEW PROFESSIONAL WELCOME EMAIL ---
                $date = date('F j, Y');
                $welcomeBody = "
                <!DOCTYPE html>
                <html>
                <head>
                <style>
                    body { font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; background-color: #f4f4f7; color: #51545E; margin: 0; padding: 0; }
                    .wrapper { width: 100%; background-color: #f4f4f7; padding: 30px 0; }
                    .content { max-width: 600px; margin: 0 auto; background-color: #ffffff; border-radius: 8px; overflow: hidden; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
                    .header { background: linear-gradient(135deg, #60B5FF, #3b82f6); padding: 30px; text-align: center; }
                    .header h1 { color: #ffffff; margin: 0; font-size: 24px; font-weight: bold; letter-spacing: 1px; }
                    .body { padding: 40px 30px; }
                    .greeting { font-size: 18px; color: #333; margin-bottom: 20px; }
                    .info-box { background-color: #f9fafb; border: 1px solid #e5e7eb; border-radius: 6px; padding: 20px; margin: 25px 0; }
                    .detail-row { display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px dashed #e5e7eb; }
                    .detail-row:last-child { border-bottom: none; }
                    .label { color: #6b7280; font-weight: 600; font-size: 14px; }
                    .value { color: #111827; font-weight: bold; font-size: 14px; text-align: right; }
                    .btn { display: block; width: 200px; margin: 30px auto 0; background-color: #3b82f6; color: #ffffff !important; text-decoration: none; text-align: center; padding: 14px; border-radius: 6px; font-weight: bold; font-size: 16px; transition: background 0.3s; }
                    .footer { background-color: #f9fafb; padding: 20px; text-align: center; font-size: 12px; color: #9ca3af; border-top: 1px solid #e5e7eb; }
                </style>
                </head>
                <body>
                    <div class='wrapper'>
                        <div class='content'>
                            <div class='header'>
                                <h1>Welcome to GadgetGo!</h1>
                            </div>
                            <div class='body'>
                                <p class='greeting'>Hello <strong>$u</strong>,</p>
                                <p>Thank you for joining GadgetGo! Your account has been successfully created. We are excited to have you on board.</p>
                                
                                <div class='info-box'>
                                    <div class='detail-row'><span class='label'>Username</span><span class='value'>$u</span></div>
                                    <div class='detail-row'><span class='label'>Email</span><span class='value'>$e</span></div>
                                    <div class='detail-row'><span class='label'>Phone Number</span><span class='value'>$ph</span></div>
                                    <div class='detail-row'><span class='label'>City</span><span class='value'>$c</span></div>
                                    <div class='detail-row'><span class='label'>Joined On</span><span class='value'>$date</span></div>
                                </div>

                                <p>You can now log in to explore our latest gadgets and manage your profile.</p>
                                <a href='http://gadgetgo.free.nf/go/user/login.php' class='btn'>Login to Dashboard</a>
                            </div>
                            <div class='footer'>
                                <p>&copy; " . date('Y') . " GadgetGo. All rights reserved.</p>
                                <p>This is an automated message, please do not reply.</p>
                            </div>
                        </div>
                    </div>
                </body>
                </html>";

                sendEmail($e, "Welcome to GadgetGo - Account Details", $welcomeBody);
                session_unset(); session_destroy();
            } else {
                $signup_error = "Database error encountered.";
            }
        } else {
            $signup_error = "Invalid OTP Code.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign Up - GadgetGo</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root { --primary: #3b82f6; --success: #10b981; --error: #ef4444; }
        body { background: #f3f4f6; min-height: 100vh; display: flex; align-items: center; justify-content: center; font-family: 'Inter', sans-serif; padding: 20px; }
        
        .main-card {
            background: white; width: 100%; max-width: 1100px; height: 650px;
            display: flex; border-radius: 16px; box-shadow: 0 10px 40px rgba(0,0,0,0.1); overflow: hidden;
        }

        .form-section { width: 45%; padding: 2.5rem; display: flex; flex-direction: column; justify-content: center; overflow-y: auto; }
        .video-section { width: 55%; background-color: #000; position: relative; display: flex; align-items: center; justify-content: center; }
        .video-section video { width: 100%; height: 100%; object-fit: contain; }

        /* Input Styling */
        .input-group { margin-bottom: 1.25rem; }
        .input-box { position: relative; width: 100%; }
        .input-icon-left { position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: #3b82f6; z-index: 10; pointer-events: none; }
        .input-icon-right { position: absolute; right: 16px; top: 50%; transform: translateY(-50%); color: #9ca3af; cursor: pointer; z-index: 10; transition: color 0.2s; }
        .input-icon-right:hover { color: #3b82f6; }

        .form-input { width: 100%; padding: 0.8rem 2.8rem; border: 2px solid #e5e7eb; border-radius: 8px; font-size: 0.95rem; outline: none; transition: all 0.2s; background: #fff; }
        .form-input:focus { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1); }

        .btn-primary { background: linear-gradient(135deg, #3b82f6, #2563eb); color: white; padding: 0.9rem; width: 100%; border-radius: 8px; font-weight: 600; transition: transform 0.2s; }
        .btn-primary:hover { transform: translateY(-1px); }
        .btn-primary:disabled { background: #cbd5e1; cursor: not-allowed; transform: none; opacity: 0.8; }

        .instruction { font-size: 0.75rem; margin-top: 5px; margin-left: 4px; display: none; font-weight: 500; }
        .instruction.valid { color: var(--success); display: block; }
        .instruction.invalid { color: var(--error); display: block; }

        .steps { display: flex; justify-content: center; gap: 15px; margin-bottom: 30px; }
        .step-dot { width: 12px; height: 12px; border-radius: 50%; background: #e5e7eb; transition: all 0.3s; }
        .step-dot.active { background: var(--primary); transform: scale(1.2); }

        /* Success & Confirm Overlay */
        .overlay { position: fixed; inset: 0; background: rgba(0, 0, 0, 0.6); display: flex; align-items: center; justify-content: center; z-index: 999; animation: fadeIn 0.3s ease-out; }
        .hidden { display: none !important; }
        
        .card-popup { background: white; padding: 2rem; border-radius: 16px; width: 90%; max-width: 400px; text-align: center; animation: scaleUp 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275); }
        
        /* Success Animation */
        .checkmark-wrapper { width: 80px; height: 80px; margin: 0 auto 20px; background: #ecfdf5; border-radius: 50%; display: flex; align-items: center; justify-content: center; }
        .checkmark-icon { font-size: 40px; color: #10b981; animation: checkPop 0.6s ease-in-out forwards; }
        .countdown-circle { position: relative; width: 50px; height: 50px; margin: 20px auto 0; }
        .countdown-svg { transform: rotate(-90deg); width: 50px; height: 50px; }
        .countdown-circle circle { fill: none; stroke-width: 4; stroke: #e5e7eb; }
        .countdown-circle circle.progress { stroke: #3b82f6; stroke-dasharray: 126; stroke-dashoffset: 0; animation: countdown 3s linear forwards; }
        .countdown-text { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); font-size: 14px; font-weight: bold; color: #3b82f6; }

        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        @keyframes scaleUp { from { transform: scale(0.9); opacity: 0; } to { transform: scale(1); opacity: 1; } }
        @keyframes checkPop { 0% { transform: scale(0); } 70% { transform: scale(1.2); } 100% { transform: scale(1); } }
        @keyframes countdown { from { stroke-dashoffset: 0; } to { stroke-dashoffset: 126; } }

        @media (max-width: 900px) {
            .main-card { flex-direction: column; height: auto; max-width: 500px; }
            .video-section { width: 100%; height: 250px; order: 1; }
            .form-section { width: 100%; padding: 2rem; order: 2; }
        }
    </style>
</head>
<body>
    <?php include 'header.php'; ?>

    <?php if ($signup_success): ?>
        <div class="overlay">
            <div class="card-popup">
                <div class="checkmark-wrapper"><i class="fas fa-check checkmark-icon"></i></div>
                <h2 class="text-2xl font-bold text-gray-800 mb-2">Success!</h2>
                <p class="text-gray-500 font-medium">Account Created Successfully.</p>
                <div class="countdown-circle">
                    <svg class="countdown-svg"><circle cx="25" cy="25" r="20"></circle><circle class="progress" cx="25" cy="25" r="20"></circle></svg>
                    <span class="countdown-text" id="timer">3</span>
                </div>
                <script>
                    let timeLeft = 3; const timerEl = document.getElementById('timer');
                    setInterval(() => { timeLeft--; if(timeLeft > 0) timerEl.textContent = timeLeft; }, 1000);
                    setTimeout(() => window.location.href = "login.php", 3000);
                </script>
            </div>
        </div>
    <?php endif; ?>

    <div id="confirmModal" class="overlay hidden">
        <div class="card-popup">
            <h2 class="text-xl font-bold text-gray-800 mb-2">Check Email</h2>
            <p class="text-sm text-gray-500 mb-4">We will send a code to:</p>
            <p id="confirmEmailDisplay" class="text-lg font-bold text-blue-600 mb-6 bg-blue-50 py-2 rounded-lg break-all"></p>
            <div class="flex gap-3">
                <button onclick="closeConfirm()" class="w-1/2 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 font-bold rounded-lg">Edit</button>
                <button onclick="submitStep2()" class="w-1/2 py-2 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-lg">Yes, Send Code</button>
            </div>
        </div>
    </div>

    <div class="main-card">
        <div class="form-section">
            <h2 class="text-3xl font-extrabold text-gray-800 text-center mb-6">Create Account</h2>
            
            <div class="steps">
                <div class="step-dot <?php echo !isset($_SESSION['step1_completed']) ? 'active' : ''; ?>"></div>
                <div class="step-dot <?php echo (isset($_SESSION['step1_completed']) && !isset($_SESSION['step2_completed'])) ? 'active' : ''; ?>"></div>
                <div class="step-dot <?php echo isset($_SESSION['step2_completed']) ? 'active' : ''; ?>"></div>
            </div>

            <?php if ($signup_error): ?>
                <div class="bg-red-50 text-red-600 p-3 rounded-lg text-sm text-center mb-5 border border-red-100">
                    <?php echo htmlspecialchars($signup_error); ?>
                </div>
            <?php endif; ?>

            <form method="post" id="step1Form" class="<?php echo isset($_SESSION['step1_completed']) ? 'hidden' : ''; ?>">
                <input type="hidden" name="form_type" value="step1">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                <div class="input-group">
                    <div class="input-box"><i class="fas fa-user input-icon-left"></i><input type="text" id="u_name" name="u_name" class="form-input" placeholder="Username" required></div>
                    <div id="u_msg" class="instruction"></div>
                </div>
                <div class="input-group">
                    <div class="input-box"><i class="fas fa-lock input-icon-left"></i><input type="password" id="password" name="password" class="form-input" placeholder="Password" required><i class="fas fa-eye input-icon-right" onclick="togglePass('password', this)"></i></div>
                    <div id="p_val_msg" class="instruction"></div> 
                </div>
                <div class="input-group">
                    <div class="input-box"><i class="fas fa-lock input-icon-left"></i><input type="password" id="confirm_password" name="confirm_password" class="form-input" placeholder="Confirm Password" required><i class="fas fa-eye input-icon-right" onclick="togglePass('confirm_password', this)"></i></div>
                    <div id="cp_val_msg" class="instruction"></div>
                </div>
                <button type="submit" id="step1Btn" disabled class="btn-primary">Next Step</button>
            </form>

            <form method="post" id="step2Form" class="<?php echo (!isset($_SESSION['step1_completed']) || isset($_SESSION['step2_completed'])) ? 'hidden' : ''; ?>">
                <input type="hidden" name="form_type" value="step2">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                <div class="input-group">
                    <div class="input-box"><i class="fas fa-envelope input-icon-left"></i><input type="email" id="email" name="email" class="form-input" placeholder="Email Address" required></div>
                    <div id="email_msg" class="instruction"></div>
                </div>
                <div class="input-group">
                    <div class="input-box"><i class="fas fa-map-marker-alt input-icon-left"></i><input type="text" id="city" name="city" class="form-input" placeholder="City" required></div>
                </div>
                <div class="input-group">
                    <div class="input-box"><i class="fas fa-phone input-icon-left"></i><input type="text" id="phone_no" name="phone_no" maxlength="10" class="form-input" placeholder="Phone (10 Digits)" required></div>
                </div>
                <div class="flex gap-3 mt-2">
                    <button type="button" id="backBtn" class="w-1/3 py-3 rounded-lg bg-gray-200 hover:bg-gray-300 font-bold text-gray-700 transition">Back</button>
                    <button type="button" id="step2Btn" disabled onclick="openConfirm()" class="w-2/3 btn-primary">Send OTP</button>
                </div>
            </form>

            <form method="post" id="step3Form" class="<?php echo !isset($_SESSION['step2_completed']) ? 'hidden' : ''; ?>">
                <input type="hidden" name="form_type" value="step3">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                <div class="text-center mb-6">
                    <p class="text-gray-500 text-sm">Enter code sent to:</p>
                    <p class="text-blue-600 font-bold"><?php echo isset($_SESSION['step2_data']['email']) ? htmlspecialchars($_SESSION['step2_data']['email']) : ''; ?></p>
                </div>
                <div class="input-group">
                    <div class="input-box"><i class="fas fa-key input-icon-left"></i><input type="text" name="otp_code" maxlength="6" class="form-input text-center text-2xl tracking-widest font-mono font-bold" placeholder="000000" required></div>
                </div>
                <button type="submit" class="btn-primary mt-4">Verify & Finish</button>
            </form>
        </div>
        <div class="video-section"><video autoplay loop muted playsinline><source src="WIN new3.mp4" type="video/mp4"></video></div>
    </div>

    <script>
        function togglePass(id, icon) {
            const input = document.getElementById(id);
            if (input.type === "password") { input.type = "text"; icon.classList.remove("fa-eye"); icon.classList.add("fa-eye-slash"); } 
            else { input.type = "password"; icon.classList.remove("fa-eye-slash"); icon.classList.add("fa-eye"); }
        }

        function checkDB(field, value, msgEl, callback) {
            const formData = new FormData(); formData.append('ajax_check_field', field); formData.append('ajax_check_value', value);
            fetch('', { method: 'POST', body: formData })
                .then(res => res.json())
                .then(data => {
                    msgEl.textContent = data.message; msgEl.className = data.valid ? 'instruction valid' : 'instruction invalid'; callback(data.valid);
                }).catch(() => callback(false));
        }

        const s1 = { u: false, p_len: false, p_match: false };
        const s2 = { e: false, c: false, ph: false };

        function updateBtn1() { document.getElementById('step1Btn').disabled = !(s1.u && s1.p_len && s1.p_match); }
        function updateBtn2() { document.getElementById('step2Btn').disabled = !(s2.e && s2.c && s2.ph); }

        // --- CONFIRMATION MODAL LOGIC ---
        function openConfirm() {
            const email = document.getElementById('email').value;
            document.getElementById('confirmEmailDisplay').textContent = email;
            document.getElementById('confirmModal').classList.remove('hidden');
        }
        function closeConfirm() {
            document.getElementById('confirmModal').classList.add('hidden');
        }
        function submitStep2() {
            document.getElementById('step2Form').submit();
        }

        // Live Email
        let emailTimer;
        const eIn = document.getElementById('email');
        if(eIn) {
            eIn.addEventListener('input', function() {
                clearTimeout(emailTimer);
                const val = this.value.trim(); const msg = document.getElementById('email_msg');
                if(!/^[\w-\.]+@([\w-]+\.)+[\w-]{2,4}$/.test(val)) { msg.textContent = "Invalid format."; msg.className = "instruction invalid"; s2.e = false; updateBtn2(); return; }
                msg.textContent = "Checking..."; msg.className = "instruction"; msg.style.display = "block";
                emailTimer = setTimeout(() => { checkDB('email', val, msg, (valid) => { s2.e = valid; updateBtn2(); }); }, 500);
            });
        }

        // Standard Validation
        const uIn = document.getElementById('u_name');
        if (uIn) { uIn.addEventListener('input', function() { const val = this.value.trim(); const msg = document.getElementById('u_msg'); if (val.length < 6 || !/^[a-zA-Z0-9_]+$/.test(val)) { msg.textContent = "Min 6 chars, alphanumeric."; msg.className = "instruction invalid"; s1.u = false; updateBtn1(); } else { checkDB('username', val, msg, (valid) => { s1.u = valid; updateBtn1(); }); } }); }

        const pIn = document.getElementById('password'); const cpIn = document.getElementById('confirm_password');
        const pMsg = document.getElementById('p_val_msg'); const cpMsg = document.getElementById('cp_val_msg');

        if(pIn) { pIn.addEventListener('input', function() { if(this.value.length >= 8) { pMsg.textContent = "Length ok."; pMsg.className = "instruction valid"; s1.p_len = true; } else { pMsg.textContent = "Must be 8+ chars."; pMsg.className = "instruction invalid"; s1.p_len = false; } if(cpIn.value.length > 0) checkMatch(); updateBtn1(); }); }
        if(cpIn) cpIn.addEventListener('input', checkMatch);
        function checkMatch() { if(cpIn.value === pIn.value && cpIn.value !== '') { cpMsg.textContent = "Match."; cpMsg.className = "instruction valid"; s1.p_match = true; } else { cpMsg.textContent = "No match."; cpMsg.className = "instruction invalid"; s1.p_match = false; } updateBtn1(); }

        const cIn = document.getElementById('city'); if(cIn) cIn.addEventListener('input', function() { s2.c = this.value.trim().length > 0; updateBtn2(); });
        const phIn = document.getElementById('phone_no'); if(phIn) { phIn.addEventListener('input', function() { this.value = this.value.replace(/\D/g, ''); s2.ph = this.value.length === 10; updateBtn2(); }); }

        document.getElementById('backBtn')?.addEventListener('click', function() { document.getElementById('step1Form').classList.remove('hidden'); document.getElementById('step2Form').classList.add('hidden'); });
    </script>
</body>
</html>
<?php ob_end_flush(); ?>