<?php
session_start();

// 1. --- AUTHENTICATION & CONFIG ---
// Check if admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

// Database connection
$conn = new mysqli('sql300.infinityfree.com', 'if0_40366701', 'V2rZOHQC5ML7yuN', 'if0_40366701_go'); // Update with actual DB credentials
if ($conn->connect_error) {
    die('Database connection failed: ' . $conn->connect_error);
}
$conn->set_charset("utf8mb4");

// 2. --- AJAX API HANDLERS ---

// --- A. GET DISPLAY DETAILS (for form population) ---
if (isset($_GET['action']) && $_GET['action'] === 'get_details') {
    header('Content-Type: application/json');
    $device_id = filter_input(INPUT_GET, 'device_id', FILTER_VALIDATE_INT);
    
    if (!$device_id) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid device ID.']);
        exit();
    }
    
    try {
        $stmt = $conn->prepare("SELECT * FROM display WHERE device_id = ?");
        $stmt->bind_param("i", $device_id);
        $stmt->execute();
        $display_data = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        echo json_encode($display_data ?: null); // Send data or null if not found
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit();
}

// --- B. INSERT/UPDATE DISPLAY (from form submission) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    $action = $_POST['action'];
    
    // Get device_id based on action
    if ($action === 'update') {
        $device_id = filter_input(INPUT_POST, 'update_device_id', FILTER_VALIDATE_INT);
    } else {
        $device_id = filter_input(INPUT_POST, 'device_id', FILTER_VALIDATE_INT);
    }
    
    // Sanitize all inputs from the form
    $display_type = trim(filter_input(INPUT_POST, 'display_type', FILTER_UNSAFE_RAW));
    $screen_size = trim(filter_input(INPUT_POST, 'screen_size', FILTER_UNSAFE_RAW));
    $resolution = trim(filter_input(INPUT_POST, 'resolution', FILTER_UNSAFE_RAW));
    $peak_brightness = trim(filter_input(INPUT_POST, 'peak_brightness', FILTER_UNSAFE_RAW));
    $refresh_rate = trim(filter_input(INPUT_POST, 'refresh_rate', FILTER_UNSAFE_RAW));
    $aspect_ratio = trim(filter_input(INPUT_POST, 'aspect_ratio', FILTER_UNSAFE_RAW));
    $pixel_density = trim(filter_input(INPUT_POST, 'pixel_density', FILTER_UNSAFE_RAW));
    $screen_to_body_ratio = filter_input(INPUT_POST, 'screen_to_body_ratio', FILTER_VALIDATE_FLOAT);
    $screen_protection = trim(filter_input(INPUT_POST, 'screen_protection', FILTER_UNSAFE_RAW));
    $bezel_less_display = isset($_POST['bezel_less_display']) ? 1 : 0;
    $touch_screen = isset($_POST['touch_screen']) ? 1 : 0;
    $hdr_support = isset($_POST['hdr_support']) ? 1 : 0;

    // Validation
    $errors = [];
    if (!$device_id) {
        $errors[] = "Please select a valid device.";
    }
    if (empty($display_type)) $errors[] = "Display type is required.";
    if (empty($screen_size)) $errors[] = "Screen size is required.";
    if (empty($resolution)) $errors[] = "Resolution is required.";

    if (empty($errors)) {
        try {
            if ($action === 'insert') {
                $stmt = $conn->prepare("INSERT INTO display (device_id, display_type, screen_size, resolution, peak_brightness, refresh_rate, aspect_ratio, pixel_density, screen_to_body_ratio, screen_protection, bezel_less_display, touch_screen, hdr_support) 
                                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("isssssssdssii", $device_id, $display_type, $screen_size, $resolution, $peak_brightness, $refresh_rate, $aspect_ratio, $pixel_density, $screen_to_body_ratio, $screen_protection, $bezel_less_display, $touch_screen, $hdr_support);
            } elseif ($action === 'update') {
                $stmt = $conn->prepare("UPDATE display SET display_type = ?, screen_size = ?, resolution = ?, peak_brightness = ?, refresh_rate = ?, aspect_ratio = ?, pixel_density = ?, screen_to_body_ratio = ?, screen_protection = ?, bezel_less_display = ?, touch_screen = ?, hdr_support = ? 
                                        WHERE device_id = ?");
                $stmt->bind_param("ssssssdssiiis", $display_type, $screen_size, $resolution, $peak_brightness, $refresh_rate, $aspect_ratio, $pixel_density, $screen_to_body_ratio, $screen_protection, $bezel_less_display, $touch_screen, $hdr_support, $device_id);
            }

            if (isset($stmt) && $stmt->execute()) {
                $message = "Display " . ($action === 'insert' ? 'added' : 'updated') . " successfully!";
                echo json_encode(['success' => true, 'message' => $message]);
            } else {
                throw new Exception($stmt->error ?: 'Failed to execute query.');
            }
            $stmt->close();
        } catch (Exception $e) {
            if ($e->getCode() == 1062) { 
                $error_message = 'Error: Display details already exist for this device.';
            } else {
                $error_message = $e->getMessage();
            }
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => $error_message]);
        }
    } else {
        http_response_code(400);
        echo json_encode(['success' => false, 'errors' => $errors]);
    }
    exit();
}

