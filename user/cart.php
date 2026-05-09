<?php
// Start output buffering to capture any unwanted whitespace/warnings
ob_start();
session_start();

// Database connection
/*
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "go";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
*/

// Include the new database connection file
include 'db.php';
// The $conn variable is now available from db.php

// Check connection immediately after include
if ($conn->connect_error) {
    if (isset($_POST['ajax'])) {
        ob_clean();
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Database connection failed']);
        exit;
    }
    die("Connection failed: " . $conn->connect_error);
}

$is_dev_mode = true;
$is_logged_in = isset($_SESSION['user_id']);
$user_id = $is_logged_in ? (int)$_SESSION['user_id'] : 0;

function json_response($data) {
    // Clear buffer before sending JSON to ensure valid syntax
    ob_clean();
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// Function to revalidate coupon
function revalidate_coupon($conn, $is_dev_mode) {
    if (!isset($_SESSION['applied_coupon'], $_SESSION['cart'])) {
        return ['success' => false, 'message' => 'No coupon applied'];
    }
    $cart_data = [];
    foreach ($_SESSION['cart'] as $key => $item) {
        $cart_data[$key] = [
            'device_id' => $item['device_id'],
            'device_info_id' => $item['device_info_id'] ?? 0,
            'quantity' => $item['quantity'],
            'price' => $item['price']
        ];
    }
    
    // Construct dynamic URL
    $coupon_check_url = 'http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . dirname($_SERVER['PHP_SELF']) . '/coupon_check.php';
    
    // Suppress warnings with @ to prevent breaking JSON output
    @$response = file_get_contents($coupon_check_url, false, stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => 'Content-Type: application/json',
            'content' => json_encode([
                'action' => 'validate_coupon',
                'coupon_code' => $_SESSION['applied_coupon']['code'],
                'cart' => $cart_data
            ])
        ]
    ]));

    if ($response === FALSE) {
        return ['success' => false, 'message' => 'Error validating coupon.'];
    }

    $result = json_decode($response, true);
    if ($result && $result['success']) {
        $_SESSION['applied_coupon'] = $result['coupon'];
    }
    return $result;
}

// Process removal of an item from the cart
if (isset($_POST['remove_from_cart'])) {
    $cart_item_key = filter_input(INPUT_POST, 'cart_item_key', FILTER_SANITIZE_STRING);

    if ($is_logged_in) {
        $device_id = filter_input(INPUT_POST, 'device_id', FILTER_VALIDATE_INT);
        $color = filter_input(INPUT_POST, 'color', FILTER_SANITIZE_STRING);
        $ram = filter_input(INPUT_POST, 'ram', FILTER_SANITIZE_STRING);
        $storage = filter_input(INPUT_POST, 'storage', FILTER_SANITIZE_STRING);

        if ($device_id && $color && $ram && $storage) {
            $sql = "DELETE FROM cart_items WHERE user_id = ? AND device_id = ? AND color = ? AND ram = ? AND storage = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("iisss", $user_id, $device_id, $color, $ram, $storage);
            $stmt->execute();
            if ($cart_item_key && isset($_SESSION['cart'][$cart_item_key])) {
                unset($_SESSION['cart'][$cart_item_key]);
            }
        }
    } else {
        if ($cart_item_key && isset($_SESSION['cart'][$cart_item_key])) {
            unset($_SESSION['cart'][$cart_item_key]);
        }
    }

    if (isset($_SESSION['applied_coupon'])) {
        $response = revalidate_coupon($conn, $is_dev_mode);
        if (!$response['success']) {
            unset($_SESSION['applied_coupon']);
        }
    }
    if (isset($_POST['ajax'])) {
        json_response(['success' => true, 'message' => 'Item removed successfully', 'coupon' => $_SESSION['applied_coupon'] ?? null]);
    }
}

// Process clear cart
if (isset($_POST['clear_cart'])) {
    if ($is_logged_in) {
        $sql = "DELETE FROM cart_items WHERE user_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
    }
    unset($_SESSION['cart']);
    unset($_SESSION['applied_coupon']);
    if (isset($_POST['ajax'])) {
        json_response(['success' => true, 'message' => 'Cart cleared successfully']);
    }
}

