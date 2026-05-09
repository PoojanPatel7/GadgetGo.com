<?php
session_start();

// Check if admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

// --- Database Connection ---
require_once 'db.php'; 
// db.php handles the creation of $conn and error checking
// ---------------------------

// Handle logout
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: login.php");
    exit();
}

// Fetch devices for the dropdown
$devices_result = $conn->query("SELECT device_id, brand, model_name FROM device");

// Initialize variables
$message = '';
$selected_device_id = null;
$design_data = $camera_data = $general_data = $display_data = $key_specs_data = $network_connectivity_data = $multimedia_data = $storage_data = $sensor_data = $battery_data = null;

// Check if a device is selected
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['check_device'])) {
    $selected_device_id = filter_input(INPUT_POST, 'device_id', FILTER_VALIDATE_INT);
    if ($selected_device_id) {
        // Fetch data for the selected device from all tables
        $tables = [
            'design' => 'design_id',
            'camera' => 'camera_id',
            'general' => 'general_id',
            'display' => 'display_id',
            'key_specs' => 'spec_id',
            'network_connectivity' => 'network_connectivity_id',
            'multimedia' => 'multimedia_id',
            'storage' => 'storage_id',
            'sensors' => 'sensor_id',
            'battery' => 'battery_id'
        ];
        foreach ($tables as $table => $id_field) {
            $stmt = $conn->prepare("SELECT * FROM `$table` WHERE device_id = ?");
            $stmt->bind_param("i", $selected_device_id);
            $stmt->execute();
            ${"{$table}_data"} = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }
    }
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sections = [
        'design' => [
            'fields' => ['height', 'width', 'thickness', 'weight', 'build_material', 'colours', 'waterproof', 'ruggedness'],
            'types' => "sssssssii",
            'required' => ['height', 'width', 'thickness', 'weight']
        ],
        'camera' => [
            'fields' => ['camera', 'resolution', 'autofocus', 'ois', 'flash', 'image_resolution', 'settings', 'shooting_modes', 'camera_features', 'video_recording', 'video_recording_features', 'camera_setup'],
            'types' => "sssiisssssis",
            'required' => ['camera', 'resolution']
        ],
        'general' => [
            'fields' => ['launch_date', 'operating_system', 'custom_ui'],
            'types' => "sss",
            'required' => ['launch_date', 'operating_system']
        ],
        'display' => [
            'fields' => ['display_type', 'screen_size', 'resolution', 'peak_brightness', 'refresh_rate', 'aspect_ratio', 'pixel_density', 'screen_to_body_ratio', 'screen_protection', 'bezel_less_display', 'touch_screen', 'hdr_support'],
            'types' => "ssssssdssiii",
            'required' => ['display_type', 'screen_size', 'resolution']
        ],
        'key_specs' => [
            'fields' => ['ram', 'processor', 'rear_camera', 'front_camera', 'battery', 'display'],
            'types' => "ssssss",
            'required' => ['ram', 'processor', 'rear_camera', 'front_camera', 'battery', 'display']
        ],
        'network_connectivity' => [
            'fields' => ['sim_slots', 'sim_size', 'network_support', 'volte', 'sim_1', 'sim_2', 'sar_value', 'wifi', 'wifi_features', 'wifi_calling', 'bluetooth', 'gps', 'nfc', 'usb_connectivity'],
            'types' => "sssisssissssis",
            'required' => ['sim_slots', 'sim_size', 'network_support']
        ],
        'multimedia' => [
            'fields' => ['fm_radio', 'stereo_speakers', 'loudspeaker', 'audio_jack'],
            'types' => "iiis",
            'required' => []
        ],
        'storage' => [
            'fields' => ['internal_memory', 'expandable_memory', 'user_available_storage', 'storage_type', 'usb_otg'],
            'types' => "ssssi",
            'required' => ['internal_memory']
        ],
        'sensors' => [
            'fields' => ['fingerprint_sensor', 'fingerprint_sensor_position', 'fingerprint_sensor_type', 'other_sensors'],
            'types' => "isss",
            'required' => []
        ],
        'battery' => [
            'fields' => ['capacity', 'type', 'removable', 'talk_time', 'wireless_charging', 'quick_charging', 'usb_type_c'],
            'types' => "sssisii",
            'required' => ['capacity', 'type']
        ]
    ];

    foreach ($sections as $section => $config) {
        if (isset($_POST["submit_$section"])) {
            // Ensure selected_device_id is available if it came from a hidden input or session
            $device_id = filter_input(INPUT_POST, 'device_id', FILTER_VALIDATE_INT);
            if (!$device_id && $selected_device_id) {
                $device_id = $selected_device_id;
            }
            
            // Re-fetch data to determine insert vs update if needed, though simpler logic below
            // Ideally, we check if record exists for this ID
            $check_stmt = $conn->prepare("SELECT 1 FROM `$section` WHERE device_id = ?");
            $check_stmt->bind_param("i", $device_id);
            $check_stmt->execute();
            $exists = $check_stmt->get_result()->num_rows > 0;
            $check_stmt->close();

            $action = $exists ? 'update' : 'insert';
            
            $errors = [];
            $params = [];
            foreach ($config['fields'] as $field) {
                if (in_array($field, ['waterproof', 'ruggedness', 'ois', 'flash', 'video_recording', 'bezel_less_display', 'touch_screen', 'hdr_support', 'volte', 'wifi', 'wifi_calling', 'gps', 'nfc', 'fm_radio', 'stereo_speakers', 'loudspeaker', 'usb_otg', 'fingerprint_sensor', 'removable', 'wireless_charging', 'quick_charging', 'usb_type_c'])) {
                    ${$field} = isset($_POST[$field]) ? 1 : 0;
                } else {
                    ${$field} = filter_input(INPUT_POST, $field, FILTER_SANITIZE_STRING);
                    if (${$field} === '') ${$field} = null;
                }
                if (in_array($field, $config['required']) && empty(${$field})) {
                    $errors[] = ucfirst(str_replace('_', ' ', $field)) . " is required.";
                }
                $params[] = ${$field};
            }
            if ($section === 'battery' && !empty($capacity) && !preg_match('/^\d+\s*mAh$/', $capacity)) {
                $errors[] = "Capacity must be a number followed by 'mAh'.";
            }
            if ($section === 'general' && !empty($launch_date) && !preg_match("/^\d{4}-\d{2}-\d{2}$/", $launch_date)) {
                $errors[] = "Invalid date format. Use YYYY-MM-DD.";
            }

            if (empty($errors)) {
                if ($action === 'insert') {
                    $query = "INSERT INTO `$section` (device_id, " . implode(', ', $config['fields']) . ") VALUES (?, " . str_repeat('?,', count($config['fields']) - 1) . "?)";
                    $types = "i" . $config['types'];
                    // Prepend device_id to params for insert
                    array_unshift($params, $device_id);
                } else {
                    $query = "UPDATE `$section` SET " . implode(' = ?, ', $config['fields']) . " = ? WHERE device_id = ?";
                    $types = $config['types'] . "i";
                    $params[] = $device_id;
                }
                
                // Use the existing logic structure
                if ($action === 'insert') {
                     // Handled above by unshifting
                } 
                
                $stmt = $conn->prepare($query);
                $stmt->bind_param($types, ...$params);
                if ($stmt->execute()) {
                    $message = "<div class='success'>" . ucfirst($section) . " " . ($action === 'insert' ? 'added' : 'updated') . " successfully!</div>";
                    // Refresh data
                    $selected_device_id = $device_id; // Keep the device selected
                    $stmt = $conn->prepare("SELECT * FROM `$section` WHERE device_id = ?");
                    $stmt->bind_param("i", $selected_device_id);
                    $stmt->execute();
                    ${"{$section}_data"} = $stmt->get_result()->fetch_assoc();
                } else {
                    $message = "<div class='error'>Error: " . $stmt->error . "</div>";
                }
                $stmt->close();
            } else {
                $message = "<div class='error'>" . implode("<br>", $errors) . "</div>";
            }
            break;
        }
    }
}

