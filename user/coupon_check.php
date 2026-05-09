<?php
session_start();

// Include the new database connection file
include 'db.php';
// The $conn (mysqli) variable and log_error() function are now available from db.php

/*
// Database connection parameters
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "go";

// Connect to the database
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit();
}
*/

// Enable debug mode for development (set to false in production)
$is_dev_mode = true;

/*
// Function to log errors - This is now in db.php
function logError($error) {
    global $is_dev_mode;
    if ($is_dev_mode) {
        // ... (removed)
    }
}
*/

// Utility function to send JSON responses
function json_response($data) {
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['success' => false, 'message' => 'Invalid request method']);
}

$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (empty($data) || !isset($data['action'])) {
    json_response(['success' => false, 'message' => 'Invalid or incomplete request data']);
}

$action = $data['action'];

if ($action === 'apply_coupon' || $action === 'validate_coupon') {
    $coupon_code = trim($data['coupon_code'] ?? '');
    $cart = $data['cart'] ?? []; // Expect cart data to validate against device/variant

    if (empty($coupon_code)) {
        json_response(['success' => false, 'message' => 'Please enter a coupon code']);
    }
    
    if (empty($cart) && $action === 'apply_coupon') {
         json_response(['success' => false, 'message' => 'Your cart is empty.']);
    }

    // Fetch coupon details
    $sql = "SELECT coupon_id, coupon_code, discount_type, discount_value, min_order_amount, device_id, variant_id, status, valid_from, valid_until, max_uses, uses_count
            FROM discounts_and_coupons 
            WHERE coupon_code = ? AND status = 'active' AND valid_from <= NOW() AND valid_until >= NOW() AND (uses_count < max_uses OR max_uses = 0)";
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        logError("Prepare failed for coupon query: " . $conn->error);
        json_response(['success' => false, 'message' => 'Database error (1)']);
    }
    $stmt->bind_param("s", $coupon_code);
    if (!$stmt->execute()) {
        logError("Execute failed for coupon query: " . $stmt->error);
        json_response(['success' => false, 'message' => 'Database error (2)']);
    }
    $result = $stmt->get_result();
    $coupon = $result->num_rows > 0 ? $result->fetch_assoc() : null;
    $stmt->close();

    if (!$coupon) {
        json_response(['success' => false, 'message' => 'Coupon is invalid, expired, or has reached its usage limit']);
    }

    // Validate device and variant specificity
    $is_valid = false;
    $applicable_subtotal = 0;
    $applicable_items = []; // Store keys of applicable items

    // Check if the coupon is generic (applies to all items)
    $is_generic = is_null($coupon['device_id']) && is_null($coupon['variant_id']);

    foreach ($cart as $key => $item) {
        if (!isset($item['device_id'], $item['device_info_id'], $item['quantity'], $item['price'])) {
            continue;
        }
        $device_id = (int)$item['device_id'];
        $variant_id = (int)$item['device_info_id']; // This is the device_info_id

        $item_is_applicable = false;
        if ($is_generic) {
            $item_is_applicable = true;
        } else {
            // Check specific matching
            $device_match = is_null($coupon['device_id']) || $coupon['device_id'] == $device_id;
            $variant_match = is_null($coupon['variant_id']) || $coupon['variant_id'] == $variant_id;
            
            // If variant_id is set, device_id must also match (or be null)
            // If only device_id is set, variant_id can be any
            if (!is_null($coupon['variant_id'])) {
                 if ($device_match && $variant_match) {
                    $item_is_applicable = true;
                 }
            } else if (!is_null($coupon['device_id'])) {
                if ($device_match) {
                    $item_is_applicable = true;
                }
            }
        }

        if ($item_is_applicable) {
            $is_valid = true;
            $applicable_subtotal += $item['price'] * $item['quantity'];
            $applicable_items[$key] = $item; // Store the item itself or just its key
        }
    }

    if (!$is_valid) {
        json_response(['success' => false, 'message' => 'Coupon does not apply to any items in your cart']);
    }

    // Validate minimum order amount *for applicable items*
    if ($coupon['min_order_amount'] > 0 && $applicable_subtotal < $coupon['min_order_amount']) {
        json_response([
            'success' => false,
            'message' => 'A minimum of Rs. ' . number_format($coupon['min_order_amount'], 2) . ' worth of applicable items is required.'
        ]);
    }

    // Calculate discount for applicable items
    $discount_amount = 0;
    if ($coupon['discount_type'] === 'percentage') {
        $discount_amount = ($applicable_subtotal * $coupon['discount_value']) / 100;
    } else {
        // Fixed amount, but not more than the applicable subtotal
        $discount_amount = min($coupon['discount_value'], $applicable_subtotal);
    }
    
    $discount_amount = round($discount_amount, 2); // Round to 2 decimal places

    $coupon_data_to_store = [
        'coupon_id' => $coupon['coupon_id'],
        'code' => $coupon['coupon_code'],
        'discount_type' => $coupon['discount_type'],
        'discount_value' => (float)$coupon['discount_value'],
        'min_order_amount' => (float)$coupon['min_order_amount'],
        'device_id' => $coupon['device_id'],
        'variant_id' => $coupon['variant_id'],
        'discount_amount' => $discount_amount,
        'applicable_subtotal' => $applicable_subtotal
        // 'applicable_items' => array_keys($applicable_items) // Optionally store this
    ];

    if ($action === 'apply_coupon') {
        // Store coupon in session
        $_SESSION['applied_coupon'] = $coupon_data_to_store;
        
        json_response([
            'success' => true,
            'message' => 'Coupon applied successfully',
            'coupon' => $_SESSION['applied_coupon'],
            'discount_amount' => $discount_amount
        ]);
    } else {
        // Just validating (e.g., for re-check)
        json_response([
            'success' => true,
            'message' => 'Coupon is valid',
            'coupon' => $coupon_data_to_store
        ]);
    }
}

if ($action === 'remove_coupon') {
    unset($_SESSION['applied_coupon']);
    json_response(['success' => true, 'message' => 'Coupon removed successfully']);
}

$conn->close();
json_response(['success' => false, 'message' => 'Invalid action']);
?>