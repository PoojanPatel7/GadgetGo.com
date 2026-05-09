<?php
// --- UPDATED: Use relative paths for the live server ---
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';
require 'PHPMailer/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Function to log email errors
function logEmailError($error) {
    $log_dir = 'logs';
    $log_file = 'logs/email_errors.log';

    if (!is_dir($log_dir)) {
        mkdir($log_dir, 0777, true);
        @chmod($log_dir, 0777);
    }

    $log_message = date('Y-m-d H:i:s') . " - Email error: $error\n";
    if (@file_put_contents($log_file, $log_message, FILE_APPEND) === false) {
        error_log("Failed to write to log file: $log_file");
    }
}

// Validate secret token
$secret_token = 'your-secure-token-123456'; // Replace with the same secure token used in login.php
if (!isset($_POST['secret_token']) || $_POST['secret_token'] !== $secret_token) {
    http_response_code(403);
    die("Unauthorized access.");
}

// Validate POST data
if (!isset($_POST['email']) || !isset($_POST['u_name']) || !isset($_POST['timestamp'])) {
    http_response_code(400);
    die("Missing required parameters.");
}

$email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
$u_name = filter_var($_POST['u_name'], FILTER_SANITIZE_STRING);
$timestamp = filter_var($_POST['timestamp'], FILTER_SANITIZE_STRING);

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    die("Invalid email address.");
}

// Send login notification email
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
    $mail->Subject = 'Successful Login - GadgetGo';
    $mail->Body = "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; background: #f3f4f6; border-radius: 8px;'>
            <h2 style='color: #1f2937; text-align: center;'>Welcome Back to GadgetGo!</h2>
            <p style='color: #4b5563; font-size: 16px;'>Dear $u_name,</p>
            <p style='color: #4b5563; font-size: 16px;'>You have successfully logged in to your GadgetGo account on $timestamp.</p>
            <p style='color: #4b5563; font-size: 16px;'>If this was not you, please secure your account immediately by resetting your password.</p>
            
            <a href='http://gadgetgo.free.nf/go1/user/forgot_password.php' style='display: inline-block; padding: 10px 20px; background: linear-gradient(to right, #e11d48, #f43f5e); color: white; text-decoration: none; border-radius: 8px; margin-top: 20px; text-align: center;'>Reset Password</a>
            
            <p style='color: #4b5563; font-size: 14px; margin-top: 20px;'>Thank you for choosing GadgetGo!</p>
            <p style='color: #4b5563; font-size: 14px; text-align: center;'>GadgetGo Team</p>
        </div>
    ";

    $mail->send();
} catch (Exception $e) {
    logEmailError("Failed to send notification email to $email. Error: {$mail->ErrorInfo}");
    http_response_code(500);
}
?>