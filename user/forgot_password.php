<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
ob_start();

// Generate CSRF token if not set
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// --- UPDATED: Use relative paths for PHPMailer ---
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';
require 'PHPMailer/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Initialize variables
$forgot_error = '';
$forgot_success = '';
$otp_sent = false;
$otp_verified = false;
$otp_resend_attempts = isset($_SESSION['otp_resend_attempts']) ? $_SESSION['otp_resend_attempts'] : 0;
$max_resend_attempts = 3;
$cooldown_period = 900; // 15 minutes in seconds

// --- ADDED: Store fp_username in session to survive resend ---
if (isset($_POST['fp_username'])) {
    $_SESSION['fp_username_temp'] = filter_var(trim($_POST['fp_username']), FILTER_SANITIZE_STRING);
}
$fp_username = $_SESSION['fp_username_temp'] ?? '';


// Function to log failed attempts
function logFailedAttempt($username, $type) {
    $log_dir = 'logs';
    $log_file = 'logs/failed_attempts.log';

    if (!is_dir($log_dir)) {
        mkdir($log_dir, 0777, true);
        @chmod($log_dir, 0777);
    }

    $log_message = date('Y-m-d H:i:s') . " - Failed $type attempt for username: $username\n";
    if (@file_put_contents($log_file, $log_message, FILE_APPEND) === false) {
        error_log("Failed to write to log file: $log_file");
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die("CSRF token validation failed.");
    }

    // Handle forgot password - Send OTP
    if (isset($_POST['form_type']) && $_POST['form_type'] == 'forgot_password') {
        
        // Check if cooldown period has expired
        if (isset($_SESSION['otp_cooldown_end']) && time() < $_SESSION['otp_cooldown_end']) {
            $remaining_time = $_SESSION['otp_cooldown_end'] - time();
            $forgot_error = "Maximum OTP resend attempts reached. Please try again in " . ceil($remaining_time / 60) . " minute(s).";
        } else {
            // Reset attempts if cooldown has expired or not set
            if (isset($_SESSION['otp_cooldown_end']) && time() >= $_SESSION['otp_cooldown_end']) {
                $_SESSION['otp_resend_attempts'] = 0;
                unset($_SESSION['otp_cooldown_end']);
            }

            if ($otp_resend_attempts >= $max_resend_attempts) {
                $_SESSION['otp_cooldown_end'] = time() + $cooldown_period;
                $forgot_error = "Maximum OTP resend attempts reached. Please try again in 15 minutes.";
            } else {
                // --- UPDATED: Include db.php connection ---
                require 'db.php';
                // db.php script handles connection errors

                if ($conn->connect_error) {
                    $forgot_error = "Error connecting to the service. Please try again later.";
                } else {
                    $stmt = $conn->prepare("SELECT user_id, email FROM user WHERE u_name = ?");
                    $stmt->bind_param("s", $fp_username);
                    $stmt->execute();
                    $stmt->store_result();
                    if ($stmt->num_rows == 0) {
                        $forgot_error = "User not found.";
                        logFailedAttempt($fp_username, "forgot_password");
                    } else {
                        $stmt->bind_result($user_id, $email);
                        $stmt->fetch();
                        $otp = random_int(100000, 999999);
                        $_SESSION['otp'] = (string)$otp; // Ensure OTP is stored as string for comparison
                        $_SESSION['otp_user_id'] = $user_id;
                        $_SESSION['otp_expiry'] = time() + 300; // 5 minutes
                        $_SESSION['otp_resend_time'] = time() + 30; // 30 seconds
                        $_SESSION['otp_resend_attempts'] = $otp_resend_attempts + 1;

                        // Send OTP via email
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
                            $mail->addAddress($email);
                            $mail->isHTML(true);
                            $mail->Subject = 'Password Reset OTP - GadgetGo';
                            
                            // --- UPDATED PROFESSIONAL EMAIL BODY ---
                            $mail->Body = "
                            <!DOCTYPE html>
                            <html lang='en'>
                            <head>
                                <meta charset='UTF-8'>
                                <meta name='viewport' content='width=device-width, initial-scale=1.0'>
                                <title>Password Reset OTP</title>
                                <style>
                                    body { margin: 0; padding: 0; font-family: Arial, sans-serif; line-height: 1.6; }
                                    .container { width: 90%; max-width: 600px; margin: 20px auto; border: 1px solid #ddd; border-radius: 12px; overflow: hidden; }
                                    .header { background: linear-gradient(to right, #60B5FF, #3b82f6); color: white; padding: 20px; text-align: center; }
                                    .header h1 { margin: 0; font-size: 28px; }
                                    .content { padding: 30px; }
                                    .content p { font-size: 16px; color: #333; }
                                    .otp-box { font-size: 36px; font-weight: bold; color: #3b82f6; letter-spacing: 4px; padding: 15px 25px; background: #f3f4f6; border-radius: 8px; margin: 25px 0; text-align: center; }
                                    .footer { background: #f9f9f9; color: #777; padding: 20px; text-align: center; font-size: 12px; }
                                </style>
                            </head>
                            <body style='margin: 0; padding: 0; font-family: Arial, sans-serif; line-height: 1.6;'>
                                <table role='presentation' class='container' style='width: 90%; max-width: 600px; margin: 20px auto; border: 1px solid #ddd; border-radius: 12px; overflow: hidden;' cellpadding='0' cellspacing='0'>
                                    <tr>
                                        <td class='header' style='background: linear-gradient(to right, #60B5FF, #3b82f6); color: white; padding: 20px; text-align: center;'>
                                            <h1 style='margin: 0; font-size: 28px;'>GadgetGo</h1>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class='content' style='padding: 30px;'>
                                            <p style='font-size: 16px; color: #333;'>Hello,</p>
                                            <p style='font-size: 16px; color: #333;'>We received a request to reset your password. Your One-Time Password (OTP) is:</p>
                                            <div class='otp-box' style='font-size: 36px; font-weight: bold; color: #3b82f6; letter-spacing: 4px; padding: 15px 25px; background: #f3f4f6; border-radius: 8px; margin: 25px 0; text-align: center;'>
                                                $otp
                                            </div>
                                            <p style='font-size: 16px; color: #333;'>This OTP is valid for <strong>5 minutes</strong>. Do not share this code with anyone.</p>
                                            <p style='font-size: 16px; color: #333; margin-top: 20px;'>If you did not request this, please ignore this email.</p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class='footer' style='background: #f9f9f9; color: #777; padding: 20px; text-align: center; font-size: 12px;'>
                                            <p style='margin: 0;'>Thank you for choosing GadgetGo!</p>
                                            <p style='margin: 0;'>© " . date('Y') . " GadgetGo. All rights reserved.</p>
                                        </td>
                                    </tr>
                                </table>
                            </body>
                            </html>
                            ";

                            $mail->send();
                            $otp_sent = true;
                            $forgot_success = "An OTP has been sent to your email.";
                        } catch (Exception $e) {
                            $forgot_error = "Failed to send OTP. Error: {$mail->ErrorInfo}";
                        }
                    }
                    $stmt->close();
                    $conn->close();
                }
            }
        }
    } 
    // Handle OTP verification
    elseif (isset($_POST['form_type']) && $_POST['form_type'] == 'verify_otp') {
        $otp_input = filter_var(trim($_POST['otp']), FILTER_SANITIZE_NUMBER_INT);
        
        if (!isset($_SESSION['otp']) || !isset($_SESSION['otp_expiry']) || !isset($_SESSION['otp_user_id'])) {
            $forgot_error = "OTP session expired. Please try again.";
            $otp_sent = false;
        } elseif ($_SESSION['otp_expiry'] < time()) {
            $forgot_error = "OTP has expired. Please request a new one.";
            unset($_SESSION['otp'], $_SESSION['otp_user_id'], $_SESSION['otp_expiry'], $_SESSION['otp_resend_time'], $_SESSION['otp_resend_attempts'], $_SESSION['otp_cooldown_end']);
            $otp_sent = false;
        } elseif (!preg_match('/^\d{6}$/', $otp_input)) {
            $forgot_error = "OTP must be a 6-digit number.";
            $otp_sent = true; // Keep OTP form open
        } elseif ($otp_input !== $_SESSION['otp']) {
            $forgot_error = "Invalid OTP. Please try again.";
            $otp_sent = true; // Keep OTP form open
            logFailedAttempt("unknown", "otp_verification");
        } else {
            $otp_verified = true;
            $forgot_success = "OTP verified. Please enter your new password.";
            // Reset attempts on successful verification
            $_SESSION['otp_resend_attempts'] = 0;
            unset($_SESSION['otp_cooldown_end']);
            unset($_SESSION['fp_username_temp']); // Clear temp username
        }
    } 
    // Handle password reset
    elseif (isset($_POST['form_type']) && $_POST['form_type'] == 'reset_password') {
        $new_password = $_POST['new_password'];
        $confirm_new_password = $_POST['confirm_new_password'];
        
        if ($new_password !== $confirm_new_password) {
            $forgot_error = "Passwords do not match.";
            $otp_verified = true;
        } elseif (strlen($new_password) < 8) {
            $forgot_error = "Password must be at least 8 characters.";
            $otp_verified = true;
        } else {
            // --- UPDATED: Include db.php connection ---
            require 'db.php';
            
            if ($conn->connect_error) {
                 $forgot_error = "Error connecting to the service. Please try again later.";
                 $otp_verified = true;
            } else {
                $hashed_new_password = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE user SET password = ? WHERE user_id = ?");
                $stmt->bind_param("si", $hashed_new_password, $_SESSION['otp_user_id']);
                if ($stmt->execute()) {
                    unset($_SESSION['otp'], $_SESSION['otp_user_id'], $_SESSION['otp_expiry'], $_SESSION['otp_resend_time'], $_SESSION['otp_resend_attempts'], $_SESSION['otp_cooldown_end']);
                    header("Location: login.php");
                    exit();
                } else {
                    $forgot_error = "Failed to update password.";
                    $otp_verified = true;
                }
                $stmt->close();
                $conn->close();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Forgot Password - GadgetGo</title>
  <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
  <style>
    body {
      background: linear-gradient(to bottom, #f3f4f6, #e5e7eb);
      /* --- ADDED: Allow scrolling on mobile --- */
      overflow-y: auto;
      overflow-x: hidden;
    }
    .form-container {
      transition: all 0.3s ease-in-out;
      backdrop-filter: blur(8px);
      background: rgba(255, 255, 255, 0.95);
      display: flex;
      flex-direction: row;
      max-height: 600px;
      /* --- ADDED: Overflow hidden --- */
      overflow: hidden;
    }
    .form-content, .form-image {
      width: 50%;
      height: 100%;
      display: flex;
      flex-direction: column;
      justify-content: center;
    }
    .form-image img {
      width: 100%;
      height: 100%;
      object-fit: contain;
      object-position: center;
      border-radius: 0 16px 16px 0;
      background: #ffffff;
      padding: 20px;
    }
    .fade-in {
      animation: fadeIn 0.5s ease-in;
    }
    @keyframes fadeIn {
      from { opacity: 0; transform: translateY(20px); }
      to { opacity: 1; transform: translateY(0); }
    }
    .spinner {
      border: 4px solid rgba(0, 0, 0, 0.1);
      border-left-color: #60B5FF;
      border-radius: 50%;
      width: 24px;
      height: 24px;
      animation: spin 1s linear infinite;
      display: none;
      margin: 0 auto;
    }
    @keyframes spin {
      to { transform: rotate(360deg); }
    }
    .resend-timer {
      color: #6b7280;
      font-size: 0.875rem;
    }
    .resend-link {
      color: #60B5FF;
      font-weight: 600;
      cursor: pointer;
    }
    .resend-link.hidden {
      display: none;
    }
    .input-icon {
      position: absolute;
      left: 12px;
      top: 50%;
      transform: translateY(-50%);
      color: #60B5FF;
      font-size: 16px;
      pointer-events: none;
    }
    .form-input {
      padding-left: 40px;
      border-color: #60B5FF !important;
    }
    .form-input:focus {
      border-color: #60B5FF !important;
      box-shadow: 0 0 0 3px rgba(96, 181, 255, 0.3);
    }
    .btn-primary {
      background: #60B5FF;
    }
    .btn-primary:hover {
      background: rgb(131, 194, 249);
    }

    /* --- NEW OTP STYLES --- */
    .otp-box-container {
        display: flex;
        gap: 0.5rem; /* 8px */
        justify-content: center;
    }
    .otp-box {
        width: 40px;  /* w-10 */
        height: 40px; /* h-10 */
        border: 2px solid #60B5FF;
        border-radius: 0.5rem; /* rounded-lg */
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.25rem; /* text-xl */
        font-weight: 600; /* font-semibold */
        color: #374151; /* text-gray-700 */
        transition: all 0.2s;
    }
    .otp-box.filled {
        border-color: #3b82f6; /* blue-500 */
        background-color: #eff6ff; /* blue-50 */
    }
    .otp-real-input {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        opacity: 0;
        border: none;
        padding: 0;
        margin: 0;
        caret-color: transparent; /* Hides the blinking cursor */
        cursor: pointer;
    }
    .otp-wrapper.focused .otp-box:not(.filled) {
        /* Optional: Add a focus state to the first empty box */
        border-color: #3b82f6;
        box-shadow: 0 0 0 3px rgba(96, 181, 255, 0.3);
    }
    /* --- END NEW OTP STYLES --- */

    /* --- UPDATED: Mobile Responsive Styles --- */
    @media (max-width: 768px) {
      body {
        overflow-x: hidden;
      }
      .form-container {
        flex-direction: column;
        max-height: none;
        height: auto;
        max-width: 450px;
        width: 95%;
        margin: 1rem auto;
      }
      .form-image {
        display: flex;
        width: 100%;
        height: 250px;
        order: 1; 
        border-radius: 16px 16px 0 0;
        padding: 0;
      }
      .form-image img {
        border-radius: 16px 16px 0 0;
        padding: 0; 
      }
      .form-content {
        width: 100%;
        order: 2; 
        padding: 1.5rem;
        padding-right: 1.5rem;
        border-radius: 0 0 16px 16px;
      }
      .input-icon {
        left: 10px;
        font-size: 14px;
      }
      .form-input {
        padding-left: 35px;
      }
      /* --- Responsive OTP boxes --- */
      .otp-box-container {
        gap: 0.25rem; /* 4px */
      }
      .otp-box {
        width: 36px;
        height: 36px;
        font-size: 1.1rem;
      }
    }
  </style>
</head>
<body class="flex items-center justify-center min-h-screen">
  <?php include 'header.php'; ?>

  <?php if ($otp_verified): ?>
    <!-- Reset Password Form -->
    <div class="form-container reset-container bg-white bg-opacity-95 p-8 rounded-2xl shadow-xl max-w-4xl w-full fade-in">
      <div class="form-image">
        <img src="https://img.freepik.com/free-vector/two-factor-authentication-concept-illustration_114360-5488.jpg?semt=ais_hybrid&w=740" alt="GadgetGo" class="w-full h-full">
      </div>
      <div class="form-content pl-8"> <!-- Padding left for content on right -->
        <h2 class="text-3xl font-bold text-gray-800 text-center mb-8">Set New Password</h2>
        <?php if ($forgot_error): ?>
          <div class="bg-red-100 text-red-700 p-4 rounded-lg mb-6 text-center"><?php echo $forgot_error; ?></div>
        <?php endif; ?>
        <?php if ($forgot_success): ?>
          <div class="bg-green-100 text-green-700 p-4 rounded-lg mb-6 text-center"><?php echo $forgot_success; ?></div>
        <?php endif; ?>
        <form method="post" action="">
          <input type="hidden" name="form_type" value="reset_password">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
          
          <!-- --- UPDATED: Fixed Icon HTML Structure --- -->
          <div class="mb-6">
            <label for="new_password" class="block text-gray-700 font-medium mb-2">New Password</label>
            <div class="relative">
              <i class="fas fa-lock input-icon"></i>
              <input type="password" id="new_password" name="new_password" required pattern=".{8,}" title="Password must be at least 8 characters" placeholder="Enter new password" class="form-input w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="mt-2 flex items-center">
              <input type="checkbox" id="showForgotPassword" class="mr-2">
              <label for="showForgotPassword" class="text-gray-600 text-sm">Show Password</label>
            </div>
          </div>
          
          <!-- --- UPDATED: Fixed Icon HTML Structure --- -->
          <div class="mb-6">
            <label for="confirm_new_password" class="block text-gray-700 font-medium mb-2">Confirm Password</label>
            <div class="relative">
              <i class="fas fa-lock input-icon"></i>
              <input type="password" id="confirm_new_password" name="confirm_new_password" required pattern=".{8,}" title="Password must be at least 8 characters" placeholder="Confirm new password" class="form-input w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="mt-2 flex items-center">
              <input type="checkbox" id="showForgotConfirmPassword" class="mr-2">
              <label for="showForgotConfirmPassword" class="text-gray-600 text-sm">Show Password</label>
            </div>
          </div>

          <div id="fp_instruction" class="text-sm text-gray-600 mb-4">Password must be at least 8 characters.</div>
          <button type="submit" class="w-full btn-primary text-white p-3 rounded-lg font-semibold transition">Reset Password</button>
        </form>
        <div class="mt-6 text-center">
          <a href="login.php" class="text-blue-500 hover:text-blue-700 font-medium">Back to Login</a>
        </div>
      </div>
    </div>

  <?php elseif ($otp_sent): ?>
    <!-- OTP Verification Form -->
    <div class="form-container otp-container bg-white bg-opacity-95 p-8 rounded-2xl shadow-xl max-w-4xl w-full fade-in">
      <div class="form-image">
        <img src="https://cdni.iconscout.com/illustration/premium/thumb/woman-using-otp-authentication-to-secure-login-illustration-download-in-svg-png-gif-file-formats--identity-security-pack-crime-illustrations-9957510.png?f=webp" alt="GadgetGo" class="w-full h-full">
      </div>
      <div class="form-content pl-8"> <!-- Padding left for content on right -->
        <h2 class="text-3xl font-bold text-gray-800 text-center mb-8">Verify OTP</h2>
        <?php if ($forgot_error): ?>
          <div class="bg-red-100 text-red-700 p-4 rounded-lg mb-6 text-center"><?php echo $forgot_error; ?></div>
        <?php endif; ?>
        <?php if ($forgot_success): ?>
          <div class="bg-green-100 text-green-700 p-4 rounded-lg mb-6 text-center"><?php echo $forgot_success; ?></div>
        <?php endif; ?>
        <form method="post" action="" id="otpForm">
          <input type="hidden" name="form_type" value="verify_otp">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
          <input type="hidden" name="otp" id="otpHidden">
          
          <!-- --- NEW OTP FACADE --- -->
          <div class="mb-6">
            <label class="block text-gray-700 font-medium mb-4 text-center">Enter your 6-digit OTP</label>
            <div class="relative otp-wrapper" id="otp-wrapper">
              <!-- The 6 fake boxes -->
              <div class="otp-box-container" id="otp-display" onclick="document.getElementById('otp-real-input').focus()">
                <div class="otp-box"></div>
                <div class="otp-box"></div>
                <div class="otp-box"></div>
                <div class="otp-box"></div>
                <div class="otp-box"></div>
                <div class="otp-box"></div>
              </div>
              <!-- The REAL, invisible input -->
              <input type="text" 
                     id="otp-real-input"
                     maxlength="6" 
                     class="otp-real-input"
                     inputmode="numeric" 
                     pattern="[0-9]*"
                     oninput="updateOtpDisplay()"
                     onfocus="setOtpFocus(true)"
                     onblur="setOtpFocus(false)">
            </div>
          </div>
          <!-- --- END NEW OTP FACADE --- -->

          <button type="submit" class="w-full btn-primary text-white p-3 rounded-lg font-semibold transition">Verify OTP</button>
        </form>
        <div class="mt-6 text-center">
          <p id="resendTimer" class="resend-timer">Resend OTP in <span id="countdown">30</span> seconds</p>
          <a href="#" id="resendOtpLink" class="resend-link hidden">Resend OTP</a>
        </div>
      </div>
    </div>

  <?php else: ?>
    <!-- Forgot Password Form -->
    <div class="form-container forgot-container bg-white bg-opacity-95 p-8 rounded-2xl shadow-xl max-w-4xl w-full fade-in">
      <div class="form-image">
        <img src="https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcR7tVAgeU5ZbDpprIVFrsXW5GZs7cUtcU_Y3g&s" alt="GadgetGo" class="w-full h-full">
      </div>
      <div class="form-content pl-8"> <!-- Padding left for content on right -->
        <h2 class="text-3xl font-bold text-gray-800 text-center mb-8">Reset Your Password</h2>
        <?php if ($forgot_error): ?>
          <div class="bg-red-100 text-red-700 p-4 rounded-lg mb-6 text-center"><?php echo $forgot_error; ?></div>
        <?php endif; ?>
        <?php if ($forgot_success): ?>
          <div class="bg-green-100 text-green-700 p-4 rounded-lg mb-6 text-center"><?php echo $forgot_success; ?></div>
        <?php endif; ?>
        <form method="post" action="" id="forgotPasswordForm">
          <input type="hidden" name="form_type" value="forgot_password">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
          
          <!-- --- UPDATED: Fixed Icon HTML Structure --- -->
          <div class="mb-6">
            <label for="fp_username" class="block text-gray-700 font-medium mb-2">Username</label>
            <div class="relative">
              <i class="fas fa-user input-icon"></i>
              <input type="text" id="fp_username" name="fp_username" required placeholder="Enter your username" class="form-input w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500" value="<?php echo htmlspecialchars($fp_username); ?>">
            </div>
          </div>

          <button type="submit" class="w-full btn-primary text-white p-3 rounded-lg font-semibold transition flex items-center justify-center">
            <span id="sendOtpText">Send OTP</span>
            <span class="spinner ml-2" id="otpSpinner"></span>
          </button>
        </form>
        <div class="mt-6 text-center">
          <a href="login.php" class="text-blue-500 hover:text-blue-700 font-medium">Back to Login</a>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <script>
    // Form navigation
    const forgotContainer = document.querySelector('.forgot-container');
    const otpContainer = document.querySelector('.otp-container');
    const resetContainer = document.querySelector('.reset-container');

    function showContainer(container) {
      [forgotContainer, otpContainer, resetContainer].forEach(c => {
        if (c) c.classList.add('hidden');
      });
      container.classList.remove('hidden');
    }

    // Show/hide password
    document.getElementById('showForgotPassword')?.addEventListener('change', () => {
      document.getElementById('new_password').type = document.getElementById('showForgotPassword').checked ? 'text' : 'password';
    });

    document.getElementById('showForgotConfirmPassword')?.addEventListener('change', () => {
      document.getElementById('confirm_new_password').type = document.getElementById('showForgotConfirmPassword').checked ? 'text' : 'password';
    });

    // Password length feedback
    document.getElementById('new_password')?.addEventListener('input', () => {
      const instruction = document.getElementById('fp_instruction');
      if (document.getElementById('new_password').value.length < 8) {
        instruction.textContent = 'Password must be at least 8 characters.';
        instruction.classList.add('text-red-500');
        instruction.classList.remove('text-green-500');
      } else {
        instruction.textContent = 'Password meets requirements.';
        instruction.classList.add('text-green-500');
        instruction.classList.remove('text-red-500');
      }
    });

    // --- NEW OTP SCRIPT ---
    const otpWrapper = document.getElementById('otp-wrapper');
    const realInput = document.getElementById('otp-real-input');
    const hiddenInput = document.getElementById('otpHidden');
    const displayBoxes = document.querySelectorAll('#otp-display .otp-box');

    function updateOtpDisplay() {
        if (!realInput || !hiddenInput || !displayBoxes) return;

        const value = realInput.value;
        hiddenInput.value = value; // Keep hidden form input in sync

        for (let i = 0; i < displayBoxes.length; i++) {
            if (i < value.length) {
                displayBoxes[i].textContent = value[i];
                displayBoxes[i].classList.add('filled');
            } else {
                displayBoxes[i].textContent = '';
                displayBoxes[i].classList.remove('filled');
            }
        }

        // Auto-submit when all 6 digits are entered
        if (value.length === 6) {
            document.getElementById('otpForm').submit();
        }
    }

    function setOtpFocus(isFocused) {
        if (!otpWrapper) return;
        if (isFocused) {
            otpWrapper.classList.add('focused');
        } else {
            otpWrapper.classList.remove('focused');
        }
    }
    
    // Auto-focus the real input when the page loads (if OTP form is visible)
    if (realInput) {
        realInput.focus();
    }
    // --- END NEW OTP SCRIPT ---


    // OTP resend timer
    const resendTimer = document.getElementById('resendTimer');
    const resendLink = document.getElementById('resendOtpLink');
    if (resendTimer && resendLink) {
      let timeLeft = 30;
      const countdown = document.getElementById('countdown');
      const timer = setInterval(() => {
        timeLeft--;
        countdown.textContent = timeLeft;
        if (timeLeft <= 0) {
          clearInterval(timer);
          resendTimer.classList.add('hidden');
          resendLink.classList.remove('hidden');
        }
      }, 1000);

      resendLink.addEventListener('click', (e) => {
        e.preventDefault();
        // This should re-submit the *first* form (forgotPasswordForm)
        const form = document.createElement('form');
        form.method = 'post';
        form.action = '';
        
        const formType = document.createElement('input');
        formType.type = 'hidden';
        formType.name = 'form_type';
        formType.value = 'forgot_password';
        form.appendChild(formType);

        const csrf = document.createElement('input');
        csrf.type = 'hidden';
        csrf.name = 'csrf_token';
        csrf.value = '<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>';
        form.appendChild(csrf);

        const user = document.createElement('input');
        user.type = 'hidden';
        user.name = 'fp_username';
        // Send the value that was stored in the PHP session variable
        user.value = '<?php echo htmlspecialchars($fp_username); ?>';
        form.appendChild(user);
        
        document.body.appendChild(form);
        form.submit();
      });
    }

    // Loading animation for OTP sending
    document.getElementById('forgotPasswordForm')?.addEventListener('submit', () => {
      const sendOtpText = document.getElementById('sendOtpText');
      const otpSpinner = document.getElementById('otpSpinner');
      sendOtpText.textContent = 'Sending OTP...';
      otpSpinner.style.display = 'block';
    });
  </script>
</body>
</html>
<?php
ob_end_flush();
?>