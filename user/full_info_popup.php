<?php
session_start();
include 'header.php';
require 'db.php';

// Check if user is logged in (Adjust 'user_id' if your session uses a different key like 'email' or 'id')
$is_logged_in = isset($_SESSION['user_id']) || isset($_SESSION['username']) || isset($_SESSION['email']);

// Get device ID
$device_id = isset($_GET['device_id']) ? intval($_GET['device_id']) : 0;
if (!$device_id) {
    header('Location: buy_p.php');
    exit;
}

// Enable debug mode
$is_dev_mode = true;

// Fetch device info
$stmt = $conn->prepare("SELECT brand, model_name FROM device WHERE device_id = ?");
$stmt->bind_param("i", $device_id);
$stmt->execute();
$device = $stmt->get_result()->fetch_assoc();
if (!$device) {
    echo "<script>alert('Device not found.');window.location='buy_p.php';</script>";
    exit;
}

// Fetch images
$stmt = $conn->prepare("SELECT image_data, color FROM images WHERE device_id = ?");
$stmt->bind_param("i", $device_id);
$stmt->execute();
$result = $stmt->get_result();
$images = [];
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

// Updated Placeholder Logic
if (empty($images)) {
    $images[] = ['src' => 'https://cdn.dribbble.com/userupload/22997131/file/original-3b5af7c7d9629dad2011138d569d7ca2.gif', 'color' => 'Default'];
}

// Fetch configurations
$stmt = $conn->prepare("SELECT color, ram, storage, price, quantity, type FROM device_info WHERE device_id = ?");
$stmt->bind_param("i", $device_id);
$stmt->execute();
$configs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Identify available types for this device
$available_types = array_unique(array_map(function($c) { return strtolower($c['type']); }, $configs));

// Determine default type
$default_type = 'new';
if (!in_array('new', $available_types)) {
    if (in_array('upcoming', $available_types)) $default_type = 'upcoming';
    elseif (in_array('refurbished', $available_types)) $default_type = 'refurbished';
    else $default_type = !empty($available_types) ? reset($available_types) : '';
}

// Fetch scores
$stmt = $conn->prepare("SELECT general_score, key_specs_score, battery_score, camera_score, design_score, display_score, multimedia_score, network_score, performance_score, sensors_score, storage_score, final_score FROM device_scores WHERE device_id = ?");
$stmt->bind_param("i", $device_id);
$stmt->execute();
$scores = $stmt->get_result()->fetch_assoc();
$stmt->close();

