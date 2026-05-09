<?php
session_start();

// Database connection parameters
// Replace with your actual config file if available, otherwise ensure these are correct.
/*
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "go";

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
*/

// Include the new database connection file
include 'db.php';
// The $conn (mysqli) variable is now available from db.php

// Enable debug mode for development (set to false in production)
$is_dev_mode = false;

// Utility function to send JSON responses for AJAX calls
function json_response($data) {
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    // If it's an AJAX request, send a JSON error. Otherwise, redirect.
    if (isset($_POST['ajax'])) {
        json_response(['success' => false, 'message' => 'User not logged in.']);
    } else {
        header("Location: login1.php");
        exit();
    }
}

// --- Handle AJAX requests for quantity and coupon updates ---

// Handle remove item request (now supports AJAX)
if (isset($_POST['remove_item'])) {
    $cart_item_key = filter_input(INPUT_POST, 'cart_item_key', FILTER_SANITIZE_STRING);
    if ($cart_item_key && isset($_SESSION['cart'][$cart_item_key])) {
        unset($_SESSION['cart'][$cart_item_key]);
        // Also unset applied coupon if the cart becomes empty or its validity changes
        unset($_SESSION['applied_coupon']);
        if (isset($_POST['ajax'])) {
            json_response(['success' => true, 'message' => 'Item removed successfully.']);
        } else {
            header("Location: checkout.php");
            exit();
        }
    }
    if (isset($_POST['ajax'])) {
        json_response(['success' => false, 'message' => 'Failed to remove item.']);
    }
}

// Handle incrementing quantity (now supports AJAX)
if (isset($_POST['increment_quantity']) || isset($_POST['decrement_quantity'])) {
    $cart_item_key = filter_input(INPUT_POST, 'cart_item_key', FILTER_SANITIZE_STRING);
    $action_type = isset($_POST['increment_quantity']) ? 'increment' : 'decrement';

    if ($cart_item_key && isset($_SESSION['cart'][$cart_item_key]) && isset($_SESSION['cart'][$cart_item_key]['config']) && isset($_SESSION['cart'][$cart_item_key]['quantity'])) {
        $device_id = $_SESSION['cart'][$cart_item_key]['device_id'];
        $config = $_SESSION['cart'][$cart_item_key]['config'];
        $current_quantity = (int)$_SESSION['cart'][$cart_item_key]['quantity'];

        $sql = "SELECT quantity AS stock, price FROM device_info WHERE device_id = ? AND color = ? AND ram = ? AND storage = ?";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            if ($is_dev_mode) {
                log_error("SQL prepare failed for stock check: " . $conn->error);
            }
            if (isset($_POST['ajax'])) json_response(['success' => false, 'message' => 'Database error.']);
            else { header("Location: checkout.php"); exit(); }
        }
        $stmt->bind_param("isss", $device_id, $config['color'], $config['ram'], $config['storage']); // Corrected data types to "isss"
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $stock = (int)$row['stock'];
            $price_per_unit = (float)$row['price'];

            $new_quantity = $current_quantity;
            if ($action_type === 'increment' && $current_quantity < $stock) {
                $new_quantity = $current_quantity + 1;
            } elseif ($action_type === 'decrement' && $current_quantity > 1) {
                $new_quantity = $current_quantity - 1;
            }

            if ($new_quantity !== $current_quantity) {
                $_SESSION['cart'][$cart_item_key]['quantity'] = $new_quantity;
                $_SESSION['cart'][$cart_item_key]['price'] = $price_per_unit; // Update price in session
                if (isset($_POST['ajax'])) {
                    json_response([
                        'success' => true,
                        'message' => 'Quantity updated.',
                        'quantity' => $new_quantity,
                        'price_per_unit' => $price_per_unit,
                        'new_total_item_price' => $new_quantity * $price_per_unit,
                        'stock' => $stock
                    ]);
                }
            } else {
                 // Quantity didn't change (e.g., tried to increment past stock or decrement below 1)
                if (isset($_POST['ajax'])) {
                    json_response([
                        'success' => false,
                        'message' => 'Quantity not changed. Check stock or min quantity.',
                        'quantity' => $current_quantity,
                        'stock' => $stock
                    ]);
                }
            }
        } else {
            if (isset($_POST['ajax'])) json_response(['success' => false, 'message' => 'Device info not found.']);
        }
        $stmt->close();
    } else {
        if (isset($_POST['ajax'])) json_response(['success' => false, 'message' => 'Invalid request data.']);
    }
    // If not AJAX, redirect back
    if (!isset($_POST['ajax'])) {
        header("Location: checkout.php");
        exit();
    }
}

// Handle coupon application
if (isset($_POST['apply_coupon'])) {
    $coupon_code = trim(filter_input(INPUT_POST, 'coupon_code', FILTER_SANITIZE_STRING));
    $response = ['success' => false, 'message' => 'Invalid coupon code.'];

    // Calculate current subtotal for validation
    $current_subtotal_for_coupon_check = 0;
    if (!empty($_SESSION['cart'])) {
        foreach ($_SESSION['cart'] as $item) {
            $current_subtotal_for_coupon_check += ($item['price'] ?? 0) * $item['quantity'];
        }
    }

    if ($coupon_code) {
        $sql = "SELECT * FROM discounts_and_coupons WHERE coupon_code = ? AND status = 'active' AND valid_from <= NOW() AND valid_until >= NOW() AND (uses_count < max_uses OR max_uses = 0)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $coupon_code);
        $stmt->execute();
        $coupon_result = $stmt->get_result();

        if ($coupon_result->num_rows > 0) {
            $coupon = $coupon_result->fetch_assoc();
            $is_valid = true;
            $error_message = '';

            if ($coupon['min_order_amount'] > 0 && $current_subtotal_for_coupon_check < $coupon['min_order_amount']) {
                $is_valid = false;
                $error_message = 'Minimum order amount of Rs.' . number_format($coupon['min_order_amount'], 2) . ' is required.';
            }

            // You can add more specific coupon validations here (e.g., specific products/categories)

            if ($is_valid) {
                $_SESSION['applied_coupon'] = [
                    'code' => $coupon['coupon_code'],
                    'discount_type' => $coupon['discount_type'],
                    'discount_value' => (float)$coupon['discount_value'],
                    'min_order_amount' => (float)$coupon['min_order_amount']
                ];
                $response = ['success' => true, 'message' => 'Coupon applied!', 'coupon' => $_SESSION['applied_coupon']];
            } else {
                unset($_SESSION['applied_coupon']);
                $response['message'] = $error_message ?: 'Coupon is invalid or cannot be applied to your current cart items.';
            }
        } else {
            unset($_SESSION['applied_coupon']);
            $response['message'] = 'Coupon is invalid, expired, or has reached its usage limit.';
        }
        $stmt->close();
    }
    json_response($response);
}

