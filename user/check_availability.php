<?php
header('Content-Type: application/json');

// --- UPDATED: New database credentials for your web host ---
$servername = "sql300.infinityfree.com";
$username = "if0_40366701";
$password = "V2rZOHQC5ML7yuN";
$dbname = "if0_40366701_go";

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    // This script MUST return JSON, so we don't use db.php's "die()"
    echo json_encode(['valid' => false, 'message' => 'Database connection failed.']);
    exit;
}

$field = $_POST['field'] ?? '';
$value = $_POST['value'] ?? '';

if ($field === 'username') {
    $stmt = $conn->prepare("SELECT user_id FROM user WHERE u_name = ?");
    $stmt->bind_param("s", $value);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows > 0) {
        echo json_encode(['valid' => false, 'message' => 'Username is already taken.']);
    } else {
        echo json_encode(['valid' => true, 'message' => 'Username is available.']);
    }
    $stmt->close();
} elseif ($field === 'email') {
    $stmt = $conn->prepare("SELECT user_id FROM user WHERE email = ?");
    $stmt->bind_param("s", $value);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows > 0) {
        echo json_encode(['valid' => false, 'message' => 'Email is already registered.']);
    } else {
        echo json_encode(['valid' => true, 'message' => 'Email is available.']);
    }
    $stmt->close();
} else {
    echo json_encode(['valid' => false, 'message' => 'Invalid field.']);
}

$conn->close();
?>