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

// Include the database connection file
include 'db.php';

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
        ob_clean(); 
        $device_id = isset($_POST['device_id']) ? intval($_POST['device_id']) : 0;
        $device_type = isset($_POST['device_type']) ? trim($_POST['device_type']) : '';
        $deviceName = isset($_POST['device_name']) ? trim($_POST['device_name']) : 'Unknown Device';
        $config = [
            'color' => isset($_POST['color']) ? trim($_POST['color']) : '',
            'ram' => isset($_POST['ram']) ? trim($_POST['ram']) : '',
            'storage' => isset($_POST['storage']) ? trim($_POST['storage']) : ''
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
        if (!$stmt) throw new Exception('Failed to prepare stock query: ' . $conn->error);
        
        $stmt->bind_param("issss", $device_id, $config['color'], $config['ram'], $config['storage'], $device_type);
        if (!$stmt->execute()) throw new Exception('Failed to execute stock query: ' . $stmt->error);
        
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stock = $row['quantity'] ?? 0;
        $price = $row['price'] ?? 0;
        $stmt->close();

        // Check stock strictly unless it's an upcoming item (pre-order)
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

        $ram_str = $config['ram'];
        $storage_str = $config['storage'];

        // Check if user is logged in
        if (isset($_SESSION['user_id'])) {
            $user_id = intval($_SESSION['user_id']);
            
            $cart_sql = "INSERT INTO cart_items (user_id, device_id, color, ram, storage, quantity) 
                         VALUES (?, ?, ?, ?, ?, 1) 
                         ON DUPLICATE KEY UPDATE quantity = quantity + 1";
            $stmt_cart = $conn->prepare($cart_sql);
            if (!$stmt_cart) throw new Exception('Failed to prepare cart query: ' . $conn->error);
            
            $stmt_cart->bind_param("iisss", $user_id, $device_id, $config['color'], $ram_str, $storage_str);
            if (!$stmt_cart->execute()) throw new Exception('Failed to save to cart: ' . $stmt_cart->error);
            
            $stmt_cart->close();

        } else {
            // User not logged in - fall back to session cart
            if (!isset($_SESSION['cart'])) {
                $_SESSION['cart'] = [];
            }
            
            $cart_key_config = ['color' => $config['color'], 'ram' => $ram_str, 'storage' => $storage_str];
            $cart_key = $device_id . '_' . md5(serialize($cart_key_config));

            if (isset($_SESSION['cart'][$cart_key])) {
                $_SESSION['cart'][$cart_key]['quantity'] += 1;
            } else {
                $_SESSION['cart'][$cart_key] = [
                    'device_id' => $device_id,
                    'device_name' => $deviceName,
                    'config' => $cart_key_config,
                    'quantity' => 1
                ];
            }
        }

        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'deviceName' => $deviceName,
            'color' => $config['color'],
            'ram' => $config['ram'],
            'storage' => $config['storage'],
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
        ob_clean();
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
$show_wishlist = isset($_GET['show_wishlist']) && $_GET['show_wishlist'] == '1' && $is_logged_in;

// Build WHERE clause
$whereClauses = [];
if (!empty($storageFilter)) {
    $storageConditions = [];
    foreach ($storageFilter as $s) {
        $s_int = intval($s);
        $storageConditions[] = "'" . $conn->real_escape_string($s_int) . "'";
        $storageConditions[] = "'" . $conn->real_escape_string($s_int . 'GB') . "'";
        $storageConditions[] = "'" . $conn->real_escape_string($s_int . 'TB') . "'";
    }
    $whereClauses[] = "di.storage IN (" . implode(",", $storageConditions) . ")";
}
if (!empty($ramFilter)) {
    $ramConditions = [];
     foreach ($ramFilter as $r) {
        $r_int = intval($r);
        $ramConditions[] = "'" . $conn->real_escape_string($r_int) . "'";
        $ramConditions[] = "'" . $conn->real_escape_string($r_int . 'GB') . "'";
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

// Add wishlist filter
if ($show_wishlist) {
    if (!empty($user_wishlist)) {
        $whereClauses[] = "d.device_id IN (" . implode(",", $user_wishlist) . ")";
    } else {
        $whereClauses[] = "1 = 0"; 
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

// Build ORDER BY clause
$order_by_sql = "";
switch ($sort_by) {
    case 'price_asc': $order_by_sql = "ORDER BY min_price ASC"; break;
    case 'price_desc': $order_by_sql = "ORDER BY min_price DESC"; break;
    case 'spec_desc': $order_by_sql = "ORDER BY final_score DESC"; break;
    case 'spec_asc': $order_by_sql = "ORDER BY final_score ASC"; break;
    case 'in_stock': $order_by_sql = "ORDER BY is_in_stock DESC, RAND()"; break;
    default: $order_by_sql = "ORDER BY has_image ASC, RAND()";
}

// Main SQL query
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
        if (!isset($device_images[$device_id])) {
            $image_sql = "SELECT image_name, image_data, color FROM images WHERE device_id = " . intval($device_id);
            $image_result = $conn->query($image_sql);
            $device_images[$device_id] = $image_result ? $image_result->fetch_all(MYSQLI_ASSOC) : [];
        }
    }
}

// Fetch device configurations and check stock
$configs = [];
$stock_status = [];
if ($result && $result->num_rows > 0) {
    $result->data_seek(0);
    while ($row = $result->fetch_assoc()) {
        $device_id = $row['device_id'];
        $device_type = $row['type'];
        $card_key = $device_id . '_' . $device_type;
        
        $config_sql = "SELECT color, ram, storage, price, quantity FROM device_info WHERE device_id = " . intval($device_id) . " AND type = '" . $conn->real_escape_string($device_type) . "'";
        $config_result = $conn->query($config_sql);
        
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Shop Phones | GadgetGo</title>
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">
    <!-- Lottie -->
    <script src="https://unpkg.com/@lottiefiles/lottie-player@latest/dist/lottie-player.js"></script>

    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#2563EB', // Stronger blue
                        secondary: '#EFF6FF',
                        accent: '#3B82F6',
                        dark: '#111827',
                        light: '#F3F4F6',
                        surface: '#FFFFFF'
                    },
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                        display: ['Poppins', 'sans-serif'],
                    },
                    boxShadow: {
                        'soft': '0 4px 20px -2px rgba(0, 0, 0, 0.05)',
                        'hover': '0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.01)',
                    }
                }
            }
        }
    </script>
    <style>
        /* Custom Scrollbar */
        ::-webkit-scrollbar { width: 8px; }
        ::-webkit-scrollbar-track { background: #f1f1f1; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

        body { background-color: #F8FAFC; color: #1E293B; }
        
        /* Smooth transitions */
        .transition-all-300 { transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }

        /* Product Card Styles */
        .product-card {
            display: flex;
            flex-direction: column;
            background: white;
            border-radius: 16px;
            overflow: hidden;
            border: 1px solid #F1F5F9;
            transition: all 0.3s ease;
        }
        .product-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.08);
            border-color: transparent;
        }

        /* --- LIST VIEW LAYOUT STYLES --- */
        .list-view-active .product-card {
            flex-direction: column; /* Mobile first: Stacked */
        }
        @media (min-width: 768px) {
            .list-view-active .product-card {
                flex-direction: row; /* Desktop: Horizontal */
                align-items: stretch;
            }
            .list-view-active .image-slider {
                width: 320px; /* Fixed width for image container on desktop */
                flex-shrink: 0;
                height: auto;
            }
            .list-view-active .product-details-container {
                flex-grow: 1;
                border-left: 1px solid #F1F5F9;
                /* Added padding to prevent overlap with absolute heart icon */
                padding-right: 48px; 
            }
        }

        /* Variant Option - List Style */
        .variant-option {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 10px 12px;
            border: 1px solid #E2E8F0;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s ease;
            margin-bottom: 6px;
            background: #fff;
        }
        .variant-option:hover:not(.disabled) {
            border-color: #94A3B8;
            background: #F8FAFC;
        }
        .variant-option.selected {
            background-color: #EFF6FF;
            border-color: #2563EB;
            box-shadow: 0 0 0 1px #2563EB;
        }
        .variant-option.disabled {
            opacity: 0.6;
            background: #F8FAFC;
            border-color: #E2E8F0;
        }
        .variant-info {
            display: flex;
            align-items: center;
            font-size: 0.85rem;
            color: #334155;
            font-weight: 500;
        }
        .variant-price {
            font-size: 0.9rem;
            font-weight: 700;
            color: #2563EB;
        }
        .variant-separator {
            margin: 0 6px;
            color: #CBD5E1;
        }
        .variants-scroll-container {
            max-height: 160px; /* Limit height for many variants */
            overflow-y: auto;
            padding-right: 4px;
        }
        .variants-scroll-container::-webkit-scrollbar {
            width: 4px;
        }

        .color-dot-small {
            width: 14px;
            height: 14px;
            border-radius: 50%;
            border: 1px solid #E2E8F0;
            margin-right: 10px;
            flex-shrink: 0;
        }
        
        .variant-thumb {
            width: 32px;
            height: 32px;
            object-fit: contain;
            margin-right: 10px;
            border-radius: 4px;
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            padding: 2px;
        }
        
        /* Wishlist Heart Animation */
        @keyframes heartPop {
            0% { transform: scale(1); }
            50% { transform: scale(1.3); }
            100% { transform: scale(1); }
        }
        .wishlist-btn.animate-heart i { animation: heartPop 0.4s ease-out; }
        .wishlist-btn.is-wishlisted i { color: #EF4444; font-weight: 900; }
        .wishlist-btn:hover i { color: #EF4444; transform: scale(1.1); }

        /* Search Suggestions */
        .suggestions-dropdown {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            background: white;
            border-radius: 0 0 12px 12px;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1);
            z-index: 50;
            border: 1px solid #E2E8F0;
            border-top: none;
            overflow: hidden;
            display: none;
        }
        .suggestions-dropdown.active { display: block; }
        .suggestion-item {
            padding: 12px 16px;
            cursor: pointer;
            transition: background 0.2s;
        }
        .suggestion-item:hover { background-color: #F8FAFC; color: #2563EB; }

        /* Mobile Filter Drawer */
        .mobile-filter-drawer {
            position: fixed;
            inset: 0;
            z-index: 2000;
            transform: translateX(-100%);
            transition: transform 0.3s ease-in-out;
        }
        .mobile-filter-drawer.open { transform: translateX(0); }
        .drawer-backdrop {
            position: absolute;
            inset: 0;
            background: rgba(0,0,0,0.5);
            opacity: 0;
            transition: opacity 0.3s;
        }
        .mobile-filter-drawer.open .drawer-backdrop { opacity: 1; }

        /* Score Meter */
        .score-ring { transform: rotate(-90deg); transform-origin: 50% 50%; }
        .score-ring-circle { transition: stroke-dashoffset 0.35s; transform: rotate(-90deg); transform-origin: 50% 50%; }

        /* Slider Navigation */
        .slider-nav-btn {
            opacity: 0;
            transform: scale(0.9);
            transition: all 0.2s ease;
        }
        .product-card:hover .slider-nav-btn {
            opacity: 1;
            transform: scale(1);
        }
        .slider-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background-color: #CBD5E1;
            transition: all 0.2s;
        }
        .slider-dot.active {
            width: 18px;
            background-color: #3B82F6;
            border-radius: 4px;
        }

        /* Controls Bar - Mobile Scroll Hide */
        #mobileControlsBar {
            transition: transform 0.3s ease-in-out;
        }
        .hide-nav {
            transform: translateY(-120%);
        }
    </style>
