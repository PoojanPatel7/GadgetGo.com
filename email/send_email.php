<?php
// send_email.php
session_start();
require 'db.php';

// Load PHPMailer classes manually (make sure the PHPMailer folder exists)
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

require 'PHPMailer/Exception.php';
require 'PHPMailer/PHPMailer.php';
require 'PHPMailer/SMTP.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $subject = $_POST['subject'] ?? 'No Subject';
    // Get HTML content from TinyMCE
    $body = $_POST['emailBody'] ?? ''; 
    $sendToAll = isset($_POST['send_to_all']) && $_POST['send_to_all'] === '1';
    $selectedUsers = $_POST['selected_users'] ?? [];

    $recipients = [];

    try {
        // 1. Fetch Recipients based on selection
        if ($sendToAll) {
            $stmt = $pdo->query("SELECT u_name, email FROM user");
            $recipients = $stmt->fetchAll();
        } elseif (!empty($selectedUsers)) {
            // Using placeholders for security against SQL injection
            $placeholders = implode(',', array_fill(0, count($selectedUsers), '?'));
            $stmt = $pdo->prepare("SELECT u_name, email FROM user WHERE user_id IN ($placeholders)");
            $stmt->execute($selectedUsers);
            $recipients = $stmt->fetchAll();
        } else {
             echo json_encode(['status' => 'error', 'message' => 'No users selected.']);
             exit;
        }

        if (empty($recipients)) {
            echo json_encode(['status' => 'error', 'message' => 'No valid recipients found in database.']);
            exit;
        }

        // 2. Configure PHPMailer
        $mail = new PHPMailer(true);
        // $mail->SMTPDebug = SMTP::DEBUG_SERVER; // Enable verbose debug output if needed

        $mail->isSMTP();
        // --- SMTP Configuration (UPDATE THESE!) ---
        $mail->Host       = 'smtp.example.com';       // Set the SMTP server to send through (e.g., smtp.gmail.com)
        $mail->SMTPAuth   = true;                     // Enable SMTP authentication
        $mail->Username   = 'your_email@example.com'; // SMTP username
        $mail->Password   = 'your_smtp_password';     // SMTP password
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS; // Enable TLS encryption; `PHPMailer::ENCRYPTION_SMTPS` encouraged
        $mail->Port       = 587;                      // TCP port to connect to, use 465 for `PHPMailer::ENCRYPTION_SMTPS` above
        
        // Sender info
        $mail->setFrom('your_email@example.com', 'Admin Mailer'); 

        // Content info
        $mail->isHTML(true); 
        $mail->Subject = $subject;
        $mail->Body    = $body;
        $mail->AltBody = strip_tags($body); // Plain text version for non-HTML clients

        $sentCount = 0;
        $failCount = 0;

        // 3. Loop through recipients and send
        // We use BCC loop or individual sending to prevent users seeing other recipients' addresses.
        // Sending individually is usually safer for deliverability though slower.
        foreach ($recipients as $user) {
            try {
                // Clear previous addresses before adding new ones
                $mail->clearAddresses();
                // Add recipient
                $mail->addAddress($user['email'], $user['u_name']); 
                
                $mail->send();
                $sentCount++;
            } catch (Exception $e) {
                // Log individual failures if needed, don't stop the loop
                $failCount++;
                // error_log("Mail error for {$user['email']}: {$mail->ErrorInfo}");
            }
        }

        // Store results in session as requested
        $_SESSION['email_log'] = [
            'last_run' => date('Y-m-d H:i:s'),
            'sent' => $sentCount,
            'failed' => $failCount
        ];

        if ($sentCount > 0) {
            echo json_encode(['status' => 'success', 'message' => "Sent to $sentCount users. ($failCount failed)"]);
        } else {
             echo json_encode(['status' => 'error', 'message' => "Failed to send emails. Check SMTP settings."]);
        }

    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => 'General Error: ' . $e->getMessage()]);
    } catch (\PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => 'Database Error: ' . $e->getMessage()]);
    }

} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
}
?>