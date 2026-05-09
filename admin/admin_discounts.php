<?php
// Start session and output buffering
session_start();
ob_start();

// 1. --- AUTHENTICATION & CONFIG ---
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

// Database connection
$conn = new mysqli('sql300.infinityfree.com', 'if0_40366701', 'V2rZOHQC5ML7yuN', 'if0_40366701_go');
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");

// 2. --- CSRF TOKEN ---
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Initialize messages
$message = '';
$message_type = '';

// 3. --- AJAX API HANDLERS ---

// --- A. GET COUPON DETAILS (for update modal) ---
if (isset($_GET['action']) && $_GET['action'] == 'get_details') {
    header('Content-Type: application/json');
    $coupon_id = (int)$_GET['id'];
    $stmt = $conn->prepare("SELECT * FROM discounts_and_coupons WHERE coupon_id = ?");
    $stmt->bind_param("i", $coupon_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    echo json_encode($data ?: null);
    exit;
}

// --- B. HANDLE ADD/UPDATE/DELETE/ACTIVATE ACTIONS (via AJAX POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ob_end_clean();
    header('Content-Type: application/json');

    // Verify CSRF token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        echo json_encode(['success' => false, 'error' => 'Invalid CSRF token. Please refresh the page.']);
        exit;
    }

    $action = $_POST['action'] ?? '';

    try {
        if ($action == 'add_coupon' || $action == 'update_coupon') {
            $coupon_id = (int)($_POST['coupon_id'] ?? 0);
            $coupon_code = trim($_POST['coupon_code']);
            $discount_type = $_POST['discount_type'];
            $discount_value = floatval($_POST['discount_value']);
            $valid_from = $_POST['valid_from'];
            $valid_until = $_POST['valid_until'];
            $status = $_POST['status'];
            $max_uses = (int)$_POST['max_uses'];
            $min_order_amount = floatval($_POST['min_order_amount']);
            
            // Nullable foreign key
            $device_id = (!empty($_POST['device_id'])) ? (int)$_POST['device_id'] : null;

            // Validation
            if (empty($coupon_code) || empty($discount_type) || $discount_value <= 0 || empty($valid_from) || empty($valid_until) || empty($status)) {
                throw new Exception("Please fill all required fields.");
            }
            if ($valid_until < $valid_from) {
                throw new Exception("Valid 'Until' date must be after 'From' date.");
            }

            if ($action == 'add_coupon') {
                $stmt = $conn->prepare("INSERT INTO discounts_and_coupons (coupon_code, discount_type, discount_value, valid_from, valid_until, status, max_uses, min_order_amount, device_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("ssdsssidi", $coupon_code, $discount_type, $discount_value, $valid_from, $valid_until, $status, $max_uses, $min_order_amount, $device_id);
                $message = "Coupon added successfully!";
            } else {
                $stmt = $conn->prepare("UPDATE discounts_and_coupons SET coupon_code = ?, discount_type = ?, discount_value = ?, valid_from = ?, valid_until = ?, status = ?, max_uses = ?, min_order_amount = ?, device_id = ? WHERE coupon_id = ?");
                $stmt->bind_param("ssdsssidii", $coupon_code, $discount_type, $discount_value, $valid_from, $valid_until, $status, $max_uses, $min_order_amount, $device_id, $coupon_id);
                $message = "Coupon updated successfully!";
            }
            $stmt->execute();
            $stmt->close();
            echo json_encode(['success' => true, 'message' => $message]);
        
        } elseif ($action == 'delete_coupon') {
            $coupon_id = (int)$_POST['id'];
            if ($coupon_id > 0) {
                $stmt = $conn->prepare("DELETE FROM discounts_and_coupons WHERE coupon_id = ?");
                $stmt->bind_param("i", $coupon_id);
                $stmt->execute();
                $stmt->close();
                echo json_encode(['success' => true, 'message' => 'Coupon deleted successfully!']);
            } else {
                throw new Exception("Invalid coupon ID.");
            }
        
        } elseif ($action == 'activate_all') {
            $conn->query("UPDATE discounts_and_coupons SET status = 'active' WHERE valid_until >= CURDATE()");
            echo json_encode(['success' => true, 'message' => 'All valid coupons activated.']);
        
        } elseif ($action == 'deactivate_all') {
            $conn->query("UPDATE discounts_and_coupons SET status = 'inactive'");
            echo json_encode(['success' => true, 'message' => 'All coupons deactivated.']);
        }

    } catch (Exception $e) {
        http_response_code(400);
        $error_message = $e->getMessage();
        if (preg_match("/Duplicate entry/i", $error_message)) {
            $error_message = "Error: A coupon with this code already exists.";
        }
        echo json_encode(['success' => false, 'error' => $error_message]);
    }
    exit;
}

