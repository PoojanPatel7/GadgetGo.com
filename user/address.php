<?php
// address.php - FINAL WORKING VERSION WITH VISUAL MAP CARDS
session_start();

// =========================================================
// 1. API BACKEND
// =========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    
    // Prevent any HTML/Warning leakage into JSON
    ob_clean();
    header('Content-Type: application/json');

    // DB Connection
    if (file_exists('db.php')) {
        include 'db.php';
    } else {
        // Fallback connection (Update these details if db.php is missing)
        $conn = new mysqli("localhost", "root", "", "gadgetgo");
    }

    if ($conn->connect_error) {
        echo json_encode(['status' => 'error', 'message' => 'DB Connection Failed']);
        exit();
    }

    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['status' => 'error', 'message' => 'Session expired. Please login.']);
        exit();
    }
    
    $user_id = $_SESSION['user_id'];
    $action = $_POST['action'];

    // --- FETCH ADDRESSES ---
    if ($action === 'fetch_all') {
        $stmt = $conn->prepare("SELECT * FROM address WHERE user_id = ? ORDER BY add_id DESC");
        $stmt->bind_param("i", $user_id);
        
        if ($stmt->execute()) {
            $result = $stmt->get_result();
            $data = $result->fetch_all(MYSQLI_ASSOC);
            echo json_encode(['status' => 'success', 'data' => $data]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Query Failed']);
        }
        $stmt->close();
        exit();
    }

    // --- SAVE (ADD / UPDATE) ---
    if ($action === 'save') {
        $id = !empty($_POST['address_id']) ? (int)$_POST['address_id'] : null;
        $add1 = trim($_POST['add1']);
        $add2 = trim($_POST['add2']);
        $area = trim($_POST['area']);
        $pincode = trim($_POST['pincode']);
        $phone = trim($_POST['phone']);
        $lat = !empty($_POST['latitude']) ? (float)$_POST['latitude'] : 0.0;
        $lng = !empty($_POST['longitude']) ? (float)$_POST['longitude'] : 0.0;

        if (empty($add1) || empty($add2) || empty($phone)) {
            echo json_encode(['status' => 'error', 'message' => 'Please fill required fields']);
            exit();
        }

        if ($id) {
            // Update
            $stmt = $conn->prepare("UPDATE address SET add1=?, add2=?, area=?, pincode=?, phone=?, latitude=?, longitude=? WHERE add_id=? AND user_id=?");
            $stmt->bind_param("sssssddii", $add1, $add2, $area, $pincode, $phone, $lat, $lng, $id, $user_id);
            $msg = "Address Updated";
        } else {
            // Insert
            $stmt = $conn->prepare("INSERT INTO address (user_id, add1, add2, area, pincode, phone, latitude, longitude) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("isssisdd", $user_id, $add1, $add2, $area, $pincode, $phone, $lat, $lng);
            $msg = "Address Saved";
        }

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => $msg]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'DB Error: ' . $stmt->error]);
        }
        $stmt->close();
        exit();
    }

    // --- DELETE ---
    if ($action === 'delete') {
        $del_id = (int)$_POST['address_id'];
        $stmt = $conn->prepare("DELETE FROM address WHERE add_id = ? AND user_id = ?");
        $stmt->bind_param("ii", $del_id, $user_id);
        
        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Address Deleted']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Delete Failed']);
        }
        $stmt->close();
        exit();
    }
    exit();
}

// =========================================================
// 2. FRONTEND
// =========================================================
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
include 'header.php'; 

$API_KEY = "AIzaSyCwLbZF2mGLhHynqS11w4WJ9zbLMTi_CME"; 
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Addresses</title>
    
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
    <script src="https://maps.googleapis.com/maps/api/js?key=<?php echo $API_KEY; ?>&libraries=places&callback=initApp" async defer></script>

    <style>
        .pac-container { z-index: 99999 !important; }
        #map-canvas { height: 250px; width: 100%; border-radius: 8px; margin-top: 10px; }
        
        .address-card { transition: transform 0.2s; }
        .address-card:hover { transform: translateY(-3px); box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1); }
        
        .static-map-img {
            width: 100%;
            height: 150px;
            object-fit: cover;
            border-bottom: 1px solid #eee;
        }
    </style>