// Handle delete requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_section']) && isset($_POST['delete_id'])) {
    $section = filter_input(INPUT_POST, 'delete_section', FILTER_SANITIZE_STRING);
    $delete_id = filter_input(INPUT_POST, 'delete_id', FILTER_VALIDATE_INT);
    if ($delete_id && $section) {
        $id_fields = [
            'design' => 'design_id',
            'camera' => 'camera_id',
            'general' => 'general_id',
            'display' => 'display_id',
            'key_specs' => 'spec_id',
            'network_connectivity' => 'network_connectivity_id',
            'multimedia' => 'multimedia_id',
            'storage' => 'storage_id',
            'sensors' => 'sensor_id',
            'battery' => 'battery_id'
        ];
        $id_field = $id_fields[$section];
        $stmt = $conn->prepare("DELETE FROM `$section` WHERE `$id_field` = ?");
        $stmt->bind_param("i", $delete_id);
        if ($stmt->execute()) {
            $message = "<div class='success'>" . ucfirst($section) . " deleted successfully!</div>";
        } else {
            $message = "<div class='error'>Error: " . $stmt->error . "</div>";
        }
        $stmt->close();
    } else {
        $message = "<div class='error'>Invalid delete request.</div>";
    }
}

// Pagination setup
$records_per_page = 5;
$pages = [];
$results = [];
$sections = array_keys($sections ?? []);
// Re-define sections array keys if not set (in case POST didn't run)
if (empty($sections)) {
     $sections = ['design', 'camera', 'general', 'display', 'key_specs', 'network_connectivity', 'multimedia', 'storage', 'sensors', 'battery'];
}

