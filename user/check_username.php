<?php
// check_username.php
require_once 'db.php'; // Ensure you have your db connection here

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['value'] ?? '');
    $user_id = intval($_POST['user_id'] ?? 0);

    $response = ['available' => false, 'message' => '', 'suggestions' => []];

    // 1. Check Length (Min 6 chars)
    if (strlen($username) < 6) {
        $response['message'] = "Username must be at least 6 characters.";
        echo json_encode($response);
        exit;
    }

    // 2. Check Database for Duplicates (excluding current user)
    $stmt = $conn->prepare("SELECT user_id FROM user WHERE u_name = ? AND user_id != ?");
    $stmt->bind_param("si", $username, $user_id);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows > 0) {
        $response['available'] = false;
        $response['message'] = "Username is already taken.";
        
        // Generate simple suggestions
        $base = $username;
        $suggestions = [];
        for ($i = 1; $i <= 3; $i++) {
            $suggestions[] = $base . rand(100, 999);
        }
        $response['suggestions'] = $suggestions;
    } else {
        $response['available'] = true;
        $response['message'] = "Username is available!";
    }

    $stmt->close();
    $conn->close();
    echo json_encode($response);
}
?>