</head>
<body class="bg-gray-50 font-sans text-gray-800">

<div class="container mx-auto px-4 py-8 max-w-7xl">
    
    <div class="flex flex-col lg:flex-row gap-8">
        
        <div class="w-full lg:w-4/12">
            <div class="bg-white p-5 rounded-xl shadow-lg sticky top-5">
                <div class="flex justify-between items-center mb-2">
                    <h2 class="text-xl font-bold" id="form-title">New Address</h2>
                    <button onclick="resetForm()" id="btn-cancel" class="hidden text-xs text-red-500 font-bold hover:bg-red-50 px-2 py-1 rounded">CANCEL</button>
                </div>

                <div class="relative mb-4">
                    <input id="pac-input" type="text" placeholder="Search Location..." class="w-3/4 absolute top-2 left-1/2 transform -translate-x-1/2 z-10 px-3 py-2 text-sm border shadow rounded focus:outline-none">
                    <div id="map-canvas"></div>
                    <div class="text-[10px] text-center text-gray-400 mt-1">Drag pin to adjust</div>
                </div>

                <form id="addrForm" class="space-y-3">
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="address_id" id="inp_id">
                    <input type="hidden" name="latitude" id="inp_lat">
                    <input type="hidden" name="longitude" id="inp_lng">

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="text-[11px] font-bold text-gray-500 uppercase">City</label>
                            <input type="text" name="area" id="inp_area" class="w-full px-3 py-2 bg-blue-50 border border-blue-100 rounded text-sm font-semibold" readonly placeholder="Auto-filled">
                        </div>
                        <div>
                            <label class="text-[11px] font-bold text-gray-500 uppercase">Pincode</label>
                            <input type="text" name="pincode" id="inp_pincode" class="w-full px-3 py-2 bg-blue-50 border border-blue-100 rounded text-sm font-semibold" readonly placeholder="Auto-filled">
                        </div>
                    </div>

                    <div>
                        <label class="text-[11px] font-bold text-gray-500 uppercase">House / Building <span class="text-red-500">*</span></label>
                        <input type="text" name="add1" id="inp_add1" class="w-full px-3 py-2 border border-gray-300 rounded focus:ring-2 focus:ring-blue-500 outline-none transition" placeholder="Flat No, Building Name" required>
                    </div>

                    <div>
                        <label class="text-[11px] font-bold text-gray-500 uppercase">Street / Locality <span class="text-red-500">*</span></label>
                        <input type="text" name="add2" id="inp_add2" class="w-full px-3 py-2 border border-gray-300 rounded focus:ring-2 focus:ring-blue-500 outline-none transition" placeholder="Near Landmark" required>
                    </div>

                    <div>
                        <label class="text-[11px] font-bold text-gray-500 uppercase">Phone <span class="text-red-500">*</span></label>
                        <input type="tel" name="phone" id="inp_phone" class="w-full px-3 py-2 border border-gray-300 rounded focus:ring-2 focus:ring-blue-500 outline-none transition" placeholder="Mobile Number" required>
                    </div>

                    <button type="submit" id="btn-submit" class="w-full bg-blue-600 text-white font-bold py-3 rounded-lg shadow hover:bg-blue-700 transition">Save Address</button>
                </form>
            </div>
        </div>

        <div class="w-full lg:w-8/12">
            <div class="flex items-center justify-between mb-6">
                <h1 class="text-2xl font-bold text-gray-900">Saved Locations</h1>
                <button onclick="loadAddresses()" class="text-sm text-blue-600 hover:underline"><i class="bi bi-arrow-clockwise"></i> Refresh</button>
            </div>

            <div id="loading" class="hidden text-center py-10"><div class="animate-spin inline-block w-8 h-8 border-4 border-blue-600 border-t-transparent rounded-full"></div></div>

            <div id="address-grid" class="grid grid-cols-1 md:grid-cols-2 gap-6">
                </div>
        </div>

    </div>
</div>