// Handle coupon removal
if (isset($_POST['remove_coupon'])) {
    unset($_SESSION['applied_coupon']);
    json_response(['success' => true, 'message' => 'Coupon removed.']);
}

// --- DATA FETCHING FOR PAGE LOAD (initial render or full refresh) ---
$devices = [];
$subtotal = 0; // Renamed from total_price for clarity (this is the sum before discount)
$out_of_stock_items = [];
if (isset($_SESSION['cart']) && is_array($_SESSION['cart']) && count($_SESSION['cart']) > 0) {
    foreach ($_SESSION['cart'] as $cart_item_key => $item) {
        if (!is_array($item) || !isset($item['device_id']) || !isset($item['config']) || !isset($item['quantity'])) {
            if ($is_dev_mode) {
                log_error("Invalid cart item detected in checkout: " . print_r($item, true));
            }
            continue;
        }

        $device_id = $item['device_id'];
        $config = $item['config'];
        $quantity = (int)$item['quantity']; // Ensure quantity is int

        if (!isset($config['color']) || !isset($config['ram']) || !isset($config['storage'])) {
            if ($is_dev_mode) {
                log_error("Invalid config in cart item: " . print_r($config, true));
            }
            continue;
        }

        // Query to fetch cart item details with variant-specific image
        $sql = "
            SELECT
                d.device_id,
                d.model_name,
                d.brand,
                di.price,
                di.quantity AS stock,
                di.device_info_id,
                i.image_data
            FROM device d
            INNER JOIN device_info di
                ON d.device_id = di.device_id
                AND di.color = ?
                AND di.ram = ?
                AND di.storage = ?
            LEFT JOIN images i
                ON d.device_id = i.device_id
                AND i.color = di.color
            WHERE d.device_id = ?
            LIMIT 1
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            if ($is_dev_mode) {
                log_error("SQL prepare failed: " . $conn->error);
            }
            continue;
        }
        $stmt->bind_param("sssi", $config['color'], $config['ram'], $config['storage'], $device_id); // Corrected data types to "sssi"
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $row['cart_item_key'] = $cart_item_key;
            $row['quantity'] = $quantity;
            $row['config'] = $config;
            $row['item_unit_price'] = (float)$row['price'] ?? 0; // Store unit price
            $row['total_item_price'] = $quantity * $row['item_unit_price']; // Total for this item
            $row['price'] = $row['item_unit_price']; // Keep 'price' for older compatibility

            // Validate image_data
            if (!empty($row['image_data'])) {
                $base64 = base64_encode($row['image_data']);
                if ($base64 === false) {
                    if ($is_dev_mode) {
                        log_error("Failed to encode image_data for device_id: $device_id, color: {$config['color']}");
                    }
                    $row['image_data'] = null;
                } else {
                    $row['image_data'] = $base64;
                }
            } else {
                if ($is_dev_mode) {
                    log_error("No valid image_data for device_id: $device_id, color: {$config['color']}, ram: {$config['ram']}, storage: {$config['storage']}");
                }
                $row['image_data'] = null;
            }
            $subtotal += $row['total_item_price']; // Sum up for subtotal
            $_SESSION['cart'][$cart_item_key]['price'] = $row['item_unit_price']; // Ensure session price is accurate
            $devices[] = $row;
            // Check stock based on the fetched quantity, not cart quantity for initial stock warning
            if ($row['stock'] == 0) {
                $out_of_stock_items[] = htmlspecialchars($row['brand'] . ' ' . $row['model_name'] . ' (' . $config['color'] . ', ' . $config['ram'] . ', ' . $config['storage'] . ')'); // Adjusted labels
            } elseif ($quantity > $row['stock']) {
                // If cart quantity exceeds actual stock, mark as out of stock warning
                $out_of_stock_items[] = htmlspecialchars($row['brand'] . ' ' . $row['model_name'] . ' (Requested: ' . $quantity . ', Available: ' . $row['stock'] . ')');
            }
        } else {
            if ($is_dev_mode) {
                log_error("No database record found for cart item: device_id=$device_id, color={$config['color']}, ram={$config['ram']}, storage={$config['storage']}");
            }
             // Optionally remove invalid item from cart session here if it consistently fails to load
        }
        $stmt->close();
    }
}

// --- Calculate final total after potential discount ---
$discount_amount = 0;
$final_total = $subtotal;
$applied_coupon = $_SESSION['applied_coupon'] ?? null;

// Validate applied coupon against current subtotal
if ($applied_coupon) {
    if ($subtotal >= $applied_coupon['min_order_amount']) {
        if ($applied_coupon['discount_type'] === 'percentage') {
            $discount_amount = ($subtotal * $applied_coupon['discount_value']) / 100;
        } else { // Fixed amount discount
            $discount_amount = min($applied_coupon['discount_value'], $subtotal); // Ensure discount doesn't exceed subtotal
        }
        $final_total = $subtotal - $discount_amount;
    } else {
        // Coupon is no longer valid due to minimum order amount
        unset($_SESSION['applied_coupon']);
        $applied_coupon = null;
        // You might want to add a message to the user here that the coupon was removed
        // For simplicity, we'll let JS handle real-time updates after a refresh
    }
}


// Fetch addresses
$addresses = [];
if (isset($_SESSION['user_id'])) {
    $u_id = $_SESSION['user_id'];
    $sql = "SELECT add_id, add1, add2, area, pincode FROM address WHERE user_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $u_id);
    $stmt->execute();
    $address_result = $stmt->get_result();

    while ($row = $address_result->fetch_assoc()) {
        $addresses[] = $row;
    }
    $stmt->close();
}

$conn->close();

// Estimated delivery
$estimated_delivery = date('F j, Y', strtotime('+7 days'));