// --- C. DELETE DISPLAY ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_display_id'])) {
    header('Content-Type: application/json');
    $display_id = filter_input(INPUT_POST, 'delete_display_id', FILTER_VALIDATE_INT);
    
    if ($display_id) {
        try {
            $stmt = $conn->prepare("DELETE FROM display WHERE display_id = ?");
            $stmt->bind_param("i", $display_id);
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Display deleted successfully!']);
            } else {
                throw new Exception($stmt->error);
            }
            $stmt->close();
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    } else {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid display ID.']);
    }
    exit();
}

// 3. --- FULL PAGE LOAD (GET Request) ---

// Handle logout
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: login.php");
    exit();
}

$current_brand_filter = trim(filter_input(INPUT_GET, 'brand', FILTER_UNSAFE_RAW) ?: '');

// Fetch devices for the dropdown
$devices_result = $conn->query("SELECT device_id, brand, model_name FROM device ORDER BY brand, model_name");
if (!$devices_result) {
    die('Failed to fetch devices: ' . $conn->error);
}

// Fetch distinct brands for filtering
$brands_result = $conn->query("SELECT DISTINCT brand FROM device ORDER BY brand ASC");
if (!$brands_result) {
    die('Failed to fetch brands: ' . $conn->error);
}

// Pagination
$records_per_page = 10; 
$page = isset($_GET['page']) ? max(1, filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT)) : 1;
$offset = ($page - 1) * $records_per_page;

// Build dynamic queries for filtering
$params = [];
$types = '';
$count_query_sql = "SELECT COUNT(*) as total FROM display dp JOIN device d ON dp.device_id = d.device_id";
$list_query_sql = "SELECT dp.*, d.brand, d.model_name FROM display dp JOIN device d ON dp.device_id = d.device_id";

if (!empty($current_brand_filter)) {
    $count_query_sql .= " WHERE d.brand = ?";
    $list_query_sql .= " WHERE d.brand = ?";
    $params[] = $current_brand_filter;
    $types .= 's';
}

$list_query_sql .= " ORDER BY d.brand, d.model_name LIMIT ? OFFSET ?";
$params[] = $records_per_page;
$params[] = $offset;
$types .= 'ii';

// Count total records
$stmt_count = $conn->prepare($count_query_sql);
if (!empty($current_brand_filter)) {
    $stmt_count->bind_param('s', $current_brand_filter);
}
$stmt_count->execute();
$total_records = $stmt_count->get_result()->fetch_assoc()['total'];
$total_pages = $total_records > 0 ? ceil($total_records / $records_per_page) : 1;
$stmt_count->close();

// Fetch display data for current page
$stmt_list = $conn->prepare($list_query_sql);
if (!empty($params)) {
    $stmt_list->bind_param($types, ...$params);
}
$stmt_list->execute();
$display_list_result = $stmt_list->get_result();
if (!$display_list_result) {
    die('Failed to fetch display records: ' . $conn->error);
}

$stmt_list->close();
$conn->close();