<script>
    let map, marker, geocoder, autocomplete;
    let globalData = [];
    const defaultLoc = { lat: 21.1702, lng: 72.8311 }; // Surat
    const apiKey = "<?php echo $API_KEY; ?>";

    // --- INIT ---
    function initApp() {
        initMap();
        loadAddresses();
    }

    // --- MAP SETUP ---
    function initMap() {
        map = new google.maps.Map(document.getElementById("map-canvas"), {
            center: defaultLoc, zoom: 12, disableDefaultUI: true, zoomControl: true
        });
        geocoder = new google.maps.Geocoder();
        marker = new google.maps.Marker({ map: map, draggable: true, position: defaultLoc });

        // Search Box
        const input = document.getElementById("pac-input");
        autocomplete = new google.maps.places.Autocomplete(input);
        autocomplete.bindTo("bounds", map);

        autocomplete.addListener("place_changed", () => {
            const place = autocomplete.getPlace();
            if (!place.geometry) return;
            if (place.geometry.viewport) map.fitBounds(place.geometry.viewport);
            else { map.setCenter(place.geometry.location); map.setZoom(17); }
            marker.setPosition(place.geometry.location);
            fillForm(place);
        });

        marker.addListener("dragend", () => {
            geocoder.geocode({ location: marker.getPosition() }, (res, status) => {
                if (status === "OK" && res[0]) fillForm(res[0]);
            });
        });
    }

    // --- AUTO FILL LOGIC ---
    function fillForm(place) {
        const lat = place.geometry ? place.geometry.location.lat() : marker.getPosition().lat();
        const lng = place.geometry ? place.geometry.location.lng() : marker.getPosition().lng();
        
        document.getElementById('inp_lat').value = lat;
        document.getElementById('inp_lng').value = lng;

        const comps = place.address_components || [];
        const getComp = (t) => { const c = comps.find(x => t.some(y => x.types.includes(y))); return c ? c.long_name : ''; };

        const pincode = getComp(['postal_code']);
        let city = getComp(['locality']) || getComp(['administrative_area_level_2']);
        
        // Smart Street Logic
        const route = getComp(['route']);
        const subloc = getComp(['sublocality', 'sublocality_level_1']);
        
        document.getElementById('inp_pincode').value = pincode;
        document.getElementById('inp_area').value = city;

        // Only fill street if empty
        if(!document.getElementById('inp_add2').value) {
            document.getElementById('inp_add2').value = [route, subloc].filter(Boolean).join(', ');
        }
    }

    // --- FETCH & RENDER (VISUAL CARDS) ---
    function loadAddresses() {
        const grid = document.getElementById('address-grid');
        const loader = document.getElementById('loading');
        
        grid.innerHTML = '';
        loader.classList.remove('hidden');

        const formData = new FormData();
        formData.append('action', 'fetch_all');

        fetch('address.php', { method: 'POST', body: formData })
        .then(res => res.json())
        .then(res => {
            loader.classList.add('hidden');
            if(res.status === 'success') {
                globalData = res.data;
                
                if(res.data.length === 0) {
                    grid.innerHTML = `<div class="col-span-full text-center py-10 bg-white rounded border border-dashed text-gray-400">No addresses saved yet.</div>`;
                    return;
                }

                // Render Cards
                res.data.forEach(addr => {
                    const lat = parseFloat(addr.latitude) || defaultLoc.lat;
                    const lng = parseFloat(addr.longitude) || defaultLoc.lng;
                    
                    // STATIC MAP URL
                    const mapUrl = `https://maps.googleapis.com/maps/api/staticmap?center=${lat},${lng}&zoom=15&size=600x300&maptype=roadmap&markers=color:red%7C${lat},${lng}&key=${apiKey}`;

                    const card = `
                    <div class="address-card bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden flex flex-col">
                        <div class="h-36 w-full relative bg-gray-100">
                            <img src="${mapUrl}" class="w-full h-full object-cover">
                            <div class="absolute bottom-0 left-0 right-0 bg-gradient-to-t from-black/50 to-transparent p-3">
                                <span class="text-white text-xs font-bold bg-blue-600 px-2 py-1 rounded shadow">${escapeHtml(addr.area)}</span>
                            </div>
                        </div>

                        <div class="p-4 flex-1">
                            <h3 class="font-bold text-gray-800 text-lg leading-tight mb-1">${escapeHtml(addr.add1)}</h3>
                            <p class="text-sm text-gray-500 mb-3">${escapeHtml(addr.add2)} - ${escapeHtml(addr.pincode)}</p>
                            <div class="flex items-center gap-2 text-sm font-medium text-gray-700">
                                <i class="bi bi-telephone-fill text-green-500"></i> ${escapeHtml(addr.phone)}
                            </div>
                        </div>

                        <div class="grid grid-cols-2 divide-x border-t border-gray-100 bg-gray-50">
                            <button onclick="editAddress(${addr.add_id})" class="py-3 text-sm font-semibold text-blue-600 hover:bg-blue-50 transition">
                                <i class="bi bi-pencil-square"></i> Edit
                            </button>
                            <button onclick="deleteAddress(${addr.add_id})" class="py-3 text-sm font-semibold text-red-600 hover:bg-red-50 transition">
                                <i class="bi bi-trash"></i> Delete
                            </button>
                        </div>
                    </div>`;
                    
                    grid.innerHTML += card;
                });
            } else {
                console.error(res.message);
            }
        })
        .catch(err => { console.error(err); loader.classList.add('hidden'); });
    }

    // --- SAVE LOGIC ---
    document.getElementById('addrForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const formData = new FormData(this);
        const btn = document.getElementById('btn-submit');
        
        btn.innerHTML = 'Saving...'; btn.disabled = true;

        fetch('address.php', { method: 'POST', body: formData })
        .then(res => res.json())
        .then(res => {
            btn.innerHTML = 'Save Address'; btn.disabled = false;
            if(res.status === 'success') {
                Swal.fire({ icon: 'success', title: 'Saved', timer: 1500, showConfirmButton: false });
                resetForm();
                loadAddresses();
            } else {
                Swal.fire('Error', res.message, 'error');
            }
        });
    });

    // --- EDIT LOGIC ---
    function editAddress(id) {
        const addr = globalData.find(x => x.add_id == id);
        if(!addr) return;

        window.scrollTo({ top: 0, behavior: 'smooth' });

        document.getElementById('form-title').innerText = "Edit Address";
        document.getElementById('btn-submit').innerText = "Update Address";
        document.getElementById('btn-cancel').classList.remove('hidden');

        document.getElementById('inp_id').value = addr.add_id;
        document.getElementById('inp_add1').value = addr.add1;
        document.getElementById('inp_add2').value = addr.add2;
        document.getElementById('inp_area').value = addr.area;
        document.getElementById('inp_pincode').value = addr.pincode;
        document.getElementById('inp_phone').value = addr.phone;
        
        const lat = parseFloat(addr.latitude);
        const lng = parseFloat(addr.longitude);
        document.getElementById('inp_lat').value = lat;
        document.getElementById('inp_lng').value = lng;
        
        if(lat && lng) {
            const loc = {lat, lng};
            map.setCenter(loc); map.setZoom(17); marker.setPosition(loc);
        }
    }

    // --- DELETE LOGIC ---
    function deleteAddress(id) {
        Swal.fire({
            title: 'Delete Address?',
            text: "This cannot be undone.",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#ef4444',
            confirmButtonText: 'Delete'
        }).then((result) => {
            if (result.isConfirmed) {
                const formData = new FormData();
                formData.append('action', 'delete');
                formData.append('address_id', id);

                fetch('address.php', { method: 'POST', body: formData })
                .then(res => res.json())
                .then(res => {
                    if(res.status === 'success') {
                        if(document.getElementById('inp_id').value == id) resetForm();
                        loadAddresses();
                        Swal.fire('Deleted', '', 'success');
                    }
                });
            }
        });
    }

    function resetForm() {
        document.getElementById('addrForm').reset();
        document.getElementById('inp_id').value = '';
        document.getElementById('pac-input').value = '';
        document.getElementById('form-title').innerText = "New Address";
        document.getElementById('btn-submit').innerText = "Save Address";
        document.getElementById('btn-cancel').classList.add('hidden');
        map.setCenter(defaultLoc); map.setZoom(12); marker.setPosition(defaultLoc);
    }

    function escapeHtml(text) {
        return text ? text.toString().replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;") : '';
    }
</script>

<?php include 'footer.php'; ?>
</body>
</html>