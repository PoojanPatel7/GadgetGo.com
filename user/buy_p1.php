<?php
session_start(); // Start session for cart management and user login

// Enable error reporting for debugging (disable in production)
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);
$log_file = 'error.log';

// Log errors to file
function log_error($message) {
    global $log_file;
    error_log(date('[Y-m-d H:i:s] ') . $message . PHP_EOL, 3, $log_file);
}

// Include the new database connection file
include 'db.php';

// The $conn variable is now available from db.php
// The old connection logic below has been removed.
/*
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "go";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    log_error("Connection failed: " . $conn->connect_error);
    if (isset($_POST['add_to_cart']) || isset($_GET['search_suggestions']) || isset($_POST['add_to_wishlist'])) {
        header('Content-Type: application/json');
        ob_clean();
        echo json_encode(['success' => false, 'message' => 'Database connection failed']);
        exit;
    }
    die("Connection failed: " . $conn->connect_error);
}
*/

// Fetch user's wishlist on page load to show status
$user_wishlist = [];
$is_logged_in = isset($_SESSION['user_id']);
if ($is_logged_in) {
    $user_id = intval($_SESSION['user_id']);
    $wish_sql = "SELECT device_id FROM wishlist WHERE user_id = ?";
    $stmt_wish = $conn->prepare($wish_sql);
    if ($stmt_wish) {
        $stmt_wish->bind_param("i", $user_id);
        if ($stmt_wish->execute()) {
            $result_wish = $stmt_wish->get_result();
            while ($row_wish = $result_wish->fetch_assoc()) {
                $user_wishlist[] = $row_wish['device_id'];
            }
        } else {
            log_error('Failed to fetch wishlist: ' . $stmt_wish->error);
        }
        $stmt_wish->close();
    } else {
        log_error('Failed to prepare wishlist fetch query: ' . $conn->error);
    }
}


