<?php
session_start();
require_once 'db.php';

// Define fetch_section function
function fetch_section($conn, $table, $device_id) {
    $stmt = $conn->prepare("SELECT * FROM `$table` WHERE device_id = ?");
    $stmt->bind_param("i", $device_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

// Handle AJAX search request
if (isset($_GET['action']) && $_GET['action'] === 'search' && isset($_GET['query'])) {
    header('Content-Type: application/json');
    $search = trim($_GET['query']);
    $devices = [];
    if ($search) {
        $stmt = $conn->prepare("SELECT device_id, brand, model_name FROM device WHERE brand LIKE ? OR model_name LIKE ? ORDER BY brand, model_name");
        $like = "%$search%";
        $stmt->bind_param("ss", $like, $like);
        $stmt->execute();
        $result = $stmt->get_result();
        $devices = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
    echo json_encode($devices);
    $conn->close();
    exit;
}

// Initialize variables
$device_id = isset($_GET['device_id']) ? intval($_GET['device_id']) : 0;
$selected_device = null;
$is_dev_mode = true;

// Fetch device info if device_id is set
if ($device_id) {
    $stmt = $conn->prepare("SELECT brand, model_name FROM device WHERE device_id = ?");
    $stmt->bind_param("i", $device_id);
    $stmt->execute();
    $selected_device = $stmt->get_result()->fetch_assoc();
    if (!$selected_device) {
        $device_id = 0; // Reset if device not found
    }
}

// Create device_scores table if it doesn't exist
$createScoresTable = "
CREATE TABLE IF NOT EXISTS `device_scores` (
    `score_id` INT(11) NOT NULL AUTO_INCREMENT,
    `device_id` INT(11) NOT NULL,
    `battery_score` DECIMAL(5,2) DEFAULT 0,
    `camera_score` DECIMAL(5,2) DEFAULT 0,
    `design_score` DECIMAL(5,2) DEFAULT 0,
    `display_score` DECIMAL(5,2) DEFAULT 0,
    `general_score` DECIMAL(5,2) DEFAULT 0,
    `key_specs_score` DECIMAL(5,2) DEFAULT 0,
    `multimedia_score` DECIMAL(5,2) DEFAULT 0,
    `network_score` DECIMAL(5,2) DEFAULT 0,
    `performance_score` DECIMAL(5,2) DEFAULT 0,
    `sensors_score` DECIMAL(5,2) DEFAULT 0,
    `storage_score` DECIMAL(5,2) DEFAULT 0,
    `final_score` DECIMAL(5,2) DEFAULT 0,
    PRIMARY KEY (`score_id`),
    FOREIGN KEY (`device_id`) REFERENCES `device` (`device_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
";
$conn->query($createScoresTable);

// Handle score submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_scores']) && $device_id) {
    $scores = [
        'battery_score' => isset($_POST['battery_score']) ? floatval($_POST['battery_score']) : 0.0,
        'camera_score' => isset($_POST['camera_score']) ? floatval($_POST['camera_score']) : 0.0,
        'design_score' => isset($_POST['design_score']) ? floatval($_POST['design_score']) : 0.0,
        'display_score' => isset($_POST['display_score']) ? floatval($_POST['display_score']) : 0.0,
        'general_score' => isset($_POST['general_score']) ? floatval($_POST['general_score']) : 0.0,
        'key_specs_score' => isset($_POST['key_specs_score']) ? floatval($_POST['key_specs_score']) : 0.0,
        'multimedia_score' => isset($_POST['multimedia_score']) ? floatval($_POST['multimedia_score']) : 0.0,
        'network_score' => isset($_POST['network_connectivity_score']) ? floatval($_POST['network_connectivity_score']) : 0.0,
        'performance_score' => isset($_POST['performance_score']) ? floatval($_POST['performance_score']) : 0.0,
        'sensors_score' => isset($_POST['sensors_score']) ? floatval($_POST['sensors_score']) : 0.0,
        'storage_score' => isset($_POST['storage_score']) ? floatval($_POST['storage_score']) : 0.0
    ];

    // Calculate final score as the average of all table scores
    $num_tables = count($scores);
    $final_score = array_sum($scores) / $num_tables;

    // Store or update scores
    $check = $conn->query("SELECT score_id FROM device_scores WHERE device_id = $device_id");
    if ($check->num_rows > 0) {
        $stmt = $conn->prepare("UPDATE device_scores SET 
            battery_score = ?, camera_score = ?, design_score = ?, display_score = ?,
            general_score = ?, key_specs_score = ?, multimedia_score = ?, network_score = ?,
            performance_score = ?, sensors_score = ?, storage_score = ?, final_score = ?
            WHERE device_id = ?");
        $stmt->bind_param("ddddddddddddi",
            $scores['battery_score'], $scores['camera_score'], $scores['design_score'], $scores['display_score'],
            $scores['general_score'], $scores['key_specs_score'], $scores['multimedia_score'], $scores['network_score'],
            $scores['performance_score'], $scores['sensors_score'], $scores['storage_score'], $final_score, $device_id);
    } else {
        $stmt = $conn->prepare("INSERT INTO device_scores (
            device_id, battery_score, camera_score, design_score, display_score,
            general_score, key_specs_score, multimedia_score, network_score,
            performance_score, sensors_score, storage_score, final_score
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("idddddddddddd",
            $device_id, $scores['battery_score'], $scores['camera_score'], $scores['design_score'], $scores['display_score'],
            $scores['general_score'], $scores['key_specs_score'], $scores['multimedia_score'], $scores['network_score'],
            $scores['performance_score'], $scores['sensors_score'], $scores['storage_score'], $final_score);
    }
    $stmt->execute();
    $stmt->close();
    header("Location: update_scores.php?device_id=$device_id");
    exit;
}

// Fetch existing scores if device_id is set
$scores = [];
if ($device_id) {
    $result = $conn->query("SELECT * FROM device_scores WHERE device_id = $device_id");
    $scores = $result->num_rows > 0 ? $result->fetch_assoc() : [];
}

// Fetch images if device_id is set
$images = [];
if ($device_id) {
    $stmt = $conn->prepare("SELECT image_data, color FROM images WHERE device_id = ?");
    $stmt->bind_param("i", $device_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        if (!empty($row['image_data'])) {
            $base64 = base64_encode($row['image_data']);
            if ($base64 !== false) {
                $images[] = [
                    'src' => 'data:image/jpeg;base64,' . $base64,
                    'color' => $row['color'] ? htmlspecialchars($row['color']) : 'N/A'
                ];
            } else if ($is_dev_mode) {
                error_log("Failed to encode image for device_id: $device_id, color: {$row['color']}");
            }
        } else if ($is_dev_mode) {
            error_log("Empty image_data for device_id: $device_id, color: {$row['color']}");
        }
    }
    if (empty($images)) {
        $images[] = ['src' => 'https://via.placeholder.com/400x400?text=No+Image', 'color' => 'N/A'];
    }
}

// Fetch configurations if device_id is set
$configs = [];
if ($device_id) {
    $stmt = $conn->prepare("SELECT color, ram, storage, price, quantity FROM device_info WHERE device_id = ?");
    $stmt->bind_param("i", $device_id);
    $stmt->execute();
    $configs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

// Specification tables
$tables = [
    'general' => ['icon' => 'info-circle', 'title' => 'General'],
    'key_specs' => ['icon' => 'key', 'title' => 'Key Specs'],
    'battery' => ['icon' => 'battery-half', 'title' => 'Battery'],
    'camera' => ['icon' => 'camera', 'title' => 'Camera'],
    'design' => ['icon' => 'paint-brush', 'title' => 'Design'],
    'display' => ['icon' => 'tv', 'title' => 'Display'],
    'multimedia' => ['icon' => 'music', 'title' => 'Multimedia'],
    'network_connectivity' => ['icon' => 'wifi', 'title' => 'Network & Connectivity'],
    'performance' => ['icon' => 'tachometer-alt', 'title' => 'Performance'],
    'sensors' => ['icon' => 'microchip', 'title' => 'Sensors'],
    'storage' => ['icon' => 'hdd', 'title' => 'Storage']
];
ob_start(); // Start output buffering
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Update Device Scores</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #3B82F6; /* Softer blue */
            --secondary-color: #93C5FD;
            --accent-color: #1D4ED8;
            --text-color: #111827;
            --bg-color: #F9FAFB;
            --highlight-color: #EFF6FF;
            --border-color: #D1D5DB;
            --glass-bg: rgba(255, 255, 255, 0.8);
            --glass-blur: blur(12px);
            --success-color: #22C55E;
            --warning-color: #EAB308;
            --error-color: #EF4444;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: var(--bg-color);
            color: var(--text-color);
            overflow-x: hidden;
        }

        .main-content {
            max-width: 1200px;
            margin: 80px auto 50px;
            padding: 0 20px;
        }

        .device-header {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            padding: 30px;
            border-radius: 16px;
            text-align: center;
            position: relative;
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.1);
            animation: fadeInDown 0.8s ease-out;
        }

        .close-btn {
            position: absolute;
            top: 15px;
            right: 15px;
            font-size: 24px;
            cursor: pointer;
            transition: transform 0.3s ease, color 0.3s ease;
        }

        .close-btn:hover {
            transform: rotate(180deg) scale(1.2);
            color: white;
        }

        .product-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
            background: white;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.05);
            animation: zoomIn 0.6s ease-out;
        }

        .slider-container {
            position: relative;
            max-width: 400px;
            margin: 0 auto;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.05);
            transition: transform 0.5s ease;
        }

        .slider-container:hover {
            transform: scale(1.02);
        }

        .slider {
            display: flex;
            transition: transform 0.5s ease-in-out;
        }

        .slide {
            flex: 0 0 100%;
            animation: slideFade 1s ease-in-out;
        }

        .device-image {
            width: 100%;
            height: 350px;
            object-fit: contain;
            background: white;
            border-radius: 12px;
            transition: transform 0.4s ease;
        }

        .device-image:hover {
            transform: rotate(5deg) scale(1.05);
        }

        .image-caption {
            background: rgba(0, 0, 0, 0.6);
            color: white;
            text-align: center;
            padding: 8px;
            font-size: 13px;
            font-weight: 500;
            border-bottom-left-radius: 12px;
            border-bottom-right-radius: 12px;
            animation: captionSlide 0.5s ease-out;
        }

        .slider-btn {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            background: var(--glass-bg);
            backdrop-filter: var(--glass-blur);
            color: var(--text-color);
            border: none;
            padding: 10px;
            cursor: pointer;
            border-radius: 50%;
            transition: background 0.3s ease, transform 0.3s ease, opacity 0.3s ease;
            opacity: 0.7;
        }

        .slider-btn:hover {
            background: var(--primary-color);
            color: white;
            transform: translateY(-50%) scale(1.2) rotate(360deg);
            opacity: 1;
        }

        .prev-btn {
            left: 12px;
        }

        .next-btn {
            right: 12px;
        }

        .thumbnail-container {
            display: flex;
            gap: 10px;
            margin-top: 12px;
            justify-content: center;
        }

        .thumbnail {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: 8px;
            cursor: pointer;
            border: 2px solid transparent;
            transition: border 0.3s ease, transform 0.3s ease, box-shadow 0.3s ease;
        }

        .thumbnail.active {
            border-color: var(--primary-color);
            transform: scale(1.1);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
        }

        .thumbnail:hover {
            transform: scale(1.15) rotate(10deg);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
        }

        .config-section {
            margin-bottom: 20px;
            animation: fadeInLeft 0.6s ease-out;
        }

        .config-section label {
            font-weight: 600;
            font-size: 16px;
            margin-bottom: 8px;
            display: block;
            color: var(--text-color);
        }

        .box-container {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .config-box {
            padding: 10px 16px;
            border: 2px solid var(--border-color);
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 500;
            background: white;
            transition: all 0.4s ease;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.05);
        }

        .config-box.selected {
            border-color: var(--primary-color);
            background: var(--highlight-color);
            color: var(--primary-color);
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
            transform: scale(1.05);
        }

        .config-box:hover:not(.disabled) {
            border-color: var(--primary-color);
            background: var(--highlight-color);
            transform: translateY(-4px) rotate(5deg);
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.1);
        }

        .config-box.disabled {
            background: #F3F4F6;
            cursor: not-allowed;
            opacity: 0.6;
            transform: none;
        }

        .config-price {
            font-weight: 700;
            font-size: 24px;
            margin: 12px 0;
            color: var(--primary-color);
            animation: pricePulse 1.5s infinite;
        }

        .product-btn {
            background: var(--primary-color);
            color: white;
            padding: 14px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 15px;
            width: 100%;
            border: none;
            transition: transform 0.3s ease, background 0.3s ease, box-shadow 0.3s ease;
        }

        .product-btn:hover:not(:disabled) {
            transform: translateY(-4px) scale(1.05);
            background: var(--accent-color);
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.15);
        }

        .product-btn:disabled {
            background: var(--border-color);
            cursor: not-allowed;
            transform: none;
        }

        .tab-container {
            margin-top: 24px;
        }

        .tab-buttons {
            display: flex;
            overflow-x: auto;
            border-bottom: 2px solid var(--border-color);
            animation: fadeIn 1s ease-out;
        }

        .tab-button {
            padding: 12px 20px;
            font-weight: 500;
            color: var(--text-color);
            cursor: pointer;
            transition: color 0.3s ease, border-bottom 0.3s ease, transform 0.3s ease;
            white-space: nowrap;
        }

        .tab-button.active {
            color: var(--primary-color);
            border-bottom: 2px solid var(--primary-color);
            transform: scale(1.1);
        }

        .tab-button:hover {
            color: var(--primary-color);
            transform: scale(1.05);
        }

        .tab-content {
            display: none;
            padding: 20px;
            background: white;
            border-radius: 0 0 12px 12px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.05);
            animation: tabFade 0.5s ease-in;
        }

        .tab-content.active {
            display: block;
        }

        .section-card {
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            background: white;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.05);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .section-card:hover {
            transform: translateY(-4px) scale(1.02);
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.1);
        }

        .section-card h3 {
            font-size: 18px;
            color: var(--primary-color);
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 600;
            animation: headerBounce 0.8s ease-out;
        }

        .section-card ul {
            list-style: none;
        }

        .section-card li {
            margin: 8px 0;
            display: flex;
            align-items: flex-start;
            gap: 12px;
            font-size: 14px;
            transition: transform 0.3s ease;
        }

        .section-card li:hover {
            transform: translateX(10px);
        }

        .section-card li strong {
            width: 180px;
            font-weight: 600;
            color: var(--text-color);
        }

        .highlights-section {
            margin: 24px 0;
            padding: 20px;
            background: var(--highlight-color);
            border-radius: 12px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.05);
            animation: highlightGlow 2s infinite alternate;
        }

        .highlights-section h2 {
            font-size: 22px;
            font-weight: 700;
            color: var(--primary-color);
            margin-bottom: 12px;
        }

        .highlights-section ul {
            list-style: disc;
            padding-left: 16px;
        }

        .highlights-section li {
            margin: 6px 0;
            font-size: 15px;
            color: var(--text-color);
            transition: color 0.3s ease;
        }

        .highlights-section li:hover {
            color: var(--primary-color);
        }

        .popup-modal {
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.5);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            animation: modalFade 0.5s ease-in;
        }

        .popup-modal.active {
            display: flex;
        }

        .popup-content {
            background: white;
            padding: 24px;
            border-radius: 16px;
            max-width: 500px;
            width: 90%;
            text-align: left;
            transform: scale(0.8);
            transition: transform 0.5s ease, opacity 0.5s ease;
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.15);
            opacity: 0;
        }

        .popup-content.scale-100 {
            transform: scale(1);
            opacity: 1;
        }

        .modal-close-btn {
            position: absolute;
            top: 12px;
            right: 12px;
            font-size: 24px;
            cursor: pointer;
            color: var(--text-color);
            transition: color 0.3s ease, transform 0.3s ease;
        }

        .modal-close-btn:hover {
            color: var(--error-color);
            transform: rotate(180deg) scale(1.2);
        }

        .popup-details {
            display: flex;
            gap: 20px;
            margin-bottom: 20px;
            animation: detailSlide 0.6s ease-out;
        }

        .popup-image {
            width: 120px;
            height: 120px;
            object-fit: contain;
            border-radius: 10px;
            background: var(--bg-color);
            transition: transform 0.4s ease;
        }

        .popup-image:hover {
            transform: rotate(-10deg) scale(1.1);
        }

        .popup-info h3 {
            font-size: 22px;
            font-weight: 700;
            color: var(--text-color);
            margin-bottom: 10px;
        }

        .popup-info p {
            font-size: 15px;
            color: var(--text-color);
            margin: 3px 0;
        }

        .popup-info .price {
            font-size: 18px;
            font-weight: 600;
            color: var(--success-color);
            margin-top: 6px;
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-top: 20px;
            padding: 10px 20px;
            background: var(--secondary-color);
            color: white;
            border-radius: 10px;
            text-decoration: none;
            font-weight: 500;
            transition: background 0.3s ease, transform 0.3s ease, box-shadow 0.3s ease;
        }

        .back-link:hover {
            background: var(--primary-color);
            transform: translateY(-4px) scale(1.05);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }

        .scoring-section {
            margin: 24px 0;
            padding: 20px;
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.05);
            animation: scoringBounce 1s ease-out;
        }

        .scoring-section h2 {
            font-size: 22px;
            font-weight: 700;
            color: var(--primary-color);
            margin-bottom: 12px;
        }

        .search-container {
            position: relative;
        }

        .search-input {
            width: 100%;
            padding: 14px;
            border: 2px solid var(--border-color);
            border-radius: 10px;
            font-size: 15px;
            background: white;
            transition: border-color 0.3s ease, box-shadow 0.3s ease, transform 0.3s ease;
        }

        .search-input:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 6px rgba(59, 130, 246, 0.2);
            transform: scale(1.02);
            outline: none;
        }

        .search-results {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            background: white;
            border: 2px solid var(--border-color);
            border-radius: 10px;
            max-height: 180px;
            overflow-y: auto;
            z-index: 100;
            display: none;
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.05);
            animation: resultDrop 0.4s ease-out;
        }

        .search-results.active {
            display: block;
        }

        .search-result-item {
            padding: 10px;
            cursor: pointer;
            font-size: 14px;
            transition: background 0.3s ease, transform 0.3s ease;
        }

        .search-result-item:hover {
            background: var(--highlight-color);
            transform: translateX(5px);
        }

        .score-input-container {
            margin: 12px 0;
            position: relative;
        }

        .score-input-container label {
            font-weight: 600;
            font-size: 15px;
            margin-bottom: 6px;
            display: block;
            color: var(--text-color);
        }

        .score-wrapper {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .score-slider {
            flex: 1;
            -webkit-appearance: none;
            height: 10px;
            background: var(--border-color);
            border-radius: 5px;
            outline: none;
            transition: background 0.3s ease;
        }

        .score-slider::-webkit-slider-thumb {
            -webkit-appearance: none;
            width: 24px;
            height: 24px;
            background: var(--primary-color);
            border-radius: 50%;
            cursor: pointer;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease;
        }

        .score-slider::-moz-range-thumb {
            width: 24px;
            height: 24px;
            background: var(--primary-color);
            border-radius: 50%;
            cursor: pointer;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .score-slider:hover::-webkit-slider-thumb,
        .score-slider:hover::-moz-range-thumb {
            transform: scale(1.2) rotate(45deg);
        }

        .score-slider::-webkit-slider-runnable-track {
            background: linear-gradient(to right, var(--primary-color) 0%, var(--primary-color) var(--slider-progress), var(--border-color) var(--slider-progress));
            height: 10px;
            border-radius: 5px;
        }

        .score-slider::-moz-range-track {
            background: var(--border-color);
            height: 10px;
            border-radius: 5px;
        }

        .score-slider::-moz-range-progress {
            background: var(--primary-color);
            height: 10px;
            border-radius: 5px;
        }

        .score-number {
            width: 70px;
            padding: 6px;
            border: 2px solid var(--border-color);
            border-radius: 6px;
            text-align: center;
            font-size: 15px;
            font-weight: 500;
            transition: border-color 0.3s ease, transform 0.3s ease;
        }

        .score-number:focus {
            border-color: var(--primary-color);
            transform: scale(1.05);
            outline: none;
        }

        .score-tooltip {
            position: absolute;
            background: var(--primary-color);
            color: white;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 13px;
            font-weight: 500;
            pointer-events: none;
            transform: translateX(-50%) translateY(-100%);
            top: -30px;
            opacity: 0;
            transition: opacity 0.2s ease, transform 0.2s ease;
        }

        .score-tooltip.active {
            opacity: 1;
            transform: translateX(-50%) translateY(-110%);
        }

        .score-display {
            font-weight: 500;
            font-size: 14px;
            color: var(--text-color);
            margin-top: 8px;
            animation: scoreFlash 1s ease-out;
        }

        .score-display span {
            color: var(--primary-color);
        }

        .submit-scores-btn {
            background: var(--primary-color);
            color: white;
            padding: 14px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 15px;
            border: none;
            cursor: pointer;
            transition: transform 0.3s ease, background 0.3s ease, box-shadow 0.3s ease;
            width: 100%;
            margin-top: 20px;
        }

        .submit-scores-btn:hover {
            transform: translateY(-4px) scale(1.05);
            background: var(--accent-color);
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.15);
        }

        .instructions {
            font-size: 14px;
            color: gray;
            margin-bottom: 12px;
            animation: fadeIn 1s ease-in;
        }

        @keyframes fadeInDown {
            from { opacity: 0; transform: translateY(-50px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes zoomIn {
            from { opacity: 0; transform: scale(0.8); }
            to { opacity: 1; transform: scale(1); }
        }

        @keyframes slideFade {
            from { opacity: 0; transform: translateX(50px); }
            to { opacity: 1; transform: translateX(0); }
        }

        @keyframes captionSlide {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes fadeInLeft {
            from { opacity: 0; transform: translateX(-50px); }
            to { opacity: 1; transform: translateX(0); }
        }

        @keyframes pricePulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); }
            100% { transform: scale(1); }
        }

        @keyframes tabFade {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        @keyframes headerBounce {
            0% { transform: translateY(0); }
            50% { transform: translateY(-5px); }
            100% { transform: translateY(0); }
        }

        @keyframes highlightGlow {
            from { box-shadow: 0 4px 8px rgba(0, 0, 0, 0.05); }
            to { box-shadow: 0 8px 16px rgba(59, 130, 246, 0.2); }
        }

        @keyframes modalFade {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        @keyframes detailSlide {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes scoringBounce {
            0% { transform: translateY(0); }
            40% { transform: translateY(-10px); }
            80% { transform: translateY(0); }
            100% { transform: translateY(0); }
        }

        @keyframes resultDrop {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes scoreFlash {
            from { color: var(--warning-color); }
            to { color: var(--text-color); }
        }

        @media (max-width: 1024px) {
            .product-container {
                grid-template-columns: 1fr;
            }

            .slider-container {
                max-width: 100%;
            }

            .device-image {
                height: 300px;
            }
        }

        @media (max-width: 768px) {
            .device-image {
                height: 250px;
            }

            .section-card li strong {
                width: 140px;
            }

            .config-price {
                font-size: 20px;
            }

            .popup-details {
                flex-direction: column;
                align-items: center;
                text-align: center;
            }

            .popup-image {
                width: 100px;
                height: 100px;
            }
        }
    </style>
</head>
<body>
<?php include_once 'admin_sidebar.php'; ?>
    <div class="main-content">
        <div class="scoring-section">
            <h2 class="text-2xl">Search for a Device</h2>
            <p class="instructions">Type the brand or model name to find the device you want to score.</p>
            <div class="search-container">
                <input type="text" id="deviceSearch" class="search-input" placeholder="Search by brand or model..." autocomplete="off">
                <div id="searchResults" class="search-results"></div>
            </div>
        </div>

        <?php if ($device_id && $selected_device): ?>
            <div class="device-header">
                <h1 class="text-3xl font-bold"><?php echo htmlspecialchars($selected_device['brand'] . ' ' . $selected_device['model_name']); ?></h1>
                <p class="text-md mt-2 opacity-90">Review specs, configure, and assign scores easily.</p>
                <a href="buy_p.php" class="close-btn"><i class="fas fa-times"></i></a>
            </div>
            <div class="product-container">
                <div>
                    <div class="slider-container">
                        <div class="slider">
                            <?php foreach ($images as $index => $image): ?>
                                <div class="slide">
                                    <img src="<?php echo $image['src']; ?>" alt="Device Image" class="device-image">
                                    <div class="image-caption"><?php echo $image['color']; ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <button class="slider-btn prev-btn"><i class="fas fa-chevron-left"></i></button>
                        <button class="slider-btn next-btn"><i class="fas fa-chevron-right"></i></button>
                    </div>
                    <div class="thumbnail-container">
                        <?php foreach ($images as $index => $image): ?>
                            <img src="<?php echo $image['src']; ?>" alt="Thumbnail" class="thumbnail <?php echo $index === 0 ? 'active' : ''; ?>" data-index="<?php echo $index; ?>">
                        <?php endforeach; ?>
                    </div>
                </div>
                <div>
                    <h2 class="text-xl font-bold mb-4">Configure Device</h2>
                    <p class="instructions">Select options to see price and availability.</p>
                    <div class="config-section">
                        <label>Color</label>
                        <div class="box-container" data-type="color"></div>
                    </div>
                    <div class="config-section">
                        <label>RAM</label>
                        <div class="box-container" data-type="ram"></div>
                    </div>
                    <div class="config-section">
                        <label>Storage</label>
                        <div class="box-container" data-type="storage"></div>
                    </div>
                    <div class="config-price" id="configPrice_<?php echo $device_id; ?>">Select options</div>
                    <button class="product-btn add-to-cart" data-device-id="<?php echo $device_id; ?>" data-device-name="<?php echo htmlspecialchars($selected_device['brand'] . ' ' . $selected_device['model_name'], ENT_QUOTES); ?>" disabled>Add to Cart</button>
                </div>
            </div>

            <div class="highlights-section">
                <h2>Highlights</h2>
                <ul>
                    <li>Stunning <?php echo htmlspecialchars($selected_device['brand'] . ' ' . $selected_device['model_name']); ?> with cutting-edge technology</li>
                    <li>Available in multiple vibrant colors</li>
                    <li>High-performance specifications for seamless multitasking</li>
                    <li>Advanced camera system for professional-grade photography</li>
                    <li>Long-lasting battery life for all-day usage</li>
                </ul>
            </div>

            <h2 class="text-2xl font-bold mt-10 mb-4">Specifications & Scoring</h2>
            <p class="instructions">Click on tabs to view specs and assign scores using slider or number input. Scores are from 0 to 100.</p>
            <form method="POST" action="">
                <div class="tab-container">
                    <div class="tab-buttons">
                        <?php $first = true; foreach ($tables as $tbl => $info): ?>
                            <div class="tab-button <?php echo $first ? 'active' : ''; ?>" data-tab="<?php echo $tbl; ?>">
                                <i class="fas fa-<?php echo $info['icon']; ?>"></i> <?php echo $info['title']; ?>
                            </div>
                            <?php $first = false; endforeach; ?>
                    </div>
                    <?php $first = true; foreach ($tables as $tbl => $info): 
                        $data = fetch_section($conn, $tbl, $device_id);
                        if (!$data) continue;
                        $score_key = $tbl === 'network_connectivity' ? 'network_score' : $tbl . '_score';
                        $score = isset($scores[$score_key]) ? floatval($scores[$score_key]) : 0.0;
                    ?>
                        <div class="tab-content <?php echo $first ? 'active' : ''; ?>" id="<?php echo $tbl; ?>">
                            <div class="section-card">
                                <h3><i class="fas fa-<?php echo $info['icon']; ?>"></i> <?php echo $info['title']; ?> Specs</h3>
                                <ul>
                                    <?php foreach ($data as $key => $val):
                                        if ($key === 'device_id' || strpos($key, '_id') !== false) continue;
                                        if ($val === '1' || $val === 1) $val = 'Yes';
                                        if ($val === '0' || $val === 0) $val = 'No';
                                    ?>
                                        <li><strong><?php echo ucwords(str_replace('_', ' ', $key)); ?>:</strong> <?php echo htmlspecialchars($val); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                            <div class="score-input-container">
                                <label for="<?php echo $tbl; ?>_score">Assign Score (0-100):</label>
                                <div class="score-wrapper">
                                    <input type="range" id="<?php echo $tbl; ?>_score_slider" name="<?php echo $tbl; ?>_score" min="0" max="100" step="0.1" value="<?php echo number_format($score, 1); ?>" class="score-slider" oninput="updateSlider(this)">
                                    <input type="number" id="<?php echo $tbl; ?>_score_number" min="0" max="100" step="0.1" value="<?php echo number_format($score, 1); ?>" class="score-number" onchange="updateNumber(this)">
                                </div>
                                <div class="score-tooltip" id="<?php echo $tbl; ?>_score_tooltip"><?php echo number_format($score, 1); ?></div>
                                <div class="score-display">Current Score: <span id="<?php echo $tbl; ?>_score_display"><?php echo number_format($score, 1); ?> / 100</span></div>
                            </div>
                        </div>
                    <?php $first = false; endforeach; ?>
                </div>
                <div class="scoring-section">
                    <label class="text-lg font-semibold">Overall Score:</label>
                    <div class="score-display">Calculated Average: <span><?php echo isset($scores['final_score']) ? number_format($scores['final_score'], 1) : '0.0'; ?> / 100</span></div>
                </div>
                <button type="submit" name="update_scores" class="submit-scores-btn">Save Scores</button>
            </form>
            <a href="buy_p.php" class="back-link"><i class="fas fa-arrow-left"></i> Back to Devices</a>
        <?php endif; ?>
    </div>

    <div id="popupModal" class="popup-modal">
        <div class="popup-content">
            <i class="fas fa-times modal-close-btn" onclick="closePopup()"></i>
            <div class="popup-details">
                <img id="popupImage" src="" alt="Device Image" class="popup-image">
                <div class="popup-info">
                    <h3 id="popupModalTitle" class="text-2xl"></h3>
                    <p id="popupColor"></p>
                    <p id="popupRam"></p>
                    <p id="popupStorage"></p>
                    <p id="popupPrice" class="price"></p>
                </div>
            </div>
            <p class="text-md mb-6">Item added to cart successfully!</p>
            <div class="flex gap-3">
                <a href="cart.php" class="product-btn flex-1">View Cart</a>
                <button class="product-btn flex-1" onclick="closePopup()">Continue</button>
            </div>
        </div>
    </div>

    

    <script>
        // Device search
        document.addEventListener('DOMContentLoaded', () => {
            const searchInput = document.getElementById('deviceSearch');
            const searchResults = document.getElementById('searchResults');

            searchInput.addEventListener('input', () => {
                const query = searchInput.value.trim();
                if (query.length < 1) {
                    searchResults.classList.remove('active');
                    searchResults.innerHTML = '';
                    return;
                }

                fetch(`update_scores.php?action=search&query=${encodeURIComponent(query)}`)
                    .then(response => response.json())
                    .then(devices => {
                        searchResults.innerHTML = '';
                        if (devices.length === 0) {
                            searchResults.innerHTML = '<div class="search-result-item">No devices found</div>';
                        } else {
                            devices.forEach(device => {
                                const item = document.createElement('div');
                                item.className = 'search-result-item';
                                item.textContent = `${device.brand} ${device.model_name}`;
                                item.dataset.deviceId = device.device_id;
                                item.addEventListener('click', () => {
                                    window.location.href = `update_scores.php?device_id=${device.device_id}`;
                                });
                                searchResults.appendChild(item);
                            });
                        }
                        searchResults.classList.add('active');
                    })
                    .catch(error => {
                        console.error('Search error:', error);
                        searchResults.innerHTML = '<div class="search-result-item">Error loading devices</div>';
                        searchResults.classList.add('active');
                    });
            });

            document.addEventListener('click', (e) => {
                if (!searchInput.contains(e.target) && !searchResults.contains(e.target)) {
                    searchResults.classList.remove('active');
                }
            });

            <?php if ($device_id): ?>
            // Tab functionality
            const tabButtons = document.querySelectorAll('.tab-button');
            const tabContents = document.querySelectorAll('.tab-content');

            tabButtons.forEach(button => {
                button.addEventListener('click', () => {
                    tabButtons.forEach(btn => btn.classList.remove('active'));
                    tabContents.forEach(content => content.classList.remove('active'));
                    button.classList.add('active');
                    document.getElementById(button.dataset.tab).classList.add('active');
                });
            });

            // Image slider and configurations
            const configs = <?php echo json_encode($configs); ?>;
            const deviceId = <?php echo $device_id; ?>;
            const images = <?php echo json_encode($images); ?>;
            const sliders = document.querySelectorAll('.score-slider');

            const slider = document.querySelector('.slider');
            const slides = document.querySelectorAll('.slide');
            const prevBtn = document.querySelector('.prev-btn');
            const nextBtn = document.querySelector('.next-btn');
            const thumbnails = document.querySelectorAll('.thumbnail');
            let currentIndex = 0;

            function showSlide(index) {
                index = Math.max(0, Math.min(index, slides.length - 1));
                currentIndex = index;
                slider.style.transform = `translateX(-${currentIndex * 100}%)`;
                prevBtn.disabled = currentIndex === 0;
                nextBtn.disabled = currentIndex === slides.length - 1;
                thumbnails.forEach(t => t.classList.remove('active'));
                thumbnails[currentIndex]?.classList.add('active');
            }

            prevBtn.addEventListener('click', () => showSlide(currentIndex - 1));
            nextBtn.addEventListener('click', () => showSlide(currentIndex + 1));
            thumbnails.forEach(thumbnail => {
                thumbnail.addEventListener('click', () => showSlide(parseInt(thumbnail.dataset.index)));
            });

            const colorContainer = document.querySelector('.box-container[data-type="color"]');
            const ramContainer = document.querySelector('.box-container[data-type="ram"]');
            const storageContainer = document.querySelector('.box-container[data-type="storage"]');
            const priceDisplay = document.querySelector(`#configPrice_${deviceId}`);
            const addButton = document.querySelector('.add-to-cart');

            const colors = [...new Set(configs.map(c => c.color).filter(c => c))];
            const rams = [...new Set(configs.map(c => c.ram).filter(r => r))];
            const storages = [...new Set(configs.map(c => c.storage).filter(s => s))];

            colors.forEach(color => {
                const box = document.createElement('div');
                box.className = 'config-box';
                box.textContent = color.charAt(0).toUpperCase() + color.slice(1);
                box.dataset.value = color;
                box.addEventListener('click', () => selectBox(box, 'color'));
                colorContainer.appendChild(box);
            });

            rams.forEach(ram => {
                const box = document.createElement('div');
                box.className = 'config-box';
                box.textContent = ram;
                box.dataset.value = ram;
                box.addEventListener('click', () => selectBox(box, 'ram'));
                ramContainer.appendChild(box);
            });

            storages.forEach(storage => {
                const box = document.createElement('div');
                box.className = 'config-box';
                box.textContent = storage;
                box.dataset.value = storage;
                box.addEventListener('click', () => selectBox(box, 'storage'));
                storageContainer.appendChild(box);
            });

            let selectedColor = '';
            let selectedRam = '';
            let selectedStorage = '';

            function selectBox(box, type) {
                box.parentElement.querySelectorAll('.config-box').forEach(b => b.classList.remove('selected'));
                box.classList.add('selected');
                if (type === 'color') selectedColor = box.dataset.value;
                if (type === 'ram') selectedRam = box.dataset.value;
                if (type === 'storage') selectedStorage = box.dataset.value;
                updateOptions();
            }

            function updateOptions() {
                ramContainer.querySelectorAll('.config-box').forEach(box => {
                    const ram = box.dataset.value;
                    const isAvailable = !selectedColor || configs.some(c => c.color === selectedColor && c.ram === ram);
                    box.classList.toggle('disabled', !isAvailable);
                    if (!isAvailable && box.classList.contains('selected')) {
                        box.classList.remove('selected');
                        selectedRam = '';
                    }
                });

                storageContainer.querySelectorAll('.config-box').forEach(box => {
                    const storage = box.dataset.value;
                    const isAvailable = !selectedColor || !selectedRam || configs.some(c =>
                        c.color === selectedColor && c.ram === selectedRam && c.storage === storage
                    );
                    box.classList.toggle('disabled', !isAvailable);
                    if (!isAvailable && box.classList.contains('selected')) {
                        box.classList.remove('selected');
                        selectedStorage = '';
                    }
                });

                if (selectedColor && selectedRam && selectedStorage) {
                    const config = configs.find(c =>
                        c.color === selectedColor && c.ram === selectedRam && c.storage === selectedStorage
                    );
                    if (config) {
                        priceDisplay.textContent = `Rs. ${parseFloat(config.price).toLocaleString('en-IN')}`;
                        addButton.disabled = config.quantity <= 0;
                        addButton.textContent = config.quantity <= 0 ? 'Out of Stock' : 'Add to Cart';
                    } else {
                        priceDisplay.textContent = 'Unavailable';
                        addButton.disabled = true;
                        addButton.textContent = 'Add to Cart';
                    }
                } else {
                    priceDisplay.textContent = 'Select all options';
                    addButton.disabled = true;
                    addButton.textContent = 'Add to Cart';
                }
            }

            addButton.addEventListener('click', () => {
                if (addButton.disabled) return;

                const selectedImage = images.find(img => img.color.toLowerCase() === selectedColor.toLowerCase()) || images[0];

                const formData = new FormData();
                formData.append('device_id', deviceId);
                formData.append('device_name', addButton.dataset.deviceName);
                formData.append('color', selectedColor);
                formData.append('ram', selectedRam.replace('GB', ''));
                formData.append('storage', selectedStorage.replace('GB', ''));
                formData.append('add_to_cart', '1');

                fetch('buy_p.php', {
                    method: 'POST',
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        document.getElementById('popupModalTitle').textContent = `${data.deviceName} Added to Cart!`;
                        document.getElementById('popupImage').src = selectedImage.src;
                        document.getElementById('popupColor').textContent = `Color: ${selectedColor.charAt(0).toUpperCase() + selectedColor.slice(1)}`;
                        document.getElementById('popupRam').textContent = `RAM: ${selectedRam}`;
                        document.getElementById('popupStorage').textContent = `Storage: ${selectedStorage}`;
                        document.getElementById('popupPrice').textContent = `Price: Rs. ${parseFloat(configs.find(c => c.color === selectedColor && c.ram === selectedRam && c.storage === selectedStorage).price).toLocaleString('en-IN')}`;

                        document.getElementById('popupModal').classList.add('active');
                        setTimeout(() => {
                            document.querySelector('.popup-content').classList.add('scale-100');
                        }, 10);
                    } else {
                        alert(data.message || 'Failed to add to cart');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('An error occurred');
                });
            });

            function closePopup() {
                const modal = document.getElementById('popupModal');
                modal.querySelector('.popup-content').classList.remove('scale-100');
                setTimeout(() => {
                    modal.classList.remove('active');
                }, 300);
            }

            document.querySelector('.popup-modal').addEventListener('click', (e) => {
                if (e.target === e.currentTarget) closePopup();
            });

            // Slider progress, score display, and tooltip with number input sync
            function updateSlider(slider) {
                const id = slider.id.replace('_slider', '');
                const value = (slider.value - slider.min) / (slider.max - slider.min) * 100;
                slider.style.setProperty('--slider-progress', `${value}%`);
                const display = document.getElementById(`${id}_display`);
                display.textContent = `${parseFloat(slider.value).toFixed(1)} / 100`;
                const tooltip = document.getElementById(`${id}_tooltip`);
                tooltip.textContent = parseFloat(slider.value).toFixed(1);
                const thumbWidth = 24;
                const sliderWidth = slider.offsetWidth;
                const thumbPosition = (value / 100) * (sliderWidth - thumbWidth) + (thumbWidth / 2);
                tooltip.style.left = `${thumbPosition}px`;
                const numberInput = document.getElementById(`${id}_number`);
                numberInput.value = parseFloat(slider.value).toFixed(1);
            }

            function updateNumber(numberInput) {
                const id = numberInput.id.replace('_number', '');
                let value = parseFloat(numberInput.value);
                if (isNaN(value) || value < 0) value = 0;
                if (value > 100) value = 100;
                numberInput.value = value.toFixed(1);
                const slider = document.getElementById(`${id}_slider`);
                slider.value = value;
                updateSlider(slider);
            }

            sliders.forEach(slider => {
                updateSlider(slider);
                const tooltip = document.getElementById(`${slider.id.replace('_slider', '')}_tooltip`);
                slider.addEventListener('input', () => {
                    tooltip.classList.add('active');
                    updateSlider(slider);
                });
                slider.addEventListener('mousedown', () => {
                    tooltip.classList.add('active');
                });
                slider.addEventListener('mouseup', () => {
                    tooltip.classList.remove('active');
                });
                slider.addEventListener('touchstart', () => {
                    tooltip.classList.add('active');
                });
                slider.addEventListener('touchend', () => {
                    tooltip.classList.remove('active');
                });
            });
            <?php endif; ?>
        });
    </script>
</body>
</html>
<?php
ob_end_flush(); // End output buffering
$conn->close();
?>