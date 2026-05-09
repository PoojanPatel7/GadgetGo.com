<?php
session_start();

// Redirect if not logged in
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

// Enable error reporting for debugging (disable in production)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
$log_file = 'error.log';

// Log errors to file
function log_error($message) {
    global $log_file;
    error_log(date('[Y-m-d H:i:s] ') . $message . PHP_EOL, 3, $log_file);
}

// --- Database Connection ---
require_once 'db.php';
// Note: db.php establishes the $conn variable and handles connection errors.

$message = '';
$message_type = 'error'; // 'error' or 'success'
$open_modal_device_id = null; // Used to re-open modal after action

// Helper function to get current URL without modal params
function get_base_url() {
    $params = $_GET;
    unset($params['open_device_modal']); // Remove our modal trigger
    // Rebuild query string
    $query = http_build_query($params);
    return strtok($_SERVER["REQUEST_URI"], '?') . ($query ? '?' . $query : '');
}


// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $base_redirect_url = get_base_url();
        $redirect_suffix = '';

        // Add Variant
        if (isset($_POST['add_variant'])) {
            $device_id = filter_input(INPUT_POST, 'device_id', FILTER_VALIDATE_INT);
            $color = trim($_POST['color']);
            $ram = trim($_POST['ram']);
            $storage = trim($_POST['storage']);
            $price = filter_input(INPUT_POST, 'price', FILTER_VALIDATE_FLOAT);
            $quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);
            $type = in_array($_POST['type'], ['new', 'refurbished', 'upcoming']) ? $_POST['type'] : 'new';

            if ($device_id && $color && $ram && $storage && $price > 0 && $quantity >= 0) {
                // *** FIX: Use ON DUPLICATE KEY UPDATE to prevent duplicates ***
                // This assumes a UNIQUE key on (device_id, color, ram, storage, type)
                $stmt = $conn->prepare("INSERT INTO device_info (device_id, color, ram, storage, price, quantity, type) 
                                        VALUES (?, ?, ?, ?, ?, ?, ?)
                                        ON DUPLICATE KEY UPDATE price=VALUES(price), quantity=VALUES(quantity)");
                $stmt->bind_param("isssdss", $device_id, $color, $ram, $storage, $price, $quantity, $type);
                
                if ($stmt->execute()) {
                    $_SESSION['toast_message'] = "Variant added (or updated) successfully!";
                    $_SESSION['toast_type'] = 'success';
                    $redirect_suffix = (strpos($base_redirect_url, '?') === false ? '?' : '&') . "open_device_modal={$device_id}";

                    // Handle image upload for this new variant
                    if (!empty($_FILES['image']['name']) && $_FILES['image']['error'] == 0) {
                        $image_data = file_get_contents($_FILES['image']['tmp_name']);
                        // Use REPLACE to add or update image
                        $stmt2 = $conn->prepare("REPLACE INTO images (device_id, color, image_data) VALUES (?, ?, ?)");
                        $stmt2->bind_param("iss", $device_id, $color, $image_data);
                        $stmt2->execute();
                        $stmt2->close();
                    }
                } else {
                    throw new Exception("Failed to add variant: " . $stmt->error);
                }
                $stmt->close();
            } else {
                throw new Exception("Please fill all fields correctly.");
            }
            header("Location: " . $base_redirect_url . $redirect_suffix);
            exit;
        }

        // Upload Image (for existing variants)
        elseif (isset($_POST['upload_image'])) {
            $device_id = filter_input(INPUT_POST, 'device_id', FILTER_VALIDATE_INT);
            $color = trim($_POST['color']);
            if ($device_id && $color && !empty($_FILES['image']['name'])) {
                $image_data = file_get_contents($_FILES['image']['tmp_name']);
                // Use REPLACE to add or update image
                $stmt = $conn->prepare("REPLACE INTO images (device_id, color, image_data) VALUES (?, ?, ?)");
                $stmt->bind_param("iss", $device_id, $color, $image_data);
                if($stmt->execute()) {
                    $_SESSION['toast_message'] = "Image uploaded!";
                    $_SESSION['toast_type'] = 'success';
                    $redirect_suffix = (strpos($base_redirect_url, '?') === false ? '?' : '&') . "open_device_modal={$device_id}";
                } else {
                    throw new Exception("Upload failed: " . $stmt->error);
                }
                $stmt->close();
            } else {
                 throw new Exception("Invalid data for image upload.");
            }
            header("Location: " . $base_redirect_url . $redirect_suffix);
            exit;
        }

        // Update Variant
        elseif (isset($_POST['update_variant'])) {
            // *** FIX: Update using device_info_id (Primary Key) ***
            $device_info_id = filter_input(INPUT_POST, 'device_info_id', FILTER_VALIDATE_INT);
            $device_id = filter_input(INPUT_POST, 'device_id', FILTER_VALIDATE_INT); // Get device_id for redirect
            $color = trim($_POST['color']);
            $ram = trim($_POST['ram']);
            $storage = trim($_POST['storage']);
            $price = filter_input(INPUT_POST, 'price', FILTER_VALIDATE_FLOAT);
            $quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);
            $type = in_array($_POST['type'], ['new', 'refurbished', 'upcoming']) ? $_POST['type'] : 'new';
            $old_color = trim($_POST['old_color']); // Still need for updating image record

            if ($device_info_id && $color && $ram && $storage && $price > 0 && $quantity >= 0) {
                $stmt = $conn->prepare("UPDATE device_info SET color=?, ram=?, storage=?, price=?, quantity=?, type=? WHERE device_info_id=?");
                $stmt->bind_param("ssssdsi", $color, $ram, $storage, $price, $quantity, $type, $device_info_id);
                
                if ($stmt->execute()) {
                    $_SESSION['toast_message'] = "Variant updated!";
                    $_SESSION['toast_type'] = 'success';
                    $redirect_suffix = (strpos($base_redirect_url, '?') === false ? '?' : '&') . "open_device_modal={$device_id}";

                    // If color changed, update the images table
                    if ($color !== $old_color) {
                        $stmt2 = $conn->prepare("UPDATE images SET color=? WHERE device_id=? AND color=?");
                        $stmt2->bind_param("sis", $color, $device_id, $old_color);
                        $stmt2->execute();
                        $stmt2->close();
                    }
                } else {
                    throw new Exception("Update failed: " . $stmt->error);
                }
                $stmt->close();
            } else {
                 throw new Exception("Invalid data for variant update.");
            }
            header("Location: " . $base_redirect_url . $redirect_suffix);
            exit;
        }

        // Delete Image
        elseif (isset($_POST['delete_image'])) {
            $device_id = filter_input(INPUT_POST, 'device_id', FILTER_VALIDATE_INT);
            $color = $_POST['color'];
            $stmt = $conn->prepare("DELETE FROM images WHERE device_id=? AND color=?");
            $stmt->bind_param("is", $device_id, $color);
            if($stmt->execute()) {
                $_SESSION['toast_message'] = "Image removed.";
                $_SESSION['toast_type'] = 'success';
                $redirect_suffix = (strpos($base_redirect_url, '?') === false ? '?' : '&') . "open_device_modal={$device_id}";
            } else {
                throw new Exception("Failed to delete image: " . $stmt->error);
            }
            $stmt->close();
            header("Location: " . $base_redirect_url . $redirect_suffix);
            exit;
        }

        // Delete Variant
        elseif (isset($_POST['delete_variant'])) {
            // *** FIX: Delete using device_info_id (Primary Key) ***
            $device_info_id = filter_input(INPUT_POST, 'device_info_id', FILTER_VALIDATE_INT);
            $device_id = filter_input(INPUT_POST, 'device_id', FILTER_VALIDATE_INT); // Get device_id for redirect

            // Check if variant is in any orders
            $stmt_check = $conn->prepare("SELECT COUNT(*) FROM order_items WHERE variant_id = ?");
            $stmt_check->bind_param("i", $device_info_id);
            $stmt_check->execute();
            $stmt_check->bind_result($count);
            $stmt_check->fetch();
            $stmt_check->close();

            if ($count > 0) {
                throw new Exception("Cannot delete: This variant is part of an existing order.");
            } else {
                // We don't delete the image, as other variants might use it.
                // Admin can delete image manually using "Delete Image" button.
                
                $stmt_delete = $conn->prepare("DELETE FROM device_info WHERE device_info_id = ?");
                $stmt_delete->bind_param("i", $device_info_id);
                if($stmt_delete->execute()) {
                    $_SESSION['toast_message'] = "Variant deleted!";
                    $_SESSION['toast_type'] = 'success';
                    $redirect_suffix = (strpos($base_redirect_url, '?') === false ? '?' : '&') . "open_device_modal={$device_id}";
                } else {
                    throw new Exception("Failed to delete variant: " . $stmt_delete->error);
                }
                $stmt_delete->close();
            }
            header("Location: " . $base_redirect_url . $redirect_suffix);
            exit;
        }

        // Add Device
        elseif (isset($_POST['add_device'])) {
            $brand = trim($_POST['brand']);
            $model = trim($_POST['model_name']);
            if ($brand && $model) {
                $stmt = $conn->prepare("INSERT INTO device (brand, model_name) VALUES (?, ?)");
                $stmt->bind_param("ss", $brand, $model);
                if($stmt->execute()) {
                    $_SESSION['toast_message'] = "Device added!";
                    $_SESSION['toast_type'] = 'success';
                } else {
                    throw new Exception("Failed to add device: " . $stmt->error);
                }
                $stmt->close();
            } else {
                 throw new Exception("Brand and Model Name are required.");
            }
            header("Location: " . $base_redirect_url);
            exit;
        }

        // Update Device
        elseif (isset($_POST['update_device'])) {
            $id = filter_input(INPUT_POST, 'device_id', FILTER_VALIDATE_INT);
            $brand = trim($_POST['brand']);
            $model = trim($_POST['model_name']);
            if ($id && $brand && $model) {
                $stmt = $conn->prepare("UPDATE device SET brand=?, model_name=? WHERE device_id=?");
                $stmt->bind_param("ssi", $brand, $model, $id);
                if($stmt->execute()) {
                    $_SESSION['toast_message'] = "Device updated!";
                    $_SESSION['toast_type'] = 'success';
                } else {
                    throw new Exception("Update failed: " . $stmt->error);
                }
                $stmt->close();
            } else {
                 throw new Exception("Invalid data for device update.");
            }
            header("Location: " . $base_redirect_url);
            exit;
        }

        // Delete Device
        elseif (isset($_POST['delete_device'])) {
            $id = filter_input(INPUT_POST, 'device_id', FILTER_VALIDATE_INT);
            // Check for variants
            $stmt = $conn->prepare("SELECT COUNT(*) FROM device_info WHERE device_id=?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->bind_result($count);
            $stmt->fetch();
            $stmt->close();

            if ($count > 0) {
                throw new Exception("Cannot delete: Device has variants. Delete all variants first.");
            } else {
                // Also check for spec scores
                $stmt_scores = $conn->prepare("DELETE FROM device_scores WHERE device_id=?");
                $stmt_scores->bind_param("i", $id);
                $stmt_scores->execute();
                $stmt_scores->close();

                $stmt_device = $conn->prepare("DELETE FROM device WHERE device_id=?");
                $stmt_device->bind_param("i", $id);
                if($stmt_device->execute()) {
                    $_SESSION['toast_message'] = "Device deleted!";
                    $_SESSION['toast_type'] = 'success';
                } else {
                    throw new Exception("Failed to delete device: " . $stmt_device->error);
                }
                $stmt_device->close();
            }
            header("Location: " . $base_redirect_url);
            exit;
        }

    } catch (Exception $e) {
        $_SESSION['toast_message'] = $e->getMessage();
        $_SESSION['toast_type'] = 'error';
        log_error('Admin POST Error: ' . $e->getMessage());
        header("Location: " . $base_redirect_url . $redirect_suffix); // Redirect even on error
        exit;
    }
}