// Handle AJAX request for adding/removing from wishlist (TOGGLE)
if (isset($_POST['add_to_wishlist']) && isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    try {
        ob_clean();
        
        if (!isset($_SESSION['user_id'])) {
            throw new Exception('You must be logged in to manage your wishlist.');
        }
        
        $user_id = intval($_SESSION['user_id']);
        $device_id = isset($_POST['device_id']) ? intval($_POST['device_id']) : 0;
        // NEW: Get device name for message
        $device_name = isset($_POST['device_name']) ? trim($_POST['device_name']) : 'Device';

        if ($device_id <= 0) throw new Exception('Invalid device ID');

        // First, try to DELETE the item
        $delete_sql = "DELETE FROM wishlist WHERE user_id = ? AND device_id = ?";
        $stmt_del = $conn->prepare($delete_sql);
        if (!$stmt_del) throw new Exception('Failed to prepare delete query: ' . $conn->error);
        
        $stmt_del->bind_param("ii", $user_id, $device_id);
        if (!$stmt_del->execute()) throw new Exception('Failed to execute delete query: ' . $stmt_del->error);
        
        $action_taken = 'none';
        
        if ($stmt_del->affected_rows > 0) {
            // Successfully removed
            $action_taken = 'removed';
        } else {
            // Not removed, so let's INSERT
            $insert_sql = "INSERT IGNORE INTO wishlist (user_id, device_id) VALUES (?, ?)";
            $stmt_ins = $conn->prepare($insert_sql);
            if (!$stmt_ins) throw new Exception('Failed to prepare insert query: ' . $conn->error);
            
            $stmt_ins->bind_param("ii", $user_id, $device_id);
            if (!$stmt_ins->execute()) throw new Exception('Failed to execute insert query: ' . $stmt_ins->error);
            
            if ($stmt_ins->affected_rows > 0) {
                $action_taken = 'added';
            }
            $stmt_ins->close();
        }
        $stmt_del->close();

        header('Content-Type: application/json');
        if ($action_taken === 'added') {
            echo json_encode(['success' => true, 'action' => 'added', 'message' => "Added $device_name to Wishlist!"]);
        } else if ($action_taken === 'removed') {
            echo json_encode(['success' => true, 'action' => 'removed', 'message' => "Removed $device_name from Wishlist!"]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Could not update wishlist.']);
        }
        exit;

    } catch (Exception $e) {
        log_error('Toggle wishlist error: ' . $e->getMessage());
        header('Content-Type: application/json');
        ob_clean();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}


// Handle AJAX request for adding to cart
if (isset($_POST['add_to_cart']) && isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    try {
        ob_clean(); // Clear output buffer to ensure clean JSON
        $device_id = isset($_POST['device_id']) ? intval($_POST['device_id']) : 0;
        $device_type = isset($_POST['device_type']) ? trim($_POST['device_type']) : '';
        $deviceName = isset($_POST['device_name']) ? trim($_POST['device_name']) : 'Unknown Device';
        $config = [
            'color' => isset($_POST['color']) ? trim($_POST['color']) : '',
            'ram' => isset($_POST['ram']) ? trim($_POST['ram']) : '', // Keep as string (e.g., '8GB')
            'storage' => isset($_POST['storage']) ? trim($_POST['storage']) : '' // Keep as string (e.g., '256GB')
        ];

        // Validate inputs
        if ($device_id <= 0) throw new Exception('Invalid device ID');
        if (empty($device_type)) throw new Exception('Device type is required');
        if (empty($config['color'])) throw new Exception('Color is required');
        if (empty($config['ram'])) throw new Exception('Invalid RAM value');
        if (empty($config['storage'])) throw new Exception('Invalid storage value');

        // Check stock availability and fetch price
        $stock_sql = "SELECT quantity, price FROM device_info WHERE device_id = ? AND color = ? AND ram = ? AND storage = ? AND type = ?";
        $stmt = $conn->prepare($stock_sql);
        if (!$stmt) {
            throw new Exception('Failed to prepare stock query: ' . $conn->error);
        }
        $stmt->bind_param("issss", $device_id, $config['color'], $config['ram'], $config['storage'], $device_type);
        if (!$stmt->execute()) {
            throw new Exception('Failed to execute stock query: ' . $stmt->error);
        }
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stock = $row['quantity'] ?? 0;
        $price = $row['price'] ?? 0;
        $stmt->close();

        // MODIFIED: Allow adding to cart if item is 'upcoming', even if stock is 0
        if ($stock <= 0 && $device_type != 'upcoming') {
            throw new Exception('Item out of stock');
        }

        // Fetch image for the device and selected color
        $image_sql = "SELECT image_data FROM images WHERE device_id = ? AND color = ? LIMIT 1";
        $stmt_img = $conn->prepare($image_sql);
        if (!$stmt_img) throw new Exception('Failed to prepare image query: ' . $conn->error);
        $stmt_img->bind_param("is", $device_id, $config['color']);
        if (!$stmt_img->execute()) throw new Exception('Failed to execute image query: ' . $stmt_img->error);
        $result_img = $stmt_img->get_result();
        $image_row = $result_img->fetch_assoc();
        if (!$image_row) {
            $image_sql = "SELECT image_data FROM images WHERE device_id = ? LIMIT 1";
            $stmt_img = $conn->prepare($image_sql);
            $stmt_img->bind_param("i", $device_id);
            $stmt_img->execute();
            $result_img = $stmt_img->get_result();
            $image_row = $result_img->fetch_assoc();
        }
        $image_src = $image_row ? 'data:image/jpeg;base64,' . base64_encode($image_row['image_data']) : 'https://via.placeholder.com/150?text=No+Image';
        $stmt_img->close();

        // **** FIX: Store the full string ("8GB", "256GB") not the numeric value ****
        $ram_str = $config['ram'];
        $storage_str = $config['storage'];

        // Check if user is logged in
        if (isset($_SESSION['user_id'])) {
            // User is logged in - save to cart_items table
            $user_id = intval($_SESSION['user_id']);
            
            $cart_sql = "INSERT INTO cart_items (user_id, device_id, color, ram, storage, quantity) 
                         VALUES (?, ?, ?, ?, ?, 1) 
                         ON DUPLICATE KEY UPDATE quantity = quantity + 1";
            $stmt_cart = $conn->prepare($cart_sql);
            if (!$stmt_cart) {
                throw new Exception('Failed to prepare cart query: ' . $conn->error);
            }
            // **** FIX: Bind parameters as "iisss" for string ram/storage ****
            $stmt_cart->bind_param("iisss", $user_id, $device_id, $config['color'], $ram_str, $storage_str);
            if (!$stmt_cart->execute()) {
                throw new Exception('Failed to save to cart: ' . $stmt_cart->error);
            }
            $stmt_cart->close();

        } else {
            // User not logged in - fall back to session cart
            if (!isset($_SESSION['cart'])) {
                $_SESSION['cart'] = [];
            }
            
            // **** FIX: Generate unique key based on string variants ****
            $cart_key_config = ['color' => $config['color'], 'ram' => $ram_str, 'storage' => $storage_str];
            $cart_key = $device_id . '_' . md5(serialize($cart_key_config));

            if (isset($_SESSION['cart'][$cart_key])) {
                $_SESSION['cart'][$cart_key]['quantity'] += 1;
            } else {
                $_SESSION['cart'][$cart_key] = [
                    'device_id' => $device_id,
                    'device_name' => $deviceName,
                    'config' => $cart_key_config, // 'ram' => "8GB", 'storage' => "256GB"
                    'quantity' => 1
                ];
            }
        }

        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'deviceName' => $deviceName,
            'color' => $config['color'],
            'ram' => $config['ram'], // Send back string (e.g., '8GB')
            'storage' => $config['storage'], // Send back string (e.g., '256GB')
            'price' => $price,
            'image_src' => $image_src
        ]);
        exit;
    } catch (Exception $e) {
        log_error('Add to cart error: ' . $e->getMessage());
        header('Content-Type: application/json');
        ob_clean();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

// Handle AJAX request for search suggestions
if (isset($_GET['search_suggestions']) && isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    try {
        ob_clean(); // Clear output buffer
        $search = isset($_GET['search']) ? trim($_GET['search']) : '';
        $suggestions = [];
        if (!empty($search)) {
            $searchTerms = array_filter(explode(' ', $search), function($term) {
                return strlen(trim($term)) > 0;
            });
            if (!empty($searchTerms)) {
                $whereClauses = [];
                $params = [];
                foreach ($searchTerms as $term) {
                    $whereClauses[] = "(brand LIKE ? OR model_name LIKE ?)";
                    $params[] = "%{$term}%";
                    $params[] = "%{$term}%";
                }
                $whereSql = implode(' AND ', $whereClauses);
                $sql = "SELECT DISTINCT brand, model_name FROM device WHERE {$whereSql} LIMIT 5";
                $stmt = $conn->prepare($sql);
                if (!$stmt) throw new Exception('Failed to prepare search query: ' . $conn->error);
                $types = str_repeat('s', count($params));
                $stmt->bind_param($types, ...$params);
                if (!$stmt->execute()) throw new Exception('Failed to execute search query: ' . $stmt->error);
                $result = $stmt->get_result();
                while ($row = $result->fetch_assoc()) {
                    $suggestions[] = $row['brand'] . ' ' . $row['model_name'];
                }
                $stmt->close();
            }
        }
        header('Content-Type: application/json');
        echo json_encode($suggestions);
        exit;
    } catch (Exception $e) {
        log_error('Search suggestions error: ' . $e->getMessage());
        header('Content-Type: application/json');
        ob_clean();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

// Process filters
$storageFilter = isset($_GET['storage']) ? (array)$_GET['storage'] : [];
$ramFilter = isset($_GET['ram']) ? (array)$_GET['ram'] : [];
$priceFilter = isset($_GET['price']) ? (array)$_GET['price'] : [];
$brandFilter = isset($_GET['brand']) ? (array)$_GET['brand'] : [];
$typeFilter = isset($_GET['type']) ? (array)$_GET['type'] : []; 
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$sort_by = isset($_GET['sort']) ? $_GET['sort'] : 'random';
// NEW: Check for wishlist filter
$show_wishlist = isset($_GET['show_wishlist']) && $_GET['show_wishlist'] == '1' && $is_logged_in;

// Build WHERE clause
$whereClauses = [];
// Fix: Handle both string (e.g., '8GB') and int (e.g., 8) based filters
if (!empty($storageFilter)) {
    $storageConditions = [];
    foreach ($storageFilter as $s) {
        $s_int = intval($s);
        $storageConditions[] = "'" . $conn->real_escape_string($s_int) . "'"; // '256'
        $storageConditions[] = "'" . $conn->real_escape_string($s_int . 'GB') . "'"; // '256GB'
        $storageConditions[] = "'" . $conn->real_escape_string($s_int . 'TB') . "'"; // '256TB' (for 1000)
    }
    $whereClauses[] = "di.storage IN (" . implode(",", $storageConditions) . ")";
}
if (!empty($ramFilter)) {
    $ramConditions = [];
     foreach ($ramFilter as $r) {
        $r_int = intval($r);
        $ramConditions[] = "'" . $conn->real_escape_string($r_int) . "'"; // '8'
        $ramConditions[] = "'" . $conn->real_escape_string($r_int . 'GB') . "'"; // '8GB'
    }
    $whereClauses[] = "di.ram IN (" . implode(",", $ramConditions) . ")";
}
if (!empty($brandFilter)) $whereClauses[] = "d.brand IN ('" . implode("','", array_map([$conn, 'real_escape_string'], $brandFilter)) . "')";
if (!empty($typeFilter)) {
    $whereClauses[] = "di.type IN ('" . implode("','", array_map([$conn, 'real_escape_string'], $typeFilter)) . "')";
}
$priceConditions = [];
foreach (['0-30000' => [0, 30000], '30000-50000' => [30000, 50000], '50000-100000' => [50000, 100000], '100000+' => [100000, PHP_INT_MAX]] as $range => $bounds) {
    if (in_array($range, $priceFilter)) {
        $priceConditions[] = "di.price BETWEEN {$bounds[0]} AND {$bounds[1]}";
    }
}
if (!empty($priceConditions)) $whereClauses[] = "(" . implode(" OR ", $priceConditions) . ")";
if (!empty($search)) {
    $searchTerms = array_filter(explode(' ', $search), function($term) {
        return strlen(trim($term)) > 0;
    });
    if (!empty($searchTerms)) {
        $searchConditions = [];
        foreach ($searchTerms as $term) {
            $term = $conn->real_escape_string($term);
            $searchConditions[] = "(d.brand LIKE '%{$term}%' OR d.model_name LIKE '%{$term}%')";
        }
        $whereClauses[] = "(" . implode(' AND ', $searchConditions) . ")";
    }
}

// NEW: Add wishlist filter
if ($show_wishlist) {
    if (!empty($user_wishlist)) {
        $whereClauses[] = "d.device_id IN (" . implode(",", $user_wishlist) . ")";
    } else {
        $whereClauses[] = "1 = 0"; // Force no results if wishlist is empty
    }
}


$whereSql = !empty($whereClauses) ? "WHERE " . implode(" AND ", $whereClauses) : "";

// Pagination
$limit = 15;
$page = max(1, isset($_GET['page']) ? intval($_GET['page']) : 1);
$offset = ($page - 1) * $limit;

// Count distinct (device_id, type) combinations
$count_sql = "SELECT COUNT(DISTINCT d.device_id, di.type) as total 
              FROM device d 
              LEFT JOIN device_info di ON d.device_id = di.device_id 
              LEFT JOIN device_scores ds ON d.device_id = ds.device_id 
              $whereSql";
$count_result = $conn->query($count_sql);
if (!$count_result) {
    log_error('Count query error: ' . $conn->error);
}
$total_rows = $count_result ? $count_result->fetch_assoc()['total'] ?? 0 : 0;
$total_pages = ceil($total_rows / $limit) ?: 1;

// NEW: Build ORDER BY clause based on sort parameter
$order_by_sql = "";
switch ($sort_by) {
    case 'price_asc':
        $order_by_sql = "ORDER BY min_price ASC";
        break;
    case 'price_desc':
        $order_by_sql = "ORDER BY min_price DESC";
        break;
    case 'spec_desc': // NEW
        $order_by_sql = "ORDER BY final_score DESC";
        break;
    case 'spec_asc': // NEW
        $order_by_sql = "ORDER BY final_score ASC";
        break;
    case 'in_stock':
        $order_by_sql = "ORDER BY is_in_stock DESC, RAND()";
        break;
    default: // 'random' or any other value
        $order_by_sql = "ORDER BY has_image ASC, RAND()";
}

// MODIFIED: Main SQL query includes new fields for sorting and price range
$sql = "SELECT 
            d.device_id, 
            d.model_name, 
            d.brand, 
            di.type, 
            ds.final_score,
            MIN(di.price) as min_price,
            MAX(di.price) as max_price,
            MAX(di.quantity > 0) as is_in_stock,
            (CASE WHEN EXISTS (SELECT 1 FROM images img WHERE img.device_id = d.device_id) THEN 1 ELSE 2 END) as has_image
        FROM device d
        LEFT JOIN device_info di ON d.device_id = di.device_id
        LEFT JOIN device_scores ds ON d.device_id = ds.device_id
        $whereSql
        GROUP BY d.device_id, di.type
        HAVING di.type IS NOT NULL
        $order_by_sql
        LIMIT $limit OFFSET $offset";
$result = $conn->query($sql);
if (!$result) {
    log_error('Device query error: ' . $conn->error);
}

// Fetch images for each device
$device_images = [];
if ($result && $result->num_rows > 0) {
    $result->data_seek(0);
    while ($row = $result->fetch_assoc()) {
        $device_id = $row['device_id'];
        if (!isset($device_images[$device_id])) { // Only fetch images once per device
            $image_sql = "SELECT image_name, image_data, color FROM images WHERE device_id = " . intval($device_id);
            $image_result = $conn->query($image_sql);
            if (!$image_result) {
                log_error('Image query error for device_id ' . $device_id . ': ' . $conn->error);
            }
            $device_images[$device_id] = $image_result ? $image_result->fetch_all(MYSQLI_ASSOC) : [];
        }
    }
}

// Fetch device configurations and check stock, keyed by (device_id + type)
$configs = [];
$stock_status = [];
if ($result && $result->num_rows > 0) {
    $result->data_seek(0);
    while ($row = $result->fetch_assoc()) {
        $device_id = $row['device_id'];
        $device_type = $row['type'];
        $card_key = $device_id . '_' . $device_type; // Compound key
        
        // Fetch configs ONLY for this specific device_id AND type
        $config_sql = "SELECT color, ram, storage, price, quantity FROM device_info WHERE device_id = " . intval($device_id) . " AND type = '" . $conn->real_escape_string($device_type) . "'";
        $config_result = $conn->query($config_sql);
        
        if (!$config_result) {
            log_error('Config query error for ' . $card_key . ': ' . $conn->error);
        }
        
        $configs[$card_key] = $config_result ? $config_result->fetch_all(MYSQLI_ASSOC) : [];
        
        $has_stock = false;
        foreach ($configs[$card_key] as $config) {
            if ($config['quantity'] > 0) {
                $has_stock = true;
                break;
            }
        }
        $stock_status[$card_key] = $has_stock;
    }
}

function buildPaginationUrl($page) {
    $params = $_GET;
    $params['page'] = $page;
    return '?' . http_build_query($params);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buy Phones - GadgetGo</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- NEW LOTTIE SCRIPT -->
    <script src="https://unpkg.com/@lottiefiles/lottie-player@latest/dist/lottie-player.js"></script>
    <style>
        :root {
            --primary-color: #60B5FF;
            --secondary-color: #AFDDFF;
            --accent-color: #3B82F6;
            --text-color: #333333;
            --bg-color: #f8fafc; /* Lighter page background */
            --highlight-color: #E6F0FA;
            --card-bg: #FFFFFF;
            --error-color: #FF4444;
            --success-color: #4CAF50;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--bg-color);
            color: var(--text-color);
            line-height: 1.6;
            padding-top: 80px; 
        }
        
        .header {
            background: var(--card-bg);
            padding: 20px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05); /* Softer shadow */
            position: fixed;
            top: 0;
            width: 100%;
            z-index: 1000;
            display: flex;
            justify-content: center;
        }

        .header-content {
            max-width: 1440px;
            width: 100%;
            margin: 0 auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .header a {
            color: var(--text-color);
            text-decoration: none;
            font-weight: 500;
            transition: color 0.3s ease;
            padding: 5px 10px;
        }

        .header a:hover {
            color: var(--primary-color);
        }

        .main-content {
            max-width: 1440px;
            margin: 40px auto 60px;
            padding: 0 20px;
        }

        .product-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 24px;
            transition: all 0.3s ease;
        }

        .product-grid.list-view {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .product-card {
            background: var(--card-bg);
            border-radius: 12px;
            padding: 24px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05); /* Softer shadow */
            border: 1px solid rgba(0, 0, 0, 0.05); /* Subtle border */
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            display: flex;
            flex-direction: column;
            animation: fadeInUp 0.5s ease forwards;
        }
        
        .product-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.07); /* Enhanced hover shadow */
        }

        .product-grid.list-view .product-card {
            flex-direction: row;
            align-items: center;
            padding: 15px;
            border-radius: 15px;
            background: var(--bg-color);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.06);
            margin-bottom: 20px;
            width: 100%;
            font-family: 'Poppins', sans-serif;
        }

        .product-grid.list-view .product-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 12px 30px rgba(59, 130, 246, 0.15);
        }

        .image-slider {
            width: 100%;
            height: 260px;
            position: relative;
            overflow: hidden;
            border-radius: 8px;
            margin-bottom: 16px;
            flex-shrink: 0;
        }

        .product-grid.list-view .image-slider {
            width: 200px;
            height: 200px;
            margin-right: 20px;
            margin-bottom: 0;
            border-radius: 10px;
        }

        .slider-images {
            display: flex;
            transition: transform 0.5s ease;
            width: 100%;
            height: 100%;
        }

        .slider-image {
            width: 100%;
            height: 260px;
            object-fit: contain;
            flex-shrink: 0;
        }

        .product-grid.list-view .slider-image {
            width: 200px;
            height: 200px;
        }

        .slider-nav {
            position: absolute;
            top: 50%;
            width: 100%;
            display: flex;
            justify-content: space-between;
            transform: translateY(-50%);
            padding: 0 8px;
        }

        .product-grid.list-view .slider-nav {
            padding: 0;
        }

        .slider-nav button {
            background: rgba(0, 0, 0, 0.4);
            color: white;
            border: none;
            padding: 8px;
            cursor: pointer;
            font-size: 14px;
            border-radius: 50%;
            transition: background 0.3s ease;
        }

        .slider-nav button:hover {
            background: var(--accent-color);
        }

        .slider-nav button:disabled {
            background: rgba(0, 0, 0, 0.2);
            cursor: not-allowed;
        }

        .product-details {
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .product-grid.list-view .product-details {
            max-width: 300px;
            padding-left: 20px;
        }

        .product-grid.list-view .product-details h2 {
            font-size: 1.25rem;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .config-container {
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 12px;
            padding-top: 16px;
        }

        .product-grid.list-view .config-container {
            padding-left: 20px;
            padding-top: 0;
        }

        .out-of-stock {
            color: var(--error-color);
            font-weight: 600;
            font-size: 14px;
            margin-bottom: 10px;
        }

        .filters {
            background: var(--card-bg);
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
            border: 1px solid rgba(0, 0, 0, 0.05);
            padding: 24px;
            width: 280px;
            align-self: flex-start; /* Keeps filters aligned */
        }

        .filter-btn {
            background: linear-gradient(135deg, var(--primary-color), var(--accent-color));
            color: white;
            transition: transform 0.2s ease, background 0.3s ease, box-shadow 0.3s ease;
            padding: 12px;
            border-radius: 8px;
            font-weight: 500;
            box-shadow: 0 4px 10px rgba(59, 130, 246, 0.2);
        }

        .filter-btn:hover {
            background: linear-gradient(135deg, var(--accent-color), var(--primary-color));
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(59, 130, 246, 0.3);
        }
        
        .controls-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            flex-wrap: wrap; /* Allow wrapping */
            gap: 1rem; /* Add gap for wrapping */
        }
        
        .controls-right {
            display: flex;
            align-items: center;
            flex-wrap: wrap; /* Allow wrapping */
            gap: 1rem;
        }
        
        .sort-container {
            display: flex;
            gap: 8px;
            align-items: center;
        }
        
        .sort-select {
            padding: 8px 12px;
            border-radius: 6px;
            border: 2px solid #E5E7EB;
            background: var(--card-bg);
            font-weight: 500;
            transition: all 0.3s ease;
            cursor: pointer;
        }
        
        .sort-select:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(96, 181, 255, 0.1);
        }
        
        .wishlist-toggle-btn {
            padding: 10px 16px;
            border: 2px solid #E5E7EB;
            border-radius: 6px;
            background: var(--card-bg);
            color: var(--text-color);
            font-weight: 500;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
        }
        
        .wishlist-toggle-btn .fa-heart {
            transition: all 0.3s ease;
        }
        
        .wishlist-toggle-btn:hover:not(:disabled) {
            border-color: var(--primary-color);
            color: var(--primary-color);
        }
        
        .wishlist-toggle-btn.active,
        .wishlist-toggle-btn.active:hover {
            border-color: var(--error-color);
            background-color: var(--highlight-color);
            color: var(--error-color);
        }
        
        .wishlist-toggle-btn.active .fa-heart {
            font-weight: 900; /* Solid */
            animation: pulseHeart 1.5s infinite ease-in-out;
        }
        
        .wishlist-toggle-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .view-toggle {
            display: flex;
            gap: 8px;
            background: var(--card-bg);
            padding: 8px;
            border-radius: 8px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.05);
        }

        .view-btn {
            padding: 8px 16px;
            border: none;
            border-radius: 6px;
            background: transparent;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 14px;
            font-weight: 500;
            color: var(--text-color);
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .view-btn.active {
            background: var(--highlight-color);
            color: var(--primary-color);
        }

        .view-btn:hover {
            background: var(--highlight-color);
            color: var(--primary-color);
        }

        .product-btn {
            background: linear-gradient(135deg, var(--primary-color), var(--accent-color));
            color: white;
            padding: 12px;
            border-radius: 8px;
            text-align: center;
            transition: all 0.3s ease;
            font-weight: 500;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            box-shadow: 0 4px 10px rgba(59, 130, 246, 0.2);
        }

        .product-btn:hover {
            background: linear-gradient(135deg, var(--accent-color), #2563EB);
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(59, 130, 246, 0.3);
        }

        .product-btn:disabled {
            background: #D1D5DB;
            color: #6B7280;
            cursor: not-allowed;
            opacity: 0.6;
            transform: none;
            box-shadow: none;
        }

        .info-btn {
            background: var(--secondary-color);
            color: var(--text-color);
            padding: 12px;
            border-radius: 8px;
            text-align: center;
            transition: all 0.3s ease;
            font-weight: 500;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .info-btn:hover {
            background: var(--primary-color);
            color: white;
        }

        .pagination a {
            background: var(--primary-color);
            color: white;
            padding: 8px 16px;
            border-radius: 6px;
            transition: all 0.3s ease;
            font-weight: 500;
        }

        .pagination a:hover {
            background: var(--accent-color);
            transform: translateY(-2px);
        }

        .pagination span {
            padding: 8px 16px;
            color: var(--text-color);
            font-weight: 500;
        }

        .config-section {
            margin-bottom: 15px;
        }

        .config-section label {
            display: block;
            font-weight: 600;
            color: var(--text-color);
            margin-bottom: 8px;
            font-size: 14px;
        }

        .box-container {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            justify-content: flex-start;
        }

        .config-box {
            padding: 6px 10px;
            margin: 3px;
            border: 2px solid #E5E7EB;
            border-radius: 8px;
            background: var(--card-bg);
            cursor: pointer;
            transition: all 0.2s ease-in-out;
            font-size: 12px;
            font-weight: 500;
            text-align: center;
            min-width: 50px;
        }

        .config-box.selected {
            border-color: var(--primary-color);
            background: var(--highlight-color);
            color: var(--primary-color);
            transform: scale(1.05);
            box-shadow: 0 2px 8px rgba(96, 181, 255, 0.3); /* Add shadow */
        }

        .config-box:not(.disabled):hover { /* Only hover if not disabled */
            border-color: var(--primary-color);
            background: var(--highlight-color);
            transform: translateY(-2px); /* Add hover lift */
        }

        .config-box.disabled {
            background: #F9FAFB; /* Lighter grey */
            color: #D1D5DB; /* Lighter text */
            border-color: #F3F4F6;
            cursor: not-allowed;
            opacity: 0.8;
        }
        
        .config-box[data-config-type="color"] {
            display: flex;
            align-items: center;
            gap: 6px;
            padding: 6px 10px;
        }

        .color-swatch {
            width: 14px;
            height: 14px;
            border-radius: 50%;
            border: 1px solid #D1D5DB;
            background-color: var(--color-value, #E5E7EB); /* Fallback */
            flex-shrink: 0;
        }

        .config-price {
            font-weight: 600;
            color: var(--text-color);
            margin: 10px 0;
            font-size: 16px;
            min-height: 1.5em; /* Prevent layout shift */
        }

        .search-container {
            position: relative;
            max-width: 500px;
            margin: 0 auto;
        }

        .search-bar input {
            transition: all 0.3s ease;
            padding: 12px;
            font-size: 16px;
        }

        .search-bar input:focus {
            box-shadow: 0 0 0 3px rgba(96, 181, 255, 0.1);
        }

        .search-bar button {
            background: var(--primary-color);
            transition: all 0.3s ease;
            padding: 12px 16px;
        }

        .search-bar button:hover {
            background: var(--accent-color);
        }

        .suggestions {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            background: var(--card-bg);
            border: 1px solid #E5E7EB;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            max-height: 200px;
            overflow-y: auto;
            z-index: 1000;
            display: none;
            margin-top: 4px;
        }

        .suggestions.active {
            display: block;
        }

        .suggestion-item {
            padding: 10px 16px;
            cursor: pointer;
            transition: all 0.2s ease;
            font-size: 14px;
        }

        .suggestion-item:hover {
            background: var(--highlight-color);
            color: var(--primary-color);
        }

        .popup-modal23 {
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.6);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .popup-modal23.active {
            display: flex;
            opacity: 1;
        }

        .popup-content {
            background: var(--card-bg);
            padding: 24px;
            border-radius: 12px;
            max-width: 500px;
            width: 90%;
            text-align: left;
            transform: scale(0.95);
            transition: transform 0.3s ease, opacity 0.3s ease;
            position: relative;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.2);
            opacity: 0;
        }

        .popup-content.active {
            transform: scale(1);
            opacity: 1;
        }

        .modal-close-btn {
            position: absolute;
            top: 12px;
            right: 12px;
            font-size: 18px;
            color: var(--text-color);
            cursor: pointer;
            transition: color 0.3s ease;
        }

        .modal-close-btn:hover {
            color: var(--primary-color);
        }

        .popup-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 16px;
        }

        .popup-header i {
            color: var(--primary-color);
            font-size: 24px;
        }

        .popup-header h3 {
            font-size: 20px;
            font-weight: 600;
            color: var(--text-color);
        }

        .popup-body {
            display: flex;
            gap: 16px;
            margin-bottom: 24px;
        }

        .popup-image {
            width: 120px;
            height: 120px;
            object-fit: contain;
            border-radius: 8px;
            border: 1px solid #E5E7EB;
        }

        .popup-details {
            flex: 1;
        }

        .popup-details h4 {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .popup-details p {
            font-size: 14px;
            color: #666;
            margin-bottom: 4px;
        }

        .popup-details .price {
            font-size: 16px;
            font-weight: 600;
            color: var(--primary-color);
            margin-top: 8px;
        }

        .popup-actions {
            display: flex;
            gap: 12px;
        }

        .error-message {
            color: var(--error-color);
            font-size: 14px;
            margin-bottom: 16px;
            text-align: center;
            display: none;
        }

        .filter-group {
            margin-bottom: 16px;
            border-bottom: 1px solid #E5E7EB;
            padding-bottom: 16px;
        }

        .filter-group h3 {
            cursor: pointer;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .filter-group-content {
            display: block;
        }
        
        .filter-group input[type="checkbox"] {
            border-radius: 0.25rem;
            accent-color: var(--accent-color);
            transition: all 0.2s ease;
        }
        .filter-group input[type="checkbox"]:focus {
            ring: 2px;
            ring-color: var(--primary-color);
        }

        .footer {
            background: var(--card-bg);
            padding: 20px;
            text-align: center;
            box-shadow: 0 -2px 4px rgba(0, 0, 0, 0.05);
            margin-top: 40px;
        }

        .score-meter-container {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-top: 8px;
        }

        .score-meter {
            position: relative;
            width: 60px;
            height: 60px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.1);
            border-radius: 50%;
        }

        .score-meter-bg {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            background: #E5E7EB;
            position: absolute;
            top: 0;
            left: 0;
        }

        .score-meter-fill {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            position: absolute;
            top: 0;
            left: 0;
            transition: background 0.3s ease;
        }

        .score-meter-text {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            font-size: 14px;
            font-weight: 600;
            font-family: 'Poppins', sans-serif;
            z-index: 1;
        }

        .score-label {
            font-size: 14px;
            font-weight: 600;
            color: var(--text-color);
            font-family: 'Poppins', sans-serif;
        }
        
        .product-btn.wishlist-btn {
            background: var(--card-bg);
            color: var(--text-color);
            border: 2px solid var(--secondary-color);
            padding: 10px; /* Make it slightly smaller */
            flex: 0 1 auto; /* Don't grow, just take content width + padding */
            min-width: 44px;
        }

        .product-btn.wishlist-btn:hover {
            background: var(--highlight-color);
            border-color: var(--primary-color);
            color: var(--primary-color);
        }

        /* NEW: Style for already wishlisted items */
        .product-btn.wishlist-btn.is-wishlisted,
        .product-btn.wishlist-btn.is-wishlisted:hover {
            background: var(--highlight-color);
            border-color: var(--error-color);
            color: var(--error-color);
        }
        
        .product-btn.wishlist-btn.is-wishlisted .fa-heart {
            font-weight: 900; /* Solid */
        }

        .product-btn.wishlist-btn:disabled {
            background: #F3F4F6;
            cursor: not-allowed;
            opacity: 0.6;
            border-color: #E5E7EB;
            color: #9CA3AF;
        }
        
        .product-btn.wishlist-btn .fa-heart {
            font-weight: 400; /* Regular heart */
            margin-right: 0; /* No margin when it's just an icon */
        }
        
        .product-btn.wishlist-btn:hover .fa-heart {
            font-weight: 900; /* Solid heart on hover */
        }
        
        .product-btn-group {
            display: flex;
            gap: 12px;
            margin-top: 12px;
        }

        .device-type-badge {
            background-color: var(--highlight-color);
            color: var(--primary-color);
            font-size: 12px;
            font-weight: 600;
            padding: 4px 10px;
            border-radius: 20px;
            text-transform: capitalize;
            display: inline-block;
            margin-bottom: 8px;
        }
        
        .toast-notification {
            position: fixed;
            bottom: 20px;
            left: 50%;
            transform: translateX(-50%) translateY(200%);
            background-color: var(--text-color);
            color: white;
            padding: 16px 24px;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            z-index: 2000;
            transition: transform 0.4s ease-in-out;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .toast-notification.show {
            transform: translateX(-50%) translateY(0);
        }
        
        .toast-notification.error {
            background-color: var(--error-color);
        }

        .toast-notification.success {
            background-color: var(--success-color);
        }

        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* NEW: Wishlist heart beat animation */
        @keyframes heartBeat {
          0% { transform: scale(1); }
          50% { transform: scale(1.4); }
          100% { transform: scale(1); }
        }
        .wishlist-btn.animate-heart .fa-heart {
            animation: heartBeat 0.4s ease-in-out;
        }
        
        @keyframes pulseHeart {
            0% { transform: scale(1); }
            50% { transform: scale(1.2); }
            100% { transform: scale(1); }
        }

        @media (max-width: 1024px) {
            .filters-products {
                flex-direction: column;
                gap: 16px;
            }

            .filters {
                width: 100%;
            }

            .product-grid {
                grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            }
        }

        @media (max-width: 768px) {
            body {
                padding-top: 70px; /* Adjust for smaller header */
            }
            
            .controls-container {
                flex-direction: column;
                align-items: stretch;
            }
            .controls-right {
                justify-content: space-between;
                width: 100%;
            }
            .sort-container {
                justify-content: space-between;
                width: 100%;
            }
            .sort-select {
                flex-grow: 1;
            }
            
            .wishlist-toggle-btn {
                width: 100%;
                justify-content: center;
            }

            .image-slider {
                height: 220px;
            }

            .slider-image {
                height: 220px;
            }

            .product-grid.list-view .image-slider {
                width: 150px;
                height: 150px;
                margin: 0 auto 15px;
                display: block;
            }

            .product-grid.list-view .slider-image {
                width: 150px;
                height: 150px;
            }

            .product-grid.list-view .product-card {
                flex-direction: column;
                align-items: flex-start;
                padding: 10px;
            }

            .product-grid.list-view .product-details {
                max-width: 100%;
                padding-left: 0;
            }

            .product-grid.list-view .config-container {
                padding-left: 0;
                width: 100%;
            }

            .config-box {
                min-width: 50px;
                font-size: 11px;
                padding: 6px;
            }

            .filter-group-content {
                display: none;
            }

            .filter-group.active .filter-group-content {
                display: block;
            }

            .filter-group h3::after {
                content: '\f078';
                font-family: 'Font Awesome 6 Free';
                font-weight: 900;
                font-size: 14px;
            }

            .filter-group.active h3::after {
                content: '\f077';
            }

            .popup-body {
                flex-direction: column;
                align-items: center;
                text-align: center;
            }

            .popup-image {
                margin-bottom: 16px;
            }

            .score-meter {
                width: 50px;
                height: 50px;
            }

            .score-meter-text {
                font-size: 12px;
            }

            .score-label {
                font-size: 12px;
            }
        }

        @media (max-width: 480px) {
            .main-content {
                padding: 0 15px;
            }
            
            .controls-right {
                flex-direction: column;
                align-items: stretch;
            }

            .search-container {
                max-width: 100%;
            }

            .search-bar input {
                font-size: 14px;
            }

            .search-bar button {
                padding: 10px;
            }

            .suggestions {
                width: 100%;
                max-width: 100%;
            }

            .product-grid {
                grid-template-columns: 1fr;
            }

            .product-card {
                padding: 16px;
            }

            .popup-content {
                padding: 16px;
            }

            .popup-actions {
                flex-direction: column;
            }

            .score-meter {
                width: 45px;
                height: 45px;
            }

            .score-meter-text {
                font-size: 11px;
            }

            .score-label {
                font-size: 11px;
            }
        }
    </style>
</head>
<body>
    
    <?php include 'header.php'; ?>

    <div class="main-content">
        <form method="GET" action="" id="filterForm">
            <!-- Hidden inputs to preserve filter state on sort -->
            <?php
            foreach ($storageFilter as $val) echo "<input type='hidden' name='storage[]' value='" . htmlspecialchars($val) . "'>";
            foreach ($ramFilter as $val) echo "<input type='hidden' name='ram[]' value='" . htmlspecialchars($val) . "'>";
            foreach ($priceFilter as $val) echo "<input type='hidden' name='price[]' value='" . htmlspecialchars($val) . "'>";
            foreach ($brandFilter as $val) echo "<input type='hidden' name='brand[]' value='" . htmlspecialchars($val) . "'>";
            foreach ($typeFilter as $val) echo "<input type='hidden' name='type[]' value='" . htmlspecialchars($val) . "'>";
            // We don't hide search, as it's in its own input
            ?>
            
            <div class="search-bar flex justify-center mb-8 search-container">
                <input type="text" name="search" id="searchInput" class="p-3 w-full border border-gray-300 rounded-l-lg focus:outline-none focus:ring-2 focus:ring-[var(--primary-color)]" placeholder="Search for phones" value="<?php echo htmlspecialchars($search); ?>" autocomplete="off">
                <button type="submit" class="p-3 text-white rounded-r-lg"><i class="fas fa-search"></i></button>
                <div id="suggestions" class="suggestions"></div>
            </div>
            
            <div class="filters-products flex gap-6">
                <div class="filters">
                    <h2 class="text-2xl font-bold text-center mb-6">Filters</h2>
                    <div class="filter-group">
                        <h3 class="text-lg font-semibold mb-2">Storage</h3>
                        <div class="filter-group-content">
                            <?php foreach ([64, 128, 256, 512, 1000] as $storage): ?>
                                <label class="flex items-center mb-2">
                                    <input type="checkbox" name="storage[]" value="<?php echo $storage; ?>" <?php echo in_array($storage, $storageFilter) ? 'checked' : ''; ?> class="mr-2 rounded">
                                    <?php echo $storage; ?> GB <?php if($storage == 1000) echo "(1TB)"; ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="filter-group">
                        <h3 class="text-lg font-semibold mb-2">RAM</h3>
                        <div class="filter-group-content">
                            <?php foreach ([6, 8, 12, 16, 18] as $ram): ?>
                                <label class="flex items-center mb-2">
                                    <input type="checkbox" name="ram[]" value="<?php echo $ram; ?>" <?php echo in_array($ram, $ramFilter) ? 'checked' : ''; ?> class="mr-2 rounded">
                                    <?php echo $ram; ?> GB
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <!-- NEW FILTER GROUP -->
                    <div class="filter-group">
                        <h3 class="text-lg font-semibold mb-2">Device Type</h3>
                        <div class="filter-group-content">
                            <?php foreach (['new', 'refurbished', 'upcoming'] as $type): ?>
                                <label class="flex items-center mb-2">
                                    <input type="checkbox" name="type[]" value="<?php echo $type; ?>" <?php echo in_array($type, $typeFilter) ? 'checked' : ''; ?> class="mr-2 rounded">
                                    <?php echo ucfirst($type); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="filter-group">
                        <h3 class="text-lg font-semibold mb-2">Price Range</h3>
                        <div class="filter-group-content">
                            <?php foreach (['0-30000' => '0 - 30,000', '30000-50000' => '30,000 - 50,000', '50000-100000' => '50,000 - 100,000', '100000+' => '100,000+'] as $value => $label): ?>
                                <label class="flex items-center mb-2">
                                    <input type="checkbox" name="price[]" value="<?php echo $value; ?>" <?php echo in_array($value, $priceFilter) ? 'checked' : ''; ?> class="mr-2 rounded">
                                    <?php echo $label; ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="filter-group">
                        <h3 class="text-lg font-semibold mb-2">Brand</h3>
                        <div class="filter-group-content">
                            <?php foreach (['Apple', 'Samsung', 'Oppo', 'Vivo', 'Mi', 'Google', 'OnePlus', 'Realme', 'Nokia', 'Sony', 'Asus', 'Motorola', 'Poco'] as $brand): ?>
                                <label class="flex items-center mb-2">
                                    <input type="checkbox" name="brand[]" value="<?php echo $brand; ?>" <?php echo in_array($brand, $brandFilter) ? 'checked' : ''; ?> class="mr-2 rounded">
                                    <?php echo $brand; ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="flex gap-4">
                        <button type="submit" class="filter-btn flex-1">Apply Filters</button>
                        <button type="button" onclick="resetFilters()" class="filter-btn flex-1">Reset</button>
                    </div>
                </div>
                <div class="products flex-1">
                    <!-- NEW: Controls Container for Title, Sort, and View -->
                    <div class="controls-container">
                        <h1 class="text-3xl font-bold">Devices</h1>
                        <div class="controls-right">
                            <!-- NEW: Wishlist Toggle Button -->
                            <button type="button" id="wishlistToggleBtn" class="wishlist-toggle-btn <?php echo $show_wishlist ? 'active' : ''; ?>" <?php echo !$is_logged_in ? 'disabled title="Login to see your wishlist"' : ''; ?>>
                                <i class="far fa-heart"></i>
                                <span>My Wishlist</span>
                            </button>
                            <div class="sort-container">
                                <label for="sort" class="text-sm font-medium">Sort by:</label>
                                <select name="sort" id="sort" class="sort-select" onchange="this.form.submit()">
                                    <option value="random" <?php echo ($sort_by == 'random') ? 'selected' : ''; ?>>Recommended</option>
                                    <option value="in_stock" <?php echo ($sort_by == 'in_stock') ? 'selected' : ''; ?>>In Stock</option>
                                    <option value="price_asc" <?php echo ($sort_by == 'price_asc') ? 'selected' : ''; ?>>Price: Low to High</option>
                                    <option value="price_desc" <?php echo ($sort_by == 'price_desc') ? 'selected' : ''; ?>>Price: High to Low</option>
                                    <!-- NEW SORT OPTIONS -->
                                    <option value="spec_desc" <?php echo ($sort_by == 'spec_desc') ? 'selected' : ''; ?>>Spec Score: High to Low</option>
                                    <option value="spec_asc" <?php echo ($sort_by == 'spec_asc') ? 'selected' : ''; ?>>Spec Score: Low to High</option>
                                </select>
                            </div>
                            <div class="view-toggle">
                                <button type="button" class="view-btn grid-view active" onclick="setView('grid')"><i class="fas fa-th"></i> Grid</button>
                                <button type="button" class="view-btn list-view" onclick="setView('list')"><i class="fas fa-list"></i> List</button>
                            </div>
                        </div>
                    </div>
                    
                    <div class="product-grid">
                        <?php
                        if ($result && $result->num_rows > 0) {
                            $result->data_seek(0);
                            while ($row = $result->fetch_assoc()) {
                                $device_id = $row['device_id'];
                                $device_type = $row['type'];
                                $card_key = $device_id . '_' . $device_type;
                                $final_score = $row['final_score'] ?? 0;
                                $percentage = min($final_score, 100);
                                $hue = ($final_score / 100) * 120;
                                $text_color = $final_score > 50 ? '#000000' : '#FFFFFF';
                                $is_out_of_stock = !$stock_status[$card_key];
                                $is_wishlisted = in_array($device_id, $user_wishlist);
                                $full_device_name = htmlspecialchars($row["brand"] . " " . $row["model_name"], ENT_QUOTES);
                                
                                // NEW: Price Range
                                $min_price = $row['min_price'];
                                $max_price = $row['max_price'];
                                $price_range_str = "Rs. " . number_format($min_price);
                                if ($min_price != $max_price) {
                                    $price_range_str .= " - Rs. " . number_format($max_price);
                                }

                                echo "<div class='product-card'>";
                                echo "<div class='image-slider' data-device-id='$device_id'>";
                                echo "<div class='slider-images'>";
                                $images = $device_images[$device_id] ?? [];
                                if (!empty($images)) {
                                    $default_image_set = false;
                                    foreach ($images as $image) {
                                        // NEW: Added data-color attribute
                                        echo "<img class='slider-image' src='data:image/jpeg;base64," . base64_encode($image['image_data']) . "' alt='" . htmlspecialchars($image['image_name']) . "' data-color='" . htmlspecialchars(strtolower($image['color'])) . "'>";
                                        $default_image_set = true;
                                    }
                                    if(!$default_image_set) {
                                         echo "<img class='slider-image' src='https://cdn.dribbble.com/userupload/22997131/file/original-3b5af7c7d9629dad2011138d569d7ca2.gif' alt='Default Image' data-color='default'>";
                                    }
                                } else {
                                    echo "<img class='slider-image' src='https://cdn.dribbble.com/userupload/22997131/file/original-3b5af7c7d9629dad2011138d569d7ca2.gif' alt='Default Image' data-color='default'>";
                                }
                                echo "</div>";
                                if (count($images) > 1) {
                                    echo "<div class='slider-nav'>";
                                    echo "<button type='button' class='prev' onclick='changeSlide(event, this, -1)'><i class='fas fa-chevron-left'></i></button>";
                                    echo "<button type='button' class='next' onclick='changeSlide(event, this, 1)'><i class='fas fa-chevron-right'></i></button>";
                                    echo "</div>";
                                }
                                echo "</div>";
                                echo "<div class='product-details'>";
                                echo "<h2 class='text-xl font-semibold'>$full_device_name</h2>";
                                echo "<div class='flex items-center gap-2'>";
                                echo "<span class='device-type-badge'>" . htmlspecialchars($device_type) . "</span>";
                                echo "</div>";
                                
                                echo "<div class='product-btn-group'>";
                                echo "<div class='score-meter-container'>";
                                echo "<div class='score-meter'>";
                                echo "<div class='score-meter-bg'></div>";
                                echo "<div class='score-meter-fill' style='background: conic-gradient(hsl(" . $hue . ", 100%, 50%) " . $percentage . "%, #E5E7EB 0);'></div>";
                                echo "<div class='score-meter-text' style='color: " . $text_color . ";'>" . round($final_score) . "%</div>";
                                echo "</div>";
                                echo "<p class='score-label'>Spec Score</p>";
                                echo "</div>";
                                echo "<button type='button' class='product-btn wishlist-btn " . ($is_wishlisted ? 'is-wishlisted' : '') . "' data-device-id='$device_id' data-device-name='$full_device_name' ";
                                if (!isset($_SESSION['user_id'])) echo 'disabled title="Login to add to wishlist"';
                                echo "><i class='" . ($is_wishlisted ? 'fas fa-heart' : 'far fa-heart') . "'></i></button>";
                                echo "</div>"; 
                                
                                if ($is_out_of_stock && $device_type != 'upcoming') {
                                    echo "<p class='out-of-stock'>Out of Stock</p>";
                                    // MODIFIED: Show price range even if out of stock
                                    echo "<div class='config-price' id='configPrice_$card_key' data-price-range='$price_range_str'>$price_range_str</div>";
                                    echo "<a href='full_info_popup.php?device_id=$device_id' class='info-btn mt-4'><i class='fas fa-info-circle'></i> Full Info</a>";
                                }
                                echo "</div>";
                                // MODIFIED: Show config for 'upcoming' devices even if stock is 0
                                if (!$is_out_of_stock || $device_type == 'upcoming') {
                                    echo "<div class='config-container'>";
                                    // MODIFIED: Show price range first
                                    echo "<div class='config-price' id='configPrice_$card_key' data-price-range='$price_range_str'>$price_range_str</div>";
                                    echo "<div class='config-section'>";
                                    echo "<label>Color</label>";
                                    echo "<div class='box-container' data-device-id='$device_id' data-device-type='$device_type' data-type='color'></div>";
                                    echo "</div>";
                                    echo "<div class='config-section'>";
                                    echo "<label>RAM</label>";
                                    echo "<div class='box-container' data-device-id='$device_id' data-device-type='$device_type' data-type='ram'></div>";
                                    echo "</div>";
                                    echo "<div class='config-section'>";
                                    echo "<label>Storage</label>";
                                    echo "<div class='box-container' data-device-id='$device_id' data-device-type='$device_type' data-type='storage'></div>";
                                    echo "</div>";
                                    echo "<div class='flex gap-4 mt-4'>";
                                    echo "<button type='button' class='product-btn flex-1 add-to-cart' data-device-id='$device_id' data-device-type='$device_type' data-device-name='$full_device_name' disabled><i class='fas fa-cart-plus'></i> <span>" . ($device_type == 'upcoming' ? 'Pre-Order' : 'Add to Cart') . "</span></button>";
                                    echo "</div>";
                                    echo "<a href='full_info_popup.php?device_id=$device_id' class='info-btn mt-2'><i class='fas fa-info-circle'></i> Full Info</a>";
                                    echo "</div>";
                                }
                                echo "</div>";
                            }
                        } else {
                             if ($show_wishlist) {
                                // NEW: Lottie animation for empty wishlist
                                echo "<div class='flex flex-col items-center justify-center text-center text-gray-500 py-10 col-span-full'>"; // col-span-full to take full width
                                echo '<lottie-player src="https://lottie.host/b0422c5a-f111-4322-8178-e4b706034f5d/y4ENTjMAsi.json" background="transparent" speed="1" style="width: 300px; height: 300px;" loop autoplay></lottie-player>';
                                echo "<p class='text-lg font-semibold'>Your wishlist is empty.</p>";
                                echo "<p class='text-sm'>Click the heart on any product to add it!</p>";
                                echo "</div>";
                            } else {
                                echo "<p class='text-center text-gray-600 col-span-full'>No devices found matching your criteria.</p>"; // col-span-full
                            }
                        }
                        ?>
                    </div>
                    <?php if ($total_pages > 1): // Only show pagination if more than one page ?>
                        <div class="pagination flex justify-center items-center gap-4 mt-8">
                            <?php if ($page > 1): ?>
                                <a href="<?php echo buildPaginationUrl($page - 1); ?>" class="pagination-link">Previous</a>
                            <?php endif; ?>
                            <span>Page <?php echo $page; ?> of <?php echo $total_pages; ?></span>
                            <?php if ($page < $total_pages): ?>
                                <a href="<?php echo buildPaginationUrl($page + 1); ?>" class="pagination-link">Next</a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>

    <div id="popupModal" class="popup-modal23">
        <div class="popup-content">
            <i class="fas fa-times modal-close-btn" onclick="closePopup(event)"></i>
            <div class="popup-header">
                <i class="fas fa-check-circle"></i>
                <h3>Added to Cart</h3>
            </div>
            <div class="error-message" id="errorMessage"></div>
            <div class="popup-body">
                <img id="popupImage" class="popup-image" src="" alt="Device Image">
                <div class="popup-details">
                    <h4 id="popupDeviceName"></h4>
                    <p id="popupColor"></p>
                    <p id="popupRam"></p>
                    <p id="popupStorage"></p>
                    <span class="price" id="popupPrice"></span>
                </div>
            </div>
            <div class="popup-actions">
                <a href="cart.php" class="product-btn flex-1">Go to Cart</a>
                <a href="#" class="product-btn flex-1" onclick="closePopup(event)">Continue Shopping</a>
            </div>
        </div>
    </div>

    <!-- Toast Notification -->
    <div id="toastNotification" class="toast-notification">
        <i class="fas fa-info-circle"></i>
        <span id="toastMessage"></span>
    </div>

    <?php include 'footer.php';?>

    <script>
        const configs = <?php echo json_encode($configs); ?>;
        const isWishlistFilterActive = <?php echo json_encode($show_wishlist); ?>;
        let toastTimeout;

        // NEW: Function to map color names to hex codes for swatches
        function getColorHex(colorName) {
            const colors = {
                'black': '#000000', 'white': '#FFFFFF', 'silver': '#C0C0C0', 'gray': '#808080',
                'red': '#FF0000', 'blue': '#0000FF', 'green': '#008000', 'yellow': '#FFFF00',
                'purple': '#800080', 'pink': '#FFC0CB', 'gold': '#FFD700', 'orange': '#FFA500',
                'titanium': '#878681', 'graphite': '#555555', 'sierra blue': '#69abce',
                'alpine green': '#004a00', 'midnight': '#001328', 'starlight': '#F8F3ED',
                'space black': '#4a4a4a', 'deep purple': '#52495b', 'natural titanium': '#bab5ab',
                'blue titanium': '#2f65a1', 'white titanium': '#f0f0f0', 'black titanium': '#4a4a4a',
                'hazel': '#8A9A8C', 'obsidian': '#1D1F21', 'porcelain': '#F3EFE9', 'sea': '#B4C5C5',
                'coral': '#FF7F50', 'mint': '#98FF98', 'lavender': '#E6E6FA', 'cream': '#FFFDD0',
                'graphite': '#555555', 'lilac': '#C8A2C8', 'navy': '#000080', 'sky blue': '#87CEEB',
                'rose gold': '#B76E79', 'bronze': '#CD7F32'
            };
            
            const lowerColor = colorName.toLowerCase();
            // Try direct match first
            if (colors[lowerColor]) return colors[lowerColor];
            
            // Try matching parts of the name
            for (const key in colors) {
                if (lowerColor.includes(key)) {
                    return colors[key];
                }
            }
            
            return '#E5E7EB'; // Default fallback
        }
        
        // NEW: Global function to update slider to a specific color/index
        function updateSliderImage(slider, color) {
            if (!slider) return;
            const sliderImages = slider.querySelector('.slider-images');
            const images = slider.querySelectorAll('.slider-image');
            if (!sliderImages || images.length === 0) return;
            
            const prevButton = slider.querySelector('.prev');
            const nextButton = slider.querySelector('.next');
            let newIndex = 0; // Default to first image

            if (color) {
                const targetImage = slider.querySelector(`.slider-image[data-color="${color.toLowerCase()}"]`);
                if (targetImage) {
                    newIndex = Array.from(images).indexOf(targetImage);
                }
            }
            
            if (newIndex === -1) newIndex = 0; // Fallback if image not found

            sliderImages.style.transform = `translateX(-${newIndex * 100}%)`;
            slider.dataset.currentIndex = newIndex; // Store current index

            if (prevButton && nextButton) {
                prevButton.disabled = (newIndex === 0);
                nextButton.disabled = (newIndex === images.length - 1);
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            console.log('DOM fully loaded');
            
            //Initialize configuration boxes for each card
            document.querySelectorAll('.product-card').forEach(card => {
                const deviceId = card.querySelector('.wishlist-btn')?.dataset.deviceId;
                if (!deviceId) return; // Skip if no device ID (e.g., in list view header)

                const configContainer = card.querySelector('.config-container');
                if (!configContainer) return; // Skip if out of stock
                
                const addButton = card.querySelector('.add-to-cart');
                const deviceType = addButton.dataset.deviceType;
                const cardKey = deviceId + '_' + deviceType;

                const deviceConfigs = configs[cardKey] || [];
                const colorContainer = card.querySelector(`.box-container[data-device-id="${deviceId}"][data-device-type="${deviceType}"][data-type="color"]`);
                const ramContainer = card.querySelector(`.box-container[data-device-id="${deviceId}"][data-device-type="${deviceType}"][data-type="ram"]`);
                const storageContainer = card.querySelector(`.box-container[data-device-id="${deviceId}"][data-device-type="${deviceType}"][data-type="storage"]`);
                const priceDisplay = card.querySelector(`#configPrice_${cardKey}`);

                if (!colorContainer) return; // Skip if containers not found

                const colors = [...new Set(deviceConfigs.map(c => c.color).filter(c => c))];
                const rams = [...new Set(deviceConfigs.map(c => c.ram).filter(r => r))];
                const storages = [...new Set(deviceConfigs.map(c => c.storage).filter(s => s))];

                let selectedColor = '';
                let selectedRam = '';
                let selectedStorage = '';

                function createConfigBox(text, type, value = text) {
                    const box = document.createElement('div');
                    box.className = 'config-box';
                    box.dataset.value = value;
                    box.dataset.configType = type; // Add this

                    if (type === 'color') {
                        const hex = getColorHex(value);
                        const swatch = document.createElement('span');
                        swatch.className = 'color-swatch';
                        swatch.style.backgroundColor = hex;
                        // Special case for white/light colors
                        if (hex === '#FFFFFF' || hex === '#F8F3ED' || hex === '#f0f0f0') {
                            swatch.style.borderColor = '#9CA3AF';
                        }
                        box.appendChild(swatch);
                        const textSpan = document.createElement('span');
                        textSpan.textContent = text;
                        box.appendChild(textSpan);
                    } else {
                        box.textContent = text;
                    }
                    
                    return box;
                }
                
                colors.forEach(color => {
                    const box = createConfigBox(color.charAt(0).toUpperCase() + color.slice(1), 'color', color);
                    colorContainer.appendChild(box);
                    
                    // Add listener HERE
                    box.addEventListener('click', () => {
                        if(box.classList.contains('disabled')) return;
                        
                        const slider = card.querySelector(`.image-slider[data-device-id="${deviceId}"]`);
                        const isDeselecting = box.classList.contains('selected');
                        
                        selectBox(box, 'color'); // This handles the selected/deselected logic
                        updateOptions(); // This updates price and other options

                        if (isDeselecting) {
                            updateSliderImage(slider, null); // Revert to first image
                        } else {
                            updateSliderImage(slider, box.dataset.value); // Go to color image
                        }
                    });
                });
                
                rams.forEach(ram => {
                    const box = createConfigBox(`${ram}`, 'ram', ram); // e.g., "8GB"
                    ramContainer.appendChild(box);
                    box.addEventListener('click', () => {
                        if(box.classList.contains('disabled')) return;
                        selectBox(box, 'ram');
                        updateOptions();
                    });
                });
                
                storages.forEach(storage => {
                    const box = createConfigBox(`${storage}`, 'storage', storage); // e.g., "256GB"
                    storageContainer.appendChild(box);
                    box.addEventListener('click', () => {
                        if(box.classList.contains('disabled')) return;
                        selectBox(box, 'storage');
                        updateOptions();
                    });
                });

                function selectBox(box, type) {
                    const container = box.parentElement;
                    // Check if the clicked box is already selected
                    const isAlreadySelected = box.classList.contains('selected');
                    
                    // Remove 'selected' from all boxes in this group
                    container.querySelectorAll('.config-box').forEach(b => b.classList.remove('selected'));
                    
                    // If it was not already selected, add 'selected' back to it
                    if (!isAlreadySelected) {
                        box.classList.add('selected');
                        if (type === 'color') selectedColor = box.dataset.value;
                        if (type === 'ram') selectedRam = box.dataset.value;
                        if (type === 'storage') selectedStorage = box.dataset.value;
                    } else {
                        // If it *was* selected, we just deselected it
                        if (type === 'color') selectedColor = '';
                        if (type === 'ram') selectedRam = '';
                        if (type === 'storage') selectedStorage = '';
                    }
                }

                function updateOptions() {
                    const defaultPriceRange = priceDisplay.dataset.priceRange;

                    // Update RAM options based on selectedColor
                    ramContainer.querySelectorAll('.config-box').forEach(box => {
                        const ram = box.dataset.value;
                        const isAvailable = !selectedColor || deviceConfigs.some(c => c.color === selectedColor && c.ram == ram);
                        box.classList.toggle('disabled', !isAvailable);
                        if (!isAvailable && box.classList.contains('selected')) {
                            box.classList.remove('selected');
                            selectedRam = '';
                        }
                    });

                    // Update Storage options based on selectedColor and selectedRam
                    storageContainer.querySelectorAll('.config-box').forEach(box => {
                        const storage = box.dataset.value;
                        const isAvailable = (!selectedColor && !selectedRam) || 
                                            (selectedColor && !selectedRam && deviceConfigs.some(c => c.color === selectedColor && c.storage == storage)) ||
                                            (!selectedColor && selectedRam && deviceConfigs.some(c => c.ram == selectedRam && c.storage == storage)) ||
                                            (selectedColor && selectedRam && deviceConfigs.some(c => c.color === selectedColor && c.ram == selectedRam && c.storage == storage));
                        
                        box.classList.toggle('disabled', !isAvailable);
                        if (!isAvailable && box.classList.contains('selected')) {
                            box.classList.remove('selected');
                            selectedStorage = '';
                        }
                    });

                    // Update Price and Button based on all selections
                    if (selectedColor && selectedRam && selectedStorage) {
                        const matchedConfig = deviceConfigs.find(c =>
                            c.color === selectedColor && c.ram == selectedRam && c.storage == selectedStorage
                        );
                        if (matchedConfig) {
                            priceDisplay.textContent = `Rs. ${parseFloat(matchedConfig.price).toLocaleString('en-IN')}`;
                            // MODIFIED: Check stock only if not 'upcoming'
                            const isOutOfStock = matchedConfig.quantity <= 0 && deviceType != 'upcoming';
                            addButton.disabled = isOutOfStock;
                            addButton.innerHTML = isOutOfStock ? 'Out of Stock' : (deviceType == 'upcoming' ? '<i class="fas fa-cart-plus"></i> Pre-Order' : '<i class="fas fa-cart-plus"></i> Add to Cart');
                        } else {
                            priceDisplay.textContent = 'Unavailable';
                            addButton.disabled = true;
                            addButton.innerHTML = '<i class="fas fa-cart-plus"></i> Add to Cart';
                        }
                    } else {
                        // REVERT TO PRICE RANGE if not all options are selected
                        priceDisplay.textContent = defaultPriceRange; 
                        addButton.disabled = true;
                        addButton.innerHTML = (deviceType == 'upcoming' ? '<i class="fas fa-cart-plus"></i> Pre-Order' : '<i class="fas fa-cart-plus"></i> Add to Cart');
                    }
                }

                addButton.addEventListener('click', (e) => {
                    e.preventDefault();
                    if (addButton.disabled) return;

                    const errorMessage = document.getElementById('errorMessage');
                    errorMessage.style.display = 'none';

                    const formData = new FormData();
                    formData.append('device_id', deviceId);
                    formData.append('device_type', deviceType); // Send device type
                    formData.append('device_name', addButton.dataset.deviceName);
                    formData.append('color', selectedColor);
                    formData.append('ram', selectedRam); // Send string (e.g., '8GB')
                    formData.append('storage', selectedStorage); // Send string (e.g., '256GB')
                    formData.append('add_to_cart', '1');

                    fetch(window.location.href, {
                        method: 'POST',
                        body: formData,
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    })
                    .then(response => {
                        if (!response.ok) throw new Error(`HTTP error! Status: ${response.status}`);
                        return response.text().then(text => {
                            try { return JSON.parse(text); } catch (e) {
                                console.error('Invalid JSON:', text);
                                throw new Error('Server returned invalid JSON');
                            }
                        });
                    })
                    .then(data => {
                        if (data.success) {
                            showCartModal(data.deviceName, data.color, data.ram, data.storage, data.price, data.image_src);
                        } else {
                            errorMessage.textContent = data.message || 'Failed to add to cart';
                            errorMessage.style.display = 'block';
                            showCartModal(null, null, null, null, null, null, true);
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        errorMessage.textContent = 'An error occurred: ' + error.message;
                        errorMessage.style.display = 'block';
                        showCartModal(null, null, null, null, null, null, true);
                    });
                });
            });

            // NEW: Global listener for all wishlist buttons
            document.querySelectorAll('.wishlist-btn').forEach(wishlistButton => {
                wishlistButton.addEventListener('click', (e) => {
                    e.preventDefault();
                    const currentButton = e.currentTarget; // Get the specific button that was clicked
                    
                    if (currentButton.disabled) {
                        showToast('You must be logged in to add to wishlist.', true);
                        return;
                    }

                    const deviceId = currentButton.dataset.deviceId;
                    const deviceName = currentButton.dataset.deviceName; // Get name from button
                    const formData = new FormData();
                    formData.append('device_id', deviceId);
                    formData.append('device_name', deviceName); // Send name to PHP
                    formData.append('add_to_wishlist', '1');

                    // Add animation class
                    currentButton.classList.add('animate-heart');

                    fetch(window.location.href, {
                        method: 'POST',
                        body: formData,
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            if (data.action === 'added') {
                                currentButton.classList.add('is-wishlisted');
                                currentButton.querySelector('i').className = 'fas fa-heart';
                                showToast(data.message, false); // Show full message from PHP
                            } else if (data.action === 'removed') {
                                currentButton.classList.remove('is-wishlisted');
                                currentButton.querySelector('i').className = 'far fa-heart';
                                showToast(data.message, false); // Show full message from PHP
                            }
                        } else {
                            showToast(data.message || 'Failed to save to wishlist.', true);
                        }
                    })
                    .catch(error => {
                        console.error('Wishlist Error:', error);
                        showToast('An error occurred. Please try again.', true);
                    })
                    .finally(() => {
                        // Remove animation class after it finishes
                        setTimeout(() => {
                            currentButton.classList.remove('animate-heart');
                        }, 400);
                    });
                });
            });
            
            // NEW: Wishlist Toggle Button Listener
            const wishlistToggleBtn = document.getElementById('wishlistToggleBtn');
            if (wishlistToggleBtn) {
                wishlistToggleBtn.addEventListener('click', (e) => {
                    e.preventDefault();
                    if (wishlistToggleBtn.disabled) return;
                    
                    const currentUrl = new URL(window.location.href);
                    
                    if (isWishlistFilterActive) {
                        // If it's active, we want to deactivate it
                        currentUrl.searchParams.delete('show_wishlist');
                    } else {
                        // If it's not active, we want to activate it
                        currentUrl.searchParams.set('show_wishlist', '1');
                    }
                    // Reload the page with the new query string
                    window.location.href = currentUrl.href;
                });
            }


            // Search suggestions
            const searchInput = document.getElementById('searchInput');
            const suggestionsDiv = document.getElementById('suggestions');
            let debounceTimeout;

            if (searchInput) {
                searchInput.addEventListener('input', () => {
                    clearTimeout(debounceTimeout);
                    debounceTimeout = setTimeout(() => {
                        const query = searchInput.value.trim();
                        if (query.length >= 1) {
                            // Use window.location.pathname to avoid sending existing query params
                            fetch(`${window.location.pathname}?search_suggestions=1&search=${encodeURIComponent(query)}`, {
                                headers: { 'X-Requested-With': 'XMLHttpRequest' }
                            })
                            .then(response => {
                                if (!response.ok) {
                                    throw new Error(`HTTP error! Status: ${response.status}`);
                                }
                                return response.text().then(text => {
                                    try {
                                        return JSON.parse(text);
                                    } catch (e) {
                                        console.error('Invalid JSON:', text);
                                        throw new Error('Server returned invalid JSON');
                                    }
                                });
                            })
                            .then(suggestions => {
                                suggestionsDiv.innerHTML = '';
                                if (Array.isArray(suggestions) && suggestions.length > 0) {
                                    suggestions.forEach(suggestion => {
                                        const div = document.createElement('div');
                                        div.className = 'suggestion-item';
                                        div.textContent = suggestion;
                                        div.addEventListener('click', () => {
                                            searchInput.value = suggestion;
                                            suggestionsDiv.innerHTML = '';
                                            suggestionsDiv.classList.remove('active');
                                            document.getElementById('filterForm').submit();
                                        });
                                        suggestionsDiv.appendChild(div);
                                    });
                                    suggestionsDiv.classList.add('active');
                                } else {
                                    suggestionsDiv.classList.remove('active');
                                }
                            })
                            .catch(error => {
                                console.error('Error fetching suggestions:', error);
                                suggestionsDiv.classList.remove('active');
                            });
                        } else {
                            suggestionsDiv.innerHTML = '';
                            suggestionsDiv.classList.remove('active');
                        }
                    }, 300);
                });
            }

            // Hide suggestions when clicking outside
            document.addEventListener('click', (e) => {
                if (searchInput && !searchInput.contains(e.target) && !suggestionsDiv.contains(e.target)) {
                    suggestionsDiv.innerHTML = '';
                    suggestionsDiv.classList.remove('active');
                }
            });

            // Initialize sliders
            document.querySelectorAll('.image-slider').forEach(slider => {
                const images = slider.querySelectorAll('.slider-image');
                if (images.length <= 1) return;
                const prevButton = slider.querySelector('.prev');
                const nextButton = slider.querySelector('.next');
                let currentIndex = 0;

                function updateSlider() {
                    const sliderImages = slider.querySelector('.slider-images');
                    sliderImages.style.transform = `translateX(-${currentIndex * 100}%)`;
                    if (prevButton) prevButton.disabled = currentIndex === 0;
                    if (nextButton) nextButton.disabled = currentIndex === images.length - 1;
                }

                if (prevButton) prevButton.addEventListener('click', (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    if (currentIndex > 0) {
                        currentIndex--;
                        updateSlider();
                    }
                });

                if (nextButton) nextButton.addEventListener('click', (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    if (currentIndex < images.length - 1) {
                        currentIndex++;
                        updateSlider();
                    }
                });

                updateSlider();
            });

            // View toggle functionality
            const productGrid = document.querySelector('.product-grid');
            const gridBtn = document.querySelector('.view-btn.grid-view');
            const listBtn = document.querySelector('.view-btn.list-view');

            function setView(view) {
                if (!productGrid) return;
                console.log('Setting view to:', view);
                productGrid.style.opacity = '0';
                setTimeout(() => {
                    if (view === 'grid') {
                        productGrid.classList.remove('list-view');
                        gridBtn.classList.add('active');
                        listBtn.classList.remove('active');
                    } else {
                        productGrid.classList.add('list-view');
                        listBtn.classList.add('active');
                        gridBtn.classList.remove('active');
                    }
                    productGrid.style.opacity = '1';
                    console.log('Product grid classes:', productGrid.classList.toString());
                    window.dispatchEvent(new Event('resize'));
                }, 150);
                localStorage.setItem('viewMode', view);
                console.log('View mode saved:', view);
            }

            // Load saved view preference
            const savedView = localStorage.getItem('viewMode') || 'grid';
            if (gridBtn && listBtn) {
                console.log('Loaded view mode:', savedView);
                setView(savedView);
                // Ensure buttons are clickable
                gridBtn.addEventListener('click', (e) => { e.preventDefault(); setView('grid'); });
                listBtn.addEventListener('click', (e) => { e.preventDefault(); setView('list'); });
            }

            // Filter group toggle for mobile
            document.querySelectorAll('.filter-group h3').forEach(header => {
                header.addEventListener('click', () => {
                    if (window.innerWidth <= 768) {
                        const group = header.parentElement;
                        group.classList.toggle('active');
                    }
                });
            });
        });

        function changeSlide(event, button, direction) {
            event.preventDefault();
            event.stopPropagation();
            const slider = button.closest('.image-slider');
            const images = slider.querySelectorAll('.slider-image');
            let currentIndex = parseInt(slider.dataset.currentIndex || 0);
            currentIndex += direction;
            if (currentIndex < 0) currentIndex = 0;
            if (currentIndex >= images.length) currentIndex = images.length - 1;
            
            // Use the global function to update slider
            updateSliderImage(slider, images[currentIndex].dataset.color);
        }

        function showCartModal(deviceName, color, ram, storage, price, imageSrc, isError = false) {
            const modal = document.getElementById('popupModal');
            const content = modal.querySelector('.popup-content');
            const errorMessage = document.getElementById('errorMessage');
            const popupHeader = modal.querySelector('.popup-header');
            const popupBody = modal.querySelector('.popup-body');
            const popupActions = modal.querySelector('.popup-actions');

            if (isError) {
                popupHeader.innerHTML = '<i class="fas fa-exclamation-circle" style="color: var(--error-color);"></i><h3>Error</h3>';
                popupBody.style.display = 'none';
                popupActions.style.display = 'flex';
                popupActions.innerHTML = '<a href="#" class="product-btn flex-1" onclick="closePopup(event)">Close</a>';
            } else {
                popupHeader.innerHTML = '<i class="fas fa-check-circle"></i><h3>Added to Cart</h3>';
                popupBody.style.display = 'flex';
                popupActions.style.display = 'flex';
                popupActions.innerHTML = `
                    <a href="cart.php" class="product-btn flex-1">Go to Cart</a>
                    <a href="#" class="product-btn flex-1" onclick="closePopup(event)">Continue Shopping</a>
                `;
                document.getElementById('popupDeviceName').textContent = deviceName;
                document.getElementById('popupColor').textContent = `Color: ${color.charAt(0).toUpperCase() + color.slice(1)}`;
                document.getElementById('popupRam').textContent = `RAM: ${ram}`;
                document.getElementById('popupStorage').textContent = `Storage: ${storage}`;
                document.getElementById('popupPrice').textContent = `Rs. ${parseFloat(price).toLocaleString('en-IN')}`;
                document.getElementById('popupImage').src = imageSrc;
            }

            modal.classList.add('active');
            setTimeout(() => {
                content.classList.add('active');
            }, 10);
        }

        function closePopup(event) {
            event.preventDefault();
            event.stopPropagation();
            const modal = document.getElementById('popupModal');
            const content = modal.querySelector('.popup-content');
            if (modal) {
                content.classList.remove('active');
                setTimeout(() => {
                    modal.classList.remove('active');
                    document.getElementById('errorMessage').style.display = 'none';
                }, 300);
            }
        }

        // Function to show toast notifications
        function showToast(message, isError = false) {
            const toast = document.getElementById('toastNotification');
            const toastMessage = document.getElementById('toastMessage');
            const toastIcon = toast.querySelector('i');
            
            if (toastTimeout) {
                clearTimeout(toastTimeout);
            }

            toastMessage.textContent = message;
            toast.classList.remove('success', 'error');

            if (isError) {
                toast.classList.add('error');
                toastIcon.className = 'fas fa-exclamation-circle';
            } else {
                toast.classList.add('success');
                toastIcon.className = 'fas fa-check-circle';
            }
            
            toast.classList.add('show');

            toastTimeout = setTimeout(() => {
                toast.classList.remove('show');
            }, 3000);
        }

        function resetFilters() {
            // Get the current URL without any query parameters
            const baseUrl = window.location.href.split('?')[0];
            // Redirect to the base URL, forcing a reset
            window.location.href = baseUrl;
        }
    </script>
</body>
</html>
<?php $conn->close(); ?>