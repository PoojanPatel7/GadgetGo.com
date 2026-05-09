<?php
ob_start(); // Start output buffering first
session_start();

// --- FORCE ERRORS TO SHOW FOR DEBUGGING ---
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// 1. --- AUTHENTICATION & CONFIG ---
// if (!isset($_SESSION['admin_id'])) { header("Location: login.php"); exit; }

// Database connection
$conn = new mysqli('sql300.infinityfree.com', 'if0_40366701', 'V2rZOHQC5ML7yuN', 'if0_40366701_go');
if ($conn->connect_error) {
    die("Database Connection failed: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");

// --- AUTO-CREATE PHONE_PRICES TABLE TO PREVENT ERRORS ---
$createTableQuery = "CREATE TABLE IF NOT EXISTS phone_prices (
    price_id INT AUTO_INCREMENT PRIMARY KEY,
    variant_id INT NOT NULL,
    condition_type VARCHAR(50) NOT NULL,
    condition_value VARCHAR(50) NOT NULL,
    min_price_adjust DECIMAL(10,2) NOT NULL,
    max_price_adjust DECIMAL(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
$conn->query($createTableQuery);

// Define condition types for Price Generation
$condition_types = [
    'device_condition' => ['Good' => 100, 'Fair' => 70, 'Poor' => 50],
    'screen_condition' => ['Intact' => 100, 'Cracked' => 80, 'Broken' => 60],
    'speaker_condition' => ['Working' => 100, 'Not Working' => 90],
    'body_condition' => ['No Scratches' => 100, 'Minor Scratches' => 90, 'Major Scratches' => 80],
    'battery_condition' => ['Good' => 100, 'Fair' => 80, 'Poor' => 60],
    'camera_condition' => ['Working' => 100, 'Not Working' => 85],
    'button_condition' => ['All Working' => 100, 'Some Not Working' => 90],
    'has_charger_box' => ['Yes' => 100, 'No' => 95],
    'battery_life' => ['Above 80%' => 100, '50-80%' => 80, 'Below 50%' => 60]
];

// Initialize messages
$message = '';
$message_type = '';

// 2. --- AJAX API HANDLERS (Prices) ---
if (isset($_GET['action']) && in_array($_GET['action'], ['get_data', 'get_price'])) {
    if (ob_get_length()) ob_clean(); // Ensure clean output
    header('Content-Type: application/json');
    
    if ($_GET['action'] == 'get_data') {
        $data = [];
        if (isset($_GET['brand_id'])) {
            $brand_id = (int)$_GET['brand_id'];
            $stmt = $conn->prepare("SELECT series_id, series_name FROM series WHERE brand_id = ? ORDER BY series_name");
            if ($stmt) {
                $stmt->bind_param("i", $brand_id);
                $stmt->execute();
                $result = $stmt->get_result();
                while ($row = $result->fetch_assoc()) { $data[] = $row; }
                $stmt->close();
            }
        } elseif (isset($_GET['series_id'])) {
            $series_id = (int)$_GET['series_id'];
            $stmt = $conn->prepare("SELECT model_id, model_name FROM models WHERE series_id = ? ORDER BY model_name");
            if ($stmt) {
                $stmt->bind_param("i", $series_id);
                $stmt->execute();
                $result = $stmt->get_result();
                while ($row = $result->fetch_assoc()) { $data[] = $row; }
                $stmt->close();
            }
        } elseif (isset($_GET['model_id'])) {
            $model_id = (int)$_GET['model_id'];
            $stmt = $conn->prepare("SELECT variant_id, ram, rom FROM model_variants WHERE model_id = ? ORDER BY ram, rom");
            if ($stmt) {
                $stmt->bind_param("i", $model_id);
                $stmt->execute();
                $result = $stmt->get_result();
                while ($row = $result->fetch_assoc()) { $data[] = $row; }
                $stmt->close();
            }
        }
        echo json_encode($data);
    } elseif ($_GET['action'] == 'get_price') {
        $variant_id = (int)$_GET['variant_id'];
        $price = null;
        $stmt = $conn->prepare("SELECT min_price_adjust, max_price_adjust FROM phone_prices WHERE variant_id = ? AND condition_type = 'device_condition' AND condition_value = 'Good' LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("i", $variant_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result) { $price = $result->fetch_assoc(); }
            $stmt->close();
        }
        echo json_encode($price ? $price : null);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && in_array($_POST['action'], ['set_prices', 'update_prices', 'delete_prices'])) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json');
    $action = $_POST['action'];
    $variant_id = (int)($_POST['variant_id'] ?? 0);
    
    if ($action == 'set_prices' || $action == 'update_prices') {
        $base_min = floatval($_POST['base_min']);
        $base_max = floatval($_POST['base_max']);
        
        if ($base_max < $base_min) { echo json_encode(['success' => false, 'error' => 'Invalid price range.']); exit; }
        if ($variant_id <= 0) { echo json_encode(['success' => false, 'error' => 'Invalid variant selected.']); exit; }

        $conn->begin_transaction();
        try {
            foreach ($condition_types as $type => $values) {
                foreach ($values as $value => $percent) {
                    $min = $base_min * $percent / 100;
                    $max = $base_max * $percent / 100;

                    $check_stmt = $conn->prepare("SELECT price_id FROM phone_prices WHERE variant_id = ? AND condition_type = ? AND condition_value = ? LIMIT 1");
                    if (!$check_stmt) throw new Exception("DB Error: " . $conn->error);
                    
                    $check_stmt->bind_param("iss", $variant_id, $type, $value);
                    $check_stmt->execute();
                    $check_result = $check_stmt->get_result();
                    $exists = $check_result ? $check_result->fetch_assoc() : false;
                    $check_stmt->close();
                    
                    if ($exists) {
                        $update_stmt = $conn->prepare("UPDATE phone_prices SET min_price_adjust = ?, max_price_adjust = ? WHERE variant_id = ? AND condition_type = ? AND condition_value = ?");
                        if (!$update_stmt) throw new Exception("DB Error: " . $conn->error);
                        $update_stmt->bind_param("ddiss", $min, $max, $variant_id, $type, $value);
                        $update_stmt->execute();
                        $update_stmt->close();
                    } else {
                        $insert_stmt = $conn->prepare("INSERT INTO phone_prices (variant_id, condition_type, condition_value, min_price_adjust, max_price_adjust) VALUES (?, ?, ?, ?, ?)");
                        if (!$insert_stmt) throw new Exception("DB Error: " . $conn->error);
                        $insert_stmt->bind_param("issdd", $variant_id, $type, $value, $min, $max);
                        $insert_stmt->execute();
                        $insert_stmt->close();
                    }
                }
            }
            $conn->commit();
            echo json_encode(['success' => true, 'message' => 'Prices saved successfully!']);
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }
    
    if ($action == 'delete_prices') {
        if ($variant_id <= 0) { echo json_encode(['success' => false, 'error' => 'Invalid variant.']); exit; }
        try {
            $stmt = $conn->prepare("DELETE FROM phone_prices WHERE variant_id = ?");
            if (!$stmt) throw new Exception("DB Error: " . $conn->error);
            $stmt->bind_param("i", $variant_id);
            $stmt->execute();
            $stmt->close();
            echo json_encode(['success' => true, 'message' => 'Prices deleted.']);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }
}

// 3. --- HANDLE STANDARD FORM SUBMISSIONS (ADD, UPDATE, DELETE) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && !in_array($_POST['action'], ['set_prices', 'update_prices', 'delete_prices'])) {
    $action = $_POST['action'];
    $type = $_POST['type'] ?? '';

    try {
        // --- ADD ACTIONS ---
        if ($action === 'add') {
            if ($type === 'brand') {
                $brand_name = trim($_POST['brand_name']);
                if (!empty($brand_name)) {
                    $stmt = $conn->prepare("INSERT INTO brands (brand_name) VALUES (?)");
                    $stmt->bind_param("s", $brand_name);
                    $stmt->execute();
                    $_SESSION['toast_message'] = "Brand added successfully!";
                } else { throw new Exception("Brand name cannot be empty."); }
            } elseif ($type === 'series') {
                $series_name = trim($_POST['series_name']);
                $brand_id = $_POST['brand_id'];
                if (!empty($series_name) && !empty($brand_id)) {
                    $stmt = $conn->prepare("INSERT INTO series (brand_id, series_name) VALUES (?, ?)");
                    $stmt->bind_param("is", $brand_id, $series_name);
                    $stmt->execute();
                    $_SESSION['toast_message'] = "Series added successfully!";
                } else { throw new Exception("Please fill all series fields."); }
            } elseif ($type === 'model') {
                $series_id = $_POST['series_id'];
                $model_name = trim($_POST['model_name']);
                if (!empty($series_id) && !empty($model_name)) {
                    $stmt = $conn->prepare("INSERT INTO models (series_id, model_name) VALUES (?, ?)");
                    $stmt->bind_param("is", $series_id, $model_name);
                    $stmt->execute();
                    $_SESSION['toast_message'] = "Model added successfully!";
                } else { throw new Exception("Please fill all model fields."); }
            } elseif ($type === 'color') {
                $color_name = trim($_POST['color_name']);
                if (!empty($color_name)) {
                    $stmt = $conn->prepare("INSERT INTO colors (color_name) VALUES (?)");
                    $stmt->bind_param("s", $color_name);
                    $stmt->execute();
                    $_SESSION['toast_message'] = "Color added successfully!";
                } else { throw new Exception("Color name cannot be empty."); }
            } elseif ($type === 'variant') {
                $model_id = $_POST['model_id'];
                $ram = trim($_POST['ram']);
                $rom = trim($_POST['rom']);
                if (!empty($model_id) && !empty($ram) && !empty($rom)) {
                    $stmt = $conn->prepare("INSERT INTO model_variants (model_id, ram, rom) VALUES (?, ?, ?)");
                    $stmt->bind_param("iss", $model_id, $ram, $rom);
                    $stmt->execute();
                    $_SESSION['toast_message'] = "Variant added successfully!";
                } else { throw new Exception("Please fill all variant fields."); }
            } elseif ($type === 'variant_color') {
                $variant_id = $_POST['variant_id'];
                $color_id = $_POST['color_id'];
                if (!empty($variant_id) && !empty($color_id)) {
                    $stmt = $conn->prepare("INSERT INTO variant_colors (variant_id, color_id) VALUES (?, ?)");
                    $stmt->bind_param("ii", $variant_id, $color_id);
                    $stmt->execute();
                    $_SESSION['toast_message'] = "Color mapping added successfully!";
                } else { throw new Exception("Please select both a variant and a color."); }
            }
            $_SESSION['toast_type'] = "success";
        
        // --- UPDATE ACTIONS ---
        } elseif ($action === 'update') {
            if ($type === 'brand') {
                $brand_id = $_POST['brand_id'];
                $brand_name = trim($_POST['brand_name']);
                if (!empty($brand_id) && !empty($brand_name)) {
                    $stmt = $conn->prepare("UPDATE brands SET brand_name = ? WHERE brand_id = ?");
                    $stmt->bind_param("si", $brand_name, $brand_id);
                    $stmt->execute();
                    $_SESSION['toast_message'] = "Brand updated successfully!";
                } else { throw new Exception("Please fill all brand fields."); }
            } elseif ($type === 'series') {
                $series_id = $_POST['series_id'];
                $brand_id = $_POST['brand_id'];
                $series_name = trim($_POST['series_name']);
                if (!empty($series_id) && !empty($brand_id) && !empty($series_name)) {
                    $stmt = $conn->prepare("UPDATE series SET brand_id = ?, series_name = ? WHERE series_id = ?");
                    $stmt->bind_param("isi", $brand_id, $series_name, $series_id);
                    $stmt->execute();
                    $_SESSION['toast_message'] = "Series updated successfully!";
                } else { throw new Exception("Please fill all series fields."); }
            } elseif ($type === 'model') {
                $model_id = $_POST['model_id'];
                $series_id = $_POST['series_id'];
                $model_name = trim($_POST['model_name']);
                if (!empty($model_id) && !empty($series_id) && !empty($model_name)) {
                    $stmt = $conn->prepare("UPDATE models SET series_id = ?, model_name = ? WHERE model_id = ?");
                    $stmt->bind_param("isi", $series_id, $model_name, $model_id);
                    $stmt->execute();
                    $_SESSION['toast_message'] = "Model updated successfully!";
                } else { throw new Exception("Please fill all model fields."); }
            } elseif ($type === 'color') {
                $color_id = $_POST['color_id'];
                $color_name = trim($_POST['color_name']);
                if (!empty($color_id) && !empty($color_name)) {
                    $stmt = $conn->prepare("UPDATE colors SET color_name = ? WHERE color_id = ?");
                    $stmt->bind_param("si", $color_name, $color_id);
                    $stmt->execute();
                    $_SESSION['toast_message'] = "Color updated successfully!";
                } else { throw new Exception("Please fill all color fields."); }
            } elseif ($type === 'variant') {
                $variant_id = $_POST['variant_id'];
                $model_id = $_POST['model_id'];
                $ram = trim($_POST['ram']);
                $rom = trim($_POST['rom']);
                if (!empty($variant_id) && !empty($model_id) && !empty($ram) && !empty($rom)) {
                    $stmt = $conn->prepare("UPDATE model_variants SET model_id = ?, ram = ?, rom = ? WHERE variant_id = ?");
                    $stmt->bind_param("issi", $model_id, $ram, $rom, $variant_id);
                    $stmt->execute();
                    $_SESSION['toast_message'] = "Variant updated successfully!";
                } else { throw new Exception("Please fill all variant fields."); }
            } elseif ($type === 'variant_color') {
                $variant_color_id = $_POST['variant_color_id'];
                $variant_id = $_POST['variant_id'];
                $color_id = $_POST['color_id'];
                if (!empty($variant_color_id) && !empty($variant_id) && !empty($color_id)) {
                    $stmt = $conn->prepare("UPDATE variant_colors SET variant_id = ?, color_id = ? WHERE variant_color_id = ?");
                    $stmt->bind_param("iii", $variant_id, $color_id, $variant_color_id);
                    $stmt->execute();
                    $_SESSION['toast_message'] = "Color mapping updated successfully!";
                } else { throw new Exception("Please select both a variant and a color."); }
            }
            $_SESSION['toast_type'] = "success";

        // --- DELETE ACTIONS ---
        } elseif ($action === 'delete') {
            $id = $_POST['id'];
            if (empty($id)) throw new Exception("Invalid ID for deletion.");
            
            if ($type === 'brand') {
                $stmt = $conn->prepare("DELETE FROM brands WHERE brand_id = ?");
                $_SESSION['toast_message'] = "Brand deleted successfully!";
            } elseif ($type === 'series') {
                $stmt = $conn->prepare("DELETE FROM series WHERE series_id = ?");
                $_SESSION['toast_message'] = "Series deleted successfully!";
            } elseif ($type === 'model') {
                $stmt = $conn->prepare("DELETE FROM models WHERE model_id = ?");
                $_SESSION['toast_message'] = "Model deleted successfully!";
            } elseif ($type === 'color') {
                $stmt = $conn->prepare("DELETE FROM colors WHERE color_id = ?");
                $_SESSION['toast_message'] = "Color deleted successfully!";
            } elseif ($type === 'variant') {
                $stmt = $conn->prepare("DELETE FROM model_variants WHERE variant_id = ?");
                $_SESSION['toast_message'] = "Variant deleted successfully!";
            } elseif ($type === 'variant_color') {
                $stmt = $conn->prepare("DELETE FROM variant_colors WHERE variant_color_id = ?");
                $_SESSION['toast_message'] = "Color mapping deleted successfully!";
            }
            
            if (isset($stmt)) {
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $_SESSION['toast_type'] = "success";
            }
        }
    } catch (Exception $e) {
        if (preg_match("/a foreign key constraint fails/i", $e->getMessage())) {
            $_SESSION['toast_message'] = "Error: Cannot delete. This item is being used by other records.";
        } else {
            $_SESSION['toast_message'] = "Error: " . htmlspecialchars($e->getMessage());
        }
        $_SESSION['toast_type'] = "error";
    }
    
    if (isset($stmt)) $stmt->close();
    header("Location: insert_sell_info.php");
    exit();
}

// 4. --- FETCH DATA FOR PAGE LOAD ---
$brands = []; $series = []; $models = []; $colors = []; $variants = []; $variant_colors = []; $aggregated_prices = [];

try {
    $brands_res = $conn->query("SELECT brand_id, brand_name FROM brands ORDER BY brand_name");
    if($brands_res) $brands = $brands_res->fetch_all(MYSQLI_ASSOC);

    $series_res = $conn->query("SELECT series_id, series_name, brand_id FROM series ORDER BY series_name");
    if($series_res) $series = $series_res->fetch_all(MYSQLI_ASSOC);

    $models_res = $conn->query("
        SELECT m.model_id, m.model_name, m.series_id, s.series_name, b.brand_name
        FROM models m
        JOIN series s ON m.series_id = s.series_id
        JOIN brands b ON s.brand_id = b.brand_id
        ORDER BY b.brand_name, s.series_name, m.model_name
    ");
    if($models_res) $models = $models_res->fetch_all(MYSQLI_ASSOC);

    $colors_res = $conn->query("SELECT color_id, color_name FROM colors ORDER BY color_name");
    if($colors_res) $colors = $colors_res->fetch_all(MYSQLI_ASSOC);

    $variants_res = $conn->query("
        SELECT v.variant_id, v.model_id, v.ram, v.rom, m.model_name, s.series_name, b.brand_name
        FROM model_variants v
        JOIN models m ON v.model_id = m.model_id
        JOIN series s ON m.series_id = s.series_id
        JOIN brands b ON s.brand_id = b.brand_id
        ORDER BY b.brand_name, s.series_name, m.model_name, v.ram, v.rom
    ");
    if($variants_res) $variants = $variants_res->fetch_all(MYSQLI_ASSOC);

    $vc_res = $conn->query("
        SELECT vc.variant_color_id, vc.variant_id, vc.color_id, c.color_name, m.model_name, s.series_name, b.brand_name, v.ram, v.rom
        FROM variant_colors vc
        JOIN colors c ON vc.color_id = c.color_id
        JOIN model_variants v ON vc.variant_id = v.variant_id
        JOIN models m ON v.model_id = m.model_id
        JOIN series s ON m.series_id = s.series_id
        JOIN brands b ON s.brand_id = b.brand_id
        ORDER BY b.brand_name, s.series_name, m.model_name, v.ram, v.rom, c.color_name
    ");
    if($vc_res) $variant_colors = $vc_res->fetch_all(MYSQLI_ASSOC);
    
    $prices_res = $conn->query("
        SELECT pp.variant_id, pp.min_price_adjust as min_price, pp.max_price_adjust as max_price,
               b.brand_name, s.series_name, m.model_name, mv.ram, mv.rom
        FROM phone_prices pp
        JOIN model_variants mv ON pp.variant_id = mv.variant_id
        JOIN models m ON mv.model_id = m.model_id
        JOIN series s ON m.series_id = s.series_id
        JOIN brands b ON s.brand_id = b.brand_id
        WHERE pp.condition_type = 'device_condition' AND pp.condition_value = 'Good'
        ORDER BY b.brand_name, s.series_name, m.model_name, mv.ram, mv.rom
    ");
    if($prices_res) $aggregated_prices = $prices_res->fetch_all(MYSQLI_ASSOC);

} catch (Exception $e) { }

// Lookup Maps
$brands_map = array_column($brands, 'brand_name', 'brand_id');
$series_map = []; foreach ($series as $s) { $series_map[$s['series_id']] = ($brands_map[$s['brand_id']] ?? 'N/A') . ' - ' . $s['series_name']; }
$models_map = []; foreach ($models as $m) { $models_map[$m['model_id']] = ($series_map[$m['series_id']] ?? 'N/A') . ' - ' . $m['model_name']; }
$variants_map = []; foreach ($variants as $v) { $variants_map[$v['variant_id']] = ($models_map[$v['model_id']] ?? 'N/A') . ' - ' . $v['ram'] . 'GB/' . $v['rom'] . 'GB'; }
$colors_map = array_column($colors, 'color_name', 'color_id');

// Session Toasts
if (isset($_SESSION['toast_message'])) {
    $message = $_SESSION['toast_message'];
    $message_type = $_SESSION['toast_type'];
    unset($_SESSION['toast_message'], $_SESSION['toast_type']);
}

$active_page = 'sell_info';
$admin_name = $_SESSION['admin_name'] ?? 'Administrator';

$conn->close();
ob_end_flush(); // Send output
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Manage Device Data & Prices - GadgetGo</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f6f7f9; }
        :root { --sb-width: 270px; --sb-width-collapsed: 92px; }
        .main-content { margin-left: var(--sb-width); transition: margin-left 0.3s ease; min-height: 100vh; display: flex; flex-direction: column; }
        @media (max-width: 1024px) { .main-content { margin-left: var(--sb-width-collapsed); } }
        @media (max-width: 767px) { .main-content { margin-left: 0; } .mobile-toggle { display: block; } }
        
        /* Select2 Tailwind Overrides */
        .select2-container .select2-selection--single { height: 42px; border-radius: 0.5rem; border: 1px solid #e2e8f0; background: #f8fafc; }
        .select2-container--default .select2-selection--single .select2-selection__rendered { color: #1e293b; font-weight: 500; font-size: 0.875rem; line-height: 40px; padding-left: 1rem; }
        .select2-container--default .select2-selection--single .select2-selection__arrow { height: 40px; right: 0.5rem; }
        .select2-dropdown { border: 1px solid #e2e8f0; border-radius: 0.5rem; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1); }
        .select2-search--dropdown .select2-search__field { border-radius: 0.25rem; border: 1px solid #e2e8f0; outline: none; }
        .select2-results__option--highlighted { background-color: #2563eb !important; }

        /* JS Modal/Toast states */
        .modal-overlay { opacity: 0; visibility: hidden; transition: all 0.3s; }
        .modal-overlay.show { opacity: 1; visibility: visible; }
        .modal-box { transform: scale(0.95); transition: all 0.3s; }
        .modal-overlay.show .modal-box { transform: scale(1); }
        .toast-notification { transform: translateX(120%); transition: transform 0.4s cubic-bezier(0.68, -0.55, 0.265, 1.55); }
        .toast-notification.show { transform: translateX(0); }
        
        .mobile-toggle { display: none; }
        @media (max-width: 767px) { .mobile-toggle { display: block; } }

        /* Tab Animation & Styles */
        .tab-panel { display: none; animation: fadeIn 0.3s ease; }
        .tab-panel.active { display: block; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(5px); } to { opacity: 1; transform: translateY(0); } }

        /* Hide scrollbar for tabs */
        .hide-scrollbar::-webkit-scrollbar { display: none; }
        .hide-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
        
        .tab-btn.active { background-color: #eff6ff; color: #2563eb; font-weight: 600; }
        .tab-btn { color: #64748b; font-weight: 500; }
        .tab-btn:hover:not(.active) { background-color: #f8fafc; color: #1e293b; }
    </style>
</head>
<body>

<?php if (file_exists('admin_sidebar.php')) { include 'admin_sidebar.php'; } ?>

<div class="main-content">
    <header class="bg-white/90 backdrop-blur-md border-b border-gray-200 h-16 flex items-center justify-between px-4 sm:px-8 shrink-0 z-20 sticky top-0">
        <div class="flex items-center gap-3">
            <button id="mobileSidebarBtn" class="mobile-toggle text-slate-500 hover:text-blue-600 p-2 rounded-lg bg-slate-50"><i class="fas fa-bars text-xl"></i></button>
            <h2 class="text-lg font-bold text-slate-800">Manage Device Data & Pricing</h2>
        </div>
        <div class="w-8 h-8 sm:w-10 sm:h-10 bg-gradient-to-br from-blue-600 to-indigo-600 rounded-full flex items-center justify-center text-white font-bold shadow-lg shadow-blue-200">A</div>
    </header>

    <main class="flex-1 p-4 sm:p-8">
        
        <!-- Header with Tabs and Search -->
        <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4 mb-6 border-b border-slate-200 pb-2">
            <!-- Tabs Navigation -->
            <div class="flex overflow-x-auto space-x-2 hide-scrollbar w-full xl:w-auto" id="adminTabs">
                <button class="tab-btn active px-4 py-2 rounded-lg text-sm transition-colors duration-200 flex items-center gap-2 whitespace-nowrap" data-target="brands"><i class="fas fa-tag"></i> Brands</button>
                <button class="tab-btn px-4 py-2 rounded-lg text-sm transition-colors duration-200 flex items-center gap-2 whitespace-nowrap" data-target="series"><i class="fas fa-layer-group"></i> Series</button>
                <button class="tab-btn px-4 py-2 rounded-lg text-sm transition-colors duration-200 flex items-center gap-2 whitespace-nowrap" data-target="models"><i class="fas fa-mobile-alt"></i> Models</button>
                <button class="tab-btn px-4 py-2 rounded-lg text-sm transition-colors duration-200 flex items-center gap-2 whitespace-nowrap" data-target="colors"><i class="fas fa-palette"></i> Colors</button>
                <button class="tab-btn px-4 py-2 rounded-lg text-sm transition-colors duration-200 flex items-center gap-2 whitespace-nowrap" data-target="variants"><i class="fas fa-microchip"></i> Variants</button>
                <button class="tab-btn px-4 py-2 rounded-lg text-sm transition-colors duration-200 flex items-center gap-2 whitespace-nowrap" data-target="mappings"><i class="fas fa-link"></i> Color Maps</button>
                <button class="tab-btn px-4 py-2 rounded-lg text-sm transition-colors duration-200 flex items-center gap-2 whitespace-nowrap" data-target="prices"><i class="fas fa-coins"></i> Base Prices</button>
            </div>
            
            <!-- Global Search Bar -->
            <div class="relative w-full xl:w-72 shrink-0">
                <i class="fas fa-search absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"></i>
                <input type="text" id="globalSearch" class="w-full pl-11 pr-4 py-2.5 rounded-xl border border-slate-200 bg-white focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm shadow-sm" placeholder="Search current tab...">
            </div>
        </div>

        <div class="tabs-content">

            <!-- ==== TAB 1: BRANDS ==== -->
            <div class="tab-panel active" id="tab-brands">
                <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-8">
                    <div class="xl:col-span-1">
                        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden sticky top-24">
                            <div class="p-6 border-b border-slate-100 bg-slate-50/50">
                                <h2 class="font-bold text-lg text-slate-800 flex items-center gap-2"><i class="fas fa-plus-circle text-emerald-500"></i> Add Brand</h2>
                            </div>
                            <div class="p-6">
                                <form method="POST" class="space-y-4">
                                    <input type="hidden" name="action" value="add">
                                    <input type="hidden" name="type" value="brand">
                                    <div>
                                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Brand Name</label>
                                        <input type="text" name="brand_name" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" placeholder="e.g., Apple" required>
                                    </div>
                                    <button type="submit" class="w-full bg-emerald-500 hover:bg-emerald-600 text-white font-medium py-2.5 rounded-xl transition-colors flex items-center justify-center gap-2">
                                        <i class="fas fa-save"></i> Save Brand
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div class="xl:col-span-2">
                        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
                            <div class="overflow-x-auto">
                                <table class="w-full text-left border-collapse hidden md:table">
                                    <thead>
                                        <tr class="bg-slate-50 border-b border-slate-100 text-xs uppercase tracking-wider text-slate-500 font-bold">
                                            <th class="p-4 pl-6">Brand Name</th>
                                            <th class="p-4 pr-6 text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <?php if(empty($brands)): ?>
                                            <tr><td colspan="2" class="p-8 text-center text-slate-500"><i class="fas fa-folder-open text-3xl mb-2 opacity-50"></i><p>No brands found.</p></td></tr>
                                        <?php else: foreach ($brands as $brand): ?>
                                            <tr class="hover:bg-slate-50/50 transition-colors group">
                                                <td class="p-4 pl-6">
                                                    <div class="font-medium text-slate-800"><?php echo htmlspecialchars($brand['brand_name']); ?></div>
                                                </td>
                                                <td class="p-4 pr-6">
                                                    <div class="flex items-center justify-end gap-2 opacity-100 md:opacity-0 group-hover:opacity-100 transition-opacity">
                                                        <button onclick="showUpdateBrandModal(<?php echo $brand['brand_id']; ?>, '<?php echo htmlspecialchars(addslashes($brand['brand_name'])); ?>')" class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100 flex items-center justify-center transition-colors" title="Edit"><i class="fas fa-pencil-alt text-sm"></i></button>
                                                        <button onclick="showDeleteModal('brand', <?php echo $brand['brand_id']; ?>, '<?php echo htmlspecialchars(addslashes($brand['brand_name'])); ?>')" class="w-8 h-8 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 flex items-center justify-center transition-colors" title="Delete"><i class="fas fa-trash text-sm"></i></button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; endif; ?>
                                    </tbody>
                                </table>
                                
                                <!-- Mobile Cards -->
                                <div class="md:hidden flex flex-col gap-3 p-4">
                                    <?php if(empty($brands)): ?>
                                        <div class="p-8 text-center text-slate-500"><i class="fas fa-folder-open text-3xl mb-2 opacity-50"></i><p>No brands found.</p></div>
                                    <?php else: foreach ($brands as $brand): ?>
                                        <div class="bg-white border border-slate-100 rounded-xl p-4 shadow-sm flex items-center justify-between">
                                            <div class="font-medium text-slate-800"><?php echo htmlspecialchars($brand['brand_name']); ?></div>
                                            <div class="flex gap-2">
                                                <button onclick="showUpdateBrandModal(<?php echo $brand['brand_id']; ?>, '<?php echo htmlspecialchars(addslashes($brand['brand_name'])); ?>')" class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center" title="Edit"><i class="fas fa-pencil-alt text-sm"></i></button>
                                                <button onclick="showDeleteModal('brand', <?php echo $brand['brand_id']; ?>, '<?php echo htmlspecialchars(addslashes($brand['brand_name'])); ?>')" class="w-8 h-8 rounded-lg bg-red-50 text-red-600 flex items-center justify-center" title="Delete"><i class="fas fa-trash text-sm"></i></button>
                                            </div>
                                        </div>
                                    <?php endforeach; endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ==== TAB 2: SERIES ==== -->
            <div class="tab-panel" id="tab-series">
                <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-8">
                    <div class="xl:col-span-1">
                        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden sticky top-24">
                            <div class="p-6 border-b border-slate-100 bg-slate-50/50">
                                <h2 class="font-bold text-lg text-slate-800 flex items-center gap-2"><i class="fas fa-plus-circle text-emerald-500"></i> Add Series</h2>
                            </div>
                            <div class="p-6">
                                <form method="POST" class="space-y-4">
                                    <input type="hidden" name="action" value="add">
                                    <input type="hidden" name="type" value="series">
                                    <div>
                                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Parent Brand</label>
                                        <select name="brand_id" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" required>
                                            <option value="">-- Select Brand --</option>
                                            <?php foreach ($brands as $brand): ?>
                                                <option value="<?php echo $brand['brand_id']; ?>"><?php echo htmlspecialchars($brand['brand_name']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Series Name</label>
                                        <input type="text" name="series_name" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" placeholder="e.g., Galaxy S" required>
                                    </div>
                                    <button type="submit" class="w-full bg-emerald-500 hover:bg-emerald-600 text-white font-medium py-2.5 rounded-xl transition-colors flex items-center justify-center gap-2">
                                        <i class="fas fa-save"></i> Save Series
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div class="xl:col-span-2">
                        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
                            <div class="overflow-x-auto">
                                <table class="w-full text-left border-collapse hidden md:table">
                                    <thead>
                                        <tr class="bg-slate-50 border-b border-slate-100 text-xs uppercase tracking-wider text-slate-500 font-bold">
                                            <th class="p-4 pl-6">Brand</th>
                                            <th class="p-4">Series Name</th>
                                            <th class="p-4 pr-6 text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <?php if(empty($series)): ?>
                                            <tr><td colspan="3" class="p-8 text-center text-slate-500"><i class="fas fa-folder-open text-3xl mb-2 opacity-50"></i><p>No series found.</p></td></tr>
                                        <?php else: foreach ($series as $s): ?>
                                            <tr class="hover:bg-slate-50/50 transition-colors group">
                                                <td class="p-4 pl-6">
                                                    <span class="inline-flex items-center px-2 py-1 rounded bg-slate-100 text-slate-600 text-xs font-semibold"><?php echo htmlspecialchars($brands_map[$s['brand_id']] ?? 'N/A'); ?></span>
                                                </td>
                                                <td class="p-4">
                                                    <div class="font-medium text-slate-800"><?php echo htmlspecialchars($s['series_name']); ?></div>
                                                </td>
                                                <td class="p-4 pr-6">
                                                    <div class="flex items-center justify-end gap-2 opacity-100 md:opacity-0 group-hover:opacity-100 transition-opacity">
                                                        <button onclick="showUpdateSeriesModal(<?php echo $s['series_id']; ?>, <?php echo $s['brand_id']; ?>, '<?php echo htmlspecialchars(addslashes($s['series_name'])); ?>')" class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100 flex items-center justify-center transition-colors" title="Edit"><i class="fas fa-pencil-alt text-sm"></i></button>
                                                        <button onclick="showDeleteModal('series', <?php echo $s['series_id']; ?>, '<?php echo htmlspecialchars(addslashes($s['series_name'])); ?>')" class="w-8 h-8 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 flex items-center justify-center transition-colors" title="Delete"><i class="fas fa-trash text-sm"></i></button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; endif; ?>
                                    </tbody>
                                </table>
                                
                                <!-- Mobile Cards -->
                                <div class="md:hidden flex flex-col gap-3 p-4">
                                    <?php if(empty($series)): ?>
                                        <div class="p-8 text-center text-slate-500"><i class="fas fa-folder-open text-3xl mb-2 opacity-50"></i><p>No series found.</p></div>
                                    <?php else: foreach ($series as $s): ?>
                                        <div class="bg-white border border-slate-100 rounded-xl p-4 shadow-sm flex items-center justify-between">
                                            <div>
                                                <div class="text-xs text-slate-500 mb-1"><?php echo htmlspecialchars($brands_map[$s['brand_id']] ?? 'N/A'); ?></div>
                                                <div class="font-medium text-slate-800"><?php echo htmlspecialchars($s['series_name']); ?></div>
                                            </div>
                                            <div class="flex gap-2">
                                                <button onclick="showUpdateSeriesModal(<?php echo $s['series_id']; ?>, <?php echo $s['brand_id']; ?>, '<?php echo htmlspecialchars(addslashes($s['series_name'])); ?>')" class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center" title="Edit"><i class="fas fa-pencil-alt text-sm"></i></button>
                                                <button onclick="showDeleteModal('series', <?php echo $s['series_id']; ?>, '<?php echo htmlspecialchars(addslashes($s['series_name'])); ?>')" class="w-8 h-8 rounded-lg bg-red-50 text-red-600 flex items-center justify-center" title="Delete"><i class="fas fa-trash text-sm"></i></button>
                                            </div>
                                        </div>
                                    <?php endforeach; endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ==== TAB 3: MODELS ==== -->
            <div class="tab-panel" id="tab-models">
                <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-8">
                    <div class="xl:col-span-1">
                        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden sticky top-24">
                            <div class="p-6 border-b border-slate-100 bg-slate-50/50">
                                <h2 class="font-bold text-lg text-slate-800 flex items-center gap-2"><i class="fas fa-plus-circle text-emerald-500"></i> Add Model</h2>
                            </div>
                            <div class="p-6">
                                <form method="POST" class="space-y-4">
                                    <input type="hidden" name="action" value="add">
                                    <input type="hidden" name="type" value="model">
                                    <div>
                                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Parent Series</label>
                                        <select name="series_id" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" required>
                                            <option value="">-- Select Series --</option>
                                            <?php foreach ($series_map as $id => $name): ?>
                                                <option value="<?php echo $id; ?>"><?php echo htmlspecialchars($name); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Model Name</label>
                                        <input type="text" name="model_name" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" placeholder="e.g., iPhone 14 Pro" required>
                                    </div>
                                    <button type="submit" class="w-full bg-emerald-500 hover:bg-emerald-600 text-white font-medium py-2.5 rounded-xl transition-colors flex items-center justify-center gap-2">
                                        <i class="fas fa-save"></i> Save Model
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div class="xl:col-span-2">
                        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
                            <div class="overflow-x-auto">
                                <table class="w-full text-left border-collapse hidden md:table">
                                    <thead>
                                        <tr class="bg-slate-50 border-b border-slate-100 text-xs uppercase tracking-wider text-slate-500 font-bold">
                                            <th class="p-4 pl-6">Series Path</th>
                                            <th class="p-4">Model Name</th>
                                            <th class="p-4 pr-6 text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <?php if(empty($models)): ?>
                                            <tr><td colspan="3" class="p-8 text-center text-slate-500"><i class="fas fa-folder-open text-3xl mb-2 opacity-50"></i><p>No models found.</p></td></tr>
                                        <?php else: foreach ($models as $model): ?>
                                            <tr class="hover:bg-slate-50/50 transition-colors group">
                                                <td class="p-4 pl-6">
                                                    <span class="inline-flex items-center px-2 py-1 rounded bg-slate-100 text-slate-600 text-xs font-semibold"><?php echo htmlspecialchars($series_map[$model['series_id']] ?? 'N/A'); ?></span>
                                                </td>
                                                <td class="p-4">
                                                    <div class="font-medium text-slate-800"><?php echo htmlspecialchars($model['model_name']); ?></div>
                                                </td>
                                                <td class="p-4 pr-6">
                                                    <div class="flex items-center justify-end gap-2 opacity-100 md:opacity-0 group-hover:opacity-100 transition-opacity">
                                                        <button onclick="showUpdateModelModal(<?php echo $model['model_id']; ?>, <?php echo $model['series_id']; ?>, '<?php echo htmlspecialchars(addslashes($model['model_name'])); ?>')" class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100 flex items-center justify-center transition-colors" title="Edit"><i class="fas fa-pencil-alt text-sm"></i></button>
                                                        <button onclick="showDeleteModal('model', <?php echo $model['model_id']; ?>, '<?php echo htmlspecialchars(addslashes($model['model_name'])); ?>')" class="w-8 h-8 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 flex items-center justify-center transition-colors" title="Delete"><i class="fas fa-trash text-sm"></i></button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; endif; ?>
                                    </tbody>
                                </table>
                                
                                <!-- Mobile Cards -->
                                <div class="md:hidden flex flex-col gap-3 p-4">
                                    <?php if(empty($models)): ?>
                                        <div class="p-8 text-center text-slate-500"><i class="fas fa-folder-open text-3xl mb-2 opacity-50"></i><p>No models found.</p></div>
                                    <?php else: foreach ($models as $model): ?>
                                        <div class="bg-white border border-slate-100 rounded-xl p-4 shadow-sm flex items-center justify-between">
                                            <div>
                                                <div class="text-xs text-slate-500 mb-1"><?php echo htmlspecialchars($series_map[$model['series_id']] ?? 'N/A'); ?></div>
                                                <div class="font-medium text-slate-800"><?php echo htmlspecialchars($model['model_name']); ?></div>
                                            </div>
                                            <div class="flex gap-2">
                                                <button onclick="showUpdateModelModal(<?php echo $model['model_id']; ?>, <?php echo $model['series_id']; ?>, '<?php echo htmlspecialchars(addslashes($model['model_name'])); ?>')" class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center" title="Edit"><i class="fas fa-pencil-alt text-sm"></i></button>
                                                <button onclick="showDeleteModal('model', <?php echo $model['model_id']; ?>, '<?php echo htmlspecialchars(addslashes($model['model_name'])); ?>')" class="w-8 h-8 rounded-lg bg-red-50 text-red-600 flex items-center justify-center" title="Delete"><i class="fas fa-trash text-sm"></i></button>
                                            </div>
                                        </div>
                                    <?php endforeach; endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ==== TAB 4: COLORS ==== -->
            <div class="tab-panel" id="tab-colors">
                <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-8">
                    <div class="xl:col-span-1">
                        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden sticky top-24">
                            <div class="p-6 border-b border-slate-100 bg-slate-50/50">
                                <h2 class="font-bold text-lg text-slate-800 flex items-center gap-2"><i class="fas fa-plus-circle text-emerald-500"></i> Add Color</h2>
                            </div>
                            <div class="p-6">
                                <form method="POST" class="space-y-4">
                                    <input type="hidden" name="action" value="add">
                                    <input type="hidden" name="type" value="color">
                                    <div>
                                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Color Name</label>
                                        <input type="text" name="color_name" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" placeholder="e.g., Midnight Black" required>
                                    </div>
                                    <button type="submit" class="w-full bg-emerald-500 hover:bg-emerald-600 text-white font-medium py-2.5 rounded-xl transition-colors flex items-center justify-center gap-2">
                                        <i class="fas fa-save"></i> Save Color
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div class="xl:col-span-2">
                        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
                            <div class="overflow-x-auto">
                                <table class="w-full text-left border-collapse hidden md:table">
                                    <thead>
                                        <tr class="bg-slate-50 border-b border-slate-100 text-xs uppercase tracking-wider text-slate-500 font-bold">
                                            <th class="p-4 pl-6">Color Name</th>
                                            <th class="p-4 pr-6 text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <?php if(empty($colors)): ?>
                                            <tr><td colspan="2" class="p-8 text-center text-slate-500"><i class="fas fa-folder-open text-3xl mb-2 opacity-50"></i><p>No colors found.</p></td></tr>
                                        <?php else: foreach ($colors as $color): ?>
                                            <tr class="hover:bg-slate-50/50 transition-colors group">
                                                <td class="p-4 pl-6">
                                                    <span class="inline-flex items-center px-2 py-1 rounded bg-slate-100 text-slate-700 text-xs font-semibold gap-2"><i class="fas fa-circle text-[10px]"></i> <?php echo htmlspecialchars($color['color_name']); ?></span>
                                                </td>
                                                <td class="p-4 pr-6">
                                                    <div class="flex items-center justify-end gap-2 opacity-100 md:opacity-0 group-hover:opacity-100 transition-opacity">
                                                        <button onclick="showUpdateColorModal(<?php echo $color['color_id']; ?>, '<?php echo htmlspecialchars(addslashes($color['color_name'])); ?>')" class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100 flex items-center justify-center transition-colors" title="Edit"><i class="fas fa-pencil-alt text-sm"></i></button>
                                                        <button onclick="showDeleteModal('color', <?php echo $color['color_id']; ?>, '<?php echo htmlspecialchars(addslashes($color['color_name'])); ?>')" class="w-8 h-8 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 flex items-center justify-center transition-colors" title="Delete"><i class="fas fa-trash text-sm"></i></button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; endif; ?>
                                    </tbody>
                                </table>
                                
                                <!-- Mobile Cards -->
                                <div class="md:hidden flex flex-col gap-3 p-4">
                                    <?php if(empty($colors)): ?>
                                        <div class="p-8 text-center text-slate-500"><i class="fas fa-folder-open text-3xl mb-2 opacity-50"></i><p>No colors found.</p></div>
                                    <?php else: foreach ($colors as $color): ?>
                                        <div class="bg-white border border-slate-100 rounded-xl p-4 shadow-sm flex items-center justify-between">
                                            <span class="inline-flex items-center px-2 py-1 rounded bg-slate-100 text-slate-700 text-xs font-semibold gap-2"><i class="fas fa-circle text-[10px]"></i> <?php echo htmlspecialchars($color['color_name']); ?></span>
                                            <div class="flex gap-2">
                                                <button onclick="showUpdateColorModal(<?php echo $color['color_id']; ?>, '<?php echo htmlspecialchars(addslashes($color['color_name'])); ?>')" class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center" title="Edit"><i class="fas fa-pencil-alt text-sm"></i></button>
                                                <button onclick="showDeleteModal('color', <?php echo $color['color_id']; ?>, '<?php echo htmlspecialchars(addslashes($color['color_name'])); ?>')" class="w-8 h-8 rounded-lg bg-red-50 text-red-600 flex items-center justify-center" title="Delete"><i class="fas fa-trash text-sm"></i></button>
                                            </div>
                                        </div>
                                    <?php endforeach; endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ==== TAB 5: VARIANTS ==== -->
            <div class="tab-panel" id="tab-variants">
                <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-8">
                    <div class="xl:col-span-1">
                        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden sticky top-24">
                            <div class="p-6 border-b border-slate-100 bg-slate-50/50">
                                <h2 class="font-bold text-lg text-slate-800 flex items-center gap-2"><i class="fas fa-plus-circle text-emerald-500"></i> Add Variant</h2>
                            </div>
                            <div class="p-6">
                                <form method="POST" class="space-y-4">
                                    <input type="hidden" name="action" value="add">
                                    <input type="hidden" name="type" value="variant">
                                    <div>
                                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Parent Model</label>
                                        <select name="model_id" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" required>
                                            <option value="">-- Select Model --</option>
                                            <?php foreach ($models_map as $id => $name): ?>
                                                <option value="<?php echo $id; ?>"><?php echo htmlspecialchars($name); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">RAM</label>
                                            <input type="number" name="ram" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" placeholder="8" required>
                                        </div>
                                        <div>
                                            <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Storage</label>
                                            <input type="number" name="rom" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" placeholder="256" required>
                                        </div>
                                    </div>
                                    <button type="submit" class="w-full bg-emerald-500 hover:bg-emerald-600 text-white font-medium py-2.5 rounded-xl transition-colors flex items-center justify-center gap-2">
                                        <i class="fas fa-save"></i> Save Variant
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div class="xl:col-span-2">
                        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
                            <div class="overflow-x-auto">
                                <table class="w-full text-left border-collapse hidden md:table">
                                    <thead>
                                        <tr class="bg-slate-50 border-b border-slate-100 text-xs uppercase tracking-wider text-slate-500 font-bold">
                                            <th class="p-4 pl-6">Context</th>
                                            <th class="p-4">RAM</th>
                                            <th class="p-4">Storage</th>
                                            <th class="p-4 pr-6 text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <?php if(empty($variants)): ?>
                                            <tr><td colspan="4" class="p-8 text-center text-slate-500"><i class="fas fa-folder-open text-3xl mb-2 opacity-50"></i><p>No variants found.</p></td></tr>
                                        <?php else: foreach ($variants as $variant): ?>
                                            <tr class="hover:bg-slate-50/50 transition-colors group">
                                                <td class="p-4 pl-6">
                                                    <div class="text-xs text-slate-500"><?php echo htmlspecialchars($models_map[$variant['model_id']] ?? 'N/A'); ?></div>
                                                </td>
                                                <td class="p-4">
                                                    <span class="inline-flex items-center px-2 py-1 rounded bg-blue-50 text-blue-600 text-xs font-semibold"><?php echo htmlspecialchars($variant['ram']); ?></span>
                                                </td>
                                                <td class="p-4">
                                                    <span class="inline-flex items-center px-2 py-1 rounded bg-slate-100 text-slate-600 text-xs font-semibold"><?php echo htmlspecialchars($variant['rom']); ?></span>
                                                </td>
                                                <td class="p-4 pr-6">
                                                    <div class="flex items-center justify-end gap-2 opacity-100 md:opacity-0 group-hover:opacity-100 transition-opacity">
                                                        <button onclick="showUpdateVariantModal(<?php echo $variant['variant_id']; ?>, <?php echo $variant['model_id']; ?>, '<?php echo htmlspecialchars($variant['ram']); ?>', '<?php echo htmlspecialchars($variant['rom']); ?>')" class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100 flex items-center justify-center transition-colors" title="Edit"><i class="fas fa-pencil-alt text-sm"></i></button>
                                                        <button onclick="showDeleteModal('variant', <?php echo $variant['variant_id']; ?>, '<?php echo htmlspecialchars(addslashes($variants_map[$variant['variant_id']])); ?>')" class="w-8 h-8 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 flex items-center justify-center transition-colors" title="Delete"><i class="fas fa-trash text-sm"></i></button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; endif; ?>
                                    </tbody>
                                </table>
                                
                                <!-- Mobile Cards -->
                                <div class="md:hidden flex flex-col gap-3 p-4">
                                    <?php if(empty($variants)): ?>
                                        <div class="p-8 text-center text-slate-500"><i class="fas fa-folder-open text-3xl mb-2 opacity-50"></i><p>No variants found.</p></div>
                                    <?php else: foreach ($variants as $variant): ?>
                                        <div class="bg-white border border-slate-100 rounded-xl p-4 shadow-sm flex items-center justify-between">
                                            <div>
                                                <div class="text-[10px] text-slate-500 mb-1 leading-tight"><?php echo htmlspecialchars($models_map[$variant['model_id']] ?? 'N/A'); ?></div>
                                                <div class="flex gap-2">
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded bg-blue-50 text-blue-600 text-[10px] font-semibold">RAM: <?php echo htmlspecialchars($variant['ram']); ?></span>
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-semibold">ROM: <?php echo htmlspecialchars($variant['rom']); ?></span>
                                                </div>
                                            </div>
                                            <div class="flex gap-2 shrink-0">
                                                <button onclick="showUpdateVariantModal(<?php echo $variant['variant_id']; ?>, <?php echo $variant['model_id']; ?>, '<?php echo htmlspecialchars($variant['ram']); ?>', '<?php echo htmlspecialchars($variant['rom']); ?>')" class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center" title="Edit"><i class="fas fa-pencil-alt text-sm"></i></button>
                                                <button onclick="showDeleteModal('variant', <?php echo $variant['variant_id']; ?>, '<?php echo htmlspecialchars(addslashes($variants_map[$variant['variant_id']])); ?>')" class="w-8 h-8 rounded-lg bg-red-50 text-red-600 flex items-center justify-center" title="Delete"><i class="fas fa-trash text-sm"></i></button>
                                            </div>
                                        </div>
                                    <?php endforeach; endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ==== TAB 6: VARIANT COLORS ==== -->
            <div class="tab-panel" id="tab-mappings">
                <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-8">
                    <div class="xl:col-span-1">
                        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden sticky top-24">
                            <div class="p-6 border-b border-slate-100 bg-slate-50/50">
                                <h2 class="font-bold text-lg text-slate-800 flex items-center gap-2"><i class="fas fa-plus-circle text-emerald-500"></i> Map Color</h2>
                            </div>
                            <div class="p-6">
                                <form method="POST" class="space-y-4">
                                    <input type="hidden" name="action" value="add">
                                    <input type="hidden" name="type" value="variant_color">
                                    <div>
                                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Variant (Model + Specs)</label>
                                        <select name="variant_id" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" required>
                                            <option value="">-- Select Variant --</option>
                                            <?php foreach ($variants_map as $id => $name): ?>
                                                <option value="<?php echo $id; ?>"><?php echo htmlspecialchars($name); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Available Color</label>
                                        <select name="color_id" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" required>
                                            <option value="">-- Select Color --</option>
                                            <?php foreach ($colors as $color): ?>
                                                <option value="<?php echo $color['color_id']; ?>"><?php echo htmlspecialchars($color['color_name']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <button type="submit" class="w-full bg-emerald-500 hover:bg-emerald-600 text-white font-medium py-2.5 rounded-xl transition-colors flex items-center justify-center gap-2">
                                        <i class="fas fa-link"></i> Map Color
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div class="xl:col-span-2">
                        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
                            <div class="overflow-x-auto">
                                <table class="w-full text-left border-collapse hidden md:table">
                                    <thead>
                                        <tr class="bg-slate-50 border-b border-slate-100 text-xs uppercase tracking-wider text-slate-500 font-bold">
                                            <th class="p-4 pl-6">Variant Context</th>
                                            <th class="p-4">Color</th>
                                            <th class="p-4 pr-6 text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <?php if(empty($variant_colors)): ?>
                                            <tr><td colspan="3" class="p-8 text-center text-slate-500"><i class="fas fa-folder-open text-3xl mb-2 opacity-50"></i><p>No mappings found.</p></td></tr>
                                        <?php else: foreach ($variant_colors as $vc): ?>
                                            <tr class="hover:bg-slate-50/50 transition-colors group">
                                                <td class="p-4 pl-6">
                                                    <div class="text-xs text-slate-500"><?php echo htmlspecialchars($variants_map[$vc['variant_id']] ?? 'N/A'); ?></div>
                                                </td>
                                                <td class="p-4">
                                                    <span class="inline-flex items-center px-2 py-1 rounded bg-slate-100 text-slate-700 text-xs font-semibold gap-2"><i class="fas fa-circle text-[8px]"></i> <?php echo htmlspecialchars($colors_map[$vc['color_id']] ?? 'N/A'); ?></span>
                                                </td>
                                                <td class="p-4 pr-6">
                                                    <div class="flex items-center justify-end gap-2 opacity-100 md:opacity-0 group-hover:opacity-100 transition-opacity">
                                                        <button onclick="showUpdateVariantColorModal(<?php echo $vc['variant_color_id']; ?>, <?php echo $vc['variant_id']; ?>, <?php echo $vc['color_id']; ?>)" class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100 flex items-center justify-center transition-colors" title="Edit"><i class="fas fa-pencil-alt text-sm"></i></button>
                                                        <button onclick="showDeleteModal('variant_color', <?php echo $vc['variant_color_id']; ?>, 'mapping')" class="w-8 h-8 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 flex items-center justify-center transition-colors" title="Delete"><i class="fas fa-unlink text-sm"></i></button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; endif; ?>
                                    </tbody>
                                </table>
                                
                                <!-- Mobile Cards -->
                                <div class="md:hidden flex flex-col gap-3 p-4">
                                    <?php if(empty($variant_colors)): ?>
                                        <div class="p-8 text-center text-slate-500"><i class="fas fa-folder-open text-3xl mb-2 opacity-50"></i><p>No mappings found.</p></div>
                                    <?php else: foreach ($variant_colors as $vc): ?>
                                        <div class="bg-white border border-slate-100 rounded-xl p-4 shadow-sm flex items-center justify-between">
                                            <div>
                                                <div class="text-[10px] text-slate-500 mb-1 leading-tight"><?php echo htmlspecialchars($variants_map[$vc['variant_id']] ?? 'N/A'); ?></div>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-semibold gap-1"><i class="fas fa-circle text-[6px]"></i> <?php echo htmlspecialchars($colors_map[$vc['color_id']] ?? 'N/A'); ?></span>
                                            </div>
                                            <div class="flex gap-2 shrink-0">
                                                <button onclick="showUpdateVariantColorModal(<?php echo $vc['variant_color_id']; ?>, <?php echo $vc['variant_id']; ?>, <?php echo $vc['color_id']; ?>)" class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center" title="Edit"><i class="fas fa-pencil-alt text-sm"></i></button>
                                                <button onclick="showDeleteModal('variant_color', <?php echo $vc['variant_color_id']; ?>, 'mapping')" class="w-8 h-8 rounded-lg bg-red-50 text-red-600 flex items-center justify-center" title="Delete"><i class="fas fa-unlink text-sm"></i></button>
                                            </div>
                                        </div>
                                    <?php endforeach; endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ==== TAB 7: BASE PRICES ==== -->
            <div class="tab-panel" id="tab-prices">
                <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-8">
                    <div class="xl:col-span-1">
                        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden sticky top-24">
                            <div class="p-6 border-b border-slate-100 bg-slate-50/50">
                                <h2 class="font-bold text-lg text-slate-800 flex items-center gap-2"><i class="fas fa-tags text-blue-600"></i> Set Base Price</h2>
                            </div>
                            <div class="p-6">
                                <form id="priceForm" class="space-y-4">
                                    <input type="hidden" name="action" id="formAction" value="set_prices">
                                    <input type="hidden" name="variant_id" id="formVariantId" value="">
                                    
                                    <div>
                                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">1. Brand</label>
                                        <select id="admin_brand" class="w-full">
                                            <option value="">-- Select Brand --</option>
                                            <?php foreach ($brands as $brand): ?>
                                                <option value="<?php echo htmlspecialchars($brand['brand_id']); ?>"><?php echo htmlspecialchars($brand['brand_name']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">2. Series</label>
                                        <select id="admin_series" class="w-full" disabled><option value="">-- Select Brand First --</option></select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">3. Model</label>
                                        <select id="admin_model" class="w-full" disabled><option value="">-- Select Series First --</option></select>
                                    </div>
                                    <div class="pb-4 border-b border-slate-100">
                                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">4. Variant</label>
                                        <select id="admin_variant" class="w-full" disabled><option value="">-- Select Model First --</option></select>
                                    </div>
                                    
                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Min Base (₹)</label>
                                            <input type="number" name="base_min" id="base_min" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" placeholder="10000" step="0.01" min="0" required>
                                        </div>
                                        <div>
                                            <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Max Base (₹)</label>
                                            <input type="number" name="base_max" id="base_max" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" placeholder="15000" step="0.01" min="0" required>
                                        </div>
                                    </div>
                                    <div class="pt-2">
                                        <button type="submit" id="submitButton" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium py-2.5 rounded-xl transition-colors flex items-center justify-center gap-2">
                                            <i class="fas fa-save"></i> <span>Save Price Matrix</span>
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div class="xl:col-span-2">
                        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
                            <div class="overflow-x-auto">
                                <table class="w-full text-left border-collapse hidden md:table">
                                    <thead>
                                        <tr class="bg-slate-50 border-b border-slate-100 text-xs uppercase tracking-wider text-slate-500 font-bold">
                                            <th class="p-4 pl-6">Device Context</th>
                                            <th class="p-4">Spec</th>
                                            <th class="p-4">Min (Good)</th>
                                            <th class="p-4">Max (Good)</th>
                                            <th class="p-4 pr-6 text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <?php if(empty($aggregated_prices)): ?>
                                            <tr><td colspan="5" class="p-8 text-center text-slate-500"><i class="fas fa-folder-open text-3xl mb-2 opacity-50"></i><p>No prices mapped yet.</p></td></tr>
                                        <?php else: foreach ($aggregated_prices as $row): ?>
                                            <tr class="hover:bg-slate-50/50 transition-colors group">
                                                <td class="p-4 pl-6">
                                                    <div class="font-bold text-slate-800"><?php echo htmlspecialchars($row['brand_name'] . ' ' . $row['series_name'] . ' ' . $row['model_name']); ?></div>
                                                </td>
                                                <td class="p-4">
                                                    <span class="inline-flex items-center px-2 py-1 rounded bg-slate-100 text-slate-600 text-xs font-semibold"><?php echo htmlspecialchars($row['ram'] . ' / ' . $row['rom']); ?></span>
                                                </td>
                                                <td class="p-4 text-slate-700 font-medium">₹<?php echo number_format($row['min_price'], 2); ?></td>
                                                <td class="p-4 text-slate-700 font-medium">₹<?php echo number_format($row['max_price'], 2); ?></td>
                                                <td class="p-4 pr-6">
                                                    <div class="flex items-center justify-end gap-2 opacity-100 md:opacity-0 group-hover:opacity-100 transition-opacity">
                                                        <button onclick="showUpdatePriceModal(<?php echo $row['variant_id']; ?>, <?php echo $row['min_price']; ?>, <?php echo $row['max_price']; ?>)" class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100 flex items-center justify-center transition-colors" title="Edit Price"><i class="fas fa-pencil-alt text-sm"></i></button>
                                                        <button onclick="showDeleteModal('prices', <?php echo $row['variant_id']; ?>, '<?php echo htmlspecialchars(addslashes($row['model_name'] . ' ' . $row['ram'] . '/' . $row['rom'])); ?>')" class="w-8 h-8 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 flex items-center justify-center transition-colors" title="Delete Prices"><i class="fas fa-trash text-sm"></i></button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; endif; ?>
                                    </tbody>
                                </table>
                                
                                <!-- Mobile Cards -->
                                <div class="md:hidden flex flex-col gap-3 p-4">
                                    <?php if(empty($aggregated_prices)): ?>
                                        <div class="p-8 text-center text-slate-500"><i class="fas fa-folder-open text-3xl mb-2 opacity-50"></i><p>No prices mapped yet.</p></div>
                                    <?php else: foreach ($aggregated_prices as $row): ?>
                                        <div class="bg-white border border-slate-100 rounded-xl p-4 shadow-sm relative">
                                            <div class="font-bold text-slate-800 text-sm mb-1 pr-16"><?php echo htmlspecialchars($row['brand_name'] . ' ' . $row['series_name'] . ' ' . $row['model_name']); ?></div>
                                            <div class="mb-2">
                                                <span class="inline-flex items-center px-2 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-semibold"><?php echo htmlspecialchars($row['ram'] . ' / ' . $row['rom']); ?></span>
                                            </div>
                                            <div class="flex items-center justify-between mt-3 pt-3 border-t border-slate-50">
                                                <div class="text-xs">
                                                    <span class="text-slate-400 block mb-0.5">Min (Good)</span>
                                                    <span class="font-medium text-slate-700">₹<?php echo number_format($row['min_price'], 2); ?></span>
                                                </div>
                                                <div class="text-xs text-right">
                                                    <span class="text-slate-400 block mb-0.5">Max (Good)</span>
                                                    <span class="font-medium text-slate-700">₹<?php echo number_format($row['max_price'], 2); ?></span>
                                                </div>
                                            </div>
                                            <div class="absolute top-4 right-4 flex gap-2">
                                                <button onclick="showUpdatePriceModal(<?php echo $row['variant_id']; ?>, <?php echo $row['min_price']; ?>, <?php echo $row['max_price']; ?>)" class="w-7 h-7 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center" title="Edit Price"><i class="fas fa-pencil-alt text-xs"></i></button>
                                                <button onclick="showDeleteModal('prices', <?php echo $row['variant_id']; ?>, '<?php echo htmlspecialchars(addslashes($row['model_name'] . ' ' . $row['ram'] . '/' . $row['rom'])); ?>')" class="w-7 h-7 rounded-lg bg-red-50 text-red-600 flex items-center justify-center" title="Delete Prices"><i class="fas fa-trash text-xs"></i></button>
                                            </div>
                                        </div>
                                    <?php endforeach; endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div> <!-- /tabs-content -->
    </main>
</div>

<!-- ==== MODALS SECTION ==== -->
<div class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-[100] modal-overlay flex items-center justify-center p-4" id="confirmActionModal">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md modal-box overflow-hidden">
        <div class="p-6 text-center">
            <div class="w-16 h-16 bg-blue-50 text-blue-500 rounded-full flex items-center justify-center mx-auto mb-4">
                <i class="fas fa-question-circle text-3xl"></i>
            </div>
            <h3 class="text-xl font-bold text-slate-800 mb-2" id="confirmActionTitle">Confirm Action</h3>
            <p class="text-slate-500" id="confirmActionText">Are you sure you want to proceed?</p>
        </div>
        <div class="p-4 bg-slate-50 flex gap-3 justify-end">
            <button type="button" class="px-5 py-2.5 rounded-xl font-medium text-slate-600 hover:bg-slate-200 transition-colors" onclick="closeModal('confirmActionModal')">Cancel</button>
            <button type="button" class="px-5 py-2.5 rounded-xl font-medium bg-blue-600 text-white hover:bg-blue-700 transition-colors flex items-center gap-2" id="confirmActionBtn"><i class="fas fa-check"></i> Yes, Proceed</button>
        </div>
    </div>
</div>

<div class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-[90] modal-overlay flex items-center justify-center p-4" id="deleteModal">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md modal-box overflow-hidden">
        <form method="POST" id="deleteForm">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="type" id="deleteType">
            <input type="hidden" name="id" id="deleteId">
            <div class="p-6 text-center">
                <div class="w-16 h-16 bg-red-50 text-red-500 rounded-full flex items-center justify-center mx-auto mb-4">
                    <i class="fas fa-exclamation-triangle text-3xl"></i>
                </div>
                <h3 class="text-xl font-bold text-slate-800 mb-2">Confirm Deletion</h3>
                <p class="text-slate-500" id="modalText">Are you sure you want to delete this item?</p>
            </div>
            <div class="p-4 bg-slate-50 flex gap-3 justify-end">
                <button type="button" class="px-5 py-2.5 rounded-xl font-medium text-slate-600 hover:bg-slate-200 transition-colors" onclick="closeModal('deleteModal')">Cancel</button>
                <button type="submit" class="px-5 py-2.5 rounded-xl font-medium bg-red-500 text-white hover:bg-red-600 transition-colors flex items-center gap-2"><i class="fas fa-trash"></i> Delete</button>
            </div>
        </form>
    </div>
</div>

<div class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-[90] modal-overlay flex items-center justify-center p-4" id="updatePriceModal">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md modal-box overflow-hidden">
        <form id="updatePriceForm">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-blue-50 text-blue-600 flex items-center justify-center"><i class="fas fa-coins text-lg"></i></div>
                <h3 class="text-lg font-bold text-slate-800">Quick Edit Price</h3>
            </div>
            <div class="p-6">
                <input type="hidden" name="action" value="update_prices">
                <input type="hidden" name="variant_id" id="update_price_variant_id">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Min (₹)</label>
                        <input type="number" name="base_min" id="update_price_min" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" step="0.01" required>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Max (₹)</label>
                        <input type="number" name="base_max" id="update_price_max" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" step="0.01" required>
                    </div>
                </div>
            </div>
            <div class="p-4 bg-slate-50 flex gap-3 justify-end">
                <button type="button" class="px-5 py-2.5 rounded-xl font-medium text-slate-600 hover:bg-slate-200 transition-colors" onclick="closeModal('updatePriceModal')">Cancel</button>
                <button type="submit" class="px-5 py-2.5 rounded-xl font-medium bg-blue-600 text-white hover:bg-blue-700 transition-colors"><i class="fas fa-save mr-2"></i> Save Changes</button>
            </div>
        </form>
    </div>
</div>

<div class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-[90] modal-overlay flex items-center justify-center p-4" id="updateBrandModal">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md modal-box overflow-hidden">
        <form method="POST">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-blue-50 text-blue-600 flex items-center justify-center"><i class="fas fa-pen"></i></div>
                <h3 class="text-lg font-bold text-slate-800">Edit Brand</h3>
            </div>
            <div class="p-6">
                <input type="hidden" name="action" value="update"><input type="hidden" name="type" value="brand"><input type="hidden" name="brand_id" id="update_brand_id_input">
                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Brand Name</label>
                    <input type="text" id="update_brand_name_input" name="brand_name" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" required>
                </div>
            </div>
            <div class="p-4 bg-slate-50 flex gap-3 justify-end">
                <button type="button" class="px-5 py-2.5 rounded-xl font-medium text-slate-600 hover:bg-slate-200 transition-colors" onclick="closeModal('updateBrandModal')">Cancel</button>
                <button type="submit" class="px-5 py-2.5 rounded-xl font-medium bg-blue-600 text-white hover:bg-blue-700 transition-colors">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<div class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-[90] modal-overlay flex items-center justify-center p-4" id="updateSeriesModal">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md modal-box overflow-hidden">
        <form method="POST">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-blue-50 text-blue-600 flex items-center justify-center"><i class="fas fa-pen"></i></div>
                <h3 class="text-lg font-bold text-slate-800">Edit Series</h3>
            </div>
            <div class="p-6 space-y-4">
                <input type="hidden" name="action" value="update"><input type="hidden" name="type" value="series"><input type="hidden" name="series_id" id="update_series_id_input">
                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Parent Brand</label>
                    <select id="update_series_brand_id_input" name="brand_id" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" required>
                        <?php foreach ($brands as $brand): ?><option value="<?php echo $brand['brand_id']; ?>"><?php echo htmlspecialchars($brand['brand_name']); ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Series Name</label>
                    <input type="text" id="update_series_name_input" name="series_name" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" required>
                </div>
            </div>
            <div class="p-4 bg-slate-50 flex gap-3 justify-end">
                <button type="button" class="px-5 py-2.5 rounded-xl font-medium text-slate-600 hover:bg-slate-200 transition-colors" onclick="closeModal('updateSeriesModal')">Cancel</button>
                <button type="submit" class="px-5 py-2.5 rounded-xl font-medium bg-blue-600 text-white hover:bg-blue-700 transition-colors">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<div class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-[90] modal-overlay flex items-center justify-center p-4" id="updateModelModal">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md modal-box overflow-hidden">
        <form method="POST">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-blue-50 text-blue-600 flex items-center justify-center"><i class="fas fa-pen"></i></div>
                <h3 class="text-lg font-bold text-slate-800">Edit Model</h3>
            </div>
            <div class="p-6 space-y-4">
                <input type="hidden" name="action" value="update"><input type="hidden" name="type" value="model"><input type="hidden" name="model_id" id="update_model_id_input">
                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Parent Series</label>
                    <select id="update_model_series_id_input" name="series_id" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" required>
                        <?php foreach ($series_map as $id => $name): ?><option value="<?php echo $id; ?>"><?php echo htmlspecialchars($name); ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Model Name</label>
                    <input type="text" id="update_model_name_input" name="model_name" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" required>
                </div>
            </div>
            <div class="p-4 bg-slate-50 flex gap-3 justify-end">
                <button type="button" class="px-5 py-2.5 rounded-xl font-medium text-slate-600 hover:bg-slate-200 transition-colors" onclick="closeModal('updateModelModal')">Cancel</button>
                <button type="submit" class="px-5 py-2.5 rounded-xl font-medium bg-blue-600 text-white hover:bg-blue-700 transition-colors">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<div class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-[90] modal-overlay flex items-center justify-center p-4" id="updateColorModal">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md modal-box overflow-hidden">
        <form method="POST">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-blue-50 text-blue-600 flex items-center justify-center"><i class="fas fa-pen"></i></div>
                <h3 class="text-lg font-bold text-slate-800">Edit Color</h3>
            </div>
            <div class="p-6">
                <input type="hidden" name="action" value="update"><input type="hidden" name="type" value="color"><input type="hidden" name="color_id" id="update_color_id_input">
                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Color Name</label>
                    <input type="text" id="update_color_name_input" name="color_name" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" required>
                </div>
            </div>
            <div class="p-4 bg-slate-50 flex gap-3 justify-end">
                <button type="button" class="px-5 py-2.5 rounded-xl font-medium text-slate-600 hover:bg-slate-200 transition-colors" onclick="closeModal('updateColorModal')">Cancel</button>
                <button type="submit" class="px-5 py-2.5 rounded-xl font-medium bg-blue-600 text-white hover:bg-blue-700 transition-colors">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<div class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-[90] modal-overlay flex items-center justify-center p-4" id="updateVariantModal">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md modal-box overflow-hidden">
        <form method="POST">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-blue-50 text-blue-600 flex items-center justify-center"><i class="fas fa-pen"></i></div>
                <h3 class="text-lg font-bold text-slate-800">Edit Variant</h3>
            </div>
            <div class="p-6 space-y-4">
                <input type="hidden" name="action" value="update"><input type="hidden" name="type" value="variant"><input type="hidden" name="variant_id" id="update_variant_id_input">
                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Parent Model</label>
                    <select id="update_variant_model_id_input" name="model_id" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" required>
                        <?php foreach ($models_map as $id => $name): ?><option value="<?php echo $id; ?>"><?php echo htmlspecialchars($name); ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">RAM</label>
                        <input type="number" id="update_variant_ram_input" name="ram" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" required>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Storage</label>
                        <input type="number" id="update_variant_rom_input" name="rom" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" required>
                    </div>
                </div>
            </div>
            <div class="p-4 bg-slate-50 flex gap-3 justify-end">
                <button type="button" class="px-5 py-2.5 rounded-xl font-medium text-slate-600 hover:bg-slate-200 transition-colors" onclick="closeModal('updateVariantModal')">Cancel</button>
                <button type="submit" class="px-5 py-2.5 rounded-xl font-medium bg-blue-600 text-white hover:bg-blue-700 transition-colors">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<div class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-[90] modal-overlay flex items-center justify-center p-4" id="updateVariantColorModal">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md modal-box overflow-hidden">
        <form method="POST">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-blue-50 text-blue-600 flex items-center justify-center"><i class="fas fa-pen"></i></div>
                <h3 class="text-lg font-bold text-slate-800">Edit Mapping</h3>
            </div>
            <div class="p-6 space-y-4">
                <input type="hidden" name="action" value="update"><input type="hidden" name="type" value="variant_color"><input type="hidden" name="variant_color_id" id="update_variant_color_id_input">
                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Variant</label>
                    <select id="update_variant_color_variant_id_input" name="variant_id" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" required>
                        <?php foreach ($variants_map as $id => $name): ?><option value="<?php echo $id; ?>"><?php echo htmlspecialchars($name); ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Color</label>
                    <select id="update_variant_color_color_id_input" name="color_id" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all text-sm" required>
                        <?php foreach ($colors_map as $id => $name): ?><option value="<?php echo $id; ?>"><?php echo htmlspecialchars($name); ?></option><?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="p-4 bg-slate-50 flex gap-3 justify-end">
                <button type="button" class="px-5 py-2.5 rounded-xl font-medium text-slate-600 hover:bg-slate-200 transition-colors" onclick="closeModal('updateVariantColorModal')">Cancel</button>
                <button type="submit" class="px-5 py-2.5 rounded-xl font-medium bg-blue-600 text-white hover:bg-blue-700 transition-colors">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- Toast Container -->
<div class="fixed bottom-6 right-6 z-[9999] flex flex-col gap-3" id="toastContainer"></div>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        // --- 1. Tabs Logic ---
        const tabBtns = document.querySelectorAll('.tab-btn');
        const tabPanels = document.querySelectorAll('.tab-panel');
        let activeTabTarget = localStorage.getItem('activeAdminTab') || 'brands';
        switchTab(activeTabTarget);

        tabBtns.forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                switchTab(btn.getAttribute('data-target'));
            });
        });

        function switchTab(targetId) {
            tabBtns.forEach(b => {
                b.classList.remove('active');
                // Adjust colors when not active
                b.classList.remove('bg-blue-50', 'text-blue-600');
                b.classList.add('text-slate-500', 'hover:text-slate-800', 'hover:bg-slate-50');
            });
            tabPanels.forEach(p => p.classList.remove('active'));
            
            const selectedBtn = document.querySelector(`.tab-btn[data-target="${targetId}"]`);
            const selectedPanel = document.getElementById(`tab-${targetId}`);
            if (selectedBtn && selectedPanel) {
                selectedBtn.classList.add('active');
                selectedBtn.classList.remove('text-slate-500', 'hover:text-slate-800', 'hover:bg-slate-50');
                selectedBtn.classList.add('bg-blue-50', 'text-blue-600');
                selectedPanel.classList.add('active');
                localStorage.setItem('activeAdminTab', targetId);
            } else {
                tabBtns[0].classList.add('active'); tabPanels[0].classList.add('active');
            }
            
            // Clear global search when switching tabs
            const searchInput = document.getElementById('globalSearch');
            if (searchInput) {
                searchInput.value = '';
                searchInput.dispatchEvent(new Event('input'));
            }
        }

        // Global Search Logic
        document.getElementById('globalSearch')?.addEventListener('input', function(e) {
            const searchTerm = e.target.value.toLowerCase();
            const activePanel = document.querySelector('.tab-panel.active');
            if (!activePanel) return;

            // Filter Desktop Table Rows
            const rows = activePanel.querySelectorAll('tbody tr');
            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(searchTerm) ? '' : 'none';
            });

            // Filter Mobile Cards
            const cards = activePanel.querySelectorAll('.md\\:hidden > div');
            cards.forEach(card => {
                const text = card.textContent.toLowerCase();
                card.style.display = text.includes(searchTerm) ? '' : 'none';
            });
        });



        // --- 3. Global Form Save/Change Interceptor ---
        let pendingForm = null;
        document.querySelectorAll('form').forEach(form => {
            if (form.id === 'deleteForm') return; // Delete handles itself

            form.addEventListener('submit', function(e) {
                if (this.dataset.confirmed !== 'true') {
                    e.preventDefault(); // Stop normal submit
                    pendingForm = this;
                    
                    let act = this.querySelector('input[name="action"]')?.value;
                    let verb = 'save these changes';
                    if(act === 'add') verb = 'add this new record';
                    if(act === 'update') verb = 'update this record';
                    if(act === 'set_prices') verb = 'save this pricing matrix';
                    if(act === 'update_prices') verb = 'update this pricing matrix';
                    
                    document.getElementById('confirmActionTitle').innerText = 'Confirm Action';
                    document.getElementById('confirmActionText').innerHTML = `Are you sure you want to <strong>${verb}</strong>?`;
                    
                    showModal('confirmActionModal');
                }
            });
        });

        document.getElementById('confirmActionBtn').addEventListener('click', () => {
            if (pendingForm) {
                pendingForm.dataset.confirmed = 'true'; // Allow bypass
                closeModal('confirmActionModal');
                
                // If AJAX Price Forms, handle explicitly
                if (pendingForm.id === 'priceForm' || pendingForm.id === 'updatePriceForm') {
                    handleAjaxPriceSubmit(pendingForm);
                } else {
                    pendingForm.submit(); // Standard HTML POST
                }
                pendingForm.dataset.confirmed = 'false'; // Reset immediately
                pendingForm = null;
            }
        });

        // --- 4. Select2 & Prices Tab Logic ---
        $('#admin_brand, #admin_series, #admin_model, #admin_variant').select2({ theme: "default", width: '100%', minimumResultsForSearch: 5 });

        const ajaxUrl = window.location.pathname;

        $('#admin_brand').on('change', function() {
            const brandId = $(this).val(); resetDropdowns(['#admin_series', '#admin_model', '#admin_variant']);
            if (brandId) populateDropdown('#admin_series', `${ajaxUrl}?action=get_data&brand_id=${brandId}`, 'Series');
        });

        $('#admin_series').on('change', function() {
            const seriesId = $(this).val(); resetDropdowns(['#admin_model', '#admin_variant']);
            if (seriesId) populateDropdown('#admin_model', `${ajaxUrl}?action=get_data&series_id=${seriesId}`, 'Model');
        });

        $('#admin_model').on('change', function() {
            const modelId = $(this).val(); resetDropdowns(['#admin_variant']);
            if (modelId) populateDropdown('#admin_variant', `${ajaxUrl}?action=get_data&model_id=${modelId}`, 'Variant', true);
        });

        $('#admin_variant').on('change', function() {
            const variantId = $(this).val(); $('#formVariantId').val(variantId);
            if (variantId) {
                $.ajax({
                    url: `${ajaxUrl}?action=get_price&variant_id=${variantId}`, type: 'GET', dataType: 'json',
                    success: function(price) {
                        if (price && price.min_price_adjust) {
                            $('#base_min').val(price.min_price_adjust); $('#base_max').val(price.max_price_adjust);
                            $('#formAction').val('update_prices');
                            $('#submitButton').removeClass('bg-blue-600 hover:bg-blue-700').addClass('bg-amber-500 hover:bg-amber-600').html('<i class="fas fa-save"></i> <span>Update Pricing Matrix</span>');
                        } else resetPriceFields();
                    }, error: () => resetPriceFields()
                });
            } else resetPriceFields();
        });

        // Function invoked by Confirm interceptor for prices
        function handleAjaxPriceSubmit(formElement) {
            $.ajax({
                url: ajaxUrl, type: 'POST', data: $(formElement).serialize(), dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        showToast(response.message, false);
                        if(formElement.id === 'updatePriceForm') closeModal('updatePriceModal');
                        setTimeout(() => window.location.reload(), 1500);
                    } else showToast(response.error, true);
                }, error: () => showToast('Server Error validating prices.', true)
            });
        }

        // Dedicated Delete form interceptor
        document.getElementById('deleteForm').addEventListener('submit', function(e) {
            const type = document.getElementById('deleteType').value;
            if (type === 'prices') {
                e.preventDefault();
                $.ajax({
                    url: ajaxUrl, type: 'POST', 
                    data: { action: 'delete_prices', variant_id: document.getElementById('deleteId').value }, dataType: 'json',
                    success: function(res) {
                        if (res.success) { showToast(res.message, false); closeModal('deleteModal'); setTimeout(() => window.location.reload(), 1500);
                        } else showToast(res.error, true);
                    }, error: () => showToast('Server Error during deletion.', true)
                });
            }
            // else let the standard PHP block handle the deletion!
        });

        function populateDropdown(selector, url, typeName, isVariant = false) {
            const dropdown = $(selector);
            $.ajax({
                url: url, type: 'GET', dataType: 'json',
                success: function(data) {
                    dropdown.html(`<option value="">-- Select ${typeName} --</option>`);
                    if (data && data.length > 0) {
                        data.forEach(item => {
                            const text = isVariant ? `${item.ram}GB / ${item.rom}GB` : item[`${typeName.toLowerCase()}_name`];
                            const value = item[`${typeName.toLowerCase()}_id`] || item['variant_id'];
                            dropdown.append(new Option(text, value));
                        });
                        dropdown.prop('disabled', false);
                    } else {
                        dropdown.html(`<option value="">-- No ${typeName}s Found --</option>`).prop('disabled', true);
                    }
                    dropdown.trigger('change.select2'); // Refresh select2 visually
                },
                error: () => showToast(`Error fetching ${typeName}s.`, true)
            });
        }

        function resetDropdowns(selectors) {
            selectors.forEach(sel => {
                const dropdown = $(sel); const tName = $(sel).parent().find('label').text().substring(3);
                dropdown.html(`<option value="">-- Select First --</option>`).prop('disabled', true).trigger('change.select2');
            });
            resetPriceFields();
        }

        function resetPriceFields() {
            $('#base_min, #base_max, #formVariantId').val(''); $('#formAction').val('set_prices');
            $('#submitButton').removeClass('bg-amber-500 hover:bg-amber-600').addClass('bg-blue-600 hover:bg-blue-700').html('<i class="fas fa-save"></i> <span>Save Price Matrix</span>');
        }

        // --- Show Error Toast if PHP initially failed ---
        <?php if (!empty($message)): ?> showToast("<?php echo addslashes($message); ?>", "<?php echo $message_type; ?>" === "error"); <?php endif; ?>
    });

    // Modal Manager
    function showModal(modalId) { document.getElementById(modalId).classList.add('show'); document.body.style.overflow='hidden'; }
    function closeModal(modalId) { document.getElementById(modalId).classList.remove('show'); document.body.style.overflow=''; }

    function addEditWarning(modalId, currentName, type) {
        const modal = document.getElementById(modalId);
        let warningContainer = modal.querySelector('.edit-warning-box');
        if(!warningContainer) {
            warningContainer = document.createElement('div');
            warningContainer.className = 'edit-warning-box mx-6 mt-4 p-4 rounded-xl bg-indigo-50 border border-indigo-100 flex items-start gap-3';
            const form = modal.querySelector('form');
            form.insertBefore(warningContainer, form.children[1]); 
        }
        
        let affectText = 'Changes will reflect globally across the platform.';
        if (type === 'brand') affectText = 'Changes will instantly update all dependent <strong>Series, Models, and Variants</strong>.';
        else if (type === 'series') affectText = 'Changes will instantly update all dependent <strong>Models and Variants</strong>.';
        else if (type === 'model') affectText = 'Changes will instantly update all dependent <strong>Variants</strong>.';
        else if (type === 'color') affectText = 'Changes will instantly update all dependent <strong>Color Mappings</strong>.';
        else if (type === 'variant') affectText = 'Changes will immediately update the variant profile.';
        
        let nameHtml = currentName ? `<p class="text-sm font-bold text-indigo-900 mb-1">Editing: ${currentName}</p>` : '';
        warningContainer.innerHTML = `
            <div class="w-8 h-8 rounded-full bg-indigo-100 text-indigo-600 flex items-center justify-center shrink-0 mt-0.5"><i class="fas fa-info-circle"></i></div>
            <div>
                ${nameHtml}
                <p class="text-xs text-indigo-700 leading-relaxed">${affectText}</p>
            </div>
        `;
    }

    function showDeleteModal(type, id, name) {
        document.getElementById('deleteType').value = type;
        document.getElementById('deleteId').value = id;
        
        let cleanName = (type === 'prices') ? `all prices for ${name}` : (name === 'mapping' ? 'this variant mapping' : `the item '${name}'`);
        
        let affectText = '';
        if (type === 'brand') affectText = 'This will also permanently delete all associated <strong>Series, Models, Variants, and Prices</strong>.';
        else if (type === 'series') affectText = 'This will also permanently delete all associated <strong>Models, Variants, and Prices</strong>.';
        else if (type === 'model') affectText = 'This will also permanently delete all associated <strong>Variants and Prices</strong>.';
        else if (type === 'variant') affectText = 'This will also permanently delete all associated <strong>Prices and Color Mappings</strong>.';
        else if (type === 'color') affectText = 'This will also permanently delete all associated <strong>Variant Mappings</strong>.';
        
        let extraWarning = affectText ? `
            <div class="mt-4 p-3 bg-red-50 border border-red-100 rounded-xl flex items-start gap-3">
                <i class="fas fa-exclamation-triangle text-red-500 mt-0.5"></i>
                <p class="text-sm text-red-700 leading-relaxed"><strong>Warning:</strong> ${affectText}</p>
            </div>
        ` : '';

        document.getElementById('modalText').innerHTML = `Are you sure you want to delete <strong class="text-slate-800">${cleanName}</strong>?<br>This action cannot be undone.${extraWarning}`;
        showModal('deleteModal');
    }

    // Modal Populate
    function showUpdateBrandModal(id, name) { document.getElementById('update_brand_id_input').value = id; document.getElementById('update_brand_name_input').value = name; addEditWarning('updateBrandModal', name, 'brand'); showModal('updateBrandModal'); }
    function showUpdateSeriesModal(id, bId, name) { document.getElementById('update_series_id_input').value = id; document.getElementById('update_series_brand_id_input').value = bId; document.getElementById('update_series_name_input').value = name; addEditWarning('updateSeriesModal', name, 'series'); showModal('updateSeriesModal'); }
    function showUpdateModelModal(id, sId, name) { document.getElementById('update_model_id_input').value = id; document.getElementById('update_model_series_id_input').value = sId; document.getElementById('update_model_name_input').value = name; addEditWarning('updateModelModal', name, 'model'); showModal('updateModelModal'); }
    function showUpdateColorModal(id, name) { document.getElementById('update_color_id_input').value = id; document.getElementById('update_color_name_input').value = name; addEditWarning('updateColorModal', name, 'color'); showModal('updateColorModal'); }
    function showUpdateVariantModal(id, mId, ram, rom) { document.getElementById('update_variant_id_input').value = id; document.getElementById('update_variant_model_id_input').value = mId; document.getElementById('update_variant_ram_input').value = ram; document.getElementById('update_variant_rom_input').value = rom; addEditWarning('updateVariantModal', `${ram}GB RAM / ${rom}GB Storage`, 'variant'); showModal('updateVariantModal'); }
    function showUpdateVariantColorModal(id, vId, cId) { document.getElementById('update_variant_color_id_input').value = id; document.getElementById('update_variant_color_variant_id_input').value = vId; document.getElementById('update_variant_color_color_id_input').value = cId; addEditWarning('updateVariantColorModal', 'Variant Color Mapping', 'mapping'); showModal('updateVariantColorModal'); }
    function showUpdatePriceModal(vId, minP, maxP) { document.getElementById('update_price_variant_id').value = vId; document.getElementById('update_price_min').value = minP.toFixed(2); document.getElementById('update_price_max').value = maxP.toFixed(2); addEditWarning('updatePriceModal', 'Base Prices', 'prices'); showModal('updatePriceModal'); }

    let toastTimeout;
    function showToast(message, isError = false) {
        const c = document.getElementById('toastContainer');
        const t = document.createElement('div');
        t.className = `toast-notification min-w-[300px] bg-white text-slate-800 p-4 rounded-xl shadow-lg border-l-4 ${isError ? 'border-red-500' : 'border-emerald-500'} flex items-center gap-3 font-medium`;
        t.innerHTML = `<div class="w-8 h-8 rounded-full flex items-center justify-center shrink-0 ${isError ? 'bg-red-50 text-red-500' : 'bg-emerald-50 text-emerald-500'}"><i class="fas ${isError ? 'fa-exclamation-circle' : 'fa-check'}"></i></div> <div>${message}</div>`;
        c.appendChild(t);
        setTimeout(() => t.classList.add('show'), 10);
        setTimeout(() => { t.classList.remove('show'); setTimeout(() => t.remove(), 300); }, 3500);
    }
</script>
</body>
</html>