function fetch_section($conn, $table, $device_id) {
    $stmt = $conn->prepare("SELECT * FROM `$table` WHERE device_id = ?");
    $stmt->bind_param("i", $device_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $result;
}

$tables = [
    'general' => ['icon' => 'info-circle', 'title' => 'General', 'score' => $scores['general_score'] ?? 0],
    'key_specs' => ['icon' => 'microchip', 'title' => 'Key Specs', 'score' => $scores['key_specs_score'] ?? 0],
    'performance' => ['icon' => 'bolt', 'title' => 'Performance', 'score' => $scores['performance_score'] ?? 0],
    'display' => ['icon' => 'compress', 'title' => 'Display', 'score' => $scores['display_score'] ?? 0],
    'camera' => ['icon' => 'camera', 'title' => 'Camera', 'score' => $scores['camera_score'] ?? 0],
    'battery' => ['icon' => 'battery-full', 'title' => 'Battery', 'score' => $scores['battery_score'] ?? 0],
    'design' => ['icon' => 'mobile-alt', 'title' => 'Design', 'score' => $scores['design_score'] ?? 0],
    'multimedia' => ['icon' => 'headphones', 'title' => 'Multimedia', 'score' => $scores['multimedia_score'] ?? 0],
    'network_connectivity' => ['icon' => 'wifi', 'title' => 'Network', 'score' => $scores['network_score'] ?? 0],
    'sensors' => ['icon' => 'fingerprint', 'title' => 'Sensors', 'score' => $scores['sensors_score'] ?? 0],
    'storage' => ['icon' => 'database', 'title' => 'Storage', 'score' => $scores['storage_score'] ?? 0]
];

// Contextual premium images for each spec section
$category_images = [
    'general' => 'https://images.unsplash.com/photo-1610945415295-d9bbf067e59c?q=80&w=1000&auto=format&fit=crop', // Abstract modern
    'key_specs' => 'https://images.unsplash.com/photo-1526406915894-7bcd65f60845?q=80&w=1000&auto=format&fit=crop', // Tech abstract
    'performance' => 'https://images.unsplash.com/photo-1518770660439-4636190af475?q=80&w=1000&auto=format&fit=crop', // Glowing circuit
    'display' => 'https://images.unsplash.com/photo-1611162617474-5b21e879e113?q=80&w=1000&auto=format&fit=crop', // Vibrant colors
    'camera' => 'https://images.unsplash.com/photo-1516035069371-29a1b244cc32?q=80&w=1000&auto=format&fit=crop', // Camera lens
    'battery' => 'https://images.unsplash.com/photo-1606857521015-7f9fcf423740?q=80&w=1000&auto=format&fit=crop', // Energy/light
    'design' => 'https://images.unsplash.com/photo-1600080972464-8e5f35f63d08?q=80&w=1000&auto=format&fit=crop', // Sleek edges
    'multimedia' => 'https://images.unsplash.com/photo-1612222869049-d8ec83637a3c?q=80&w=1000&auto=format&fit=crop', // Audio/visual
    'network_connectivity' => 'https://images.unsplash.com/photo-1544197150-b99a580bb7a8?q=80&w=1000&auto=format&fit=crop', // Global/network
    'sensors' => 'https://images.unsplash.com/photo-1550751827-4bd374c3f58b?q=80&w=1000&auto=format&fit=crop', // Cyber/security
    'storage' => 'https://images.unsplash.com/photo-1558494949-ef010cbdcc31?q=80&w=1000&auto=format&fit=crop' // Data blocks
];

$final_score = $scores['final_score'] ?? 0;
$delivery_date = date('D, M j', strtotime('+3 days'));
?>

<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?php echo htmlspecialchars($device['brand'] . ' ' . $device['model_name']); ?> - Buy</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --brand-black: #111111;
            --brand-gray: #fbfbfd; 
            --brand-text: #1d1d1f;
            --brand-subtext: #86868b;
            --brand-accent: #0071e3;
            --brand-accent-hover: #0077ED;
            --border-light: #e5e5ea;
            --radius-lg: 24px;
            --radius-md: 14px;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: #ffffff; 
            color: var(--brand-text);
            margin: 0;
            padding-top: 60px; 
            -webkit-font-smoothing: antialiased;
            overflow-x: hidden;
        }

        /* --- SCROLL ANIMATIONS --- */
        .reveal-on-scroll {
            opacity: 0;
            transform: translateY(40px);
            transition: opacity 0.8s cubic-bezier(0.16, 1, 0.3, 1), transform 0.8s cubic-bezier(0.16, 1, 0.3, 1);
        }
        .reveal-on-scroll.visible {
            opacity: 1;
            transform: translateY(0);
        }

        /* --- PREMIUM LAYOUT --- */
        .product-page-container {
            max-width: 1300px;
            margin: 0 auto;
            padding: 2rem 1.5rem;
        }

        @media (min-width: 1024px) {
            .product-grid {
                display: grid;
                grid-template-columns: 1.1fr 0.9fr;
                gap: 5rem;
                align-items: start;
            }
            .gallery-column {
                position: sticky;
                top: 100px;
                height: calc(100vh - 140px);
                display: flex;
                flex-direction: column;
            }
        }

        /* --- TYPOGRAPHY --- */
        .brand-name {
            font-size: 1.1rem;
            color: var(--brand-subtext);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: 0.5rem;
        }
        .device-title {
            font-size: 2.75rem;
            line-height: 1.1;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: var(--brand-black);
            margin-bottom: 0.5rem;
        }
        .config-price-container {
            margin-bottom: 2.5rem;
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }
        .config-price {
            font-size: 1.85rem;
            font-weight: 600;
            color: var(--brand-text);
            letter-spacing: -0.01em;
        }

        /* --- PERFECT IMAGE GALLERY --- */
        .gallery-main {
            width: 100%;
            aspect-ratio: 1 / 1; 
            max-height: 600px; 
            background: var(--brand-gray);
            border-radius: var(--radius-lg);
            position: relative;
            overflow: hidden;
            display: flex;
            border: 1px solid rgba(0,0,0,0.04);
            box-shadow: inset 0 0 40px rgba(0,0,0,0.02);
        }
        .slider {
            display: flex;
            transition: transform 0.6s cubic-bezier(0.25, 1, 0.5, 1);
            width: 100%;
            height: 100%;
        }
        .slide {
            flex: 0 0 100%;
            height: 100%;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 3rem; 
            box-sizing: border-box;
        }
        .device-image {
            width: 100%;
            height: 100%;
            object-fit: contain; 
            filter: drop-shadow(0 20px 30px rgba(0,0,0,0.08));
            transition: transform 0.6s cubic-bezier(0.16, 1, 0.3, 1);
        }
        .slide:hover .device-image {
            transform: scale(1.05) translateY(-5px);
        }
        .slider-nav {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            width: 100%;
            display: flex;
            justify-content: space-between;
            padding: 0 1rem;
            pointer-events: none;
        }
        .slider-btn {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border: 1px solid var(--border-light);
            width: 44px;
            height: 44px;
            border-radius: 50%;
            cursor: pointer;
            pointer-events: auto;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--brand-text);
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            transition: all 0.2s ease;
        }
        .slider-btn:hover {
            background: white;
            transform: scale(1.05);
            border-color: #d1d1d6;
        }
        
        .thumbnail-container {
            display: flex;
            gap: 1rem;
            margin-top: 1.5rem;
            padding-bottom: 0.5rem;
            overflow-x: auto;
            scroll-behavior: smooth;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: none; 
        }
        .thumbnail-container::-webkit-scrollbar { display: none; }
        @media (min-width: 1024px) {
            .thumbnail-container { justify-content: center; overflow-x: visible; }
        }
        .thumbnail {
            width: 68px;
            height: 68px;
            flex-shrink: 0;
            background: var(--brand-gray);
            border-radius: var(--radius-md);
            cursor: pointer;
            border: 2px solid transparent;
            padding: 0.5rem;
            object-fit: contain;
            transition: all 0.2s ease;
        }
        .thumbnail.active {
            border-color: var(--brand-accent);
            background: white;
            box-shadow: 0 4px 12px rgba(0,113,227,0.12);
        }

        /* --- CONFIGURATORS --- */
        .config-section { margin-bottom: 2.5rem; }
        .section-label {
            font-size: 1.15rem;
            font-weight: 600;
            margin-bottom: 1.25rem;
            color: var(--brand-text);
        }
        
        .type-toggle-container {
            display: inline-flex;
            flex-wrap: wrap;
            background: var(--brand-gray);
            padding: 6px;
            border-radius: 99px;
            margin-bottom: 2rem;
            border: 1px solid var(--border-light);
        }
        .type-toggle-btn {
            padding: 10px 24px;
            border-radius: 99px;
            border: none;
            background: transparent;
            font-weight: 500;
            color: var(--brand-subtext);
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 0.95rem;
        }
        .type-toggle-btn.active {
            background: white;
            color: var(--brand-text);
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            font-weight: 600;
        }

        .color-grid { display: flex; gap: 1.25rem; flex-wrap: wrap; }
        .color-box {
            display: flex; flex-direction: column; align-items: center;
            gap: 0.5rem; cursor: pointer; transition: all 0.2s ease;
        }
        .color-box.disabled { opacity: 0.3; cursor: not-allowed; filter: grayscale(100%); pointer-events: none; }
        .color-swatch-ring {
            width: 48px; height: 48px; border-radius: 50%;
            border: 2px solid transparent; display: flex;
            align-items: center; justify-content: center; transition: all 0.2s ease;
        }
        .color-box.selected .color-swatch-ring { border-color: var(--brand-accent); }
        .color-swatch-inner {
            width: 36px; height: 36px; border-radius: 50%;
            box-shadow: inset 0 2px 4px rgba(0,0,0,0.1);
        }
        .color-label { font-size: 0.85rem; color: var(--brand-subtext); font-weight: 500; }
        .color-box.selected .color-label { color: var(--brand-text); font-weight: 600; }

        .spec-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(110px, 1fr)); gap: 1rem; }
        .spec-box {
            border: 2px solid var(--border-light); border-radius: var(--radius-md);
            padding: 1.25rem 1rem; text-align: center; cursor: pointer;
            transition: all 0.2s ease; background: white; display: flex;
            align-items: center; justify-content: center;
        }
        .spec-box:hover:not(.disabled) { border-color: #c7c7cc; }
        .spec-box.selected { border-color: var(--brand-accent); background: rgba(0, 113, 227, 0.04); }
        .spec-box.disabled { background: var(--brand-gray); border-color: #f0f0f0; cursor: not-allowed; }
        .spec-box.disabled .spec-value { color: #a1a1a6; text-decoration: line-through; }
        .spec-value { font-size: 1.1rem; font-weight: 600; color: var(--brand-text); }

        .stock-badge {
            padding: 6px 14px; border-radius: 8px; font-size: 0.85rem;
            font-weight: 600; display: inline-flex; align-items: center; gap: 6px;
        }
        .stock-out { background: #fef2f2; color: #ef4444; border: 1px solid #fee2e2; }
        .stock-in { background: #ecfdf5; color: #10b981; border: 1px solid #d1fae5; }
        .pulse-dot {
            width: 8px; height: 8px; border-radius: 50%; background: #10b981;
            box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); animation: pulse 2s infinite;
        }
        @keyframes pulse {
            0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
            70% { transform: scale(1); box-shadow: 0 0 0 6px rgba(16, 185, 129, 0); }
            100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
        }

        .btn-primary {
            background: var(--brand-accent); color: white; width: 100%;
            padding: 1.25rem; border-radius: var(--radius-lg); font-size: 1.15rem;
            font-weight: 600; border: none; cursor: pointer; transition: all 0.3s ease;
            display: flex; align-items: center; justify-content: center; gap: 0.5rem;
        }
        .btn-primary:hover:not(:disabled) {
            background: var(--brand-accent-hover); transform: translateY(-2px);
            box-shadow: 0 8px 16px rgba(0,113,227,0.2);
        }
        .btn-primary:disabled {
            background: var(--brand-gray); color: #a1a1a6; cursor: not-allowed;
            border: 1px solid var(--border-light); transform: none; box-shadow: none;
        }

        .delivery-info {
            background: #f8fafc; border: 1px solid #e2e8f0; border-radius: var(--radius-md);
            padding: 1rem; margin-bottom: 1.5rem; display: flex; align-items: center; gap: 1rem;
        }
        .trust-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-top: 1.5rem; }
        .trust-item { display: flex; align-items: center; gap: 0.75rem; font-size: 0.9rem; color: var(--brand-subtext); font-weight: 500; }
        .trust-item i { color: var(--brand-text); font-size: 1.1rem; width: 20px; text-align: center; }

        /* --- HIGHLIGHTS SECTION --- */
        .highlights-wrapper {
            background: linear-gradient(180deg, #fbfbfd 0%, #ffffff 100%);
            border-radius: 32px; padding: 6rem 2rem; margin: 4rem auto;
            text-align: center; max-width: 1280px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.02); border: 1px solid rgba(0,0,0,0.04);
        }
        .highlights-wrapper h2 {
            font-size: 3.5rem; font-weight: 800; margin-bottom: 1rem;
            background: linear-gradient(135deg, #1d1d1f, #434345);
            -webkit-background-clip: text; -webkit-text-fill-color: transparent;
        }
        .highlights-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 2rem; max-width: 1100px; margin: 4rem auto 0; }
        .highlight-item {
            padding: 3rem 2rem; background: #ffffff; border-radius: var(--radius-lg);
            border: 1px solid rgba(0,0,0,0.05); box-shadow: 0 10px 30px rgba(0,0,0,0.03);
            transition: all 0.4s cubic-bezier(0.16, 1, 0.3, 1);
        }
        .highlight-item:hover {
            transform: translateY(-8px); box-shadow: 0 20px 40px rgba(0,0,0,0.08);
            border-color: rgba(0,113,227,0.2);
        }
        .highlight-icon-wrapper {
            width: 70px; height: 70px; background: #f5f5f7; border-radius: 50%;
            display: flex; align-items: center; justify-content: center; margin: 0 auto 1.5rem;
            transition: all 0.4s ease;
        }
        .highlight-item:hover .highlight-icon-wrapper { background: var(--brand-accent); }
        .highlight-item i { font-size: 1.8rem; color: var(--brand-text); transition: all 0.4s ease; }
        .highlight-item:hover i { color: #ffffff; transform: scale(1.1); }
        .highlight-item h3 { font-weight: 700; font-size: 1.3rem; margin-bottom: 0.75rem; color: var(--brand-black); }
        .highlight-item p { font-weight: 400; font-size: 1rem; color: var(--brand-subtext); line-height: 1.6; }

        /* --- SIMPLE & ELEGANT "WHAT'S IN THE BOX" --- */
        .box-contents-container {
            background: #111111; color: white; padding: 6rem 2rem;
            margin: 4rem auto; border-radius: 32px; max-width: 1280px;
            display: grid; grid-template-columns: 1fr 1fr; align-items: center; gap: 4rem;
            position: relative; overflow: hidden;
        }
        
        .box-info-dark h2 { font-size: 3rem; font-weight: 800; margin-bottom: 1rem; }
        .box-info-dark p { font-size: 1.2rem; color: #a1a1a6; margin-bottom: 3rem; }
        
        .box-items-dark { display: grid; gap: 1.5rem; }
        .box-item-dark {
            display: flex; align-items: center; gap: 1.5rem;
            padding: 1.5rem; background: rgba(255,255,255,0.05);
            border-radius: var(--radius-md); border: 1px solid rgba(255,255,255,0.1);
            transition: transform 0.3s, background 0.3s;
        }
        .box-item-dark:hover { transform: translateX(10px); background: rgba(255,255,255,0.1); }
        .box-item-dark i { font-size: 1.8rem; color: #ffffff; width: 40px; text-align: center; }
        .box-item-dark span { font-size: 1.1rem; font-weight: 600; letter-spacing: 0.5px; }

        /* Simplified Animation Container */
        .box-animation-container {
            width: 100%; height: 400px;
            display: flex; justify-content: center; align-items: center;
            position: relative;
        }
        .iso-box-wrapper {
            position: relative; width: 200px; height: 250px;
            margin-top: 50px;
        }
        .iso-layer {
            position: absolute; top: 0; left: 0;
            width: 200px; height: 200px;
        }
        /* Isometric Shapes (CSS Polygons) */
        .iso-back {
            background: #1f1f1f;
            clip-path: polygon(100px 0px, 200px 50px, 100px 100px, 0px 50px);
            z-index: 1;
        }
        .iso-front-left {
            background: linear-gradient(to bottom, #e5e5ea, #c7c7cc);
            clip-path: polygon(0px 50px, 100px 100px, 100px 180px, 0px 130px);
            z-index: 3;
        }
        .iso-front-right {
            background: linear-gradient(to bottom, #f5f5f7, #d2d2d7);
            clip-path: polygon(100px 100px, 200px 50px, 200px 130px, 100px 180px);
            z-index: 3;
        }
        .iso-lid {
            background: rgba(255,255,255,0.9);
            clip-path: polygon(100px 0px, 200px 50px, 100px 100px, 0px 50px);
            z-index: 4; top: -60px; /* offset upwards */
            animation: floatLidSimple 4s infinite alternate ease-in-out;
        }
        @keyframes floatLidSimple {
            0% { transform: translateY(0); }
            100% { transform: translateY(-15px); }
        }

        /* Simplified Animating Items */
        .anim-item {
            position: absolute;
            left: 65px; top: 60px; /* starts inside the box (center is at 100px) */
            width: 70px; height: 70px;
            background: white; border-radius: 16px;
            display: flex; align-items: center; justify-content: center;
            font-size: 2.2rem; color: var(--brand-text);
            box-shadow: 0 15px 35px rgba(0,0,0,0.3); border: 2px solid #f0f0f0;
            z-index: 2; /* between back and front */
            opacity: 0;
        }
        .anim-item.phone { animation: slideUpItem 6s infinite 0s; }
        .anim-item.cable { animation: slideUpItem 6s infinite 2s; }
        .anim-item.plug  { animation: slideUpItem 6s infinite 4s; }

        @keyframes slideUpItem {
            0%   { transform: translateY(10px); opacity: 0; }
            15%  { transform: translateY(-90px); opacity: 1; }
            85%  { transform: translateY(-110px); opacity: 1; }
            100% { transform: translateY(-140px); opacity: 0; }
        }

        /* --- IMMERSIVE FEATURE SPECS (DESKTOP) --- */
        .feature-specs-wrapper {
            max-width: 1280px; margin: 4rem auto; padding: 0 1.5rem;
        }
        .feature-section {
            display: grid; grid-template-columns: 1fr 1fr; align-items: center;
            gap: 4rem; margin-bottom: 6rem;
        }
        .feature-section:nth-child(even) {
            grid-template-columns: 1fr 1fr; /* Default */
        }
        @media (min-width: 1024px) {
            .feature-section:nth-child(even) .feature-image-container { order: 2; }
            .feature-section:nth-child(even) .feature-content { order: 1; }
        }

        /* UNIFORM EXACT SAME SIZE FOR ALL FEATURE IMAGES ON DESKTOP */
        .feature-image-container {
            width: 100%; 
            height: 400px; /* Fixed identical height for PC */
            border-radius: 32px;
            overflow: hidden; position: relative;
            box-shadow: 0 20px 40px rgba(0,0,0,0.06);
            background: var(--brand-gray); /* Placeholder if image loads slow */
        }
        .feature-image-container img {
            width: 100%; height: 100%; 
            object-fit: cover; object-position: center; /* PERFECT CENTER FIT */
            display: block;
            transition: transform 0.8s ease;
        }
        .feature-image-container:hover img { transform: scale(1.05); }
        .feature-image-overlay {
            position: absolute; inset: 0;
            background: linear-gradient(to top, rgba(0,0,0,0.4) 0%, transparent 50%);
            pointer-events: none;
        }

        .feature-content h2 {
            font-size: 2.5rem; font-weight: 800; margin-bottom: 0.5rem;
            display: flex; align-items: center; gap: 1rem; color: var(--brand-black);
        }
        .feature-content h2 i { color: var(--brand-accent); }
        .feature-content p.section-score {
            font-size: 1.1rem; color: var(--brand-subtext); font-weight: 500; margin-bottom: 2rem;
            display: flex; align-items: center; gap: 0.5rem;
        }

        .spec-cards-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;
        }
        .spec-glass-card {
            background: rgba(250, 250, 250, 0.8); backdrop-filter: blur(10px);
            border: 1px solid rgba(0,0,0,0.05); padding: 1.5rem;
            border-radius: var(--radius-md); transition: all 0.3s;
        }
        .spec-glass-card:hover {
            background: white; transform: translateY(-3px); box-shadow: 0 10px 20px rgba(0,0,0,0.04);
            border-color: rgba(0,113,227,0.2);
        }
        .spec-card-key { font-size: 0.85rem; text-transform: uppercase; letter-spacing: 0.05em; color: var(--brand-subtext); margin-bottom: 0.5rem; font-weight: 600; }
        .spec-card-val { font-size: 1.1rem; font-weight: 700; color: var(--brand-text); line-height: 1.4; }

        /* --- POPUP MODAL --- */
        .glass-modal {
            position: fixed;
            inset: 0;
            z-index: 9999;
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s ease;
        }
        .glass-modal.active {
            opacity: 1;
            visibility: visible;
        }
        .glass-backdrop {
            position: absolute;
            inset: 0;
            background: rgba(0,0,0,0.5);
            backdrop-filter: blur(5px);
        }
        .glass-content {
            position: relative;
            background: white;
            width: 90%;
            max-width: 420px;
            border-radius: 24px;
            padding: 2rem;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            transform: translateY(20px) scale(0.95);
            transition: all 0.4s cubic-bezier(0.16, 1, 0.3, 1);
        }
        .glass-modal.active .glass-content {
            transform: translateY(0) scale(1);
        }
        .modal-icon-success {
            width: 60px;
            height: 60px;
            background: #e8f5e9;
            color: #4caf50;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin: 0 auto 1.5rem;
        }
        .btn-outline {
            background: transparent;
            border: 2px solid var(--border-light);
            color: var(--brand-text);
        }
        .btn-outline:hover {
            background: var(--brand-gray);
            border-color: #c7c7cc;
        }

        /* =========================================================
           MOBILE & RESPONSIVE QUERIES
           ========================================================= */

        @media (max-width: 1024px) {
            .device-title { font-size: 2.2rem; }
            .highlights-wrapper h2 { font-size: 2.5rem; }
            .config-price { font-size: 1.5rem; }
            .gallery-main { max-height: 450px; }
            .slide { padding: 2rem; }
            
            /* Box Contents */
            .box-contents-container { grid-template-columns: 1fr; text-align: center; }
            
            /* Feature Specs (Tablet) */
            .feature-section { grid-template-columns: 1fr; gap: 2rem; margin-bottom: 4rem; }
            .feature-section:nth-child(even) .feature-image-container { order: 1; }
            .feature-section:nth-child(even) .feature-content { order: 2; }
            .feature-image-container { height: 350px; }
        }

        @media (max-width: 768px) {
            .product-page-container { padding: 1.5rem 1rem; }
            .device-title { font-size: 1.8rem; }
            .config-price { font-size: 1.3rem; }
            
            /* Gallery scaling */
            .gallery-main { height: 350px; max-height: 350px; border-radius: 16px; }
            .slide { padding: 1.5rem; }
            
            /* Config Adjustments */
            .type-toggle-container { border-radius: 16px; padding: 4px; justify-content: center; }
            .type-toggle-btn { padding: 8px 16px; font-size: 0.85rem; }
            .section-label { font-size: 1.05rem; margin-bottom: 1rem; }
            .trust-grid { grid-template-columns: 1fr; gap: 0.5rem; }
            
            /* Highlights & Box */
            .highlights-wrapper { padding: 3rem 1.5rem; margin: 2rem auto; border-radius: 24px; }
            .highlights-wrapper h2 { font-size: 2rem; }
            .highlights-wrapper p.subtitle { margin-bottom: 2rem; font-size: 1.1rem; }
            .highlights-grid { margin-top: 2rem; }
            .highlight-item { padding: 2rem 1.5rem; }
            
            .box-contents-container { padding: 3rem 1.5rem; margin: 2rem auto; border-radius: 24px; gap: 2rem; }
            .box-info-dark h2 { font-size: 2rem; }
            .box-info-dark p { font-size: 1rem; margin-bottom: 2rem; }
            .box-item-dark { flex-direction: column; text-align: center; padding: 1.2rem; transform: none !important; }
            .box-animation-container { height: 300px; transform: scale(0.7); margin-top: -2rem; }
            
            /* --- REDESIGNED TECH SPECS FOR MOBILE (TABLE/LIST FORMAT) --- */
            .feature-specs-wrapper { padding: 0 1rem; margin: 2rem auto; }
            .feature-specs-wrapper .text-center h2 { font-size: 2.2rem; margin-bottom: 0.5rem; }
            .feature-specs-wrapper .text-center p { font-size: 1.1rem; margin-top: 0; }
            
            /* Hide Image entirely on Mobile */
            .feature-image-container { display: none !important; }
            
            /* Clean up section spacing */
            .feature-section { display: block; margin-bottom: 2.5rem; }
            
            /* Redesign headers as table headers */
            .feature-content h2 { 
                font-size: 1.6rem; 
                justify-content: flex-start; 
                margin-bottom: 1rem; 
                padding-bottom: 0.75rem;
                border-bottom: 2px solid var(--border-light);
            }
            .feature-content p.section-score { justify-content: flex-start; margin-bottom: 1rem; }
            
            /* Convert bulky cards to a clean, unified table-like list */
            .spec-cards-grid { 
                display: flex; 
                flex-direction: column; 
                gap: 0; 
                background: #ffffff; 
                border: 1px solid var(--border-light); 
                border-radius: var(--radius-md); 
                overflow: hidden; 
            }
            .spec-glass-card { 
                background: transparent; 
                border: none; 
                border-bottom: 1px solid var(--border-light); 
                border-radius: 0; 
                padding: 1rem 1.25rem; 
                backdrop-filter: none; 
                display: grid;
                grid-template-columns: 1fr 1.5fr; /* Name and Value side-by-side */
                gap: 1rem;
                align-items: baseline;
                transition: none; /* Remove hover fx on mobile */
            }
            .spec-glass-card:last-child { border-bottom: none; }
            .spec-glass-card:hover { transform: none; box-shadow: none; background: #fbfbfd; border-color: var(--border-light); }
            
            /* Adjust typography for table list */
            .spec-card-key { font-size: 0.85rem; margin-bottom: 0; color: var(--brand-subtext); }
            .spec-card-val { font-size: 0.95rem; line-height: 1.3; }
        }

        @media (max-width: 480px) {
            /* Extremely small phones */
            .gallery-main { height: 280px; max-height: 280px; }
            .box-animation-container { transform: scale(0.6); }
            .spec-grid { grid-template-columns: 1fr 1fr; }
            
            /* Stack spec names and values on ultra-small screens */
            .spec-glass-card {
                grid-template-columns: 1fr; 
                gap: 0.25rem;
            }
        }
    </style>
</head>
<body>
    <div class="product-page-container reveal-on-scroll">
        <a href="buy_p.php" class="nav-back">
            <i class="fas fa-arrow-left"></i> All Products
        </a>

        <div class="product-grid">
            <!-- Left Column: Gallery -->
            <div class="gallery-column">
                <div class="gallery-main">
                    <div class="slider">
                        <?php foreach ($images as $index => $image): ?>
                            <div class="slide">
                                <img src="<?php echo $image['src']; ?>" alt="Device View" class="device-image">
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if (count($images) > 1): ?>
                    <div class="slider-nav">
                        <button class="slider-btn prev-btn"><i class="fas fa-chevron-left"></i></button>
                        <button class="slider-btn next-btn"><i class="fas fa-chevron-right"></i></button>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="thumbnail-container">
                    <?php foreach ($images as $index => $image): ?>
                        <img src="<?php echo $image['src']; ?>" class="thumbnail <?php echo $index === 0 ? 'active' : ''; ?>" data-index="<?php echo $index; ?>">
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Right Column: Config -->
            <div class="config-column mt-6 lg:mt-0">
                <h2 class="brand-name"><?php echo htmlspecialchars($device['brand']); ?></h2>
                <h1 class="device-title"><?php echo htmlspecialchars($device['model_name']); ?></h1>
                
                <div class="config-price-container" id="configPriceContainer_<?php echo $device_id; ?>">
                    <span class="config-price" id="configPrice_<?php echo $device_id; ?>">Select configuration</span>
                    <span id="stockBadge" class="stock-badge hidden"></span>
                </div>

                <?php if (count($available_types) > 0): ?>
                <div class="type-toggle-container">
                    <?php if (in_array('new', $available_types)): ?>
                        <button class="type-toggle-btn <?php echo $default_type == 'new' ? 'active' : ''; ?>" data-type="new">New</button>
                    <?php endif; ?>
                    <?php if (in_array('refurbished', $available_types)): ?>
                        <button class="type-toggle-btn <?php echo $default_type == 'refurbished' ? 'active' : ''; ?>" data-type="refurbished">Refurbished</button>
                    <?php endif; ?>
                    <?php if (in_array('upcoming', $available_types)): ?>
                        <button class="type-toggle-btn <?php echo $default_type == 'upcoming' ? 'active' : ''; ?>" data-type="upcoming">Upcoming</button>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <div class="config-section">
                    <div class="section-label">Finish. <span class="text-gray-400 font-normal">Pick your favorite.</span></div>
                    <div class="color-grid" data-type="color"></div>
                </div>

                <div class="config-section">
                    <div class="section-label">Memory. <span class="text-gray-400 font-normal">Power your workflow.</span></div>
                    <div class="spec-grid" data-type="ram"></div>
                </div>

                <div class="config-section">
                    <div class="section-label">Storage. <span class="text-gray-400 font-normal">Space for everything.</span></div>
                    <div class="spec-grid" data-type="storage"></div>
                </div>

                <div class="mt-8 mb-8 pt-8 border-t border-gray-200">
                    <div class="delivery-info hidden" id="deliveryInfo">
                        <i class="fas fa-box text-2xl text-gray-400"></i>
                        <div>
                            <p class="font-semibold text-sm text-gray-900">Order now. Delivers by <span class="text-[var(--brand-accent)]"><?php echo $delivery_date; ?></span></p>
                            <p class="text-xs text-gray-500">Free delivery to your location.</p>
                        </div>
                    </div>

                    <button class="btn-primary add-to-cart" data-device-id="<?php echo $device_id; ?>" data-device-name="<?php echo htmlspecialchars($device['brand'] . ' ' . $device['model_name'], ENT_QUOTES); ?>" disabled>
                        <span>Select Options</span>
                    </button>
                    <div id="errorMessage" class="hidden text-center text-red-500 mt-4 text-sm font-medium bg-red-50 py-3 rounded-xl border border-red-100"></div>
                    
                    <div class="trust-grid">
                        <div class="trust-item"><i class="fas fa-truck-fast"></i> Free Delivery</div>
                        <div class="trust-item"><i class="fas fa-arrow-rotate-left"></i> 14-Day Returns</div>
                        <div class="trust-item"><i class="fas fa-shield-halved"></i> 1 Year Warranty</div>
                        <div class="trust-item"><i class="fas fa-lock"></i> Secure Checkout</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Highlights -->
    <div class="px-4 sm:px-6 lg:px-8 reveal-on-scroll">
        <div class="highlights-wrapper">
            <h2>Brilliant in every way.</h2>
            <p class="subtitle">Meticulously engineered to give you the ultimate experience.</p>
            <div class="highlights-grid">
                <div class="highlight-item">
                    <div class="highlight-icon-wrapper"><i class="fas fa-microchip"></i></div>
                    <h3>Next-Gen Power</h3>
                    <p>Experience blazing fast speeds and seamless multitasking with the most advanced processor ever put in a smartphone.</p>
                </div>
                <div class="highlight-item">
                    <div class="highlight-icon-wrapper"><i class="fas fa-camera-retro"></i></div>
                    <h3>Pro-Level Camera</h3>
                    <p>Capture cinematic videos and studio-quality portraits effortlessly, even in low light conditions.</p>
                </div>
                <div class="highlight-item">
                    <div class="highlight-icon-wrapper"><i class="fas fa-battery-full"></i></div>
                    <h3>All-Day Battery</h3>
                    <p>Optimized efficiency provides power that lasts way past sunset, keeping you connected when it matters most.</p>
                </div>
            </div>
        </div>
    </div>

    <!-- What's In The Box with Simplified Animation -->
    <div class="px-4 sm:px-6 lg:px-8 reveal-on-scroll">
        <div class="box-contents-container">
            <div class="box-info-dark">
                <h2>What's in the Box</h2>
                <p>Everything you need, sustainably packaged and ready to go. Designed to reduce environmental impact without compromising quality.</p>
                <div class="box-items-dark">
                    <div class="box-item-dark">
                        <i class="fas fa-mobile-screen-button"></i>
                        <span><?php echo htmlspecialchars($device['brand']); ?> Smartphone</span>
                    </div>
                    <div class="box-item-dark">
                        <i class="fab fa-usb"></i>
                        <span>USB-C to USB-C Fast Charging Cable</span>
                    </div>
                    <div class="box-item-dark">
                        <i class="fas fa-plug"></i>
                        <span>20W Power Adapter</span>
                    </div>
                </div>
            </div>
            
            <div class="box-animation-container">
                <div class="iso-box-wrapper">
                    <!-- Isometric Back / Inside -->
                    <div class="iso-layer iso-back"></div>
                    
                    <!-- Animated Items (between back and front walls) -->
                    <div class="anim-item phone"><i class="fas fa-mobile-screen-button"></i></div>
                    <div class="anim-item cable"><i class="fab fa-usb"></i></div>
                    <div class="anim-item plug"><i class="fas fa-plug"></i></div>
                    
                    <!-- Isometric Front Walls -->
                    <div class="iso-layer iso-front-left"></div>
                    <div class="iso-layer iso-front-right"></div>
                    
                    <!-- Isometric Lid Floating -->
                    <div class="iso-layer iso-lid"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- IMMERSIVE FEATURE SPECS -->
    <div class="feature-specs-wrapper">
        <div class="text-center mb-10 lg:mb-16 reveal-on-scroll">
            <h2 class="text-3xl md:text-5xl font-extrabold text-gray-900 tracking-tight">Technical Specifications</h2>
            <p class="text-lg md:text-xl text-gray-500 mt-2 md:mt-4">A closer look at what makes it tick.</p>
        </div>

        <?php 
        foreach ($tables as $tbl => $info): 
            $data = fetch_section($conn, $tbl, $device_id);
            if (!$data) continue;
            
            // Get contextual image or default
            $img_url = $category_images[$tbl] ?? 'https://images.unsplash.com/photo-1550751827-4bd374c3f58b?q=80&w=1000&auto=format&fit=crop';
            $score = $info['score'];
        ?>
            <div class="feature-section reveal-on-scroll">
                <!-- Image only displayed on Desktop/Tablet view -->
                <div class="feature-image-container">
                    <img src="<?php echo $img_url; ?>" alt="<?php echo $info['title']; ?> Features">
                    <div class="feature-image-overlay"></div>
                </div>
                
                <div class="feature-content">
                    <h2><i class="fas fa-<?php echo $info['icon']; ?>"></i> <?php echo $info['title']; ?></h2>
                    
                    <?php if($score > 0): ?>
                    <p class="section-score">
                        <span class="inline-flex items-center justify-center w-8 h-8 rounded-full" style="background: rgba(0,113,227,0.1); color: var(--brand-accent); font-weight:bold; font-size:0.8rem;">
                            <?php echo round($score); ?>
                        </span>
                        Performance Score
                    </p>
                    <?php endif; ?>

                    <div class="spec-cards-grid">
                        <?php foreach ($data as $key => $val):
                            if ($key === 'device_id' || strpos($key, '_id') !== false || $val === '' || $val === null) continue;
                            if ($val === '1' || $val === 1) $val = 'Yes';
                            if ($val === '0' || $val === 0) $val = 'No';
                        ?>
                            <div class="spec-glass-card">
                                <div class="spec-card-key"><?php echo ucwords(str_replace('_', ' ', $key)); ?></div>
                                <div class="spec-card-val"><?php echo nl2br(htmlspecialchars($val)); ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Glassmorphism Popup -->
    <div id="popupModal" class="glass-modal">
        <div class="glass-backdrop" onclick="closePopup()"></div>
        <div class="glass-content text-center">
            <button class="absolute top-5 right-5 text-gray-400 hover:text-gray-800 transition" onclick="closePopup()">
                <i class="fas fa-times text-xl"></i>
            </button>
            <div class="modal-icon-success">
                <i class="fas fa-check"></i>
            </div>
            <h3 class="text-2xl font-bold mb-2 text-gray-900">Added to Bag</h3>
            <p class="text-gray-500 mb-6" id="popupItemDetails">Device details will appear here.</p>
            
            <img id="popupImage" src="" alt="Device" class="h-32 mx-auto mb-6 object-contain">
            
            <div class="flex flex-col gap-3">
                <a href="cart.php" class="btn-primary" style="text-decoration: none;">Review Bag & Checkout</a>
                <button class="btn-primary btn-outline" onclick="closePopup()">Continue Shopping</button>
            </div>
        </div>
    </div>

    <?php include 'footer.php'; ?>

    <script>
        const configs = <?php echo json_encode($configs); ?>;
        const deviceId = <?php echo $device_id; ?>;
        const images = <?php echo json_encode($images); ?>;
        const isLoggedIn = <?php echo $is_logged_in ? 'true' : 'false'; ?>;

        // Reveal on scroll logic
        document.addEventListener('DOMContentLoaded', () => {
            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('visible');
                    }
                });
            }, { threshold: 0.1 });
            
            document.querySelectorAll('.reveal-on-scroll').forEach(el => observer.observe(el));
        });

        // Helper to match colors to hex
        function getColorHex(colorName) {
            const colors = {
                'black': '#1c1c1e', 'white': '#f5f5f7', 'silver': '#e3e4e5', 'gray': '#8e8e93',
                'red': '#ff3b30', 'blue': '#007aff', 'green': '#34c759', 'yellow': '#ffcc00',
                'purple': '#af52de', 'pink': '#ff2d55', 'gold': '#f1e2c3', 'orange': '#ff9500',
                'titanium': '#878681', 'graphite': '#4c4c4e', 'sierra blue': '#9eb4c8',
                'alpine green': '#505f4e', 'midnight': '#2e3641', 'starlight': '#faf6f0',
                'space black': '#2f2f2f', 'deep purple': '#594f63', 'natural titanium': '#8f8a84',
                'blue titanium': '#3c4353', 'white titanium': '#f2f1ec', 'black titanium': '#323233'
            };
            const lowerColor = colorName.toLowerCase();
            if (colors[lowerColor]) return colors[lowerColor];
            for (const key in colors) {
                if (lowerColor.includes(key)) return colors[key];
            }
            return '#d2d2d7'; 
        }

        document.addEventListener('DOMContentLoaded', () => {
            // Slider Logic
            const slider = document.querySelector('.slider');
            const slides = document.querySelectorAll('.slide');
            const prevBtn = document.querySelector('.prev-btn');
            const nextBtn = document.querySelector('.next-btn');
            const thumbnails = document.querySelectorAll('.thumbnail');
            let currentIndex = 0;

            function showSlide(index) {
                if (!slides.length) return;
                index = Math.max(0, Math.min(index, slides.length - 1));
                currentIndex = index;
                slider.style.transform = `translateX(-${currentIndex * 100}%)`;
                if(prevBtn) prevBtn.style.opacity = currentIndex === 0 ? '0.3' : '1';
                if(nextBtn) nextBtn.style.opacity = currentIndex === slides.length - 1 ? '0.3' : '1';
                
                thumbnails.forEach(t => t.classList.remove('active'));
                if(thumbnails[currentIndex]) {
                    thumbnails[currentIndex].classList.add('active');
                    thumbnails[currentIndex].scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
                }
            }

            if(prevBtn) prevBtn.addEventListener('click', () => showSlide(currentIndex - 1));
            if(nextBtn) nextBtn.addEventListener('click', () => showSlide(currentIndex + 1));
            thumbnails.forEach(t => {
                t.addEventListener('click', () => showSlide(parseInt(t.dataset.index)));
            });
            showSlide(0);

            // Configurators
            const colorContainer = document.querySelector('.color-grid');
            const ramContainer = document.querySelector('.spec-grid[data-type="ram"]');
            const storageContainer = document.querySelector('.spec-grid[data-type="storage"]');
            const priceDisplay = document.querySelector(`#configPrice_${deviceId}`);
            const stockBadge = document.getElementById('stockBadge');
            const deliveryInfo = document.getElementById('deliveryInfo');
            const addButton = document.querySelector('.add-to-cart');
            const typeButtons = document.querySelectorAll('.type-toggle-btn');

            const colors = [...new Set(configs.map(c => c.color).filter(c => c))];
            const rams = [...new Set(configs.map(c => c.ram).filter(r => r))];
            const storages = [...new Set(configs.map(c => c.storage).filter(s => s))];

            let selectedType = '<?php echo $default_type; ?>';
            let selectedColor = '';
            let selectedRam = '';
            let selectedStorage = '';

            typeButtons.forEach(btn => {
                btn.addEventListener('click', () => {
                    typeButtons.forEach(b => b.classList.remove('active'));
                    btn.classList.add('active');
                    selectedType = btn.dataset.type;
                    updateOptions();
                });
            });

            // Build UI
            colors.forEach(color => {
                const box = document.createElement('div');
                box.className = 'color-box';
                box.dataset.value = color;
                const hex = getColorHex(color);
                const isLight = hex === '#f5f5f7' || hex === '#faf6f0' || hex === '#ffffff' || hex === '#f2f1ec';
                box.innerHTML = `
                    <div class="color-swatch-ring"><div class="color-swatch-inner" style="background-color: ${hex}; ${isLight ? 'border: 1px solid #d2d2d7;' : ''}"></div></div>
                    <span class="color-label">${color.charAt(0).toUpperCase() + color.slice(1)}</span>
                `;
                box.addEventListener('click', () => selectBox(box, 'color'));
                colorContainer.appendChild(box);
            });

            rams.forEach(ram => {
                const box = document.createElement('div');
                box.className = 'spec-box'; box.dataset.value = ram;
                box.innerHTML = `<span class="spec-value">${ram}</span>`;
                box.addEventListener('click', () => selectBox(box, 'ram'));
                ramContainer.appendChild(box);
            });

            storages.forEach(storage => {
                const box = document.createElement('div');
                box.className = 'spec-box'; box.dataset.value = storage;
                box.innerHTML = `<span class="spec-value">${storage}</span>`;
                box.addEventListener('click', () => selectBox(box, 'storage'));
                storageContainer.appendChild(box);
            });

            function selectBox(box, type) {
                if(box.classList.contains('disabled')) return;
                box.parentElement.querySelectorAll(type === 'color' ? '.color-box' : '.spec-box').forEach(b => b.classList.remove('selected'));
                box.classList.add('selected');
                
                if (type === 'color') {
                    selectedColor = box.dataset.value;
                    const imgIndex = images.findIndex(img => img.color.toLowerCase() === selectedColor.toLowerCase());
                    if (imgIndex !== -1) showSlide(imgIndex);
                }
                if (type === 'ram') selectedRam = box.dataset.value;
                if (type === 'storage') selectedStorage = box.dataset.value;
                updateOptions();
            }

            function updateOptions() {
                const typeConfigs = configs.filter(c => c.type.toLowerCase() === selectedType);
                
                if (selectedColor && !typeConfigs.some(c => c.color === selectedColor)) {
                    selectedColor = ''; colorContainer.querySelectorAll('.color-box').forEach(b => b.classList.remove('selected'));
                }
                if (selectedRam && !typeConfigs.some(c => c.ram == selectedRam)) {
                    selectedRam = ''; ramContainer.querySelectorAll('.spec-box').forEach(b => b.classList.remove('selected'));
                }
                if (selectedStorage && !typeConfigs.some(c => c.storage == selectedStorage)) {
                    selectedStorage = ''; storageContainer.querySelectorAll('.spec-box').forEach(b => b.classList.remove('selected'));
                }

                colorContainer.querySelectorAll('.color-box').forEach(box => {
                    const isAvailable = typeConfigs.some(c => c.color === box.dataset.value);
                    box.classList.toggle('disabled', !isAvailable);
                });
                ramContainer.querySelectorAll('.spec-box').forEach(box => {
                    const isAvailable = typeConfigs.some(c => c.ram == box.dataset.value && (!selectedColor || c.color === selectedColor));
                    box.classList.toggle('disabled', !isAvailable);
                });
                storageContainer.querySelectorAll('.spec-box').forEach(box => {
                    const isAvailable = typeConfigs.some(c => c.storage == box.dataset.value && (!selectedColor || c.color === selectedColor) && (!selectedRam || c.ram == selectedRam));
                    box.classList.toggle('disabled', !isAvailable);
                });

                if (selectedColor && selectedRam && selectedStorage) {
                    const config = typeConfigs.find(c => c.color === selectedColor && c.ram == selectedRam && c.storage == selectedStorage);
                    if (config) {
                        priceDisplay.innerHTML = `Rs. ${parseFloat(config.price).toLocaleString('en-IN')}`;
                        if(config.quantity <= 0) {
                            stockBadge.className = 'stock-badge stock-out'; stockBadge.innerHTML = '<i class="fas fa-times-circle"></i> Out of Stock';
                            deliveryInfo.classList.add('hidden'); addButton.disabled = true; addButton.innerHTML = 'Out of Stock';
                        } else {
                            stockBadge.className = 'stock-badge stock-in'; stockBadge.innerHTML = '<div class="pulse-dot"></div> In Stock';
                            deliveryInfo.classList.remove('hidden'); addButton.disabled = false; addButton.innerHTML = '<i class="fas fa-shopping-bag"></i> Add to Bag';
                        }
                    } else {
                        priceDisplay.textContent = 'Unavailable Option';
                        stockBadge.className = 'hidden'; deliveryInfo.classList.add('hidden');
                        addButton.disabled = true; addButton.innerHTML = 'Select Valid Options';
                    }
                } else {
                    const prices = typeConfigs.map(c => parseFloat(c.price)).filter(p => !isNaN(p));
                    if(prices.length > 0) {
                        priceDisplay.innerHTML = `From Rs. ${Math.min(...prices).toLocaleString('en-IN')}`;
                    } else { priceDisplay.innerHTML = "Select Options"; }
                    stockBadge.className = 'hidden'; deliveryInfo.classList.add('hidden');
                    addButton.disabled = true; addButton.innerHTML = 'Select Options';
                }
            }
            updateOptions();

            // Add to Cart
            addButton.addEventListener('click', () => {
                if (addButton.disabled) return;
                
                // --- Redirect to login if user is not logged in ---
                if (!isLoggedIn) {
                    window.location.href = 'login.php';
                    return;
                }

                const errDiv = document.getElementById('errorMessage');
                errDiv.classList.add('hidden');
                addButton.innerHTML = '<i class="fas fa-circle-notch fa-spin"></i> Processing...';

                const formData = new FormData();
                formData.append('device_id', deviceId); formData.append('device_type', selectedType);
                formData.append('device_name', addButton.dataset.deviceName); formData.append('color', selectedColor);
                formData.append('ram', selectedRam); formData.append('storage', selectedStorage);
                formData.append('add_to_cart', '1');

                fetch('buy_p.php', { method: 'POST', body: formData, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(res => { if(!res.ok) throw new Error('Network error'); return res.json(); })
                .then(data => {
                    addButton.innerHTML = '<i class="fas fa-shopping-bag"></i> Add to Bag';
                    if (data.success) { showModal(data.deviceName, data.color, data.ram, data.storage, data.image_src); } 
                    else { errDiv.textContent = data.message || 'Error adding to cart.'; errDiv.classList.remove('hidden'); }
                })
                .catch(err => {
                    addButton.innerHTML = '<i class="fas fa-shopping-bag"></i> Add to Bag';
                    errDiv.textContent = 'Connection error. Please try again.'; errDiv.classList.remove('hidden');
                });
            });
        });

        // Modal Logic
        function showModal(name, color, ram, storage, img) {
            document.getElementById('popupItemDetails').innerHTML = `
                <strong class="text-gray-900 text-lg">${name}</strong><br>
                <span class="mt-2 inline-block px-3 py-1 bg-gray-100 rounded-full text-sm text-gray-700 font-medium">
                    ${color.charAt(0).toUpperCase() + color.slice(1)} | ${ram} | ${storage}
                </span>`;
            document.getElementById('popupImage').src = img;
            document.getElementById('popupModal').classList.add('active');
            document.body.style.overflow = 'hidden';
        }
        function closePopup() {
            document.getElementById('popupModal').classList.remove('active');
            document.body.style.overflow = '';
        }
    </script>
</body>
</html>
<?php $conn->close(); ?>