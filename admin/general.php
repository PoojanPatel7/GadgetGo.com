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

// --- A. GET GENERAL DETAILS (for form population) ---
if (isset($_GET['action']) && $_GET['action'] === 'get_details') {
    header('Content-Type: application/json');
    $device_id = filter_input(INPUT_GET, 'device_id', FILTER_VALIDATE_INT);
    
    if (!$device_id) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid device ID.']);
        exit();
    }
    
    try {
        $stmt = $conn->prepare("SELECT * FROM general WHERE device_id = ?");
        $stmt->bind_param("i", $device_id);
        $stmt->execute();
        $general_data = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        echo json_encode($general_data ?: null); // Send data or null if not found
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit();
}

// --- B. INSERT/UPDATE GENERAL (from form submission) ---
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
    $launch_date = trim(filter_input(INPUT_POST, 'launch_date', FILTER_UNSAFE_RAW));
    $operating_system = trim(filter_input(INPUT_POST, 'operating_system', FILTER_UNSAFE_RAW));
    $custom_ui = trim(filter_input(INPUT_POST, 'custom_ui', FILTER_UNSAFE_RAW));

    // Validation
    $errors = [];
    if (!$device_id) {
        $errors[] = "Please select a valid device.";
    }
    if (empty($launch_date)) {
        $errors[] = "Launch date is required.";
    } elseif (!preg_match("/^\d{4}-\d{2}-\d{2}$/", $launch_date)) {
        $errors[] = "Invalid date format. Use YYYY-MM-DD.";
    }
    if (empty($operating_system)) {
        $errors[] = "Operating system is required.";
    }


    if (empty($errors)) {
        try {
            if ($action === 'insert') {
                $stmt = $conn->prepare("INSERT INTO general (device_id, launch_date, operating_system, custom_ui) 
                                        VALUES (?, ?, ?, ?)");
                $stmt->bind_param("isss", $device_id, $launch_date, $operating_system, $custom_ui);
            } elseif ($action === 'update') {
                $stmt = $conn->prepare("UPDATE general SET launch_date = ?, operating_system = ?, custom_ui = ? 
                                        WHERE device_id = ?");
                $stmt->bind_param("sssi", $launch_date, $operating_system, $custom_ui, $device_id);
            }

            if (isset($stmt) && $stmt->execute()) {
                $message = "General info " . ($action === 'insert' ? 'added' : 'updated') . " successfully!";
                echo json_encode(['success' => true, 'message' => $message]);
            } else {
                throw new Exception($stmt->error ?: 'Failed to execute query.');
            }
            $stmt->close();
        } catch (Exception $e) {
            if ($e->getCode() == 1062) { 
                $error_message = 'Error: General info already exists for this device.';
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

// --- C. DELETE GENERAL ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_general_id'])) {
    header('Content-Type: application/json');
    $general_id = filter_input(INPUT_POST, 'delete_general_id', FILTER_VALIDATE_INT);
    
    if ($general_id) {
        try {
            $stmt = $conn->prepare("DELETE FROM general WHERE general_id = ?");
            $stmt->bind_param("i", $general_id);
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'General info deleted successfully!']);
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
        echo json_encode(['success' => false, 'error' => 'Invalid general ID.']);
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
$count_query_sql = "SELECT COUNT(*) as total FROM general g JOIN device d ON g.device_id = d.device_id";
$list_query_sql = "SELECT g.*, d.brand, d.model_name FROM general g JOIN device d ON g.device_id = d.device_id";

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

// Fetch general data for current page
$stmt_list = $conn->prepare($list_query_sql);
if (!empty($params)) {
    $stmt_list->bind_param($types, ...$params);
}
$stmt_list->execute();
$general_list_result = $stmt_list->get_result();
if (!$general_list_result) {
    die('Failed to fetch general records: ' . $conn->error);
}

$stmt_list->close();
$conn->close();

// Set active page for sidebar
$active_page = 'general'; 
$admin_name = $_SESSION['admin_name'] ?? 'Administrator';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage General - Admin</title>
    
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    
    <!-- Fonts & Icons -->
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- jQuery & Select2 -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Plus Jakarta Sans', 'sans-serif'],
                    },
                    colors: {
                        primary: {
                            50: '#eff6ff',
                            100: '#dbeafe',
                            500: '#3b82f6',
                            600: '#2563eb',
                            700: '#1d4ed8',
                        }
                    }
                }
            }
        }
    </script>

    <style>
        body { 
            background-color: #f8fafc; 
        }
        
        /* Layout Variables */
        :root {
            --sb-width: 280px;
            --sb-width-collapsed: 92px;
        }

        .main-content {
            margin-left: var(--sb-width);
            transition: margin-left 0.4s cubic-bezier(0.2, 0.8, 0.2, 1);
            min-height: 100vh;
            padding: 2rem;
            display: flex;
            flex-direction: column;
        }

        @media (max-width: 1024px) { 
            .main-content { margin-left: var(--sb-width-collapsed); } 
        }
        @media (max-width: 767px) { 
            .main-content { margin-left: 0; padding: 1rem; } 
        }

        /* Custom Select2 Styles for Tailwind */
        .select2-container .select2-selection--single {
            height: 42px !important;
            border-color: #e2e8f0 !important;
            border-radius: 0.5rem !important;
            display: flex;
            align-items: center;
        }
        .select2-container--default .select2-selection--single .select2-selection__rendered {
            color: #334155 !important;
            font-size: 0.875rem !important;
            line-height: 1.25rem !important;
        }
        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 40px !important;
        }
        
        /* Toast Animation */
        @keyframes slideUpFade {
            from { opacity: 0; transform: translateY(1rem) translateX(-50%); }
            to { opacity: 1; transform: translateY(0) translateX(-50%); }
        }
        .toast-show {
            animation: slideUpFade 0.3s cubic-bezier(0.16, 1, 0.3, 1) forwards;
        }
        
        /* Custom Scrollbar */
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    </style>
</head>
<body class="text-slate-800 antialiased">

    <!-- Admin Sidebar -->
    <?php 
        if (file_exists('admin_sidebar.php')) {
            include 'admin_sidebar.php'; 
        }
    ?>

    <main class="main-content">
        
        <!-- Header Section -->
        <div class="mb-8 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl md:text-3xl font-bold text-slate-900 tracking-tight">General Specs</h1>
                <p class="text-sm text-slate-500 mt-1">Manage core device specifications and launch details</p>
            </div>
            
            <button class="md:hidden inline-flex items-center justify-center w-10 h-10 rounded-full bg-white border border-slate-200 text-slate-600 shadow-sm" onclick="document.getElementById('adminSidebar').classList.toggle('show'); document.getElementById('sidebarOverlay').classList.toggle('show');">
                <i class="fas fa-bars"></i>
            </button>
        </div>

        <!-- Main Grid Layout -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            
            <!-- LEFT COLUMN: FORM -->
            <div class="lg:col-span-4 bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden sticky top-6">
                <div class="px-6 py-5 border-b border-slate-100 bg-slate-50/50 flex items-center justify-between">
                    <h2 id="formTitle" class="text-lg font-bold text-slate-800 flex items-center gap-2">
                        <span class="w-8 h-8 rounded-lg bg-primary-100 text-primary-600 flex items-center justify-center">
                            <i class="fas fa-plus text-sm"></i>
                        </span>
                        Add Device Specs
                    </h2>
                    <button id="resetFormBtn" type="button" class="text-xs font-semibold text-slate-400 hover:text-primary-600 transition-colors hidden" onclick="resetForm()">
                        Reset
                    </button>
                </div>
                
                <form id="generalForm" class="p-6 space-y-5">
                    <input type="hidden" name="action" id="formAction" value="insert">
                    <input type="hidden" name="update_device_id" id="update_device_id" value="">
                    
                    <div class="space-y-1.5">
                        <label for="device_id" class="block text-sm font-semibold text-slate-700">Select Device</label>
                        <select name="device_id" id="device_id" class="w-full" required>
                            <option value="">-- Choose a Model --</option>
                            <?php 
                            // Reset pointer just in case
                            $devices_result->data_seek(0);
                            while ($device = $devices_result->fetch_assoc()): 
                            ?>
                                <option value="<?php echo $device['device_id']; ?>">
                                    <?php echo htmlspecialchars($device['brand'] . ' ' . $device['model_name']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <div class="space-y-1.5">
                        <label for="launch_date" class="block text-sm font-semibold text-slate-700">Launch Date</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="far fa-calendar-alt text-slate-400"></i>
                            </div>
                            <input type="date" id="launch_date" name="launch_date" class="block w-full pl-10 pr-3 py-2.5 border border-slate-200 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500 bg-slate-50 focus:bg-white transition-colors" required>
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <label for="operating_system" class="block text-sm font-semibold text-slate-700">Operating System</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fab fa-android text-slate-400"></i>
                            </div>
                            <input type="text" id="operating_system" name="operating_system" placeholder="e.g. Android 13" class="block w-full pl-10 pr-3 py-2.5 border border-slate-200 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500 bg-slate-50 focus:bg-white transition-colors" required>
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <label for="custom_ui" class="block text-sm font-semibold text-slate-700">Custom UI <span class="text-slate-400 font-normal">(Optional)</span></label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fas fa-layer-group text-slate-400"></i>
                            </div>
                            <input type="text" id="custom_ui" name="custom_ui" placeholder="e.g. One UI 5.1" class="block w-full pl-10 pr-3 py-2.5 border border-slate-200 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500 bg-slate-50 focus:bg-white transition-colors">
                        </div>
                    </div>

                    <div class="pt-2">
                        <button type="submit" id="submitButton" class="w-full inline-flex justify-center items-center gap-2 px-4 py-3 bg-primary-600 hover:bg-primary-700 text-white text-sm font-bold rounded-xl shadow-sm shadow-primary-600/20 transition-all focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                            <i class="fas fa-plus"></i>
                            <span>Save Specifications</span>
                        </button>
                    </div>
                </form>
            </div>

            <!-- RIGHT COLUMN: DATA TABLE -->
            <div class="lg:col-span-8 space-y-4">
                
                <!-- Filters & Search -->
                <div class="bg-white p-4 rounded-xl shadow-sm border border-slate-200 flex flex-col sm:flex-row gap-4 justify-between items-center">
                    <form method="GET" action="" class="w-full sm:w-auto flex items-center gap-3">
                        <div class="relative min-w-[200px]">
                            <select name="brand" onchange="this.form.submit()" class="block w-full pl-3 pr-10 py-2 border border-slate-200 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500 appearance-none bg-slate-50 font-medium text-slate-700">
                                <option value="">All Brands</option>
                                <?php 
                                $brands_result->data_seek(0);
                                while ($brand = $brands_result->fetch_assoc()): 
                                ?>
                                    <option value="<?php echo htmlspecialchars($brand['brand']); ?>" <?php echo $current_brand_filter === $brand['brand'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($brand['brand']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                            <div class="absolute inset-y-0 right-0 flex items-center px-2 pointer-events-none text-slate-500">
                                <i class="fas fa-chevron-down text-xs"></i>
                            </div>
                        </div>
                        <?php if ($current_brand_filter): ?>
                            <a href="?brand=" class="text-xs font-semibold text-slate-400 hover:text-red-500 px-2 py-1 transition-colors">Clear</a>
                        <?php endif; ?>
                    </form>
                    
                    <div class="text-sm text-slate-500 font-medium">
                        Showing <span class="text-slate-900 font-bold"><?php echo $general_list_result->num_rows; ?></span> records
                    </div>
                </div>

                <!-- Table -->
                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-200">
                                    <th class="py-3 px-4 text-xs font-bold text-slate-500 uppercase tracking-wider">Device Model</th>
                                    <th class="py-3 px-4 text-xs font-bold text-slate-500 uppercase tracking-wider">Launch Date</th>
                                    <th class="py-3 px-4 text-xs font-bold text-slate-500 uppercase tracking-wider">Software</th>
                                    <th class="py-3 px-4 text-xs font-bold text-slate-500 uppercase tracking-wider text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php if ($general_list_result->num_rows > 0): ?>
                                    <?php while ($row = $general_list_result->fetch_assoc()): ?>
                                    <tr class="hover:bg-slate-50/80 transition-colors group">
                                        <td class="py-3 px-4">
                                            <div class="font-bold text-slate-800"><?php echo htmlspecialchars($row['brand'] . ' ' . $row['model_name']); ?></div>
                                            <div class="text-xs text-slate-500 font-medium mt-0.5"><?php echo htmlspecialchars($row['brand']); ?></div>
                                        </td>
                                        <td class="py-3 px-4">
                                            <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-slate-100 text-slate-600 text-xs font-semibold">
                                                <i class="far fa-calendar text-slate-400"></i>
                                                <?php echo htmlspecialchars($row['launch_date']); ?>
                                            </div>
                                        </td>
                                        <td class="py-3 px-4">
                                            <div class="text-sm font-semibold text-slate-700"><?php echo htmlspecialchars($row['operating_system']); ?></div>
                                            <?php if ($row['custom_ui']): ?>
                                                <div class="text-xs text-slate-500 mt-0.5">UI: <?php echo htmlspecialchars($row['custom_ui']); ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-3 px-4 text-right">
                                            <div class="flex items-center justify-end gap-2 opacity-100 sm:opacity-0 group-hover:opacity-100 transition-opacity">
                                                <button onclick="editGeneral(<?php echo $row['device_id']; ?>)" class="w-8 h-8 rounded-lg bg-white border border-slate-200 text-slate-500 hover:text-primary-600 hover:border-primary-200 hover:bg-primary-50 shadow-sm flex items-center justify-center transition-all" title="Edit">
                                                    <i class="fas fa-pencil-alt text-xs"></i>
                                                </button>
                                                <button onclick="showDeleteModal(<?php echo $row['general_id']; ?>, '<?php echo htmlspecialchars(addslashes($row['brand'] . ' ' . $row['model_name'])); ?>', '<?php echo htmlspecialchars(addslashes($row['launch_date'])); ?>', '<?php echo htmlspecialchars(addslashes($row['operating_system'])); ?>', '<?php echo htmlspecialchars(addslashes($row['custom_ui'] ?: 'N/A')); ?>')" class="w-8 h-8 rounded-lg bg-white border border-slate-200 text-slate-500 hover:text-red-600 hover:border-red-200 hover:bg-red-50 shadow-sm flex items-center justify-center transition-all" title="Delete">
                                                    <i class="fas fa-trash text-xs"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="4" class="py-12 text-center">
                                            <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-slate-100 text-slate-400 mb-4">
                                                <i class="fas fa-folder-open text-2xl"></i>
                                            </div>
                                            <h3 class="text-lg font-bold text-slate-700">No Records Found</h3>
                                            <p class="text-slate-500 mt-1">Try adjusting your filters or add new device specs.</p>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                    <div class="px-6 py-4 border-t border-slate-100 bg-slate-50 flex items-center justify-between">
                        <div class="text-sm text-slate-500 font-medium">
                            Page <span class="text-slate-900 font-bold"><?php echo $page; ?></span> of <?php echo $total_pages; ?>
                        </div>
                        <div class="flex gap-2">
                            <?php if ($page > 1): ?>
                                <a href="?page=<?php echo $page - 1; ?>&brand=<?php echo urlencode($current_brand_filter); ?>" class="px-3 py-1.5 rounded-lg bg-white border border-slate-200 text-slate-600 hover:bg-slate-50 hover:text-primary-600 text-sm font-semibold transition-colors shadow-sm">
                                    <i class="fas fa-chevron-left mr-1 text-xs"></i> Prev
                                </a>
                            <?php endif; ?>
                            
                            <?php if ($page < $total_pages): ?>
                                <a href="?page=<?php echo $page + 1; ?>&brand=<?php echo urlencode($current_brand_filter); ?>" class="px-3 py-1.5 rounded-lg bg-white border border-slate-200 text-slate-600 hover:bg-slate-50 hover:text-primary-600 text-sm font-semibold transition-colors shadow-sm">
                                    Next <i class="fas fa-chevron-right ml-1 text-xs"></i>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            
        </div>
    </main>

    <!-- ==== Smart Toast Notification ==== -->
    <div id="toastNotification" class="fixed bottom-6 left-1/2 -translate-x-1/2 z-50 flex items-center gap-3 px-5 py-3 rounded-xl shadow-lg shadow-slate-200/50 hidden" style="background: white; border: 1px solid #e2e8f0;">
        <i id="toastIcon" class="fas fa-check-circle text-green-500 text-lg"></i>
        <span id="toastMessage" class="text-slate-700 font-semibold text-sm">Action successful</span>
    </div>

    <!-- ==== Dynamic Action Modal ==== -->
    <div id="customModal" class="fixed inset-0 z-[100] hidden">
        <div class="absolute inset-0 bg-slate-900/40 backdrop-blur-sm transition-opacity" id="modalBackdrop"></div>
        <div class="fixed inset-0 z-10 overflow-y-auto">
            <div class="flex min-h-full items-end justify-center p-4 text-center sm:items-center sm:p-0">
                <div class="relative transform overflow-hidden rounded-2xl bg-white text-left shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-md border border-slate-100">
                    <div class="bg-white px-4 pb-4 pt-5 sm:p-6 sm:pb-4">
                        <div class="sm:flex sm:items-start">
                            <div id="modalIconBox" class="mx-auto flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-full bg-blue-100 sm:mx-0 sm:h-10 sm:w-10">
                                <i id="modalIcon" class="fas fa-info-circle text-blue-600"></i>
                            </div>
                            <div class="mt-3 text-center sm:ml-4 sm:mt-0 sm:text-left w-full">
                                <h3 class="text-lg font-bold leading-6 text-slate-900" id="modalTitle">Confirm Action</h3>
                                <div class="mt-2">
                                    <p class="text-sm text-slate-500" id="modalText">Are you sure you want to proceed?</p>
                                </div>
                                
                                <!-- Data Preview Card -->
                                <div id="modalDataPreview" class="mt-4 bg-slate-50 rounded-xl p-4 border border-slate-200 hidden">
                                    <!-- Dynamic content goes here -->
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="bg-slate-50 px-4 py-3 sm:flex sm:flex-row-reverse sm:px-6 border-t border-slate-100 gap-2">
                        <button type="button" id="modalConfirmBtn" class="inline-flex w-full justify-center rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-blue-500 sm:w-auto transition-colors">
                            Confirm
                        </button>
                        <button type="button" id="modalCancelBtn" class="mt-3 inline-flex w-full justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-900 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 sm:mt-0 sm:w-auto transition-colors">
                            Cancel
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>


    <script>
        let toastTimeout;
        const modal = document.getElementById('customModal');
        const modalBackdrop = document.getElementById('modalBackdrop');

        $(document).ready(function() {
            // Initialize Select2 with Tailwind styling applied via CSS
            $('#device_id').select2({
                placeholder: "-- Choose a Model --",
                width: '100%',
                allowClear: true
            });

            // Form Submit Interception -> Modal
            $('#generalForm').on('submit', function(e) {
                e.preventDefault();
                
                const formData = new FormData(this);
                const action = $('#formAction').val();
                
                // Extract Data
                const deviceSelect = document.getElementById('device_id');
                const deviceName = deviceSelect.options[deviceSelect.selectedIndex].text.trim();
                const launchDate = document.getElementById('launch_date').value;
                const os = document.getElementById('operating_system').value;
                const ui = document.getElementById('custom_ui').value || 'N/A';
                
                // Style Modal for Add/Update
                const title = action === 'insert' ? 'Confirm Addition' : 'Confirm Update';
                const actionText = action === 'insert' ? 'add' : 'update';
                const themeColor = action === 'insert' ? 'green' : 'yellow';
                
                document.getElementById('modalTitle').innerText = title;
                
                const iconBox = document.getElementById('modalIconBox');
                iconBox.className = `mx-auto flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-full sm:mx-0 sm:h-10 sm:w-10 bg-${themeColor}-100`;
                
                const icon = document.getElementById('modalIcon');
                icon.className = `fas fa-${action === 'insert' ? 'plus' : 'save'} text-${themeColor}-600`;
                if(themeColor === 'yellow') icon.className = icon.className.replace('yellow-600', 'amber-500'); // specific for tailwind yellow
                
                document.getElementById('modalText').innerHTML = `You are about to <span class="font-bold text-slate-700">${actionText}</span> specs for <span class="font-bold text-slate-800">${deviceName}</span>.`;
                
                // Build Preview
                const previewHtml = `
                    <div class="grid grid-cols-[100px_1fr] gap-y-2 text-sm">
                        <div class="font-bold text-slate-400 uppercase text-[10px] tracking-wider flex items-center">Launch Date</div>
                        <div class="font-semibold text-slate-800">${launchDate}</div>
                        <div class="font-bold text-slate-400 uppercase text-[10px] tracking-wider flex items-center">OS</div>
                        <div class="font-semibold text-slate-800">${os}</div>
                        <div class="font-bold text-slate-400 uppercase text-[10px] tracking-wider flex items-center">Custom UI</div>
                        <div class="font-semibold text-slate-800">${ui}</div>
                    </div>
                `;
                document.getElementById('modalDataPreview').innerHTML = previewHtml;
                document.getElementById('modalDataPreview').classList.remove('hidden');
                
                // Config Button
                const confirmBtn = document.getElementById('modalConfirmBtn');
                let btnColor = action === 'insert' ? 'bg-green-600 hover:bg-green-500' : 'bg-amber-500 hover:bg-amber-400';
                confirmBtn.className = `inline-flex w-full justify-center rounded-lg px-4 py-2.5 text-sm font-semibold text-white shadow-sm sm:w-auto transition-colors ${btnColor}`;
                confirmBtn.innerHTML = action === 'insert' ? '<i class="fas fa-check mr-2"></i> Yes, Add' : '<i class="fas fa-save mr-2"></i> Yes, Update';
                
                // Re-attach event (to prevent duplicates)
                const newConfirmBtn = confirmBtn.cloneNode(true);
                confirmBtn.parentNode.replaceChild(newConfirmBtn, confirmBtn);
                newConfirmBtn.addEventListener('click', () => {
                    executeSubmit(formData);
                    closeModal();
                });
                
                openModal();
            });
        });

        function executeSubmit(formData) {
            $.ajax({
                url: 'general.php',
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        showToast(response.message, false);
                        setTimeout(() => { window.location.reload(); }, 1200);
                    }
                },
                error: function(xhr) {
                    let errorMessage = 'An error occurred.';
                    if (xhr.responseJSON && xhr.responseJSON.error) errorMessage = xhr.responseJSON.error;
                    else if (xhr.responseJSON && xhr.responseJSON.errors) errorMessage = xhr.responseJSON.errors.join(' ');
                    showToast(errorMessage, true);
                }
            });
        }

        function editGeneral(device_id) {
            $.ajax({
                url: 'general.php?action=get_details',
                type: 'GET',
                data: { device_id: device_id },
                dataType: 'json',
                success: function(data) {
                    if (data) {
                        $('#formAction').val('update');
                        $('#update_device_id').val(device_id);
                        
                        $('#device_id').val(device_id).trigger('change');
                        $('#device_id').prop('disabled', true);
                        
                        $('#launch_date').val(data.launch_date);
                        $('#operating_system').val(data.operating_system);
                        $('#custom_ui').val(data.custom_ui);

                        // Update UI
                        $('#formTitle').html('<span class="w-8 h-8 rounded-lg bg-amber-100 text-amber-500 flex items-center justify-center"><i class="fas fa-pencil-alt text-sm"></i></span> Edit Device Specs');
                        
                        const subBtn = $('#submitButton');
                        subBtn.html('<i class="fas fa-save"></i> <span>Update Specifications</span>');
                        subBtn.removeClass('bg-primary-600 hover:bg-primary-700 shadow-primary-600/20')
                              .addClass('bg-amber-500 hover:bg-amber-600 shadow-amber-500/20');
                        
                        $('#resetFormBtn').removeClass('hidden');
                        
                        window.scrollTo({ top: 0, behavior: 'smooth' });
                    }
                },
                error: function() { showToast('Error fetching data.', true); }
            });
        }

        function resetForm() {
            $('#generalForm')[0].reset();
            $('#formAction').val('insert');
            $('#update_device_id').val('');
            $('#device_id').val('').trigger('change').prop('disabled', false);
            
            $('#formTitle').html('<span class="w-8 h-8 rounded-lg bg-primary-100 text-primary-600 flex items-center justify-center"><i class="fas fa-plus text-sm"></i></span> Add Device Specs');
            
            const subBtn = $('#submitButton');
            subBtn.html('<i class="fas fa-plus"></i> <span>Save Specifications</span>');
            subBtn.removeClass('bg-amber-500 hover:bg-amber-600 shadow-amber-500/20')
                  .addClass('bg-primary-600 hover:bg-primary-700 shadow-primary-600/20');
            
            $('#resetFormBtn').addClass('hidden');
        }

        function showDeleteModal(general_id, deviceName, launchDate, os, ui) {
            document.getElementById('modalTitle').innerText = 'Delete Specification';
            
            const iconBox = document.getElementById('modalIconBox');
            iconBox.className = 'mx-auto flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-full sm:mx-0 sm:h-10 sm:w-10 bg-red-100';
            
            const icon = document.getElementById('modalIcon');
            icon.className = 'fas fa-exclamation-triangle text-red-600';
            
            document.getElementById('modalText').innerHTML = `Are you sure you want to <strong class="text-red-600">delete</strong> the specs for <span class="font-bold text-slate-800">${deviceName}</span>?`;
            
            const previewHtml = `
                <div class="grid grid-cols-[100px_1fr] gap-y-2 text-sm">
                    <div class="font-bold text-slate-400 uppercase text-[10px] tracking-wider flex items-center">Launch Date</div>
                    <div class="font-semibold text-slate-800">${launchDate}</div>
                    <div class="font-bold text-slate-400 uppercase text-[10px] tracking-wider flex items-center">OS</div>
                    <div class="font-semibold text-slate-800">${os}</div>
                    <div class="font-bold text-slate-400 uppercase text-[10px] tracking-wider flex items-center">Custom UI</div>
                    <div class="font-semibold text-slate-800">${ui}</div>
                </div>
            `;
            document.getElementById('modalDataPreview').innerHTML = previewHtml;
            document.getElementById('modalDataPreview').classList.remove('hidden');
            
            const confirmBtn = document.getElementById('modalConfirmBtn');
            confirmBtn.className = 'inline-flex w-full justify-center rounded-lg bg-red-600 hover:bg-red-500 px-4 py-2.5 text-sm font-semibold text-white shadow-sm sm:w-auto transition-colors';
            confirmBtn.innerHTML = '<i class="fas fa-trash-alt mr-2"></i> Delete';
            
            const newConfirmBtn = confirmBtn.cloneNode(true);
            confirmBtn.parentNode.replaceChild(newConfirmBtn, confirmBtn);
            newConfirmBtn.addEventListener('click', () => {
                deleteGeneral(general_id);
                closeModal();
            });
            
            openModal();
        }

        function deleteGeneral(general_id) {
            $.ajax({
                url: 'general.php',
                type: 'POST',
                data: { delete_general_id: general_id },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        showToast(response.message, false);
                        setTimeout(() => { window.location.reload(); }, 1200);
                    }
                },
                error: function(xhr) {
                    showToast('Error deleting record.', true);
                }
            });
        }

        // --- Modal & Toast Utils ---
        function openModal() {
            modal.classList.remove('hidden');
            // Small delay for transition
            setTimeout(() => {
                modal.querySelector('.transform').classList.remove('scale-95', 'opacity-0');
            }, 10);
        }

        function closeModal() {
            modal.classList.add('hidden');
        }

        document.getElementById('modalCancelBtn').addEventListener('click', closeModal);
        modalBackdrop.addEventListener('click', closeModal);

        function showToast(message, isError = false) {
            const toast = document.getElementById('toastNotification');
            const toastMessage = document.getElementById('toastMessage');
            const toastIcon = document.getElementById('toastIcon');
            
            if (toastTimeout) clearTimeout(toastTimeout);

            toastMessage.textContent = message;
            
            if (isError) {
                toastIcon.className = 'fas fa-exclamation-circle text-red-500 text-lg';
                toast.style.borderColor = '#fee2e2';
                toast.style.background = '#fef2f2';
            } else {
                toastIcon.className = 'fas fa-check-circle text-green-500 text-lg';
                toast.style.borderColor = '#dcfce7';
                toast.style.background = '#f0fdf4';
            }
            
            toast.classList.remove('hidden');
            toast.classList.add('toast-show');

            toastTimeout = setTimeout(() => {
                toast.classList.remove('toast-show');
                toast.classList.add('hidden');
            }, 3000);
        }
    </script>
</body>
</html>
