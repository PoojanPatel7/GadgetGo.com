<?php
// address_actions.php
session_start();

// Clear any previous output to prevent JSON errors
ob_clean(); 

// Enable error reporting for debugging (but don't display them in output)
ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json');

// Database Connection
if (file_exists('db.php')) {
    include 'db.php';
} else {
    echo json_encode(['status' => 'error', 'message' => 'db.php file not found']);
    exit();
}

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'User not logged in']);
    exit();
}

$user_id = $_SESSION['user_id'];
$action = $_POST['action'] ?? '';

// ---------------------------------------------------------
// 1. FETCH ALL ADDRESSES
// ---------------------------------------------------------
if ($action === 'fetch_all') {
    // Check if table column is 'add_id'. Make sure this matches your database!
    $stmt = $conn->prepare("SELECT * FROM address WHERE user_id = ? ORDER BY add_id DESC");
    
    if (!$stmt) {
        echo json_encode(['status' => 'error', 'message' => 'Query Failed: ' . $conn->error]);
        exit();
    }

    $stmt->bind_param("i", $user_id);
    
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        $addresses = [];
        while ($row = $result->fetch_assoc()) {
            $addresses[] = $row;
        }
        echo json_encode(['status' => 'success', 'data' => $addresses]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Failed to fetch addresses']);
    }
    $stmt->close();
    exit();
}

// ---------------------------------------------------------
// 2. ADD OR UPDATE ADDRESS
// ---------------------------------------------------------
if ($action === 'save') {
    $add_id = $_POST['address_id'] ?? '';
    $add1 = $conn->real_escape_string($_POST['add1']);
    $add2 = $conn->real_escape_string($_POST['add2'] ?? '');
    $area = $conn->real_escape_string($_POST['area']);
    $pincode = $conn->real_escape_string($_POST['pincode']);
    $phone = $conn->real_escape_string($_POST['phone']);
    $latitude = !empty($_POST['latitude']) ? (float)$_POST['latitude'] : 0.0;
    $longitude = !empty($_POST['longitude']) ? (float)$_POST['longitude'] : 0.0;

    if (empty($add1) || empty($area) || empty($pincode) || empty($phone)) {
        echo json_encode(['status' => 'error', 'message' => 'Please fill all required fields']);
        exit();
    }

    if (!empty($add_id)) {
        // UPDATE
        $stmt = $conn->prepare("UPDATE address SET add1=?, add2=?, area=?, pincode=?, phone=?, latitude=?, longitude=? WHERE add_id=? AND user_id=?");
        $stmt->bind_param("sssssddii", $add1, $add2, $area, $pincode, $phone, $latitude, $longitude, $add_id, $user_id);
        $msg = "Address updated successfully";
    } else {
        // INSERT
        $stmt = $conn->prepare("INSERT INTO address (user_id, add1, add2, area, pincode, phone, latitude, longitude) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("isssisdd", $user_id, $add1, $add2, $area, $pincode, $phone, $latitude, $longitude);
        $msg = "Address added successfully";
    }

    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => $msg]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $stmt->error]);
    }
    $stmt->close();
    exit();
}

// ---------------------------------------------------------
// 3. DELETE ADDRESS
// ---------------------------------------------------------
if ($action === 'delete') {
    $add_id = $_POST['address_id'];
    $stmt = $conn->prepare("DELETE FROM address WHERE add_id = ? AND user_id = ?");
    $stmt->bind_param("ii", $add_id, $user_id);
    
    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'Address deleted']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Delete failed']);
    }
    $stmt->close();
    exit();
}
?>