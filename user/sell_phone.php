<?php
// ---------------------------------------------------------
// SERVER-SIDE LOGIC
// ---------------------------------------------------------
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';
require 'PHPMailer/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function getImageMimeType($tmpName) {
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $tmpName);
    finfo_close($finfo);
    return $mime;
}

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}
$user_id = $_SESSION['user_id'];

// Database Connection
require_once 'db.php';
if (!isset($conn)) {
    die("Database connection not found.");
}

// -------------------------
// AJAX HANDLERS
// -------------------------
if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    // Get Colors
    if (isset($_POST['get_colors'])) {
        header('Content-Type: application/json');
        $variant_id = (int)$_POST['variant_id'];
        $sql = "SELECT c.color_id, c.color_name 
                FROM colors c 
                JOIN variant_colors vc ON c.color_id = vc.color_id 
                WHERE vc.variant_id = ?";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("i", $variant_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $colors = $result->fetch_all(MYSQLI_ASSOC);
            echo json_encode(['colors' => $colors]);
            $stmt->close();
        } else {
            echo json_encode(['colors' => []]);
        }
        exit;
    }

    // Calculate Price Estimate
    if (isset($_POST['get_price_estimate'])) {
        header('Content-Type: application/json');
        $variant_id = (int)$_POST['variant_id'];
        $conditions = json_decode($_POST['conditions'] ?? '[]', true);

        $min_p = 10000;
        $max_p = 12000;

        // Try to get base price from Good condition
        $stmt = $conn->prepare("SELECT min_price_adjust, max_price_adjust 
                                FROM phone_prices 
                                WHERE variant_id = ? AND condition_type = 'device_condition' AND condition_value = 'Good'");
        $stmt->bind_param("i", $variant_id);
        $stmt->execute();
        $base = $stmt->get_result()->fetch_assoc();
        if ($base && $base['max_price_adjust'] > 0) {
            $min_p = floatval($base['min_price_adjust']);
            $max_p = floatval($base['max_price_adjust']);
        }
        $stmt->close();

        $multipliers = [
            'device_condition' => ['Fair' => 0.75, 'Poor' => 0.4],
            'screen_condition' => ['Cracked' => 0.6, 'Broken' => 0.3],
            'has_charger_box' => ['No' => 0.9],
            'body_condition' => ['Major Scratches' => 0.8],
            'battery_condition' => ['Poor' => 0.7],
            'camera_condition' => ['Not Working' => 0.6]
        ];

        foreach ($conditions as $type => $val) {
            $stmt = $conn->prepare("SELECT min_price_adjust, max_price_adjust 
                                    FROM phone_prices 
                                    WHERE variant_id = ? AND condition_type = ? AND condition_value = ?");
            $stmt->bind_param("iss", $variant_id, $type, $val);
            $stmt->execute();
            $adj = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($adj && $adj['max_price_adjust'] > 0) {
                $min_p = min($min_p, floatval($adj['min_price_adjust']));
                $max_p = min($max_p, floatval($adj['max_price_adjust']));
            } elseif (isset($multipliers[$type][$val])) {
                $min_p *= $multipliers[$type][$val];
                $max_p *= $multipliers[$type][$val];
            }
        }

        $display_max = round($max_p * 1.05);
        $display_min = round($min_p * 0.95);
        if ($display_max < 500) $display_max = 500;

        echo json_encode(['min' => $display_min, 'max' => $display_max, 'success' => true]);
        exit;
    }

    // Get Addresses
    if (isset($_POST['get_addresses'])) {
        header('Content-Type: application/json');
        $stmt = $conn->prepare("SELECT add_id, add1, area, pincode FROM address WHERE user_id = ? ORDER BY add_id DESC");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        echo json_encode(['addresses' => $stmt->get_result()->fetch_all(MYSQLI_ASSOC)]);
        exit;
    }

    // Final Submit
    if (isset($_POST['submit_final_order'])) {
        header('Content-Type: application/json');
        $vid = (int)$_POST['variant_id'];
        $cid = (int)$_POST['color_id'];
        $aid = (int)$_POST['address_id'];
        $cond = json_decode($_POST['conditions'] ?? '[]', true);
        $reason = $_POST['reason_for_selling'] ?? '';
        $price = (float)$_POST['final_price'];

        $device_cond = $cond['device_condition'] ?? 'Good';
        $screen_cond = $cond['screen_condition'] ?? 'Intact';
        $speaker_cond = $cond['speaker_condition'] ?? 'Working';
        $body_cond = $cond['body_condition'] ?? 'No Scratches';
        $battery_cond = $cond['battery_condition'] ?? 'Good';
        $camera_cond = $cond['camera_condition'] ?? 'Working';
        $button_cond = $cond['button_condition'] ?? 'All Working';
        $hasBox = ($cond['has_charger_box'] ?? 'No') === 'Yes' ? 1 : 0;
        $bat_life = $cond['battery_life'] ?? 'Above 80%';

        $conn->begin_transaction();

        try {
            $sql = "INSERT INTO sell_requests 
                    (user_id, variant_id, color_id, device_condition, screen_condition, speaker_condition,
                     body_condition, battery_condition, camera_condition, button_condition,
                     has_charger_box, battery_life, reason_for_selling, best_price, address_id)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("iiisssssssissdi", $user_id, $vid, $cid, $device_cond, $screen_cond, $speaker_cond,
                              $body_cond, $battery_cond, $camera_cond, $button_cond, $hasBox, $bat_life, $reason, $price, $aid);
            $stmt->execute();
            $reqId = $stmt->insert_id;
            $stmt->close();

            // Save Images
            $imgSql = "INSERT INTO sell_request_images (request_id, image_type, image_name, image_data) VALUES (?,?,?,?)";
            $imgStmt = $conn->prepare($imgSql);

            if (isset($_FILES['front_image']) && $_FILES['front_image']['error'] === UPLOAD_ERR_OK) {
                $data = file_get_contents($_FILES['front_image']['tmp_name']);
                $name = $_FILES['front_image']['name'];
                $imgStmt->bind_param("isss", $reqId, $type='front', $name, $data);
                $imgStmt->execute();
            }
            if (isset($_FILES['back_image']) && $_FILES['back_image']['error'] === UPLOAD_ERR_OK) {
                $data = file_get_contents($_FILES['back_image']['tmp_name']);
                $name = $_FILES['back_image']['name'];
                $imgStmt->bind_param("isss", $reqId, $type='back', $name, $data);
                $imgStmt->execute();
            }
            $imgStmt->close();

            // Get device name for success screen
            $d = $conn->query("SELECT b.brand_name, s.series_name, m.model_name, mv.ram, mv.rom, c.color_name 
                               FROM model_variants mv 
                               JOIN models m ON mv.model_id = m.model_id 
                               JOIN series s ON m.series_id = s.series_id 
                               JOIN brands b ON s.brand_id = b.brand_id 
                               JOIN colors c ON c.color_id = $cid 
                               WHERE mv.variant_id = $vid")->fetch_assoc();
            $fullDevice = $d['brand_name'] . ' ' . $d['series_name'] . ' ' . $d['model_name'] . ' (' . $d['ram'] . 'GB/' . $d['rom'] . 'GB)';

            $conn->commit();

            echo json_encode([
                'success' => true,
                'request_id' => $reqId,
                'full_device_name' => $fullDevice
            ]);
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }
}

// Load initial data
$brands = $conn->query("SELECT brand_id, brand_name FROM brands ORDER BY brand_name")->fetch_all(MYSQLI_ASSOC);
$series = $conn->query("SELECT series_id, brand_id, series_name FROM series")->fetch_all(MYSQLI_ASSOC);
$models = $conn->query("SELECT model_id, series_id, model_name FROM models")->fetch_all(MYSQLI_ASSOC);
$variants = $conn->query("SELECT variant_id, model_id, ram, rom FROM model_variants")->fetch_all(MYSQLI_ASSOC);

$stmt = $conn->prepare("SELECT add_id, add1, area, pincode FROM address WHERE user_id = ? ORDER BY add_id DESC");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$addresses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$brand_images = [
    'Apple' => 'https://s3ng.cashify.in/cashify/brand/img/xhdpi/2e7cdc22-5a5f.jpg?w=200',
    'Samsung' => 'https://s3ng.cashify.in/cashify/brand/img/xhdpi/406a512d-e8dd.jpg?w=200',
    'OnePlus' => 'https://s3ng.cashify.in/cashify/brand/img/xhdpi/dfb6c340-010f.jpg?w=200',
    'Xiaomi' => 'https://s3ng.cashify.in/cashify/brand/img/xhdpi/cb96df6e-080f.jpg?w=200',
    'Realme' => 'https://s3ng.cashify.in/cashify/brand/img/xhdpi/0124cc45-3a6c.jpg?w=200',
    'Oppo' => 'https://s3ng.cashify.in/cashify/brand/img/xhdpi/ac5c9a7b-76b5.jpg?w=200',
    'Vivo' => 'https://s3ng.cashify.in/cashify/brand/img/xhdpi/20922c34-8afc.jpg?w=200',
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sell Your Phone | GadgetGo</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Inter', sans-serif; background: #f8fafc; }
        .card { @apply p-6 rounded-2xl border border-gray-200 bg-white cursor-pointer transition hover:shadow-lg hover:border-blue-400; }
        .card.selected { @apply border-blue-600 bg-blue-50 shadow-xl; }
        .check { @apply absolute top-4 right-4 text-blue-600 opacity-0 transition; }
        .card.selected .check { @apply opacity-100; }
        #progress { @apply transition-all duration-500 ease-out; }
    </style>
</head>
<body class="min-h-screen">

<?php include 'profile_header.php'; ?>

<main class="container mx-auto px-4 py-8 max-w-6xl">

    <!-- Intro -->
    <div id="intro" class="text-center py-16">
        <h1 class="text-5xl font-bold mb-6">Sell Your Old Phone in Minutes</h1>
        <p class="text-xl text-gray-600 mb-12">Get the best price • Free pickup • Instant payment</p>
        <button onclick="startWizard()" class="bg-blue-600 hover:bg-blue-700 text-white text-xl font-bold px-12 py-5 rounded-full shadow-2xl">
            Start Selling →
        </button>
    </div>

    <!-- Wizard -->
    <div id="wizard" class="hidden">
        <div class="mb-8">
            <div class="bg-gray-200 h-3 rounded-full overflow-hidden">
                <div id="progress" class="bg-blue-600 h-full w-0 rounded-full"></div>
            </div>
        </div>

        <div class="bg-white rounded-3xl shadow-2xl p-8">

            <!-- Step 1: Brand -->
            <div id="step1" class="step">
                <h2 class="text-3xl font-bold text-center mb-10">Select Brand</h2>
                <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-6">
                    <?php foreach($brands as $b): 
                        $img = $brand_images[$b['brand_name']] ?? 'https://via.placeholder.com/150?text=' . $b['brand_name'];
                    ?>
                    <div onclick="selectBrand(<?= $b['brand_id'] ?>, '<?= addslashes($b['brand_name']) ?>', '<?= $img ?>')" class="card relative text-center">
                        <div class="check"><i class="fas fa-check-circle text-3xl"></i></div>
                        <img src="<?= $img ?>" class="w-32 h-32 mx-auto object-contain mb-4">
                        <p class="font-bold text-lg"><?= $b['brand_name'] ?></p>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Step 2: Series -->
            <div id="step2" class="step hidden">
                <button onclick="back()" class="mb-6 text-blue-600 font-bold"><i class="fas fa-arrow-left"></i> Back</button>
                <h2 class="text-3xl font-bold mb-8" id="seriesTitle">Select Series</h2>
                <div id="seriesGrid" class="grid grid-cols-3 md:grid-cols-5 gap-6"></div>
            </div>

            <!-- Step 3: Model -->
            <div id="step3" class="step hidden">
                <button onclick="back()" class="mb-6 text-blue-600 font-bold"><i class="fas fa-arrow-left"></i> Back</button>
                <h2 class="text-3xl font-bold mb-8" id="modelTitle">Select Model</h2>
                <div id="modelGrid" class="grid grid-cols-3 md:grid-cols-5 gap-6"></div>
            </div>

            <!-- Step 4: Variant -->
            <div id="step4" class="step hidden">
                <button onclick="back()" class="mb-6 text-blue-600 font-bold"><i class="fas fa-arrow-left"></i> Back</button>
                <h2 class="text-3xl font-bold mb-8" id="variantTitle">Select Variant</h2>
                <div id="variantGrid" class="grid grid-cols-3 md:grid-cols-5 gap-6"></div>
            </div>

            <!-- Step 5: Color -->
            <div id="step5" class="step hidden">
                <button onclick="back()" class="mb-6 text-blue-600 font-bold"><i class="fas fa-arrow-left"></i> Back</button>
                <h2 class="text-3xl font-bold mb-8" id="colorTitle">Select Color</h2>
                <div id="colorGrid" class="grid grid-cols-4 md:grid-cols-6 gap-6"></div>
            </div>

            <!-- Step 6: Conditions -->
            <div id="step6" class="step hidden">
                <button onclick="back()" class="mb-6 text-blue-600 font-bold"><i class="fas fa-arrow-left"></i> Back</button>
                <h2 class="text-3xl font-bold mb-8">Device Condition</h2>
                <div id="conditionGrid"></div>
            </div>

            <!-- Step 7: Final -->
            <div id="step7" class="step hidden">
                <button onclick="back()" class="mb-6 text-blue-600 font-bold"><i class="fas fa-arrow-left"></i> Back</button>
                <h2 class="text-3xl font-bold mb-8">Final Details</h2>
                <div class="grid md:grid-cols-2 gap-10">
                    <div>
                        <label class="block font-bold mb-2">Reason for selling</label>
                        <textarea id="reason" class="w-full border rounded-xl p-4 h-32"></textarea>

                        <label class="block font-bold mt-6 mb-2">Pickup Address</label>
                        <select id="address" class="w-full border rounded-xl p-4">
                            <option value="">Select address</option>
                            <?php foreach($addresses as $a): ?>
                            <option value="<?= $a['add_id'] ?>"><?= htmlspecialchars($a['add1'].', '.$a['area'].', '.$a['pincode']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold mb-4">Upload Photos</label>
                        <div class="grid grid-cols-2 gap-6">
                            <div class="border-2 border-dashed rounded-xl p-8 text-center">
                                <input type="file" name="front_image" onchange="preview(this,'frontPrev')" class="hidden">
                                <i class="fas fa-camera text-5xl text-gray-400 mb-4"></i>
                                <p>Front</p>
                                <img id="frontPrev" class="mt-4 max-h-64 mx-auto hidden">
                            </div>
                            <div class="border-2 border-dashed rounded-xl p-8 text-center">
                                <input type="file" name="back_image" onchange="preview(this,'backPrev')" class="hidden">
                                <i class="fas fa-camera text-5xl text-gray-400 mb-4"></i>
                                <p>Back</p>
                                <img id="backPrev" class="mt-4 max-h-64 mx-auto hidden">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="text-center mt-12">
                    <button onclick="getQuote()" class="bg-blue-600 text-white px-16 py-5 rounded-full text-2xl font-bold shadow-2xl">
                        Get Quote →
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Success -->
    <div id="success" class="hidden text-center py-20">
        <i class="fas fa-check-circle text-9xl text-green-500 mb-8"></i>
        <h2 class="text-5xl font-bold mb-4">Request Submitted!</h2>
        <p class="text-2xl mb-2">Request ID: <span id="reqId" class="font-bold">#00000</span></p>
        <p class="text-xl text-gray-600 mb-8">Estimated Value: Up to ₹<span id="estPrice" class="font-bold">0</span></p>
        <p class="text-lg text-gray-600">Our team will contact you soon for pickup.</p>
        <button onclick="location.reload()" class="mt-10 bg-blue-600 text-white px-10 py-5 rounded-full text-xl font-bold">
            Sell Another Device
        </button>
    </div>
</main>

<script>
    const seriesData = <?= json_encode($series) ?>;
    const modelData = <?= json_encode($models) ?>;
    const variantData = <?= json_encode($variants) ?>;

    let step = 1;
    let selected = {
        brand: null, brandName: '', brandImg: '',
        series: null, seriesName: '',
        model: null, modelName: '',
        variant: null, variantName: '',
        color: null, colorName: '',
        conditions: {}
    };

    function startWizard() {
        document.getElementById('intro').classList.add('hidden');
        document.getElementById('wizard').classList.remove('hidden');
        showStep(1);
    }

    function showStep(n) {
        document.querySelectorAll('.step').forEach(s => s.classList.add('hidden'));
        document.getElementById('step' + n).classList.remove('hidden');
        step = n;
        document.getElementById('progress').style.width = (n / 7 * 100) + '%';
    }

    function back() {
        if (step > 1) showStep(step - 1);
    }

    function selectBrand(id, name, img) {
        selected.brand = id;
        selected.brandName = name;
        selected.brandImg = img;

        const grid = document.getElementById('seriesGrid');
        grid.innerHTML = '';
        const filtered = seriesData.filter(s => s.brand_id == id);
        filtered.forEach(s => {
            grid.innerHTML += `<div onclick="selectSeries(${s.series_id}, '${s.series_name}')" class="card relative text-center">
                <div class="check"><i class="fas fa-check-circle text-3xl"></i></div>
                <p class="font-bold text-xl py-12">${s.series_name}</p>
            </div>`;
        });
        document.getElementById('seriesTitle').innerText = 'Select Series - ' + name;
        showStep(2);
    }

    function selectSeries(id, name) {
        selected.series = id;
        selected.seriesName = name;

        const grid = document.getElementById('modelGrid');
        grid.innerHTML = '';
        modelData.filter(m => m.series_id == id).forEach(m => {
            grid.innerHTML += `<div onclick="selectModel(${m.model_id}, '${m.model_name}')" class="card relative text-center">
                <div class="check"><i class="fas fa-check-circle text-3xl"></i></div>
                <p class="font-bold text-xl py-12">${m.model_name}</p>
            </div>`;
        });
        document.getElementById('modelTitle').innerText = 'Select Model - ' + name;
        showStep(3);
    }

    function selectModel(id, name) {
        selected.model = id;
        selected.modelName = name;

        const grid = document.getElementById('variantGrid');
        grid.innerHTML = '';
        variantData.filter(v => v.model_id == id).forEach(v => {
            grid.innerHTML += `<div onclick="selectVariant(${v.variant_id}, '${v.ram}/${v.rom}')" class="card relative text-center">
                <div class="check"><i class="fas fa-check-circle text-3xl"></i></div>
                <p class="font-bold text-2xl">${v.ram}GB RAM</p>
                <p class="text-gray-600">${v.rom}GB Storage</p>
            </div>`;
        });
        document.getElementById('variantTitle').innerText = 'Select Variant - ' + name;
        showStep(4);
    }

    function selectVariant(id, name) {
        selected.variant = id;
        selected.variantName = name;

        const grid = document.getElementById('colorGrid');
        grid.innerHTML = '<p class="text-center col-span-full py-12">Loading colors...</p>';

        fetch('', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'get_colors=1&variant_id=' + id
        })
        .then(r => r.json())
        .then(data => {
            grid.innerHTML = '';
            data.colors.forEach(c => {
                grid.innerHTML += `<div onclick="selectColor(${c.color_id}, '${c.color_name}')" class="card relative text-center">
                    <div class="check"><i class="fas fa-check-circle text-3xl"></i></div>
                    <div class="w-20 h-20 mx-auto rounded-full border-4 border-gray-300 mb-4" style="background:${c.color_name.toLowerCase()}"></div>
                    <p class="font-bold">${c.color_name}</p>
                </div>`;
            });
        });

        document.getElementById('colorTitle').innerText = 'Select Color - ' + name;
        showStep(5);
    }

    function selectColor(id, name) {
        selected.color = id;
        selected.colorName = name;

        const grid = document.getElementById('conditionGrid');
        grid.innerHTML = '';
        const questions = [
            {key: 'device_condition', title: 'Overall Device Condition', opts: ['Good', 'Fair', 'Poor']},
            {key: 'screen_condition', title: 'Screen Condition', opts: ['Intact', 'Cracked', 'Broken']},
            {key: 'body_condition', title: 'Body Condition', opts: ['No Scratches', 'Minor Scratches', 'Major Scratches']},
            {key: 'battery_life', title: 'Battery Health', opts: ['Above 80%', '50-80%', 'Below 50%']},
            {key: 'has_charger_box', title: 'Original Box & Charger?', opts: ['Yes', 'No']}
        ];

        questions.forEach(q => {
            grid.innerHTML += `<div class="mb-10">
                <h3 class="text-xl font-bold mb-6">${q.title}</h3>
                <div class="grid grid-cols-2 md:grid-cols-3 gap-6">
                    ${q.opts.map(opt => `<div onclick="setCondition('${q.key}', '${opt}', this)" class="card text-center">
                        <p class="font-bold text-lg py-8">${opt}</p>
                    </div>`).join('')}
                </div>
            </div>`;
        });

        grid.innerHTML += `<div class="text-center mt-12">
            <button onclick="showStep(7)" class="bg-blue-600 text-white px-16 py-5 rounded-full text-xl font-bold">
                Continue →
            </button>
        </div>`;

        showStep(6);
    }

    function setCondition(key, val, el) {
        selected.conditions[key] = val;
        el.parentElement.querySelectorAll('.card').forEach(c => c.classList.remove('selected'));
        el.classList.add('selected');
    }

    function preview(input, id) {
        if (input.files[0]) {
            const reader = new FileReader();
            reader.onload = e => document.getElementById(id).src = e.target.result;
            reader.onloadend = () => document.getElementById(id).classList.remove('hidden');
            reader.readAsDataURL(input.files[0]);
        }
    }

    function getQuote() {
        if (!document.getElementById('address').value) return alert('Select address');
        if (!document.getElementById('frontPrev').src || !document.getElementById('backPrev').src) return alert('Upload both photos');

        const fd = new FormData();
        fd.append('get_price_estimate', 1);
        fd.append('variant_id', selected.variant);
        fd.append('conditions', JSON.stringify(selected.conditions));

        fetch('', {method: 'POST', body: fd})
        .then(r => r.json())
        .then(data => {
            if (data.success && confirm(`You can get up to ₹${data.max.toLocaleString()}\n\nSubmit request?`)) {
                submitRequest(data.max);
            }
        });
    }

    function submitRequest(price) {
        const fd = new FormData();
        fd.append('submit_final_order', 1);
        fd.append('variant_id', selected.variant);
        fd.append('color_id', selected.color);
        fd.append('address_id', document.getElementById('address').value);
        fd.append('reason_for_selling', document.getElementById('reason').value);
        fd.append('final_price', price);
        fd.append('conditions', JSON.stringify(selected.conditions));
        fd.append('front_image', document.querySelector('input[name=front_image]').files[0]);
        fd.append('back_image', document.querySelector('input[name=back_image]').files[0]);

        fetch('', {method: 'POST', body: fd})
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                document.getElementById('reqId').innerText = '#' + data.request_id;
                document.getElementById('estPrice').innerText = price.toLocaleString();
                document.getElementById('wizard').classList.add('hidden');
                document.getElementById('success').classList.remove('hidden');
            } else {
                alert('Error: ' + data.error);
            }
        });
    }
</script>

</body>
</html>