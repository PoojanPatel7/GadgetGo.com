<?php
session_start();

// --- FIX 1: Use relative paths for PHPMailer ---
// This assumes the 'PHPMailer' folder is in the same directory as this file.
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';
require 'PHPMailer/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Enable debug mode for development (set to false in production)
$is_dev_mode = true;

// --- FIX 2: Use standard error_log() for hosting ---
// This will log errors to the server's default log file.
function logError($error) {
    error_log(date('Y-m-d H:i:s') . " - Error: $error\n");
}

// Function to detect image MIME type
function getImageMimeType($image_data) {
    if (empty($image_data)) {
        logError("Empty image data provided");
        return false;
    }
    $finfo = finfo_open();
    $mime_type = finfo_buffer($finfo, $image_data, FILEINFO_MIME_TYPE);
    finfo_close($finfo);
    $allowed_types = ['image/jpeg', 'image/png'];
    if (!in_array($mime_type, $allowed_types)) {
        logError("Unsupported image MIME type: $mime_type");
        return false;
    }
    return $mime_type;
}

// --- FIX 3: Include db.php for connection ---
// This provides the $conn variable from your db.php file
require_once 'db.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    logError("User not logged in");
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'User not logged in']);
    exit();
}

// Get POST data
$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (empty($data) || !isset($data['payment_id']) || !isset($data['add_id']) || !isset($data['subtotal_amount']) || !isset($data['discount_amount']) || !isset($data['total_amount']) || !isset($data['devices']) || !is_array($data['devices'])) {
    logError("Invalid request data: " . json_encode($data));
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid or incomplete request data']);
    exit();
}

$payment_id = $data['payment_id'];
$add_id = filter_var($data['add_id'], FILTER_VALIDATE_INT);
$subtotal_amount = floatval($data['subtotal_amount']);
$discount_amount = floatval($data['discount_amount']);
$total_amount = floatval($data['total_amount']);
$devices = $data['devices'];
$user_id = intval($_SESSION['user_id']);

// Validate input data
if (empty($payment_id) || $add_id <= 0 || $subtotal_amount <= 0 || $total_amount <= 0 || empty($devices)) {
    logError("Invalid input values: payment_id=$payment_id, add_id=$add_id, subtotal_amount=$subtotal_amount, discount_amount=$discount_amount, total_amount=$total_amount, devices=" . json_encode($devices));
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid input values']);
    exit();
}

// Fetch coupon details if applied
$coupon_id = null;
$coupon_type = null;
$coupon_code = null;
if (isset($_SESSION['applied_coupon']) && isset($_SESSION['applied_coupon']['code'])) {
    $coupon_code = $_SESSION['applied_coupon']['code'];
    $coupon_sql = "SELECT coupon_id, discount_type FROM discounts_and_coupons WHERE coupon_code = ? AND status = 'active'";
    $coupon_stmt = $conn->prepare($coupon_sql);
    if ($coupon_stmt === false) {
        logError("Prepare failed for coupon query: " . $conn->error);
    } else {
        $coupon_stmt->bind_param("s", $coupon_code);
        if ($coupon_stmt->execute()) {
            $coupon_result = $coupon_stmt->get_result();
            if ($coupon_result->num_rows > 0) {
                $coupon = $coupon_result->fetch_assoc();
                $coupon_id = $coupon['coupon_id'];
                $coupon_type = $coupon['discount_type'];
            } else {
                if ($is_dev_mode) logError("No active coupon found for coupon_code: $coupon_code");
            }
        } else {
            if ($is_dev_mode) logError("Execute failed for coupon query: " . $coupon_stmt->error);
        }
        $coupon_stmt->close();
    }
}

// Begin transaction
$conn->begin_transaction();