// Handle quantity updates
if (isset($_POST['update_quantity'])) {
    $cart_item_key = filter_input(INPUT_POST, 'cart_item_key', FILTER_SANITIZE_STRING);
    $quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);
    $device_id = filter_input(INPUT_POST, 'device_id', FILTER_VALIDATE_INT);
    $color = filter_input(INPUT_POST, 'color', FILTER_SANITIZE_STRING);
    $ram = filter_input(INPUT_POST, 'ram', FILTER_SANITIZE_STRING);
    $storage = filter_input(INPUT_POST, 'storage', FILTER_SANITIZE_STRING);

    if ($cart_item_key && $quantity > 0 && $device_id && $color && $ram && $storage) {
        // Check stock
        $config_sql = "SELECT quantity, device_info_id FROM device_info WHERE device_id = ? AND color = ? AND ram = ? AND storage = ?";
        $stmt = $conn->prepare($config_sql);
        $stmt->bind_param("isss", $device_id, $color, $ram, $storage);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stock = $row['quantity'] ?? 0;
        $device_info_id = $row['device_info_id'] ?? 0;
        $stmt->close();

        if ($quantity <= $stock) {
            if ($is_logged_in) {
                $sql = "UPDATE cart_items SET quantity = ? WHERE user_id = ? AND device_id = ? AND color = ? AND ram = ? AND storage = ?";
                $stmt = $conn->prepare($sql);
                
                // *** FIX APPLIED HERE: Changed "iisss" to "iiisss" ***
                // quantity(i), user_id(i), device_id(i), color(s), ram(s), storage(s)
                $stmt->bind_param("iiisss", $quantity, $user_id, $device_id, $color, $ram, $storage);
                
                $stmt->execute();
            }
            // Always update session cache
            if(isset($_SESSION['cart'][$cart_item_key])) {
                $_SESSION['cart'][$cart_item_key]['quantity'] = $quantity;
                $_SESSION['cart'][$cart_item_key]['device_info_id'] = $device_info_id;
            }

            if (isset($_SESSION['applied_coupon'])) {
                $response = revalidate_coupon($conn, $is_dev_mode);
                if (!$response['success']) {
                    unset($_SESSION['applied_coupon']);
                }
            }
            if (isset($_POST['ajax'])) {
                json_response(['success' => true, 'message' => 'Quantity updated', 'quantity' => $quantity, 'stock' => $stock, 'coupon' => $_SESSION['applied_coupon'] ?? null]);
            }
        } else {
            if (isset($_POST['ajax'])) {
                $session_quantity = $_SESSION['cart'][$cart_item_key]['quantity'] ?? $quantity;
                json_response(['success' => false, 'message' => 'Not enough stock available', 'quantity' => $session_quantity, 'stock' => $stock]);
            }
        }
    } else {
        if (isset($_POST['ajax'])) {
            json_response(['success' => false, 'message' => 'Invalid data provided']);
        }
    }
}

// Data fetching for page load
$cart_items = [];
$subtotal = 0;
$out_of_stock_items = [];
unset($_SESSION['cart']); 
$_SESSION['cart'] = [];

if ($is_logged_in) {
    // Logged-in user: Fetch from database
    $sql = "SELECT 
                c.device_id, c.color, c.ram, c.storage, c.quantity,
                d.model_name, d.brand,
                di.price, di.quantity AS stock, di.device_info_id,
                i.image_data
            FROM cart_items c
            JOIN device d ON c.device_id = d.device_id
            JOIN device_info di ON c.device_id = di.device_id AND c.color = di.color AND c.ram = di.ram AND c.storage = di.storage
            LEFT JOIN images i ON d.device_id = i.device_id AND i.color = c.color
            WHERE c.user_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $key = md5($row['device_id'] . $row['color'] . $row['ram'] . $row['storage']);
        $row['cart_item_key'] = $key;
        $row['config'] = [
            'color' => $row['color'],
            'ram' => $row['ram'],
            'storage' => $row['storage']
        ];
        $row['total_price'] = $row['quantity'] * $row['price'];
        $row['image_url'] = !empty($row['image_data']) ? 'data:image/jpeg;base64,' . base64_encode($row['image_data']) : 'https://placehold.co/100x100/e2e8f0/e2e8f0?text=No+Image';
        
        $_SESSION['cart'][$key] = [
            'device_id' => $row['device_id'],
            'config' => $row['config'],
            'quantity' => $row['quantity'],
            'price' => $row['price'],
            'device_info_id' => $row['device_info_id']
        ];
        
        $subtotal += $row['total_price'];
        $cart_items[] = $row;
        if ($row['stock'] < 1) {
            $out_of_stock_items[] = $row['model_name'];
        }
    }
    $stmt->close();

} else if (!empty($_SESSION['cart'])) {
    // Guest user
    foreach ($_SESSION['cart'] as $key => $item) {
        if (!isset($item['device_id'], $item['config'], $item['quantity'])) continue;

        $device_id = $item['device_id'];
        $config = $item['config'];
        $quantity = $item['quantity'];

        $sql = "SELECT d.model_name, d.brand, di.price, di.quantity AS stock, di.device_info_id, i.image_data
                FROM device d
                JOIN device_info di ON d.device_id = di.device_id AND di.color = ? AND di.ram = ? AND di.storage = ?
                LEFT JOIN images i ON d.device_id = i.device_id AND i.color = di.color
                WHERE d.device_id = ? LIMIT 1";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssss", $config['color'], $config['ram'], $config['storage'], $device_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($row = $result->fetch_assoc()) {
            $row['cart_item_key'] = $key;
            $row['quantity'] = $quantity;
            $row['config'] = $config;
            $row['device_info_id'] = $row['device_info_id'];
            $row['total_price'] = $quantity * $row['price'];
            $row['image_url'] = !empty($row['image_data']) ? 'data:image/jpeg;base64,' . base64_encode($row['image_data']) : 'https://placehold.co/100x100/e2e8f0/e2e8f0?text=No+Image';
            
            $_SESSION['cart'][$key]['price'] = $row['price'];
            $_SESSION['cart'][$key]['device_info_id'] = $row['device_info_id'];
            
            $subtotal += $row['total_price'];
            $cart_items[] = $row;
            if ($row['stock'] < 1) {
                $out_of_stock_items[] = $row['model_name'];
            }
        }
        $stmt->close();
    }
}