// Check for toast messages from session
if (isset($_SESSION['toast_message'])) {
    $message = $_SESSION['toast_message'];
    $message_type = $_SESSION['toast_type'];
    unset($_SESSION['toast_message']);
    unset($_SESSION['toast_type']);
}

// Check if we need to re-open a modal
if (isset($_GET['open_device_modal'])) {
    $open_modal_device_id = intval($_GET['open_device_modal']);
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

// Process search & sort
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$sort_by = isset($_GET['sort']) ? $_GET['sort'] : 'random';
$filter_brand = isset($_GET['brand']) ? trim($_GET['brand']) : '';
$filter_stock = isset($_GET['stock']) ? trim($_GET['stock']) : '';
$filter_condition = isset($_GET['condition']) ? trim($_GET['condition']) : '';
$filter_image = isset($_GET['has_image']) ? trim($_GET['has_image']) : '';

// Fetch distinct brands for the filter dropdown
$brands_sql = "SELECT DISTINCT brand FROM device ORDER BY brand ASC";
$brands_result = $conn->query($brands_sql);
$all_brands = [];
if ($brands_result) {
    while ($row = $brands_result->fetch_assoc()) {
        $all_brands[] = $row['brand'];
    }
}

// Build WHERE clause
$whereClauses = [];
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

if (!empty($filter_brand)) {
    $safe_brand = $conn->real_escape_string($filter_brand);
    $whereClauses[] = "d.brand = '{$safe_brand}'";
}
if (!empty($filter_condition)) {
    $safe_cond = $conn->real_escape_string($filter_condition);
    $whereClauses[] = "di.type = '{$safe_cond}'";
}
if ($filter_stock === 'in_stock') {
    $whereClauses[] = "di.quantity > 0";
} elseif ($filter_stock === 'out_of_stock') {
    $whereClauses[] = "di.quantity = 0";
}
if ($filter_image === 'yes') {
    $whereClauses[] = "EXISTS (SELECT 1 FROM images img WHERE img.device_id = d.device_id)";
} elseif ($filter_image === 'no') {
    $whereClauses[] = "NOT EXISTS (SELECT 1 FROM images img WHERE img.device_id = d.device_id)";
}

$whereSql = !empty($whereClauses) ? "WHERE " . implode(" AND ", $whereClauses) : "";

// Pagination
$limit = 15;
$page = max(1, isset($_GET['page']) ? intval($_GET['page']) : 1);
$offset = ($page - 1) * $limit;

// Count distinct devices
$count_sql = "SELECT COUNT(DISTINCT d.device_id) as total 
              FROM device d 
              LEFT JOIN device_info di ON d.device_id = di.device_id 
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
    default: $order_by_sql = "ORDER BY has_image ASC, d.brand, d.model_name";
}

// Main SQL query - GROUP BY DEVICE
$sql = "SELECT 
            d.device_id, 
            d.model_name, 
            d.brand, 
            ds.final_score,
            MIN(di.price) as min_price,
            MAX(di.price) as max_price,
            (CASE WHEN EXISTS (SELECT 1 FROM images img WHERE img.device_id = d.device_id) THEN 1 ELSE 2 END) as has_image
        FROM device d
        LEFT JOIN device_info di ON d.device_id = di.device_id
        LEFT JOIN device_scores ds ON d.device_id = ds.device_id
        $whereSql
        GROUP BY d.device_id
        $order_by_sql
        LIMIT $limit OFFSET $offset";
$result = $conn->query($sql);
if (!$result) {
    log_error('Device query error: ' . $conn->error);
}

// Fetch data for devices on this page
$device_images = [];
$variants_by_device = [];
$variant_images = [];
if ($result && $result->num_rows > 0) {
    $device_ids = [];
    $result->data_seek(0);
    while ($row = $result->fetch_assoc()) {
        $device_ids[] = $row['device_id'];
    }
    
    if (!empty($device_ids)) {
        $device_id_list = implode(",", $device_ids);

        // Fetch all device images
        $image_sql = "SELECT device_id, image_name, image_data, color FROM images WHERE device_id IN ($device_id_list)";
        $image_result = $conn->query($image_sql);
        if ($image_result) {
            while ($img_row = $image_result->fetch_assoc()) {
                $img_data = $img_row['image_data'];
                if (strpos($img_data, 'data:image') === 0) {
                    $variant_images[$img_row['device_id'] . '_' . $img_row['color']] = $img_data;
                } else {
                    $variant_images[$img_row['device_id'] . '_' . $img_row['color']] = "data:image/jpeg;base64," . base64_encode($img_data);
                }
                $device_images[$img_row['device_id']][] = $img_row;
            }
        } else {
            log_error('Image query error: ' . $conn->error);
        }
        
        // Fetch all variants
        $config_sql = "SELECT * FROM device_info WHERE device_id IN ($device_id_list) ORDER BY color, ram, storage";
        $config_result = $conn->query($config_sql);
        if ($config_result) {
            while ($config_row = $config_result->fetch_assoc()) {
                $variants_by_device[$config_row['device_id']][] = $config_row;
            }
        } else {
            log_error('Config query error: ' . $conn->error);
        }
    }
}

function buildPaginationUrl($page) {
    $params = $_GET;
    $params['page'] = $page;
    // Ensure we don't carry over the modal trigger on pagination
    unset($params['open_device_modal']); 
    return '?' . http_build_query($params);
}

