<?php
// check_email.php
require_once 'db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['value'] ?? '');
    $user_id = intval($_POST['user_id'] ?? 0);

    $response = ['available' => false, 'message' => ''];

    // 1. Validate Email Format
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $response['message'] = "Invalid email format.";
        echo json_encode($response);
        exit;
    }

    // 2. Check Database
    $stmt = $conn->prepare("SELECT user_id FROM user WHERE email = ? AND user_id != ?");
    $stmt->bind_param("si", $email, $user_id);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows > 0) {
        $response['available'] = false;
        $response['message'] = "Email is already registered.";
    } else {
        $response['available'] = true;
        $response['message'] = "Email is available.";
    }

    $stmt->close();
    $conn->close();
    echo json_encode($response);
}
?>