// Set active page for sidebar
$active_page = 'display'; 
$admin_name = $_SESSION['admin_name'] ?? 'Administrator';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Display - Admin</title>
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Font: Inter -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <!-- Select2 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <!-- Select2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    
    <script>
        // --- Dark Mode FOUC Prevention ---
        if (localStorage.getItem('theme') === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    </script>
    <style>
        /* --- Soft UI Theme CSS Variables --- */
        :root {
            --brand-primary: #5899ff;
            --brand-primary-light: #e6f0ff;
            --brand-green: #10b981;
            --brand-yellow: #f59e0b;
            --brand-red: #ef4444;
            --brand-red-light: #fee2e2;
            
            --c-bg: #f0f3f8;
            --c-surface: #ffffff;
            --c-text: #34495e;
            --c-text-light: #7f8c8d;
            --c-border: #e4eaf1;

            --shadow-soft: 5px 5px 10px #d9dce1, -5px -5px 10px #ffffff;
            --shadow-inset: inset 2px 2px 5px #d9dce1, inset -2px -2px 5px #ffffff;
            --shadow-modal: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            
            --sb-width: 280px;
            --sb-width-collapsed: 80px;
        }
        
        html.dark {
            --brand-primary: #5899ff;
            --brand-primary-light: #2c3a5e;
            --brand-green: #34d399;
            --brand-yellow: #fcd34d;
            --brand-red: #f87171;
            --brand-red-light: #442c2c;

            --c-bg: #1a202c;
            --c-surface: #2d3748;
            --c-text: #e2e8f0;
            --c-text-light: #a0aec0;
            --c-border: #4a5568;

            --shadow-soft: 5px 5px 10px #141821, -5px -5px 10px #3a4659;
            --shadow-inset: inset 2px 2px 5px #141821, inset -2px -2px 5px #3a4659;
            --shadow-modal: 0 10px 25px -5px rgba(0, 0, 0, 0.2), 0 10px 10px -5px rgba(0, 0, 0, 0.1);
        }
        /* --- End Variables --- */

        /* --- Base Styles --- */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            font-family: 'Inter', sans-serif; 
            background: var(--c-bg); 
            color: var(--c-text); 
            transition: background-color 0.3s ease, color 0.3s ease;
        }
        h1, h2, h3 { font-weight: 600; color: var(--c-text); }
        
        /* --- Layout --- */
        .admin-main {
            padding-left: var(--sb-width);
            padding-top: 1.5rem;
            padding-right: 1.5rem;
            padding-bottom: 1.5rem;
            min-height: 100vh;
            transition: padding-left 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .main-content {
            display: grid;
            grid-template-columns: 1fr 3fr; /* Form 25%, Table 75% */
            gap: 1.5rem;
        }
        .form-card, .table-card {
            background: var(--c-surface); 
            border-radius: 16px; 
            box-shadow: var(--shadow-soft); 
            border: 1px solid var(--c-border);
            padding: 1.5rem;
            transition: all 0.3s ease;
            align-self: flex-start; /* Stick to top */
        }
        
        /* --- Mobile Toggle & Overlay --- */
        .mobile-menu-toggle {
            display: none; position: fixed; top: 1rem; left: 1rem; z-index: 1060;
            background: var(--c-surface); color: var(--c-text);
            border: 1px solid var(--c-border); box-shadow: var(--shadow-soft);
            width: 44px; height: 44px; border-radius: 10px;
            font-size: 1.25rem; cursor: pointer; transition: all 0.3s ease;
            align-items: center; justify-content: center; /* Added for flex */
        }
        .mobile-menu-toggle:hover {
            color: var(--brand-primary); background: var(--brand-primary-light);
        }
        .sidebar-overlay {
            display: none; position: fixed; inset: 0;
            background: rgba(30, 40, 60, 0.5); backdrop-filter: blur(4px);
            z-index: 1040; opacity: 0;
            transition: opacity 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .sidebar-overlay.show { display: block; opacity: 1; }

        /* --- Form Styles --- */
        .form-card h2 {
            font-size: 1.25rem;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid var(--c-border);
        }
        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr; /* 2 columns for form */
            gap: 1rem;
        }
        .form-group { margin-bottom: 1rem; }
        .form-group.col-span-2 { grid-column: span 2 / span 2; }
        
        .form-label { 
            display: block; font-weight: 500; font-size: 0.875rem; 
            margin-bottom: 0.5rem; color: var(--c-text-light); 
        }
        .form-input, .form-select, .form-textarea {
            width: 100%; padding: 0.75rem 1rem;
            border-radius: 10px; border: 1px solid var(--c-border);
            background: var(--c-bg); color: var(--c-text);
            font-weight: 500; font-size: 0.9rem;
            transition: all 0.3s ease;
        }
        .form-textarea {
            min-height: 80px;
            resize: vertical;
        }
        .form-input:focus, .form-select:focus, .form-textarea:focus {
            outline: none; border-color: var(--brand-primary);
            background: var(--c-surface);
            box-shadow: 0 0 0 3px var(--brand-primary-light);
        }
        
        /* Select2 Specific Styles */
        .select2-container--default .select2-selection--single {
            height: calc(1.5em + 1.5rem + 2px); /* Match form-input height */
            border-radius: 10px; border: 1px solid var(--c-border);
            background: var(--c-bg);
            transition: all 0.3s ease;
        }
        .select2-container--default .select2-selection--single .select2-selection__rendered {
            color: var(--c-text); font-weight: 500; font-size: 0.9rem;
            line-height: calc(1.5em + 1.5rem);
            padding-left: 1rem;
        }
        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: calc(1.5em + 1.5rem);
            right: 0.75rem;
        }
        .select2-container--open .select2-selection--single {
            border-color: var(--brand-primary);
            box-shadow: 0 0 0 3px var(--brand-primary-light);
            background: var(--c-surface);
        }
        .select2-dropdown {
            border: 1px solid var(--c-border); border-radius: 10px;
            background: var(--c-surface); box-shadow: var(--shadow-soft);
            z-index: 1080; /* Ensure dropdown is on top */
        }
        .select2-search--dropdown .select2-search__field {
             border-radius: 8px; border: 1px solid var(--c-border);
             background: var(--c-bg); color: var(--c-text);
        }
        .select2-results__option--highlighted { background: var(--brand-primary-light); color: var(--brand-primary); }
        
        /* Dark mode for Select2 */
        html.dark .select2-container--default .select2-selection--single {
            border-color: var(--c-border); background: var(--c-bg);
        }
        html.dark .select2-container--default .select2-selection--single .select2-selection__rendered {
            color: var(--c-text);
        }
        html.dark .select2-container--open .select2-selection--single {
            background: var(--c-surface); border-color: var(--brand-primary);
        }
        html.dark .select2-dropdown {
            border-color: var(--c-border); background: var(--c-surface);
        }
        html.dark .select2-search--dropdown .select2-search__field {
            border-color: var(--c-border); background: var(--c-bg); color: var(--c-text);
        }
        
        /* Checkbox Group */
        .checkbox-group {
            display: grid;
            grid-template-columns: 1fr 1fr; /* 2 columns for checkboxes */
            gap: 0.75rem;
            background: var(--c-bg);
            padding: 1rem;
            border-radius: 10px;
        }
        .checkbox-label {
            display: flex; align-items: center; gap: 0.5rem;
            font-size: 0.9rem; font-weight: 500;
            color: var(--c-text); cursor: pointer;
        }
        .checkbox-label input[type="checkbox"] {
            width: 1.15em; height: 1.15em;
            accent-color: var(--brand-primary);
        }

        /* --- Admin Buttons --- */
        .admin-btn { 
            padding: 0.75rem 1.25rem; border-radius: 10px; 
            text-align: center; transition: all 0.3s ease; 
            font-weight: 600; font-size: 0.9rem;
            display: flex; align-items: center; justify-content: center; 
            gap: 0.5rem; border: 1px solid transparent;
            cursor: pointer; box-shadow: var(--shadow-soft);
            background: var(--c-surface); color: var(--c-text);
        }
        .admin-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px -2px rgba(0,0,0,0.1);
        }
        html.dark .admin-btn:hover { box-shadow: 0 4px 12px -2px rgba(0,0,0,0.3); }
        .admin-btn:active { transform: translateY(0); box-shadow: var(--shadow-inset); }

        .admin-btn-green { background: var(--brand-green); color: white; border-color: var(--brand-green); }
        .admin-btn-green:hover { background: #059669; }
        
        .admin-btn-yellow { background: var(--brand-yellow); color: white; border-color: var(--brand-yellow); }
        .admin-btn-yellow:hover { background: #d97706; }
        
        .admin-btn-red { background: var(--brand-red); color: white; border-color: var(--brand-red); }
        .admin-btn-red:hover { background: #dc2626; }
        
        .admin-btn-light {
            background: var(--c-surface); color: var(--c-text-light);
            border: 1px solid var(--c-border);
        }
        .admin-btn-light:hover { background: var(--c-bg); color: var(--c-text); }
        .admin-btn-light:active { box-shadow: var(--shadow-inset); }
        
        .form-actions {
            display: flex; gap: 0.75rem; margin-top: 1.5rem;
            padding-top: 1.5rem; border-top: 1px solid var(--c-border);
        }
        
        /* --- Table Card --- */
        .table-header {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 1.5rem;
        }
        .table-header h2 { font-size: 1.25rem; }
        .filter-form { display: flex; gap: 0.5rem; }
        .filter-select {
            padding: 0.6rem 1rem; border-radius: 10px; 
            border: 1px solid var(--c-border); background: var(--c-surface); 
            font-weight: 500; color: var(--c-text);
            transition: all 0.3s ease;
        }
        .filter-select:focus {
            outline: none; border-color: var(--brand-primary);
            box-shadow: 0 0 0 3px var(--brand-primary-light);
        }
        
        /* Table Styles */
        .data-table-wrapper { overflow-x: auto; }
        .data-table {
            width: 100%;
            border-collapse: collapse;
        }
        .data-table th, .data-table td {
            padding: 0.85rem 1rem;
            text-align: left;
            border-bottom: 1px solid var(--c-border);
            color: var(--c-text);
            font-size: 0.875rem;
            white-space: nowrap;
        }
        .data-table td:first-child, 
        .data-table td:nth-child(2),
        .data-table td:nth-child(3),
        .data-table td:nth-child(10) {
            white-space: normal; /* Allow device, type, resolution, protection to wrap */
        }
        .data-table th {
            font-weight: 600;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--c-text-light);
            background: var(--c-bg);
        }
        .data-table tr:last-child td { border-bottom: none; }
        .data-table tr:hover { background: var(--c-bg); }
        
        .status-icon {
            font-size: 1.1rem;
            display: inline-block;
            width: 24px; text-align: center;
        }
        .status-icon.fa-check { color: var(--brand-green); }
        .status-icon.fa-times { color: var(--brand-red); }
        
        .action-buttons { display: flex; gap: 0.5rem; }
        .action-btn {
            padding: 0.5rem;
            border-radius: 8px;
            font-size: 0.8rem;
            width: 34px; height: 34px;
            border: 1px solid var(--c-border);
            background: var(--c-surface);
            color: var(--c-text-light);
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .action-btn:hover.edit-btn { background: var(--brand-primary-light); color: var(--brand-primary); border-color: var(--brand-primary-light); }
        .action-btn:hover.delete-btn { background: var(--brand-red-light); color: var(--brand-red); border-color: var(--brand-red-light); }

        /* Pagination */
        .pagination { 
            display: flex; justify-content: center; align-items: center; 
            gap: 0.5rem; margin-top: 1.5rem; padding-top: 1.5rem;
            border-top: 1px solid var(--c-border);
        }
        .pagination a, .pagination span {
            padding: 0.6rem 1rem; border-radius: 10px;
            font-weight: 500; font-size: 0.9rem;
            color: var(--c-text-light); background: var(--c-surface);
            box-shadow: var(--shadow-soft); border: 1px solid var(--c-border);
            text-decoration: none; transition: all 0.3s ease;
        }
        .pagination a:hover {
            background: var(--brand-primary); color: white; border-color: var(--brand-primary);
        }
        .pagination span {
            background: var(--brand-primary-light); color: var(--brand-primary);
            border-color: var(--brand-primary-light); box-shadow: var(--shadow-inset);
        }
        
        /* --- Toast Notification --- */
        .toast-notification { 
            position: fixed; bottom: 20px; right: 20px;
            transform: translateX(120%); 
            background-color: var(--c-surface); color: var(--c-text); 
            padding: 1rem 1.5rem; border-radius: 12px; 
            box-shadow: var(--shadow-soft);
            border: 1px solid var(--c-border);
            z-index: 2000; 
            transition: all 0.4s cubic-bezier(0.68, -0.55, 0.27, 1.55); 
            font-weight: 500; display: flex; 
            align-items: center; gap: 10px; 
            max-width: 90vw;
        }
        .toast-notification.show { transform: translateX(0); }
        .toast-notification.error { 
            background-color: var(--brand-red); color: white; 
            border-color: var(--brand-red);
            box-shadow: 0 4px 12px -2px rgba(239, 68, 68, 0.5);
        }
        .toast-notification.success { 
            background-color: var(--brand-green); color: white; 
            border-color: var(--brand-green);
            box-shadow: 0 4px 12px -2px rgba(16, 185, 129, 0.5);
        }
        
        /* --- Custom Modal --- */
        .modal-overlay {
            position: fixed;
            inset: 0;
            background-color: rgba(30, 40, 60, 0.5);
            backdrop-filter: blur(4px);
            z-index: 1070;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1rem;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.3s ease, visibility 0.3s ease;
        }
        .modal-overlay.show {
            opacity: 1;
            visibility: visible;
        }
        .modal-box {
            background: var(--c-surface);
            border-radius: 16px;
            padding: 1.5rem;
            width: 100%;
            max-width: 460px;
            box-shadow: var(--shadow-modal);
            border: 1px solid var(--c-border);
            transform: scale(0.95);
            transition: transform 0.3s ease;
        }
        .modal-overlay.show .modal-box {
            transform: scale(1);
        }
        .modal-header {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 0.75rem;
        }
        .modal-header .icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--brand-red-light);
            color: var(--brand-red);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            flex-shrink: 0;
        }
        .modal-header h3 {
            font-size: 1.125rem;
            color: var(--c-text);
        }
        .modal-body p {
            font-size: 0.9rem;
            color: var(--c-text-light);
            line-height: 1.5;
            margin-bottom: 1.5rem;
        }
        .modal-actions {
            display: flex;
            gap: 0.75rem;
            justify-content: flex-end;
        }
        
        /* --- Responsive --- */
        @media (max-width: 1200px) { /* Tablet breakpoint */
            .admin-main { padding-left: var(--sb-width-collapsed); }
            .main-content { grid-template-columns: 1fr; }
        }

        @media (max-width: 767px) { /* Mobile breakpoint */
            .admin-main {
                padding-left: 0; padding-right: 0;
                padding-top: 5rem; /* Space for fixed button */
            }
            .mobile-menu-toggle { display: flex; } /* Show hamburger */
            
            .form-card, .table-card {
                border-radius: 0; border-left: none; border-right: none;
            }
            .table-header { flex-direction: column; align-items: stretch; gap: 1rem; }
            .form-grid { grid-template-columns: 1fr; } /* Stack form fields */
            .form-grid .col-span-2 { grid-column: span 1; }
            .checkbox-group { grid-template-columns: 1fr; }
            
            /* Mobile Table Stacking */
            .data-table thead {
                display: none; /* Hide table headers */
            }
            .data-table tr {
                display: block;
                border: 1px solid var(--c-border);
                border-radius: 12px;
                margin-bottom: 1rem;
                box-shadow: 0 2px 4px rgba(0,0,0,0.05);
                background: var(--c-surface);
            }
            .data-table td {
                display: block;
                text-align: right; /* Value on the right */
                position: relative;
                padding-left: 50%; /* Space for the label */
                white-space: normal;
                border-bottom: 1px dashed var(--c-border);
            }
            .data-table tr:hover { background: var(--c-surface); }
            .data-table tr:last-child td { border-bottom: 1px dashed var(--c-border); }
            .data-table td:last-child { border-bottom: none; }
            
            .data-table td::before {
                content: attr(data-label); /* Use data-label for the heading */
                position: absolute;
                left: 1rem;
                text-align: left;
                font-weight: 600;
                font-size: 0.75rem;
                text-transform: uppercase;
                letter-spacing: 0.05em;
                color: var(--c-text-light);
            }
            .data-table td.actions-cell {
                padding-left: 1rem;
                text-align: left;
            }
            .data-table td.actions-cell::before {
                display: none;
            }
        }
    </style>
</head>
<body>
    
<div class="admin-wrapper">

    <!-- ==== Admin Sidebar ==== -->
    <?php 
        // This line assumes 'admin_sidebar.php' exists in the same directory
        if (file_exists('admin_sidebar.php')) {
            include 'admin_sidebar.php'; 
        }
    ?>

    <!-- ==== Mobile Sidebar Overlay ==== -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- ==== NEW Mobile Menu Toggle Button ==== -->
    <button class="mobile-menu-toggle" id="mobileMenuToggle" aria-label="Toggle Menu">
        <i class="fas fa-bars"></i>
    </button>

    <!-- ==== Main Content Area ==== -->
    <main class="admin-main">
    
        <h1 style="font-size: 1.75rem; font-weight: 700; margin-bottom: 1.5rem;">
            Display Management
        </h1>

        <div class="main-content">
        
            <!-- ==== Left Column: Add/Edit Form ==== -->
            <div class="form-card">
                <h2 id="formTitle">Add Display Details</h2>
                <form id="displayForm">
                    <input type="hidden" name="action" id="formAction" value="insert">
                    <input type="hidden" name="update_device_id" id="update_device_id" value="">
                    
                    <div class="form-group col-span-2" style="margin-bottom: 1.5rem;">
                        <label for="device_id" class="form-label">Select Device</label>
                        <select name="device_id" id="device_id" class="form-select" style="width: 100%;">
                            <option value="">-- Select a Device --</option>
                            <?php while ($device = $devices_result->fetch_assoc()): ?>
                                <option value="<?php echo $device['device_id']; ?>">
                                    <?php echo htmlspecialchars($device['brand'] . ' ' . $device['model_name']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <!-- Display form fields -->
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="display_type" class="form-label">Display Type <span style="color:var(--brand-red)">*</span></label>
                            <input type="text" name="display_type" id="display_type" class="form-input" placeholder="e.g., AMOLED" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="screen_size" class="form-label">Screen Size <span style="color:var(--brand-red)">*</span></label>
                            <input type="text" name="screen_size" id="screen_size" class="form-input" placeholder="e.g., 6.7 inches" required>
                        </div>

                        <div class="form-group col-span-2">
                            <label for="resolution" class="form-label">Resolution <span style="color:var(--brand-red)">*</span></label>
                            <input type="text" name="resolution" id="resolution" class="form-input" placeholder="e.g., 1080 x 2400 pixels" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="peak_brightness" class="form-label">Peak Brightness</label>
                            <input type="text" name="peak_brightness" id="peak_brightness" class="form-input" placeholder="e.g., 1300 nits">
                        </div>

                        <div class="form-group">
                            <label for="refresh_rate" class="form-label">Refresh Rate</label>
                            <input type="text" name="refresh_rate" id="refresh_rate" class="form-input" placeholder="e.g., 120 Hz">
                        </div>
                        
                        <div class="form-group">
                            <label for="aspect_ratio" class="form-label">Aspect Ratio</label>
                            <input type="text" name="aspect_ratio" id="aspect_ratio" class="form-input" placeholder="e.g., 20:9">
                        </div>

                        <div class="form-group">
                            <label for="pixel_density" class="form-label">Pixel Density</label>
                            <input type="text" name="pixel_density" id="pixel_density" class="form-input" placeholder="e.g., 393 ppi">
                        </div>

                        <div class="form-group col-span-2">
                            <label for="screen_to_body_ratio" class="form-label">Screen-to-Body Ratio (%)</label>
                            <input type="number" step="0.01" name="screen_to_body_ratio" id="screen_to_body_ratio" class="form-input" placeholder="e.g., 89.2">
                        </div>
                        
                        <div class="form-group col-span-2">
                            <label for="screen_protection" class="form-label">Screen Protection</label>
                            <input type="text" name="screen_protection" id="screen_protection" class="form-input" placeholder="e.g., Corning Gorilla Glass 5">
                        </div>
                        
                        <div class="form-group col-span-2">
                            <label class="form-label">Features</label>
                            <div class="checkbox-group">
                                <label class="checkbox-label">
                                    <input type="checkbox" name="bezel_less_display" id="bezel_less_display" value="1"> Bezel-less
                                </label>
                                <label class="checkbox-label">
                                    <input type="checkbox" name="touch_screen" id="touch_screen" value="1"> Touch Screen
                                </label>
                                <label class="checkbox-label">
                                    <input type="checkbox" name="hdr_support" id="hdr_support" value="1"> HDR Support
                                </label>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" class="admin-btn admin-btn-green" id="submitButton">
                            <i class="fas fa-plus"></i> Add Display
                        </button>
                        <button type="button" class="admin-btn admin-btn-light" id="resetButton" onclick="resetForm();">
                            <i class="fas fa-times"></i> Clear
                        </button>
                    </div>
                </form>
            </div>
            
            <!-- ==== Right Column: Display List ==== -->
            <div class="table-card">
                <div class="table-header">
                    <h2>Existing Display Specs</h2>
                    <form method="GET" class="filter-form">
                        <select name="brand" class="filter-select" onchange="this.form.submit()">
                            <option value="">Filter by Brand</option>
                            <?php $brands_result->data_seek(0); // Reset brand pointer ?>
                            <?php while ($brand = $brands_result->fetch_assoc()): ?>
                                <option value="<?php echo htmlspecialchars($brand['brand']); ?>"
                                    <?php echo ($current_brand_filter === $brand['brand']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($brand['brand']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </form>
                </div>
                
                <div class="data-table-wrapper">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Device</th>
                                <th>Type</th>
                                <th>Size</th>
                                <th>Resolution</th>
                                <th>Refresh Rate</th>
                                <th>Protection</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($display_list_result->num_rows > 0): ?>
                                <?php while ($row = $display_list_result->fetch_assoc()): ?>
                                <tr>
                                    <td data-label="Device">
                                        <strong><?php echo htmlspecialchars($row['brand'] . ' ' . $row['model_name']); ?></strong>
                                    </td>
                                    <td data-label="Type"><?php echo htmlspecialchars($row['display_type']); ?></td>
                                    <td data-label="Size"><?php echo htmlspecialchars($row['screen_size']); ?></td>
                                    <td data-label="Resolution"><?php echo htmlspecialchars($row['resolution']); ?></td>
                                    <td data-label="Refresh Rate"><?php echo htmlspecialchars($row['refresh_rate'] ?: 'N/A'); ?></td>
                                    <td data-label="Protection"><?php echo htmlspecialchars($row['screen_protection'] ?: 'N/A'); ?></td>
                                    <td data-label="Actions" class="actions-cell">
                                        <div class="action-buttons">
                                            <button class="action-btn edit-btn" onclick="editDisplay(<?php echo $row['device_id']; ?>)" title="Edit">
                                                <i class="fas fa-pencil-alt"></i>
                                            </button>
                                            <button class="action-btn delete-btn" onclick="showDeleteModal(<?php echo $row['display_id']; ?>, '<?php echo htmlspecialchars(addslashes($row['brand'] . ' ' . $row['model_name'])); ?>')" title="Delete">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" style="text-align: center; padding: 2rem; color: var(--c-text-light);">
                                        No display records found<?php echo $current_brand_filter ? ' for ' . htmlspecialchars($current_brand_filter) : ''; ?>.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                <div class="pagination">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?php echo $page - 1; ?>&brand=<?php echo urlencode($current_brand_filter); ?>">Previous</a>
                    <?php endif; ?>
                    
                    <span>Page <?php echo $page; ?> of <?php echo $total_pages; ?></span>
                    
                    <?php if ($page < $total_pages): ?>
                        <a href="?page=<?php echo $page + 1; ?>&brand=<?php echo urlencode($current_brand_filter); ?>">Next</a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
            </div>
            
        </div>
    </main>
</div>

    <!-- ==== Toast Notification ==== -->
    <div id="toastNotification" class="toast-notification">
        <i class="fas fa-info-circle" id="toastIcon"></i>
        <span id="toastMessage"></span>
    </div>

    <!-- ==== Custom Delete Modal ==== -->
    <div class="modal-overlay" id="customModal">
        <div class="modal-box">
            <div class="modal-header">
                <span class="icon">
                    <i class="fas fa-exclamation-triangle"></i>
                </span>
                <h3>Confirm Deletion</h3>
            </div>
            <div class="modal-body">
                <p id="modalText">Are you sure you want to delete this item? This action cannot be undone.</p>
            </div>
            <div class="modal-actions">
                <button class="admin-btn admin-btn-light" id="modalCancelBtn">
                    Cancel
                </button>
                <button class="admin-btn admin-btn-red" id="modalConfirmBtn">
                    Yes, Delete
                </button>
            </div>
        </div>
    </div>


    <script>
        let toastTimeout; // For toast notifications
        let displayIdToDelete = null; // Store ID for modal
        const modal = document.getElementById('customModal');

        $(document).ready(function() {
            // --- Initialize Select2 ---
            $('#device_id').select2({
                theme: "default",
                width: '100%'
            });

            // --- Form Submission (AJAX) ---
            $('#displayForm').on('submit', function(e) {
                e.preventDefault();
                
                const formData = new FormData(this);
                
                $.ajax({
                    url: 'display.php', // Submit to self
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            showToast(response.message, false);
                            setTimeout(() => {
                                window.location.reload(); 
                            }, 1500);
                        }
                    },
                    error: function(xhr) {
                        let errorMessage = 'An unknown error occurred.';
                        if (xhr.responseJSON) {
                            if (xhr.responseJSON.error) {
                                errorMessage = xhr.responseJSON.error;
                            } else if (xhr.responseJSON.errors) {
                                errorMessage = xhr.responseJSON.errors.join(' ');
                            }
                        }
                        showToast(errorMessage, true);
                    }
                });
            });
            
            // --- Modal Event Listeners ---
            if (modal) {
                document.getElementById('modalCancelBtn').addEventListener('click', () => {
                    modal.classList.remove('show');
                });
                
                document.getElementById('modalConfirmBtn').addEventListener('click', () => {
                    if (displayIdToDelete) {
                        deleteDisplay(displayIdToDelete);
                    }
                    modal.classList.remove('show');
                });
                
                modal.addEventListener('click', (e) => {
                    if (e.target === modal) {
                        modal.classList.remove('show');
                    }
                });
            }
        });
        
        // --- Mobile sidebar toggle script ---
        document.addEventListener('DOMContentLoaded', () => {
            const sidebar = document.getElementById('adminSidebar');
            const toggleButton = document.getElementById('mobileMenuToggle');
            const overlay = document.getElementById('sidebarOverlay');

            if (toggleButton && sidebar && overlay) {
                const toggleSidebar = () => {
                    sidebar.classList.toggle('show');
                    overlay.classList.toggle('show');
                    toggleButton.style.display = sidebar.classList.contains('show') ? 'none' : 'flex';
                };
                toggleButton.addEventListener('click', toggleSidebar);
                overlay.addEventListener('click', toggleSidebar);
            }
        });
        // --- End mobile sidebar toggle script ---


        // --- Populate form for editing ---
        function editDisplay(device_id) {
            $.ajax({
                url: 'display.php?action=get_details', // Use the same file name
                type: 'GET',
                data: { device_id: device_id },
                dataType: 'json',
                success: function(data) {
                    if (data) {
                        // Set form values
                        $('#formAction').val('update');
                        $('#update_device_id').val(device_id); // Set hidden field
                        
                        $('#device_id').val(device_id).trigger('change');
                        $('#device_id').prop('disabled', true);
                        
                        $('#display_type').val(data.display_type);
                        $('#screen_size').val(data.screen_size);
                        $('#resolution').val(data.resolution);
                        $('#peak_brightness').val(data.peak_brightness);
                        $('#refresh_rate').val(data.refresh_rate);
                        $('#aspect_ratio').val(data.aspect_ratio);
                        $('#pixel_density').val(data.pixel_density);
                        $('#screen_to_body_ratio').val(data.screen_to_body_ratio);
                        $('#screen_protection').val(data.screen_protection);
                        
                        $('#bezel_less_display').prop('checked', data.bezel_less_display == 1);
                        $('#touch_screen').prop('checked', data.touch_screen == 1);
                        $('#hdr_support').prop('checked', data.hdr_support == 1);

                        // Update UI
                        $('#formTitle').text('Update Display Details');
                        $('#submitButton').html('<i class="fas fa-save"></i> Update Display');
                        $('#submitButton').removeClass('admin-btn-green').addClass('admin-btn-yellow');
                        
                        // Scroll to form
                        $('.form-card')[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
                    } else {
                        // Data not found, still set up form for insertion
                        resetForm(); // Clear fields
                        $('#formAction').val('insert'); // Set action to insert
                        $('#device_id').val(device_id).trigger('change'); // Keep device selected
                        $('#device_id').prop('disabled', false); // Keep enabled
                        
                        $('#formTitle').text('Add Display Details');
                        $('#submitButton').html('<i class="fas fa-plus"></i> Add Display');
                        $('#submitButton').removeClass('admin-btn-yellow').addClass('admin-btn-green');
                        
                        $('.form-card')[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
                        showToast('No existing data. Ready to add.', false);
                    }
                },
                error: function() {
                    showToast('Error fetching display data.', true);
                }
            });
        }
        
        // --- Reset form to "Add" state ---
        function resetForm() {
            $('#displayForm')[0].reset(); // Reset all form fields
            $('#formAction').val('insert');
            $('#update_device_id').val(''); // Clear hidden field
            
            $('#device_id').val('').trigger('change'); // Reset Select2
            $('#device_id').prop('disabled', false); // Re-enable selector
            
            // Reset UI
            $('#formTitle').text('Add Display Details');
            $('#submitButton').html('<i class="fas fa-plus"></i> Add Display');
            $('#submitButton').removeClass('admin-btn-yellow').addClass('admin-btn-green');
        }

        // --- Show Delete Modal ---
        function showDeleteModal(display_id, deviceName) {
            displayIdToDelete = display_id; // Store the id
            const modalText = document.getElementById('modalText');
            modalText.textContent = `Are you sure you want to delete the display specs for ${deviceName}? This action cannot be undone.`;
            modal.classList.add('show');
        }

        // --- Delete display record (called by modal) ---
        function deleteDisplay(display_id) {
            $.ajax({
                url: 'display.php', // Use the same file name
                type: 'POST',
                data: { delete_display_id: display_id },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        showToast(response.message, false);
                        setTimeout(() => {
                            window.location.reload();
                        }, 1500);
                    }
                },
                error: function(xhr) {
                    let errorMessage = 'An error occurred.';
                    if (xhr.responseJSON && xhr.responseJSON.error) {
                        errorMessage = xhr.responseJSON.error;
                    }
                    showToast(errorMessage, true);
                }
            });
        }

        /**
         * Shows a toast notification
         * @param {string} message The message to display
         * @param {boolean} isError True for error (red), false for success (green)
         */
        function showToast(message, isError = false) {
            const toast = document.getElementById('toastNotification');
            const toastMessage = document.getElementById('toastMessage');
            const toastIcon = document.getElementById('toastIcon');
            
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
    </script>

</body>
</html>