</head>
<body class="flex flex-col min-h-screen">

    <?php include 'header.php'; ?>

    <!-- Main Content Wrapper -->
    <main class="flex-grow w-full max-w-[1440px] mx-auto px-4 md:px-6 py-6 md:py-8">
        
        <!-- Search & Mobile Actions -->
        <form method="GET" action="" id="filterForm" class="flex flex-col h-full">
            <!-- Hidden inputs to preserve filter state -->
            <?php
            foreach ($storageFilter as $val) echo "<input type='hidden' name='storage[]' value='" . htmlspecialchars($val) . "'>";
            foreach ($ramFilter as $val) echo "<input type='hidden' name='ram[]' value='" . htmlspecialchars($val) . "'>";
            foreach ($priceFilter as $val) echo "<input type='hidden' name='price[]' value='" . htmlspecialchars($val) . "'>";
            foreach ($brandFilter as $val) echo "<input type='hidden' name='brand[]' value='" . htmlspecialchars($val) . "'>";
            foreach ($typeFilter as $val) echo "<input type='hidden' name='type[]' value='" . htmlspecialchars($val) . "'>";
            // Keep wishlist state if active, but handled via JS for toggling
            if ($show_wishlist) echo "<input type='hidden' name='show_wishlist' value='1'>";
            ?>

            <!-- Top Search Bar -->
            <div class="relative w-full max-w-2xl mx-auto mb-8 z-30">
                <div class="relative flex items-center">
                    <input type="text" name="search" id="searchInput" 
                           class="w-full pl-12 pr-12 py-3.5 rounded-full border border-gray-200 shadow-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent transition-all-300"
                           placeholder="Search brands, models..." value="<?php echo htmlspecialchars($search); ?>" autocomplete="off">
                    <div class="absolute left-4 text-gray-400"><i class="fas fa-search"></i></div>
                    
                    <?php if(!empty($search)): ?>
                    <a href="buy_p.php" class="absolute right-12 text-gray-400 hover:text-gray-600 p-2" title="Clear Search">
                        <i class="fas fa-times"></i>
                    </a>
                    <?php endif; ?>

                    <button type="submit" class="absolute right-2 bg-primary text-white p-2 rounded-full hover:bg-blue-700 transition-colors w-9 h-9 flex items-center justify-center">
                        <i class="fas fa-arrow-right text-sm"></i>
                    </button>
                </div>
                <div id="suggestions" class="suggestions-dropdown"></div>
            </div>

            <!-- Page Layout: Grid with Sidebar -->
            <div class="flex flex-col lg:flex-row gap-8 relative">
                
                <!-- Desktop Sidebar (Sticky) -->
                <aside class="hidden lg:block w-72 flex-shrink-0">
                    <div class="bg-white rounded-2xl shadow-soft p-6 sticky top-24 border border-gray-100">
                        <div class="flex justify-between items-center mb-6">
                            <h2 class="font-display font-bold text-xl text-dark">Filters</h2>
                            <button type="button" onclick="resetFilters()" class="text-sm text-primary hover:underline font-medium">Reset</button>
                        </div>
                        
                        <!-- Filter Groups -->
                        <div class="space-y-6">
                            <!-- Type -->
                            <div>
                                <h3 class="font-semibold text-gray-700 mb-3 text-sm uppercase tracking-wider">Condition</h3>
                                <div class="space-y-2">
                                    <?php foreach (['new', 'refurbished', 'upcoming'] as $type): ?>
                                        <label class="flex items-center group cursor-pointer">
                                            <input type="checkbox" name="type[]" value="<?php echo $type; ?>" <?php echo in_array($type, $typeFilter) ? 'checked' : ''; ?> 
                                                   class="w-5 h-5 rounded border-gray-300 text-primary focus:ring-primary transition cursor-pointer">
                                            <span class="ml-3 text-gray-600 group-hover:text-primary transition-colors capitalize"><?php echo ucfirst($type); ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <hr class="border-gray-100">

                            <!-- Brand -->
                            <div>
                                <h3 class="font-semibold text-gray-700 mb-3 text-sm uppercase tracking-wider">Brands</h3>
                                <div class="space-y-2 max-h-48 overflow-y-auto pr-2 custom-scrollbar">
                                    <?php foreach (['Apple', 'Samsung', 'Oppo', 'Vivo', 'Mi', 'Google', 'OnePlus', 'Realme', 'Nokia', 'Sony', 'Asus', 'Motorola', 'Poco'] as $brand): ?>
                                        <label class="flex items-center group cursor-pointer">
                                            <input type="checkbox" name="brand[]" value="<?php echo $brand; ?>" <?php echo in_array($brand, $brandFilter) ? 'checked' : ''; ?> 
                                                   class="w-5 h-5 rounded border-gray-300 text-primary focus:ring-primary transition cursor-pointer">
                                            <span class="ml-3 text-gray-600 group-hover:text-primary transition-colors"><?php echo $brand; ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <hr class="border-gray-100">

                            <!-- Price -->
                            <div>
                                <h3 class="font-semibold text-gray-700 mb-3 text-sm uppercase tracking-wider">Price</h3>
                                <div class="space-y-2">
                                    <?php foreach (['0-30000' => 'Under ₹30k', '30000-50000' => '₹30k - ₹50k', '50000-100000' => '₹50k - ₹1L', '100000+' => 'Above ₹1L'] as $value => $label): ?>
                                        <label class="flex items-center group cursor-pointer">
                                            <input type="checkbox" name="price[]" value="<?php echo $value; ?>" <?php echo in_array($value, $priceFilter) ? 'checked' : ''; ?> 
                                                   class="w-5 h-5 rounded border-gray-300 text-primary focus:ring-primary transition cursor-pointer">
                                            <span class="ml-3 text-gray-600 group-hover:text-primary transition-colors"><?php echo $label; ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            
                            <!-- Storage & RAM -->
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <h3 class="font-semibold text-gray-700 mb-3 text-sm uppercase tracking-wider">Storage</h3>
                                    <?php foreach ([64, 128, 256, 512, 1000] as $s): ?>
                                    <label class="flex items-center mb-1 cursor-pointer">
                                        <input type="checkbox" name="storage[]" value="<?php echo $s; ?>" <?php echo in_array($s, $storageFilter) ? 'checked' : ''; ?> class="rounded text-primary border-gray-300">
                                        <span class="ml-2 text-sm text-gray-600"><?php echo $s == 1000 ? '1TB' : $s.'GB'; ?></span>
                                    </label>
                                    <?php endforeach; ?>
                                </div>
                                <div>
                                    <h3 class="font-semibold text-gray-700 mb-3 text-sm uppercase tracking-wider">RAM</h3>
                                    <?php foreach ([6, 8, 12, 16] as $r): ?>
                                    <label class="flex items-center mb-1 cursor-pointer">
                                        <input type="checkbox" name="ram[]" value="<?php echo $r; ?>" <?php echo in_array($r, $ramFilter) ? 'checked' : ''; ?> class="rounded text-primary border-gray-300">
                                        <span class="ml-2 text-sm text-gray-600"><?php echo $r.'GB'; ?></span>
                                    </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <button type="submit" class="w-full py-3 bg-dark text-white rounded-xl font-medium hover:bg-black transition-colors shadow-lg shadow-gray-200">
                                Apply Filters
                            </button>
                        </div>
                    </div>
                </aside>

                <!-- Mobile Filter Drawer -->
                <div id="mobileFilterDrawer" class="mobile-filter-drawer lg:hidden">
                    <div class="drawer-backdrop" onclick="toggleMobileFilter()"></div>
                    <div class="absolute inset-y-0 left-0 w-[85%] max-w-sm bg-white shadow-2xl overflow-y-auto z-10 flex flex-col">
                        <!-- Drawer Header -->
                        <div class="sticky top-0 bg-white z-20 px-6 py-4 border-b border-gray-100 flex justify-between items-center">
                            <h2 class="font-display font-bold text-xl text-dark">Filters</h2>
                            <button type="button" onclick="toggleMobileFilter()" class="w-8 h-8 flex items-center justify-center rounded-full bg-gray-50 text-gray-500 hover:bg-gray-100"><i class="fas fa-times"></i></button>
                        </div>
                        
                        <!-- Filter Content -->
                        <div class="p-6 space-y-8 flex-grow">
                            <!-- Type -->
                            <div>
                                <h3 class="font-bold text-gray-900 mb-3">Condition</h3>
                                <div class="flex flex-wrap gap-2">
                                    <?php foreach (['new', 'refurbished', 'upcoming'] as $type): ?>
                                        <label class="cursor-pointer">
                                            <input type="checkbox" name="type[]" value="<?php echo $type; ?>" <?php echo in_array($type, $typeFilter) ? 'checked' : ''; ?> class="peer sr-only">
                                            <span class="px-4 py-2 bg-gray-50 border border-gray-200 rounded-lg text-sm font-medium text-gray-600 peer-checked:bg-primary peer-checked:text-white peer-checked:border-primary transition-all capitalize"><?php echo ucfirst($type); ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <!-- Price -->
                            <div>
                                <h3 class="font-bold text-gray-900 mb-3">Price Range</h3>
                                <div class="space-y-3">
                                    <?php foreach (['0-30000' => 'Under ₹30k', '30000-50000' => '₹30k - ₹50k', '50000-100000' => '₹50k - ₹1L', '100000+' => 'Above ₹1L'] as $value => $label): ?>
                                        <label class="flex items-center">
                                            <input type="checkbox" name="price[]" value="<?php echo $value; ?>" <?php echo in_array($value, $priceFilter) ? 'checked' : ''; ?> class="w-5 h-5 rounded border-gray-300 text-primary focus:ring-primary">
                                            <span class="ml-3 text-gray-700"><?php echo $label; ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <!-- Brands -->
                            <div>
                                <h3 class="font-bold text-gray-900 mb-3">Brands</h3>
                                <div class="grid grid-cols-2 gap-2">
                                    <?php foreach (['Apple', 'Samsung', 'Oppo', 'Vivo', 'Mi', 'OnePlus', 'Realme', 'Google'] as $brand): ?>
                                        <label class="flex items-center">
                                            <input type="checkbox" name="brand[]" value="<?php echo $brand; ?>" <?php echo in_array($brand, $brandFilter) ? 'checked' : ''; ?> class="w-4 h-4 rounded border-gray-300 text-primary focus:ring-primary">
                                            <span class="ml-2 text-sm text-gray-700"><?php echo $brand; ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <!-- RAM & Storage (Added to mobile) -->
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <h3 class="font-bold text-gray-900 mb-3">Storage</h3>
                                    <div class="space-y-2">
                                        <?php foreach ([64, 128, 256, 512, 1000] as $s): ?>
                                        <label class="flex items-center">
                                            <input type="checkbox" name="storage[]" value="<?php echo $s; ?>" <?php echo in_array($s, $storageFilter) ? 'checked' : ''; ?> class="w-4 h-4 rounded border-gray-300 text-primary">
                                            <span class="ml-2 text-sm text-gray-700"><?php echo $s == 1000 ? '1TB' : $s.'GB'; ?></span>
                                        </label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <div>
                                    <h3 class="font-bold text-gray-900 mb-3">RAM</h3>
                                    <div class="space-y-2">
                                        <?php foreach ([6, 8, 12, 16] as $r): ?>
                                        <label class="flex items-center">
                                            <input type="checkbox" name="ram[]" value="<?php echo $r; ?>" <?php echo in_array($r, $ramFilter) ? 'checked' : ''; ?> class="w-4 h-4 rounded border-gray-300 text-primary">
                                            <span class="ml-2 text-sm text-gray-700"><?php echo $r.'GB'; ?></span>
                                        </label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Sticky Footer -->
                        <div class="sticky bottom-0 bg-white p-4 border-t border-gray-100 flex gap-3">
                            <button type="button" onclick="resetFilters()" class="flex-1 py-3 text-gray-500 font-medium hover:bg-gray-50 rounded-xl transition">Reset</button>
                            <button type="submit" class="flex-[2] py-3 bg-dark text-white rounded-xl font-medium shadow-lg hover:bg-black transition">Show Results</button>
                        </div>
                    </div>
                </div>

                <!-- Product Grid Area -->
                <div class="flex-1 min-w-0">
                    
                    <!-- Controls Bar -->
                    <div id="mobileControlsBar" class="flex flex-wrap justify-between items-center gap-4 mb-6 bg-white p-4 rounded-xl shadow-sm border border-gray-100 sticky top-20 z-20 md:static">
                        <div class="flex items-center gap-2">
                             <!-- Mobile Filter Trigger -->
                            <button type="button" onclick="toggleMobileFilter()" class="lg:hidden flex items-center gap-2 px-4 py-2 bg-gray-100 rounded-lg text-sm font-medium hover:bg-gray-200 transition text-gray-700">
                                <i class="fas fa-filter"></i> Filters
                            </button>
                            <span class="hidden md:inline text-gray-500 text-sm">Showing <strong><?php echo $total_rows; ?></strong> results</span>
                        </div>

                        <div class="flex items-center gap-3">
                             <!-- Wishlist Toggle -->
                            <button type="button" id="wishlistToggleBtn" 
                                    class="flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium transition-all duration-300 <?php echo $show_wishlist ? 'bg-red-50 text-red-600 border border-red-200 shadow-sm' : 'bg-white text-gray-600 border border-gray-200 hover:bg-gray-50'; ?>"
                                    <?php echo !$is_logged_in ? 'disabled title="Login required"' : ''; ?>>
                                <i class="<?php echo $show_wishlist ? 'fas' : 'far'; ?> fa-heart <?php echo $show_wishlist ? 'text-red-500' : ''; ?>"></i>
                                <span class="hidden sm:inline">Wishlist</span>
                            </button>

                            <!-- Sort -->
                            <div class="relative">
                                <select name="sort" onchange="this.form.submit()" 
                                        class="appearance-none pl-3 pr-8 py-2 bg-transparent border border-gray-200 rounded-lg text-sm font-medium focus:ring-2 focus:ring-primary focus:border-primary cursor-pointer text-gray-700 hover:bg-gray-50">
                                    <option value="random" <?php echo ($sort_by == 'random') ? 'selected' : ''; ?>>Recommended</option>
                                    <option value="price_asc" <?php echo ($sort_by == 'price_asc') ? 'selected' : ''; ?>>Price: Low to High</option>
                                    <option value="price_desc" <?php echo ($sort_by == 'price_desc') ? 'selected' : ''; ?>>Price: High to Low</option>
                                    <option value="spec_desc" <?php echo ($sort_by == 'spec_desc') ? 'selected' : ''; ?>>Best Specs</option>
                                </select>
                                <i class="fas fa-chevron-down absolute right-3 top-1/2 -translate-y-1/2 text-xs text-gray-400 pointer-events-none"></i>
                            </div>

                            <!-- View Toggle -->
                            <div class="hidden sm:flex bg-gray-100 p-1 rounded-lg">
                                <button type="button" id="gridBtn" class="view-btn px-3 py-1.5 rounded-md text-sm transition-all shadow-sm bg-white text-gray-800" onclick="setView('grid')"><i class="fas fa-th-large"></i></button>
                                <button type="button" id="listBtn" class="view-btn px-3 py-1.5 rounded-md text-sm transition-all text-gray-500 hover:text-gray-800" onclick="setView('list')"><i class="fas fa-list"></i></button>
                            </div>
                        </div>
                    </div>

                    <!-- Products Grid -->
                    <div id="productGrid" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-6 transition-all duration-300">
                        <?php if ($result && $result->num_rows > 0): 
                            $result->data_seek(0);
                            while ($row = $result->fetch_assoc()):
                                $device_id = $row['device_id'];
                                $device_type = $row['type'];
                                $card_key = $device_id . '_' . $device_type;
                                $final_score = $row['final_score'] ?? 0;
                                $is_out_of_stock = !$stock_status[$card_key];
                                $is_wishlisted = in_array($device_id, $user_wishlist);
                                $full_device_name = htmlspecialchars($row["brand"] . " " . $row["model_name"], ENT_QUOTES);
                                $min_price = $row['min_price'];
                                $max_price = $row['max_price'];
                                $price_range_str = "₹" . number_format($min_price);
                                if ($min_price != $max_price) $price_range_str .= " - ₹" . number_format($max_price);
                        ?>
                        <div class="product-card group relative h-full">
                            <!-- Badge -->
                            <?php if($device_type !== 'new'): ?>
                                <span class="absolute top-3 left-3 z-10 px-2.5 py-1 text-xs font-bold uppercase tracking-wide rounded-md shadow-sm <?php echo $device_type == 'upcoming' ? 'bg-purple-100 text-purple-700' : 'bg-orange-100 text-orange-700'; ?>">
                                    <?php echo $device_type; ?>
                                </span>
                            <?php endif; ?>

                            <!-- Wishlist Btn -->
                            <button type="button" 
                                    class="wishlist-btn absolute top-3 right-3 z-10 w-9 h-9 rounded-full bg-white/90 backdrop-blur shadow-sm flex items-center justify-center text-gray-400 hover:bg-white hover:text-red-500 transition-all <?php echo $is_wishlisted ? 'is-wishlisted' : ''; ?>"
                                    data-device-id="<?php echo $device_id; ?>" 
                                    data-device-name="<?php echo $full_device_name; ?>"
                                    <?php if (!isset($_SESSION['user_id'])) echo 'disabled'; ?>>
                                <i class="<?php echo $is_wishlisted ? 'fas' : 'far'; ?> fa-heart text-lg"></i>
                            </button>

                            <!-- Image Slider -->
                            <div class="image-slider relative w-full aspect-[4/3] bg-gray-50 p-6 overflow-hidden flex items-center justify-center touch-pan-y" data-device-id="<?php echo $device_id; ?>">
                                <div class="slider-images flex w-full h-full transition-transform duration-500 ease-out cursor-grab active:cursor-grabbing">
                                    <?php 
                                    $images = $device_images[$device_id] ?? [];
                                    if(empty($images)) $images = [['image_data' => '', 'color' => 'default', 'image_name' => 'Default']]; 
                                    foreach ($images as $idx => $img): 
                                        $src = !empty($img['image_data']) ? 'data:image/jpeg;base64,' . base64_encode($img['image_data']) : 'https://cdn.dribbble.com/userupload/22997131/file/original-3b5af7c7d9629dad2011138d569d7ca2.gif';
                                    ?>
                                        <img src="<?php echo $src; ?>" alt="<?php echo htmlspecialchars($row['model_name']); ?>" 
                                             class="slider-image w-full h-full object-contain flex-shrink-0 mix-blend-multiply group-hover:scale-105 transition-transform duration-500 max-h-64" 
                                             data-color="<?php echo strtolower($img['color']); ?>" draggable="false">
                                    <?php endforeach; ?>
                                </div>
                                
                                <!-- Slider Navigation Arrows (Desktop) -->
                                <?php if(count($images) > 1): ?>
                                <div class="absolute inset-x-0 top-1/2 -translate-y-1/2 flex justify-between px-2 pointer-events-none hidden md:flex">
                                    <button type="button" class="prev slider-nav-btn pointer-events-auto p-2 bg-white/70 backdrop-blur rounded-full shadow-md text-gray-700 hover:bg-white hover:text-primary"><i class="fas fa-chevron-left text-sm"></i></button>
                                    <button type="button" class="next slider-nav-btn pointer-events-auto p-2 bg-white/70 backdrop-blur rounded-full shadow-md text-gray-700 hover:bg-white hover:text-primary"><i class="fas fa-chevron-right text-sm"></i></button>
                                </div>
                                <!-- Dots Indicator -->
                                <div class="absolute bottom-3 inset-x-0 flex justify-center gap-1.5 slider-dots-container">
                                    <?php for($i=0; $i<count($images); $i++): ?>
                                        <div class="slider-dot <?php echo $i===0 ? 'active' : ''; ?>"></div>
                                    <?php endfor; ?>
                                </div>
                                <?php endif; ?>
                            </div>

                            <!-- Content -->
                            <div class="product-details-container p-5 flex flex-col flex-grow">
                                <div class="flex justify-between items-start mb-2">
                                    <div>
                                        <h3 class="font-display font-bold text-gray-900 leading-tight mb-1 text-lg group-hover:text-primary transition-colors"><?php echo $full_device_name; ?></h3>
                                        <div class="text-xs text-gray-500 font-medium uppercase tracking-wide"><?php echo $row['brand']; ?></div>
                                    </div>
                                    <!-- Spec Score Ring -->
                                    <div class="flex flex-col items-center ml-2">
                                        <div class="relative w-10 h-10 flex items-center justify-center flex-shrink-0" title="Spec Score">
                                            <svg class="w-full h-full score-ring">
                                                <circle cx="20" cy="20" r="18" stroke="#E2E8F0" stroke-width="3" fill="none"></circle>
                                                <circle cx="20" cy="20" r="18" stroke="<?php echo $final_score > 80 ? '#22c55e' : ($final_score > 50 ? '#eab308' : '#ef4444'); ?>" stroke-width="3" fill="none" stroke-dasharray="113" stroke-dashoffset="<?php echo 113 - (113 * $final_score / 100); ?>" stroke-linecap="round" class="score-ring-circle"></circle>
                                            </svg>
                                            <span class="absolute text-[10px] font-bold text-gray-700"><?php echo round($final_score); ?></span>
                                        </div>
                                        <span class="text-[10px] font-medium text-gray-500 mt-1">Spec Score</span>
                                    </div>
                                </div>

                                <!-- Price -->
                                <div class="mt-1 mb-4">
                                    <?php if ($is_out_of_stock && $device_type != 'upcoming'): ?>
                                        <span class="text-red-500 font-bold text-sm bg-red-50 px-2 py-1 rounded">Out of Stock</span>
                                        <div class="text-xs text-gray-400 line-through mt-1"><?php echo $price_range_str; ?></div>
                                    <?php else: ?>
                                        <div class="font-bold text-xl text-gray-900 config-price transition-all" id="configPrice_<?php echo $card_key; ?>" data-price-range="<?php echo $price_range_str; ?>">
                                            <?php echo $price_range_str; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <!-- Variant Selector (New List Style) -->
                                <div class="mt-2 mb-4 flex-grow">
                                    <div class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Select Variant</div>
                                    <div class="variants-scroll-container custom-scrollbar" data-device-id="<?php echo $device_id; ?>" data-device-type="<?php echo $device_type; ?>">
                                        <!-- JS will populate this list -->
                                    </div>
                                </div>

                                <!-- Action Buttons -->
                                <div class="mt-auto flex flex-col gap-2">
                                    <button type="button" 
                                            class="w-full py-3 rounded-xl font-bold text-sm flex items-center justify-center gap-2 transition-all disabled:opacity-60 disabled:cursor-not-allowed add-to-cart bg-dark text-white shadow-lg hover:shadow-xl hover:-translate-y-0.5 disabled:transform-none active:scale-95"
                                            data-device-id="<?php echo $device_id; ?>" 
                                            data-device-type="<?php echo $device_type; ?>" 
                                            data-device-name="<?php echo $full_device_name; ?>" 
                                            disabled>
                                        <i class="fas fa-shopping-bag"></i> 
                                        <span>Select a Variant</span>
                                    </button>
                                    
                                    <a href="full_info_popup.php?device_id=<?php echo $device_id; ?>" class="w-full py-2.5 bg-gray-100 rounded-xl flex items-center justify-center gap-2 text-sm font-medium hover:bg-gray-200 transition-colors text-gray-700">
                                        <i class="fas fa-info-circle text-gray-500"></i> Full Info
                                    </a>
                                </div>
                            </div>
                        </div>
                        <?php endwhile; ?>
                        <?php else: ?>
                             <div class="col-span-full flex flex-col items-center justify-center py-20 text-center">
                                <?php if($show_wishlist): ?>
                                    <lottie-player src="https://lottie.host/b0422c5a-f111-4322-8178-e4b706034f5d/y4ENTjMAsi.json" background="transparent" speed="1" style="width: 250px; height: 250px;" loop autoplay></lottie-player>
                                    <h3 class="text-xl font-bold text-gray-800 mt-4">Your wishlist is empty</h3>
                                    <p class="text-gray-500 mt-2">Tap the heart icon on any product to save it here.</p>
                                    <button onclick="window.location.href='?';" class="mt-6 px-6 py-2 bg-primary text-white rounded-lg hover:bg-blue-600 transition shadow-lg">Browse Products</button>
                                <?php else: ?>
                                    <div class="bg-gray-100 rounded-full p-6 mb-4"><i class="fas fa-search text-4xl text-gray-400"></i></div>
                                    <h3 class="text-lg font-bold text-gray-700">No products found</h3>
                                    <p class="text-gray-500">Try adjusting your filters or search terms.</p>
                                    <button onclick="resetFilters()" class="mt-4 text-primary font-medium hover:underline">Clear all filters</button>
                                <?php endif; ?>
                             </div>
                        <?php endif; ?>
                    </div>

                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                    <div class="flex justify-center mt-12 gap-2">
                        <?php if ($page > 1): ?>
                            <a href="<?php echo buildPaginationUrl($page - 1); ?>" class="px-4 py-2 bg-white border border-gray-200 rounded-lg hover:bg-gray-50 text-gray-600 transition">Prev</a>
                        <?php endif; ?>
                        
                        <span class="px-4 py-2 bg-primary text-white rounded-lg font-medium shadow-sm"><?php echo $page; ?> / <?php echo $total_pages; ?></span>
                        
                        <?php if ($page < $total_pages): ?>
                            <a href="<?php echo buildPaginationUrl($page + 1); ?>" class="px-4 py-2 bg-white border border-gray-200 rounded-lg hover:bg-gray-50 text-gray-600 transition">Next</a>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                </div>
            </div>
        </form>
    </main>

    <?php include 'footer.php'; ?>

    <!-- Modal: Added to Cart -->
    <div id="popupModal" class="fixed inset-0 z-50 hidden flex items-center justify-center">
        <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" onclick="closePopup(event)"></div>
        <div class="bg-white rounded-2xl p-6 w-[90%] max-w-md relative z-10 shadow-2xl transform scale-95 opacity-0 transition-all duration-300" id="modalContent">
            <button onclick="closePopup(event)" class="absolute top-4 right-4 text-gray-400 hover:text-gray-600"><i class="fas fa-times text-xl"></i></button>
            
            <div id="modalSuccess" class="text-center">
                <div class="w-16 h-16 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-4">
                    <i class="fas fa-check text-2xl text-green-600"></i>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-1">Added to Cart!</h3>
                <p class="text-sm text-gray-500 mb-6">Great choice. Item is reserved for you.</p>
                
                <div class="bg-gray-50 rounded-xl p-4 flex gap-4 text-left mb-6 border border-gray-100">
                    <img id="popupImage" src="" class="w-16 h-16 object-contain mix-blend-multiply bg-white rounded-md p-1 border">
                    <div>
                        <h4 id="popupDeviceName" class="font-bold text-sm text-gray-800 line-clamp-1"></h4>
                        <p id="popupDetails" class="text-xs text-gray-500 mt-1"></p>
                        <p id="popupPrice" class="text-sm font-bold text-primary mt-1"></p>
                    </div>
                </div>

                <div class="flex gap-3">
                    <button onclick="closePopup(event)" class="flex-1 py-2.5 border border-gray-200 rounded-xl font-medium text-gray-600 hover:bg-gray-50 transition">Keep Shopping</button>
                    <a href="cart.php" class="flex-1 py-2.5 bg-dark text-white rounded-xl font-medium hover:bg-black transition shadow-lg shadow-gray-200">View Cart</a>
                </div>
            </div>

            <div id="modalError" class="hidden text-center">
                <div class="w-16 h-16 bg-red-100 rounded-full flex items-center justify-center mx-auto mb-4">
                    <i class="fas fa-exclamation text-2xl text-red-600"></i>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-2">Oops!</h3>
                <p id="modalErrorMessage" class="text-gray-600 mb-6"></p>
                <button onclick="closePopup(event)" class="w-full py-2.5 bg-gray-100 rounded-xl font-medium hover:bg-gray-200">Close</button>
            </div>
        </div>
    </div>

    <!-- Login Modal (Iframe) -->
    <div id="loginModal" class="fixed inset-0 z-[60] hidden flex items-center justify-center">
        <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" onclick="closeLoginModal()"></div>
        <div class="bg-white rounded-2xl overflow-hidden w-[90%] max-w-lg relative z-10 shadow-2xl h-[600px] flex flex-col">
            <div class="p-4 border-b flex justify-between items-center bg-gray-50">
                <h3 class="font-bold text-lg text-gray-800">Login Required</h3>
                <button onclick="closeLoginModal()" class="text-gray-500 hover:text-gray-700"><i class="fas fa-times"></i></button>
            </div>
            <iframe src="" name="loginFrame" id="loginFrame" class="w-full flex-grow border-0"></iframe>
        </div>
    </div>

    <!-- Toast -->
    <div id="toastNotification" class="fixed bottom-6 left-1/2 -translate-x-1/2 bg-dark text-white px-6 py-3 rounded-full shadow-2xl flex items-center gap-3 z-50 translate-y-20 opacity-0 transition-all duration-300">
        <i id="toastIcon" class="fas fa-check-circle text-green-400"></i>
        <span id="toastMessage" class="font-medium text-sm">Action successful</span>
    </div>

    <script>
        const configs = <?php echo json_encode($configs); ?>;
        const isLoggedIn = <?php echo json_encode($is_logged_in); ?>;
        
        function getColorHex(colorName) {
            const colors = {
                'black': '#171717', 'white': '#FFFFFF', 'silver': '#E5E7EB', 'gray': '#6B7280',
                'red': '#EF4444', 'blue': '#2563EB', 'green': '#10B981', 'yellow': '#EAB308',
                'purple': '#9333EA', 'gold': '#FCD34D', 'titanium': '#9CA3AF', 'graphite': '#374151',
                'midnight': '#1E293B', 'starlight': '#F8F9FA', 'deep purple': '#4C1D95'
            };
            const lower = colorName.toLowerCase();
            for (const key in colors) {
                if (lower.includes(key)) return colors[key];
            }
            return '#E5E7EB';
        }

        document.addEventListener('DOMContentLoaded', () => {
            const savedView = localStorage.getItem('viewMode');
            if (savedView) setView(savedView);

            // Check for pending items after login
            const pendingItem = localStorage.getItem('pendingCartItem');
            if (isLoggedIn && pendingItem) {
                const itemData = JSON.parse(pendingItem);
                
                // Construct FormData from stored object
                const fd = new FormData();
                fd.append('device_id', itemData.device_id);
                fd.append('device_type', itemData.device_type);
                fd.append('device_name', itemData.device_name);
                fd.append('color', itemData.color);
                fd.append('ram', itemData.ram);
                fd.append('storage', itemData.storage);
                fd.append('add_to_cart', '1');

                fetch(window.location.href, { method: 'POST', body: fd, headers: {'X-Requested-With': 'XMLHttpRequest'} })
                .then(res => res.json())
                .then(data => {
                    localStorage.removeItem('pendingCartItem'); // Clear stored item
                    showModal(data, !data.success ? data.message : null);
                })
                .catch(err => {
                    localStorage.removeItem('pendingCartItem');
                    showToast('Failed to add pending item to cart.', true);
                });
            }

            // --- Scroll Logic for Mobile Nav ---
            let lastScrollTop = 0;
            const mobileControls = document.getElementById('mobileControlsBar');
            
            window.addEventListener('scroll', () => {
                // Only run on mobile viewport
                if (window.innerWidth >= 1024) return;
                
                const scrollTop = window.pageYOffset || document.documentElement.scrollTop;
                
                // Hide on scroll down, show on scroll up
                if (scrollTop > lastScrollTop && scrollTop > 100) {
                    mobileControls.classList.add('hide-nav');
                } else {
                    mobileControls.classList.remove('hide-nav');
                }
                lastScrollTop = scrollTop;
            });

            // --- Wishlist Toggle Action ---
            const wishlistBtn = document.getElementById('wishlistToggleBtn');
            if(wishlistBtn) {
                wishlistBtn.addEventListener('click', (e) => {
                    e.preventDefault();
                    if(wishlistBtn.disabled) return;
                    
                    const url = new URL(window.location.href);
                    if(url.searchParams.get('show_wishlist')) {
                        url.searchParams.delete('show_wishlist');
                    } else {
                        url.searchParams.set('show_wishlist', '1');
                        // Reset other filters when showing wishlist to avoid empty results
                        url.searchParams.delete('brand[]');
                        url.searchParams.delete('price[]');
                    }
                    window.location.href = url.toString();
                });
            }

            // --- Config Logic: Build Variant List ---
            document.querySelectorAll('.product-card').forEach(card => {
                const deviceId = card.querySelector('.wishlist-btn')?.dataset.deviceId;
                if (!deviceId) return;

                const addButton = card.querySelector('.add-to-cart');
                const slider = card.querySelector('.image-slider'); // Get slider reference early
                if (!addButton) return; 

                const deviceType = addButton.dataset.deviceType;
                const cardKey = deviceId + '_' + deviceType;
                const deviceConfigs = configs[cardKey] || [];
                const variantsContainer = card.querySelector('.variants-scroll-container');

                let selected = { color: '', ram: '', storage: '' };

                if(variantsContainer && deviceConfigs.length > 0) {
                    // Sort: In-stock first, OOS last
                    deviceConfigs.sort((a, b) => {
                        const aStock = (a.quantity > 0 || deviceType === 'upcoming') ? 1 : 0;
                        const bStock = (b.quantity > 0 || deviceType === 'upcoming') ? 1 : 0;
                        return bStock - aStock; 
                    });

                    deviceConfigs.forEach(config => {
                        const isOOS = config.quantity <= 0 && deviceType !== 'upcoming';
                        
                        // We still display OOS items now, but mark them
                        const variantDiv = document.createElement('div');
                        variantDiv.className = `variant-option ${isOOS ? 'disabled' : ''}`;
                        variantDiv.dataset.color = config.color;
                        variantDiv.dataset.ram = config.ram;
                        variantDiv.dataset.storage = config.storage;
                        variantDiv.dataset.price = config.price;

                        const infoDiv = document.createElement('div');
                        infoDiv.className = 'variant-info';
                        
                        // Check for image in slider matching color
                        const colorKey = config.color.toLowerCase();
                        const existingImage = slider.querySelector(`.slider-image[data-color="${colorKey}"]`);
                        
                        if (existingImage && existingImage.src && !existingImage.src.includes('placeholder')) {
                             const thumb = document.createElement('img');
                             thumb.src = existingImage.src;
                             thumb.className = 'variant-thumb';
                             infoDiv.appendChild(thumb);
                        } else {
                             // Fallback to dot
                             const dot = document.createElement('div');
                             dot.className = 'color-dot-small';
                             dot.style.backgroundColor = getColorHex(config.color);
                             infoDiv.appendChild(dot);
                        }

                        // Text
                        const text = document.createElement('span');
                        let labelText = `${config.color} <span class="variant-separator">|</span> ${config.ram} <span class="variant-separator">|</span> ${config.storage}`;
                        if(isOOS) labelText += ' <span class="text-xs text-red-500 ml-2 font-bold">(Out of Stock)</span>';
                        text.innerHTML = labelText;
                        infoDiv.appendChild(text);

                        const priceDiv = document.createElement('div');
                        priceDiv.className = 'variant-price';
                        priceDiv.textContent = `₹${parseFloat(config.price).toLocaleString('en-IN')}`;

                        variantDiv.appendChild(infoDiv);
                        variantDiv.appendChild(priceDiv);
                        variantsContainer.appendChild(variantDiv);

                        if(!isOOS) {
                            variantDiv.addEventListener('click', () => {
                                // Deselect others
                                variantsContainer.querySelectorAll('.variant-option').forEach(el => el.classList.remove('selected'));
                                variantDiv.classList.add('selected');

                                selected = { color: config.color, ram: config.ram, storage: config.storage };
                                
                                // Update UI
                                updateSliderToColor(slider, selected.color);
                                
                                addButton.disabled = false;
                                addButton.innerHTML = deviceType === 'upcoming' ? '<i class="fas fa-shopping-bag"></i> Pre-Order Now' : '<i class="fas fa-shopping-bag"></i> Add to Cart';
                                addButton.classList.remove('bg-gray-300', 'text-gray-500');
                                addButton.classList.add('bg-dark', 'text-white');
                            });
                        }
                    });
                } else if(variantsContainer) {
                    variantsContainer.innerHTML = '<div class="text-xs text-gray-400 p-2">No variants available</div>';
                }

                addButton.addEventListener('click', (e) => {
                    e.preventDefault();
                    
                    // LOGIN CHECK
                    if (!isLoggedIn) {
                        if (addButton.disabled && !selected.color) return; // Don't trigger if nothing selected yet

                        // Store pending item data
                        const itemData = {
                            device_id: deviceId,
                            device_type: deviceType,
                            device_name: addButton.dataset.deviceName,
                            color: selected.color,
                            ram: selected.ram,
                            storage: selected.storage
                        };
                        localStorage.setItem('pendingCartItem', JSON.stringify(itemData));
                        
                        openLoginModal();
                        return;
                    }

                    if (addButton.disabled) return;
                    addButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Adding...';
                    const fd = new FormData();
                    fd.append('device_id', deviceId);
                    fd.append('device_type', deviceType);
                    fd.append('device_name', addButton.dataset.deviceName);
                    fd.append('color', selected.color);
                    fd.append('ram', selected.ram);
                    fd.append('storage', selected.storage);
                    fd.append('add_to_cart', '1');

                    fetch(window.location.href, { method: 'POST', body: fd, headers: {'X-Requested-With': 'XMLHttpRequest'} })
                    .then(res => res.json())
                    .then(data => {
                        showModal(data, !data.success ? data.message : null);
                        // Reset button state
                        addButton.innerHTML = deviceType === 'upcoming' ? '<i class="fas fa-shopping-bag"></i> Pre-Order Now' : '<i class="fas fa-shopping-bag"></i> Add to Cart';
                    })
                    .catch(err => {
                        showModal(null, 'Network error occured.');
                        addButton.innerHTML = '<i class="fas fa-shopping-bag"></i> Add to Cart';
                    });
                });
            });

            // --- Slider Logic with Swipe & Dots ---
            document.querySelectorAll('.image-slider').forEach(slider => {
                const container = slider.querySelector('.slider-images');
                const images = slider.querySelectorAll('.slider-image');
                const prev = slider.querySelector('.prev');
                const next = slider.querySelector('.next');
                const dots = slider.querySelectorAll('.slider-dot');
                let idx = 0;
                let touchStartX = 0;
                let touchEndX = 0;

                function show(index) {
                    if(index < 0) index = 0;
                    if(index >= images.length) index = images.length - 1;
                    idx = index;
                    container.style.transform = `translateX(-${idx * 100}%)`;
                    if(prev) prev.style.opacity = idx === 0 ? '0.3' : '1';
                    if(next) next.style.opacity = idx === images.length - 1 ? '0.3' : '1';
                    
                    // Update Dots
                    dots.forEach((d, i) => {
                        d.classList.toggle('active', i === idx);
                        d.style.backgroundColor = i === idx ? '#3B82F6' : '#CBD5E1';
                    });
                }

                if(prev) prev.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); show(idx - 1); });
                if(next) next.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); show(idx + 1); });

                // Touch Swipe Logic
                slider.addEventListener('touchstart', e => {
                    touchStartX = e.changedTouches[0].screenX;
                }, {passive: true});

                slider.addEventListener('touchend', e => {
                    touchEndX = e.changedTouches[0].screenX;
                    handleSwipe();
                }, {passive: true});

                function handleSwipe() {
                    if (touchEndX < touchStartX - 50) show(idx + 1); // Swipe Left
                    if (touchEndX > touchStartX + 50) show(idx - 1); // Swipe Right
                }
            });
        });

        function updateSliderToColor(slider, colorName) {
            const images = Array.from(slider.querySelectorAll('.slider-image'));
            const targetIndex = images.findIndex(img => img.dataset.color === colorName.toLowerCase());
            if (targetIndex !== -1) {
                const container = slider.querySelector('.slider-images');
                const dots = slider.querySelectorAll('.slider-dot');
                container.style.transform = `translateX(-${targetIndex * 100}%)`;
                
                dots.forEach((d, i) => {
                    d.classList.toggle('active', i === targetIndex);
                    d.style.backgroundColor = i === targetIndex ? '#3B82F6' : '#CBD5E1';
                });
            }
        }

        // --- Other Utility Functions ---
        document.querySelectorAll('.wishlist-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.preventDefault(); e.stopPropagation();
                if(btn.disabled) { showToast('Please login first', true); return; }
                const icon = btn.querySelector('i');
                btn.classList.add('animate-heart');
                setTimeout(() => btn.classList.remove('animate-heart'), 500);
                const fd = new FormData();
                fd.append('device_id', btn.dataset.deviceId);
                fd.append('device_name', btn.dataset.deviceName);
                fd.append('add_to_wishlist', '1');
                fetch(window.location.href, { method: 'POST', body: fd, headers: {'X-Requested-With': 'XMLHttpRequest'} })
                .then(res => res.json())
                .then(data => {
                    if(data.success) {
                        if(data.action === 'added') {
                            btn.classList.add('is-wishlisted'); icon.classList.remove('far'); icon.classList.add('fas');
                            showToast('Added to Wishlist');
                        } else {
                            btn.classList.remove('is-wishlisted'); icon.classList.remove('fas'); icon.classList.add('far');
                            showToast('Removed from Wishlist');
                        }
                    } else showToast(data.message, true);
                });
            });
        });

        function toggleMobileFilter() {
            const drawer = document.getElementById('mobileFilterDrawer');
            drawer.classList.toggle('open');
            document.body.style.overflow = drawer.classList.contains('open') ? 'hidden' : '';
        }

        function openLoginModal() {
            const modal = document.getElementById('loginModal');
            const iframe = document.getElementById('loginFrame');
            iframe.src = 'login.php'; 
            modal.classList.remove('hidden');
        }

        function closeLoginModal() {
            const modal = document.getElementById('loginModal');
            modal.classList.add('hidden');
            // Reload parent page to update login session
            window.location.reload();
        }

        function showModal(data, errorMsg) {
            const modal = document.getElementById('popupModal');
            const content = document.getElementById('modalContent');
            const successDiv = document.getElementById('modalSuccess');
            const errorDiv = document.getElementById('modalError');
            modal.classList.remove('hidden');
            setTimeout(() => { content.classList.remove('scale-95', 'opacity-0'); content.classList.add('scale-100', 'opacity-100'); }, 10);
            if (errorMsg) {
                successDiv.classList.add('hidden'); errorDiv.classList.remove('hidden');
                document.getElementById('modalErrorMessage').textContent = errorMsg;
            } else {
                errorDiv.classList.add('hidden'); successDiv.classList.remove('hidden');
                document.getElementById('popupDeviceName').textContent = data.deviceName;
                document.getElementById('popupDetails').textContent = `${data.color} | ${data.ram} | ${data.storage}`;
                document.getElementById('popupPrice').textContent = `₹${parseFloat(data.price).toLocaleString()}`;
                document.getElementById('popupImage').src = data.image_src;
            }
        }

        function closePopup(e) {
            if(e) e.preventDefault();
            const modal = document.getElementById('popupModal');
            const content = document.getElementById('modalContent');
            content.classList.remove('scale-100', 'opacity-100'); content.classList.add('scale-95', 'opacity-0');
            setTimeout(() => modal.classList.add('hidden'), 300);
        }

        function showToast(msg, isError=false) {
            const toast = document.getElementById('toastNotification');
            const txt = document.getElementById('toastMessage');
            const icon = document.getElementById('toastIcon');
            txt.textContent = msg;
            icon.className = isError ? 'fas fa-exclamation-circle text-red-400' : 'fas fa-check-circle text-green-400';
            toast.classList.remove('translate-y-20', 'opacity-0');
            setTimeout(() => toast.classList.add('translate-y-20', 'opacity-0'), 3000);
        }

        function resetFilters() { window.location.href = window.location.href.split('?')[0]; }

        function setView(mode) {
            const grid = document.getElementById('productGrid');
            const gridBtn = document.getElementById('gridBtn');
            const listBtn = document.getElementById('listBtn');
            if (mode === 'list') {
                grid.classList.remove('grid-cols-1', 'sm:grid-cols-2', 'xl:grid-cols-3');
                grid.classList.add('grid-cols-1', 'list-view-active');
                listBtn.classList.add('text-gray-800', 'bg-white', 'shadow-sm'); listBtn.classList.remove('text-gray-500');
                gridBtn.classList.add('text-gray-500'); gridBtn.classList.remove('text-gray-800', 'bg-white', 'shadow-sm');
            } else {
                grid.classList.remove('grid-cols-1', 'list-view-active');
                grid.classList.add('grid-cols-1', 'sm:grid-cols-2', 'xl:grid-cols-3');
                gridBtn.classList.add('text-gray-800', 'bg-white', 'shadow-sm'); gridBtn.classList.remove('text-gray-500');
                listBtn.classList.add('text-gray-500'); listBtn.classList.remove('text-gray-800', 'bg-white', 'shadow-sm');
            }
            localStorage.setItem('viewMode', mode);
        }
        
        const searchInput = document.getElementById('searchInput');
        const suggestBox = document.getElementById('suggestions');
        let debounceTimer;
        searchInput?.addEventListener('input', (e) => {
            clearTimeout(debounceTimer);
            const val = e.target.value.trim();
            if(val.length < 2) { suggestBox.classList.remove('active'); return; }
            debounceTimer = setTimeout(() => {
                fetch(`?search_suggestions=1&search=${encodeURIComponent(val)}`, { headers: {'X-Requested-With': 'XMLHttpRequest'} })
                .then(r => r.json())
                .then(data => {
                    suggestBox.innerHTML = '';
                    if(data.length) {
                        suggestBox.classList.add('active');
                        data.forEach(item => {
                            const div = document.createElement('div');
                            div.className = 'suggestion-item text-sm text-gray-700';
                            div.textContent = item;
                            div.onclick = () => { searchInput.value = item; document.getElementById('filterForm').submit(); };
                            suggestBox.appendChild(div);
                        });
                    } else suggestBox.classList.remove('active');
                });
            }, 300);
        });
        document.addEventListener('click', (e) => {
            if(!searchInput.contains(e.target) && !suggestBox.contains(e.target)) suggestBox.classList.remove('active');
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>