// Fallback image
$imageUrl = "https://placehold.co/100x100/A0A0A0/FFFFFF?text=No+Image";
$user_name = isset($_SESSION['u_name']) ? $_SESSION['u_name'] : "Guest";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout - GadgetGo</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f3f4f6; color: #1f2937; }
        .container { max-width: 1280px; margin: 0 auto; padding: 0 1.5rem; }
        .card {
            background-color: #ffffff;
            border-radius: 1rem;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            padding: 1.5rem;
        }
        .section-title {
            font-size: 1.875rem;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 1.5rem;
            border-bottom: 2px solid #e5e7eb;
            padding-bottom: 0.75rem;
        }

        /* Cart Item Styles (Harmonized with cart.php) */
        .cart-item {
            border-bottom: 1px solid #e5e7eb;
        }
        .cart-item:last-child { border-bottom: none; }
        .cart-item:hover { background-color: #f9fafb; }

        .item-image {
            object-fit: contain;
            border: 1px solid #d1d5db;
            border-radius: 0.75rem;
            background-color: #f9fafb;
            flex-shrink: 0;
        }
        
        /* Quantity Controls (from cart.php) */
        .quantity-controls {
            display: flex;
            align-items: center;
            border: 1px solid #d1d5db;
            border-radius: 0.75rem;
            overflow: hidden;
            background-color: #ffffff;
        }
       
        .quantity-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background-color 0.2s ease, transform 0.1s ease;
            cursor: pointer;
            border: none;
            outline: none;
        }

        .quantity-btn:hover:not(:disabled) { background-color: #f3f4f6; } /* Tailwind hover:bg-gray-100 */
        .quantity-btn:disabled { background-color: transparent; cursor: not-allowed; opacity: 0.5; } /* Tailwind disabled:opacity-50 */

        .quantity-input {
            text-align: center;
            border: none;
            font-size: 1rem;
            color: #1f2937;
            background-color: transparent;
            outline: none;
            -moz-appearance: textfield;
            border-left: 1px solid #d1d5db;
            border-right: 1px solid #d1d5db;
        }
        .quantity-input::-webkit-outer-spin-button,
        .quantity-input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }

        .remove-btn {
            transition: all 0.2s ease;
            font-weight: 600;
            border: none;
            outline: none;
        }

        .stock-status { font-size: 0.875rem; font-weight: 500; margin-top: 0.5rem; }
        .stock-status.out-of-stock { color: #ef4444; }
        .stock-status.in-stock { color: #10b981; }

        .error-message {
            background-color: #fef2f2;
            color: #b91c1c;
            padding: 1rem;
            border-radius: 0.75rem;
            margin-bottom: 1.5rem;
            font-size: 0.875rem;
            font-weight: 500;
            border: 1px solid #ef4444;
        }

        .debug-message {
            background-color: #fffbeb;
            color: #d97706;
            padding: 1rem;
            border-radius: 0.75rem;
            margin-bottom: 1.5rem;
            font-size: 0.75rem;
            border: 1px solid #f59e0b;
        }

        /* Address Option Styles */
        .address-option {
            display: flex;
            align-items: flex-start;
            padding: 1.25rem;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            margin-bottom: 1rem;
            transition: all 0.2s ease;
            cursor: pointer;
            background-color: #ffffff;
            position: relative;
        }
        .address-option:hover, .address-option.selected {
            border-color: #2563eb;
            background-color: #eff6ff;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.2);
        }
        .address-option input[type="radio"] { position: absolute; opacity: 0; width: 0; height: 0; }
        .custom-radio {
            width: 20px; height: 20px;
            border: 2px solid #9ca3af;
            border-radius: 50%;
            display: inline-block;
            position: relative;
            margin-right: 0.75rem;
            flex-shrink: 0;
            transition: all 0.2s ease;
        }
        .address-option input[type="radio"]:checked + .custom-radio { border-color: #2563eb; background-color: #2563eb; }
        .address-option input[type="radio"]:checked + .custom-radio::after {
            content: '';
            width: 10px; height: 10px;
            background: white;
            border-radius: 50%;
            position: absolute;
            top: 50%; left: 50%;
            transform: translate(-50%, -50%);
        }

        /* Buttons */
        .proceed-btn, .shop-now-btn {
            background: linear-gradient(to right, #2563eb, #3b82f6);
            color: white;
            width: 100%;
            padding: 1rem;
            border-radius: 0.75rem;
            font-weight: 600;
            font-size: 1.125rem;
            transition: all 0.3s ease;
            text-align: center;
            display: block;
            border: none;
            outline: none;
            box-shadow: 0 4px 10px rgba(37, 99, 235, 0.3);
        }
        .proceed-btn:hover:not(:disabled), .shop-now-btn:hover {
            background: linear-gradient(to right, #1d4ed8, #2563eb);
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(37, 99, 235, 0.4);
        }
        .proceed-btn:disabled {
            background-color: #9ca3af;
            background: #9ca3af; /* Removed gradient for disabled state */
            cursor: not-allowed;
            opacity: 0.7;
            box-shadow: none;
            transform: none;
        }
        .add-address-btn {
            background-color: transparent;
            color: #2563eb;
            width: 100%;
            padding: 1rem;
            border: 2px solid #2563eb;
            border-radius: 0.75rem;
            font-weight: 600;
            font-size: 1rem;
            transition: all 0.3s ease;
            text-align: center;
            display: block;
        }
        .add-address-btn:hover {
            background-color: #2563eb;
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(37, 99, 235, 0.2);
        }

        /* Empty Cart View (from cart.php) */
        .empty-cart-container {
            max-width: 600px;
            margin: 5rem auto;
            text-align: center;
            padding: 3rem;
        }
        .empty-cart-image { width: 250px; height: auto; margin-bottom: 2rem; opacity: 0.8; }

        /* Order Summary Styling (from cart.php) */
        .right-column { display: flex; flex-direction: column; gap: 2rem; }

        /* Modal Styles */
        .modal-overlay {
            position: fixed; top: 0; left: 0;
            width: 100%; height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            display: flex; justify-content: center; align-items: center;
            z-index: 1000;
            opacity: 0; visibility: hidden;
            transition: opacity 0.3s ease, visibility 0.3s ease;
        }
        .modal-overlay.show { opacity: 1; visibility: visible; }
        .modal-content {
            background-color: white;
            padding: 2rem;
            border-radius: 1rem;
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.2);
            text-align: center;
            max-width: 400px;
            width: 90%;
            transform: translateY(-20px);
            transition: transform 0.3s ease;
        }
        .modal-overlay.show .modal-content { transform: translateY(0); }
        .modal-content h4 { font-size: 1.5rem; font-weight: 700; margin-bottom: 1rem; color: #1f2937; }
        .modal-content p { font-size: 1rem; color: #4b5563; margin-bottom: 1.5rem; }
        .modal-content button {
            background-color: #2563eb; color: white;
            padding: 0.75rem 1.5rem; border-radius: 0.5rem;
            font-weight: 600; transition: background-color 0.2s ease;
            border: none; cursor: pointer;
        }
        .modal-content button:hover { background-color: #1d4ed8; }

        /* --- Progress Bar Styles (from cart.php) --- */
        .progress-line {
            height: 4px;
            width: 100%;
            background-color: #e5e7eb;
            position: absolute;
            top: 50%;
            left: 0;
            transform: translateY(-50%);
            z-index: 1;
        }
        .progress-fill {
            height: 100%;
            background-color: #3b82f6; /* Blue */
            width: 0%; /* Will be set by JS */
            transition: width 0.5s ease-in-out;
        }
        .step-icon {
            z-index: 2;
            position: relative;
        }
        /* --- END Progress Bar Styles --- */

        /* Animation for cart item removal (from cart.php) */
        .cart-item-exit { 
            opacity: 0; 
            transform: translateX(50px); 
            transition: all 0.3s ease; 
        }

        /* Toast Notification Styles (Copied from cart.php) */
        .toast {
            position: fixed; top: 20px; right: 20px;
            padding: 1rem 1.5rem; border-radius: 0.5rem;
            color: white;
            opacity: 0; transform: translateY(-20px);
            transition: opacity 0.3s ease, transform 0.3s ease;
            z-index: 9999;
        }
        .toast.show { opacity: 1; transform: translateY(0); }
        .toast.success { background-color: #16a34a; }
        .toast.error { background-color: #dc2626; }


        /* Responsive Grid for Checkout Sections */
        @media (max-width: 1023px) {
            .checkout-grid {
                grid-template-columns: 1fr; /* Stack columns on smaller screens */
            }
            .lg\:col-span-2 { grid-column: auto; } 
            .lg\:col-span-1 { grid-column: auto; }
            .right-column {
                order: -1; /* Move order summary to top on small screens */
            }
        }
    </style>
</head>
<body>
    <?php if ($is_dev_mode && !empty($devices) && array_reduce($devices, fn($carry, $device) => $carry || empty($device['image_data']), false)): ?>
        <div class="container debug-message mt-8">
            <i class="fas fa-bug mr-2"></i>Debug: Some cart items are missing variant images. Check the 'images' table for valid image_data with matching device_id and color.
        </div>
    <?php endif; ?>

    <?php include 'header.php'; ?>

    <main class="container py-12">
        <div class="max-w-3xl mx-auto mb-12">
            <div class="relative">
                <div class="progress-line">
                    <div id="progress-fill" class="progress-fill" style="width: 0%;"></div>
                </div>
                <div class="flex justify-between items-center">
                    <div class="step text-center z-10">
                        <div class="step-icon w-12 h-12 rounded-full bg-blue-600 text-white flex items-center justify-center border-4 border-white shadow-lg">
                            <i class="fas fa-shopping-cart text-xl"></i>
                        </div>
                        <span class="mt-2 block text-sm font-semibold text-blue-600">Shopping Cart</span>
                    </div>
                    <div class="step text-center z-10">
                        <div class="step-icon w-12 h-12 rounded-full bg-blue-600 text-white flex items-center justify-center border-4 border-white shadow-lg">
                            <i class="fas fa-truck text-xl"></i>
                        </div>
                        <span class="mt-2 block text-sm font-semibold text-blue-600">Shipping</span>
                    </div>
                    <div class="step text-center z-10">
                        <div class="step-icon w-12 h-12 rounded-full bg-gray-300 text-gray-600 flex items-center justify-center border-4 border-white shadow">
                            <i class="fas fa-credit-card text-xl"></i>
                        </div>
                        <span class="mt-2 block text-sm font-medium text-gray-500">Payment</span>
                    </div>
                </div>
            </div>
        </div>
        <?php if (empty($devices)): ?>
            <div class="card empty-cart-container">
                <img src="https://cdni.iconscout.com/illustration/premium/thumb/empty-cart-7235766-5888849.png" alt="Empty Cart" class="empty-cart-image mx-auto w-64 h-auto">
                <h3 class="text-3xl font-bold mb-4 text-gray-800">Your Cart is Empty</h3>
                <p class="text-lg text-gray-600 mb-8">Looks like you haven't added anything to your cart yet. Start shopping to find amazing gadgets!</p>
                <a href="index.php" class="shop-now-btn inline-flex items-center justify-center px-6 py-3">
                    <i class="fas fa-shopping-bag mr-2"></i>Shop Now
                </a>
            </div>
        <?php else: ?>
            <section class="checkout-grid grid grid-cols-1 lg:grid-cols-3 gap-8">
                <div class="lg:col-span-2">
                    <div class="card mb-8">
                        <h3 class="section-title">Delivery Address</h3>
                        <?php if (!empty($addresses)): ?>
                            <form action="payment.php" method="POST" id="address-form" class="space-y-4">
                                <?php if ($subtotal <= 0): ?>
                                    <div class="error-message">
                                        <i class="fas fa-exclamation-circle mr-2"></i>Invalid cart total. Please check your cart items.
                                    </div>
                                <?php endif; ?>
                                <?php foreach ($addresses as $index => $address): ?>
                                    <label class="address-option flex items-start" for="address_<?php echo htmlspecialchars($address['add_id']); ?>">
                                        <input type="radio"
                                               name="selected_address"
                                               value="<?php echo htmlspecialchars($address['add_id']); ?>"
                                               id="address_<?php echo htmlspecialchars($address['add_id']); ?>"
                                               <?php echo $index === 0 ? 'checked' : ''; ?>
                                               required
                                               class="hidden"> <span class="custom-radio mt-1"></span> <div class="text-sm leading-6 flex-1">
                                            <span class="block font-semibold text-gray-800"><?php echo htmlspecialchars($address['add1']); ?></span>
                                            <?php if ($address['add2']): ?>
                                                <span class="block text-gray-600"><?php echo htmlspecialchars($address['add2']); ?></span>
                                            <?php endif; ?>
                                            <span class="block text-gray-600"><?php echo htmlspecialchars($address['area']); ?>, <?php echo htmlspecialchars($address['pincode']); ?></span>
                                        </div>
                                    </label>
                                <?php endforeach; ?>
                                <button type="submit"
                                        name="proceed_to_payment"
                                        id="proceed-button"
                                        class="proceed-btn mt-6"
                                        <?php echo $final_total <= 0 || !empty($out_of_stock_items) || empty($addresses) ? 'disabled' : ''; ?>
                                        aria-label="Proceed to payment">
                                    Proceed to Payment <i class="fas fa-arrow-right ml-2"></i>
                                </button>
                            </form>
                        <?php else: ?>
                            <div class="error-message">
                                <i class="fas fa-exclamation-circle mr-2"></i>No addresses found. Please add an address to continue.
                            </div>
                            <a href="address.php" class="add-address-btn" aria-label="Add new address">
                                <i class="fas fa-plus-circle mr-2"></i>Add Address
                            </a>
                        <?php endif; ?>
                        <?php if (!empty($addresses)): ?>
                            <a href="address.php" class="add-address-btn mt-4" aria-label="Add new address">
                                <i class="fas fa-map-marker-alt mr-2"></i>Manage Addresses
                            </a>
                        <?php endif; ?>
                    </div>

                    <div class="card bg-white rounded-lg shadow-lg">
                        <h3 class="section-title">Review Your Cart (<?php echo count($devices); ?> Item<?php echo count($devices) > 1 ? 's' : ''; ?>)</h3>
                        <div id="cart-items-container" class="divide-y divide-gray-200">
                            
                            <?php foreach ($devices as $device): ?>
                                <div class="cart-item p-4 sm:p-6 flex flex-col md:flex-row md:items-center md:justify-between" 
                                     data-cart-item-key="<?php echo htmlspecialchars($device['cart_item_key']); ?>" 
                                     data-price="<?php echo htmlspecialchars($device['item_unit_price']); ?>" 
                                     data-stock="<?php echo htmlspecialchars($device['stock']); ?>">
                                    
                                    <div class="flex items-center w-full md:w-auto">
                                        <img src="<?php echo !empty($device['image_data']) ? 'data:image/jpeg;base64,' . htmlspecialchars($device['image_data']) : htmlspecialchars($imageUrl); ?>" 
                                             alt="<?php echo htmlspecialchars($device['model_name']); ?>" 
                                             class="w-24 h-24 item-image"> <!-- Corrected class -->
                                        
                                        <div class="ml-4 flex-grow">
                                            <h3 class="text-lg font-semibold text-gray-800"><?php echo htmlspecialchars($device['brand'] . ' ' . $device['model_name']); ?></h3>
                                            <p class="text-sm text-gray-600">
                                                <?php echo htmlspecialchars($device['config']['color']); ?> / 
                                                <?php echo htmlspecialchars($device['config']['ram']); ?> / <!-- Corrected label -->
                                                <?php echo htmlspecialchars($device['config']['storage']); ?> <!-- Corrected label -->
                                            </p>
                                            <p class="stock-status text-sm <?php echo $device['stock'] >= $device['quantity'] ? 'in-stock' : 'out-of-stock'; ?>">
                                                <?php echo $device['stock'] == 0 ? 'Out of Stock' : ($device['quantity'] > $device['stock'] ? 'Low Stock - Only ' . $device['stock'] . ' available' : 'In Stock'); ?>
                                            </p>
                                            <button type="button" class="remove-btn md:hidden text-red-500 hover:text-red-700 text-sm font-medium mt-1"
                                                    data-cart-item-key="<?php echo htmlspecialchars($device['cart_item_key']); ?>">
                                                <i class="fas fa-trash-alt mr-1"></i>Remove
                                            </button>
                                        </div>
                                    </div>

                                    <div class="flex items-center justify-between mt-4 md:mt-0 md:space-x-8">
                                        <?php if ($device['stock'] == 0): ?>
                                            <p class="stock-status out-of-stock text-lg font-bold">Out of Stock</p>
                                            <button type="button" class="remove-btn bg-red-500 text-white px-3 py-2 rounded-lg text-sm font-medium"
                                                    data-cart-item-key="<?php echo htmlspecialchars($device['cart_item_key']); ?>">
                                                <i class="fas fa-trash-alt mr-1"></i>Remove
                                            </button>
                                        <?php else: ?>
                                            <div class="quantity-controls flex items-center border border-gray-300 rounded-lg overflow-hidden">
                                                <button type="button" class="quantity-btn decrement-btn w-10 h-10 flex items-center justify-center text-gray-600 hover:bg-gray-100 disabled:opacity-50 disabled:cursor-not-allowed" 
                                                        data-cart-item-key="<?php echo htmlspecialchars($device['cart_item_key']); ?>"
                                                        <?php echo $device['quantity'] <= 1 ? 'disabled' : ''; ?>
                                                        aria-label="Decrease quantity">
                                                    <i class="fas fa-minus text-sm"></i>
                                                </button>
                                                <input type="text" class="quantity-input w-12 h-10 text-center text-gray-900 font-semibold focus:outline-none" 
                                                       value="<?php echo htmlspecialchars($device['quantity']); ?>" 
                                                       readonly 
                                                       aria-label="Quantity">
                                                <button type="button" class="quantity-btn increment-btn w-10 h-10 flex items-center justify-center text-gray-600 hover:bg-gray-100 disabled:opacity-50 disabled:cursor-not-allowed" 
                                                        data-cart-item-key="<?php echo htmlspecialchars($device['cart_item_key']); ?>"
                                                        <?php echo $device['quantity'] >= $device['stock'] ? 'disabled' : ''; ?>
                                                        aria-label="Increase quantity">
                                                    <i class="fas fa-plus text-sm"></i>
                                                </button>
                                            </div>
                                            
                                            <div class="text-right w-24">
                                                <p class="text-lg font-semibold text-gray-800">Rs. <span class="item-total-price"><?php echo number_format($device['total_item_price'], 2); ?></span></p>
                                            </div>
                                            
                                            <div class="text-right w-10 hidden md:block">
                                                <button type="button" class="remove-btn text-gray-400 hover:text-red-600 transition-colors duration-200"
                                                        data-cart-item-key="<?php echo htmlspecialchars($device['cart_item_key']); ?>">
                                                    <i class="fas fa-trash-alt text-lg"></i>
                                                </button>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            </div>
                        <?php if (!empty($out_of_stock_items)): ?>
                            <div class="error-message mt-6" id="out-of-stock-message">
                                <i class="fas fa-exclamation-triangle mr-2"></i>Please remove the following out-of-stock items to proceed: <span class="font-bold"><?php echo implode(', ', $out_of_stock_items); ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="lg:col-span-1 right-column lg:sticky lg:top-24">
                    <div class="card bg-white rounded-lg shadow-lg" id="order-summary" data-coupon='<?php echo htmlspecialchars(json_encode($applied_coupon)); ?>'> <!-- Ensure data is properly encoded -->
                        <h2 class="text-2xl font-bold text-gray-800 px-6 py-4 border-b border-gray-200 -mx-6 -mt-6 mb-6 rounded-t-lg">Order Summary</h2>
                        
                        <div class="space-y-3">
                            <div class="flex justify-between text-gray-600">
                                <span>Subtotal (<?php echo count($devices); ?> Item<?php echo count($devices) > 1 ? 's' : ''; ?>)</span>
                                <span class="font-medium text-gray-800">Rs. <span id="summary-subtotal"><?php echo number_format($subtotal, 2); ?></span></span>
                            </div>
                            <div class="flex justify-between text-gray-600">
                                <span>Shipping</span>
                                <span class="font-medium text-green-600">Free</span>
                            </div>
                            <div id="discount-row" class="flex justify-between text-green-600 font-medium <?php echo $discount_amount > 0 ? '' : 'hidden'; ?>">
                                <span>Discount (<span id="coupon-code-display"><?php echo htmlspecialchars($applied_coupon['code'] ?? ''); ?></span>)</span>
                                <span>-Rs. <span id="summary-discount"><?php echo number_format($discount_amount, 2); ?></span></span>
                            </div>
                        </div>
                        
                        <div class="pt-6 border-t border-gray-200 mt-6">
                            <form id="coupon-form">
                                <label for="coupon-input" class="block text-sm font-medium text-gray-700 mb-2">Have a coupon?</label>
                                <div class="flex space-x-2">
                                    <input id="coupon-input" type="text" name="coupon_code" class="coupon-input flex-grow block w-full px-4 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" value="<?php echo htmlspecialchars($applied_coupon['code'] ?? ''); ?>" placeholder="Enter coupon code">
                                    <button id="coupon-apply-btn" type="submit" class="px-5 py-2 bg-gray-800 text-white font-semibold rounded-lg shadow-sm hover:bg-gray-900 transition-colors duration-200">Apply</button>
                                </div>
                            </form>
                            <button id="coupon-remove-btn" type="button" class="text-sm text-red-600 hover:text-red-800 font-medium mt-2 w-full text-left <?php echo $applied_coupon ? '' : 'hidden'; ?>">
                                <i class="fas fa-times-circle mr-1"></i>Remove coupon
                            </button>
                            <p id="coupon-message" class="text-sm mt-3"></p>
                        </div>

                        <div class="border-t border-gray-200 pt-4 mt-6">
                            <div class="flex justify-between items-baseline text-xl font-bold text-gray-900">
                                <span>Total</span>
                                <span>Rs. <span id="summary-total"><?php echo number_format($final_total, 2); ?></span></span>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        <?php endif; ?>
    </main>

    <?php include 'footer.php'; ?>

    <div id="message-modal-overlay" class="modal-overlay">
        <div class="modal-content">
            <h4 id="modal-title"></h4>
            <p id="modal-message"></p>
            <button id="modal-close-btn" class="modal-confirm-btn">OK</button>
        </div>
    </div>

    <div id="toast" class="toast"></div>

    <script>
        // Function to show custom modal
        function showCustomModal(title, message, onConfirm = null) {
            const modalOverlay = document.getElementById('message-modal-overlay');
            const modalConfirmBtn = modalOverlay.querySelector('.modal-confirm-btn');
            document.getElementById('modal-title').textContent = title;
            document.getElementById('modal-message').textContent = message;
            
            // Clone and replace the button to remove old event listeners
            const newConfirmBtn = modalConfirmBtn.cloneNode(true);
            modalConfirmBtn.parentNode.replaceChild(newConfirmBtn, modalConfirmBtn);

            if (onConfirm) {
                newConfirmBtn.textContent = 'Confirm';
                newConfirmBtn.onclick = () => {
                    hideCustomModal();
                    onConfirm();
                };
                // We might want a cancel button here, but for now OK/Confirm handles it
            } else {
                newConfirmBtn.textContent = 'OK';
                newConfirmBtn.onclick = hideCustomModal;
            }
            
            modalOverlay.classList.add('show');
        }

        // Function to hide custom modal
        function hideCustomModal() {
            document.getElementById('message-modal-overlay').classList.remove('show');
        }

        let toastTimeout;
        const showToast = (message, type = 'success') => {
            const toast = document.getElementById('toast');
            toast.textContent = message;
            toast.className = `toast show ${type}`;
            clearTimeout(toastTimeout);
            toastTimeout = setTimeout(() => {
                toast.classList.remove('show');
            }, 3000);
        };

        const formatCurrency = (amount) => parseFloat(amount).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ",");

        // Function to update the order summary dynamically
        const updateSummary = () => {
            let subtotal = 0;
            let hasOutOfStock = false;
            let outOfStockList = [];
            const cartItems = document.querySelectorAll('#cart-items-container .cart-item');

            if (cartItems.length === 0) {
                // If cart is empty, show empty cart view
                const mainContainer = document.querySelector('main.container');
                const progressBar = document.querySelector('.max-w-3xl.mx-auto.mb-12');
                if (progressBar) progressBar.style.display = 'none'; // Hide progress bar

                if (mainContainer) {
                     mainContainer.innerHTML = `
                        <div class="card empty-cart-container">
                            <img src="https://cdni.iconscout.com/illustration/premium/thumb/empty-cart-7235766-5888849.png" alt="Empty Cart" class="empty-cart-image mx-auto w-64 h-auto">
                            <h3 class="text-3xl font-bold mb-4 text-gray-800">Your Cart is Empty</h3>
                            <p class="text-lg text-gray-600 mb-8">Your cart is empty. Please add items to proceed with checkout.</p>
                            <a href="index.php" class="shop-now-btn inline-flex items-center justify-center px-6 py-3">
                                <i class="fas fa-shopping-bag mr-2"></i>Shop Now
                            </a>
                        </div>`;
                }
                return; // Stop execution
            }

            cartItems.forEach(item => {
                const price = parseFloat(item.dataset.price);
                // Find quantity from the readonly input
                const quantityInput = item.querySelector('.quantity-input');
                const quantity = quantityInput ? parseInt(quantityInput.value) : 0;
                const stock = parseInt(item.dataset.stock);

                subtotal += price * quantity;

                // Update individual item total price display
                const itemTotalPrice = item.querySelector('.item-total-price');
                if(itemTotalPrice) {
                    itemTotalPrice.textContent = formatCurrency(price * quantity);
                }

                // Check for out of stock
                if (stock < 1) {
                    hasOutOfStock = true;
                    outOfStockList.push(item.querySelector('h3').textContent + ' (Out of Stock)');
                } else if (quantity > stock) {
                    hasOutOfStock = true;
                     outOfStockList.push(item.querySelector('h3').textContent + ` (Requested: ${quantity}, Available: ${stock})`);
                }
            });

            // Update subtotal display
            document.getElementById('summary-subtotal').textContent = formatCurrency(subtotal);

            // Recalculate discount
            let discountAmount = 0;
            const orderSummaryElement = document.getElementById('order-summary');
            let couponData = null;
            try {
                couponData = orderSummaryElement.dataset.coupon ? JSON.parse(orderSummaryElement.dataset.coupon) : null;
            } catch (e) {
                console.error("Failed to parse coupon data:", orderSummaryElement.dataset.coupon);
                couponData = null;
            }
            
            const couponMessage = document.getElementById('coupon-message');


            if (couponData && subtotal >= couponData.min_order_amount) {
                if (couponData.discount_type === 'percentage') {
                    discountAmount = (subtotal * couponData.discount_value) / 100;
                } else {
                    discountAmount = Math.min(couponData.discount_value, subtotal);
                }
                document.getElementById('discount-row').classList.remove('hidden');
                document.getElementById('summary-discount').textContent = formatCurrency(discountAmount);
                document.getElementById('coupon-code-display').textContent = couponData.code;
            } else {
                document.getElementById('discount-row').classList.add('hidden');
                document.getElementById('summary-discount').textContent = formatCurrency(0);
                document.getElementById('coupon-code-display').textContent = '';
                // If coupon became invalid due to subtotal, ensure it's removed from JS state
                if (couponData && subtotal < couponData.min_order_amount) {
                     orderSummaryElement.dataset.coupon = 'null';
                     document.getElementById('coupon-input').value = '';
                     document.getElementById('coupon-remove-btn').classList.add('hidden');
                     couponMessage.textContent = 'Coupon removed: minimum order amount not met.';
                     couponMessage.className = 'text-sm mt-3 text-red-500';
                }
            }

            const finalTotal = subtotal - discountAmount;
            document.getElementById('summary-total').textContent = formatCurrency(finalTotal);

            // Update proceed button state
            const proceedButton = document.getElementById('proceed-button');
            const outOfStockMessageElement = document.getElementById('out-of-stock-message');
            const addressesExist = document.querySelectorAll('input[name="selected_address"]').length > 0;

            if (proceedButton) { // Only run if proceed button exists (i.e., not empty cart)
                if (hasOutOfStock || finalTotal <= 0 || !addressesExist) {
                    proceedButton.disabled = true;
                    if (outOfStockMessageElement) {
                        outOfStockMessageElement.classList.remove('hidden');
                        if (outOfStockList.length > 0) {
                            outOfStockMessageElement.innerHTML = `<i class="fas fa-exclamation-triangle mr-2"></i>Please remove/adjust the quantity of the following items to proceed: <span class="font-bold">${outOfStockList.join(', ')}</span>`;
                        }
                    }
                } else {
                    proceedButton.disabled = false;
                    if (outOfStockMessageElement) {
                        outOfStockMessageElement.classList.add('hidden');
                    }
                }
            }
        };


        document.addEventListener('DOMContentLoaded', () => {
            // Animate progress bar
            const progressFill = document.getElementById('progress-fill');
            if (progressFill) {
                setTimeout(() => {
                    progressFill.style.width = '50%'; // Animate to 'Shipping' step
                }, 100); // Slight delay for smooth animation
            }
            
            const addressForm = document.getElementById('address-form');
            const proceedButton = document.getElementById('proceed-button');
            const modalCloseBtn = document.getElementById('modal-close-btn');
            const cartItemsContainer = document.getElementById('cart-items-container');

            if (modalCloseBtn) {
                modalCloseBtn.addEventListener('click', hideCustomModal);
            }
            
            document.getElementById('message-modal-overlay').addEventListener('click', (e) => {
                if (e.target.id === 'message-modal-overlay') {
                    hideCustomModal();
                }
            });

            if (addressForm) {
                // Handle address selection click
                document.querySelectorAll('.address-option').forEach(option => {
                    option.addEventListener('click', (e) => {
                        const radio = option.querySelector('input[type="radio"]');
                        if (radio && e.target !== radio) { // Only change if click is not directly on the radio button
                            radio.checked = true;
                        }
                        // Update selected class visually
                        document.querySelectorAll('.address-option').forEach(opt => {
                            opt.classList.remove('selected');
                        });
                        option.classList.add('selected');
                        updateSummary(); // Re-evaluate proceed button state
                    });
                });

                // Set initial selected address style on load
                const initialCheckedRadio = document.querySelector('input[name="selected_address"]:checked');
                if (initialCheckedRadio) {
                    initialCheckedRadio.closest('.address-option').classList.add('selected');
                }

                addressForm.addEventListener('submit', (e) => {
                    const selectedAddress = document.querySelector('input[name="selected_address"]:checked');
                    if (!selectedAddress) {
                        e.preventDefault();
                        showCustomModal('Selection Required', 'Please select a delivery address to proceed.');
                    }
                });
            }

            // --- Event Listeners for Cart Item Quantity and Removal (using delegation) ---
            if (cartItemsContainer) {
                cartItemsContainer.addEventListener('click', async (e) => {
                    const cartItem = e.target.closest('.cart-item');
                    if (!cartItem) return;

                    const cartItemKey = cartItem.dataset.cartItemKey;
                    const pricePerUnit = parseFloat(cartItem.dataset.price);
                    const stock = parseInt(cartItem.dataset.stock);
                    const quantityInput = cartItem.querySelector('.quantity-input');
                    const decrementBtn = cartItem.querySelector('.decrement-btn');
                    const incrementBtn = cartItem.querySelector('.increment-btn');

                    // Handle quantity buttons
                    if (e.target.closest('.decrement-btn')) {
                        e.preventDefault();
                        let currentQuantity = parseInt(quantityInput.value);
                        if (currentQuantity > 1) {
                            await updateItemQuantity(cartItemKey, 'decrement', quantityInput, pricePerUnit, stock, decrementBtn, incrementBtn);
                        }
                    } 
                    else if (e.target.closest('.increment-btn')) {
                        e.preventDefault();
                        let currentQuantity = parseInt(quantityInput.value);
                        if (currentQuantity < stock) {
                            await updateItemQuantity(cartItemKey, 'increment', quantityInput, pricePerUnit, stock, decrementBtn, incrementBtn);
                        } else {
                             showToast(`Only ${stock} items available in stock.`, 'error');
                        }
                    }
                    // Handle remove button
                    else if (e.target.closest('.remove-btn')) {
                        e.preventDefault();
                        // Use button's data-key, as e.target might be the icon
                        const keyToRemove = e.target.closest('.remove-btn').dataset.cartItemKey || cartItemKey;
                        showCustomModal('Confirm Removal', 'Are you sure you want to remove this item from your cart?', () => {
                            // This onConfirm function will be executed when user clicks 'Confirm'
                            cartItem.classList.add('cart-item-exit'); // Add exit animation class
                            setTimeout(async () => {
                                const formData = new FormData();
                                formData.append('cart_item_key', keyToRemove);
                                formData.append('remove_item', '1');
                                formData.append('ajax', '1'); // Indicate AJAX request

                                const response = await fetch('checkout.php', { method: 'POST', body: formData });
                                const data = await response.json();

                                if (data.success) {
                                    cartItem.remove(); // Remove item from DOM
                                    updateSummary(); // Re-calculate and update summary
                                    showToast(data.message);
                                } else {
                                    showToast(data.message || 'Failed to remove item.', 'error');
                                    cartItem.classList.remove('cart-item-exit'); // Revert animation if failed
                                }
                            }, 300); // Match animation duration
                        });
                    }
                });
            }


            // Helper function to update item quantity via AJAX
            async function updateItemQuantity(key, action, inputElement, price, stock, decBtn, incBtn) {
                const formData = new FormData();
                formData.append('cart_item_key', key);
                if (action === 'increment') {
                    formData.append('increment_quantity', '1');
                } else {
                    formData.append('decrement_quantity', '1');
                }
                formData.append('ajax', '1');

                const response = await fetch('checkout.php', { method: 'POST', body: formData });
                const data = await response.json();

                if (data.success) {
                    inputElement.value = data.quantity;
                    // Update button disabled states based on new quantity and stock
                    if(decBtn) decBtn.disabled = (data.quantity <= 1);
                    if(incBtn) incBtn.disabled = (data.quantity >= data.stock);
                    updateSummary(); // Recalculate summary totals
                } else {
                    showToast(data.message || 'Could not update quantity.', 'error');
                    // Revert input to previous valid quantity if update failed (PHP should return current valid quantity)
                    if (data.quantity) {
                        inputElement.value = data.quantity;
                    }
                }
            }


            // --- Coupon Form Logic ---
            const couponForm = document.getElementById('coupon-form');
            const couponInput = document.getElementById('coupon-input');
            const couponApplyBtn = document.getElementById('coupon-apply-btn');
            const couponRemoveBtn = document.getElementById('coupon-remove-btn');
            const couponMessage = document.getElementById('coupon-message');
            const orderSummaryData = document.getElementById('order-summary');

            // Initial state for coupon remove button based on PHP session
            if (orderSummaryData && orderSummaryData.dataset.coupon && orderSummaryData.dataset.coupon !== 'null' && orderSummaryData.dataset.coupon !== '""') {
                couponRemoveBtn.classList.remove('hidden');
            } else if (couponRemoveBtn) {
                couponRemoveBtn.classList.add('hidden');
            }


            if (couponForm) {
                couponForm.addEventListener('submit', async (e) => {
                    e.preventDefault();
                    const code = couponInput.value.trim();
                    if (!code) {
                        couponMessage.textContent = 'Please enter a coupon code.';
                        couponMessage.className = 'text-sm mt-3 text-red-500';
                        return;
                    }

                    const formData = new FormData();
                    formData.append('coupon_code', code);
                    formData.append('apply_coupon', '1');
                    formData.append('ajax', '1');

                    const response = await fetch('checkout.php', { method: 'POST', body: formData });
                    const data = await response.json();

                    if (data.success) {
                        couponMessage.textContent = data.message;
                        couponMessage.className = 'text-sm mt-3 text-green-600';
                        orderSummaryData.dataset.coupon = JSON.stringify(data.coupon);
                        couponInput.value = data.coupon.code; // Ensure input shows applied code
                        couponRemoveBtn.classList.remove('hidden');
                        showToast('Coupon applied!');
                    } else {
                        couponMessage.textContent = data.message;
                        couponMessage.className = 'text-sm mt-3 text-red-500';
                        orderSummaryData.dataset.coupon = 'null'; // Clear coupon data if application failed
                        couponRemoveBtn.classList.add('hidden');
                        showToast(data.message, 'error');
                    }
                    updateSummary();
                });
            }

            if(couponRemoveBtn) {
                couponRemoveBtn.addEventListener('click', async () => {
                    const formData = new FormData();
                    formData.append('remove_coupon', '1');
                    formData.append('ajax', '1');

                    const response = await fetch('checkout.php', { method: 'POST', body: formData });
                    const data = await response.json();

                    if (data.success) {
                        couponInput.value = '';
                        couponMessage.textContent = '';
                        couponRemoveBtn.classList.add('hidden');
                        orderSummaryData.dataset.coupon = 'null'; // Clear coupon data
                        showToast('Coupon removed.');
                    } else {
                        showToast(data.message || 'Failed to remove coupon.', 'error');
                    }
                    updateSummary();
                });
            }


            // Initial update of summary on page load
            updateSummary();
        });
    </script>
</body>
</html>