// Calculate discount and total
$discount_amount = 0;
$total = $subtotal;
$applied_coupon = $_SESSION['applied_coupon'] ?? null;
if ($applied_coupon) {
    $response = revalidate_coupon($conn, $is_dev_mode);
    if ($response && $response['success']) {
        $discount_amount = $response['coupon']['discount_amount'];
        $total = $subtotal - $discount_amount;
    } else {
        unset($_SESSION['applied_coupon']);
        $applied_coupon = null;
    }
}

$user_name = $_SESSION['u_name'] ?? "Guest";
$conn->close();
// End buffering and flush HTML
ob_end_flush();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shopping Cart - GadgetGo</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f3f4f6;
            color: #1f2937;
        }
        .quantity-input::-webkit-outer-spin-button,
        .quantity-input::-webkit-inner-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }
        .quantity-input {
            -moz-appearance: textfield;
            text-align: center;
        }
        .toast {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 1rem 1.5rem;
            border-radius: 0.5rem;
            color: white;
            opacity: 0;
            transform: translateY(-20px);
            transition: opacity 0.3s ease, transform 0.3s ease;
            z-index: 9999;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        }
        .toast.show { opacity: 1; transform: translateY(0); }
        .toast.success { background-color: #16a34a; }
        .toast.error { background-color: #dc2626; }
        .cart-item-exit {
            opacity: 0;
            transform: translateX(50px);
            transition: all 0.3s ease-in-out;
        }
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
            background-color: #3b82f6;
            width: 0%;
            transition: width 0.5s ease-in-out;
        }
        .step-icon {
            z-index: 2;
            position: relative;
        }
    </style>
</head>
<body class="bg-gray-100">

    <?php include 'header.php'; ?>

    <main class="container mx-auto px-4 sm:px-6 lg:px-8 py-12">
        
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
                        <div class="step-icon w-12 h-12 rounded-full bg-gray-300 text-gray-600 flex items-center justify-center border-4 border-white shadow">
                            <i class="fas fa-truck text-xl"></i>
                        </div>
                        <span class="mt-2 block text-sm font-medium text-gray-500">Shipping</span>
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

        <section id="cart-section" class="w-full">
            <?php if (empty($cart_items)): ?>
                <div class="bg-white rounded-lg shadow-lg p-8 md:p-12 text-center max-w-2xl mx-auto">
                    <img src="https://cdni.iconscout.com/illustration/premium/thumb/empty-cart-7235766-5888849.png" alt="Empty Cart" class="w-64 h-auto mx-auto mb-6">
                    <h2 class="text-3xl font-bold text-gray-800 mb-4">Your Cart is Empty</h2>
                    <p class="text-lg text-gray-600 mb-8">Looks like you haven't added anything to your cart yet.</p>
                    <a href="buy_p.php" class="inline-flex items-center justify-center px-6 py-3 bg-blue-600 text-white font-semibold rounded-lg shadow-md hover:bg-blue-700 transition-all duration-300 transform hover:-translate-y-0.5">
                        <i class="fas fa-shopping-bag mr-2"></i>Shop Now
                    </a>
                </div>
            <?php else: ?>
                <div class="grid grid-cols-1 lg:grid-cols-3 lg:gap-8">
                    
                    <div class="lg:col-span-2">
                        <div class="bg-white rounded-lg shadow-lg">
                            <div class="px-6 py-4 border-b border-gray-200">
                                <h2 class="text-2xl font-bold text-gray-800">Your Cart (<?php echo count($cart_items); ?> Item<?php echo count($cart_items) > 1 ? 's' : ''; ?>)</h2>
                            </div>
                            <div id="cart-items-container" class="divide-y divide-gray-200">
                                <?php foreach ($cart_items as $item): ?>
                                    <div class="cart-item p-4 sm:p-6 flex flex-col md:flex-row md:items-center md:justify-between" 
                                         data-key="<?php echo htmlspecialchars($item['cart_item_key']); ?>" 
                                         data-price="<?php echo htmlspecialchars($item['price']); ?>" 
                                         data-stock="<?php echo htmlspecialchars($item['stock']); ?>"
                                         data-device-id="<?php echo htmlspecialchars($item['device_id']); ?>"
                                         data-device-info-id="<?php echo htmlspecialchars($item['device_info_id']); ?>"
                                         data-color="<?php echo htmlspecialchars($item['config']['color']); ?>"
                                         data-ram="<?php echo htmlspecialchars($item['config']['ram']); ?>"
                                         data-storage="<?php echo htmlspecialchars($item['config']['storage']); ?>">
                                        
                                        <div class="flex items-center w-full md:w-auto">
                                            <img src="<?php echo htmlspecialchars($item['image_url']); ?>" alt="<?php echo htmlspecialchars($item['model_name']); ?>" class="w-24 h-24 object-contain rounded-lg border border-gray-200 bg-gray-50 flex-shrink-0">
                                            <div class="ml-4 flex-grow">
                                                <h3 class="text-lg font-semibold text-gray-800"><?php echo htmlspecialchars($item['brand'] . ' ' . $item['model_name']); ?></h3>
                                                <p class="text-sm text-gray-600">
                                                    <?php echo htmlspecialchars($item['config']['color']); ?> / 
                                                    <?php echo htmlspecialchars($item['config']['ram']); ?> / 
                                                    <?php echo htmlspecialchars($item['config']['storage']); ?>
                                                </p>
                                                <button class="remove-btn md:hidden text-red-500 hover:text-red-700 text-sm font-medium mt-1">
                                                    <i class="fas fa-trash-alt mr-1"></i>Remove
                                                </button>
                                            </div>
                                        </div>

                                        <div class="flex items-center justify-between mt-4 md:mt-0 md:space-x-8">
                                            <div class="quantity-controls flex items-center border border-gray-300 rounded-lg overflow-hidden">
                                                <button class="quantity-btn decrement-btn w-10 h-10 flex items-center justify-center text-gray-600 hover:bg-gray-100 disabled:opacity-50 disabled:cursor-not-allowed" <?php if ($item['quantity'] <= 1) echo 'disabled'; ?>>
                                                    <i class="fas fa-minus text-sm"></i>
                                                </button>
                                                <input type="number" class="quantity-input w-12 h-10 text-center text-gray-900 font-semibold border-l border-r border-gray-300 focus:outline-none" value="<?php echo htmlspecialchars($item['quantity']); ?>" min="1" max="<?php echo htmlspecialchars($item['stock']); ?>">
                                                <button class="quantity-btn increment-btn w-10 h-10 flex items-center justify-center text-gray-600 hover:bg-gray-100 disabled:opacity-50 disabled:cursor-not-allowed" <?php if ($item['quantity'] >= $item['stock']) echo 'disabled'; ?>>
                                                    <i class="fas fa-plus text-sm"></i>
                                                </button>
                                            </div>
                                            
                                            <div class="text-right w-24">
                                                <p class="text-lg font-semibold text-gray-800">Rs. <span class="item-total-price"><?php echo number_format($item['total_price'], 2); ?></span></p>
                                            </div>
                                            
                                            <div class="text-right w-10 hidden md:block">
                                                <button class="remove-btn text-gray-400 hover:text-red-600 transition-colors duration-200">
                                                    <i class="fas fa-trash-alt text-lg"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="p-6 flex flex-col sm:flex-row justify-between items-center">
                                <a href="buy_p.php" class="text-blue-600 hover:text-blue-800 font-medium transition-colors">
                                    <i class="fas fa-arrow-left mr-2"></i>Continue Shopping
                                </a>
                                <button id="clear-cart-btn" class="text-red-500 hover:text-red-700 font-medium mt-4 sm:mt-0 transition-colors">
                                    <i class="fas fa-times-circle mr-1"></i>Clear Cart
                                </button>
                            </div>
                        </div>
                        
                        <?php if (!empty($out_of_stock_items)): ?>
                            <p id="out-of-stock-message" class="text-red-600 bg-red-100 border border-red-300 rounded-lg p-4 mt-4 text-sm font-medium flex items-center">
                                <i class="fas fa-exclamation-triangle mr-3 text-lg"></i>
                                Please remove the following out of stock items: <strong class="ml-1"><?php echo htmlspecialchars(implode(', ', $out_of_stock_items)); ?></strong>
                            </p>
                        <?php else: ?>
                            <p id="out-of-stock-message" class="text-red-600 bg-red-100 border border-red-300 rounded-lg p-4 mt-4 text-sm font-medium items-center hidden"></p>
                        <?php endif; ?>

                    </div>
                    
                    <div class="lg:col-span-1 mt-8 lg:mt-0">
                        <div class="bg-white rounded-lg shadow-lg lg:sticky lg:top-24">
                            <h2 class="text-2xl font-bold text-gray-800 px-6 py-4 border-b border-gray-200">Order Summary</h2>
                            
                            <div id="order-summary" class="p-6 space-y-3" data-coupon='<?php echo json_encode($applied_coupon); ?>'>
                                <div class="flex justify-between text-gray-600">
                                    <span>Subtotal</span>
                                    <span class="font-medium text-gray-800">Rs. <span id="summary-subtotal"><?php echo number_format($subtotal, 2); ?></span></span>
                                </div>
                                <div id="discount-row" class="flex justify-between text-gray-600 <?php if (!$discount_amount) echo 'hidden'; ?>">
                                    <span>Discount (<span id="coupon-code-display" class="font-medium text-green-600"><?php echo htmlspecialchars($applied_coupon['code'] ?? ''); ?></span>)</span>
                                    <span class="font-medium text-green-600">-Rs. <span id="summary-discount"><?php echo number_format($discount_amount, 2); ?></span></span>
                                </div>
                                <div class="flex justify-between text-gray-600">
                                    <span>Shipping</span>
                                    <span class="font-medium text-green-600">Free</span>
                                </div>
                                <div class="border-t border-gray-200 pt-4 mt-4">
                                    <div class="flex justify-between items-baseline text-xl font-bold text-gray-900">
                                        <span>Total</span>
                                        <span>Rs. <span id="summary-total"><?php echo number_format($total, 2); ?></span></span>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="p-6 border-t border-gray-200">
                                <form id="coupon-form">
                                    <label for="coupon-input" class="block text-sm font-medium text-gray-700 mb-2">Have a coupon?</label>
                                    <div class="flex space-x-2">
                                        <input id="coupon-input" type="text" class="coupon-input flex-grow block w-full px-4 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" value="<?php echo htmlspecialchars($applied_coupon['code'] ?? ''); ?>" placeholder="Enter coupon code">
                                        <button id="coupon-apply-btn" type="submit" class="px-5 py-2 bg-gray-800 text-white font-semibold rounded-lg shadow-sm hover:bg-gray-900 transition-colors duration-200">Apply</button>
                                    </div>
                                </form>
                                <button id="coupon-remove-btn" type="button" class="text-sm text-red-600 hover:text-red-800 font-medium mt-2 w-full text-left <?php if (!$applied_coupon) echo 'hidden'; ?>">
                                    <i class="fas fa-times-circle mr-1"></i>Remove coupon
                                </button>
                                <p id="coupon-message" class="text-sm mt-3 <?php echo $applied_coupon ? 'text-green-600' : 'text-red-500 hidden'; ?>">
                                    <?php echo $applied_coupon ? 'Coupon applied!' : ''; ?>
                                </p>
                            </div>

                            <div class="p-6">
                                <button id="checkout-btn" class="w-full px-6 py-4 bg-blue-600 text-white text-lg font-bold rounded-lg shadow-lg hover:bg-blue-700 transition-all duration-300 transform hover:-translate-y-0.5 disabled:bg-gray-400 disabled:cursor-not-allowed disabled:transform-none disabled:shadow-none" <?php if (empty($cart_items) || !empty($out_of_stock_items)) echo 'disabled'; ?>>
                                    Proceed to Checkout
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </section>
    </main>
    
    <div id="toast" class="toast"></div>
    
    <?php include 'footer.php'; ?>

    <script>
        const cartSection = document.getElementById('cart-section');
        let toastTimeout;

        const showToast = (message, type = 'success') => {
            const toast = document.getElementById('toast');
            toast.textContent = message;
            toast.className = `toast show ${type}`;
            clearTimeout(toastTimeout);
            toastTimeout = setTimeout(() => toast.classList.remove('show'), 3000);
        };

        const formatCurrency = (amount) => {
            const numAmount = parseFloat(amount);
            if (isNaN(numAmount)) return '0.00';
            return numAmount.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ",");
        }

        const updateSummary = () => {
            let subtotal = 0;
            const cartItems = document.querySelectorAll('#cart-items-container .cart-item');
            let hasOutOfStock = false;
            let outOfStockList = [];

            if (cartItems.length === 0) {
                cartSection.innerHTML = `
                    <div class="bg-white rounded-lg shadow-lg p-8 md:p-12 text-center max-w-2xl mx-auto">
                        <img src="https://cdni.iconscout.com/illustration/premium/thumb/empty-cart-7235766-5888849.png" alt="Empty Cart" class="w-64 h-auto mx-auto mb-6">
                        <h2 class="text-3xl font-bold text-gray-800 mb-4">Your Cart is Empty</h2>
                        <p class="text-lg text-gray-600 mb-8">Looks like you haven't added anything to your cart yet.</p>
                        <a href="buy_p.php" class="inline-flex items-center justify-center px-6 py-3 bg-blue-600 text-white font-semibold rounded-lg shadow-md hover:bg-blue-700 transition-all duration-300 transform hover:-translate-y-0.5">
                            <i class="fas fa-shopping-bag mr-2"></i>Shop Now
                        </a>
                    </div>`;
                return;
            }

            cartItems.forEach(item => {
                const price = parseFloat(item.dataset.price);
                const quantity = parseInt(item.querySelector('.quantity-input').value);
                const stock = parseInt(item.dataset.stock);
                subtotal += price * quantity;
                item.querySelector('.item-total-price').textContent = formatCurrency(price * quantity);
                
                if (stock < 1) {
                    hasOutOfStock = true;
                    const itemName = item.querySelector('h3').textContent;
                    if (!outOfStockList.includes(itemName)) outOfStockList.push(itemName + ' (Out of Stock)');
                } else if (quantity > stock) {
                    hasOutOfStock = true;
                    const itemName = item.querySelector('h3').textContent;
                    if (!outOfStockList.includes(itemName)) outOfStockList.push(itemName + ` (Requested: ${quantity}, Available: ${stock})`);
                }
            });
            
            const summarySubtotal = document.getElementById('summary-subtotal');
            const summaryTotal = document.getElementById('summary-total');
            const discountRow = document.getElementById('discount-row');
            const summaryDiscount = document.getElementById('summary-discount');
            const couponCodeDisplay = document.getElementById('coupon-code-display');
            const orderSummary = document.getElementById('order-summary');
            const couponInput = document.getElementById('coupon-input');
            const couponRemoveBtn = document.getElementById('coupon-remove-btn');
            const couponMessage = document.getElementById('coupon-message');
            const checkoutBtn = document.getElementById('checkout-btn');
            const outOfStockMessage = document.getElementById('out-of-stock-message');
            
            if (!summarySubtotal) return;

            summarySubtotal.textContent = formatCurrency(subtotal);
            let discountAmount = 0;
            let couponData = orderSummary.dataset.coupon ? JSON.parse(orderSummary.dataset.coupon) : null;

            if (couponData && subtotal >= couponData.min_order_amount) {
                if (couponData.discount_type === 'percentage') {
                    discountAmount = (subtotal * couponData.discount_value) / 100;
                } else {
                    discountAmount = Math.min(couponData.discount_value, subtotal);
                }
                discountRow.classList.remove('hidden');
                summaryDiscount.textContent = formatCurrency(discountAmount);
                couponCodeDisplay.textContent = couponData.code;
            } else {
                discountRow.classList.add('hidden');
                summaryDiscount.textContent = formatCurrency(0);
                couponCodeDisplay.textContent = '';
                if (couponData && subtotal < couponData.min_order_amount) {
                    orderSummary.dataset.coupon = 'null';
                    couponInput.value = '';
                    couponRemoveBtn.classList.add('hidden');
                    couponMessage.textContent = 'Coupon removed: minimum order amount not met.';
                    couponMessage.className = 'text-sm mt-3 text-red-500';
                }
            }

            const finalTotal = subtotal - discountAmount;
            summaryTotal.textContent = formatCurrency(finalTotal);

            if (hasOutOfStock) {
                checkoutBtn.disabled = true;
                if (outOfStockList.length > 0 && outOfStockMessage) {
                    outOfStockMessage.classList.remove('hidden');
                    outOfStockMessage.classList.add('flex');
                    outOfStockMessage.innerHTML = `<i class="fas fa-exclamation-triangle mr-3 text-lg"></i>Please remove/adjust the quantity of the following items to proceed: <strong class="ml-1">${outOfStockList.join(', ')}</strong>`;
                }
            } else {
                checkoutBtn.disabled = false;
                if(outOfStockMessage) {
                    outOfStockMessage.classList.add('hidden');
                    outOfStockMessage.classList.remove('flex');
                }
            }
        };

        cartSection.addEventListener('click', async (e) => {
            const cartItem = e.target.closest('.cart-item');
            
            if (e.target.closest('#clear-cart-btn')) {
                const formData = new FormData();
                formData.append('clear_cart', '1');
                formData.append('ajax', '1');
                const response = await fetch('cart.php', { method: 'POST', body: formData });
                const data = await response.json();
                if (data.success) {
                    const container = document.getElementById('cart-items-container');
                    if (container) container.innerHTML = '';
                    updateSummary();
                    showToast('Cart cleared successfully.');
                } else {
                    showToast('Failed to clear cart.', 'error');
                }
            }
            
            if (!cartItem) return;

            if (e.target.closest('.quantity-btn')) {
                const input = cartItem.querySelector('.quantity-input');
                let quantity = parseInt(input.value);
                const stock = parseInt(cartItem.dataset.stock);

                if (e.target.closest('.increment-btn')) {
                    if (quantity < stock) quantity++;
                } else if (e.target.closest('.decrement-btn')) {
                    if (quantity > 1) quantity--;
                }
                
                input.value = quantity;
                await handleQuantityChange(cartItem, quantity);
            }

            if (e.target.closest('.remove-btn')) {
                e.preventDefault();
                cartItem.classList.add('cart-item-exit');
                setTimeout(async () => {
                    const formData = new FormData();
                    formData.append('cart_item_key', cartItem.dataset.key);
                    formData.append('device_id', cartItem.dataset.deviceId);
                    formData.append('color', cartItem.dataset.color);
                    formData.append('ram', cartItem.dataset.ram);
                    formData.append('storage', cartItem.dataset.storage);
                    formData.append('remove_from_cart', '1');
                    formData.append('ajax', '1');
                    
                    const response = await fetch('cart.php', { method: 'POST', body: formData });
                    const data = await response.json();
                    if (data.success) {
                        cartItem.remove();
                        updateSummary();
                        showToast('Item removed from cart.');
                        
                        if (data.coupon) {
                            document.getElementById('order-summary').dataset.coupon = JSON.stringify(data.coupon);
                            document.getElementById('coupon-input').value = data.coupon.code;
                            document.getElementById('coupon-remove-btn').classList.remove('hidden');
                            document.getElementById('coupon-message').textContent = 'Coupon applied!';
                            document.getElementById('coupon-message').className = 'text-sm mt-3 text-green-600';
                        } else {
                            document.getElementById('order-summary').dataset.coupon = 'null';
                            document.getElementById('coupon-input').value = '';
                            document.getElementById('coupon-remove-btn').classList.add('hidden');
                            document.getElementById('coupon-message').textContent = '';
                            document.getElementById('coupon-message').classList.add('hidden');
                        }
                    } else {
                        showToast('Failed to remove item.', 'error');
                        cartItem.classList.remove('cart-item-exit');
                    }
                }, 300);
            }
        });

        cartSection.addEventListener('change', async (e) => {
            if (e.target.matches('.quantity-input')) {
                const cartItem = e.target.closest('.cart-item');
                let quantity = parseInt(e.target.value);
                const stock = parseInt(cartItem.dataset.stock);
                
                if (isNaN(quantity) || quantity < 1) {
                    quantity = 1;
                } else if (quantity > stock) {
                    quantity = stock;
                    showToast(`Only ${stock} items available.`, 'error');
                }
                
                e.target.value = quantity;
                await handleQuantityChange(cartItem, quantity);
            }
        });

        let debounceTimer;
        const handleQuantityChange = (cartItem, quantity) => {
            clearTimeout(debounceTimer);
            const price = parseFloat(cartItem.dataset.price);
            const stock = parseInt(cartItem.dataset.stock);
            cartItem.querySelector('.item-total-price').textContent = formatCurrency(price * quantity);
            cartItem.querySelector('.decrement-btn').disabled = (quantity <= 1);
            cartItem.querySelector('.increment-btn').disabled = (quantity >= stock);
            updateSummary();

            debounceTimer = setTimeout(async () => {
                const key = cartItem.dataset.key;
                const formData = new FormData();
                formData.append('cart_item_key', key);
                formData.append('quantity', quantity);
                formData.append('device_id', cartItem.dataset.deviceId);
                formData.append('color', cartItem.dataset.color);
                formData.append('ram', cartItem.dataset.ram);
                formData.append('storage', cartItem.dataset.storage);
                formData.append('update_quantity', '1');
                formData.append('ajax', '1');
                
                try {
                    const response = await fetch('cart.php', { method: 'POST', body: formData });
                    const text = await response.text();
                    try {
                        const data = JSON.parse(text);
                        if (data.success) {
                            cartItem.querySelector('.quantity-input').value = data.quantity;
                            cartItem.querySelector('.decrement-btn').disabled = (data.quantity <= 1);
                            cartItem.querySelector('.increment-btn').disabled = (data.quantity >= data.stock);
                            cartItem.dataset.stock = data.stock;
                            
                            if (data.coupon) {
                                document.getElementById('order-summary').dataset.coupon = JSON.stringify(data.coupon);
                                document.getElementById('coupon-input').value = data.coupon.code;
                                document.getElementById('coupon-remove-btn').classList.remove('hidden');
                                document.getElementById('coupon-message').textContent = 'Coupon applied!';
                                document.getElementById('coupon-message').className = 'text-sm mt-3 text-green-600';
                            } else {
                                document.getElementById('order-summary').dataset.coupon = 'null';
                                if (!document.getElementById('coupon-input').value) {
                                    document.getElementById('coupon-remove-btn').classList.add('hidden');
                                    document.getElementById('coupon-message').textContent = '';
                                    document.getElementById('coupon-message').classList.add('hidden');
                                }
                            }
                            updateSummary();
                        } else {
                            showToast(data.message || 'Could not update quantity.', 'error');
                            cartItem.querySelector('.quantity-input').value = data.quantity;
                            updateSummary();
                        }
                    } catch (e) {
                        console.error('Server returned invalid JSON:', text);
                        showToast('Server error. Check console.', 'error');
                    }
                } catch (error) {
                    showToast('An error occurred. Please try again.', 'error');
                }
            }, 500);
        };

        const couponForm = document.getElementById('coupon-form');
        if (couponForm) {
            couponForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const couponInput = document.getElementById('coupon-input');
                const couponCode = couponInput.value.trim();
                const couponMessage = document.getElementById('coupon-message');
                
                if (!couponCode) {
                    couponMessage.textContent = 'Please enter a coupon code.';
                    couponMessage.className = 'text-sm mt-3 text-red-500';
                    couponMessage.classList.remove('hidden');
                    return;
                }

                const cartData = Array.from(document.querySelectorAll('.cart-item')).map(item => ({
                    device_id: parseInt(item.dataset.deviceId || 0),
                    device_info_id: parseInt(item.dataset.deviceInfoId || 0),
                    quantity: parseInt(item.querySelector('.quantity-input').value),
                    price: parseFloat(item.dataset.price)
                }));

                try {
                    const response = await fetch('coupon_check.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            action: 'apply_coupon',
                            coupon_code: couponCode,
                            cart: cartData
                        })
                    });
                    const data = await response.json();
                    
                    couponMessage.classList.remove('hidden');
                    if (data.success) {
                        couponMessage.textContent = data.message || 'Coupon applied!';
                        couponMessage.className = 'text-sm mt-3 text-green-600';
                        document.getElementById('order-summary').dataset.coupon = JSON.stringify(data.coupon);
                        document.getElementById('coupon-code-display').textContent = data.coupon.code;
                        document.getElementById('coupon-remove-btn').classList.remove('hidden');
                        showToast('Coupon applied!');
                        updateSummary();
                    } else {
                        couponMessage.textContent = data.message || 'Invalid coupon code.';
                        couponMessage.className = 'text-sm mt-3 text-red-500';
                        document.getElementById('order-summary').dataset.coupon = 'null';
                        document.getElementById('coupon-remove-btn').classList.add('hidden');
                        showToast(data.message || 'Invalid coupon code.', 'error');
                        updateSummary();
                    }
                } catch (error) {
                    console.error('Coupon application error:', error);
                    couponMessage.textContent = 'Error applying coupon. Please try again.';
                    couponMessage.className = 'text-sm mt-3 text-red-500';
                    couponMessage.classList.remove('hidden');
                    showToast('Error applying coupon.', 'error');
                }
            });
        }

        const removeCouponBtn = document.getElementById('coupon-remove-btn');
        if (removeCouponBtn) {
            removeCouponBtn.addEventListener('click', async () => {
                try {
                    const response = await fetch('coupon_check.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ action: 'remove_coupon' })
                    });
                    const data = await response.json();
                    if (data.success) {
                        document.getElementById('coupon-input').value = '';
                        const couponMessage = document.getElementById('coupon-message');
                        couponMessage.textContent = '';
                        couponMessage.classList.add('hidden');
                        removeCouponBtn.classList.add('hidden');
                        document.getElementById('order-summary').dataset.coupon = 'null';
                        document.getElementById('coupon-code-display').textContent = '';
                        updateSummary();
                        showToast('Coupon removed.');
                    } else {
                        showToast(data.message || 'Failed to remove coupon.', 'error');
                    }
                } catch (error) {
                    console.error('Coupon removal error:', error);
                    showToast('Error removing coupon.', 'error');
                }
            });
        }

        const checkoutBtn = document.getElementById('checkout-btn');
        if (checkoutBtn) {
            checkoutBtn.addEventListener('click', () => {
                if (!checkoutBtn.disabled) {
                    window.location.href = 'checkout.php';
                }
            });
        }

        document.addEventListener('DOMContentLoaded', () => {
            if (document.querySelectorAll('#cart-items-container .cart-item').length > 0) {
                const progressFill = document.getElementById('progress-fill');
                if (progressFill) {
                    setTimeout(() => {
                        progressFill.style.width = '0%';
                    }, 100);
                }
                updateSummary();
            }
        });
    </script>
</body>
</html>