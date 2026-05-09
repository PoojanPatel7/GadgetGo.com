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

// --- AUTO-CREATE PHONE_PRICES TABLE TO PREVENT 500 ERRORS ---
$createTableQuery = "CREATE TABLE IF NOT EXISTS phone_prices (
    price_id INT AUTO_INCREMENT PRIMARY KEY,
    variant_id INT NOT NULL,
    condition_type VARCHAR(50) NOT NULL,
    condition_value VARCHAR(50) NOT NULL,
    min_price_adjust DECIMAL(10,2) NOT NULL,
    max_price_adjust DECIMAL(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
$conn->query($createTableQuery);

// Initialize messages
$message = '';
$message_type = '';

// Define condition types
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

// 2. --- AJAX API HANDLERS ---
if (isset($_GET['action']) && $_GET['action'] == 'get_data') {
    header('Content-Type: application/json');
    $data = [];
    
    // Using lowercase table names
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
    exit;
}

if (isset($_GET['action']) && $_GET['action'] == 'get_price') {
    header('Content-Type: application/json');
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
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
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

// 3. --- FETCH DATA FOR PAGE LOAD ---
$brands = [];
$brands_result = $conn->query("SELECT brand_id, brand_name FROM brands ORDER BY brand_name");
if ($brands_result) {
    while ($row = $brands_result->fetch_assoc()) { $brands[] = $row; }
} else {
    $message = "Database Error: Table 'brands' missing or query failed. (" . $conn->error . ")";
    $message_type = "error";
}

$aggregated_prices = [];
$prices_query = "
    SELECT pp.variant_id, pp.min_price_adjust as min_price, pp.max_price_adjust as max_price,
           b.brand_name, s.series_name, m.model_name, mv.ram, mv.rom
    FROM phone_prices pp
    JOIN model_variants mv ON pp.variant_id = mv.variant_id
    JOIN models m ON mv.model_id = m.model_id
    JOIN series s ON m.series_id = s.series_id
    JOIN brands b ON s.brand_id = b.brand_id
    WHERE pp.condition_type = 'device_condition' AND pp.condition_value = 'Good'
    ORDER BY b.brand_name, s.series_name, m.model_name, mv.ram, mv.rom
";
$aggregated_prices_result = $conn->query($prices_query);
if ($aggregated_prices_result) {
    while ($row = $aggregated_prices_result->fetch_assoc()) { $aggregated_prices[] = $row; }
}

$active_page = 'prices';
$admin_name = $_SESSION['admin_name'] ?? 'Administrator';

if (isset($_SESSION['toast_message'])) {
    $message = $_SESSION['toast_message'];
    $message_type = $_SESSION['toast_type'];
    unset($_SESSION['toast_message'], $_SESSION['toast_type']);
}

$conn->close();
ob_end_flush();
?>

<<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Manage Sell Prices - GadgetGo</title>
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
    </style>
</head>
<body>

<?php if (file_exists('admin_sidebar.php')) { include 'admin_sidebar.php'; } ?>

<div class="main-content">
    <header class="bg-white/90 backdrop-blur-md border-b border-gray-200 h-16 flex items-center justify-between px-4 sm:px-8 shrink-0 z-20 sticky top-0">
        <div class="flex items-center gap-3">
            <button id="mobileSidebarBtn" class="mobile-toggle text-slate-500 hover:text-blue-600 p-2 rounded-lg bg-slate-50"><i class="fas fa-bars text-xl"></i></button>
            <h2 class="text-lg font-bold text-slate-800">Manage Sell Prices</h2>
        </div>
        <div class="w-8 h-8 sm:w-10 sm:h-10 bg-gradient-to-br from-blue-600 to-indigo-600 rounded-full flex items-center justify-center text-white font-bold shadow-lg shadow-blue-200">A</div>
    </header>

    <main class="flex-1 p-4 sm:p-8">
        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-8">
            <!-- Form Card (Left Col) -->
            <div class="xl:col-span-1">
                <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden sticky top-24">
                    <div class="p-6 border-b border-slate-100 bg-slate-50/50">
                        <h2 id="formTitle" class="font-bold text-lg text-slate-800 flex items-center gap-2"><i class="fas fa-tag text-blue-600"></i> Set Base Price</h2>
                    </div>
                    <div class="p-6">
                        <form id="priceForm" class="space-y-4">
                            <input type="hidden" name="action" id="formAction" value="set_prices">
                            <input type="hidden" name="variant_id" id="formVariantId" value="">
                            
                            <div>
                                <label for="admin_brand" class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Brand</label>
                                <select id="admin_brand" class="w-full">
                                    <option value="">-- Select Brand --</option>
                                    <?php foreach ($brands as $brand): ?>
                                        <option value="<?php echo htmlspecialchars($brand['brand_id']); ?>"><?php echo htmlspecialchars($brand['brand_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div>
                                <label for="admin_series" class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Series</label>
                                <select id="admin_series" class="w-full" disabled><option value="">-- Select Brand First --</option></select>
                            </div>
                            
                            <div>
                                <label for="admin_model" class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Model</label>
                                <select id="admin_model" class="w-full" disabled><option value="">-- Select Series First --</option></select>
                            </div>
                            
                            <div>
                                <label for="admin_variant" class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Variant</label>
                                <select id="admin_variant" class="w-full" disabled><option value="">-- Select Model First --</option></select>
                            </div>
                            
                            <div class="grid grid-cols-2 gap-4 pt-2">
                                <div>
                                    <label for="base_min" class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Min Price</label>
                                    <input type="number" name="base_min" id="base_min" class="w-full px-4 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm font-bold text-slate-700 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition" placeholder="₹10000" step="0.01" min="0" required>
                                </div>
                                <div>
                                    <label for="base_max" class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Max Price</label>
                                    <input type="number" name="base_max" id="base_max" class="w-full px-4 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm font-bold text-slate-700 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition" placeholder="₹15000" step="0.01" min="0" required>
                                </div>
                            </div>
                            
                            <div class="pt-4 border-t border-slate-100 mt-2">
                                <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-bold py-3 rounded-xl shadow-lg shadow-blue-200 transition flex items-center justify-center gap-2" id="submitButton">
                                    <i class="fas fa-save"></i> <span>Set Prices</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            
            <!-- Table Card (Right Col) -->
            <div class="xl:col-span-2">
                <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
                    <div class="p-6 border-b border-slate-100 flex justify-between items-center bg-slate-50/50">
                        <h2 class="font-bold text-lg text-slate-800 flex items-center gap-2"><i class="fas fa-list-ul text-blue-600"></i> Existing Prices</h2>
                        <span class="bg-blue-100 text-blue-700 text-xs font-bold px-2.5 py-1 rounded-lg"><?php echo count($aggregated_prices); ?> Models</span>
                    </div>
                    
                    <div class="overflow-x-auto w-full">
                        <!-- Desktop Table -->
                        <table class="hidden md:table w-full text-sm text-left whitespace-nowrap">
                            <thead class="text-xs text-slate-500 uppercase bg-white border-b border-slate-100">
                                <tr><th class="px-6 py-4 font-bold">Device Name</th><th class="px-6 py-4 font-bold">Variant</th><th class="px-6 py-4 font-bold">Est. Range</th><th class="px-6 py-4 font-bold text-right">Actions</th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-50">
                                <?php if (!empty($aggregated_prices)): ?>
                                    <?php foreach ($aggregated_prices as $row): ?>
                                    <tr class="hover:bg-slate-50 transition">
                                        <td class="px-6 py-4 font-bold text-slate-800 text-base"><?php echo htmlspecialchars($row['brand_name'] . ' ' . $row['series_name'] . ' ' . $row['model_name']); ?></td>
                                        <td class="px-6 py-4"><span class="bg-slate-100 border border-slate-200 text-slate-600 text-xs font-bold px-2 py-1 rounded"><?php echo htmlspecialchars($row['ram'] . ' / ' . $row['rom']); ?></span></td>
                                        <td class="px-6 py-4">
                                            <div class="text-emerald-600 font-bold">₹<?php echo number_format($row['min_price']); ?> - ₹<?php echo number_format($row['max_price']); ?></div>
                                        </td>
                                        <td class="px-6 py-4 text-right">
                                            <button onclick="showUpdateModal(<?php echo $row['variant_id']; ?>, <?php echo $row['min_price']; ?>, <?php echo $row['max_price']; ?>, '<?php echo htmlspecialchars(addslashes($row['brand_name'] . ' ' . $row['series_name'] . ' ' . $row['model_name'])); ?>', '<?php echo htmlspecialchars(addslashes($row['ram'] . ' / ' . $row['rom'])); ?>')" class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-600 hover:text-white transition"><i class="fas fa-edit"></i></button>
                                            <button onclick="showDeleteModal(<?php echo $row['variant_id']; ?>, '<?php echo htmlspecialchars(addslashes($row['brand_name'] . ' ' . $row['series_name'] . ' ' . $row['model_name'])); ?>', '<?php echo htmlspecialchars(addslashes($row['ram'] . ' / ' . $row['rom'])); ?>')" class="w-8 h-8 rounded-lg bg-red-50 text-red-600 hover:bg-red-600 hover:text-white transition ml-1"><i class="fas fa-trash-alt"></i></button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="4" class="px-6 py-12 text-center text-slate-400">No prices configured yet.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                        
                        <!-- Mobile View -->
                        <div class="md:hidden p-4 space-y-4 bg-slate-50/50">
                            <?php if (!empty($aggregated_prices)): ?>
                                <?php foreach ($aggregated_prices as $row): ?>
                                <div class="bg-white border border-slate-200 rounded-xl shadow-sm p-4 relative">
                                    <div class="flex justify-between items-start mb-2">
                                        <div>
                                            <div class="font-bold text-slate-800 text-base mb-1"><?php echo htmlspecialchars($row['brand_name'] . ' ' . $row['series_name'] . ' ' . $row['model_name']); ?></div>
                                            <span class="bg-slate-100 border border-slate-200 text-slate-600 text-[10px] font-bold px-2 py-0.5 rounded"><?php echo htmlspecialchars($row['ram'] . ' / ' . $row['rom']); ?></span>
                                        </div>
                                    </div>
                                    <div class="flex justify-between items-end mt-4 pt-3 border-t border-slate-50">
                                        <div>
                                            <div class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-0.5">Price Range</div>
                                            <div class="text-emerald-600 font-bold text-sm">₹<?php echo number_format($row['min_price']); ?> - ₹<?php echo number_format($row['max_price']); ?></div>
                                        </div>
                                        <div class="flex gap-2">
                                            <button onclick="showUpdateModal(<?php echo $row['variant_id']; ?>, <?php echo $row['min_price']; ?>, <?php echo $row['max_price']; ?>, '<?php echo htmlspecialchars(addslashes($row['brand_name'] . ' ' . $row['series_name'] . ' ' . $row['model_name'])); ?>', '<?php echo htmlspecialchars(addslashes($row['ram'] . ' / ' . $row['rom'])); ?>')" class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-600 hover:text-white transition shadow-sm"><i class="fas fa-edit"></i></button>
                                            <button onclick="showDeleteModal(<?php echo $row['variant_id']; ?>, '<?php echo htmlspecialchars(addslashes($row['brand_name'] . ' ' . $row['series_name'] . ' ' . $row['model_name'])); ?>', '<?php echo htmlspecialchars(addslashes($row['ram'] . ' / ' . $row['rom'])); ?>')" class="w-8 h-8 rounded-lg bg-red-50 text-red-600 hover:bg-red-600 hover:text-white transition shadow-sm"><i class="fas fa-trash-alt"></i></button>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="p-8 text-center text-slate-400 text-sm">No prices configured yet.</div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        </div>
    </main>
</div>

<!-- Toast -->
<div id="toastNotification" class="toast-notification fixed top-5 right-5 bg-white px-5 py-4 rounded-xl shadow-2xl border-l-4 z-[2000] flex items-center gap-3">
    <i class="fas fa-info-circle text-xl" id="toastIcon"></i>
    <span id="toastMessage" class="text-sm font-bold text-slate-800"></span>
</div>

<!-- Delete Modal -->
<div class="modal-overlay fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[1070] flex items-center justify-center p-4" id="deleteModal">
    <div class="modal-box bg-white rounded-2xl w-full max-w-sm p-6 shadow-2xl relative overflow-hidden">
        <div class="absolute top-0 left-0 w-full h-1 bg-red-500"></div>
        <div class="flex items-center gap-4 mb-6">
            <div class="w-12 h-12 bg-red-50 text-red-600 rounded-xl flex items-center justify-center text-xl shrink-0"><i class="fas fa-trash-alt"></i></div>
            <div class="min-w-0">
                <h3 class="font-bold text-lg text-slate-800 truncate" id="deleteModalDeviceName">Confirm Deletion</h3>
                <p class="text-xs font-bold text-red-600 bg-red-50 px-2 py-0.5 rounded inline-block mt-1 truncate max-w-full" id="deleteModalVariantInfo">Variant Info</p>
            </div>
        </div>
        <div class="flex flex-col items-center text-center">
            <p id="deleteModalText" class="text-sm text-slate-500 mb-6">Are you sure you want to delete all prices for this variant? This action cannot be undone.</p>
            <div class="flex w-full gap-3">
                <button type="button" class="flex-1 py-3 rounded-xl border border-slate-200 font-bold text-slate-600 hover:bg-slate-50 transition" onclick="closeModal('deleteModal')">Cancel</button>
                <button type="button" class="flex-1 py-3 rounded-xl bg-red-600 text-white font-bold hover:bg-red-700 shadow-lg shadow-red-200 transition" id="modalConfirmDeleteBtn">Delete</button>
            </div>
        </div>
    </div>
</div>

<!-- Update Modal -->
<div class="modal-overlay fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[1070] flex items-center justify-center p-4" id="updateModal">
    <div class="modal-box bg-white rounded-2xl w-full max-w-sm p-6 shadow-2xl relative overflow-hidden">
        <div class="absolute top-0 left-0 w-full h-1 bg-blue-600"></div>
        <div class="flex items-center gap-4 mb-6">
            <div class="w-12 h-12 bg-blue-50 text-blue-600 rounded-xl flex items-center justify-center text-xl shrink-0"><i class="fas fa-edit"></i></div>
            <div class="min-w-0">
                <h3 class="font-bold text-lg text-slate-800 truncate" id="updateModalDeviceName">Update Base Price</h3>
                <p class="text-xs font-bold text-blue-600 bg-blue-50 px-2 py-0.5 rounded inline-block mt-1 truncate max-w-full" id="updateModalVariantInfo">Modify the min and max limits.</p>
            </div>
        </div>
        <form id="updatePriceForm">
            <input type="hidden" name="action" value="update_prices">
            <input type="hidden" name="variant_id" id="update_variant_id">
            <div class="grid grid-cols-2 gap-4 mb-6">
                <div>
                    <label for="update_base_min" class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Min Price</label>
                    <input type="number" name="base_min" id="update_base_min" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-lg text-sm font-bold text-slate-700 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition" step="0.01" min="0" required>
                </div>
                <div>
                    <label for="update_base_max" class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1 ml-1">Max Price</label>
                    <input type="number" name="base_max" id="update_base_max" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-lg text-sm font-bold text-slate-700 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition" step="0.01" min="0" required>
                </div>
            </div>
            <div class="flex w-full gap-3">
                <button type="button" class="flex-1 py-3 rounded-xl border border-slate-200 font-bold text-slate-600 hover:bg-slate-50 transition" onclick="closeModal('updateModal')">Cancel</button>
                <button type="submit" class="flex-1 py-3 rounded-xl bg-blue-600 text-white font-bold hover:bg-blue-700 shadow-lg shadow-blue-200 transition">Update</button>
            </div>
        </form>
    </div>
</div>

<script>
    let toastTimeout; 
    let variantIdToDelete = null;

    function showModal(modalId) { document.getElementById(modalId).classList.add('show'); }
    function closeModal(modalId) { document.getElementById(modalId).classList.remove('show'); }
    
    document.addEventListener('DOMContentLoaded', () => {
        


        // --- Show Error Toast if PHP failed ---
        <?php if (!empty($message)): ?>
            showToast("<?php echo addslashes($message); ?>", "<?php echo $message_type; ?>" === "error");
        <?php endif; ?>
    });

    // --- Select2 & Form AJAX ---
    $(document).ready(function() {
        $('#admin_brand, #admin_series, #admin_model, #admin_variant').select2({ 
            theme: "default", width: '100%', dropdownParent: $('#priceForm') 
        });

        const ajaxUrl = window.location.pathname;

        $('#admin_brand').on('change', function() {
            const brandId = $(this).val();
            resetDropdowns(['#admin_series', '#admin_model', '#admin_variant']);
            if (brandId) populateDropdown('#admin_series', `${ajaxUrl}?action=get_data&brand_id=${brandId}`, 'Series');
        });

        $('#admin_series').on('change', function() {
            const seriesId = $(this).val();
            resetDropdowns(['#admin_model', '#admin_variant']);
            if (seriesId) populateDropdown('#admin_model', `${ajaxUrl}?action=get_data&series_id=${seriesId}`, 'Model');
        });

        $('#admin_model').on('change', function() {
            const modelId = $(this).val();
            resetDropdowns(['#admin_variant']);
            if (modelId) populateDropdown('#admin_variant', `${ajaxUrl}?action=get_data&model_id=${modelId}`, 'Variant', true);
        });

        $('#admin_variant').on('change', function() {
            const variantId = $(this).val();
            $('#formVariantId').val(variantId);
            if (variantId) {
                $.ajax({
                    url: `${ajaxUrl}?action=get_price`, type: 'GET', data: { variant_id: variantId }, dataType: 'json',
                    success: function(price) {
                        if (price && price.min_price_adjust) {
                            $('#base_min').val(price.min_price_adjust);
                            $('#base_max').val(price.max_price_adjust);
                            $('#formAction').val('update_prices');
                            $('#submitButton').removeClass('admin-btn-primary').addClass('admin-btn-yellow')
                                .html('<i class="fas fa-save"></i> <span>Update Prices</span>');
                        } else resetPriceFields();
                    },
                    error: () => resetPriceFields()
                });
            } else resetPriceFields();
        });

        $('#priceForm').on('submit', function(e) {
            e.preventDefault();
            $.ajax({
                url: ajaxUrl, type: 'POST', data: $(this).serialize(), dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        showToast(response.message, false);
                        setTimeout(() => window.location.reload(), 1500);
                    } else showToast(response.error, true);
                },
                error: (err) => showToast('Server Error. Check database connection.', true)
            });
        });

        $('#updatePriceForm').on('submit', function(e) {
            e.preventDefault();
            $.ajax({
                url: ajaxUrl, type: 'POST', data: $(this).serialize(), dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        showToast(response.message, false);
                        closeModal('updateModal');
                        setTimeout(() => window.location.reload(), 1500);
                    } else showToast(response.error, true);
                },
                error: () => showToast('Server Error.', true)
            });
        });
        
        $('#modalConfirmDeleteBtn').on('click', function() {
            if (variantIdToDelete) {
                $.ajax({
                    url: ajaxUrl, type: 'POST', data: { action: 'delete_prices', variant_id: variantIdToDelete }, dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            showToast(response.message, false);
                            closeModal('deleteModal');
                            setTimeout(() => window.location.reload(), 1500);
                        } else showToast(response.error, true);
                    },
                    error: () => showToast('Server Error.', true)
                });
            }
        });
    });
    
    function populateDropdown(selector, url, typeName, isVariant = false) {
        const dropdown = $(selector);
        $.ajax({
            url: url, type: 'GET', dataType: 'json',
            success: function(data) {
                dropdown.html(`<option value="">-- Select ${typeName} --</option>`);
                if (data && data.length > 0) {
                    data.forEach(item => {
                        const text = isVariant ? `${item.ram} / ${item.rom}` : item[`${typeName.toLowerCase()}_name`];
                        const value = item[`${typeName.toLowerCase()}_id`] || item['variant_id'];
                        dropdown.append(new Option(text, value));
                    });
                    dropdown.prop('disabled', false);
                } else {
                    dropdown.html(`<option value="">-- No ${typeName}s Found --</option>`).prop('disabled', true);
                }
                dropdown.trigger('change');
            },
            error: () => {
                showToast(`Error fetching ${typeName}s.`, true);
                dropdown.html(`<option value="">-- Error --</option>`).prop('disabled', true).trigger('change');
            }
        });
    }
    
    function resetDropdowns(selectors) {
        selectors.forEach(selector => {
            const dropdown = $(selector);
            const typeName = $(`label[for="${dropdown.attr('id')}"]`).text();
            dropdown.html(`<option value="">-- Select ${typeName} First --</option>`).prop('disabled', true).trigger('change');
        });
        resetPriceFields();
    }

    function resetPriceFields() {
        $('#base_min, #base_max, #formVariantId').val('');
        $('#formAction').val('set_prices');
        $('#submitButton').removeClass('admin-btn-yellow').addClass('admin-btn-primary')
            .html('<i class="fas fa-save"></i> <span>Set Prices</span>');
    }

    function showUpdateModal(variantId, minPrice, maxPrice, deviceName, variantInfo) {
        $('#update_variant_id').val(variantId);
        $('#update_base_min').val(minPrice.toFixed(2));
        $('#update_base_max').val(maxPrice.toFixed(2));
        if(deviceName) $('#updateModalDeviceName').text(deviceName);
        if(variantInfo) $('#updateModalVariantInfo').text(variantInfo);
        showModal('updateModal');
    }

    function showDeleteModal(variantId, deviceName, variantInfo) {
        variantIdToDelete = variantId;
        if(deviceName) $('#deleteModalDeviceName').text(deviceName);
        if(variantInfo) $('#deleteModalVariantInfo').text(variantInfo);
        showModal('deleteModal');
    }

    function showToast(message, isError = false) {
        const toast = document.getElementById('toastNotification');
        const toastIcon = document.getElementById('toastIcon');
        
        if (toastTimeout) clearTimeout(toastTimeout);
        document.getElementById('toastMessage').textContent = message;
        toast.classList.remove('success', 'error');

        if (isError) {
            toast.style.borderColor = '#ef4444';
            toastIcon.className = 'fas fa-exclamation-circle text-red-500';
        } else {
            toast.style.borderColor = '#10b981';
            toastIcon.className = 'fas fa-check-circle text-emerald-500';
        }
        
        toast.classList.add('show');
        toastTimeout = setTimeout(() => toast.classList.remove('show'), 3500);
    }
</script>

</body>
</html>