// Set active page for sidebar
$active_page = 'devices';
$admin_name = $_SESSION['admin_name'] ?? 'Administrator'; // Ensure admin name is set for sidebar
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Manage Devices Inventory - GadgetGo</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f6f7f9; }
        :root { --sb-width: 270px; --sb-width-collapsed: 92px; }
        .main-content { margin-left: var(--sb-width); transition: margin-left 0.3s ease; min-height: 100vh; display: flex; flex-direction: column; }
        @media (max-width: 1024px) { .main-content { margin-left: var(--sb-width-collapsed); } }
        @media (max-width: 767px) { .main-content { margin-left: 0; } .mobile-toggle { display: block; } }
        
        .mobile-toggle { display: none; }
        @media (max-width: 767px) { .mobile-toggle { display: block; } }

        /* JS Modal/Toast states */
        .modal-overlay { opacity: 0; visibility: hidden; transition: all 0.3s; }
        .modal-overlay.show { opacity: 1; visibility: visible; }
        .modal-box { transform: scale(0.95); transition: all 0.3s; }
        .modal-overlay.show .modal-box { transform: scale(1); }
        .toast-notification { transform: translateX(120%); transition: transform 0.4s cubic-bezier(0.68, -0.55, 0.265, 1.55); }
        .toast-notification.show { transform: translateX(0); }

        /* Custom Scrollbar for variants modal */
        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #f1f1f1; border-radius: 4px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        
        /* Suggestions */
        .suggestions-dropdown { position: absolute; top: 100%; left: 0; right: 0; background: white; border-radius: 0.75rem; box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1); z-index: 50; border: 1px solid #e2e8f0; display: none; max-height: 250px; overflow-y: auto; margin-top: 0.25rem; }
        .suggestions-dropdown.active { display: block; }
        .suggestion-item { padding: 0.75rem 1rem; cursor: pointer; transition: background 0.2s; font-size: 0.875rem; color: #334155; }
        .suggestion-item:hover { background-color: #f8fafc; color: #2563eb; }
        
        /* Image slider container */
        .slider-images { display: flex; transition: transform 0.3s ease-in-out; }
    </style>
</head>
<body>

<?php if (file_exists('admin_sidebar.php')) { include 'admin_sidebar.php'; } ?>

<div class="main-content">
    <header class="bg-white/90 backdrop-blur-md border-b border-gray-200 h-16 flex items-center justify-between px-4 sm:px-8 shrink-0 z-20 sticky top-0">
        <div class="flex items-center gap-3">
            <button id="mobileSidebarBtn" class="mobile-toggle text-slate-500 hover:text-blue-600 p-2 rounded-lg bg-slate-50"><i class="fas fa-bars text-xl"></i></button>
            <h2 class="text-lg font-bold text-slate-800">Inventory Management</h2>
        </div>
        <div class="w-8 h-8 sm:w-10 sm:h-10 bg-gradient-to-br from-blue-600 to-indigo-600 rounded-full flex items-center justify-center text-white font-bold shadow-lg shadow-blue-200"><?php echo substr($admin_name, 0, 1); ?></div>
    </header>

    <main class="flex-1 p-4 sm:p-8">
        
        <!-- Inventory Rules & Quick Guide -->
        <div class="mb-8 relative rounded-3xl overflow-hidden bg-gradient-to-br from-slate-900 via-blue-900 to-indigo-900 text-white shadow-xl border border-slate-800">
            <!-- Decorative Elements -->
            <div class="absolute top-0 right-0 w-64 h-64 bg-white opacity-5 rounded-full blur-3xl -translate-y-1/2 translate-x-1/4 pointer-events-none"></div>
            <div class="absolute bottom-0 left-0 w-48 h-48 bg-blue-400 opacity-10 rounded-full blur-2xl translate-y-1/4 -translate-x-1/4 pointer-events-none"></div>
            
            <div class="relative p-6 sm:p-8">
                <div class="flex items-center gap-4 mb-6">
                    <div class="w-14 h-14 rounded-2xl bg-white/10 flex items-center justify-center backdrop-blur-md border border-white/20 shadow-inner">
                        <i class="fas fa-server text-2xl text-blue-300"></i>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-white tracking-tight">Inventory Architecture</h2>
                        <p class="text-blue-200 text-sm font-medium mt-1">Understanding how your database processes devices and stock.</p>
                    </div>
                </div>
                
                <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                    <!-- Rule 1 -->
                    <div class="bg-white/5 backdrop-blur-sm rounded-2xl p-5 border border-white/10 hover:bg-white/10 transition-colors shadow-sm">
                        <div class="flex items-center gap-3 mb-3 text-emerald-400">
                            <i class="fas fa-sitemap text-xl"></i>
                            <h3 class="font-bold text-sm tracking-wide uppercase">1. The Master Hierarchy</h3>
                        </div>
                        <p class="text-sm text-slate-300 leading-relaxed">Inventory uses a Parent-Child architecture. You must first create a <strong>Master Device</strong> (e.g. iPhone 14). Then, you populate that device with <strong>Variants</strong> (e.g. 128GB Red, 256GB Blue). This prevents database clutter.</p>
                    </div>
                    
                    <!-- Rule 2 -->
                    <div class="bg-white/5 backdrop-blur-sm rounded-2xl p-5 border border-white/10 hover:bg-white/10 transition-colors shadow-sm">
                        <div class="flex items-center gap-3 mb-3 text-amber-400">
                            <i class="fas fa-shield-alt text-xl"></i>
                            <h3 class="font-bold text-sm tracking-wide uppercase">2. Deletion Safeguards</h3>
                        </div>
                        <p class="text-sm text-slate-300 leading-relaxed">To prevent orphaned data, you <strong>cannot</strong> delete a Master Device if it has active variants. Furthermore, the system will block variant deletion if that specific item is currently tied to an active customer order.</p>
                    </div>
                    
                    <!-- Rule 3 -->
                    <div class="bg-white/5 backdrop-blur-sm rounded-2xl p-5 border border-white/10 hover:bg-white/10 transition-colors shadow-sm">
                        <div class="flex items-center gap-3 mb-3 text-pink-400">
                            <i class="fas fa-project-diagram text-xl"></i>
                            <h3 class="font-bold text-sm tracking-wide uppercase">3. Shared Image Assets</h3>
                        </div>
                        <p class="text-sm text-slate-300 leading-relaxed">To save immense server space, images are mathematically mapped to the <strong>Color</strong> string. Uploading an image for "Space Black" will automatically render that image across all storage variants (128GB, 256GB) sharing that exact color name.</p>
                    </div>
                </div>
            </div>
        </div>

        <form method="GET" action="" id="filterForm">
            <!-- Control Bar -->
            <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-4 mb-6 flex flex-col md:flex-row items-center justify-between gap-4">
                
                <button type="button" onclick="showAddDeviceModal()" class="w-full md:w-auto bg-emerald-500 hover:bg-emerald-600 text-white font-medium py-2.5 px-5 rounded-xl transition-colors flex items-center justify-center gap-2 shadow-sm">
                    <i class="fas fa-plus"></i> Add New Phone
                </button>
                
                <div class="flex flex-col w-full gap-4">
                    <!-- Search & Sort Row -->
                    <div class="flex flex-col md:flex-row gap-4">
                        <div class="relative w-full md:flex-1">
                            <i class="fas fa-search absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"></i>
                            <input type="text" name="search" id="searchInput" class="w-full pl-11 pr-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" placeholder="Search brands or models..." value="<?php echo htmlspecialchars($search); ?>" autocomplete="off">
                            <div id="suggestions" class="suggestions-dropdown custom-scrollbar"></div>
                        </div>
                        
                        <select name="sort" onchange="this.form.submit()" class="w-full md:w-auto py-2.5 px-4 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm cursor-pointer">
                            <option value="random" <?php echo ($sort_by == 'random') ? 'selected' : ''; ?>>Sort by Default</option>
                            <option value="price_asc" <?php echo ($sort_by == 'price_asc') ? 'selected' : ''; ?>>Price: Low to High</option>
                            <option value="price_desc" <?php echo ($sort_by == 'price_desc') ? 'selected' : ''; ?>>Price: High to Low</option>
                            <option value="spec_desc" <?php echo ($sort_by == 'spec_desc') ? 'selected' : ''; ?>>Spec Score: High to Low</option>
                            <option value="spec_asc" <?php echo ($sort_by == 'spec_asc') ? 'selected' : ''; ?>>Spec Score: Low to High</option>
                        </select>
                    </div>

                    <!-- Filters Row -->
                    <div class="flex flex-col md:flex-row gap-3">
                        <select name="brand" onchange="this.form.submit()" class="w-full md:flex-1 py-2 px-3 rounded-lg border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 outline-none transition-all text-xs font-medium text-slate-700 cursor-pointer">
                            <option value="">📱 All Brands</option>
                            <?php foreach($all_brands as $b): ?>
                                <option value="<?php echo htmlspecialchars($b); ?>" <?php echo ($filter_brand == $b) ? 'selected' : ''; ?>><?php echo htmlspecialchars($b); ?></option>
                            <?php endforeach; ?>
                        </select>

                        <select name="stock" onchange="this.form.submit()" class="w-full md:flex-1 py-2 px-3 rounded-lg border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 outline-none transition-all text-xs font-medium text-slate-700 cursor-pointer">
                            <option value="">📦 Any Stock Status</option>
                            <option value="in_stock" <?php echo ($filter_stock == 'in_stock') ? 'selected' : ''; ?>>✅ In Stock</option>
                            <option value="out_of_stock" <?php echo ($filter_stock == 'out_of_stock') ? 'selected' : ''; ?>>❌ Out of Stock</option>
                        </select>

                        <select name="condition" onchange="this.form.submit()" class="w-full md:flex-1 py-2 px-3 rounded-lg border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 outline-none transition-all text-xs font-medium text-slate-700 cursor-pointer">
                            <option value="">🏷️ Any Condition</option>
                            <option value="new" <?php echo ($filter_condition == 'new') ? 'selected' : ''; ?>>✨ Brand New</option>
                            <option value="refurbished" <?php echo ($filter_condition == 'refurbished') ? 'selected' : ''; ?>>🔧 Refurbished</option>
                            <option value="upcoming" <?php echo ($filter_condition == 'upcoming') ? 'selected' : ''; ?>>⏳ Upcoming</option>
                        </select>

                        <select name="has_image" onchange="this.form.submit()" class="w-full md:flex-1 py-2 px-3 rounded-lg border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 outline-none transition-all text-xs font-medium text-slate-700 cursor-pointer">
                            <option value="">🖼️ Image Status (All)</option>
                            <option value="yes" <?php echo ($filter_image == 'yes') ? 'selected' : ''; ?>>📸 With Images</option>
                            <option value="no" <?php echo ($filter_image == 'no') ? 'selected' : ''; ?>>⚠️ Missing Images</option>
                        </select>

                        <button type="submit" class="w-full md:w-auto bg-blue-600 hover:bg-blue-700 text-white py-2 px-4 rounded-lg transition-colors flex items-center justify-center shadow-sm text-xs font-bold whitespace-nowrap">
                            <i class="fas fa-filter mr-1.5"></i> Apply
                        </button>
                        
                        <?php if(!empty($search) || !empty($filter_brand) || !empty($filter_stock) || !empty($filter_condition) || !empty($filter_image)): ?>
                            <a href="?" class="w-full md:w-auto bg-slate-100 hover:bg-slate-200 text-slate-600 py-2 px-4 rounded-lg transition-colors flex items-center justify-center shadow-sm text-xs font-bold whitespace-nowrap" title="Clear Filters">
                                <i class="fas fa-times mr-1.5"></i> Clear
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>


            <!-- Product Grid -->
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">
                <?php
                if ($result && $result->num_rows > 0) {
                    $result->data_seek(0);
                    while ($device = $result->fetch_assoc()) {
                        $device_id = $device['device_id'];
                        $full_device_name = htmlspecialchars($device["brand"] . " " . $device["model_name"], ENT_QUOTES);
                        $variants = $variants_by_device[$device_id] ?? [];
                        $images = $device_images[$device_id] ?? [];
                        $variants_json = htmlspecialchars(json_encode($variants, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) ?: '[]', ENT_QUOTES, 'UTF-8');
                        $images_json = htmlspecialchars(json_encode($images, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) ?: '[]', ENT_QUOTES, 'UTF-8');
                        
                        // Filter variant images to only include those for the current device to save massive HTML memory overhead!
                        $current_device_images = [];
                        foreach ($variant_images as $k => $img64) {
                            if (strpos($k, $device_id . '_') === 0) {
                                $current_device_images[$k] = $img64;
                            }
                        }
                        $variant_images_json = htmlspecialchars(json_encode($current_device_images, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}', ENT_QUOTES, 'UTF-8');

                ?>
                        <div class='bg-white rounded-2xl shadow-sm hover:shadow-md transition-shadow border border-slate-200 overflow-hidden flex flex-col group'>
                            <div class="p-4 flex gap-4 border-b border-slate-100 items-start">
                                <!-- Image Slider -->
                                <div class="w-24 h-24 sm:w-32 sm:h-32 rounded-xl bg-slate-50 border border-slate-100 flex-shrink-0 relative overflow-hidden image-slider" data-current="0">
                                    <div class="slider-images w-full h-full">
                                        <?php
                                        if (!empty($images)) {
                                            foreach ($images as $image) {
                                                $src = (strpos($image['image_data'], 'data:image') === 0) ? $image['image_data'] : "data:image/jpeg;base64," . base64_encode($image['image_data']);
                                                echo "<img class='w-full h-full object-contain shrink-0 slider-image' src='" . $src . "' alt='" . htmlspecialchars($image['image_name'] ?? 'Device') . "'>";
                                            }
                                        } else {
                                            echo "<div class='w-full h-full flex flex-col items-center justify-center text-slate-300 shrink-0'><i class='fas fa-mobile-alt text-3xl mb-1'></i><span class='text-[10px]'>No Image</span></div>";
                                        }
                                        ?>
                                    </div>
                                    <?php if (count($images) > 1): ?>
                                        <div class="absolute inset-0 flex items-center justify-between px-1 opacity-0 group-hover:opacity-100 transition-opacity">
                                            <button type="button" class="slider-btn prev w-6 h-6 rounded-full bg-black/40 text-white flex items-center justify-center hover:bg-blue-600 transition disabled:opacity-30 disabled:hover:bg-black/40"><i class="fas fa-chevron-left text-[10px]"></i></button>
                                            <button type="button" class="slider-btn next w-6 h-6 rounded-full bg-black/40 text-white flex items-center justify-center hover:bg-blue-600 transition disabled:opacity-30 disabled:hover:bg-black/40"><i class="fas fa-chevron-right text-[10px]"></i></button>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="flex-1">
                                    <h2 class="font-bold text-slate-800 text-lg leading-tight mb-1"><?php echo $full_device_name; ?></h2>
                                    <p class="text-xs text-slate-500 font-mono mb-2">ID: #<?php echo $device_id; ?></p>
                                    <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-blue-50 text-blue-700 text-xs font-semibold">
                                        <i class="fas fa-microchip"></i> <?php echo count($variants); ?> Variant<?php echo count($variants) !== 1 ? 's' : ''; ?>
                                    </div>
                                    <?php if($device['min_price'] > 0): ?>
                                        <div class="mt-2 text-sm font-bold text-emerald-600">From ₹<?php echo number_format($device['min_price'], 2); ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <div class="p-4 bg-slate-50/50 flex flex-wrap gap-2 mt-auto">
                                <?php 
                                    $js_brand = htmlspecialchars(addslashes($device['brand']), ENT_QUOTES);
                                    $js_model = htmlspecialchars(addslashes($device['model_name']), ENT_QUOTES);
                                    $js_fullname = htmlspecialchars(addslashes($device['brand'] . ' ' . $device['model_name']), ENT_QUOTES);
                                ?>
                                <button type="button" data-device-id="<?php echo $device_id; ?>" data-device-name="<?php echo $full_device_name; ?>" data-variants="<?php echo $variants_json; ?>" data-variant-images="<?php echo $variant_images_json; ?>" onclick="openVariantsModalFromBtn(this)" class="flex-1 bg-white border border-blue-200 text-blue-600 hover:bg-blue-50 py-2 rounded-lg text-sm font-medium transition-colors shadow-sm"><i class="fas fa-list-ul mr-1"></i> Variants</button>
                                <button type="button" onclick="showUpdateDeviceModal(<?php echo $device_id; ?>, '<?php echo $js_brand; ?>', '<?php echo $js_model; ?>')" class="flex-1 bg-white border border-amber-200 text-amber-600 hover:bg-amber-50 py-2 rounded-lg text-sm font-medium transition-colors shadow-sm"><i class="fas fa-edit mr-1"></i> Edit</button>
                                <button type="button" onclick="showDeleteDeviceModal(<?php echo $device_id; ?>, '<?php echo $js_fullname; ?>', <?php echo count($variants); ?>)" class="flex-1 bg-white border border-red-200 text-red-600 hover:bg-red-50 py-2 rounded-lg text-sm font-medium transition-colors shadow-sm"><i class="fas fa-trash-alt mr-1"></i> Delete</button>
                            </div>
                        </div>
                <?php
                    }
                } else {
                    echo "<div class='col-span-full py-16 text-center text-slate-500 bg-white rounded-2xl border border-slate-200 border-dashed'><i class='fas fa-box-open text-4xl mb-3 opacity-50'></i><p class='text-lg'>No devices found matching your criteria.</p></div>";
                }
                ?>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
                <div class="mt-8 flex justify-center items-center gap-2">
                    <?php if ($page > 1): ?>
                        <a href="<?php echo buildPaginationUrl($page - 1); ?>" class="px-4 py-2 rounded-xl bg-white border border-slate-200 text-slate-600 hover:border-blue-500 hover:text-blue-600 transition-colors shadow-sm font-medium"><i class="fas fa-chevron-left mr-1"></i> Prev</a>
                    <?php endif; ?>
                    
                    <span class="px-4 py-2 rounded-xl bg-blue-50 text-blue-700 font-semibold border border-blue-100">Page <?php echo $page; ?> of <?php echo $total_pages; ?></span>
                    
                    <?php if ($page < $total_pages): ?>
                        <a href="<?php echo buildPaginationUrl($page + 1); ?>" class="px-4 py-2 rounded-xl bg-white border border-slate-200 text-slate-600 hover:border-blue-500 hover:text-blue-600 transition-colors shadow-sm font-medium">Next <i class="fas fa-chevron-right ml-1"></i></a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

        </form>
    </main>
</div>

<!-- ================= MODALS ================= -->

<!-- Image Preview Modal -->
<div id="imagePreviewModal" class="modal-overlay fixed inset-0 z-[1300] flex items-center justify-center bg-slate-900/90 backdrop-blur-md p-4" onclick="closeModal('imagePreviewModal')">
    <div class="relative max-w-4xl w-full max-h-[90vh] flex flex-col items-center justify-center" onclick="event.stopPropagation()">
        <button onclick="closeModal('imagePreviewModal')" class="absolute -top-12 right-0 text-white hover:text-red-400 transition-colors bg-slate-800 hover:bg-slate-700 rounded-full w-10 h-10 flex items-center justify-center shadow-lg"><i class="fas fa-times text-xl"></i></button>
        <div class="bg-white/5 p-2 rounded-2xl border border-white/10 shadow-2xl overflow-hidden flex flex-col md:flex-row max-h-[85vh]">
            <img id="previewImageEl" src="" class="max-w-full md:max-w-xl max-h-[50vh] md:max-h-[80vh] object-contain rounded-xl shadow-inner bg-slate-900/50">
            <div class="p-6 md:w-80 flex flex-col justify-center text-white">
                <h4 id="previewImageTitle" class="text-2xl font-bold mb-4 flex items-center gap-2"><i class="fas fa-mobile-alt text-emerald-400"></i> <span></span></h4>
                <div class="space-y-3 bg-slate-800/80 rounded-xl p-4 border border-slate-700/50 backdrop-blur-sm">
                    <div class="flex justify-between items-center border-b border-slate-600/50 pb-2">
                        <span class="text-slate-400 text-xs uppercase font-bold tracking-wider">Price</span>
                        <span id="previewPrice" class="font-semibold text-emerald-400"></span>
                    </div>
                    <div class="flex justify-between items-center border-b border-slate-600/50 pb-2">
                        <span class="text-slate-400 text-xs uppercase font-bold tracking-wider">Stock</span>
                        <span id="previewStock" class="font-semibold"></span>
                    </div>
                    <div class="flex justify-between items-center">
                        <span class="text-slate-400 text-xs uppercase font-bold tracking-wider">Condition</span>
                        <span id="previewCondition" class="font-semibold text-blue-400 capitalize"></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- 1. Generic Modal (Add/Edit/Delete Device) -->
<div id="genericModal" class="modal-overlay fixed inset-0 z-[1200] flex items-center justify-center bg-slate-900/50 backdrop-blur-sm p-4">
    <div class="modal-box bg-white rounded-2xl shadow-xl w-full max-w-md overflow-hidden border border-slate-100">
        <div class="p-6 border-b border-slate-100 flex justify-between items-center bg-slate-50/50">
            <h3 class="font-bold text-lg text-slate-800 flex items-center gap-2" id="genericModalTitle">Title</h3>
            <button onclick="closeModal('genericModal')" class="text-slate-400 hover:text-red-500 transition-colors"><i class="fas fa-times text-xl"></i></button>
        </div>
        <div class="p-6" id="genericModalBody">
            <!-- Dynamic Content -->
        </div>
    </div>
</div>

<!-- 2. Variants Management Modal (Large) -->
<div id="variantsModal" class="modal-overlay fixed inset-0 z-[1100] flex items-center justify-center bg-slate-900/50 backdrop-blur-sm p-4">
    <div class="modal-box bg-white rounded-2xl shadow-xl w-full max-w-5xl overflow-hidden border border-slate-100 flex flex-col max-h-[90vh]">
        <div class="p-6 border-b border-slate-100 flex justify-between items-center bg-slate-50/50 shrink-0">
            <h3 class="font-bold text-lg text-slate-800 flex items-center gap-2"><i class="fas fa-list-ul text-blue-500"></i> Manage Variants for <span id="vmDeviceName" class="text-blue-600"></span></h3>
            <button onclick="closeModal('variantsModal')" class="text-slate-400 hover:text-red-500 transition-colors"><i class="fas fa-times text-xl"></i></button>
        </div>
        <div class="p-6 overflow-y-auto custom-scrollbar flex-1 bg-slate-50" id="variantsModalBody">
            
            <!-- Add New Variant Section -->
            <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm mb-6 relative overflow-hidden group">
                <div class="absolute top-0 left-0 w-1.5 h-full bg-emerald-500 rounded-l-2xl"></div>
                <h4 class="font-bold text-slate-800 mb-5 flex items-center gap-2"><i class="fas fa-plus-circle text-emerald-500"></i> Add New Variant</h4>
                <form method="POST" enctype="multipart/form-data" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-x-4 gap-y-4">
                    <input type="hidden" name="device_id" id="vmDeviceIdInput">
                    
                    <div class="relative">
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Color Finish</label>
                        <div class="relative">
                            <i class="fas fa-palette absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                            <input type="text" name="color" placeholder="e.g. Space Gray" class="w-full bg-slate-50 border border-slate-200 text-slate-800 text-sm rounded-xl focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 block pl-8 pr-3 py-2 transition-colors" required>
                        </div>
                    </div>
                    <div class="relative">
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Memory (RAM)</label>
                        <div class="relative">
                            <i class="fas fa-memory absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                            <input type="text" name="ram" placeholder="e.g. 8" class="w-full bg-slate-50 border border-slate-200 text-slate-800 text-sm rounded-xl focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 block pl-8 pr-3 py-2 transition-colors" required>
                        </div>
                    </div>
                    <div class="relative">
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Storage Capacity</label>
                        <div class="relative">
                            <i class="fas fa-hdd absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                            <input type="text" name="storage" placeholder="e.g. 256" class="w-full bg-slate-50 border border-slate-200 text-slate-800 text-sm rounded-xl focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 block pl-8 pr-3 py-2 transition-colors" required>
                        </div>
                    </div>
                    <div class="relative">
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Selling Price</label>
                        <div class="relative">
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-emerald-500 font-bold text-sm">₹</span>
                            <input type="number" step="0.01" name="price" min="0" placeholder="0.00" class="w-full bg-slate-50 border border-slate-200 text-emerald-700 font-bold text-sm rounded-xl focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 block pl-8 pr-3 py-2 transition-colors" required>
                        </div>
                    </div>
                    <div class="relative">
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Stock Qty</label>
                        <div class="relative">
                            <i class="fas fa-boxes absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                            <input type="number" name="quantity" min="0" value="0" class="w-full bg-slate-50 border border-slate-200 text-slate-800 text-sm rounded-xl focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 block pl-8 pr-3 py-2 transition-colors" required>
                        </div>
                    </div>
                    <div class="relative">
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Condition Type</label>
                        <div class="relative">
                            <i class="fas fa-tag absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                            <select name="type" class="w-full bg-slate-50 border border-slate-200 text-slate-800 text-sm rounded-xl focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 block pl-8 pr-8 py-2 transition-colors appearance-none cursor-pointer" required>
                                <option value="new">Brand New</option>
                                <option value="refurbished">Refurbished</option>
                                <option value="upcoming">Upcoming / Out of Stock</option>
                            </select>
                            <i class="fas fa-chevron-down absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                        </div>
                    </div>
                    <div class="relative md:col-span-2 xl:col-span-2">
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Variant Image (Optional)</label>
                        <div class="relative w-full h-[38px] bg-slate-50 border border-slate-200 rounded-xl flex items-center overflow-hidden group-hover/file:border-emerald-400 transition-colors">
                            <input type="file" name="image" accept="image/*" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10">
                            <div class="flex items-center w-full px-3 text-sm text-slate-500">
                                <i class="fas fa-image mr-2 text-slate-400"></i>
                                <span class="truncate">Choose a primary image...</span>
                            </div>
                            <div class="h-full px-4 bg-slate-200 text-slate-600 font-medium text-xs flex items-center border-l border-slate-300 pointer-events-none">Browse</div>
                        </div>
                    </div>
                    
                    <div class="lg:col-span-3 xl:col-span-4 flex justify-end mt-2 pt-4 border-t border-slate-100">
                        <button type="submit" name="add_variant" class="bg-gradient-to-r from-emerald-500 to-teal-500 hover:from-emerald-600 hover:to-teal-600 text-white font-medium py-2.5 px-6 rounded-xl transition-all flex items-center gap-2 shadow-md hover:shadow-lg text-sm">
                            <i class="fas fa-plus"></i> Create Variant
                        </button>
                    </div>
                </form>
            </div>

            <!-- Existing Variants List -->
            <div id="vmVariantsList" class="space-y-4">
                <!-- Populated via JS -->
            </div>

        </div>
    </div>
</div>

<!-- Toast Notification -->
<div id="toastNotification" class="toast-notification fixed bottom-6 right-6 z-50 flex items-center gap-3 px-5 py-4 rounded-xl shadow-lg border border-slate-100 bg-white max-w-sm">
    <div id="toastIcon" class="w-8 h-8 rounded-full flex items-center justify-center shrink-0"></div>
    <div id="toastMessage" class="text-slate-800 font-medium text-sm"></div>
</div>

<script>
    // Toast logic
    let toastTimeout;
    function showToast(message, type = 'success') {
        const toast = document.getElementById('toastNotification');
        const iconContainer = document.getElementById('toastIcon');
        const msgContainer = document.getElementById('toastMessage');
        
        clearTimeout(toastTimeout);
        toast.classList.remove('show');
        
        setTimeout(() => {
            msgContainer.textContent = message;
            if(type === 'success') {
                iconContainer.className = 'w-8 h-8 rounded-full flex items-center justify-center shrink-0 bg-emerald-50 text-emerald-500';
                iconContainer.innerHTML = '<i class="fas fa-check"></i>';
                toast.style.borderLeft = '4px solid #10b981';
            } else {
                iconContainer.className = 'w-8 h-8 rounded-full flex items-center justify-center shrink-0 bg-red-50 text-red-500';
                iconContainer.innerHTML = '<i class="fas fa-exclamation-circle"></i>';
                toast.style.borderLeft = '4px solid #ef4444';
            }
            toast.classList.add('show');
            toastTimeout = setTimeout(() => { toast.classList.remove('show'); }, 4000);
        }, 100);
    }

    <?php if(!empty($message)): ?>
        showToast(<?php echo json_encode($message); ?>, "<?php echo $message_type; ?>");
    <?php endif; ?>



    // Modals
    function openModal(id) { document.getElementById(id).classList.add('show'); }
    function closeModal(id) { document.getElementById(id).classList.remove('show'); }

    // Dynamic Edit/Delete Modals
    function showAddDeviceModal() {
        document.getElementById('genericModalTitle').innerHTML = '<i class="fas fa-plus-circle text-emerald-500"></i> Add New Phone';
        document.getElementById('genericModalBody').innerHTML = `
            <form method="POST" class="space-y-4">
                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Brand</label>
                    <input type="text" name="brand" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 outline-none transition text-sm" required>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Model Name</label>
                    <input type="text" name="model_name" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 outline-none transition text-sm" required>
                </div>
                <div class="flex gap-3 pt-2 mt-6">
                    <button type="button" onclick="closeModal('genericModal')" class="flex-1 px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 transition font-medium">Cancel</button>
                    <button type="submit" name="add_device" class="flex-1 px-4 py-2.5 rounded-xl bg-emerald-500 hover:bg-emerald-600 text-white transition font-medium">Add Phone</button>
                </div>
            </form>
        `;
        openModal('genericModal');
    }

    function showUpdateDeviceModal(id, brand, model) {
        document.getElementById('genericModalTitle').innerHTML = '<i class="fas fa-edit text-amber-500"></i> Edit Phone';
        document.getElementById('genericModalBody').innerHTML = `
            <form method="POST" class="space-y-4">
                <input type="hidden" name="device_id" value="${id}">
                
                <div class="p-3 bg-amber-50 border border-amber-100 rounded-xl flex items-start gap-3 mb-4">
                    <i class="fas fa-exclamation-triangle text-amber-500 mt-0.5"></i>
                    <p class="text-sm text-amber-800 leading-relaxed"><strong>Warning:</strong> Updating this will affect all variants currently linked to this phone model.</p>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Brand</label>
                    <input type="text" name="brand" value="${brand}" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 outline-none transition text-sm" required>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Model Name</label>
                    <input type="text" name="model_name" value="${model}" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 outline-none transition text-sm" required>
                </div>
                <div class="flex gap-3 pt-2 mt-6">
                    <button type="button" onclick="closeModal('genericModal')" class="flex-1 px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 transition font-medium">Cancel</button>
                    <button type="submit" name="update_device" class="flex-1 px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-white transition font-medium">Update Phone</button>
                </div>
            </form>
        `;
        openModal('genericModal');
    }

    function showDeleteDeviceModal(id, name, variantsCount) {
        document.getElementById('genericModalTitle').innerHTML = '<i class="fas fa-trash-alt text-red-500"></i> Delete Phone';
        
        let warningHtml = '';
        let disableDelete = false;

        if (variantsCount > 0) {
            warningHtml = `
                <div class="p-3 bg-red-50 border border-red-100 rounded-xl flex items-start gap-3 mb-4">
                    <i class="fas fa-ban text-red-500 mt-0.5 text-lg"></i>
                    <div class="text-sm text-red-800 leading-relaxed">
                        <strong>Cannot Delete:</strong> This phone has ${variantsCount} active variant(s). 
                        You must manually delete all variants inside the "Manage Variants" section before deleting the phone.
                    </div>
                </div>
            `;
            disableDelete = true;
        } else {
            warningHtml = `
                <div class="p-3 bg-red-50 border border-red-100 rounded-xl flex items-start gap-3 mb-4">
                    <i class="fas fa-exclamation-triangle text-red-500 mt-0.5"></i>
                    <p class="text-sm text-red-800 leading-relaxed"><strong>Warning:</strong> Deleting this phone will also permanently erase its base configuration and specs. This cannot be undone.</p>
                </div>
            `;
        }

        document.getElementById('genericModalBody').innerHTML = `
            <form method="POST" class="space-y-4">
                <input type="hidden" name="device_id" value="${id}">
                ${warningHtml}
                ${!disableDelete ? `<p class="text-slate-700">Are you sure you want to delete <strong>${name}</strong>?</p>` : ''}
                <div class="flex gap-3 pt-2 mt-6">
                    <button type="button" onclick="closeModal('genericModal')" class="flex-1 px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 transition font-medium">Cancel</button>
                    <button type="submit" name="delete_device" class="flex-1 px-4 py-2.5 rounded-xl bg-red-500 hover:bg-red-600 text-white transition font-medium disabled:opacity-50 disabled:cursor-not-allowed" ${disableDelete ? 'disabled' : ''}>Yes, Delete Phone</button>
                </div>
            </form>
        `;
        openModal('genericModal');
    }

    // Variants Modal Rendering
    function openVariantsModalFromBtn(btn) {
        try {
            const deviceId = btn.getAttribute('data-device-id');
            const deviceName = btn.getAttribute('data-device-name');
            const variantsJson = btn.getAttribute('data-variants');
            const variantImagesJson = btn.getAttribute('data-variant-images');
            openVariantsModal(deviceId, deviceName, variantsJson, variantImagesJson);
        } catch(e) {
            alert("Error opening variants: " + e.message);
        }
    }
    
    function openVariantsModal(deviceId, deviceName, variantsJson, variantImagesJson) {
        try {
            document.getElementById('vmDeviceName').textContent = deviceName;
            document.getElementById('vmDeviceIdInput').value = deviceId;
            
            const variants = JSON.parse(variantsJson);
            const variantImages = JSON.parse(variantImagesJson);
            const listContainer = document.getElementById('vmVariantsList');
            
            if(variants.length === 0) {
                listContainer.innerHTML = '<div class="text-center py-8 text-slate-400 bg-white rounded-xl border border-slate-200 border-dashed"><i class="fas fa-microchip text-3xl mb-2 opacity-50"></i><p>No variants exist for this phone yet.</p></div>';
            } else {
                let html = '';
                variants.forEach(v => {
                    const imgKey = v.device_id + '_' + v.color;
                    const imgData = variantImages[imgKey];
                    
                    const safeColor = v.color ? String(v.color).replace(/"/g, '&quot;') : '';
                    const safeVariantName = String((v.color || '') + ' ' + (v.ram || '') + ' ' + (v.storage || '')).replace(/'/g, "\\'").replace(/"/g, '&quot;');
                    let stockStatusHtml = '';
                    if (v.quantity > 5) {
                        stockStatusHtml = `<span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-700"><i class="fas fa-check-circle mr-1"></i> In Stock</span>`;
                    } else if (v.quantity > 0) {
                        stockStatusHtml = `<span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-700"><i class="fas fa-exclamation-triangle mr-1"></i> Low Stock</span>`;
                    } else {
                        stockStatusHtml = `<span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-red-100 text-red-700"><i class="fas fa-times-circle mr-1"></i> Out of Stock</span>`;
                    }

                    let imageSection = '';
                    if(imgData) {
                        imageSection = `
                            <div class="w-full h-32 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-center p-2 relative group overflow-hidden shadow-inner cursor-pointer" onclick="openImagePreview('${imgData}', '${safeVariantName}', '${v.price}', '${v.quantity}', '${v.type}')">
                                <img src="${imgData}" class="max-w-full max-h-full object-contain transition-transform group-hover:scale-110 duration-300">
                                <div class="absolute inset-0 bg-slate-900/60 flex flex-col items-center justify-center opacity-0 group-hover:opacity-100 transition-all duration-300 backdrop-blur-sm gap-2">
                                    <span class="text-white text-xs font-medium bg-black/40 px-3 py-1 rounded-full"><i class="fas fa-search-plus"></i> View Full Size</span>
                                    <form method="POST" class="w-full flex justify-center" onclick="event.stopPropagation()">
                                        <input type="hidden" name="device_id" value="${v.device_id}">
                                        <input type="hidden" name="color" value="${safeColor}">
                                        <button type="submit" name="delete_image" class="bg-red-500 hover:bg-red-600 text-white rounded-lg px-3 py-1.5 shadow-md text-xs font-medium flex items-center gap-1.5 transform translate-y-4 group-hover:translate-y-0 transition-all duration-300" onclick="return confirm('Are you sure you want to delete this variant image?')"><i class="fas fa-trash"></i> Remove Image</button>
                                    </form>
                                </div>
                            </div>
                        `;
                    } else {
                        imageSection = `
                            <div class="w-full h-32 rounded-xl bg-slate-50 border-2 border-slate-200 border-dashed flex flex-col items-center justify-center text-slate-400 relative overflow-hidden transition-colors hover:border-blue-400 hover:bg-blue-50/50">
                                <i class="fas fa-cloud-upload-alt text-3xl mb-2 text-slate-300"></i>
                                <span class="text-[10px] font-medium text-slate-500">Upload Image</span>
                                <form method="POST" enctype="multipart/form-data" class="absolute inset-0 flex flex-col justify-end p-2 opacity-0 hover:opacity-100 transition-opacity bg-white/80 backdrop-blur-sm">
                                    <input type="hidden" name="device_id" value="${v.device_id}">
                                    <input type="hidden" name="color" value="${safeColor}">
                                    <input type="file" name="image" accept="image/*" required class="text-[10px] w-full text-slate-500 file:mr-2 file:py-1 file:px-2 file:rounded-md file:border-0 file:text-[10px] file:font-semibold file:bg-blue-100 file:text-blue-700 hover:file:bg-blue-200 cursor-pointer mb-1">
                                    <button type="submit" name="upload_image" class="w-full bg-blue-600 text-white hover:bg-blue-700 py-1.5 rounded-md text-[10px] font-bold shadow-sm transition-colors"><i class="fas fa-upload mr-1"></i> Save Image</button>
                                </form>
                            </div>
                        `;
                    }

                    html += `
                    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm relative hover:shadow-md hover:border-blue-300 transition-all duration-300 group">
                        <div class="absolute top-0 left-0 w-1.5 h-full bg-blue-500 rounded-l-2xl opacity-0 group-hover:opacity-100 transition-opacity"></div>
                        <div class="flex flex-col md:flex-row gap-6 items-start">
                            <div class="w-full md:w-40 shrink-0">
                                ${imageSection}
                                <div class="mt-2 flex flex-col items-center gap-1.5">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-medium bg-slate-100 text-slate-600">ID: #${v.device_info_id}</span>
                                    ${stockStatusHtml}
                                </div>
                            </div>
                            <div class="flex-1 w-full">
                                <form method="POST" id="form_variant_${v.device_info_id}" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-x-4 gap-y-3" onsubmit="event.preventDefault(); showConfirmSaveModal('form_variant_${v.device_info_id}', '${safeVariantName}', '${deviceName.replace(/'/g, "\\'")}', '${imgData || ''}');">
                                    <input type="hidden" name="device_info_id" value="${v.device_info_id}">
                                    <input type="hidden" name="device_id" value="${v.device_id}">
                                    <input type="hidden" name="old_color" value="${safeColor}">
                                    
                                    <div class="relative">
                                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Color Finish</label>
                                        <div class="relative">
                                            <i class="fas fa-palette absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                                            <input type="text" name="color" value="${safeColor}" data-original="${safeColor}" required class="w-full bg-slate-50 border border-slate-200 text-slate-800 text-sm rounded-xl focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 block pl-8 pr-3 py-2 transition-colors">
                                        </div>
                                    </div>
                                    <div class="relative">
                                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Memory (RAM)</label>
                                        <div class="relative">
                                            <i class="fas fa-memory absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                                            <input type="text" name="ram" value="${v.ram}" data-original="${v.ram}" required class="w-full bg-slate-50 border border-slate-200 text-slate-800 text-sm rounded-xl focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 block pl-8 pr-3 py-2 transition-colors">
                                        </div>
                                    </div>
                                    <div class="relative">
                                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Storage Capacity</label>
                                        <div class="relative">
                                            <i class="fas fa-hdd absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                                            <input type="text" name="storage" value="${v.storage}" data-original="${v.storage}" required class="w-full bg-slate-50 border border-slate-200 text-slate-800 text-sm rounded-xl focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 block pl-8 pr-3 py-2 transition-colors">
                                        </div>
                                    </div>
                                    <div class="relative">
                                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Selling Price</label>
                                        <div class="relative">
                                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-emerald-500 font-bold text-sm">₹</span>
                                            <input type="number" step="0.01" name="price" value="${v.price}" data-original="${v.price}" required class="w-full bg-slate-50 border border-slate-200 text-emerald-700 font-bold text-sm rounded-xl focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 block pl-8 pr-3 py-2 transition-colors">
                                        </div>
                                    </div>
                                    <div class="relative">
                                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Stock Qty</label>
                                        <div class="relative">
                                            <i class="fas fa-boxes absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                                            <input type="number" name="quantity" value="${v.quantity}" data-original="${v.quantity}" required class="w-full bg-slate-50 border border-slate-200 text-slate-800 text-sm rounded-xl focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 block pl-8 pr-3 py-2 transition-colors">
                                        </div>
                                    </div>
                                    <div class="relative">
                                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Condition Type</label>
                                        <div class="relative">
                                            <i class="fas fa-tag absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                                            <select name="type" data-original="${v.type}" class="w-full bg-slate-50 border border-slate-200 text-slate-800 text-sm rounded-xl focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 block pl-8 pr-8 py-2 transition-colors appearance-none">
                                                <option value="new" ${v.type === 'new' ? 'selected' : ''}>Brand New</option>
                                                <option value="refurbished" ${v.type === 'refurbished' ? 'selected' : ''}>Refurbished</option>
                                                <option value="upcoming" ${v.type === 'upcoming' ? 'selected' : ''}>Upcoming / Out of Stock</option>
                                            </select>
                                            <i class="fas fa-chevron-down absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                                        </div>
                                    </div>
                                    
                                    <div class="md:col-span-2 xl:col-span-3 flex justify-end gap-3 mt-3 pt-4 border-t border-slate-100">
                                        <button type="button" onclick="showDeleteVariantModal(${v.device_info_id}, ${v.device_id}, '${safeVariantName}')" class="bg-white border border-red-200 text-red-500 hover:text-red-700 hover:bg-red-50 font-medium py-2 px-4 rounded-xl transition-all flex items-center gap-2 shadow-sm text-sm"><i class="fas fa-trash-alt"></i> Delete</button>
                                        <button type="submit" name="update_variant" class="bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 text-white font-medium py-2 px-6 rounded-xl transition-all flex items-center gap-2 shadow-md hover:shadow-lg text-sm"><i class="fas fa-save"></i> Save Changes</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    `;
                });
                listContainer.innerHTML = html;
            }
            openModal('variantsModal');
        } catch(e) {
            alert("Error in openVariantsModal: " + e.message + "\nLine: " + e.lineNumber);
        }
    }

    function showDeleteVariantModal(infoId, deviceId, variantName) {
        // We stack this over the existing modal
        const deleteHtml = `
            <form method="POST" class="space-y-4">
                <input type="hidden" name="device_info_id" value="${infoId}">
                <input type="hidden" name="device_id" value="${deviceId}">
                
                <div class="p-3 bg-red-50 border border-red-100 rounded-xl flex items-start gap-3 mb-4">
                    <i class="fas fa-exclamation-triangle text-red-500 mt-0.5"></i>
                    <p class="text-sm text-red-800 leading-relaxed"><strong>Warning:</strong> Are you sure you want to delete the variant <strong>${variantName}</strong>? This action cannot be undone. It will only succeed if the variant is not tied to any existing customer orders.</p>
                </div>
                
                <div class="flex gap-3 pt-2 mt-6">
                    <button type="button" onclick="closeModal('genericModal')" class="flex-1 px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 transition font-medium">Cancel</button>
                    <button type="submit" name="delete_variant" class="flex-1 px-4 py-2.5 rounded-xl bg-red-500 hover:bg-red-600 text-white transition font-medium">Yes, Delete</button>
                </div>
            </form>
        `;
        document.getElementById('genericModalTitle').innerHTML = '<i class="fas fa-trash text-red-500"></i> Delete Variant';
        document.getElementById('genericModalBody').innerHTML = deleteHtml;
        openModal('genericModal');
    }

    function openImagePreview(imgSrc, variantName, price, quantity, type) {
        document.getElementById('previewImageEl').src = imgSrc;
        document.getElementById('previewImageTitle').innerHTML = `<i class="fas fa-mobile-alt text-emerald-400 mr-2"></i> ${variantName}`;
        document.getElementById('previewPrice').innerHTML = `₹${parseFloat(price).toLocaleString('en-IN', {minimumFractionDigits: 2})}`;
        
        const stockEl = document.getElementById('previewStock');
        if (quantity > 5) {
            stockEl.innerHTML = `<span class="text-emerald-400">${quantity} (In Stock)</span>`;
        } else if (quantity > 0) {
            stockEl.innerHTML = `<span class="text-amber-400">${quantity} (Low)</span>`;
        } else {
            stockEl.innerHTML = `<span class="text-red-400">0 (Out of Stock)</span>`;
        }
        
        document.getElementById('previewCondition').innerText = type;
        openModal('imagePreviewModal');
    }

    function showConfirmSaveModal(formId, variantName, deviceName, imgSrc) {
        const form = document.getElementById(formId);
        const formData = new FormData(form);
        
        let imageHtml = '';
        if (imgSrc) {
            imageHtml = `<div class="w-24 h-24 shrink-0 rounded-xl bg-white border border-slate-200 shadow-sm p-2 flex items-center justify-center"><img src="${imgSrc}" class="max-w-full max-h-full object-contain"></div>`;
        } else {
            imageHtml = `<div class="w-24 h-24 shrink-0 rounded-xl bg-slate-100 border border-slate-200 border-dashed text-slate-300 flex items-center justify-center"><i class="fas fa-mobile-alt text-3xl"></i></div>`;
        }
        
        const fields = [
            { key: 'color', label: 'Color', oldVal: form.elements['color'].dataset.original, newVal: formData.get('color') },
            { key: 'ram', label: 'Memory', oldVal: form.elements['ram'].dataset.original, newVal: formData.get('ram') },
            { key: 'storage', label: 'Storage', oldVal: form.elements['storage'].dataset.original, newVal: formData.get('storage') },
            { key: 'price', label: 'Price', oldVal: form.elements['price'].dataset.original, newVal: formData.get('price'), isCurrency: true },
            { key: 'quantity', label: 'Stock', oldVal: form.elements['quantity'].dataset.original, newVal: formData.get('quantity') },
            { key: 'type', label: 'Condition', oldVal: form.elements['type'].dataset.original, newVal: formData.get('type'), isCapitalize: true }
        ];

        let gridHtml = '';
        let hasAnyChanges = false;

        fields.forEach(f => {
            const hasChanged = String(f.oldVal).trim() !== String(f.newVal).trim();
            if (hasChanged) hasAnyChanges = true;
            
            let displayOld = f.oldVal;
            let displayNew = f.newVal;
            
            if (f.isCurrency) {
                displayOld = '₹' + displayOld;
                displayNew = '₹' + displayNew;
            }
            if (f.isCapitalize) {
                displayOld = `<span class="capitalize">${displayOld}</span>`;
                displayNew = `<span class="capitalize">${displayNew}</span>`;
            }

            let valueHtml = '';
            let borderClass = 'border-blue-100 shadow-sm';
            let bgClass = 'bg-white';
            
            if (hasChanged) {
                borderClass = 'border-emerald-300 shadow-md';
                bgClass = 'bg-emerald-50/30';
                valueHtml = `
                    <div class="flex items-center gap-2 mt-1">
                        <span class="line-through text-slate-400 text-xs">${displayOld}</span>
                        <i class="fas fa-arrow-right text-emerald-500 text-[10px]"></i>
                        <span class="font-bold text-emerald-700">${displayNew}</span>
                    </div>
                `;
            } else {
                valueHtml = `<div class="font-medium text-slate-800 mt-1">${displayNew}</div>`;
            }
            
            gridHtml += `
                <div class="${bgClass} p-2.5 rounded-lg border ${borderClass} relative overflow-hidden transition-all duration-300">
                    ${hasChanged ? '<div class="absolute top-0 right-0 bg-emerald-500 text-white text-[8px] font-bold px-1.5 py-0.5 rounded-bl-lg">UPDATED</div>' : ''}
                    <span class="block text-[10px] uppercase text-slate-400 font-bold mb-0.5">${f.label}</span>
                    ${valueHtml}
                </div>
            `;
        });
        
        let confirmWarningHtml = '';
        if (hasAnyChanges) {
            confirmWarningHtml = `<p class="text-sm text-blue-800 mt-1">Reviewing changes for <strong>${variantName}</strong>.</p>`;
        } else {
            confirmWarningHtml = `<p class="text-sm text-amber-600 mt-1"><i class="fas fa-exclamation-triangle"></i> You haven't made any changes to <strong>${variantName}</strong>.</p>`;
        }

        const html = `
            <div class="space-y-4">
                <div class="p-4 bg-blue-50 border border-blue-100 rounded-xl">
                    <div class="flex flex-col sm:flex-row items-center sm:items-start gap-4 mb-4 pb-4 border-b border-blue-200/50 text-center sm:text-left">
                        ${imageHtml}
                        <div class="flex flex-col justify-center">
                            <h4 class="text-lg font-bold text-slate-800">${deviceName}</h4>
                            ${confirmWarningHtml}
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3 text-sm">
                        ${gridHtml}
                    </div>
                </div>
                
                <div class="flex gap-3 pt-3 mt-4 border-t border-slate-100">
                    <button type="button" onclick="closeModal('genericModal')" class="flex-1 px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 transition font-medium">Cancel Edit</button>
                    ${hasAnyChanges ? `<button type="button" onclick="executeFormSubmit('${formId}')" class="flex-1 px-4 py-2.5 rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 text-white transition font-medium shadow-md flex items-center justify-center gap-2"><i class="fas fa-check"></i> Confirm & Save</button>` : `<button type="button" class="flex-1 px-4 py-2.5 rounded-xl bg-slate-200 text-slate-400 font-medium cursor-not-allowed">No Changes Detected</button>`}
                </div>
            </div>
        `;

        document.getElementById('genericModalTitle').innerHTML = '<i class="fas fa-clipboard-check text-blue-500"></i> Review Variant Changes';
        document.getElementById('genericModalBody').innerHTML = html;
        openModal('genericModal');
    }

    function executeFormSubmit(formId) {
        const form = document.getElementById(formId);
        const hiddenInput = document.createElement('input');
        hiddenInput.type = 'hidden';
        hiddenInput.name = 'update_variant';
        hiddenInput.value = '1';
        form.appendChild(hiddenInput);
        form.submit();
    }

    // Image Sliders
    document.querySelectorAll('.image-slider').forEach(slider => {
        const images = slider.querySelectorAll('.slider-image');
        if (images.length <= 1) return;
        
        const prevBtn = slider.querySelector('.prev');
        const nextBtn = slider.querySelector('.next');
        const container = slider.querySelector('.slider-images');
        
        prevBtn.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); slide(-1); });
        nextBtn.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); slide(1); });
        
        function slide(dir) {
            let cur = parseInt(slider.dataset.current);
            cur += dir;
            if(cur < 0) cur = 0;
            if(cur >= images.length) cur = images.length - 1;
            
            slider.dataset.current = cur;
            container.style.transform = `translateX(-${cur * 100}%)`;
            
            prevBtn.disabled = cur === 0;
            nextBtn.disabled = cur === images.length - 1;
        }
        
        prevBtn.disabled = true;
    });

    // Search Suggestions
    const searchInput = document.getElementById('searchInput');
    const suggestionsDiv = document.getElementById('suggestions');
    let debounceTimeout;

    if (searchInput) {
        searchInput.addEventListener('input', () => {
            clearTimeout(debounceTimeout);
            debounceTimeout = setTimeout(() => {
                const query = searchInput.value.trim();
                if (query.length >= 1) {
                    fetch(`${window.location.pathname}?search_suggestions=1&search=${encodeURIComponent(query)}`, {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    })
                    .then(response => response.json())
                    .then(suggestions => {
                        suggestionsDiv.innerHTML = '';
                        if (Array.isArray(suggestions) && suggestions.length > 0) {
                            suggestions.forEach(suggestion => {
                                const div = document.createElement('div');
                                div.className = 'suggestion-item';
                                div.innerHTML = `<i class="fas fa-search text-slate-300 mr-2"></i> ${suggestion}`;
                                div.addEventListener('click', () => {
                                    searchInput.value = suggestion;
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
                    .catch(e => console.error(e));
                } else {
                    suggestionsDiv.classList.remove('active');
                }
            }, 300);
        });
    }

    document.addEventListener('click', (e) => {
        if (searchInput && !searchInput.contains(e.target) && !suggestionsDiv.contains(e.target)) {
            suggestionsDiv.classList.remove('active');
        }
    });

    // Handle open_device_modal from PHP
    <?php if ($open_modal_device_id): ?>
        document.addEventListener('DOMContentLoaded', () => {
            const btn = document.querySelector(`button[data-device-id="<?php echo $open_modal_device_id; ?>"]`);
            if (btn) {
                btn.click();
                const url = new URL(window.location);
                url.searchParams.delete('open_device_modal');
                window.history.replaceState({}, document.title, url);
            }
        });
    <?php endif; ?>

</script>
</body>
</html>
<?php $conn->close(); ?>
