<?php
// Database connection credentials provided by user
$servername = "sql300.infinityfree.com";
$username = "if0_40366701";
$password = "V2rZOHQC5ML7yuN";
$dbname = "if0_40366701_go";

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    // Log error to a file instead of dying, to avoid breaking JSON responses
    if (function_exists('log_error')) {
        log_error("Connection failed: " . $conn->connect_error);
    } else {
        error_log("Connection failed: " . $conn->connect_error);
    }
    
    // If this is an AJAX request, send a JSON error
    if (isset($_POST['add_to_cart']) || isset($_GET['search_suggestions']) || isset($_POST['add_to_wishlist']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')) {
        header('Content-Type: application/json');
        ob_clean();
        echo json_encode(['success' => false, 'message' => 'Database connection failed']);
        exit;
    }
    
    // For normal page loads, show a user-friendly error
    die("Error connecting to the service. Please try again later.");
}
?>