// 4. --- FULL PAGE LOAD (GET Request) ---

// Fetch data for dropdowns
$devices = $conn->query("SELECT device_id, brand, model_name FROM device ORDER BY brand, model_name")->fetch_all(MYSQLI_ASSOC);

// Fetch all coupon records
// --- FIXED SQL QUERY ---
$coupons_result = $conn->query("
    SELECT dc.*, 
           d.brand, d.model_name
    FROM discounts_and_coupons dc
    LEFT JOIN device d ON dc.device_id = d.device_id
    ORDER BY dc.valid_until DESC
");
// --- END FIXED SQL QUERY ---
$coupons = $coupons_result ? $coupons_result->fetch_all(MYSQLI_ASSOC) : [];

// Check for toast message from session
if (isset($_SESSION['toast_message'])) {
    $message = $_SESSION['toast_message'];
    $message_type = $_SESSION['toast_type'];
    unset($_SESSION['toast_message'], $_SESSION['toast_type']);
}

$active_page = 'discounts';
$admin_name = $_SESSION['admin_name'] ?? 'Administrator';

$conn->close();
ob_end_flush();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Discounts - Admin</title>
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
            grid-template-columns: 1fr; /* Single column layout */
            gap: 1.5rem;
        }
        .table-card {
            background: var(--c-surface); 
            border-radius: 16px; 
            box-shadow: var(--shadow-soft); 
            border: 1px solid var(--c-border);
            padding: 1.5rem;
            transition: all 0.3s ease;
            align-self: flex-start;
        }
        
        /* --- Mobile Toggle & Overlay --- */
        .mobile-menu-toggle {
            display: none; position: fixed; top: 1rem; left: 1rem; z-index: 1060;
            background: var(--c-surface); color: var(--c-text);
            border: 1px solid var(--c-border); box-shadow: var(--shadow-soft);
            width: 44px; height: 44px; border-radius: 10px;
            font-size: 1.25rem; cursor: pointer; transition: all 0.3s ease;
            align-items: center; justify-content: center;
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

        /* --- Form Styles (inside modal) --- */
        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
        }
        .form-group { margin-bottom: 1.25rem; }
        .form-group.col-span-2 { grid-column: span 2 / span 2; }
        .form-label { 
            display: block; font-weight: 500; font-size: 0.875rem; 
            margin-bottom: 0.5rem; color: var(--c-text-light); 
        }
        .form-input, .form-select {
            width: 100%; padding: 0.75rem 1rem;
            border-radius: 10px; border: 1px solid var(--c-border);
            background: var(--c-bg); color: var(--c-text);
            font-weight: 500; font-size: 0.9rem;
            transition: all 0.3s ease;
        }
        .form-input:focus, .form-select:focus {
            outline: none; border-color: var(--brand-primary);
            background: var(--c-surface);
            box-shadow: 0 0 0 3px var(--brand-primary-light);
        }
        
        /* Select2 Specific Styles */
        /* Apply to modals */
        .modal-box .select2-container .select2-selection--single {
            height: calc(1.5em + 1.5rem + 2px); /* Match form-input height */
            border-radius: 10px; border: 1px solid var(--c-border);
            background: var(--c-bg);
            transition: all 0.3s ease;
        }
        .modal-box .select2-container--default .select2-selection--single .select2-selection__rendered {
            color: var(--c-text); font-weight: 500; font-size: 0.9rem;
            line-height: calc(1.5em + 1.5rem);
            padding-left: 1rem;
        }
        .modal-box .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: calc(1.5em + 1.5rem);
            right: 0.75rem;
        }
        /* Dropdown styles */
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
        html.dark .modal-box .select2-container--default .select2-selection--single,
        html.dark .select2-dropdown,
        html.dark .select2-search--dropdown .select2-search__field {
            background: var(--c-bg);
            color: var(--c-text);
            border-color: var(--c-border);
        }
        html.dark .modal-box .select2-container--default .select2-selection--single .select2-selection__rendered {
            color: var(--c-text);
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
        
        /* --- Table Card --- */
        .table-header {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            gap: 1rem;
        }
        .table-header h2 { font-size: 1.25rem; margin: 0; }
        .header-actions {
            display: flex;
            gap: 0.75rem;
            flex-wrap: wrap;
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
        .data-table td:nth-child(2), .data-table td:nth-child(8) {
            white-space: normal; /* Allow code and target to wrap */
        }
        .data-table th {
            font-weight: 600;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--c-text-light);
            background: var(--c-bg);
            position: sticky;
            top: 0;
        }
        .data-table tr:last-child td { border-bottom: none; }
        .data-table tr:hover { background: var(--c-bg); }
        
        .status-tag {
            padding: 0.25rem 0.6rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: capitalize;
        }
        .status-tag.active { background: var(--brand-primary-light); color: #065f46; }
        html.dark .status-tag.active { background: #064e3b; color: #6ee7b7; }
        .status-tag.inactive { background: var(--brand-red-light); color: #b91c1c; }
        html.dark .status-tag.inactive { background: #450a0a; color: #f87171; }
        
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
        
        /* --- Custom Modals --- */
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
            max-width: 600px; /* Larger modal for form */
            box-shadow: var(--shadow-modal);
            border: 1px solid var(--c-border);
            transform: scale(0.95);
            transition: transform 0.3s ease;
            max-height: 90vh; /* Added for scroll */
            overflow-y: auto; /* Added for scroll */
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
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            flex-shrink: 0;
        }
        .modal-header .icon.add { background: var(--brand-primary-light); color: var(--brand-primary); } /* Changed icon color */
        .modal-header .icon.update { background: var(--brand-primary-light); color: var(--brand-primary); }
        .modal-header .icon.delete { background: var(--brand-red-light); color: var(--brand-red); }
        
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
            margin-top: 1.5rem;
            padding-top: 1.5rem;
            border-top: 1px solid var(--c-border);
        }
        
        /* --- Responsive --- */
        @media (max-width: 1200px) { /* Tablet breakpoint */
            .admin-main { padding-left: var(--sb-width-collapsed); }
        }

        @media (max-width: 767px) { /* Mobile breakpoint */
            .admin-main {
                padding-left: 0; padding-right: 0;
                padding-top: 5rem; /* Space for fixed button */
            }
            .mobile-menu-toggle { display: flex; } /* Show hamburger */
            
            .table-card {
                border-radius: 0; border-left: none; border-right: none;
            }
            .header-bar { flex-direction: column; align-items: stretch; }
            .form-grid { grid-template-columns: 1fr; } /* Stack form fields */
            .form-grid .col-span-2 { grid-column: span 1; }
            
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
    <?php include 'admin_sidebar.php'; ?>

    <!-- ==== Mobile Sidebar Overlay ==== -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- ==== NEW Mobile Menu Toggle Button ==== -->
    <button class="mobile-menu-toggle" id="mobileMenuToggle" aria-label="Toggle Menu">
        <i class="fas fa-bars"></i>
    </button>

    <!-- ==== Main Content Area ==== -->
    <main class="admin-main">
    
        <h1 style="font-size: 1.75rem; font-weight: 700; margin-bottom: 1.5rem;">
            Manage Discounts & Coupons
        </h1>

        <div class="main-content">
        
            <div class="table-card">
                <div class="table-header">
                    <h2>All Coupons</h2>
                    <div class="header-actions">
                        <button class="admin-btn admin-btn-yellow" onclick="showActivateModal()">
                            <i class="fas fa-check-circle"></i> Activate All
                        </button>
                        <button class="admin-btn admin-btn-light" onclick="showDeactivateModal()">
                            <i class="fas fa-times-circle"></i> Deactivate All
                        </button>
                        <button class="admin-btn admin-btn-green" onclick="showAddModal()">
                            <i class="fas fa-plus"></i> Add New Coupon
                        </button>
                    </div>
                </div>
                
                <div class="data-table-wrapper">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Status</th>
                                <th>Coupon Code</th>
                                <th>Type</th>
                                <th>Value</th>
                                <th>Min. Order</th>
                                <th>Uses</th>
                                <th>Valid Until</th>
                                <th>Target</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($coupons)): ?>
                                <?php foreach ($coupons as $coupon): 
                                    // --- FIXED: Logic to display target name ---
                                    $target = 'Global';
                                    if ($coupon['device_id'] && $coupon['brand'] && $coupon['model_name']) {
                                        $target = 'Device: ' . $coupon['brand'] . ' ' . $coupon['model_name'];
                                    }
                                    // --- END FIX ---
                                ?>
                                <tr>
                                    <td data-label="Status">
                                        <span class="status-tag <?php echo $coupon['status'] == 'active' ? 'active' : 'inactive'; ?>">
                                            <?php echo htmlspecialchars($coupon['status']); ?>
                                        </span>
                                    </td>
                                    <td data-label="Code"><strong><?php echo htmlspecialchars($coupon['coupon_code']); ?></strong></td>
                                    <td data-label="Type"><?php echo htmlspecialchars(ucfirst($coupon['discount_type'])); ?></td>
                                    <td data-label="Value"><?php echo $coupon['discount_type'] == 'percentage' ? $coupon['discount_value'] . '%' : '₹' . number_format($coupon['discount_value'], 2); ?></td>
                                    <td data-label="Min. Order"><?php echo '₹' . number_format($coupon['min_order_amount'], 2); ?></td>
                                    <td data-label="Uses"><?php echo $coupon['uses_count']; ?> / <?php echo $coupon['max_uses'] > 0 ? $coupon['max_uses'] : '∞'; ?></td>
                                    <td data-label="Valid Until"><?php echo htmlspecialchars(date('M d, Y', strtotime($coupon['valid_until']))); ?></td>
                                    <td data-label="Target"><?php echo htmlspecialchars($target); ?></td>
                                    <td data-label="Actions" class="actions-cell">
                                        <div class="action-buttons">
                                            <button class="action-btn edit-btn" onclick="showUpdateModal(<?php echo $coupon['coupon_id']; ?>)" title="Edit">
                                                <i class="fas fa-pencil-alt"></i>
                                            </button>
                                            <button class="action-btn delete-btn" onclick="showDeleteModal(<?php echo $coupon['coupon_id']; ?>, '<?php echo htmlspecialchars(addslashes($coupon['coupon_code'])); ?>')" title="Delete">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="9" style="text-align: center; padding: 2rem; color: var(--c-text-light);">
                                        No coupons found.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
</div>

    <!-- ==== Toast Notification ==== -->
    <div id="toastNotification" class="toast-notification">
        <i class="fas fa-info-circle" id="toastIcon"></i>
        <span id="toastMessage"></span>
    </div>

    <!-- ==== Add/Update Modal ==== -->
    <div class="modal-overlay" id="couponModal">
        <div class="modal-box">
            <div class="modal-header">
                <span class="icon update"><i class="fas fa-pencil-alt"></i></span>
                <h3 id="modalTitle">Add New Coupon</h3>
            </div>
            <form id="couponForm">
                <input type="hidden" name="action" id="formAction" value="add_coupon">
                <input type="hidden" name="coupon_id" id="coupon_id" value="">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                
                <div class="form-grid">
                    <div class="form-group">
                        <label for="coupon_code" class="form-label">Coupon Code <span style="color:var(--brand-red)">*</span></label>
                        <input type="text" name="coupon_code" id="coupon_code" class="form-input" required>
                    </div>
                    <div class="form-group">
                        <label for="discount_type" class="form-label">Discount Type <span style="color:var(--brand-red)">*</span></label>
                        <select name="discount_type" id="discount_type" class="form-select" required>
                            <option value="percentage">Percentage</option>
                            <option value="fixed">Fixed Amount</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label for="discount_value" class="form-label">Value (e.g., 10 for 10% or 100 for ₹100) <span style="color:var(--brand-red)">*</span></label>
                    <input type="number" name="discount_value" id="discount_value" class="form-input" step="0.01" min="0" required>
                </div>
                <div class="form-grid">
                    <div class="form-group">
                        <label for="valid_from" class="form-label">Valid From <span style="color:var(--brand-red)">*</span></label>
                        <input type="date" name="valid_from" id="valid_from" class="form-input" required>
                    </div>
                    <div class="form-group">
                        <label for="valid_until" class="form-label">Valid Until <span style="color:var(--brand-red)">*</span></label>
                        <input type="date" name="valid_until" id="valid_until" class="form-input" required>
                    </div>
                </div>
                <div class="form-grid">
                    <div class="form-group">
                        <label for="max_uses" class="form-label">Max Uses (0 for unlimited)</label>
                        <input type="number" name="max_uses" id="max_uses" class="form-input" min="0" value="0">
                    </div>
                    <div class="form-group">
                        <label for="min_order_amount" class="form-label">Min. Order Amount (₹)</label>
                        <input type="number" name="min_order_amount" id="min_order_amount" class="form-input" step="0.01" min="0" value="0">
                    </div>
                </div>
                <div class="form-group">
                    <label for="status" class="form-label">Status <span style="color:var(--brand-red)">*</span></label>
                    <select name="status" id="status" class="form-select" required>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
                
                <hr style="border-color: var(--c-border); margin: 1.5rem 0;">

                <div class="form-group col-span-2">
                    <label for="device_id" class="form-label">Apply to Specific Device (Optional)</label>
                    <select name="device_id" id="device_id" class="form-select" style="width: 100%;">
                        <option value="">-- Global (All Products) --</option>
                        <?php foreach ($devices as $device): ?>
                            <option value="<?php echo $device['device_id']; ?>">
                                <?php echo htmlspecialchars($device['brand'] . ' ' . $device['model_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="modal-actions">
                    <button type="button" class="admin-btn admin-btn-light" onclick="closeModal('couponModal')">Cancel</button>
                    <button type="submit" class="admin-btn admin-btn-green" id="modalSubmitBtn">Add Coupon</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ==== Generic Delete Modal ==== -->
    <div class="modal-overlay" id="deleteModal">
        <div class="modal-box">
            <div class="modal-header">
                <span class="icon delete"><i class="fas fa-exclamation-triangle"></i></span>
                <h3>Confirm Deletion</h3>
            </div>
            <div class="modal-body">
                <p id="deleteModalText">Are you sure you want to delete this item? This action cannot be undone.</p>
            </div>
            <div class="modal-actions">
                <button type="button" class="admin-btn admin-btn-light" onclick="closeModal('deleteModal')">Cancel</button>
                <button type="button" class="admin-btn admin-btn-red" id="modalConfirmDeleteBtn">Yes, Delete</button>
            </div>
        </div>
    </div>

    <!-- ==== Activate All Modal ==== -->
    <div class="modal-overlay" id="activateModal">
        <div class="modal-box">
            <div class="modal-header">
                <span class="icon update" style="background: var(--brand-primary-light); color: var(--brand-green);"><i class="fas fa-check-circle"></i></span>
                <h3>Activate All Coupons</h3>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to activate all valid coupons? This will not affect expired coupons.</p>
            </div>
            <div class="modal-actions">
                <button type="button" class="admin-btn admin-btn-light" onclick="closeModal('activateModal')">Cancel</button>
                <button type="button" class="admin-btn admin-btn-green" id="modalConfirmActivateBtn">Yes, Activate</button>
            </div>
        </div>
    </div>

    <!-- ==== Deactivate All Modal ==== -->
    <div class="modal-overlay" id="deactivateModal">
        <div class="modal-box">
            <div class="modal-header">
                <span class="icon delete"><i class="fas fa-times-circle"></i></span>
                <h3>Deactivate All Coupons</h3>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to deactivate ALL coupons? This will make them unusable until reactivated.</p>
            </div>
            <div class="modal-actions">
                <button type="button" class="admin-btn admin-btn-light" onclick="closeModal('deactivateModal')">Cancel</button>
                <button type="button" class="admin-btn admin-btn-red" id="modalConfirmDeactivateBtn">Yes, Deactivate</button>
            </div>
        </div>
    </div>

    <script>
        let toastTimeout; 
        let couponIdToDelete = null;

        // --- Modal Control ---
        function showModal(modalId) {
            document.getElementById(modalId).classList.add('show');
        }
        function closeModal(modalId) {
            document.getElementById(modalId).classList.remove('show');
        }
        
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
            
            // --- Show Toast on Page Load (if session message exists) ---
            <?php if (!empty($message)): ?>
                showToast("<?php echo addslashes($message); ?>", "<?php echo $message_type; ?>" === "error");
            <?php endif; ?>
        });

        // --- jQuery Select2 & AJAX ---
        $(document).ready(function() {
            
            // --- Form Submission (AJAX) ---
            $('#couponForm').on('submit', function(e) {
                e.preventDefault();
                const formData = $(this).serialize();
                const submitBtn = $('#modalSubmitBtn');
                submitBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Saving...');
                
                $.ajax({
                    url: 'admin_discounts.php',
                    type: 'POST',
                    data: formData,
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            showToast(response.message, false);
                            closeModal('couponModal');
                            setTimeout(() => window.location.reload(), 1500);
                        } else {
                            showToast(response.error, true);
                        }
                    },
                    error: (xhr) => showToast(xhr.responseJSON?.error || 'An unknown error occurred.', true),
                    complete: () => {
                        // Reset button text based on action
                        const action = $('#formAction').val();
                        if (action === 'add_coupon') {
                            submitBtn.prop('disabled', false).html('<i class="fas fa-plus"></i> Add Coupon');
                        } else {
                            submitBtn.prop('disabled', false).html('<i class="fas fa-save"></i> Update Coupon');
                        }
                    }
                });
            });

            // --- Delete Modal Confirmation ---
            $('#modalConfirmDeleteBtn').on('click', function() {
                if (couponIdToDelete) {
                    $.ajax({
                        url: 'admin_discounts.php',
                        type: 'POST',
                        data: { 
                            action: 'delete_coupon', 
                            id: couponIdToDelete,
                            csrf_token: '<?php echo $_SESSION['csrf_token']; ?>'
                        },
                        dataType: 'json',
                        success: function(response) {
                            if (response.success) {
                                showToast(response.message, false);
                                closeModal('deleteModal');
                                setTimeout(() => window.location.reload(), 1500);
                            } else {
                                showToast(response.error, true);
                            }
                        },
                        error: () => showToast('An unknown error occurred.', true)
                    });
                }
            });

            // --- Activate/Deactivate Modals ---
            $('#modalConfirmActivateBtn').on('click', function() {
                sendBulkAction('activate_all', 'activateModal');
            });
            $('#modalConfirmDeactivateBtn').on('click', function() {
                sendBulkAction('deactivate_all', 'deactivateModal');
            });
        });

        // --- Helper Function for Bulk Actions ---
        function sendBulkAction(action, modalId) {
            $.ajax({
                url: 'admin_discounts.php',
                type: 'POST',
                data: { 
                    action: action, 
                    csrf_token: '<?php echo $_SESSION['csrf_token']; ?>'
                },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        showToast(response.message, false);
                        closeModal(modalId);
                        setTimeout(() => window.location.reload(), 1500);
                    } else {
                        showToast(response.error, true);
                    }
                },
                error: () => showToast('An unknown error occurred.', true)
            });
        }
        
        // --- Modal Opening Functions ---
        function showAddModal() {
            resetModalForm();
            $('#modalTitle').text('Add New Coupon');
            $('#formAction').val('add_coupon');
            $('#modalSubmitBtn').html('<i class="fas fa-plus"></i> Add Coupon').removeClass('admin-btn-yellow').addClass('admin-btn-green');
            $('#modalHeader .icon').removeClass('update').addClass('add').css('--brand-primary-light', 'var(--brand-green-light)').css('color', 'var(--brand-green)');
            initializeModalSelect2();
            showModal('couponModal');
        }

        function showUpdateModal(id) {
            resetModalForm();
            $('#modalTitle').text('Update Coupon');
            $('#formAction').val('update_coupon');
            $('#coupon_id').val(id);
            $('#modalSubmitBtn').html('<i class="fas fa-save"></i> Update Coupon').removeClass('admin-btn-green').addClass('admin-btn-yellow');
            $('#modalHeader .icon').removeClass('add').addClass('update').css('--brand-primary-light', 'var(--brand-primary-light)').css('color', 'var(--brand-primary)');
            
            // Fetch data
            $.ajax({
                url: `admin_discounts.php?action=get_details&id=${id}`,
                type: 'GET',
                dataType: 'json',
                success: function(data) {
                    if (data) {
                        $('#coupon_code').val(data.coupon_code);
                        $('#discount_type').val(data.discount_type);
                        $('#discount_value').val(data.discount_value);
                        $('#valid_from').val(data.valid_from);
                        $('#valid_until').val(data.valid_until);
                        $('#status').val(data.status);
                        $('#max_uses').val(data.max_uses);
                        $('#min_order_amount').val(data.min_order_amount);
                        
                        // Set the device_id
                        $('#device_id').val(data.device_id || ""); // Use "" for NULL/Global
                        
                        initializeModalSelect2();
                        showModal('couponModal');
                    } else {
                        showToast('Error: Could not find coupon data.', true);
                    }
                },
                error: () => showToast('Error fetching coupon data.', true)
            });
        }
        
        function showDeleteModal(id, name) {
            couponIdToDelete = id;
            $('#deleteModalText').text(`Are you sure you want to delete the coupon "${name}"? This action cannot be undone.`);
            showModal('deleteModal');
        }
        function showActivateModal() { showModal('activateModal'); }
        function showDeactivateModal() { showModal('deactivateModal'); }
        
        // --- Modal Form Logic ---
        function initializeModalSelect2() {
            // Destroy existing instances if they exist
            if ($('#device_id').data('select2')) $('#device_id').select2('destroy');

            // Initialize
            $('#device_id').select2({ 
                theme: "default", 
                width: '100%', 
                dropdownParent: $('#couponModal') 
            });
        }
        
        function resetModalForm() {
            $('#couponForm')[0].reset();
            $('#device_id').val("").trigger('change'); // Reset Select2 to "Global"
        }

        /**
         * Shows a toast notification
         */
        function showToast(message, isError = false) {
            const toast = document.getElementById('toastNotification');
            const toastMessage = document.getElementById('toastMessage');
            const toastIcon = document.getElementById('toastIcon');
            
            if (toastTimeout) clearTimeout(toastTimeout);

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