try {
    // Insert into orders table with coupon_id and coupon_type
    $order_sql = "INSERT INTO orders (user_id, add_id, subtotal_amount, discount_amount, total_amount, order_date, status, coupon_id, coupon_type) VALUES (?, ?, ?, ?, ?, NOW(), 'Pending', ?, ?)";
    $order_stmt = $conn->prepare($order_sql);
    if ($order_stmt === false) {
        throw new Exception("Prepare failed for order query: " . $conn->error);
    }
    $order_stmt->bind_param("iiddsis", $user_id, $add_id, $subtotal_amount, $discount_amount, $total_amount, $coupon_id, $coupon_type);
    if (!$order_stmt->execute()) {
        throw new Exception("Execute failed for order query: " . $order_stmt->error);
    }
    $order_id = $conn->insert_id;
    $order_stmt->close();

    // Insert order items
    $order_item_sql = "INSERT INTO order_items (order_id, device_id, variant_id, quantity, unit_price, total_price) VALUES (?, ?, ?, ?, ?, ?)";
    $order_item_stmt = $conn->prepare($order_item_sql);
    if ($order_item_stmt === false) {
        throw new Exception("Prepare failed for order items query: " . $conn->error);
    }

    foreach ($devices as $index => $device) {
        if (!isset($device['device_id']) || !isset($device['device_info_id']) || !isset($device['quantity']) || !isset($device['total_item_price'])) {
            throw new Exception("Invalid device data at index $index: " . json_encode($device));
        }
        $device_id = intval($device['device_id']);
        $variant_id = intval($device['device_info_id']);
        $quantity = intval($device['quantity']);
        $total_price_item = floatval($device['total_item_price']);
        $unit_price = $quantity > 0 ? $total_price_item / $quantity : 0;

        if ($device_id <= 0 || $variant_id <= 0 || $quantity <= 0 || $total_price_item <= 0) {
            throw new Exception("Invalid device values at index $index: device_id=$device_id, variant_id=$variant_id, quantity=$quantity, total_price=$total_price_item");
        }

        // Update stock
        $update_stock_sql = "UPDATE device_info SET quantity = quantity - ? WHERE device_info_id = ? AND quantity >= ?";
        $stock_stmt = $conn->prepare($update_stock_sql);
        if ($stock_stmt === false) {
            throw new Exception("Prepare failed for stock update: " . $conn->error);
        }
        $stock_stmt->bind_param("iii", $quantity, $variant_id, $quantity);
        if (!$stock_stmt->execute()) {
            throw new Exception("Execute failed for stock update: " . $stock_stmt->error);
        }
        if ($stock_stmt->affected_rows === 0) {
            throw new Exception("Insufficient stock for variant_id: $variant_id");
        }
        $stock_stmt->close();

        // Insert order item
        $order_item_stmt->bind_param("iiiidd", $order_id, $device_id, $variant_id, $quantity, $unit_price, $total_price_item);
        if (!$order_item_stmt->execute()) {
            throw new Exception("Execute failed for order item query: " . $order_item_stmt->error);
        }
        
        // **** NEW CODE: Remove item from cart_items database table ****
        if (isset($device['config']) && is_array($device['config']) && isset($device['config']['color']) && isset($device['config']['ram']) && isset($device['config']['storage'])) {
            $color = $device['config']['color'];
            $ram = $device['config']['ram'];
            $storage = $device['config']['storage'];

            $delete_cart_sql = "DELETE FROM cart_items WHERE user_id = ? AND device_id = ? AND color = ? AND ram = ? AND storage = ?";
            $delete_cart_stmt = $conn->prepare($delete_cart_sql);
            if ($delete_cart_stmt === false) {
                // Don't throw an exception, just log it. Failing to remove from cart shouldn't break the order.
                if ($is_dev_mode) logError("Prepare failed for cart delete: " . $conn->error);
            } else {
                $delete_cart_stmt->bind_param("iisss", $user_id, $device_id, $color, $ram, $storage);
                if (!$delete_cart_stmt->execute()) {
                    if ($is_dev_mode) logError("Execute failed for cart delete: " . $delete_cart_stmt->error);
                }
                $delete_cart_stmt->close();
            }
        } else {
            // Log if config is missing, as this is unexpected
            if ($is_dev_mode) logError("Missing 'config' data in device array for cart removal. Device: " . json_encode($device));
        }
        // **** END OF NEW CODE ****

    }
    $order_item_stmt->close();

    // Insert into payment table
    $payment_sql = "INSERT INTO payment (payment_id, order_id, user_id, amount, status, payment_date) VALUES (?, ?, ?, ?, 'completed', NOW())";
    $payment_stmt = $conn->prepare($payment_sql);
    if ($payment_stmt === false) {
        throw new Exception("Prepare failed for payment query: " . $conn->error);
    }
    $payment_stmt->bind_param("siid", $payment_id, $order_id, $user_id, $total_amount);
    if (!$payment_stmt->execute()) {
        throw new Exception("Execute failed for payment query: " . $payment_stmt->error);
    }
    $payment_stmt->close();

    // Update coupon usage if applied
    if ($coupon_code) {
        $update_coupon_sql = "UPDATE discounts_and_coupons SET uses_count = uses_count + 1 WHERE coupon_code = ? AND status = 'active'";
        $coupon_stmt = $conn->prepare($update_coupon_sql);
        if ($coupon_stmt === false) {
            if ($is_dev_mode) logError("Prepare failed for coupon update: " . $conn->error);
        } else {
            $coupon_stmt->bind_param("s", $coupon_code);
            if (!$coupon_stmt->execute()) {
                if ($is_dev_mode) logError("Execute failed for coupon update: " . $coupon_stmt->error);
            }
            $coupon_stmt->close();
        }
    }

    // Fetch data for email
    $sql = "SELECT u_name, email FROM user WHERE user_id = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        throw new Exception("Prepare failed for user query: " . $conn->error);
    }
    $stmt->bind_param("i", $user_id);
    if (!$stmt->execute()) {
        throw new Exception("Execute failed for user query: " . $stmt->error);
    }
    $user_result = $stmt->get_result();
    $user = $user_result->num_rows > 0 ? $user_result->fetch_assoc() : null;
    $stmt->close();

    if (!$user) {
        throw new Exception("User not found for user_id: $user_id");
    }

    // Order details
    $sql = "SELECT o.order_id, o.subtotal_amount, o.discount_amount, o.total_amount, o.order_date, o.status, o.coupon_id, o.coupon_type, a.add1, a.add2, a.area, a.pincode
            FROM orders o
            LEFT JOIN address a ON o.add_id = a.add_id
            WHERE o.order_id = ? AND o.user_id = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        throw new Exception("Prepare failed for order query: " . $conn->error);
    }
    $stmt->bind_param("ii", $order_id, $user_id);
    if (!$stmt->execute()) {
        throw new Exception("Execute failed for order query: " . $stmt->error);
    }
    $order_result = $stmt->get_result();
    $order = $order_result->num_rows > 0 ? $order_result->fetch_assoc() : null;
    $stmt->close();

    if (!$order) {
        throw new Exception("Order not found for order_id: $order_id");
    }

    // Payment details
    $sql = "SELECT payment_id, amount, status, payment_date FROM payment WHERE order_id = ? AND user_id = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        throw new Exception("Prepare failed for payment query: " . $conn->error);
    }
    $stmt->bind_param("ii", $order_id, $user_id);
    if (!$stmt->execute()) {
        throw new Exception("Execute failed for payment query: ". $stmt->error);
    }
    $payment_result = $stmt->get_result();
    $payment = $payment_result->num_rows > 0 ? $payment_result->fetch_assoc() : null;
    $stmt->close();

    if (!$payment) {
        throw new Exception("Payment not found for order_id: $order_id");
    }

    // Order items with variant-specific images
    $sql = "
        SELECT 
            oi.order_item_id, 
            oi.device_id, 
            oi.variant_id, 
            oi.quantity, 
            oi.unit_price, 
            oi.total_price,
            d.brand, 
            d.model_name, 
            di.color, 
            di.ram, 
            di.storage, 
            i.image_data
        FROM order_items oi
        JOIN device d ON oi.device_id = d.device_id
        JOIN device_info di ON oi.variant_id = di.device_info_id
        LEFT JOIN images i ON d.device_id = i.device_id AND LOWER(i.color) = LOWER(di.color)
        WHERE oi.order_id = ?
    ";
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        throw new Exception("Prepare failed for order items query: " . $conn->error);
    }
    $stmt->bind_param("i", $order_id);
    if (!$stmt->execute()) {
        throw new Exception("Execute failed for order items query: " . $stmt->error);
    }
    $result = $stmt->get_result();
    $items = [];
    while ($row = $result->fetch_assoc()) {
        if (!empty($row['image_data'])) {
            $row['image_mime'] = getImageMimeType($row['image_data']);
            if ($row['image_mime'] === false) {
                if ($is_dev_mode) logError("Invalid image_data for order_item_id: {$row['order_item_id']}, device_id: {$row['device_id']}, color: {$row['color']}");
                $row['image_data'] = null;
            }
        } else {
            if ($is_dev_mode) logError("No image_data found for order_item_id: {$row['order_item_id']}, device_id: {$row['device_id']}, color: {$row['color']}");
            $row['image_data'] = null;
        }
        $items[] = $row;
    }
    $stmt->close();

    if (empty($items)) {
        throw new Exception("No items found for order_id: $order_id");
    }

    // Commit transaction
    $conn->commit();

    // Clear cart and coupon
    unset($_SESSION['cart']);
    unset($_SESSION['applied_coupon']);
    unset($_SESSION['subtotal_amount']);
    unset($_SESSION['discount_amount']);
    unset($_SESSION['total_price']);

    // --- FIX 4: Dynamically create Base URL for email links ---
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https" : "http";
    $host = $_SERVER['HTTP_HOST'];
    // Get the directory path of the current script, and go one level up.
    // Assumes 'process_payment.php' is in a folder like 'user' or 'api'
    // and you want links to the root of that folder.
    $script_dir = str_replace(basename($_SERVER['SCRIPT_NAME']), '', $_SERVER['SCRIPT_NAME']);
    $baseURL = $protocol . "://" . $host . $script_dir;

    // Ensure $baseURL ends with a slash
    if(substr($baseURL, -1) != '/') {
        $baseURL .= '/';
    }
    
    // Send email using PHPMailer
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = 'panchasarapoojan2004@gmail.com';
        $mail->Password = 'dgek oxte mogm lmob'; // This is an app password, which is correct
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port = 465;

        $mail->setFrom('panchasarapoojan2004@gmail.com', 'GadgetGo');
        $mail->addAddress($user['email'], $user['u_name']);
        $mail->isHTML(true);
        $mail->Subject = "Your GadgetGo Order #{$order_id} Confirmation";

        // **** RESPONSIVE HTML EMAIL TEMPLATE (with fixed links) ****
        $html = "
        <!DOCTYPE html>
        <html lang='en'>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <title>Order Confirmation - GadgetGo</title>
            <style>
                body {
                    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
                    margin: 0;
                    padding: 0;
                    background-color: #f4f5f7;
                    color: #1f2937;
                    line-height: 1.6;
                    -webkit-font-smoothing: antialiased;
                    -moz-osx-font-smoothing: grayscale;
                }
                .wrapper {
                    width: 100%;
                    background-color: #f4f5f7;
                    padding: 20px 0;
                }
                .container {
                    max-width: 600px;
                    width: 100%;
                    margin: 0 auto;
                    background-color: #ffffff;
                    border-radius: 12px;
                    overflow: hidden;
                    box-shadow: 0 4px 20px rgba(0,0,0,0.05);
                    border: 1px solid #e5e7eb;
                }
                .header {
                    background: linear-gradient(135deg, #3b82f6 0%, #60a5fa 100%);
                    padding: 40px 20px;
                    text-align: center;
                }
                .header h1 {
                    color: #ffffff;
                    font-size: 32px;
                    margin: 0;
                    font-weight: 700;
                    letter-spacing: -0.5px;
                }
                .content {
                    padding: 30px;
                }
                .greeting {
                    font-size: 20px;
                    font-weight: 600;
                    color: #1f2937;
                    margin-bottom: 15px;
                }
                .intro {
                    font-size: 16px;
                    color: #4b5563;
                    margin-bottom: 25px;
                }
                .intro strong {
                    color: #2563eb;
                }
                .section-title {
                    font-size: 18px;
                    font-weight: 600;
                    color: #1f2937;
                    margin: 25px 0 15px;
                    padding-bottom: 8px;
                    border-bottom: 2px solid #3b82f6;
                }
                .item-card {
                    display: flex;
                    background-color: #ffffff;
                    border: 1px solid #e5e7eb;
                    border-radius: 10px;
                    padding: 15px;
                    margin-bottom: 15px;
                    align-items: center;
                    box-shadow: 0 2px 8px rgba(0,0,0,0.05);
                }
                .item-image {
                    width: 80px;
                    height: 80px;
                    object-fit: contain;
                    margin-right: 15px;
                    border-radius: 8px;
                    border: 1px solid #e5e7eb;
                    background-color: #f9fafb;
                    flex-shrink: 0;
                }
                .item-details {
                    flex: 1;
                }
                .item-details p {
                    margin: 3px 0;
                    font-size: 14px;
                    color: #4b5563;
                }
                .item-details .item-name {
                    font-size: 16px;
                    font-weight: 600;
                    color: #1f2937;
                }
                .item-details .item-total {
                    font-weight: 600;
                    color: #1f2937;
                    margin-top: 5px;
                }
                .price-breakdown {
                    margin: 25px 0;
                    padding: 20px;
                    background-color: #f9fafb;
                    border-radius: 8px;
                    border: 1px solid #e5e7eb;
                }
                .price-breakdown p {
                    display: flex;
                    justify-content: space-between;
                    margin-bottom: 12px;
                    font-size: 15px;
                    color: #374151;
                }
                .price-breakdown p:last-child {
                    margin-bottom: 0;
                }
                .price-breakdown .discount {
                    color: #16a34a;
                    font-weight: 500;
                }
                .price-breakdown .shipping {
                    color: #16a34a;
                    font-weight: 500;
                }
                .price-breakdown .final-total {
                    font-weight: 700;
                    font-size: 18px;
                    color: #1f2937;
                    border-top: 1px solid #e5e7eb;
                    padding-top: 12px;
                    margin-top: 12px;
                }
                .info-box {
                    padding: 20px;
                    background-color: #f9fafb;
                    border-radius: 8px;
                    border: 1px solid #e5e7eb;
                }
                .info-box p {
                    font-size: 15px;
                    color: #4b5563;
                    margin: 5px 0;
                }
                .info-box p strong {
                    color: #1f2937;
                    font-weight: 600;
                }
                .cta {
                    text-align: center;
                    margin: 30px 0;
                }
                .cta a {
                    display: inline-block;
                    padding: 14px 28px;
                    background-color: #2563eb;
                    color: #ffffff;
                    text-decoration: none;
                    border-radius: 8px;
                    font-size: 16px;
                    font-weight: 500;
                    transition: background-color 0.3s ease, box-shadow 0.3s ease;
                    box-shadow: 0 4px 12px rgba(37,99,235,0.2);
                }
                .cta a:hover {
                    background-color: #1e40af;
                    box-shadow: 0 6px 16px rgba(37,99,235,0.3);
                }
                .footer {
                    background-color: #f9fafb;
                    padding: 20px 30px;
                    text-align: center;
                    font-size: 12px;
                    color: #6b7280;
                    border-top: 1px solid #e5e7eb;
                }
                .footer p {
                    margin: 5px 0;
                }
                .footer a {
                    color: #2563eb;
                    text-decoration: none;
                    margin: 0 5px;
                }
                .footer a:hover {
                    text-decoration: underline;
                }

                /* Mobile-specific styles */
                @media (max-width: 600px) {
                    body {
                        -webkit-text-size-adjust: none; /* Prevent font scaling in landscape */
                    }
                    .wrapper {
                        padding: 10px 0;
                    }
                    .container {
                        width: 95% !important;
                        margin: 0 auto !important;
                        border-radius: 10px;
                    }
                    .header {
                        padding: 30px 20px;
                    }
                    .header h1 {
                        font-size: 28px;
                    }
                    .content {
                        padding: 20px;
                    }
                    .greeting {
                        font-size: 18px;
                    }
                    .intro {
                        font-size: 15px;
                    }
                    .section-title {
                        font-size: 17px;
                    }
                    .item-card {
                        padding: 12px;
                    }
                    .item-image {
                        width: 60px;
                        height: 60px;
                        margin-right: 12px;
                    }
                    .item-details p {
                        font-size: 13px;
                    }
                    .item-details .item-name {
                        font-size: 15px;
                    }
                    .price-breakdown {
                        padding: 15px;
                    }
                    .price-breakdown p {
                        font-size: 14px;
                    }
                    .price-breakdown .final-total {
                        font-size: 17px;
                    }
                    .info-box {
                        padding: 15px;
                    }
                    .info-box p {
                        font-size: 14px;
                    }
                    .cta a {
                        padding: 12px 24px;
                        font-size: 15px;
                    }
                    .footer {
                        padding: 15px 20px;
                    }
                }
            </style>
        </head>
        <body>
            <div class='wrapper'>
                <div class='container'>
                    <div class='header'>
                        <h1>GadgetGo</h1>
                    </div>
                    <div class='content'>
                        <p class='greeting'>Dear " . htmlspecialchars($user['u_name']) . ",</p>
                        <p class='intro'>Thank you for your purchase! We're excited to confirm your order <strong>#" . htmlspecialchars($order_id) . "</strong>, placed on " . date('F j, Y, g:i A', strtotime($order['order_date'])) . ". Your items are now being prepared for shipment.</p>
                        
                        <h3 class='section-title'>Your Order Summary</h3>";

        $image_placeholder = 'https://placehold.co/80x80/e5e7eb/a0aec0?text=No+Image';
        foreach ($items as $index => $item) {
            $image_cid = 'item_image_' . $item['order_item_id'] . '_' . $index . '_' . bin2hex(random_bytes(4));
            $image_src = $image_placeholder;

            if (!empty($item['image_data']) && $item['image_mime']) {
                try {
                    $mail->AddStringEmbeddedImage(
                        $item['image_data'],
                        $image_cid,
                        'item_image_' . $item['order_item_id'] . '.' . ($item['image_mime'] === 'image/png' ? 'png' : 'jpg'),
                        'base64',
                        $item['image_mime']
                    );
                    $image_src = 'cid:' . $image_cid;
                } catch (Exception $e) {
                    if ($is_dev_mode) logError("Failed to embed image for order_item_id: {$item['order_item_id']}, device_id: {$item['device_id']}, color: {$item['color']}. Error: {$e->getMessage()}");
                    $image_src = $image_placeholder;
                }
            }

            $html .= "
                        <div class='item-card'>
                            <img src='$image_src' alt='" . htmlspecialchars($item['model_name']) . "' class='item-image'>
                            <div class='item-details'>
                                <p class='item-name'>" . htmlspecialchars($item['brand'] . ' ' . $item['model_name']) . "</p>
                                <p>Color: " . htmlspecialchars($item['color']) . "</p>
                                <p>Spec: " . htmlspecialchars($item['ram']) . "GB / " . htmlspecialchars($item['storage']) . "GB</p>
                                <p>Qty: " . htmlspecialchars($item['quantity']) . " x Rs. " . number_format($item['unit_price'], 2) . "</p>
                                <p class='item-total'>Total: Rs. " . number_format($item['total_price'], 2) . "</p>
                            </div>
                        </div>";
        }

        $html .= "
                        <div class='price-breakdown'>
                            <p><span>Subtotal</span><span>Rs. " . number_format($order['subtotal_amount'], 2) . "</span></p>";
        if ($order['discount_amount'] > 0 && $coupon_code) {
            $html .= "<p class='discount'><span>Discount (" . htmlspecialchars($coupon_code) . ")</span><span>-Rs. " . number_format($order['discount_amount'], 2) . "</span></p>";
        }
        $html .= "
                            <p><span>Shipping</span><span class='shipping'>FREE</span></p>
                            <p class='final-total'><span>Total Paid</span><span>Rs. " . number_format($order['total_amount'], 2) . "</span></p>
                        </div>

                        <h3 class='section-title'>Shipping & Payment</h3>
                        <div class='info-box'>
                            <p><strong>Payment ID:</strong> " . htmlspecialchars($payment['payment_id']) . "</p>
                            <p><strong>Status:</strong> " . htmlspecialchars(ucfirst($payment['status'])) . "</p>
                            <p><strong>Payment Date:</strong> " . date('F j, Y', strtotime($payment['payment_date'])) . "</p>
                            <br>
                            <p><strong>Shipping To:</strong></p>
                            <p>" . htmlspecialchars($order['add1']) . "</p>";
        if ($order['add2']) {
            $html .= "<p>" . htmlspecialchars($order['add2']) . "</p>";
        }
        $html .= "
                            <p>" . htmlspecialchars($order['area']) . ", " . htmlspecialchars($order['pincode']) . "</p>
                            <br>
                            <p><strong>Estimated Delivery:</strong> " . date('F j, Y', strtotime($order['order_date'] . ' +7 days')) . "</p>
                        </div>

                        <div class='cta'>
                            <a href='" . rtrim($baseURL, '/') . "/profile.php?page=orders'>View Order Status</a>
                        </div>
                    </div>
                    <div class='footer'>
                        <p>© " . date('Y') . " GadgetGo. All rights reserved.</p>
                        <p><a href='mailto:support@gadgetgo.com'>support@gadgetgo.com</a> | <a href='" . rtrim($baseURL, '/') . "/privacy.php'>Privacy Policy</a> | <a href='" . rtrim($baseURL, '/') . "/terms.php'>Terms</a></p>
                    </div>
                </div>
            </div>
        </body>
        </html>";

        $mail->Body = $html;
        $mail->send();
    } catch (Exception $e) {
        if ($is_dev_mode) logError("Failed to send order confirmation email to {$user['email']} for order_id: $order_id. Error: {$mail->ErrorInfo}");
    }

    echo json_encode(['success' => true, 'order_id' => $order_id]);
} catch (Exception $e) {
    $conn->rollback();
    if ($is_dev_mode) logError("Payment processing error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Payment processing failed: ' . ($is_dev_mode ? $e->getMessage() : 'Please try again.')]);
}

$conn->close();
?>