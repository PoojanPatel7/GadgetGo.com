<?php
// check_phone.php
require_once 'db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $phone = trim($_POST['value'] ?? '');
    $user_id = intval($_POST['user_id'] ?? 0);

    $response = ['available' => false, 'message' => ''];

    // 1. Check Format (10 digits)
    if (!preg_match('/^\d{10}$/', $phone)) {
        $response['message'] = "Phone must be exactly 10 digits.";
        echo json_encode($response);
        exit;
    }

    // 2. Check Database
    $stmt = $conn->prepare("SELECT user_id FROM user WHERE phone_no = ? AND user_id != ?");
    $stmt->bind_param("si", $phone, $user_id);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows > 0) {
        $response['available'] = false;
        $response['message'] = "Phone number already exists.";
    } else {
        $response['available'] = true;
        $response['message'] = "Phone number is available.";
    }

    $stmt->close();
    $conn->close();
    echo json_encode($response);
}
?>