foreach ($sections as $section) {
    $pages[$section] = isset($_GET["{$section}_page"]) ? max(1, filter_input(INPUT_GET, "{$section}_page", FILTER_VALIDATE_INT)) : 1;
    $offset = ($pages[$section] - 1) * $records_per_page;
    $count_result = $conn->query("SELECT COUNT(*) as total FROM `$section`");
    $total_records = $count_result->fetch_assoc()['total'];
    $total_pages = ceil($total_records / $records_per_page);
    $pages["{$section}_total"] = $total_pages;
    $results[$section] = $conn->query("SELECT * FROM `$section` s JOIN device d ON s.device_id = d.device_id LIMIT $records_per_page OFFSET $offset");
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel - GadgetGo</title>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <style>
        body {
            font-family: 'Roboto', sans-serif;
            margin: 0;
            padding: 20px;
            background: linear-gradient(to bottom, #ffffff, #e6f0fa);
            min-height: 100vh;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
            background-color: #ffffff;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(30, 144, 255, 0.1);
        }
        h2 {
            text-align: center;
            color: #1e90ff;
            font-size: 24px;
            font-weight: 700;
        }
        .tabs {
            display: flex;
            flex-wrap: wrap;
            margin: 20px 0;
            border-bottom: 2px solid #b3d7ff;
        }
        .tab-button {
            flex: 1;
            padding: 10px;
            text-align: center;
            background-color: #f0f8ff;
            border: 1px solid #b3d7ff;
            border-bottom: none;
            cursor: pointer;
            transition: background-color 0.3s;
        }
        .tab-button.active {
            background-color: #1e90ff;
            color: white;
        }
        .tab-button:hover {
            background-color: #b3d7ff;
        }
        .tab-content {
            display: none;
            padding: 20px;
        }
        label {
            font-weight: 600;
            margin-bottom: 8px;
            display: block;
            color: #1e90ff;
        }
        input[type="text"], input[type="date"], input[type="number"], textarea, select {
            width: 100%;
            padding: 12px;
            margin-bottom: 15px;
            border: 1px solid #b3d7ff;
            border-radius: 5px;
            box-sizing: border-box;
            font-size: 16px;
        }
        textarea {
            resize: vertical;
            min-height: 100px;
        }
        input[type="submit"] {
            background-color: #1e90ff;
            color: white;
            padding: 12px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }
        input[type="submit"]:hover {
            background-color: #187bcd;
        }
        .success, .error {
            text-align: center;
            padding: 15px;
            border-radius: 5px;
            margin: 20px 0;
        }
        .success { background-color: #e6fffa; color: #1e90ff; border: 1px solid #b3d7ff; }
        .error { background-color: #ffe6e6; color: #dc3545; border: 1px solid #ff9999; }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        th, td {
            border: 1px solid #b3d7ff;
            padding: 12px;
            text-align: left;
        }
        th {
            background-color: #1e90ff;
            color: white;
        }
        tr:nth-child(even) { background-color: #f0f8ff; }
        .delete-btn {
            background-color: #dc3545;
            color: white;
            border: none;
            padding: 8px 12px;
            border-radius: 5px;
            cursor: pointer;
        }
        .delete-btn:hover { background-color: #c82333; }
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            justify-content: center;
            align-items: center;
        }
        .modal-content {
            background-color: #ffffff;
            padding: 20px;
            border-radius: 8px;
            max-width: 400px;
            width: 90%;
            text-align: center;
        }
        .modal-buttons button {
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            margin: 0 5px;
        }
        .modal-confirm { background-color: #dc3545; color: white; }
        .modal-cancel { background-color: #1e90ff; color: white; }
        .pagination {
            display: flex;
            justify-content: center;
            gap: 10px;
            margin-top: 20px;
        }
        .pagination a {
            padding: 10px 15px;
            background-color: #1e90ff;
            color: white;
            text-decoration: none;
            border-radius: 5px;
        }
        .pagination a.disabled { background-color: #b3d7ff; cursor: not-allowed; }
    </style>
</head>
<body>
<?php include 'admin_header.php'; ?>
<div class="container">
    <h2>Admin Panel</h2>
    <?php if ($message) echo $message; ?>

    <form method="POST" action="admin_device.php">
        <label for="device_id">Select Device:</label>
        <select name="device_id" id="device_id" class="device-select" required>
            <option value="">Select a Device</option>
            <?php while ($row = $devices_result->fetch_assoc()) { ?>
                <option value="<?php echo htmlspecialchars($row['device_id']); ?>" <?php echo $selected_device_id == $row['device_id'] ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($row['brand'] . ' ' . $row['model_name']); ?>
                </option>
            <?php } ?>
        </select>
        <input type="hidden" name="check_device" value="1">
        <input type="submit" value="Check Device">
    </form>

    <div class="tabs">
        <button class="tab-button active" data-tab="design">Design</button>
        <button class="tab-button" data-tab="camera">Camera</button>
        <button class="tab-button" data-tab="general">General</button>
        <button class="tab-button" data-tab="display">Display</button>
        <button class="tab-button" data-tab="key_specs">Key Specs</button>
        <button class="tab-button" data-tab="network_connectivity">Network Connectivity</button>
        <button class="tab-button" data-tab="multimedia">Multimedia</button>
        <button class="tab-button" data-tab="storage">Storage</button>
        <button class="tab-button" data-tab="sensors">Sensors</button>
        <button class="tab-button" data-tab="battery">Battery</button>
    </div>

    <div class="tab-content" id="design" style="display: block;">
        <h3>Design</h3>
        <?php if ($selected_device_id) { ?>
            <form method="POST" action="admin_device.php">
                <input type="hidden" name="device_id" value="<?php echo htmlspecialchars($selected_device_id); ?>">
                <label for="height">Height:</label>
                <input type="text" name="height" value="<?php echo $design_data ? htmlspecialchars($design_data['height']) : ''; ?>" required>
                <label for="width">Width:</label>
                <input type="text" name="width" value="<?php echo $design_data ? htmlspecialchars($design_data['width']) : ''; ?>" required>
                <label for="thickness">Thickness:</label>
                <input type="text" name="thickness" value="<?php echo $design_data ? htmlspecialchars($design_data['thickness']) : ''; ?>" required>
                <label for="weight">Weight:</label>
                <input type="text" name="weight" value="<?php echo $design_data ? htmlspecialchars($design_data['weight']) : ''; ?>" required>
                <label for="build_material">Build Material:</label>
                <input type="text" name="build_material" value="<?php echo $design_data ? htmlspecialchars($design_data['build_material']) : ''; ?>">
                <label for="colours">Colours:</label>
                <input type="text" name="colours" value="<?php echo $design_data ? htmlspecialchars($design_data['colours']) : ''; ?>">
                <label>Waterproof:</label>
                <input type="checkbox" name="waterproof" <?php echo $design_data && $design_data['waterproof'] ? 'checked' : ''; ?>>
                <label>Ruggedness:</label>
                <input type="checkbox" name="ruggedness" <?php echo $design_data && $design_data['ruggedness'] ? 'checked' : ''; ?>>
                <input type="submit" name="submit_design" value="<?php echo $design_data ? 'Update Design' : 'Save Design'; ?>">
            </form>
        <?php } ?>
        <h4>All Design Records</h4>
        <table>
            <tr><th>Device</th><th>Height</th><th>Width</th><th>Thickness</th><th>Weight</th><th>Build Material</th><th>Colours</th><th>Waterproof</th><th>Ruggedness</th><th>Action</th></tr>
            <?php while ($row = $results['design']->fetch_assoc()) { ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['brand'] . ' ' . $row['model_name']); ?></td>
                    <td><?php echo htmlspecialchars($row['height']); ?></td>
                    <td><?php echo htmlspecialchars($row['width']); ?></td>
                    <td><?php echo htmlspecialchars($row['thickness']); ?></td>
                    <td><?php echo htmlspecialchars($row['weight']); ?></td>
                    <td><?php echo htmlspecialchars($row['build_material'] ?: 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($row['colours'] ?: 'N/A'); ?></td>
                    <td><?php echo $row['waterproof'] ? 'Yes' : 'No'; ?></td>
                    <td><?php echo $row['ruggedness'] ? 'Yes' : 'No'; ?></td>
                    <td><button class="delete-btn" onclick="showDeleteModal('design', <?php echo $row['design_id']; ?>, '<?php echo htmlspecialchars($row['brand'] . ' ' . $row['model_name'], ENT_QUOTES); ?>')">Delete</button></td>
                </tr>
            <?php } ?>
        </table>
        <div class="pagination">
            <?php if ($pages['design'] > 1) { ?><a href="?design_page=<?php echo $pages['design'] - 1; ?>&camera_page=<?php echo $pages['camera']; ?>">Previous</a><?php } else { ?><a class="disabled">Previous</a><?php } ?>
            <?php if ($pages['design'] < $pages['design_total']) { ?><a href="?design_page=<?php echo $pages['design'] + 1; ?>&camera_page=<?php echo $pages['camera']; ?>">Next</a><?php } else { ?><a class="disabled">Next</a><?php } ?>
        </div>
    </div>

    <div class="tab-content" id="camera">
        <h3>Camera</h3>
        <?php if ($selected_device_id) { ?>
            <form method="POST" action="admin_device.php">
                <input type="hidden" name="device_id" value="<?php echo htmlspecialchars($selected_device_id); ?>">
                <label for="camera">Camera:</label>
                <input type="text" name="camera" value="<?php echo $camera_data ? htmlspecialchars($camera_data['camera']) : ''; ?>" required>
                <label for="resolution">Resolution:</label>
                <input type="text" name="resolution" value="<?php echo $camera_data ? htmlspecialchars($camera_data['resolution']) : ''; ?>" required>
                <label for="autofocus">Autofocus:</label>
                <input type="text" name="autofocus" value="<?php echo $camera_data ? htmlspecialchars($camera_data['autofocus']) : ''; ?>">
                <label>OIS:</label>
                <input type="checkbox" name="ois" <?php echo $camera_data && $camera_data['ois'] ? 'checked' : ''; ?>>
                <label>Flash:</label>
                <input type="checkbox" name="flash" <?php echo $camera_data && $camera_data['flash'] ? 'checked' : ''; ?>>
                <label for="image_resolution">Image Resolution:</label>
                <input type="text" name="image_resolution" value="<?php echo $camera_data ? htmlspecialchars($camera_data['image_resolution']) : ''; ?>">
                <label for="settings">Settings:</label>
                <textarea name="settings"><?php echo $camera_data ? htmlspecialchars($camera_data['settings']) : ''; ?></textarea>
                <label for="shooting_modes">Shooting Modes:</label>
                <textarea name="shooting_modes"><?php echo $camera_data ? htmlspecialchars($camera_data['shooting_modes']) : ''; ?></textarea>
                <label for="camera_features">Camera Features:</label>
                <textarea name="camera_features"><?php echo $camera_data ? htmlspecialchars($camera_data['camera_features']) : ''; ?></textarea>
                <label>Video Recording:</label>
                <input type="checkbox" name="video_recording" <?php echo $camera_data && $camera_data['video_recording'] ? 'checked' : ''; ?>>
                <label for="video_recording_features">Video Recording Features:</label>
                <textarea name="video_recording_features"><?php echo $camera_data ? htmlspecialchars($camera_data['video_recording_features']) : ''; ?></textarea>
                <label for="camera_setup">Camera Setup:</label>
                <input type="text" name="camera_setup" value="<?php echo $camera_data ? htmlspecialchars($camera_data['camera_setup']) : ''; ?>">
                <input type="submit" name="submit_camera" value="<?php echo $camera_data ? 'Update Camera' : 'Save Camera'; ?>">
            </form>
        <?php } ?>
        <h4>All Camera Records</h4>
        <table>
            <tr><th>Device</th><th>Camera</th><th>Resolution</th><th>Autofocus</th><th>OIS</th><th>Flash</th><th>Image Resolution</th><th>Settings</th><th>Shooting Modes</th><th>Features</th><th>Video</th><th>Video Features</th><th>Setup</th><th>Action</th></tr>
            <?php while ($row = $results['camera']->fetch_assoc()) { ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['brand'] . ' ' . $row['model_name']); ?></td>
                    <td><?php echo htmlspecialchars($row['camera']); ?></td>
                    <td><?php echo htmlspecialchars($row['resolution']); ?></td>
                    <td><?php echo htmlspecialchars($row['autofocus'] ?: 'N/A'); ?></td>
                    <td><?php echo $row['ois'] ? 'Yes' : 'No'; ?></td>
                    <td><?php echo $row['flash'] ? 'Yes' : 'No'; ?></td>
                    <td><?php echo htmlspecialchars($row['image_resolution'] ?: 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($row['settings'] ?: 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($row['shooting_modes'] ?: 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($row['camera_features'] ?: 'N/A'); ?></td>
                    <td><?php echo $row['video_recording'] ? 'Yes' : 'No'; ?></td>
                    <td><?php echo htmlspecialchars($row['video_recording_features'] ?: 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($row['camera_setup'] ?: 'N/A'); ?></td>
                    <td><button class="delete-btn" onclick="showDeleteModal('camera', <?php echo $row['camera_id']; ?>, '<?php echo htmlspecialchars($row['brand'] . ' ' . $row['model_name'], ENT_QUOTES); ?>')">Delete</button></td>
                </tr>
            <?php } ?>
        </table>
        <div class="pagination">
            <?php if ($pages['camera'] > 1) { ?><a href="?design_page=<?php echo $pages['design']; ?>&camera_page=<?php echo $pages['camera'] - 1; ?>">Previous</a><?php } else { ?><a class="disabled">Previous</a><?php } ?>
            <?php if ($pages['camera'] < $pages['camera_total']) { ?><a href="?design_page=<?php echo $pages['design']; ?>&camera_page=<?php echo $pages['camera'] + 1; ?>">Next</a><?php } else { ?><a class="disabled">Next</a><?php } ?>
        </div>
    </div>

    <div class="tab-content" id="general">
        <h3>General</h3>
        <?php if ($selected_device_id) { ?>
            <form method="POST" action="admin_device.php">
                <input type="hidden" name="device_id" value="<?php echo htmlspecialchars($selected_device_id); ?>">
                <label for="launch_date">Launch Date:</label>
                <input type="date" name="launch_date" value="<?php echo $general_data ? htmlspecialchars($general_data['launch_date']) : ''; ?>" required>
                <label for="operating_system">Operating System:</label>
                <input type="text" name="operating_system" value="<?php echo $general_data ? htmlspecialchars($general_data['operating_system']) : ''; ?>" required>
                <label for="custom_ui">Custom UI:</label>
                <input type="text" name="custom_ui" value="<?php echo $general_data ? htmlspecialchars($general_data['custom_ui']) : ''; ?>">
                <input type="submit" name="submit_general" value="<?php echo $general_data ? 'Update General' : 'Save General'; ?>">
            </form>
        <?php } ?>
        <h4>All General Records</h4>
        <table>
            <tr><th>Device</th><th>Launch Date</th><th>Operating System</th><th>Custom UI</th><th>Action</th></tr>
            <?php while ($row = $results['general']->fetch_assoc()) { ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['brand'] . ' ' . $row['model_name']); ?></td>
                    <td><?php echo htmlspecialchars($row['launch_date']); ?></td>
                    <td><?php echo htmlspecialchars($row['operating_system']); ?></td>
                    <td><?php echo htmlspecialchars($row['custom_ui'] ?: 'N/A'); ?></td>
                    <td><button class="delete-btn" onclick="showDeleteModal('general', <?php echo $row['general_id']; ?>, '<?php echo htmlspecialchars($row['brand'] . ' ' . $row['model_name'], ENT_QUOTES); ?>')">Delete</button></td>
                </tr>
            <?php } ?>
        </table>
        <div class="pagination">
            <?php if ($pages['general'] > 1) { ?><a href="?general_page=<?php echo $pages['general'] - 1; ?>">Previous</a><?php } else { ?><a class="disabled">Previous</a><?php } ?>
            <?php if ($pages['general'] < $pages['general_total']) { ?><a href="?general_page=<?php echo $pages['general'] + 1; ?>">Next</a><?php } else { ?><a class="disabled">Next</a><?php } ?>
        </div>
    </div>

    <div class="tab-content" id="display">
        <h3>Display</h3>
        <?php if ($selected_device_id) { ?>
            <form method="POST" action="admin_device.php">
                <input type="hidden" name="device_id" value="<?php echo htmlspecialchars($selected_device_id); ?>">
                <label for="display_type">Display Type:</label>
                <input type="text" name="display_type" value="<?php echo $display_data ? htmlspecialchars($display_data['display_type']) : ''; ?>" required>
                <label for="screen_size">Screen Size:</label>
                <input type="text" name="screen_size" value="<?php echo $display_data ? htmlspecialchars($display_data['screen_size']) : ''; ?>" required>
                <label for="resolution">Resolution:</label>
                <input type="text" name="resolution" value="<?php echo $display_data ? htmlspecialchars($display_data['resolution']) : ''; ?>" required>
                <label for="peak_brightness">Peak Brightness:</label>
                <input type="text" name="peak_brightness" value="<?php echo $display_data ? htmlspecialchars($display_data['peak_brightness']) : ''; ?>">
                <label for="refresh_rate">Refresh Rate:</label>
                <input type="text" name="refresh_rate" value="<?php echo $display_data ? htmlspecialchars($display_data['refresh_rate']) : ''; ?>">
                <label for="aspect_ratio">Aspect Ratio:</label>
                <input type="text" name="aspect_ratio" value="<?php echo $display_data ? htmlspecialchars($display_data['aspect_ratio']) : ''; ?>">
                <label for="pixel_density">Pixel Density:</label>
                <input type="text" name="pixel_density" value="<?php echo $display_data ? htmlspecialchars($display_data['pixel_density']) : ''; ?>">
                <label for="screen_to_body_ratio">Screen-to-Body Ratio:</label>
                <input type="number" step="0.01" name="screen_to_body_ratio" value="<?php echo $display_data ? htmlspecialchars($display_data['screen_to_body_ratio']) : ''; ?>">
                <label for="screen_protection">Screen Protection:</label>
                <input type="text" name="screen_protection" value="<?php echo $display_data ? htmlspecialchars($display_data['screen_protection']) : ''; ?>">
                <label>Bezel-less Display:</label>
                <input type="checkbox" name="bezel_less_display" <?php echo $display_data && $display_data['bezel_less_display'] ? 'checked' : ''; ?>>
                <label>Touch Screen:</label>
                <input type="checkbox" name="touch_screen" <?php echo $display_data ? ($display_data['touch_screen'] ? 'checked' : '') : 'checked'; ?>>
                <label>HDR Support:</label>
                <input type="checkbox" name="hdr_support" <?php echo $display_data && $display_data['hdr_support'] ? 'checked' : ''; ?>>
                <input type="submit" name="submit_display" value="<?php echo $display_data ? 'Update Display' : 'Save Display'; ?>">
            </form>
        <?php } ?>
        <h4>All Display Records</h4>
        <table>
            <tr><th>Device</th><th>Type</th><th>Size</th><th>Resolution</th><th>Brightness</th><th>Refresh Rate</th><th>Aspect Ratio</th><th>Pixel Density</th><th>Screen-to-Body</th><th>Protection</th><th>Bezel-less</th><th>Touch</th><th>HDR</th><th>Action</th></tr>
            <?php while ($row = $results['display']->fetch_assoc()) { ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['brand'] . ' ' . $row['model_name']); ?></td>
                    <td><?php echo htmlspecialchars($row['display_type']); ?></td>
                    <td><?php echo htmlspecialchars($row['screen_size']); ?></td>
                    <td><?php echo htmlspecialchars($row['resolution']); ?></td>
                    <td><?php echo htmlspecialchars($row['peak_brightness'] ?: 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($row['refresh_rate'] ?: 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($row['aspect_ratio'] ?: 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($row['pixel_density'] ?: 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($row['screen_to_body_ratio'] ?: 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($row['screen_protection'] ?: 'N/A'); ?></td>
                    <td><?php echo $row['bezel_less_display'] ? 'Yes' : 'No'; ?></td>
                    <td><?php echo $row['touch_screen'] ? 'Yes' : 'No'; ?></td>
                    <td><?php echo $row['hdr_support'] ? 'Yes' : 'No'; ?></td>
                    <td><button class="delete-btn" onclick="showDeleteModal('display', <?php echo $row['display_id']; ?>, '<?php echo htmlspecialchars($row['brand'] . ' ' . $row['model_name'], ENT_QUOTES); ?>')">Delete</button></td>
                </tr>
            <?php } ?>
        </table>
        <div class="pagination">
            <?php if ($pages['display'] > 1) { ?><a href="?display_page=<?php echo $pages['display'] - 1; ?>">Previous</a><?php } else { ?><a class="disabled">Previous</a><?php } ?>
            <?php if ($pages['display'] < $pages['display_total']) { ?><a href="?display_page=<?php echo $pages['display'] + 1; ?>">Next</a><?php } else { ?><a class="disabled">Next</a><?php } ?>
        </div>
    </div>

    <div class="tab-content" id="key_specs">
        <h3>Key Specs</h3>
        <?php if ($selected_device_id) { ?>
            <form method="POST" action="admin_device.php">
                <input type="hidden" name="device_id" value="<?php echo htmlspecialchars($selected_device_id); ?>">
                <label for="ram">RAM:</label>
                <input type="text" name="ram" value="<?php echo $key_specs_data ? htmlspecialchars($key_specs_data['RAM']) : ''; ?>" required>
                <label for="processor">Processor:</label>
                <input type="text" name="processor" value="<?php echo $key_specs_data ? htmlspecialchars($key_specs_data['Processor']) : ''; ?>" required>
                <label for="rear_camera">Rear Camera:</label>
                <input type="text" name="rear_camera" value="<?php echo $key_specs_data ? htmlspecialchars($key_specs_data['Rear_Camera']) : ''; ?>" required>
                <label for="front_camera">Front Camera:</label>
                <input type="text" name="front_camera" value="<?php echo $key_specs_data ? htmlspecialchars($key_specs_data['Front_Camera']) : ''; ?>" required>
                <label for="battery">Battery:</label>
                <input type="text" name="battery" value="<?php echo $key_specs_data ? htmlspecialchars($key_specs_data['Battery']) : ''; ?>" required>
                <label for="display">Display:</label>
                <input type="text" name="display" value="<?php echo $key_specs_data ? htmlspecialchars($key_specs_data['Display']) : ''; ?>" required>
                <input type="submit" name="submit_key_specs" value="<?php echo $key_specs_data ? 'Update Key Specs' : 'Save Key Specs'; ?>">
            </form>
        <?php } ?>
        <h4>All Key Specs Records</h4>
        <table>
            <tr><th>Device</th><th>RAM</th><th>Processor</th><th>Rear Camera</th><th>Front Camera</th><th>Battery</th><th>Display</th><th>Action</th></tr>
            <?php while ($row = $results['key_specs']->fetch_assoc()) { ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['brand'] . ' ' . $row['model_name']); ?></td>
                    <td><?php echo htmlspecialchars($row['RAM']); ?></td>
                    <td><?php echo htmlspecialchars($row['Processor']); ?></td>
                    <td><?php echo htmlspecialchars($row['Rear_Camera']); ?></td>
                    <td><?php echo htmlspecialchars($row['Front_Camera']); ?></td>
                    <td><?php echo htmlspecialchars($row['Battery']); ?></td>
                    <td><?php echo htmlspecialchars($row['Display']); ?></td>
                    <td><button class="delete-btn" onclick="showDeleteModal('key_specs', <?php echo $row['spec_id']; ?>, '<?php echo htmlspecialchars($row['brand'] . ' ' . $row['model_name'], ENT_QUOTES); ?>')">Delete</button></td>
                </tr>
            <?php } ?>
        </table>
        <div class="pagination">
            <?php if ($pages['key_specs'] > 1) { ?><a href="?key_specs_page=<?php echo $pages['key_specs'] - 1; ?>">Previous</a><?php } else { ?><a class="disabled">Previous</a><?php } ?>
            <?php if ($pages['key_specs'] < $pages['key_specs_total']) { ?><a href="?key_specs_page=<?php echo $pages['key_specs'] + 1; ?>">Next</a><?php } else { ?><a class="disabled">Next</a><?php } ?>
        </div>
    </div>

    <div class="tab-content" id="network_connectivity">
        <h3>Network Connectivity</h3>
        <?php if ($selected_device_id) { ?>
            <form method="POST" action="admin_device.php">
                <input type="hidden" name="device_id" value="<?php echo htmlspecialchars($selected_device_id); ?>">
                <label for="sim_slots">SIM Slots:</label>
                <input type="text" name="sim_slots" value="<?php echo $network_connectivity_data ? htmlspecialchars($network_connectivity_data['sim_slots']) : ''; ?>" required>
                <label for="sim_size">SIM Size:</label>
                <input type="text" name="sim_size" value="<?php echo $network_connectivity_data ? htmlspecialchars($network_connectivity_data['sim_size']) : ''; ?>" required>
                <label for="network_support">Network Support:</label>
                <input type="text" name="network_support" value="<?php echo $network_connectivity_data ? htmlspecialchars($network_connectivity_data['network_support']) : ''; ?>" required>
                <label>VoLTE:</label>
                <input type="checkbox" name="volte" <?php echo $network_connectivity_data && $network_connectivity_data['volte'] ? 'checked' : ''; ?>>
                <label for="sim_1">SIM 1 Details:</label>
                <textarea name="sim_1"><?php echo $network_connectivity_data ? htmlspecialchars($network_connectivity_data['sim_1']) : ''; ?></textarea>
                <label for="sim_2">SIM 2 Details:</label>
                <textarea name="sim_2"><?php echo $network_connectivity_data ? htmlspecialchars($network_connectivity_data['sim_2']) : ''; ?></textarea>
                <label for="sar_value">SAR Value:</label>
                <input type="text" name="sar_value" value="<?php echo $network_connectivity_data ? htmlspecialchars($network_connectivity_data['sar_value']) : ''; ?>">
                <label>WiFi:</label>
                <input type="checkbox" name="wifi" <?php echo $network_connectivity_data && $network_connectivity_data['wifi'] ? 'checked' : ''; ?>>
                <label for="wifi_features">WiFi Features:</label>
                <textarea name="wifi_features"><?php echo $network_connectivity_data ? htmlspecialchars($network_connectivity_data['wifi_features']) : ''; ?></textarea>
                <label>WiFi Calling:</label>
                <input type="checkbox" name="wifi_calling" <?php echo $network_connectivity_data && $network_connectivity_data['wifi_calling'] ? 'checked' : ''; ?>>
                <label for="bluetooth">Bluetooth:</label>
                <input type="text" name="bluetooth" value="<?php echo $network_connectivity_data ? htmlspecialchars($network_connectivity_data['bluetooth']) : ''; ?>">
                <label>GPS:</label>
                <input type="checkbox" name="gps" <?php echo $network_connectivity_data && $network_connectivity_data['gps'] ? 'checked' : ''; ?>>
                <label>NFC:</label>
                <input type="checkbox" name="nfc" <?php echo $network_connectivity_data && $network_connectivity_data['nfc'] ? 'checked' : ''; ?>>
                <label for="usb_connectivity">USB Connectivity:</label>
                <input type="text" name="usb_connectivity" value="<?php echo $network_connectivity_data ? htmlspecialchars($network_connectivity_data['usb_connectivity']) : ''; ?>">
                <input type="submit" name="submit_network_connectivity" value="<?php echo $network_connectivity_data ? 'Update Network Connectivity' : 'Save Network Connectivity'; ?>">
            </form>
        <?php } ?>
        <h4>All Network Connectivity Records</h4>
        <table>
            <tr><th>Device</th><th>SIM Slots</th><th>SIM Size</th><th>Network Support</th><th>VoLTE</th><th>SIM 1</th><th>SIM 2</th><th>SAR Value</th><th>WiFi</th><th>WiFi Features</th><th>WiFi Calling</th><th>Bluetooth</th><th>GPS</th><th>NFC</th><th>USB</th><th>Action</th></tr>
            <?php while ($row = $results['network_connectivity']->fetch_assoc()) { ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['brand'] . ' ' . $row['model_name']); ?></td>
                    <td><?php echo htmlspecialchars($row['sim_slots']); ?></td>
                    <td><?php echo htmlspecialchars($row['sim_size']); ?></td>
                    <td><?php echo htmlspecialchars($row['network_support']); ?></td>
                    <td><?php echo $row['volte'] ? 'Yes' : 'No'; ?></td>
                    <td><?php echo htmlspecialchars($row['sim_1'] ?: 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($row['sim_2'] ?: 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($row['sar_value'] ?: 'N/A'); ?></td>
                    <td><?php echo $row['wifi'] ? 'Yes' : 'No'; ?></td>
                    <td><?php echo htmlspecialchars($row['wifi_features'] ?: 'N/A'); ?></td>
                    <td><?php echo $row['wifi_calling'] ? 'Yes' : 'No'; ?></td>
                    <td><?php echo htmlspecialchars($row['bluetooth'] ?: 'N/A'); ?></td>
                    <td><?php echo $row['gps'] ? 'Yes' : 'No'; ?></td>
                    <td><?php echo $row['nfc'] ? 'Yes' : 'No'; ?></td>
                    <td><?php echo htmlspecialchars($row['usb_connectivity'] ?: 'N/A'); ?></td>
                    <td><button class="delete-btn" onclick="showDeleteModal('network_connectivity', <?php echo $row['network_connectivity_id']; ?>, '<?php echo htmlspecialchars($row['brand'] . ' ' . $row['model_name'], ENT_QUOTES); ?>')">Delete</button></td>
                </tr>
            <?php } ?>
        </table>
        <div class="pagination">
            <?php if ($pages['network_connectivity'] > 1) { ?><a href="?network_connectivity_page=<?php echo $pages['network_connectivity'] - 1; ?>">Previous</a><?php } else { ?><a class="disabled">Previous</a><?php } ?>
            <?php if ($pages['network_connectivity'] < $pages['network_connectivity_total']) { ?><a href="?network_connectivity_page=<?php echo $pages['network_connectivity'] + 1; ?>">Next</a><?php } else { ?><a class="disabled">Next</a><?php } ?>
        </div>
    </div>

    <div class="tab-content" id="multimedia">
        <h3>Multimedia</h3>
        <?php if ($selected_device_id) { ?>
            <form method="POST" action="admin_device.php">
                <input type="hidden" name="device_id" value="<?php echo htmlspecialchars($selected_device_id); ?>">
                <label>FM Radio:</label>
                <input type="checkbox" name="fm_radio" <?php echo $multimedia_data && $multimedia_data['fm_radio'] ? 'checked' : ''; ?>>
                <label>Stereo Speakers:</label>
                <input type="checkbox" name="stereo_speakers" <?php echo $multimedia_data && $multimedia_data['stereo_speakers'] ? 'checked' : ''; ?>>
                <label>Loudspeaker:</label>
                <input type="checkbox" name="loudspeaker" <?php echo $multimedia_data && $multimedia_data['loudspeaker'] ? 'checked' : ''; ?>>
                <label for="audio_jack">Audio Jack:</label>
                <input type="text" name="audio_jack" value="<?php echo $multimedia_data ? htmlspecialchars($multimedia_data['audio_jack']) : ''; ?>">
                <input type="submit" name="submit_multimedia" value="<?php echo $multimedia_data ? 'Update Multimedia' : 'Save Multimedia'; ?>">
            </form>
        <?php } ?>
        <h4>All Multimedia Records</h4>
        <table>
            <tr><th>Device</th><th>FM Radio</th><th>Stereo Speakers</th><th>Loudspeaker</th><th>Audio Jack</th><th>Action</th></tr>
            <?php while ($row = $results['multimedia']->fetch_assoc()) { ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['brand'] . ' ' . $row['model_name']); ?></td>
                    <td><?php echo $row['fm_radio'] ? 'Yes' : 'No'; ?></td>
                    <td><?php echo $row['stereo_speakers'] ? 'Yes' : 'No'; ?></td>
                    <td><?php echo $row['loudspeaker'] ? 'Yes' : 'No'; ?></td>
                    <td><?php echo htmlspecialchars($row['audio_jack'] ?: 'N/A'); ?></td>
                    <td><button class="delete-btn" onclick="showDeleteModal('multimedia', <?php echo $row['multimedia_id']; ?>, '<?php echo htmlspecialchars($row['brand'] . ' ' . $row['model_name'], ENT_QUOTES); ?>')">Delete</button></td>
                </tr>
            <?php } ?>
        </table>
        <div class="pagination">
            <?php if ($pages['multimedia'] > 1) { ?><a href="?multimedia_page=<?php echo $pages['multimedia'] - 1; ?>">Previous</a><?php } else { ?><a class="disabled">Previous</a><?php } ?>
            <?php if ($pages['multimedia'] < $pages['multimedia_total']) { ?><a href="?multimedia_page=<?php echo $pages['multimedia'] + 1; ?>">Next</a><?php } else { ?><a class="disabled">Next</a><?php } ?>
        </div>
    </div>

    <div class="tab-content" id="storage">
        <h3>Storage</h3>
        <?php if ($selected_device_id) { ?>
            <form method="POST" action="admin_device.php">
                <input type="hidden" name="device_id" value="<?php echo htmlspecialchars($selected_device_id); ?>">
                <label for="internal_memory">Internal Memory:</label>
                <input type="text" name="internal_memory" value="<?php echo $storage_data ? htmlspecialchars($storage_data['internal_memory']) : ''; ?>" required>
                <label for="expandable_memory">Expandable Memory:</label>
                <input type="text" name="expandable_memory" value="<?php echo $storage_data ? htmlspecialchars($storage_data['expandable_memory']) : ''; ?>">
                <label for="user_available_storage">User Available Storage:</label>
                <input type="text" name="user_available_storage" value="<?php echo $storage_data ? htmlspecialchars($storage_data['user_available_storage']) : ''; ?>">
                <label for="storage_type">Storage Type:</label>
                <input type="text" name="storage_type" value="<?php echo $storage_data ? htmlspecialchars($storage_data['storage_type']) : ''; ?>">
                <label>USB OTG:</label>
                <input type="checkbox" name="usb_otg" <?php echo $storage_data && $storage_data['usb_otg'] ? 'checked' : ''; ?>>
                <input type="submit" name="submit_storage" value="<?php echo $storage_data ? 'Update Storage' : 'Save Storage'; ?>">
            </form>
        <?php } ?>
        <h4>All Storage Records</h4>
        <table>
            <tr><th>Device</th><th>Internal Memory</th><th>Expandable Memory</th><th>User Available</th><th>Storage Type</th><th>USB OTG</th><th>Action</th></tr>
            <?php while ($row = $results['storage']->fetch_assoc()) { ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['brand'] . ' ' . $row['model_name']); ?></td>
                    <td><?php echo htmlspecialchars($row['internal_memory']); ?></td>
                    <td><?php echo htmlspecialchars($row['expandable_memory'] ?: 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($row['user_available_storage'] ?: 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($row['storage_type'] ?: 'N/A'); ?></td>
                    <td><?php echo $row['usb_otg'] ? 'Yes' : 'No'; ?></td>
                    <td><button class="delete-btn" onclick="showDeleteModal('storage', <?php echo $row['storage_id']; ?>, '<?php echo htmlspecialchars($row['brand'] . ' ' . $row['model_name'], ENT_QUOTES); ?>')">Delete</button></td>
                </tr>
            <?php } ?>
        </table>
        <div class="pagination">
            <?php if ($pages['storage'] > 1) { ?><a href="?storage_page=<?php echo $pages['storage'] - 1; ?>">Previous</a><?php } else { ?><a class="disabled">Previous</a><?php } ?>
            <?php if ($pages['storage'] < $pages['storage_total']) { ?><a href="?storage_page=<?php echo $pages['storage'] + 1; ?>">Next</a><?php } else { ?><a class="disabled">Next</a><?php } ?>
        </div>
    </div>

    <div class="tab-content" id="sensors">
        <h3>Sensors</h3>
        <?php if ($selected_device_id) { ?>
            <form method="POST" action="admin_device.php">
                <input type="hidden" name="device_id" value="<?php echo htmlspecialchars($selected_device_id); ?>">
                <label>Fingerprint Sensor:</label>
                <input type="checkbox" name="fingerprint_sensor" <?php echo $sensor_data && $sensor_data['fingerprint_sensor'] ? 'checked' : ''; ?>>
                <label for="fingerprint_sensor_position">Fingerprint Sensor Position:</label>
                <input type="text" name="fingerprint_sensor_position" value="<?php echo $sensor_data ? htmlspecialchars($sensor_data['fingerprint_sensor_position']) : ''; ?>">
                <label for="fingerprint_sensor_type">Fingerprint Sensor Type:</label>
                <input type="text" name="fingerprint_sensor_type" value="<?php echo $sensor_data ? htmlspecialchars($sensor_data['fingerprint_sensor_type']) : ''; ?>">
                <label for="other_sensors">Other Sensors:</label>
                <textarea name="other_sensors"><?php echo $sensor_data ? htmlspecialchars($sensor_data['other_sensors']) : ''; ?></textarea>
                <input type="submit" name="submit_sensors" value="<?php echo $sensor_data ? 'Update Sensors' : 'Save Sensors'; ?>">
            </form>
        <?php } ?>
        <h4>All Sensor Records</h4>
        <table>
            <tr><th>Device</th><th>Fingerprint Sensor</th><th>Position</th><th>Type</th><th>Other Sensors</th><th>Action</th></tr>
            <?php while ($row = $results['sensors']->fetch_assoc()) { ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['brand'] . ' ' . $row['model_name']); ?></td>
                    <td><?php echo $row['fingerprint_sensor'] ? 'Yes' : 'No'; ?></td>
                    <td><?php echo htmlspecialchars($row['fingerprint_sensor_position'] ?: 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($row['fingerprint_sensor_type'] ?: 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($row['other_sensors'] ?: 'N/A'); ?></td>
                    <td><button class="delete-btn" onclick="showDeleteModal('sensors', <?php echo $row['sensor_id']; ?>, '<?php echo htmlspecialchars($row['brand'] . ' ' . $row['model_name'], ENT_QUOTES); ?>')">Delete</button></td>
                </tr>
            <?php } ?>
        </table>
        <div class="pagination">
            <?php if ($pages['sensors'] > 1) { ?><a href="?sensors_page=<?php echo $pages['sensors'] - 1; ?>">Previous</a><?php } else { ?><a class="disabled">Previous</a><?php } ?>
            <?php if ($pages['sensors'] < $pages['sensors_total']) { ?><a href="?sensors_page=<?php echo $pages['sensors'] + 1; ?>">Next</a><?php } else { ?><a class="disabled">Next</a><?php } ?>
        </div>
    </div>

    <div class="tab-content" id="battery">
        <h3>Battery</h3>
        <?php if ($selected_device_id) { ?>
            <form method="POST" action="admin_device.php">
                <input type="hidden" name="device_id" value="<?php echo htmlspecialchars($selected_device_id); ?>">
                <label for="capacity">Capacity:</label>
                <input type="text" name="capacity" value="<?php echo $battery_data ? htmlspecialchars($battery_data['capacity']) : ''; ?>" required>
                <label for="type">Battery Type:</label>
                <input type="text" name="type" value="<?php echo $battery_data ? htmlspecialchars($battery_data['type']) : ''; ?>" required>
                <label>Removable:</label>
                <input type="checkbox" name="removable" <?php echo $battery_data && $battery_data['removable'] ? 'checked' : ''; ?>>
                <label for="talk_time">Talk Time:</label>
                <input type="text" name="talk_time" value="<?php echo $battery_data ? htmlspecialchars($battery_data['talk_time']) : ''; ?>">
                <label>Wireless Charging:</label>
                <input type="checkbox" name="wireless_charging" <?php echo $battery_data && $battery_data['wireless_charging'] ? 'checked' : ''; ?>>
                <label>Quick Charging:</label>
                <input type="checkbox" name="quick_charging" <?php echo $battery_data && $battery_data['quick_charging'] ? 'checked' : ''; ?>>
                <label>USB Type-C:</label>
                <input type="checkbox" name="usb_type_c" <?php echo $battery_data && $battery_data['usb_type_c'] ? 'checked' : ''; ?>>
                <input type="submit" name="submit_battery" value="<?php echo $battery_data ? 'Update Battery' : 'Save Battery'; ?>">
            </form>
        <?php } ?>
        <h4>All Battery Records</h4>
        <table>
            <tr><th>Device</th><th>Capacity</th><th>Type</th><th>Removable</th><th>Talk Time</th><th>Wireless Charging</th><th>Quick Charging</th><th>USB Type-C</th><th>Action</th></tr>
            <?php while ($row = $results['battery']->fetch_assoc()) { ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['brand'] . ' ' . $row['model_name']); ?></td>
                    <td><?php echo htmlspecialchars($row['capacity']); ?></td>
                    <td><?php echo htmlspecialchars($row['type']); ?></td>
                    <td><?php echo $row['removable'] ? 'Yes' : 'No'; ?></td>
                    <td><?php echo htmlspecialchars($row['talk_time'] ?: 'N/A'); ?></td>
                    <td><?php echo $row['wireless_charging'] ? 'Yes' : 'No'; ?></td>
                    <td><?php echo $row['quick_charging'] ? 'Yes' : 'No'; ?></td>
                    <td><?php echo $row['usb_type_c'] ? 'Yes' : 'No'; ?></td>
                    <td><button class="delete-btn" onclick="showDeleteModal('battery', <?php echo $row['battery_id']; ?>, '<?php echo htmlspecialchars($row['brand'] . ' ' . $row['model_name'], ENT_QUOTES); ?>')">Delete</button></td>
                </tr>
            <?php } ?>
        </table>
        <div class="pagination">
            <?php if ($pages['battery'] > 1) { ?><a href="?battery_page=<?php echo $pages['battery'] - 1; ?>">Previous</a><?php } else { ?><a class="disabled">Previous</a><?php } ?>
            <?php if ($pages['battery'] < $pages['battery_total']) { ?><a href="?battery_page=<?php echo $pages['battery'] + 1; ?>">Next</a><?php } else { ?><a class="disabled">Next</a><?php } ?>
        </div>
    </div>

    <div id="deleteModal" class="modal">
        <div class="modal-content">
            <h3>Confirm Deletion</h3>
            <p id="modalDeviceName"></p>
            <form method="POST" action="admin_device.php" id="deleteForm">
                <input type="hidden" name="delete_section" id="delete_section">
                <input type="hidden" name="delete_id" id="delete_id">
                <div class="modal-buttons">
                    <button type="submit" class="modal-confirm">Confirm</button>
                    <button type="button" class="modal-cancel" onclick="closeModal()">Cancel</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    $('.device-select').select2({
        placeholder: "Search for a Device",
        allowClear: true,
        width: '100%',
        minimumInputLength: 1
    });

    $('.tab-button').click(function() {
        $('.tab-button').removeClass('active');
        $(this).addClass('active');
        $('.tab-content').hide();
        $('#' + $(this).data('tab')).show();
    });
});

function showDeleteModal(section, id, deviceName) {
    document.getElementById('modalDeviceName').textContent = `Are you sure you want to delete the ${section} information for ${deviceName}?`;
    document.getElementById('delete_section').value = section;
    document.getElementById('delete_id').value = id;
    document.getElementById('deleteModal').style.display = 'flex';
}

function closeModal() {
    document.getElementById('deleteModal').style.display = 'none';
}

document.getElementById('deleteModal').addEventListener('click', function(e) {
    if (e.target === this) closeModal();
});
</script>
</body>
</html>