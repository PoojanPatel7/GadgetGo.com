<?php
// ---------------------------------------------------------
// 1. BACKEND LOGIC (AJAX + FORM HANDLING)
// ---------------------------------------------------------
ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();

if (!file_exists('db.php')) die("Error: db.php file missing.");
require 'db.php';

// --- AJAX HANDLER FOR LIVE DUPLICATE CHECK ---
if (isset($_POST['check_duplicate'])) {
    $field = $_POST['field']; // 'email' or 'phone'
    $value = trim($_POST['value']);
    
    // Security: Only allow specific fields
    if ($field !== 'email' && $field !== 'phone') { echo json_encode(['exists' => false]); exit; }

    $stmt = $conn->prepare("SELECT emp_id FROM employees WHERE $field = ?");
    $stmt->bind_param("s", $value);
    $stmt->execute();
    $stmt->store_result();
    
    echo json_encode(['exists' => $stmt->num_rows > 0]);
    exit;
}
// ------------------------------------------------

// PHPMailer Setup
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';
require 'PHPMailer/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$msg = "";
$msg_type = "";

// FORM SUBMISSION
if ($_SERVER["REQUEST_METHOD"] == "POST" && !isset($_POST['check_duplicate'])) {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $city = $_POST['assigned_city'];
    $pass = $_POST['password'];
    $terms = isset($_POST['terms']) ? 1 : 0;

    if (!$terms) {
        $msg = "Please accept the Privacy Policy."; $msg_type = "error";
    } else {
        // Double check duplicates server-side
        $check = $conn->prepare("SELECT emp_id FROM employees WHERE email = ? OR phone = ?");
        $check->bind_param("ss", $email, $phone);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $msg = "Account already exists."; $msg_type = "error";
        } else {
            $hashed_pass = password_hash($pass, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO employees (name, email, phone, password, assigned_city, status) VALUES (?, ?, ?, ?, ?, 'Pending')");
            $stmt->bind_param("sssss", $name, $email, $phone, $hashed_pass, $city);

            if ($stmt->execute()) {
                // Email Notification Logic
                $mail = new PHPMailer(true);
                try {
                    $mail->isSMTP();
                    $mail->Host = 'smtp.gmail.com';
                    $mail->SMTPAuth = true;
                    $mail->Username = 'panchasarapoojan2004@gmail.com'; 
                    $mail->Password = 'dgek oxte mogm lmob'; 
                    $mail->SMTPSecure = 'ssl';
                    $mail->Port = 465;

                    $mail->setFrom('panchasarapoojan2004@gmail.com', 'GadgetGo HR');
                    $mail->addAddress($email, $name);
                    $mail->isHTML(true);
                    $mail->Subject = "Application Received - GadgetGo Logistics";
                    $mail->Body = "<h3>Application Received</h3><p>Hi $name,</p><p>We have received your request to join the team in <b>$city</b>. Our admin will review your details shortly.</p>";
                    $mail->send();
                } catch (Exception $e) {}

                $msg = "Application Submitted Successfully!"; $msg_type = "success";
            } else {
                $msg = "System Error."; $msg_type = "error";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Join Logistics Team | GadgetGo</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #f8fafc; }
        
        /* Mobile Optimizations */
        .form-container { min-height: 100vh; display: flex; flex-direction: column; }
        @media (min-width: 1024px) { .form-container { flex-direction: row; height: 100vh; overflow: hidden; } }

        .input-wrapper { position: relative; margin-bottom: 1rem; }
        .form-input { 
            width: 100%; padding: 0.875rem 1rem 0.875rem 2.75rem; 
            border: 1px solid #e2e8f0; border-radius: 0.75rem; 
            background: #fff; transition: all 0.2s; outline: none; font-weight: 500; color: #334155;
        }
        .form-input:focus { border-color: #4f46e5; box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.1); }
        .input-icon { position: absolute; left: 1rem; top: 50%; transform: translateY(-50%); color: #94a3b8; transition: 0.2s; }
        .form-input:focus ~ .input-icon { color: #4f46e5; }
        
        /* Live Validation Status */
        .status-badge { position: absolute; right: 12px; top: 50%; transform: translateY(-50%); font-size: 0.75rem; font-weight: 600; padding: 2px 8px; border-radius: 6px; display: none; }
        .valid-input input { border-color: #10b981; background: #f0fdf4; }
        .valid-input .status-badge.ok { display: block; color: #10b981; background: #dcfce7; }
        
        .invalid-input input { border-color: #ef4444; background: #fef2f2; }
        .invalid-input .status-badge.err { display: block; color: #ef4444; background: #fee2e2; }

        /* Loader */
        .loader { display: none; border: 2px solid #f3f3f3; border-top: 2px solid #4f46e5; border-radius: 50%; width: 16px; height: 16px; animation: spin 1s linear infinite; position: absolute; right: 12px; top: 16px; }
        @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }

        /* Modal */
        .modal-overlay { background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(4px); }
    </style>
</head>
<body>

<div class="form-container">
    
    <div class="hidden lg:flex lg:w-5/12 bg-slate-900 relative flex-col justify-between p-12 text-white overflow-hidden">
        <div class="absolute top-0 right-0 -mr-20 -mt-20 w-80 h-80 bg-blue-600 rounded-full blur-[100px] opacity-30"></div>
        <div class="absolute bottom-0 left-0 -ml-20 -mb-20 w-80 h-80 bg-purple-600 rounded-full blur-[100px] opacity-30"></div>
        
        <div class="relative z-10">
            <div class="flex items-center gap-3 mb-8">
                <div class="w-10 h-10 bg-blue-600 rounded-xl flex items-center justify-center shadow-lg shadow-blue-600/20">
                    <i class="fas fa-box text-white"></i>
                </div>
                <span class="text-xl font-bold tracking-tight">GadgetGo<span class="text-blue-400">Logistics</span></span>
            </div>
            <h1 class="text-5xl font-bold leading-tight mb-6">Deliver Trust.<br>Earn Respect.</h1>
            <p class="text-slate-400 text-lg max-w-md">Join India's fastest growing tech logistics network. Verify devices, manage pickups, and get instant payouts.</p>
        </div>

        <div class="relative z-10 grid grid-cols-2 gap-6 mt-12">
            <div class="bg-white/5 p-4 rounded-2xl border border-white/10 backdrop-blur-sm">
                <div class="text-2xl font-bold mb-1">₹25K+</div>
                <div class="text-sm text-slate-400">Avg Monthly Earnings</div>
            </div>
            <div class="bg-white/5 p-4 rounded-2xl border border-white/10 backdrop-blur-sm">
                <div class="text-2xl font-bold mb-1">2%</div>
                <div class="text-sm text-slate-400">Bonus on Wallet Pay</div>
            </div>
        </div>
    </div>

    <div class="w-full lg:w-7/12 bg-white flex flex-col overflow-y-auto">
        
        <div class="lg:hidden p-6 bg-slate-900 text-white flex justify-between items-center">
            <div class="font-bold text-lg flex items-center gap-2">
                <i class="fas fa-box text-blue-500"></i> GadgetGo
            </div>
            <a href="employee_login.php" class="text-sm text-blue-300 font-medium">Log In</a>
        </div>

        <div class="flex-grow flex items-center justify-center p-6 sm:p-12">
            <div class="w-full max-w-md">
                <div class="mb-8">
                    <h2 class="text-2xl sm:text-3xl font-bold text-slate-900 mb-2">Create Agent Account</h2>
                    <p class="text-slate-500">Enter your details to register for your zone.</p>
                </div>

                <?php if($msg): ?>
                    <div class="mb-6 p-4 rounded-xl flex items-center gap-3 text-sm font-medium animate-pulse <?php echo $msg_type == 'success' ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-red-50 text-red-700 border border-red-200'; ?>">
                        <i class="fas <?php echo $msg_type == 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
                        <?php echo $msg; ?>
                    </div>
                <?php endif; ?>

                <form method="POST" id="regForm" class="space-y-4" novalidate>
                    
                    <div class="input-wrapper" id="grp-name">
                        <i class="fas fa-user input-icon"></i>
                        <input type="text" name="name" id="name" class="form-input" placeholder="Full Name" autocomplete="off">
                        <span class="status-badge ok">OK</span>
                        <span class="status-badge err">Min 6 chars</span>
                    </div>

                    <div class="input-wrapper" id="grp-email">
                        <i class="fas fa-envelope input-icon"></i>
                        <input type="email" name="email" id="email" class="form-input" placeholder="Email Address" autocomplete="off">
                        <div class="loader" id="load-email"></div>
                        <span class="status-badge ok">Available</span>
                        <span class="status-badge err" id="email-err">Invalid</span>
                    </div>

                    <div class="input-wrapper" id="grp-phone">
                        <i class="fas fa-phone input-icon"></i>
                        <input type="tel" name="phone" id="phone" maxlength="10" class="form-input" placeholder="Mobile Number" autocomplete="off">
                        <div class="loader" id="load-phone"></div>
                        <span class="status-badge ok">Available</span>
                        <span class="status-badge err" id="phone-err">Invalid</span>
                    </div>

                    <div class="input-wrapper" id="grp-city">
                        <i class="fas fa-map-marker-alt input-icon"></i>
                        <select name="assigned_city" id="city" class="form-input appearance-none bg-white cursor-pointer">
                            <option value="" disabled selected>Select Operational Zone</option>
                            <option value="Ahmedabad">Ahmedabad</option>
                            <option value="Surat">Surat</option>
                            <option value="Vadodara">Vadodara</option>
                            <option value="Mumbai">Mumbai</option>
                        </select>
                        <i class="fas fa-chevron-down absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none text-xs"></i>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="input-wrapper" id="grp-pass">
                            <i class="fas fa-lock input-icon"></i>
                            <input type="password" name="password" id="p1" class="form-input" placeholder="Password (Min 8)">
                            <span class="status-badge ok">Strong</span>
                        </div>
                        <div class="input-wrapper" id="grp-cpass">
                            <i class="fas fa-lock input-icon"></i>
                            <input type="password" name="cpassword" id="p2" class="form-input" placeholder="Confirm Password">
                            <span class="status-badge ok">Match</span>
                            <span class="status-badge err">Mismatch</span>
                        </div>
                    </div>

                    <div class="flex items-start gap-3 py-2">
                        <input type="checkbox" name="terms" id="terms" class="mt-1 w-5 h-5 text-blue-600 rounded border-slate-300 focus:ring-blue-600 cursor-pointer transition">
                        <label for="terms" class="text-sm text-slate-600">
                            I accept the <button type="button" onclick="openModal()" class="text-blue-600 font-bold hover:underline">Privacy Policy</button> & Code of Conduct.
                        </label>
                    </div>

                    <button type="submit" id="submitBtn" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-bold py-4 rounded-xl shadow-lg shadow-blue-600/30 transition-all transform active:scale-[0.98] disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center gap-2">
                        <span>Submit Application</span> <i class="fas fa-arrow-right"></i>
                    </button>
                    
                    <div class="text-center mt-6 lg:hidden">
                        <p class="text-sm text-slate-500">Already registered? <a href="employee_login.php" class="text-blue-600 font-bold">Login</a></p>
                    </div>
                </form>
            </div>
        </div>
    </div>

</div>

<div id="privacyModal" class="fixed inset-0 z-50 hidden modal-overlay flex items-center justify-center p-4">
    <div class="bg-white w-full max-w-2xl rounded-2xl shadow-2xl max-h-[80vh] flex flex-col animate-fade-in-up">
        <div class="p-6 border-b flex justify-between items-center bg-slate-50 rounded-t-2xl">
            <h3 class="text-xl font-bold text-slate-800"><i class="fas fa-shield-alt text-blue-600 mr-2"></i>Privacy Policy & Terms</h3>
            <button onclick="closeModal()" class="text-slate-400 hover:text-red-500"><i class="fas fa-times text-xl"></i></button>
        </div>
        <div class="p-6 overflow-y-auto text-sm text-slate-600 space-y-4 leading-relaxed">
            <p><strong>1. Data Collection:</strong> We collect your personal details (Name, Phone, Email) solely for employment verification and operational logistics.</p>
            <p><strong>2. Code of Conduct:</strong> As an agent, you represent GadgetGo. Professional behavior, timely pickups, and honest device verification are mandatory.</p>
            <p><strong>3. Financial Integrity:</strong> Any cash collected must be deposited within 24 hours. Manipulation of device prices or theft will lead to immediate termination and legal action.</p>
            <p><strong>4. Location Access:</strong> The app requires location access during working hours to assign nearby pickups.</p>
            <p><strong>5. Termination:</strong> GadgetGo reserves the right to suspend accounts with suspicious activity without prior notice.</p>
        </div>
        <div class="p-4 border-t bg-slate-50 rounded-b-2xl text-right">
            <button onclick="acceptTerms()" class="bg-blue-600 text-white px-6 py-2 rounded-lg font-bold text-sm hover:bg-blue-700">I Understand & Accept</button>
        </div>
    </div>
</div>

<script>
    // --- LIVE VALIDATION & AJAX SYSTEM ---
    const submitBtn = document.getElementById('submitBtn');
    const terms = document.getElementById('terms');
    
    // Status Logic
    const setStatus = (id, status, errorMsg = "") => {
        const wrap = document.getElementById('grp-' + id);
        wrap.classList.remove('valid-input', 'invalid-input');
        
        if (status === 'valid') {
            wrap.classList.add('valid-input');
        } else if (status === 'invalid') {
            wrap.classList.add('invalid-input');
            if (errorMsg) {
                const errBadge = wrap.querySelector('.status-badge.err');
                if (errBadge) errBadge.innerText = errorMsg;
            }
        }
        checkAll(); // Re-evaluate button state
    };

    // 1. DUPLICATE CHECKER (AJAX)
    const checkDuplicate = async (field, value) => {
        const loader = document.getElementById('load-' + field);
        if(!value) return false;
        
        loader.style.display = 'block';
        
        try {
            let fd = new FormData();
            fd.append('check_duplicate', '1');
            fd.append('field', field);
            fd.append('value', value);
            
            let req = await fetch('', { method: 'POST', body: fd });
            let res = await req.json();
            
            loader.style.display = 'none';
            
            if (res.exists) {
                setStatus(field, 'invalid', 'Already Taken');
                return false;
            } else {
                setStatus(field, 'valid');
                return true;
            }
        } catch (e) {
            loader.style.display = 'none';
            return false; 
        }
    };

    // 2. INPUT LISTENERS
    document.getElementById('name').addEventListener('input', function() {
        this.value.length >= 6 ? setStatus('name', 'valid') : setStatus('name', 'invalid');
    });

    // Debounce Timer for AJAX
    let timer;
    document.getElementById('email').addEventListener('input', function() {
        clearTimeout(timer);
        const val = this.value;
        const validFormat = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val);
        
        if (!validFormat) {
            setStatus('email', 'invalid', 'Invalid Format');
        } else {
            // Wait 500ms after typing stops to hit Server
            timer = setTimeout(() => checkDuplicate('email', val), 500);
        }
    });

    document.getElementById('phone').addEventListener('input', function() {
        this.value = this.value.replace(/[^0-9]/g, '');
        clearTimeout(timer);
        if (this.value.length !== 10) {
            setStatus('phone', 'invalid', 'Need 10 Digits');
        } else {
            timer = setTimeout(() => checkDuplicate('phone', this.value), 500);
        }
    });

    document.getElementById('city').addEventListener('change', function() {
        this.value ? setStatus('city', 'valid') : setStatus('city', 'invalid');
    });

    document.getElementById('p1').addEventListener('input', function() {
        const val = this.value;
        val.length >= 8 ? setStatus('pass', 'valid') : setStatus('pass', 'invalid');
        // Re-check p2
        const p2 = document.getElementById('p2');
        if(p2.value) p2.dispatchEvent(new Event('input'));
    });

    document.getElementById('p2').addEventListener('input', function() {
        const p1 = document.getElementById('p1').value;
        (this.value === p1 && p1.length >= 8) ? setStatus('cpass', 'valid') : setStatus('cpass', 'invalid');
    });

    terms.addEventListener('change', checkAll);

    function checkAll() {
        const invalids = document.querySelectorAll('.invalid-input').length;
        const inputs = document.querySelectorAll('input');
        let empty = false;
        
        // Basic empty check
        inputs.forEach(i => { if(i.type !== 'checkbox' && !i.value) empty = true; });
        if(!document.getElementById('city').value) empty = true;
        
        submitBtn.disabled = (invalids > 0 || empty || !terms.checked);
    }

    // 3. MODAL LOGIC
    function openModal() {
        document.getElementById('privacyModal').classList.remove('hidden');
    }
    function closeModal() {
        document.getElementById('privacyModal').classList.add('hidden');
    }
    function acceptTerms() {
        terms.checked = true;
        closeModal();
        checkAll();
    }
    
    // Initial Disable
    submitBtn.disabled = true;
</script>

</body>
</html>