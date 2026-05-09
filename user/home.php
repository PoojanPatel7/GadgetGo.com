<?php
// --- INTERNAL API HANDLER (MUST BE AT VERY TOP) ---
if (isset($_GET['action']) && $_GET['action'] === 'get_models' && isset($_GET['brand'])) {
    ob_start(); 
    include 'header.php'; 
    ob_end_clean(); 
    
    if (!isset($conn)) {
        $conn = new mysqli("localhost", "root", "", "gadgetgo_db"); 
        if ($conn->connect_error) {
            echo json_encode(['error' => 'Database connection failed']);
            exit;
        }
    }

    $brand = $_GET['brand'];
    $sql = "SELECT d.device_id, d.model_name, 
            (SELECT image_data FROM images WHERE device_id = d.device_id LIMIT 1) as image_data 
            FROM device d 
            WHERE d.brand = ? 
            ORDER BY d.model_name";
            
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $brand);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $models = [];
    while ($row = $result->fetch_assoc()) {
        if($row['image_data']) {
            $row['image_base64'] = base64_encode($row['image_data']);
            unset($row['image_data']); 
        } else {
            $row['image_base64'] = null;
        }
        $models[] = $row;
    }
    
    header('Content-Type: application/json');
    echo json_encode($models);
    exit; 
}

// --- NORMAL PAGE LOAD ---
include 'header.php';

// Process login
$error_message = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['login_form'])) {
    $username = $_POST['username'];
    $password = $_POST['password'];

    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }

    $stmt = $conn->prepare("SELECT user_id, password FROM user WHERE u_name = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $stmt->store_result();
    $stmt->bind_result($user_id, $hashed_password);

    if ($stmt->fetch()) {
        if (password_verify($password, $hashed_password)) {
            $_SESSION['user_id'] = $user_id;
            echo "<script>window.location.href='home.php';</script>";
            exit();
        } else {
            $error_message = "Invalid username or password.";
        }
    } else {
        $error_message = "User not found.";
    }
    $stmt->close();
}

// Fetch Devices
$sql = "
    SELECT DISTINCT d.device_id, d.model_name, d.brand, i.image_name, i.image_data
    FROM device d
    INNER JOIN images i ON d.device_id = i.device_id
    LEFT JOIN device_info di ON d.device_id = di.device_id
    WHERE i.image_data IS NOT NULL AND i.image_data != ''
    GROUP BY d.device_id 
    LIMIT 25
";
$result = $conn->query($sql);
$devices = [];
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $devices[$row['device_id']] = $row;
    }
    $devices = array_values($devices);
}
if (!empty($devices)) {
    shuffle($devices);
}

// Fetch Brands
$brand_query = "SELECT DISTINCT brand FROM device ORDER BY brand";
$brand_result = $conn->query($brand_query);
$brands = [];
while ($row = $brand_result->fetch_assoc()) {
    $brands[] = $row['brand'];
}
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GadgetGo | Premium Smartphone Marketplace</title>
    
    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    
    <!-- Three.js & GSAP -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/three@0.128.0/examples/js/loaders/GLTFLoader.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.2/gsap.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.2/ScrollTrigger.min.js"></script>

    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                    },
                    colors: {
                        primary: {
                            50: '#eff1ff',
                            100: '#e2e6ff',
                            200: '#c8d0ff',
                            300: '#a3b0ff',
                            400: '#7687ff',
                            500: '#3949fd',
                            600: '#2632f3',
                            700: '#1d23d8',
                            800: '#1b1eb0',
                            900: '#1b1e8b',
                            950: '#101152',
                        },
                        dark: '#09090b',
                        darker: '#030305',
                    },
                    animation: {
                        'spin-slow': 'spin 15s linear infinite',
                        'pulse-slow': 'pulse 4s cubic-bezier(0.4, 0, 0.6, 1) infinite',
                        'float-fast': 'float 3s ease-in-out infinite',
                        'glow-pulse': 'glow 3s ease-in-out infinite alternate',
                        'progress': 'progress 2s ease-out forwards',
                    },
                    keyframes: {
                        glow: {
                            '0%': { boxShadow: '0 0 10px rgba(57, 73, 253, 0.2)' },
                            '100%': { boxShadow: '0 0 30px rgba(57, 73, 253, 0.6)' }
                        },
                        progress: {
                            '0%': { width: '0%' },
                            '100%': { width: '85%' }
                        }
                    }
                }
            }
        }
    </script>

    <style>
        body {
            background-color: #ffffff;
            color: #1a1a1a;
            font-family: 'Inter', sans-serif;
            overflow-x: hidden;
        }

        #canvas-container {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100vh;
            z-index: 0; 
            pointer-events: none;
        }

        /* Ambient Grid Background */
        .bg-grid-pattern {
            background-size: 50px 50px;
            background-image: 
                linear-gradient(to right, rgba(0, 0, 0, 0.03) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(0, 0, 0, 0.03) 1px, transparent 1px);
            mask-image: linear-gradient(to bottom, transparent, black 10%, black 90%, transparent);
            -webkit-mask-image: linear-gradient(to bottom, transparent, black 10%, black 90%, transparent);
        }

        #model-interaction-zone {
            position: absolute;
            z-index: 20;
            cursor: grab;
            touch-action: pan-y; 
        }
        #model-interaction-zone:active { cursor: grabbing; }

        /* UI Enhancements */
        .glass-card {
            background: rgba(255, 255, 255, 0.7);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.5);
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.05);
            transition: all 0.4s ease;
        }
        
        .btn-glow {
            box-shadow: 0 0 20px rgba(57, 73, 253, 0.4);
            transition: all 0.3s ease;
        }
        .btn-glow:hover {
            box-shadow: 0 0 35px rgba(57, 73, 253, 0.7);
        }

        /* Upgraded Cards */
        .white-card {
            background: #ffffff;
            border-radius: 24px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.04);
            transition: all 0.5s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            border: 1px solid #f3f4f6;
        }
        .white-card:hover {
            transform: translateY(-10px) scale(1.02);
            box-shadow: 0 30px 60px rgba(57, 73, 253, 0.12);
            border-color: theme('colors.primary.300');
        }

        /* Background Removal for Database Images */
        .db-image-transparent {
            mix-blend-mode: multiply;
            filter: contrast(1.05) brightness(0.98);
        }

        .hero-text-shadow { text-shadow: 0 10px 40px rgba(0,0,0,0.1); }
        .primary-glow { text-shadow: 0 0 30px rgba(57, 73, 253, 0.3); }

        /* Sliders & Scrollbars */
        .snap-x-mandatory { scroll-snap-type: x mandatory; }
        .snap-center { scroll-snap-align: center; }
        .hide-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
        .hide-scrollbar::-webkit-scrollbar { display: none; }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #f3f4f6; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #d1d5db; border-radius: 10px; }

        /* Keyframes */
        @keyframes float {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-12px); }
        }
        .animate-float { animation: float 4s ease-in-out infinite; }
        
        @keyframes kenBurns {
            0% { transform: scale(1); }
            100% { transform: scale(1.15); }
        }
        .animate-ken-burns { animation: kenBurns 25s ease-in-out infinite alternate; }

        @keyframes scrollText {
            0% { transform: translateX(0); }
            100% { transform: translateX(-50%); }
        }
        .marquee-container { overflow: hidden; white-space: nowrap; position: relative; }
        .marquee-content { display: inline-flex; animation: scrollText 30s linear infinite; }
        .marquee-content:hover { animation-play-state: paused; }

        /* FAB */
        .fab-container { position: fixed; bottom: 30px; right: 30px; z-index: 99; display: flex; flex-direction: column; gap: 15px; }
        .fab-btn {
            width: 55px; height: 55px; border-radius: 50%; display: flex; align-items: center; justify-content: center;
            color: white; box-shadow: 0 10px 25px rgba(0,0,0,0.2); transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            opacity: 0; transform: scale(0);
        }
        .fab-btn.visible { opacity: 1; transform: scale(1); }
        .fab-btn:hover { transform: scale(1.15) translateY(-5px); }
        
        /* Category Image Zoom */
        .cat-img-zoom { transition: transform 0.8s cubic-bezier(0.25, 0.46, 0.45, 0.94); }
        .group:hover .cat-img-zoom { transform: scale(1.08); }

        /* Custom Styles for Premium Light UI Updates */
        .premium-light-card {
            background: linear-gradient(145deg, #ffffff, #f8faff);
            border: 1px solid #eef2ff;
            box-shadow: 0 15px 35px rgba(57, 73, 253, 0.05);
            transition: all 0.4s ease;
        }
        .premium-light-card:hover {
            box-shadow: 0 25px 50px rgba(57, 73, 253, 0.15);
            border-color: #dbeafe;
            transform: translateY(-8px);
        }
        
        .glass-timer-box {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.8);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
        }
    </style>
</head>
<body class="antialiased bg-white text-gray-900">

    <!-- Top Announcement Promo Banner -->
    <div class="bg-primary-600 text-white text-center py-2.5 px-4 text-xs md:text-sm font-medium tracking-wide relative z-50 flex justify-center items-center gap-3 shadow-md">
        <span class="animate-pulse">🔥</span> 
        <span class="truncate"><strong>Flash Sale Alert:</strong> Get up to 30% off on Certified Refurbished Flagships.</span>
        <a href="#flash-sale" class="underline font-bold hover:text-primary-200 transition-colors whitespace-nowrap">Shop Now</a>
    </div>

    <!-- Floating Action Buttons -->
    <div class="fab-container">
        <a href="#" class="fab-btn bg-green-500 visible" title="Chat with us" style="opacity: 1; transform: scale(1);">
            <i class="fab fa-whatsapp text-3xl"></i>
        </a>
        <button id="backToTopBtn" class="fab-btn bg-gray-900" title="Back to top">
            <i class="fas fa-arrow-up text-xl"></i>
        </button>
    </div>

    <!-- 3D CANVAS (Fixed Background) -->
    <div id="canvas-container"></div>

    <!-- MAIN PAGE CONTENT -->
    <div class="relative z-10">
        
        <div class="h-16 md:h-20"></div> <!-- Navbar Spacer -->

        <!-- MASTER CONTAINER FOR 3D SCROLL ANIMATION -->
        <div id="iphone-showcase-container" class="relative">
            
            <!-- Absolute background pattern for hero -->
            <div class="absolute inset-0 bg-grid-pattern pointer-events-none z-0"></div>

            <!-- HERO SECTION -->
            <section class="min-h-[90vh] md:min-h-screen flex items-center relative overflow-hidden bg-transparent z-10">
                <!-- Glowing Ambient Orbs -->
                <div class="absolute top-1/4 left-1/4 w-[300px] md:w-[500px] h-[300px] md:h-[500px] bg-primary-200/40 rounded-full blur-[100px] pointer-events-none animate-pulse-slow"></div>

                <!-- Interaction Zone for 3D Model -->
                <div id="model-interaction-zone" class="absolute w-full md:w-1/2 h-[50vh] md:h-full top-[10%] md:top-0 md:right-0 z-30" title="Drag to rotate"></div>

                <div class="w-full max-w-7xl mx-auto px-6 md:px-12 lg:px-24 z-20 relative grid md:grid-cols-2 gap-8 md:gap-12 items-center h-full pt-48 md:pt-0 pointer-events-none">
                    
                    <!-- Text Content -->
                    <div class="text-center md:text-left order-2 md:order-1 gs-reveal pointer-events-auto">
                        <div class="inline-flex items-center gap-2 px-4 py-1.5 md:px-5 md:py-2 mb-4 md:mb-6 rounded-full border border-primary-500/30 bg-white/60 backdrop-blur-md text-primary-600 text-xs md:text-sm font-bold tracking-widest shadow-lg uppercase">
                            <span class="w-2 h-2 rounded-full bg-primary-500 animate-ping"></span> Coming Fall 2026
                        </div>

                        <h1 class="text-6xl sm:text-7xl md:text-[7rem] lg:text-[8rem] font-black tracking-tighter mb-1 md:mb-2 leading-none text-gray-900 hero-text-shadow">
                            iPHONE 17
                        </h1>
                        <h1 class="text-5xl sm:text-6xl md:text-8xl lg:text-9xl font-black tracking-tighter mb-6 md:mb-8 leading-none text-transparent bg-clip-text bg-gradient-to-r from-primary-500 via-primary-400 to-indigo-600 hero-text-shadow primary-glow">
                            PRO MAX
                        </h1>

                        <p class="text-gray-600 text-base md:text-lg lg:text-xl font-medium max-w-md mx-auto md:mx-0 leading-relaxed mb-8 md:mb-10">
                            The pinnacle of engineering. 
                            <span class="text-primary-600 font-bold">Grade 5 Titanium</span> meets the revolutionary 
                            <span class="text-primary-600 font-bold">A19 Pro</span> chip for unprecedented power.
                        </p>

                        <div class="flex flex-col sm:flex-row gap-4 justify-center md:justify-start">
                            <a href="#features-start" class="px-8 py-3.5 md:py-4 bg-primary-600 text-white font-bold rounded-full hover:bg-primary-700 transition-all shadow-xl hover:shadow-primary-500/50 transform hover:-translate-y-1 pointer-events-auto btn-glow flex items-center justify-center gap-2 text-sm md:text-base">
                                Explore Specs <i class="fas fa-chevron-down text-sm"></i>
                            </a>
                            <a href="buy_p.php?search=iPhone" class="px-8 py-3.5 md:py-4 bg-white/80 backdrop-blur-sm text-gray-900 font-bold rounded-full hover:bg-white transition-all shadow-md transform hover:-translate-y-1 pointer-events-auto border border-gray-200 flex items-center justify-center gap-2 text-sm md:text-base">
                                Shop Apple <i class="fab fa-apple text-lg"></i>
                            </a>
                        </div>
                    </div>

                    <!-- Spacer for 3D Model -->
                    <div class="order-1 md:order-2 h-[250px] sm:h-[300px] md:h-auto w-full"></div>
                </div>
            </section>

            <!-- SCROLL FEATURES SECTION -->
            <div id="features-start"></div> 
            
            <!-- Feature 1: A19 Chip -->
            <section id="feature-1" class="feature-section min-h-[80vh] md:min-h-screen flex items-center px-6 md:px-12 lg:px-24 bg-transparent relative pointer-events-none">
                <div class="w-full grid md:grid-cols-2">
                    <div class="col-span-1 pointer-events-auto text-center md:text-left">
                        <div class="gs-reveal glass-card p-8 md:p-10 rounded-[2rem] relative overflow-hidden group">
                            <div class="absolute -right-10 -top-10 md:-right-20 md:-top-20 w-48 md:w-64 h-48 md:h-64 bg-primary-100 rounded-full blur-3xl opacity-50 group-hover:scale-150 transition-transform duration-700"></div>
                            <span class="text-primary-600 font-bold tracking-widest uppercase mb-3 md:mb-4 flex items-center justify-center md:justify-start gap-2 relative z-10 text-sm md:text-base"><i class="fas fa-microchip text-lg md:text-xl"></i> Silicon Architecture</span>
                            <h2 class="text-4xl sm:text-5xl md:text-7xl font-black text-gray-900 mb-4 md:mb-6 relative z-10 leading-tight md:leading-none">A19 Pro <br>Chipset</h2>
                            <div class="w-16 md:w-24 h-1.5 bg-gradient-to-r from-primary-500 to-primary-300 mb-6 md:mb-8 mx-auto md:mx-0 relative z-10 rounded-full"></div>
                            <p class="text-base md:text-xl text-gray-600 leading-relaxed relative z-10">
                                The industry's first 2nm processor. Unmatched efficiency with a massive 20% boost in GPU performance enabling true console-quality ray tracing.
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Feature 2: Camera -->
            <section id="feature-2" class="feature-section min-h-[80vh] md:min-h-screen flex items-center px-6 md:px-12 lg:px-24 bg-transparent relative pointer-events-none">
                <div class="w-full grid md:grid-cols-2">
                    <div class="col-span-1 pointer-events-auto text-center md:text-left">
                        <div class="gs-reveal glass-card p-8 md:p-10 rounded-[2rem] relative overflow-hidden group">
                            <div class="absolute -right-10 -top-10 md:-right-20 md:-top-20 w-48 md:w-64 h-48 md:h-64 bg-blue-100 rounded-full blur-3xl opacity-50 group-hover:scale-150 transition-transform duration-700"></div>
                            <span class="text-primary-600 font-bold tracking-widest uppercase mb-3 md:mb-4 flex items-center justify-center md:justify-start gap-2 relative z-10 text-sm md:text-base"><i class="fas fa-camera-retro text-lg md:text-xl"></i> Advanced Optics</span>
                            <h2 class="text-4xl sm:text-5xl md:text-7xl font-black text-gray-900 mb-4 md:mb-6 relative z-10 leading-tight md:leading-none">48MP <br>Tetraprism</h2>
                            <div class="w-16 md:w-24 h-1.5 bg-gradient-to-r from-primary-500 to-primary-300 mb-6 md:mb-8 mx-auto md:mx-0 relative z-10 rounded-full"></div>
                            <p class="text-base md:text-xl text-gray-600 leading-relaxed relative z-10">
                                A complete paradigm shift in mobile photography. Featuring three massive 48MP sensors and an unprecedented 10x Optical Zoom via folded tetraprism technology.
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Feature 3: Cooling / Vapor Chamber -->
            <section id="feature-3" class="feature-section min-h-[80vh] md:min-h-screen flex items-center px-6 md:px-12 lg:px-24 bg-transparent relative pointer-events-none">
                <div class="w-full grid md:grid-cols-2">
                    <div class="col-span-1 pointer-events-auto text-center md:text-left">
                        <div class="gs-reveal glass-card p-8 md:p-10 rounded-[2rem] relative overflow-hidden group">
                            <div class="absolute -right-10 -top-10 md:-right-20 md:-top-20 w-48 md:w-64 h-48 md:h-64 bg-indigo-100 rounded-full blur-3xl opacity-50 group-hover:scale-150 transition-transform duration-700"></div>
                            <span class="text-primary-600 font-bold tracking-widest uppercase mb-3 md:mb-4 flex items-center justify-center md:justify-start gap-2 relative z-10 text-sm md:text-base"><i class="fas fa-temperature-arrow-down text-lg md:text-xl"></i> Thermal Design</span>
                            <h2 class="text-4xl sm:text-5xl md:text-7xl font-black text-gray-900 mb-4 md:mb-6 relative z-10 leading-tight md:leading-none">Vapor <br>Chamber</h2>
                            <div class="w-16 md:w-24 h-1.5 bg-gradient-to-r from-primary-500 to-primary-300 mb-6 md:mb-8 mx-auto md:mx-0 relative z-10 rounded-full"></div>
                            <p class="text-base md:text-xl text-gray-600 leading-relaxed relative z-10">
                                Advanced graphene thermal system dissipates heat 4x faster. The massive pure-copper vapor chamber ensures sustained peak performance during AAA gaming.
                            </p>
                        </div>
                    </div>
                </div>
            </section>
        
        </div> <!-- End of Showcase Container -->


        <!-- TRUST BANNER: MOBILE COMPANIES -->
        <section class="py-6 md:py-8 bg-gray-900 relative z-10 overflow-hidden text-gray-400 border-t border-gray-800">
            <div class="max-w-7xl mx-auto px-6 mb-4 md:mb-6 text-center">
                <p class="text-[10px] md:text-xs font-bold tracking-widest uppercase text-gray-500">Authorized Reseller For Global Mobile Leaders</p>
            </div>
            <div class="marquee-container w-full h-10 md:h-12 flex items-center">
                <div class="marquee-content gap-12 md:gap-20 px-8 items-center text-xl md:text-3xl font-black opacity-80">
                    <span class="hover:text-white transition-colors cursor-default flex items-center gap-2 md:gap-3"><i class="fab fa-apple"></i> Apple</span>
                    <span class="hover:text-primary-500 transition-colors cursor-default flex items-center gap-2 md:gap-3"><i class="fas fa-mobile-button"></i> Samsung</span>
                    <span class="hover:text-green-500 transition-colors cursor-default flex items-center gap-2 md:gap-3"><i class="fab fa-google"></i> Google</span>
                    <span class="hover:text-red-500 transition-colors cursor-default flex items-center gap-2 md:gap-3">OnePlus</span>
                    <span class="hover:text-orange-500 transition-colors cursor-default flex items-center gap-2 md:gap-3">Xiaomi</span>
                    <span class="hover:text-blue-400 transition-colors cursor-default flex items-center gap-2 md:gap-3">Vivo</span>
                    <span class="hover:text-green-400 transition-colors cursor-default flex items-center gap-2 md:gap-3">Oppo</span>
                    <span class="hover:text-white transition-colors cursor-default flex items-center gap-2 md:gap-3">Sony</span>
                    <span class="hover:text-blue-600 transition-colors cursor-default flex items-center gap-2 md:gap-3">Motorola</span>
                    
                    <!-- Duplicates for infinite scroll -->
                    <span class="hover:text-white transition-colors cursor-default flex items-center gap-2 md:gap-3"><i class="fab fa-apple"></i> Apple</span>
                    <span class="hover:text-primary-500 transition-colors cursor-default flex items-center gap-2 md:gap-3"><i class="fas fa-mobile-button"></i> Samsung</span>
                    <span class="hover:text-green-500 transition-colors cursor-default flex items-center gap-2 md:gap-3"><i class="fab fa-google"></i> Google</span>
                    <span class="hover:text-red-500 transition-colors cursor-default flex items-center gap-2 md:gap-3">OnePlus</span>
                    <span class="hover:text-orange-500 transition-colors cursor-default flex items-center gap-2 md:gap-3">Xiaomi</span>
                    <span class="hover:text-blue-400 transition-colors cursor-default flex items-center gap-2 md:gap-3">Vivo</span>
                    <span class="hover:text-green-400 transition-colors cursor-default flex items-center gap-2 md:gap-3">Oppo</span>
                    <span class="hover:text-white transition-colors cursor-default flex items-center gap-2 md:gap-3">Sony</span>
                    <span class="hover:text-blue-600 transition-colors cursor-default flex items-center gap-2 md:gap-3">Motorola</span>
                </div>
            </div>
        </section>


        <!-- [REDESIGNED] DETAILED SMARTPHONE CATEGORY GRID -->
        <section class="py-20 md:py-28 bg-white relative z-10 border-b border-gray-100">
            <div class="max-w-7xl mx-auto px-6 md:px-12 lg:px-24">
                <div class="flex flex-col md:flex-row justify-between items-center md:items-end mb-12 md:mb-16 gs-reveal text-center md:text-left gap-6">
                    <div>
                        <span class="text-primary-600 font-bold tracking-widest uppercase mb-3 block text-sm"><i class="fas fa-layer-group"></i> Exclusive Hub</span>
                        <h2 class="text-4xl md:text-5xl lg:text-6xl font-black text-gray-900 leading-tight">Explore by <br class="hidden md:block">Device Class</h2>
                    </div>
                    <a href="buy_p.php" class="font-bold text-gray-900 hover:text-primary-600 transition-colors flex items-center gap-2 text-base md:text-lg bg-gray-50 px-6 py-3 rounded-full md:bg-transparent md:px-0 md:py-0 md:rounded-none">
                        View Entire Catalog <i class="fas fa-arrow-right"></i>
                    </a>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 md:gap-8 auto-rows-[300px] md:auto-rows-[350px]">
                    <!-- Category 1: Premium Flagships (Large, takes 2 cols on lg) -->
                    <a href="buy_p.php?category=Premium" class="lg:col-span-2 group relative rounded-[2rem] overflow-hidden shadow-lg hover:shadow-2xl transition-shadow gs-reveal block border border-gray-100">
                        <img src="https://sammyguru.com/wp-content/uploads/2025/01/Samsung-galaxy-S25-Ultra-official-images-1.jpg" alt="Premium Flagships" class="w-full h-full object-cover cat-img-zoom brightness-90">
                        <div class="absolute inset-0 bg-gradient-to-t from-gray-900 via-gray-900/40 to-transparent flex flex-col justify-end p-8 md:p-10">
                            <!-- Spec Tags -->
                            <div class="flex flex-wrap gap-2 mb-4">
                                <span class="bg-white/20 backdrop-blur-md text-white text-[10px] md:text-xs font-bold px-3 py-1 rounded-full"><i class="fas fa-microchip"></i> Snapdragon 8 Gen 3</span>
                                <span class="bg-white/20 backdrop-blur-md text-white text-[10px] md:text-xs font-bold px-3 py-1 rounded-full"><i class="fas fa-bolt"></i> Titanium Build</span>
                            </div>
                            <div class="flex items-center justify-between">
                                <div>
                                    <h3 class="text-3xl md:text-4xl font-black text-white mb-2">Premium Flagships</h3>
                                    <p class="text-gray-300 text-sm md:text-base font-medium max-w-sm">Zero compromises. The absolute bleeding edge of mobile technology.</p>
                                </div>
                                <div class="w-12 h-12 md:w-14 md:h-14 bg-white/20 backdrop-blur-md rounded-full flex items-center justify-center text-white transform translate-x-4 opacity-0 group-hover:translate-x-0 group-hover:opacity-100 transition-all duration-300 group-hover:bg-primary-600 hidden sm:flex">
                                    <i class="fas fa-arrow-right"></i>
                                </div>
                            </div>
                        </div>
                    </a>

                    <!-- Category 2: Gaming Beasts -->
                    <a href="buy_p.php?category=Gaming" class="group relative rounded-[2rem] overflow-hidden shadow-lg hover:shadow-2xl transition-shadow gs-reveal delay-100 block border border-gray-100">
                        <img src="https://i0.wp.com/androidguys.com/wp-content/uploads/2023/12/iQOO-12-Legend-Edition_Scene.jpg?resize" alt="Gaming Phones" class="w-full h-full object-cover cat-img-zoom brightness-75 filter contrast-125">
                        <div class="absolute inset-0 bg-gradient-to-t from-gray-900 via-gray-900/50 to-transparent flex flex-col justify-end p-6 md:p-8">
                            <div class="flex flex-wrap gap-2 mb-3">
                                <span class="bg-primary-500/80 backdrop-blur-md text-white text-[10px] font-bold px-2.5 py-1 rounded-full"><i class="fas fa-tachometer-alt"></i> 144Hz+ Display</span>
                                <span class="bg-primary-500/80 backdrop-blur-md text-white text-[10px] font-bold px-2.5 py-1 rounded-full"><i class="fas fa-fan"></i> Liquid Cooling</span>
                            </div>
                            <h3 class="text-2xl md:text-3xl font-black text-white mb-1">Gaming Beasts</h3>
                            <p class="text-gray-300 text-sm md:text-base">Esports-grade performance.</p>
                        </div>
                    </a>

                    <!-- Category 3: Camera Centric -->
                    <a href="buy_p.php?category=Camera" class="group relative rounded-[2rem] overflow-hidden shadow-lg hover:shadow-2xl transition-shadow gs-reveal delay-200 block border border-gray-100">
                        <img src="https://econtent.o2.co.uk/o/econtent/media/get/9f0a9ffd-04b9-4d8a-965a-9eb5703428b4" alt="Camera Phones" class="w-full h-full object-cover cat-img-zoom brightness-90">
                        <div class="absolute inset-0 bg-gradient-to-t from-gray-900 via-gray-900/50 to-transparent flex flex-col justify-end p-6 md:p-8">
                            <div class="flex flex-wrap gap-2 mb-3">
                                <span class="bg-white/20 backdrop-blur-md text-white text-[10px] font-bold px-2.5 py-1 rounded-full"><i class="fas fa-camera"></i> 200MP Sensors</span>
                                <span class="bg-white/20 backdrop-blur-md text-white text-[10px] font-bold px-2.5 py-1 rounded-full"><i class="fas fa-video"></i> 8K Video</span>
                            </div>
                            <h3 class="text-2xl md:text-3xl font-black text-white mb-1">Photography</h3>
                            <p class="text-gray-300 text-sm md:text-base">DSLR-level mobile arrays.</p>
                        </div>
                    </a>

                    <!-- Category 4: Budget Friendly (Takes 2 cols on lg) -->
                    <a href="buy_p.php?category=Budget" class="lg:col-span-2 group relative rounded-[2rem] overflow-hidden shadow-lg hover:shadow-2xl transition-shadow gs-reveal delay-300 block border border-gray-100">
                        <img src="https://images.financialexpressdigital.com/2025/03/samsung-galaxy-a56.jpg?w" alt="Budget Phones" class="w-full h-full object-cover cat-img-zoom brightness-90">
                        <div class="absolute inset-0 bg-gradient-to-t from-gray-900 via-gray-900/40 to-transparent flex flex-col justify-end p-8 md:p-10">
                            <div class="flex flex-wrap gap-2 mb-4">
                                <span class="bg-green-500/80 backdrop-blur-md text-white text-[10px] md:text-xs font-bold px-3 py-1 rounded-full"><i class="fas fa-battery-full"></i> 5000mAh+</span>
                                <span class="bg-green-500/80 backdrop-blur-md text-white text-[10px] md:text-xs font-bold px-3 py-1 rounded-full"><i class="fas fa-tag"></i> Best Value</span>
                            </div>
                            <div class="flex items-center justify-between">
                                <div>
                                    <h3 class="text-3xl md:text-4xl font-black text-white mb-2">Everyday Essentials</h3>
                                    <p class="text-gray-300 text-sm md:text-base font-medium max-w-sm">Maximum features, minimum price tag. Perfect for daily drivers.</p>
                                </div>
                                <div class="w-12 h-12 md:w-14 md:h-14 bg-white/20 backdrop-blur-md rounded-full flex items-center justify-center text-white transform translate-x-4 opacity-0 group-hover:translate-x-0 group-hover:opacity-100 transition-all duration-300 group-hover:bg-green-500 hidden sm:flex">
                                    <i class="fas fa-arrow-right"></i>
                                </div>
                            </div>
                        </div>
                    </a>
                </div>
            </div>
        </section>


        <!-- [REDESIGNED - LIGHT UI] UPCOMING DEVICES SECTION -->
        <section class="py-24 md:py-32 bg-slate-50 text-gray-900 border-y border-gray-200 relative z-10 overflow-hidden">
            <!-- Light Theme Grid Background -->
            <div class="absolute inset-0 bg-grid-pattern opacity-60 pointer-events-none"></div>
            <!-- Soft Glowing Background Orbs -->
            <div class="absolute -top-40 -right-40 w-[500px] h-[500px] bg-blue-400/10 rounded-full blur-[100px] pointer-events-none"></div>
            <div class="absolute -bottom-40 -left-40 w-[500px] h-[500px] bg-purple-400/10 rounded-full blur-[100px] pointer-events-none"></div>

            <div class="max-w-7xl mx-auto px-6 md:px-12 lg:px-24 relative z-10">
                <div class="text-center mb-16 md:mb-20 gs-reveal">
                    <span class="inline-flex items-center justify-center gap-2 px-4 py-1.5 rounded-full bg-white border border-gray-200 text-primary-600 font-bold tracking-widest uppercase mb-4 shadow-sm text-xs md:text-sm">
                        <i class="fas fa-satellite-dish animate-pulse"></i> The Future is Calling
                    </span>
                    <h2 class="text-4xl md:text-5xl lg:text-6xl font-black text-gray-900 mb-6">Upcoming Next-Gen <span class="text-transparent bg-clip-text bg-gradient-to-r from-primary-600 to-indigo-600">Flagships</span></h2>
                    <p class="text-gray-500 text-lg md:text-xl max-w-2xl mx-auto">Get an exclusive sneak peek at the highly anticipated concept smartphones rumored to drop in our marketplace.</p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                    <!-- Upcoming Phone 1 (Light Theme) -->
                    <div class="premium-light-card p-2 rounded-[2rem] group relative gs-reveal flex flex-col h-full cursor-crosshair">
                        <div class="p-6 md:p-8 flex flex-col h-full z-10">
                            <div class="flex justify-between items-start mb-6">
                                <div class="bg-primary-50 text-primary-600 text-xs font-bold px-3 py-1 rounded-full border border-primary-100 shadow-sm flex items-center gap-1">
                                    <i class="far fa-calendar-alt"></i> Q3 2026
                                </div>
                                <div class="w-10 h-10 bg-white rounded-full flex items-center justify-center shadow-sm border border-gray-100 group-hover:scale-110 transition-transform">
                                    <i class="fab fa-apple text-xl text-gray-800"></i>
                                </div>
                            </div>
                            <h3 class="text-2xl md:text-3xl font-black text-gray-900 mb-2">iPhone 18 Ultra</h3>
                            <p class="text-gray-500 text-sm md:text-base mb-6 flex-1">Portless unibody design with a completely invisible under-display FaceID & Camera array.</p>
                            
                            <div class="space-y-3 mb-8 bg-white p-4 rounded-2xl border border-gray-100 shadow-sm">
                                <div class="flex items-center gap-3 text-xs md:text-sm font-medium text-gray-600"><div class="w-6 h-6 bg-primary-50 rounded-full flex items-center justify-center"><i class="fas fa-bolt text-primary-500 text-[10px]"></i></div> Holographic Engine</div>
                                <div class="flex items-center gap-3 text-xs md:text-sm font-medium text-gray-600"><div class="w-6 h-6 bg-primary-50 rounded-full flex items-center justify-center"><i class="fas fa-microchip text-primary-500 text-[10px]"></i></div> A20 Bionic (2nm)</div>
                                <div class="flex items-center gap-3 text-xs md:text-sm font-medium text-gray-600"><div class="w-6 h-6 bg-primary-50 rounded-full flex items-center justify-center"><i class="fas fa-battery-full text-primary-500 text-[10px]"></i></div> Stacked Battery Tech</div>
                            </div>
                            
                            <button class="w-full py-3.5 rounded-xl bg-white border border-gray-200 text-gray-700 font-bold group-hover:bg-primary-600 group-hover:border-primary-500 group-hover:text-white transition-all shadow-sm">Notify on Release</button>
                        </div>
                    </div>

                    <!-- Upcoming Phone 2 (Light Theme) -->
                    <div class="premium-light-card p-2 rounded-[2rem] group relative gs-reveal delay-100 flex flex-col h-full cursor-crosshair">
                        <div class="p-6 md:p-8 flex flex-col h-full z-10">
                            <div class="flex justify-between items-start mb-6">
                                <div class="bg-purple-50 text-purple-600 text-xs font-bold px-3 py-1 rounded-full border border-purple-100 shadow-sm flex items-center gap-1">
                                    <i class="far fa-calendar-alt"></i> Q1 2026
                                </div>
                                <div class="w-10 h-10 bg-white rounded-full flex items-center justify-center shadow-sm border border-gray-100 group-hover:scale-110 transition-transform">
                                    <i class="fas fa-mobile-button text-xl text-gray-800"></i>
                                </div>
                            </div>
                            <h3 class="text-2xl md:text-3xl font-black text-gray-900 mb-2">Galaxy S26 Ultra</h3>
                            <p class="text-gray-500 text-sm md:text-base mb-6 flex-1">Introducing a 300MP continuous optical zoom lens and a revolutionary solid-state battery.</p>
                            
                            <div class="space-y-3 mb-8 bg-white p-4 rounded-2xl border border-gray-100 shadow-sm">
                                <div class="flex items-center gap-3 text-xs md:text-sm font-medium text-gray-600"><div class="w-6 h-6 bg-purple-50 rounded-full flex items-center justify-center"><i class="fas fa-camera text-purple-500 text-[10px]"></i></div> 15x True Optical Zoom</div>
                                <div class="flex items-center gap-3 text-xs md:text-sm font-medium text-gray-600"><div class="w-6 h-6 bg-purple-50 rounded-full flex items-center justify-center"><i class="fas fa-brain text-purple-500 text-[10px]"></i></div> Next-Gen Galaxy AI</div>
                                <div class="flex items-center gap-3 text-xs md:text-sm font-medium text-gray-600"><div class="w-6 h-6 bg-purple-50 rounded-full flex items-center justify-center"><i class="fas fa-shield-halved text-purple-500 text-[10px]"></i></div> Grade 6 Titanium</div>
                            </div>
                            
                            <button class="w-full py-3.5 rounded-xl bg-white border border-gray-200 text-gray-700 font-bold group-hover:bg-purple-600 group-hover:border-purple-500 group-hover:text-white transition-all shadow-sm">Notify on Release</button>
                        </div>
                    </div>

                    <!-- Upcoming Phone 3 (Light Theme) -->
                    <div class="premium-light-card p-2 rounded-[2rem] group relative gs-reveal delay-200 flex flex-col h-full cursor-crosshair">
                        <div class="p-6 md:p-8 flex flex-col h-full z-10">
                            <div class="flex justify-between items-start mb-6">
                                <div class="bg-green-50 text-green-600 text-xs font-bold px-3 py-1 rounded-full border border-green-100 shadow-sm flex items-center gap-1">
                                    <i class="far fa-calendar-alt"></i> Q4 2026
                                </div>
                                <div class="w-10 h-10 bg-white rounded-full flex items-center justify-center shadow-sm border border-gray-100 group-hover:scale-110 transition-transform">
                                    <i class="fab fa-google text-xl text-gray-800"></i>
                                </div>
                            </div>
                            <h3 class="text-2xl md:text-3xl font-black text-gray-900 mb-2">Pixel 11 Pro</h3>
                            <p class="text-gray-500 text-sm md:text-base mb-6 flex-1">Powered by the custom Tensor G6 chip. Massive Generative AI video editing entirely on-device.</p>
                            
                            <div class="space-y-3 mb-8 bg-white p-4 rounded-2xl border border-gray-100 shadow-sm">
                                <div class="flex items-center gap-3 text-xs md:text-sm font-medium text-gray-600"><div class="w-6 h-6 bg-green-50 rounded-full flex items-center justify-center"><i class="fas fa-video text-green-500 text-[10px]"></i></div> On-Device Video Gen</div>
                                <div class="flex items-center gap-3 text-xs md:text-sm font-medium text-gray-600"><div class="w-6 h-6 bg-green-50 rounded-full flex items-center justify-center"><i class="fas fa-microchip text-green-500 text-[10px]"></i></div> Tensor G6 (TSMC)</div>
                                <div class="flex items-center gap-3 text-xs md:text-sm font-medium text-gray-600"><div class="w-6 h-6 bg-green-50 rounded-full flex items-center justify-center"><i class="fas fa-eye text-green-500 text-[10px]"></i></div> Ceramic Shield Glass</div>
                            </div>
                            
                            <button class="w-full py-3.5 rounded-xl bg-white border border-gray-200 text-gray-700 font-bold group-hover:bg-green-600 group-hover:border-green-500 group-hover:text-white transition-all shadow-sm">Notify on Release</button>
                        </div>
                    </div>
                </div>
            </div>
        </section>


        <!-- [REDESIGNED - LIGHT UI] FLASH SALE SECTION (SAMSUNG S24 ULTRA) -->
        <section id="flash-sale" class="py-20 md:py-28 relative z-10 overflow-hidden bg-gradient-to-br from-indigo-50 via-white to-blue-50 border-b border-gray-200">
            <div class="absolute inset-0 opacity-40 bg-grid-pattern pointer-events-none"></div>
            <!-- Elegant Light glow -->
            <div class="absolute -right-64 -top-64 w-[800px] h-[800px] bg-primary-300 rounded-full blur-[150px] opacity-20 pointer-events-none"></div>

            <div class="max-w-7xl mx-auto px-6 md:px-12 lg:px-24 relative z-10 flex flex-col md:flex-row items-center gap-12 md:gap-16">
                
                <div class="w-full md:w-1/2 gs-reveal text-center md:text-left order-2 md:order-1">
                    <div class="inline-flex items-center gap-2 px-4 py-1.5 mb-6 rounded-full bg-red-100 text-red-600 text-sm font-bold uppercase tracking-wider border border-red-200 shadow-sm animate-pulse">
                        <i class="fas fa-bolt"></i> Deal of the week
                    </div>
                    <h2 class="text-5xl md:text-6xl lg:text-7xl font-black text-gray-900 mb-4 leading-tight">
                        Samsung <br> <span class="text-transparent bg-clip-text bg-gradient-to-r from-primary-600 to-purple-600">Galaxy S24 Ultra</span>
                    </h2>
                    <p class="text-gray-600 text-base md:text-lg mb-8 md:mb-10 leading-relaxed max-w-md mx-auto md:mx-0">
                        Titanium exterior. Galaxy AI powered. Grab the ultimate Android flagship at an unbeatable price. Stock is strictly limited.
                    </p>
                    
                    <!-- Progress Bar for Urgency -->
                    <div class="max-w-md mx-auto md:mx-0 mb-8">
                        <div class="flex justify-between text-sm font-bold text-gray-700 mb-2">
                            <span>Claimed</span>
                            <span class="text-red-500">85%</span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2.5 overflow-hidden">
                            <div class="bg-gradient-to-r from-red-500 to-orange-400 h-2.5 rounded-full animate-progress"></div>
                        </div>
                        <p class="text-xs text-gray-500 mt-2 font-medium">Only 12 units remaining at this price</p>
                    </div>

                    <!-- Countdown Timer (Light Theme) -->
                    <div class="flex gap-3 md:gap-4 justify-center md:justify-start mb-8 md:mb-10" id="countdown">
                        <div class="flex flex-col items-center">
                            <div class="w-14 h-14 md:w-16 md:h-16 glass-timer-box rounded-xl flex items-center justify-center text-xl md:text-2xl font-black text-primary-600" id="days">02</div>
                            <span class="text-[10px] md:text-xs text-gray-500 uppercase tracking-widest mt-2 font-bold">Days</span>
                        </div>
                        <div class="text-xl md:text-2xl font-black text-gray-400 mt-3 md:mt-4">:</div>
                        <div class="flex flex-col items-center">
                            <div class="w-14 h-14 md:w-16 md:h-16 glass-timer-box rounded-xl flex items-center justify-center text-xl md:text-2xl font-black text-primary-600" id="hours">14</div>
                            <span class="text-[10px] md:text-xs text-gray-500 uppercase tracking-widest mt-2 font-bold">Hours</span>
                        </div>
                        <div class="text-xl md:text-2xl font-black text-gray-400 mt-3 md:mt-4">:</div>
                        <div class="flex flex-col items-center">
                            <div class="w-14 h-14 md:w-16 md:h-16 glass-timer-box rounded-xl flex items-center justify-center text-xl md:text-2xl font-black text-primary-600" id="minutes">45</div>
                            <span class="text-[10px] md:text-xs text-gray-500 uppercase tracking-widest mt-2 font-bold">Mins</span>
                        </div>
                        <div class="text-xl md:text-2xl font-black text-gray-400 mt-3 md:mt-4">:</div>
                        <div class="flex flex-col items-center">
                            <div class="w-14 h-14 md:w-16 md:h-16 bg-primary-600 rounded-xl border border-primary-500 flex items-center justify-center text-xl md:text-2xl font-black text-white shadow-[0_10px_20px_rgba(57,73,253,0.3)]" id="seconds">59</div>
                            <span class="text-[10px] md:text-xs text-primary-600 uppercase tracking-widest mt-2 font-bold">Secs</span>
                        </div>
                    </div>

                    <a href="buy_p.php?search=S24+Ultra" class="px-8 py-3.5 md:px-10 md:py-4 bg-gray-900 text-white font-bold rounded-full hover:bg-primary-600 transition-all shadow-xl hover:-translate-y-1 inline-flex items-center gap-2 text-base md:text-lg group">
                        Claim Deal <i class="fas fa-arrow-right group-hover:translate-x-1 transition-transform"></i>
                    </a>
                </div>

                <div class="w-full md:w-1/2 gs-reveal flex justify-center relative order-1 md:order-2 mb-10 md:mb-0">
                    <!-- Decor rings -->
                    <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-[250px] h-[250px] md:w-[320px] md:h-[320px] border border-primary-200 rounded-full animate-spin-slow pointer-events-none border-dashed"></div>
                    <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-[350px] h-[350px] md:w-[480px] md:h-[480px] border border-purple-200 rounded-full animate-spin-slow animation-delay-2000 pointer-events-none" style="animation-direction: reverse;"></div>
                    
                    <!-- Clean Light UI Framing around the image -->
                    <div class="relative z-10 w-[80%] md:w-[90%] max-w-[350px] md:max-w-[450px] transform hover:scale-105 transition-transform duration-500">
                        <!-- Elegant backdrop to highlight the dark phone on a light theme -->
                        <div class="bg-white p-3 md:p-4 rounded-[2.5rem] shadow-[0_30px_60px_rgba(0,0,0,0.1)] border border-gray-100">
                            <img src="https://images.samsung.com/in/smartphones/galaxy-s24-ultra/images/galaxy-s24-ultra-highlights-color-titanium-black-back-mo.jpg?imbypass=true" alt="Samsung S24 Ultra" class="w-full rounded-[2rem] object-cover">
                        </div>
                        
                        <!-- Price Tag floating -->
                        <div class="absolute -top-4 -right-4 md:-right-6 bg-white text-gray-900 p-4 md:p-5 rounded-2xl md:rounded-3xl shadow-2xl z-20 animate-float border border-gray-100">
                            <span class="block text-xs md:text-sm font-bold text-gray-400 line-through mb-1">1,45,000/-</span>
                            <span class="block text-3xl md:text-4xl font-black text-primary-600">1,10,000/-</span>
                        </div>
                    </div>
                </div>

            </div>
        </section>


        <!-- TRENDING CAROUSEL WITH NO-BACKGROUND DB IMAGES -->
        <section id="trending" class="py-20 md:py-28 relative bg-gray-50 border-b border-gray-200 z-10">
            <div class="w-full max-w-7xl mx-auto px-6 md:px-12 lg:px-24 flex flex-col md:flex-row items-center md:items-end justify-between mb-12 md:mb-16 gap-6 gs-reveal relative z-10 text-center md:text-left">
                <div class="relative">
                    <span class="text-primary-600 font-bold tracking-widest uppercase mb-2 block"><i class="fas fa-fire text-orange-500"></i> High Demand</span>
                    <h2 class="text-4xl md:text-5xl lg:text-6xl font-black text-gray-900 mb-2 md:mb-4 relative z-10">
                        TRENDING <span class="text-primary-600">DEVICES</span>
                    </h2>
                    <p class="text-gray-500 text-base md:text-lg relative z-10">Top-tier flagship units trending this week in our marketplace.</p>
                </div>
                
                <!-- Desktop Buttons -->
                <div class="hidden md:flex gap-4">
                    <button id="prevDeviceD" class="w-12 h-12 md:w-14 md:h-14 rounded-full bg-white border border-gray-200 text-gray-700 hover:bg-primary-600 hover:border-primary-600 hover:text-white flex items-center justify-center transition-all shadow-md pointer-events-auto z-20 hover:-translate-y-1">
                        <i class="fas fa-arrow-left text-xl"></i>
                    </button>
                    <button id="nextDeviceD" class="w-12 h-12 md:w-14 md:h-14 rounded-full bg-white border border-gray-200 text-gray-700 hover:bg-primary-600 hover:border-primary-600 hover:text-white flex items-center justify-center transition-all shadow-md pointer-events-auto z-20 hover:-translate-y-1">
                        <i class="fas fa-arrow-right text-xl"></i>
                    </button>
                </div>
            </div>

            <div class="relative group/slider w-full max-w-7xl mx-auto">
                 <!-- Mobile Buttons (Absolute) -->
                 <button id="prevDeviceM" class="md:hidden absolute left-2 top-1/2 -translate-y-1/2 z-30 w-10 h-10 rounded-full nav-btn-glass flex items-center justify-center shadow-lg">
                    <i class="fas fa-chevron-left"></i>
                </button>
                <button id="nextDeviceM" class="md:hidden absolute right-2 top-1/2 -translate-y-1/2 z-30 w-10 h-10 rounded-full nav-btn-glass flex items-center justify-center shadow-lg">
                    <i class="fas fa-chevron-right"></i>
                </button>

                <!-- FIXED SLIDER CONTAINER -->
                <div class="w-full overflow-x-auto snap-x snap-mandatory hide-scrollbar pb-10 md:pb-16 px-4 md:px-0" id="deviceTrackContainer">
                    <div id="deviceTrack" class="flex gap-4 md:gap-8 w-max mx-auto md:mx-0 py-4">
                        <?php if (!empty($devices)): ?>
                            <?php foreach ($devices as $device): ?>
                                <div class="group relative w-[280px] sm:w-[300px] md:w-[340px] flex-shrink-0 snap-center gs-reveal">
                                    <div class="white-card p-5 md:p-6 h-[460px] md:h-[500px] flex flex-col relative overflow-hidden bg-white text-gray-900 border-2 border-transparent group-hover:border-primary-100">
                                        
                                        <!-- Ambient subtle glow behind phone -->
                                        <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-40 h-40 md:w-48 md:h-48 bg-primary-100 rounded-full blur-[40px] md:blur-[50px] opacity-0 group-hover:opacity-100 transition-opacity duration-500 z-0"></div>
                                        
                                        <div class="absolute top-5 left-5 z-10 flex flex-col gap-2">
                                            <span class="bg-gradient-to-r from-orange-400 to-red-500 text-white text-[10px] md:text-xs font-bold px-3 py-1.5 rounded-full uppercase tracking-wider shadow-md w-max"><i class="fas fa-bolt mr-1"></i> Trending</span>
                                        </div>
                                        
                                        <div class="h-[180px] md:h-[220px] w-full flex items-center justify-center relative mb-4 md:mb-6 mt-6 md:mt-8 pointer-events-none z-10">
                                            <?php if (!empty($device['image_data'])): ?>
                                                <img src="data:image/jpeg;base64,<?php echo base64_encode($device['image_data']); ?>" alt="<?php echo htmlspecialchars($device['model_name']); ?>" class="h-full w-full object-contain transform group-hover:scale-110 group-hover:-translate-y-4 transition-all duration-500 db-image-transparent drop-shadow-xl md:drop-shadow-2xl">
                                            <?php else: ?>
                                                <div class="text-gray-300 text-5xl md:text-6xl"><i class="fas fa-mobile-screen"></i></div>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <div class="mt-auto z-10 bg-white pt-2 relative">
                                            <div class="flex items-center gap-2 mb-1.5 md:mb-2">
                                                <span class="w-1.5 h-1.5 md:w-2 md:h-2 rounded-full bg-primary-500 animate-pulse"></span>
                                                <span class="text-[10px] md:text-xs font-bold text-gray-500 uppercase tracking-widest"><?php echo htmlspecialchars($device['brand']); ?></span>
                                            </div>
                                            <h3 class="text-xl md:text-2xl font-black text-gray-900 mb-3 md:mb-4 leading-tight truncate">
                                                <?php echo htmlspecialchars($device['model_name']); ?>
                                            </h3>
                                            
                                            <div class="flex gap-3 md:gap-4 text-[10px] md:text-xs font-medium text-gray-500 mb-4 md:mb-6 border-t border-gray-100 pt-3 md:pt-4">
                                                <div class="flex items-center gap-1"><i class="fas fa-microchip text-gray-400"></i> Flagship SoC</div>
                                                <div class="flex items-center gap-1"><i class="fas fa-bolt text-gray-400"></i> Fast Charge</div>
                                            </div>

                                            <?php $search_query = urlencode($device['brand'] . ' ' . $device['model_name']); ?>
                                            <a href="buy_p.php?search=<?php echo $search_query; ?>" class="flex items-center justify-between w-full py-3 px-4 md:py-3.5 md:px-6 bg-gray-50 hover:bg-primary-600 text-gray-900 hover:text-white rounded-xl font-bold transition-all group-hover:shadow-[0_10px_20px_rgba(57,73,253,0.2)] pointer-events-auto text-xs md:text-sm border border-gray-200 hover:border-primary-500">
                                                <span>Check Availability</span>
                                                <i class="fas fa-arrow-right transform group-hover:translate-x-1 transition-transform"></i>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="p-8 text-gray-400 w-full text-center border-2 border-dashed border-gray-200 rounded-3xl">Loading Inventory...</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>


        <!-- [RESTORED] SELL YOUR DEVICE (SPLIT LAYOUT) -->
        <section class="bg-white text-gray-900 relative z-10 border-b border-gray-200">
            
            <!-- INTRO HERO -->
            <div class="py-24 md:min-h-[80vh] relative flex items-center justify-center overflow-hidden border-b border-gray-100 px-6">
                <div class="absolute inset-0 z-0">
                    <img src="https://media.assettype.com/thequint/2020-09/666801c8-05ff-4c2f-a628-206c030f58fb/Apple_Exchange.jpg?auto=format,compress&fmt=webp&format=webp&w=1200&h=900&dpr=1.0" 
                         class="w-full h-full object-cover animate-ken-burns opacity-90"
                         alt="Sell Device Background">
                    <div class="absolute inset-0 bg-gradient-to-t from-white via-white/90 to-transparent"></div>
                    <div class="absolute inset-0 bg-grid-pattern opacity-30"></div>
                </div>

                <div class="relative z-10 text-center max-w-4xl mx-auto gs-reveal">
                    <div class="inline-flex items-center justify-center w-16 h-16 md:w-20 md:h-20 bg-primary-50 rounded-full mb-6 md:mb-8 shadow-inner border border-primary-100">
                        <i class="fas fa-hand-holding-dollar text-2xl md:text-3xl text-primary-600"></i>
                    </div>
                    <h2 class="text-4xl md:text-6xl lg:text-7xl font-black text-gray-900 mb-4 md:mb-6 leading-tight">
                        Turn Your Old Device <br class="hidden sm:block">
                        into <span class="text-transparent bg-clip-text bg-gradient-to-r from-green-500 to-primary-500">Instant Money</span>
                    </h2>
                    <p class="text-lg md:text-xl text-gray-600 max-w-2xl mx-auto mb-8 md:mb-10 leading-relaxed font-medium">
                        Don't let your smartphone gather dust. Answer a few simple questions about your device's condition and get a guaranteed price offer in seconds.
                    </p>
                    <a href="sell.php" class="inline-flex items-center justify-center px-8 py-4 md:px-10 md:py-5 bg-gray-900 text-white font-bold text-base md:text-lg rounded-full shadow-[0_10px_20px_rgba(0,0,0,0.2)] hover:bg-primary-600 hover:shadow-[0_15px_30px_rgba(57,73,253,0.3)] hover:-translate-y-1 transition-all duration-300 group">
                        Get Instant Quote <i class="fas fa-arrow-right ml-3 transform group-hover:translate-x-1 transition-transform"></i>
                    </a>
                </div>
            </div>

            <!-- Detailed Step 1 -->
            <div class="py-20 md:min-h-screen md:py-0 flex items-center justify-center md:sticky top-0 bg-white z-10 overflow-hidden border-b border-gray-100 px-6">
                <div class="max-w-7xl w-full grid grid-cols-1 md:grid-cols-2 gap-10 md:gap-16 items-center px-0 md:px-12">
                    <div class="order-2 md:order-1 gs-reveal text-center md:text-left">
                        <span class="text-primary-600 font-black text-xl md:text-2xl mb-2 md:mb-4 block tracking-widest uppercase">Step 01</span>
                        <h2 class="text-4xl sm:text-5xl md:text-6xl lg:text-7xl font-black mb-4 md:mb-6 leading-none text-gray-900">DESCRIBE<br>DEVICE</h2>
                        <div class="w-12 md:w-16 h-1.5 bg-primary-500 mb-6 md:mb-8 rounded-full mx-auto md:mx-0"></div>
                        <p class="text-base md:text-xl text-gray-500 leading-relaxed mb-6 md:mb-8 max-w-md mx-auto md:mx-0">
                            Answer a few simple questions. Our AI valuation engine instantly calculates the best market price based on your smartphone's condition.
                        </p>
                    </div>
                    <div class="order-1 md:order-2 h-[300px] sm:h-[400px] md:h-[650px] bg-gray-50 rounded-[2rem] md:rounded-[3rem] overflow-hidden relative group gs-reveal border border-gray-200 shadow-xl md:shadow-2xl">
                        <img src="https://images.unsplash.com/photo-1592890288564-76628a30a657?ixlib=rb-1.2.1&auto=format&fit=crop&w=800&q=80" class="w-full h-full object-cover opacity-90 group-hover:scale-105 transition-transform duration-700">
                        <div class="absolute bottom-6 md:bottom-8 left-6 md:left-8 bg-white/90 backdrop-blur-md px-4 py-3 md:px-6 md:py-4 rounded-xl md:rounded-2xl font-bold text-gray-900 shadow-xl flex items-center gap-3 border border-gray-100 transform group-hover:-translate-y-2 transition-transform">
                            <div class="w-8 h-8 md:w-10 md:h-10 bg-primary-100 rounded-full flex items-center justify-center text-primary-600 text-sm md:text-base"><i class="fas fa-robot"></i></div>
                            <div class="text-sm md:text-base">
                                <span class="block text-[10px] md:text-xs text-gray-500 uppercase">Status</span>
                                AI Valuation Active
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Detailed Step 2 -->
             <div class="py-20 md:min-h-screen md:py-0 flex items-center justify-center md:sticky top-0 bg-gray-50 z-20 overflow-hidden border-b border-gray-200 px-6 shadow-[0_-20px_40px_rgba(0,0,0,0.05)]">
                <div class="max-w-7xl w-full grid grid-cols-1 md:grid-cols-2 gap-10 md:gap-16 items-center px-0 md:px-12">
                     <div class="h-[300px] sm:h-[400px] md:h-[650px] bg-white rounded-[2rem] md:rounded-[3rem] overflow-hidden relative group gs-reveal border border-gray-200 shadow-xl md:shadow-2xl">
                        <img src="https://morningtonpeninsulatransit.com.au/wp-content/uploads/2024/10/parcel-pickup-img1.jpg" class="w-full h-full object-cover opacity-80 mix-blend-multiply group-hover:scale-105 transition-transform duration-700">
                         <div class="absolute inset-0 flex items-center justify-center">
                             <div class="w-20 h-20 md:w-28 md:h-28 bg-white rounded-full flex items-center justify-center text-amber-500 text-4xl md:text-5xl shadow-2xl animate-bounce border-4 border-amber-100">
                                 <i class="fas fa-map-marker-alt"></i>
                             </div>
                         </div>
                    </div>
                    <div class="gs-reveal pl-0 md:pl-12 text-center md:text-left">
                        <span class="text-amber-500 font-black text-xl md:text-2xl mb-2 md:mb-4 block tracking-widest uppercase">Step 02</span>
                        <h2 class="text-4xl sm:text-5xl md:text-6xl lg:text-7xl font-black mb-4 md:mb-6 leading-none text-gray-900">FREE<br>PICKUP</h2>
                        <div class="w-12 md:w-16 h-1.5 bg-amber-500 mb-6 md:mb-8 rounded-full mx-auto md:mx-0"></div>
                        <p class="text-base md:text-xl text-gray-500 leading-relaxed mb-6 md:mb-8 max-w-md mx-auto md:mx-0">
                            Schedule a time. Verified agents come to your doorstep to inspect and collect the device. No packaging needed on your end.
                        </p>
                    </div>
                </div>
            </div>

            <!-- Detailed Step 3 -->
             <div class="py-20 md:min-h-screen md:py-0 flex items-center justify-center md:sticky top-0 bg-white z-30 overflow-hidden px-6 shadow-[0_-20px_40px_rgba(0,0,0,0.05)]">
                <div class="max-w-7xl w-full grid grid-cols-1 md:grid-cols-2 gap-10 md:gap-16 items-center px-0 md:px-12">
                    <div class="order-2 md:order-1 gs-reveal text-center md:text-left">
                        <span class="text-green-500 font-black text-xl md:text-2xl mb-2 md:mb-4 block tracking-widest uppercase">Step 03</span>
                        <h2 class="text-4xl sm:text-5xl md:text-6xl lg:text-7xl font-black mb-4 md:mb-6 leading-none text-gray-900">INSTANT<br>PAYMENT</h2>
                        <div class="w-12 md:w-16 h-1.5 bg-green-500 mb-6 md:mb-8 rounded-full mx-auto md:mx-0"></div>
                        <p class="text-base md:text-xl text-gray-500 leading-relaxed mb-6 md:mb-8 max-w-md mx-auto md:mx-0">
                            Money transferred to your bank instantly upon verification. Zero waiting period. 100% Secure.
                        </p>
                         <a href="sell.php" class="inline-flex items-center gap-3 px-8 py-4 md:px-12 md:py-5 bg-gray-900 text-white font-bold rounded-full hover:bg-green-500 transition-colors text-base md:text-xl shadow-[0_10px_20px_rgba(0,0,0,0.2)] mt-2 md:mt-4 transform hover:-translate-y-1">
                            Start Selling Now <i class="fas fa-check-circle"></i>
                        </a>
                    </div>
                    <div class="order-1 md:order-2 h-[300px] sm:h-[400px] md:h-[650px] bg-gray-50 rounded-[2rem] md:rounded-[3rem] overflow-hidden relative group gs-reveal border border-gray-200 shadow-xl md:shadow-2xl">
                        <img src="https://media.istockphoto.com/id/952726106/photo/pay-pushing-keyboard-with-finger-3d-illustration.jpg?s=612x612&w=0&k=20&c=GK1HpZSKqHxDS_Ar7rVchdYNDdGAk-l7Sfxrvd53DbU=" class="w-full h-full object-cover opacity-90 group-hover:scale-105 transition-transform duration-700">
                         <div class="absolute top-6 md:top-8 right-6 md:right-8 bg-green-500 text-white px-4 py-2 md:px-6 md:py-3 rounded-xl md:rounded-2xl font-bold shadow-xl flex items-center gap-2 transform group-hover:translate-y-2 transition-transform text-sm md:text-base">
                            <i class="fas fa-shield-check text-lg md:text-xl"></i> Secured Payment
                        </div>
                    </div>
                </div>
            </div>
        </section>


        <!-- [REDESIGNED] TECH FACTS TO INCREASE USER KNOWLEDGE -->
        <section class="py-24 md:py-32 bg-gray-900 relative z-10 border-b border-gray-800 overflow-hidden text-white">
            <div class="absolute inset-0 bg-grid-pattern-dark opacity-30 pointer-events-none"></div>
            
            <div class="max-w-7xl mx-auto px-6 md:px-12 lg:px-24 relative z-10">
                <div class="text-center mb-16 md:mb-20 gs-reveal">
                    <span class="inline-flex items-center gap-2 px-4 py-1.5 rounded-full bg-white/10 border border-white/20 text-white font-bold uppercase tracking-widest mb-4 shadow-sm text-xs md:text-sm backdrop-blur-md">
                        <i class="fas fa-lightbulb text-yellow-400"></i> Did you know?
                    </span>
                    <h2 class="text-4xl md:text-5xl lg:text-6xl font-black text-white mb-4">Tech Facts to Blow Your Mind</h2>
                    <p class="text-gray-400 text-base md:text-lg max-w-2xl mx-auto">Expand your smartphone knowledge with these incredible pieces of tech trivia.</p>
                </div>
                
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6 md:gap-8">
                    <!-- Fact 1: Gradient Card -->
                    <div class="p-8 md:p-10 rounded-[2rem] bg-gradient-to-br from-indigo-600 to-blue-800 relative overflow-hidden group gs-reveal shadow-[0_20px_40px_rgba(79,70,229,0.3)] hover:-translate-y-2 transition-transform duration-300 border border-white/10">
                        <div class="absolute -right-10 -top-10 text-[150px] text-white opacity-10 group-hover:scale-110 transition-transform duration-500 ease-out"><i class="fas fa-rocket"></i></div>
                        <div class="w-14 h-14 bg-white/20 backdrop-blur-md rounded-2xl flex items-center justify-center text-white text-2xl shadow-sm mb-6 border border-white/30">
                            <i class="fas fa-microchip"></i>
                        </div>
                        <h4 class="text-xl md:text-2xl font-black mb-3 text-white">Apollo 11 vs Smartphone</h4>
                        <p class="text-blue-100 leading-relaxed text-sm md:text-base">Your current smartphone possesses over <strong class="text-white">100,000 times</strong> more processing power than the Apollo 11 computers that safely guided humans to the moon in 1969.</p>
                    </div>

                    <!-- Fact 2: Gradient Card -->
                    <div class="p-8 md:p-10 rounded-[2rem] bg-gradient-to-br from-orange-500 to-red-600 relative overflow-hidden group gs-reveal delay-100 shadow-[0_20px_40px_rgba(249,115,22,0.3)] hover:-translate-y-2 transition-transform duration-300 border border-white/10">
                        <div class="absolute -right-10 -top-10 text-[150px] text-white opacity-10 group-hover:scale-110 transition-transform duration-500 ease-out"><i class="fas fa-coins"></i></div>
                        <div class="w-14 h-14 bg-white/20 backdrop-blur-md rounded-2xl flex items-center justify-center text-white text-2xl shadow-sm mb-6 border border-white/30">
                            <i class="fas fa-gem"></i>
                        </div>
                        <h4 class="text-xl md:text-2xl font-black mb-3 text-white">The Hidden Goldmine</h4>
                        <p class="text-orange-100 leading-relaxed text-sm md:text-base">There's real gold in your device! Circuit boards use gold to prevent corrosion. A single ton of old iPhones yields <strong class="text-white">more gold than a ton of raw gold ore</strong> from a mine.</p>
                    </div>

                    <!-- Fact 3: Gradient Card -->
                    <div class="p-8 md:p-10 rounded-[2rem] bg-gradient-to-br from-teal-500 to-emerald-700 relative overflow-hidden group gs-reveal delay-200 shadow-[0_20px_40px_rgba(20,184,166,0.3)] hover:-translate-y-2 transition-transform duration-300 border border-white/10">
                        <div class="absolute -right-10 -top-10 text-[150px] text-white opacity-10 group-hover:scale-110 transition-transform duration-500 ease-out"><i class="fas fa-phone-volume"></i></div>
                        <div class="w-14 h-14 bg-white/20 backdrop-blur-md rounded-2xl flex items-center justify-center text-white text-2xl shadow-sm mb-6 border border-white/30">
                            <i class="fas fa-satellite"></i>
                        </div>
                        <h4 class="text-xl md:text-2xl font-black mb-3 text-white">The Very First Call</h4>
                        <p class="text-teal-100 leading-relaxed text-sm md:text-base">The first mobile phone call was made in 1973 by Martin Cooper using a Motorola DynaTAC. The monstrous phone weighed <strong class="text-white">2.5 pounds</strong> and took 10 hours to charge for 30 minutes of talk time!</p>
                    </div>
                </div>
            </div>
        </section>


        <!-- REDESIGNED "THE GADGETGO ADVANTAGE" SECTION -->
        <section class="py-20 md:py-28 bg-white relative z-10 border-b border-gray-100">
            <div class="max-w-7xl mx-auto px-6 md:px-12 lg:px-24">
                <div class="text-center mb-16 md:mb-20 gs-reveal">
                    <span class="text-primary-600 font-bold tracking-widest uppercase mb-3 md:mb-4 block text-sm md:text-base"><i class="fas fa-shield-halved text-lg"></i> Our Guarantee</span>
                    <h2 class="text-4xl sm:text-5xl md:text-6xl font-black text-gray-900 mb-4 md:mb-6 tracking-tight">The GadgetGo <span class="text-transparent bg-clip-text bg-gradient-to-r from-primary-500 to-indigo-500">Advantage</span></h2>
                    <p class="text-gray-500 text-base md:text-xl max-w-2xl mx-auto">Why thousands of smartphone enthusiasts choose our platform to buy, sell, and upgrade daily.</p>
                </div>
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 md:gap-8 lg:gap-12">
                    <!-- Advantage Card 1 -->
                    <div class="p-8 md:p-10 rounded-[2rem] md:rounded-[2.5rem] bg-gradient-to-br from-gray-50 to-white transition-all duration-500 group gs-reveal border border-gray-100 hover:border-primary-200 hover:shadow-2xl hover:-translate-y-2 relative overflow-hidden">
                        <div class="absolute top-0 right-0 w-24 h-24 md:w-32 md:h-32 bg-primary-100 rounded-bl-[80px] md:rounded-bl-[100px] opacity-50 group-hover:scale-125 transition-transform duration-500"></div>
                        <div class="w-14 h-14 md:w-16 md:h-16 bg-white rounded-2xl shadow-lg flex items-center justify-center text-primary-600 text-xl md:text-2xl mb-6 md:mb-8 group-hover:bg-primary-600 group-hover:text-white transition-colors duration-500 relative z-10">
                            <i class="fas fa-rocket"></i>
                        </div>
                        <h3 class="text-xl md:text-2xl font-bold mb-3 md:mb-4 text-gray-900 relative z-10">Lightning Fast Delivery</h3>
                        <p class="text-gray-500 text-sm md:text-lg leading-relaxed relative z-10">Free, fully insured shipping on all flagship orders. Secure your new device at your doorstep within 24-48 hours, nationwide.</p>
                    </div>
                    <!-- Advantage Card 2 -->
                    <div class="p-8 md:p-10 rounded-[2rem] md:rounded-[2.5rem] bg-gradient-to-br from-gray-50 to-white transition-all duration-500 group gs-reveal border border-gray-100 hover:border-primary-200 hover:shadow-2xl hover:-translate-y-2 delay-100 relative overflow-hidden">
                        <div class="absolute top-0 right-0 w-24 h-24 md:w-32 md:h-32 bg-green-100 rounded-bl-[80px] md:rounded-bl-[100px] opacity-50 group-hover:scale-125 transition-transform duration-500"></div>
                        <div class="w-14 h-14 md:w-16 md:h-16 bg-white rounded-2xl shadow-lg flex items-center justify-center text-green-600 text-xl md:text-2xl mb-6 md:mb-8 group-hover:bg-green-500 group-hover:text-white transition-colors duration-500 relative z-10">
                            <i class="fas fa-microscope"></i>
                        </div>
                        <h3 class="text-xl md:text-2xl font-bold mb-3 md:mb-4 text-gray-900 relative z-10">60-Point Inspection</h3>
                        <p class="text-gray-500 text-sm md:text-lg leading-relaxed relative z-10">Every single smartphone is put through a rigorous military-grade software and hardware testing protocol before being listed.</p>
                    </div>
                    <!-- Advantage Card 3 -->
                    <div class="p-8 md:p-10 rounded-[2rem] md:rounded-[2.5rem] bg-gradient-to-br from-gray-50 to-white transition-all duration-500 group gs-reveal border border-gray-100 hover:border-primary-200 hover:shadow-2xl hover:-translate-y-2 delay-200 relative overflow-hidden">
                        <div class="absolute top-0 right-0 w-24 h-24 md:w-32 md:h-32 bg-indigo-100 rounded-bl-[80px] md:rounded-bl-[100px] opacity-50 group-hover:scale-125 transition-transform duration-500"></div>
                        <div class="w-14 h-14 md:w-16 md:h-16 bg-white rounded-2xl shadow-lg flex items-center justify-center text-indigo-600 text-xl md:text-2xl mb-6 md:mb-8 group-hover:bg-indigo-600 group-hover:text-white transition-colors duration-500 relative z-10">
                            <i class="fas fa-certificate"></i>
                        </div>
                        <h3 class="text-xl md:text-2xl font-bold mb-3 md:mb-4 text-gray-900 relative z-10">12-Month Ironclad Warranty</h3>
                        <p class="text-gray-500 text-sm md:text-lg leading-relaxed relative z-10">Absolute peace of mind. We provide comprehensive coverage for any manufacturer defects for a full year after purchase.</p>
                    </div>
                    <!-- Advantage Card 4 -->
                    <div class="p-8 md:p-10 rounded-[2rem] md:rounded-[2.5rem] bg-gradient-to-br from-gray-50 to-white transition-all duration-500 group gs-reveal border border-gray-100 hover:border-primary-200 hover:shadow-2xl hover:-translate-y-2 delay-300 relative overflow-hidden">
                        <div class="absolute top-0 right-0 w-24 h-24 md:w-32 md:h-32 bg-orange-100 rounded-bl-[80px] md:rounded-bl-[100px] opacity-50 group-hover:scale-125 transition-transform duration-500"></div>
                        <div class="w-14 h-14 md:w-16 md:h-16 bg-white rounded-2xl shadow-lg flex items-center justify-center text-orange-600 text-xl md:text-2xl mb-6 md:mb-8 group-hover:bg-orange-500 group-hover:text-white transition-colors duration-500 relative z-10">
                            <i class="fas fa-headset"></i>
                        </div>
                        <h3 class="text-xl md:text-2xl font-bold mb-3 md:mb-4 text-gray-900 relative z-10">24/7 Priority Support</h3>
                        <p class="text-gray-500 text-sm md:text-lg leading-relaxed relative z-10">Skip the bots. Our dedicated team of smartphone technicians is available round the clock to solve any queries instantly.</p>
                    </div>
                </div>
            </div>
        </section>


        <!-- EXPLANATORY COMPARE SECTION -->
        <section id="compareSection" class="relative py-20 md:py-28 bg-gray-50 text-gray-900 border-t border-gray-200 overflow-hidden z-10">
            <div class="absolute inset-0 z-0 opacity-40 pointer-events-none">
                <div class="absolute top-0 right-0 w-[400px] h-[400px] md:w-[600px] md:h-[600px] bg-primary-200 rounded-full blur-[100px] md:blur-[120px] -translate-y-1/2 translate-x-1/4 animate-pulse-slow"></div>
                <div class="absolute bottom-0 left-0 w-[400px] h-[400px] md:w-[600px] md:h-[600px] bg-indigo-200 rounded-full blur-[100px] md:blur-[120px] translate-y-1/3 -translate-x-1/4 animate-pulse-slow"></div>
            </div>

            <div class="max-w-7xl mx-auto px-6 md:px-12 lg:px-24 relative z-10">
                
                <div class="text-center mb-16 md:mb-24 gs-reveal">
                    <span class="inline-block px-4 py-1.5 rounded-full bg-white border border-gray-200 text-primary-600 font-bold tracking-widest uppercase mb-4 md:mb-6 shadow-sm text-xs md:text-sm">Ultimate Tool</span>
                    <h2 class="text-4xl sm:text-5xl md:text-7xl lg:text-8xl font-black mb-4 md:mb-6 text-gray-900 leading-tight md:leading-none tracking-tight">
                        COMPARE LIKE A <br class="hidden sm:block">
                        <span class="text-transparent bg-clip-text bg-gradient-to-r from-primary-500 to-indigo-500">PRO</span>
                    </h2>
                    <p class="text-gray-500 max-w-2xl mx-auto text-base md:text-xl mt-4 md:mt-8">Make informed decisions. Our advanced comparison engine breaks down specs, benchmarks, and camera arrays in three simple steps.</p>
                </div>

                <div class="space-y-24 md:space-y-32">
                    
                    <!-- STEP 1: Select Brand -->
                    <div class="grid md:grid-cols-2 gap-10 md:gap-16 items-center gs-reveal">
                        <div class="order-2 md:order-1 text-center md:text-left">
                            <div class="w-14 h-14 md:w-16 md:h-16 bg-white border border-gray-200 rounded-2xl flex items-center justify-center text-primary-600 text-xl md:text-2xl font-black mb-4 md:mb-6 shadow-lg transform -rotate-3 mx-auto md:mx-0">01</div>
                            <h3 class="text-3xl sm:text-4xl md:text-5xl font-black mb-4 md:mb-6">Choose Contenders.</h3>
                            <p class="text-base md:text-xl text-gray-500 leading-relaxed mb-6 md:mb-8">
                                Start by selecting the manufacturers. Whether it's iOS vs Android or Snapdragon vs Exynos, our database covers all global models.
                            </p>
                            <div class="flex gap-4 text-gray-400 justify-center md:justify-start">
                                <div class="w-12 h-12 md:w-14 md:h-14 bg-white shadow-md rounded-xl flex items-center justify-center hover:text-gray-900 hover:scale-110 transition-all cursor-pointer"><i class="fab fa-apple text-2xl md:text-3xl"></i></div>
                                <div class="w-12 h-12 md:w-14 md:h-14 bg-white shadow-md rounded-xl flex items-center justify-center hover:text-green-500 hover:scale-110 transition-all cursor-pointer"><i class="fab fa-android text-2xl md:text-3xl"></i></div>
                                <div class="w-12 h-12 md:w-14 md:h-14 bg-white shadow-md rounded-xl flex items-center justify-center hover:text-blue-500 hover:scale-110 transition-all cursor-pointer"><i class="fab fa-google text-2xl md:text-3xl"></i></div>
                            </div>
                        </div>
                        <div class="order-1 md:order-2">
                            <div class="relative h-[300px] md:h-[450px] bg-white rounded-[2rem] md:rounded-[3rem] shadow-2xl border border-gray-100 p-6 md:p-8 overflow-hidden step-icon-bg flex items-center justify-center group hover:border-primary-200 transition-colors">
                                <div class="grid grid-cols-3 gap-4 md:gap-6 opacity-80 group-hover:scale-105 transition-transform duration-700">
                                    <div class="w-16 h-16 md:w-24 md:h-24 bg-white rounded-2xl md:rounded-3xl border border-gray-100 flex items-center justify-center shadow-lg animate-float" style="animation-delay: 0s"><i class="fab fa-apple text-3xl md:text-5xl text-gray-900"></i></div>
                                    <div class="w-16 h-16 md:w-24 md:h-24 bg-white rounded-2xl md:rounded-3xl border border-gray-100 flex items-center justify-center shadow-lg animate-float" style="animation-delay: 1s"><i class="fas fa-mobile text-3xl md:text-5xl text-blue-600"></i></div>
                                    <div class="w-16 h-16 md:w-24 md:h-24 bg-white rounded-2xl md:rounded-3xl border border-gray-100 flex items-center justify-center shadow-lg animate-float" style="animation-delay: 2s"><i class="fab fa-android text-3xl md:text-5xl text-green-500"></i></div>
                                    <div class="w-16 h-16 md:w-24 md:h-24 bg-white rounded-2xl md:rounded-3xl border border-gray-100 flex items-center justify-center shadow-lg animate-float" style="animation-delay: 1.5s"><i class="fas fa-bolt text-3xl md:text-5xl text-yellow-500"></i></div>
                                    <div class="w-16 h-16 md:w-24 md:h-24 bg-primary-600 rounded-2xl md:rounded-3xl flex items-center justify-center shadow-[0_10px_30px_rgba(57,73,253,0.4)] scale-110 z-10 group-hover:scale-125 transition-transform"><i class="fas fa-check text-3xl md:text-5xl text-white"></i></div>
                                    <div class="w-16 h-16 md:w-24 md:h-24 bg-white rounded-2xl md:rounded-3xl border border-gray-100 flex items-center justify-center shadow-lg animate-float" style="animation-delay: 0.5s"><i class="fas fa-microchip text-3xl md:text-5xl text-purple-500"></i></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- STEP 2: Select Model -->
                    <div class="grid md:grid-cols-2 gap-10 md:gap-16 items-center gs-reveal">
                        <div class="order-1">
                            <div class="relative h-[300px] md:h-[450px] bg-white rounded-[2rem] md:rounded-[3rem] shadow-2xl border border-gray-100 overflow-hidden flex flex-col group hover:border-primary-200 transition-colors">
                                <div class="bg-gray-50 p-4 md:p-5 border-b border-gray-200 flex items-center gap-3 md:gap-4">
                                    <div class="w-2.5 h-2.5 md:w-3.5 md:h-3.5 rounded-full bg-red-400"></div>
                                    <div class="w-2.5 h-2.5 md:w-3.5 md:h-3.5 rounded-full bg-yellow-400"></div>
                                    <div class="w-2.5 h-2.5 md:w-3.5 md:h-3.5 rounded-full bg-green-400"></div>
                                    <div class="flex-1 bg-white h-6 md:h-8 rounded-lg mx-2 md:mx-4 border border-gray-200 shadow-inner"></div>
                                </div>
                                <div class="p-6 md:p-8 space-y-4 md:space-y-5 relative h-full flex flex-col justify-center">
                                    <!-- Simulated List -->
                                    <div class="h-12 md:h-16 bg-gray-50 rounded-xl md:rounded-2xl w-full flex items-center px-4 md:px-6 border border-gray-100">
                                        <div class="w-8 h-8 md:w-10 md:h-10 bg-gray-200 rounded-full mr-3 md:mr-4 flex items-center justify-center text-gray-400 text-xs md:text-base"><i class="fas fa-mobile-screen"></i></div>
                                        <div class="h-2 md:h-3 bg-gray-200 rounded w-1/2"></div>
                                    </div>
                                    <div class="h-14 md:h-20 bg-primary-50 border border-primary-200 rounded-xl md:rounded-2xl w-full flex items-center px-4 md:px-6 gap-3 md:gap-4 shadow-lg transform translate-x-2 md:translate-x-4 transition-transform group-hover:translate-x-4 md:group-hover:translate-x-8">
                                        <div class="w-8 h-8 md:w-10 md:h-10 bg-primary-600 rounded-full flex items-center justify-center text-white shadow-md text-xs md:text-base"><i class="fas fa-check"></i></div>
                                        <div class="h-2.5 md:h-3.5 bg-gray-800 rounded w-1/2 opacity-80"></div>
                                    </div>
                                    <div class="h-12 md:h-16 bg-gray-50 rounded-xl md:rounded-2xl w-full flex items-center px-4 md:px-6 border border-gray-100">
                                        <div class="w-8 h-8 md:w-10 md:h-10 bg-gray-200 rounded-full mr-3 md:mr-4 flex items-center justify-center text-gray-400 text-xs md:text-base"><i class="fas fa-mobile-screen"></i></div>
                                        <div class="h-2 md:h-3 bg-gray-200 rounded w-1/2"></div>
                                    </div>
                                    <!-- Scan Line Effect -->
                                    <div class="absolute top-0 left-0 w-full h-[2px] bg-primary-500 shadow-[0_0_15px_rgba(57,73,253,1)] animate-[float_3s_linear_infinite]" style="top: 45%;"></div>
                                </div>
                            </div>
                        </div>
                        <div class="order-2 text-center md:text-left">
                            <div class="w-14 h-14 md:w-16 md:h-16 bg-white border border-gray-200 rounded-2xl flex items-center justify-center text-primary-600 text-xl md:text-2xl font-black mb-4 md:mb-6 shadow-lg transform rotate-3 mx-auto md:mx-0">02</div>
                            <h3 class="text-3xl sm:text-4xl md:text-5xl font-black mb-4 md:mb-6">Lock in Models.</h3>
                            <p class="text-base md:text-xl text-gray-500 leading-relaxed">
                                Pick the specific generations you want to analyze. Our database is updated weekly with the latest flagship releases.
                            </p>
                        </div>
                    </div>

                    <!-- STEP 3: Analyze -->
                    <div class="grid md:grid-cols-2 gap-10 md:gap-16 items-center gs-reveal">
                        <div class="order-2 md:order-1 text-center md:text-left">
                            <div class="w-14 h-14 md:w-16 md:h-16 bg-white border border-gray-200 rounded-2xl flex items-center justify-center text-primary-600 text-xl md:text-2xl font-black mb-4 md:mb-6 shadow-lg transform -rotate-3 mx-auto md:mx-0">03</div>
                            <h3 class="text-3xl sm:text-4xl md:text-5xl font-black mb-4 md:mb-6">Detailed Analysis.</h3>
                            <p class="text-base md:text-xl text-gray-500 leading-relaxed mb-6 md:mb-10">
                                Get a comprehensive breakdown. Refresh rates, battery capacity, camera arrays, and Antutu scores compared elegantly side-by-side.
                            </p>
                            <a href="compare.php" class="inline-flex items-center justify-center gap-3 px-8 py-4 md:px-10 md:py-5 bg-gray-900 text-white font-bold rounded-full hover:bg-primary-600 transition-all shadow-[0_10px_20px_rgba(0,0,0,0.2)] hover:shadow-[0_15px_30px_rgba(57,73,253,0.3)] transform hover:-translate-y-1 text-base md:text-lg group w-full sm:w-auto">
                                <span>START COMPARISON</span>
                                <i class="fas fa-arrow-right group-hover:translate-x-2 transition-transform"></i>
                            </a>
                        </div>
                        <div class="order-1 md:order-2">
                            <div class="relative h-[300px] md:h-[450px] bg-gray-900 rounded-[2rem] md:rounded-[3rem] shadow-2xl border border-gray-800 overflow-hidden flex items-center justify-center group">
                                <!-- Split Screen Visual -->
                                <div class="absolute inset-0 flex">
                                    <div class="w-1/2 h-full bg-gradient-to-br from-gray-800 to-black relative border-r border-gray-700 flex flex-col justify-end p-6 md:p-8">
                                        <div class="h-28 md:h-40 w-full bg-gray-700/50 rounded-xl md:rounded-2xl mb-3 md:mb-4 backdrop-blur-sm border border-gray-600 transition-all group-hover:h-32 md:group-hover:h-48 flex items-center justify-center"><i class="fab fa-apple text-3xl md:text-5xl text-gray-500"></i></div>
                                        <div class="h-3 md:h-5 w-3/4 bg-gray-600 rounded"></div>
                                        <div class="h-2 md:h-3 w-1/2 bg-gray-700 rounded mt-2"></div>
                                    </div>
                                    <div class="w-1/2 h-full bg-gradient-to-bl from-gray-800 to-black relative flex flex-col justify-end p-6 md:p-8">
                                        <div class="h-32 md:h-48 w-full bg-primary-600/20 border border-primary-500/50 rounded-xl md:rounded-2xl mb-3 md:mb-4 backdrop-blur-sm shadow-[0_0_30px_rgba(57,73,253,0.15)] transition-all group-hover:h-36 md:group-hover:h-56 group-hover:bg-primary-600/30 flex items-center justify-center"><i class="fab fa-android text-3xl md:text-5xl text-primary-400"></i></div>
                                        <div class="h-3 md:h-5 w-3/4 bg-primary-500/50 rounded"></div>
                                        <div class="h-2 md:h-3 w-1/2 bg-primary-700/50 rounded mt-2"></div>
                                    </div>
                                </div>
                                <div class="absolute z-10 w-16 h-16 md:w-24 md:h-24 bg-white rounded-full flex items-center justify-center text-xl md:text-3xl font-black shadow-[0_0_50px_rgba(0,0,0,0.5)] scale-100 group-hover:scale-110 transition-transform group-hover:text-primary-600 border-4 border-gray-100">VS</div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </section>


        <!-- ENVIRONMENTAL IMPACT SECTION -->
        <section class="py-20 md:py-28 bg-gradient-to-br from-green-900 to-[#0a1f11] text-white relative z-10 overflow-hidden">
            <!-- Decorative Leaves/Circles -->
            <div class="absolute -right-32 top-0 w-64 h-64 md:w-96 md:h-96 bg-green-500/20 rounded-full blur-[80px] md:blur-[100px] pointer-events-none"></div>
            <div class="absolute -left-32 bottom-0 w-64 h-64 md:w-96 md:h-96 bg-emerald-500/20 rounded-full blur-[80px] md:blur-[100px] pointer-events-none"></div>
            <div class="absolute inset-0 bg-grid-pattern opacity-10" style="filter: invert(1);"></div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-10 md:gap-16 items-center max-w-7xl mx-auto px-6 md:px-12 lg:px-24 relative z-10">
                <div class="gs-reveal text-center md:text-left">
                    <span class="inline-flex items-center justify-center md:justify-start gap-2 px-4 py-1.5 rounded-full bg-green-500/20 border border-green-400/30 text-green-400 font-bold uppercase tracking-widest text-xs md:text-sm mb-6 shadow-sm mx-auto md:mx-0">
                        <i class="fas fa-leaf"></i> Eco-Friendly Upgrades
                    </span>
                    <h2 class="text-4xl sm:text-5xl md:text-6xl lg:text-7xl font-black mb-6 md:mb-8 leading-tight">Trade-in. <br class="hidden md:block"><span class="text-green-400">Save the Planet.</span></h2>
                    <p class="text-green-50/80 text-base md:text-xl mb-8 md:mb-10 leading-relaxed text-left">
                        Electronic waste is the fastest-growing waste stream globally. By choosing to trade in your old device or purchase certified refurbished smartphones, you actively participate in reducing pollution and conserving precious natural resources.
                    </p>
                    <ul class="space-y-4 md:space-y-6 text-left">
                        <li class="flex items-start gap-3 md:gap-4">
                            <i class="fas fa-check-circle text-green-400 text-xl md:text-2xl mt-0.5 md:mt-1"></i>
                            <div>
                                <h4 class="font-bold text-base md:text-lg">Reduces Carbon Footprint</h4>
                                <p class="text-green-50/70 text-xs md:text-sm">Manufacturing a new smartphone accounts for 85% of its total carbon emissions in its lifetime.</p>
                            </div>
                        </li>
                        <li class="flex items-start gap-3 md:gap-4">
                            <i class="fas fa-check-circle text-green-400 text-xl md:text-2xl mt-0.5 md:mt-1"></i>
                            <div>
                                <h4 class="font-bold text-base md:text-lg">Prevents Toxic Leaks</h4>
                                <p class="text-green-50/70 text-xs md:text-sm">Properly recycling prevents lead, mercury, and battery acid from poisoning groundwater.</p>
                            </div>
                        </li>
                        <li class="flex items-start gap-3 md:gap-4">
                            <i class="fas fa-check-circle text-green-400 text-xl md:text-2xl mt-0.5 md:mt-1"></i>
                            <div>
                                <h4 class="font-bold text-base md:text-lg">Recycles Rare Earth Metals</h4>
                                <p class="text-green-50/70 text-xs md:text-sm">Reduces destructive mining practices for cobalt, tungsten, and lithium.</p>
                            </div>
                        </li>
                    </ul>
                </div>
                
                <div class="relative h-[400px] md:h-[600px] rounded-[2rem] md:rounded-[3rem] overflow-hidden shadow-2xl border-4 border-green-800/50 gs-reveal">
                    <img src="https://images.unsplash.com/photo-1542601906990-b4d3fb778b09?auto=format&fit=crop&w=800&q=80" alt="Protect Environment" class="w-full h-full object-cover opacity-90 transform hover:scale-105 transition-transform duration-700">
                    <div class="absolute inset-0 bg-gradient-to-t from-green-950 via-transparent to-transparent opacity-80"></div>
                    
                    <!-- Floating Stat -->
                    <div class="absolute bottom-4 left-4 right-4 md:bottom-8 md:left-8 md:right-8 bg-white/10 backdrop-blur-md p-4 md:p-6 rounded-xl md:rounded-2xl border border-white/20">
                        <div class="flex items-center justify-center md:justify-start gap-3 md:gap-4">
                            <div class="w-10 h-10 md:w-14 md:h-14 bg-green-500 text-white rounded-full flex items-center justify-center text-lg md:text-2xl shadow-lg">
                                <i class="fas fa-recycle"></i>
                            </div>
                            <div class="text-left">
                                <div class="text-2xl md:text-3xl font-black text-white counter" data-target="150000">0</div>
                                <div class="text-green-200 text-[10px] md:text-sm font-bold uppercase tracking-wider">Lbs of E-Waste Prevented</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>


        <!-- STATS / IMPACT SECTION -->
        <section class="py-16 md:py-20 bg-primary-600 text-white relative z-10 overflow-hidden">
            <div class="absolute inset-0 opacity-10 pointer-events-none" style="background-image: radial-gradient(circle at 2px 2px, white 2px, transparent 0); background-size: 40px 40px;"></div>
            
            <div class="max-w-7xl mx-auto px-6 md:px-12 lg:px-24 relative z-10">
                <div class="grid grid-cols-2 md:grid-cols-4 gap-6 md:gap-8 text-center divide-x-0 md:divide-x divide-y md:divide-y-0 divide-primary-400/50">
                    <div class="gs-reveal py-4 md:py-0 md:p-4 transform hover:scale-105 transition-transform">
                        <div class="text-4xl sm:text-5xl md:text-6xl font-black mb-2 md:mb-3 counter drop-shadow-lg" data-target="15000">0</div>
                        <div class="text-primary-100 font-bold uppercase tracking-widest text-[10px] md:text-sm">Active Users</div>
                    </div>
                    <div class="gs-reveal py-4 md:py-0 md:p-4 transform hover:scale-105 transition-transform">
                        <div class="text-4xl sm:text-5xl md:text-6xl font-black mb-2 md:mb-3 drop-shadow-lg"><span class="counter" data-target="98">0</span>%</div>
                        <div class="text-primary-100 font-bold uppercase tracking-widest text-[10px] md:text-sm">Satisfaction</div>
                    </div>
                    <div class="gs-reveal py-4 md:py-0 md:p-4 transform hover:scale-105 transition-transform border-t md:border-t-0 border-primary-400/50">
                        <div class="text-4xl sm:text-5xl md:text-6xl font-black mb-2 md:mb-3 counter drop-shadow-lg" data-target="42000">0</div>
                        <div class="text-primary-100 font-bold uppercase tracking-widest text-[10px] md:text-sm">Phones Traded</div>
                    </div>
                    <div class="gs-reveal py-4 md:py-0 md:p-4 transform hover:scale-105 transition-transform border-t md:border-t-0 border-primary-400/50">
                        <div class="text-4xl sm:text-5xl md:text-6xl font-black mb-2 md:mb-3 counter drop-shadow-lg" data-target="24">0</div>
                        <div class="text-primary-100 font-bold uppercase tracking-widest text-[10px] md:text-sm">Brands Supported</div>
                    </div>
                </div>
            </div>
        </section>


        <!-- CUSTOMER TESTIMONIALS -->
        <section class="py-20 md:py-24 bg-white relative z-10">
            <div class="max-w-7xl mx-auto px-6 md:px-12 lg:px-24">
                <div class="text-center mb-12 md:mb-16 gs-reveal">
                    <span class="text-primary-600 font-bold tracking-widest uppercase mb-3 md:mb-4 block text-sm">Real Reviews</span>
                    <h2 class="text-4xl sm:text-5xl md:text-6xl font-black text-gray-900 mb-4">Don't just take our word for it</h2>
                    <p class="text-gray-500 text-base md:text-lg">Join thousands of satisfied gadget upgraders.</p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-6 md:gap-8">
                    <!-- Review 1 -->
                    <div class="bg-gray-50 p-8 md:p-10 rounded-[2rem] shadow-sm border border-gray-100 gs-reveal hover:shadow-xl transition-shadow">
                        <div class="flex text-yellow-400 mb-4 md:mb-6 text-base md:text-lg">
                            <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i>
                        </div>
                        <p class="text-gray-700 text-base md:text-lg italic mb-6 md:mb-8 leading-relaxed">"GadgetGo's comparison tool is a lifesaver. I was torn between the S24 Ultra and the iPhone 15 Pro, and their specs breakdown made it so easy. Bought my device here too!"</p>
                        <div class="flex items-center gap-4 border-t border-gray-200 pt-5 md:pt-6">
                            <img src="https://images.unsplash.com/photo-1534528741775-53994a69daeb?ixlib=rb-1.2.1&auto=format&fit=crop&w=150&q=80" alt="Sarah J." class="w-12 h-12 md:w-14 md:h-14 rounded-full object-cover border-2 border-white shadow-sm">
                            <div>
                                <h4 class="font-bold text-gray-900 text-sm md:text-base">Sarah Jenkins</h4>
                                <span class="text-xs md:text-sm text-primary-600 font-medium"><i class="fas fa-check-circle"></i> Verified Buyer</span>
                            </div>
                        </div>
                    </div>

                    <!-- Review 2 -->
                    <div class="bg-gray-50 p-8 md:p-10 rounded-[2rem] shadow-sm border border-gray-100 gs-reveal delay-100 hover:shadow-xl transition-shadow">
                        <div class="flex text-yellow-400 mb-4 md:mb-6 text-base md:text-lg">
                            <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i>
                        </div>
                        <p class="text-gray-700 text-base md:text-lg italic mb-6 md:mb-8 leading-relaxed">"Selling my old phone was insanely fast. I filled out the form, got a quote higher than anywhere else, and the money was in my account the same day they picked it up."</p>
                        <div class="flex items-center gap-4 border-t border-gray-200 pt-5 md:pt-6">
                            <img src="https://images.unsplash.com/photo-1506794778202-cad84cf45f1d?ixlib=rb-1.2.1&auto=format&fit=crop&w=150&q=80" alt="Michael T." class="w-12 h-12 md:w-14 md:h-14 rounded-full object-cover border-2 border-white shadow-sm">
                            <div>
                                <h4 class="font-bold text-gray-900 text-sm md:text-base">Michael Torres</h4>
                                <span class="text-xs md:text-sm text-green-600 font-medium"><i class="fas fa-check-circle"></i> Verified Seller</span>
                            </div>
                        </div>
                    </div>

                    <!-- Review 3 -->
                    <div class="bg-gray-50 p-8 md:p-10 rounded-[2rem] shadow-sm border border-gray-100 gs-reveal delay-200 hover:shadow-xl transition-shadow">
                        <div class="flex text-yellow-400 mb-4 md:mb-6 text-base md:text-lg">
                            <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star-half-alt"></i>
                        </div>
                        <p class="text-gray-700 text-base md:text-lg italic mb-6 md:mb-8 leading-relaxed">"Incredible UI and very smooth checkout process. The 'Trending Devices' section actually has genuine flagship discounts unlike other marketplaces. Highly recommend."</p>
                        <div class="flex items-center gap-4 border-t border-gray-200 pt-5 md:pt-6">
                            <img src="https://images.unsplash.com/photo-1573496359142-b8d87734a5a2?ixlib=rb-1.2.1&auto=format&fit=crop&w=150&q=80" alt="Elena R." class="w-12 h-12 md:w-14 md:h-14 rounded-full object-cover border-2 border-white shadow-sm">
                            <div>
                                <h4 class="font-bold text-gray-900 text-sm md:text-base">Elena Rodriguez</h4>
                                <span class="text-xs md:text-sm text-primary-600 font-medium"><i class="fas fa-user-circle"></i> Tech Enthusiast</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>


        <!-- NEWSLETTER CTA -->
        <section class="py-20 md:py-24 bg-gray-900 text-white relative z-10 border-b border-gray-800 overflow-hidden">
            <!-- Decorative Backgrounds -->
            <div class="absolute -left-20 md:-left-32 -bottom-20 md:-bottom-32 w-[300px] md:w-[500px] h-[300px] md:h-[500px] bg-primary-600 rounded-full blur-[100px] md:blur-[150px] opacity-20 pointer-events-none"></div>
            <div class="absolute -right-20 md:-right-32 -top-20 md:-top-32 w-[300px] md:w-[500px] h-[300px] md:h-[500px] bg-indigo-600 rounded-full blur-[100px] md:blur-[150px] opacity-20 pointer-events-none"></div>

            <div class="max-w-4xl mx-auto px-6 text-center gs-reveal relative z-10">
                <div class="w-16 h-16 md:w-20 md:h-20 bg-gray-800 rounded-2xl flex items-center justify-center mx-auto mb-6 md:mb-8 shadow-inner border border-gray-700">
                    <i class="fas fa-envelope-open-text text-3xl md:text-4xl text-primary-400"></i>
                </div>
                <h2 class="text-4xl sm:text-5xl md:text-6xl font-black mb-4 md:mb-6">Stay in the Loop</h2>
                <p class="text-gray-400 mb-8 md:mb-10 text-base md:text-xl font-medium px-4">Get exclusive deals, tech news, and early access to drops directly in your inbox.</p>
                <form class="flex flex-col sm:flex-row gap-3 md:gap-4 max-w-2xl mx-auto w-full px-2">
                    <input type="email" placeholder="Enter your email address" class="flex-1 bg-gray-800/50 backdrop-blur-sm border border-gray-700 text-white px-6 md:px-8 py-4 md:py-5 rounded-full focus:outline-none focus:border-primary-500 focus:ring-1 focus:ring-primary-500 transition-all text-base md:text-lg shadow-inner w-full">
                    <button type="submit" class="px-8 md:px-10 py-4 md:py-5 bg-primary-600 hover:bg-primary-500 text-white font-bold text-base md:text-lg rounded-full transition-all shadow-[0_0_20px_rgba(57,73,253,0.4)] hover:shadow-[0_0_30px_rgba(57,73,253,0.6)] whitespace-nowrap hover:-translate-y-1 w-full sm:w-auto">
                        Subscribe Now
                    </button>
                </form>
            </div>
        </section>


        <!-- Footer Include -->
        <div class="bg-white relative z-10">
            <?php include 'footer.php'; ?>
        </div>

    </div>

    <!-- JAVASCRIPT LOGIC -->
    <script>
        // --- COUNTDOWN TIMER LOGIC ---
        const countDownDate = new Date().getTime() + (2 * 24 * 60 * 60 * 1000) + (14 * 60 * 60 * 1000) + (45 * 60 * 1000); // 2 days, 14 hours, 45 mins from load
        
        const updateTimer = () => {
            const now = new Date().getTime();
            const distance = countDownDate - now;

            if (distance < 0) return;

            const days = Math.floor(distance / (1000 * 60 * 60 * 24));
            const hours = Math.floor((distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
            const minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
            const seconds = Math.floor((distance % (1000 * 60)) / 1000);

            if(document.getElementById("days")) {
                document.getElementById("days").innerHTML = days.toString().padStart(2, '0');
                document.getElementById("hours").innerHTML = hours.toString().padStart(2, '0');
                document.getElementById("minutes").innerHTML = minutes.toString().padStart(2, '0');
                document.getElementById("seconds").innerHTML = seconds.toString().padStart(2, '0');
            }
        };
        setInterval(updateTimer, 1000);
        updateTimer();


        // --- CAROUSEL LOGIC ---
        const trackContainer = document.getElementById('deviceTrackContainer');
        const moveSlide = (direction) => {
             // responsive scroll step
             const isMobile = window.innerWidth < 768;
             const scrollStep = isMobile ? 290 : 360; 
             if(trackContainer) trackContainer.scrollBy({ left: direction * scrollStep, behavior: 'smooth' });
        };
        document.getElementById('prevDeviceD')?.addEventListener('click', () => moveSlide(-1));
        document.getElementById('nextDeviceD')?.addEventListener('click', () => moveSlide(1));
        document.getElementById('prevDeviceM')?.addEventListener('click', () => moveSlide(-1));
        document.getElementById('nextDeviceM')?.addEventListener('click', () => moveSlide(1));

        // --- BACK TO TOP LOGIC ---
        const backToTopBtn = document.getElementById('backToTopBtn');
        window.addEventListener('scroll', () => {
            if (window.scrollY > 500) {
                backToTopBtn.classList.add('visible');
            } else {
                backToTopBtn.classList.remove('visible');
            }
        });
        backToTopBtn.addEventListener('click', () => {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });

        // --- STATS COUNTER LOGIC ---
        const counters = document.querySelectorAll('.counter');
        let hasCounted = false;
        
        const runCounters = () => {
            counters.forEach(counter => {
                const target = +counter.getAttribute('data-target');
                const duration = 2000; // ms
                const increment = target / (duration / 16); // 60fps
                
                let current = 0;
                const updateCounter = () => {
                    current += increment;
                    if (current < target) {
                        counter.innerText = Math.ceil(current).toLocaleString();
                        requestAnimationFrame(updateCounter);
                    } else {
                        counter.innerText = target.toLocaleString() + (target > 1000 ? '+' : '');
                    }
                };
                updateCounter();
            });
        };

        const observer = new IntersectionObserver((entries) => {
            if (entries[0].isIntersecting && !hasCounted) {
                hasCounted = true;
                runCounters();
            }
        }, { threshold: 0.5 });
        
        if(counters.length > 0) {
            observer.observe(counters[0].parentElement.parentElement);
        }

        // --- 3D EXPERIENCE LOGIC ---
        const initExperience = () => {
            const container = document.getElementById('canvas-container');
            if(!container) return;
            
            const scene = new THREE.Scene();
            const camera = new THREE.PerspectiveCamera(45, window.innerWidth / window.innerHeight, 0.1, 100);
            camera.position.set(0, 0, 8); 

            const renderer = new THREE.WebGLRenderer({ alpha: true, antialias: true });
            renderer.setSize(window.innerWidth, window.innerHeight);
            renderer.setPixelRatio(window.devicePixelRatio);
            renderer.shadowMap.enabled = true;
            renderer.outputEncoding = THREE.sRGBEncoding;
            renderer.toneMapping = THREE.ACESFilmicToneMapping;
            renderer.toneMappingExposure = 1.0;
            container.appendChild(renderer.domElement);

            const ambient = new THREE.AmbientLight(0xffffff, 0.9); 
            scene.add(ambient);
            const dirLight = new THREE.DirectionalLight(0xffaa00, 1.8); 
            dirLight.position.set(5, 5, 5);
            scene.add(dirLight);
            const backLight = new THREE.DirectionalLight(0xffffff, 1.0); 
            backLight.position.set(-5, 0, -5);
            scene.add(backLight);

            const showcaseGroup = new THREE.Group();
            scene.add(showcaseGroup);

            let iphoneModel;
            let isDragging = false;
            let previousMousePosition = { x: 0, y: 0 };

            const loader = new THREE.GLTFLoader();

            // Load iPhone 17 Pro Max (Keep file name, context is 18)
            loader.load('iphone17promax.glb', function (gltf) {
                iphoneModel = gltf.scene;
                const isMobile = window.innerWidth < 768;
                const baseScale = isMobile ? 12 : 25; 
                iphoneModel.scale.set(baseScale, baseScale, baseScale); 
                iphoneModel.position.set(isMobile ? 0 : 2.5, isMobile ? 0.5 : -0.5, 0);
                iphoneModel.rotation.set(0.1, -0.5, 0);
                showcaseGroup.add(iphoneModel);

                setupScrollAnimation(baseScale);
                setupInteraction(); // Enable drag interaction
            });

            function setupScrollAnimation(baseScale) {
                gsap.registerPlugin(ScrollTrigger);
                
                // 1. Showcase Timeline (Top)
                const tl = gsap.timeline({
                    scrollTrigger: {
                        trigger: "#iphone-showcase-container",
                        start: "top top",
                        end: "bottom bottom",
                        scrub: 1, 
                    }
                });

                tl.to(showcaseGroup.rotation, { y: Math.PI * 0.5, x: 0.2, duration: 1 });
                tl.to(showcaseGroup.rotation, { y: Math.PI * 1.8, x: 0.3, duration: 1 });
                tl.to(showcaseGroup.rotation, { y: Math.PI * 2.5, x: 0, duration: 1 });
                // Fade out completely before hitting other Sections
                tl.to(showcaseGroup.position, { x: 8, opacity: 0, duration: 0.5 }); 
            }

            // --- INTERACTION LOGIC (Drag to Rotate) ---
            function setupInteraction() {
                const zone = document.getElementById('model-interaction-zone');
                if(!zone) return;
                
                // Mouse Events
                zone.addEventListener('mousedown', (e) => {
                    isDragging = true;
                    previousMousePosition = { x: e.clientX, y: e.clientY };
                });

                window.addEventListener('mousemove', (e) => {
                    if (!isDragging || !iphoneModel) return;
                    const deltaX = e.clientX - previousMousePosition.x;
                    const deltaY = e.clientY - previousMousePosition.y;
                    
                    iphoneModel.rotation.y += deltaX * 0.01;
                    iphoneModel.rotation.x += deltaY * 0.01;
                    
                    previousMousePosition = { x: e.clientX, y: e.clientY };
                });

                window.addEventListener('mouseup', () => { isDragging = false; });

                // Touch Events (Mobile)
                zone.addEventListener('touchstart', (e) => {
                    isDragging = true;
                    previousMousePosition = { x: e.touches[0].clientX, y: e.touches[0].clientY };
                });

                window.addEventListener('touchmove', (e) => {
                    if (!isDragging || !iphoneModel) return;
                    
                    const deltaX = e.touches[0].clientX - previousMousePosition.x;
                    iphoneModel.rotation.y += deltaX * 0.01;
                    
                    previousMousePosition = { x: e.touches[0].clientX, y: e.touches[0].clientY };
                });

                window.addEventListener('touchend', () => { isDragging = false; });
            }

            function animate() {
                requestAnimationFrame(animate);
                
                if(iphoneModel && !isDragging) {
                    iphoneModel.rotation.y += 0.005; 
                }
                
                renderer.render(scene, camera);
            }
            animate();

             gsap.utils.toArray('.gs-reveal').forEach(elem => {
                gsap.from(elem, {
                    scrollTrigger: { trigger: elem, start: "top 90%" },
                    y: 30, opacity: 0, duration: 1, ease: "power3.out"
                });
            });

            window.addEventListener('resize', () => {
                camera.aspect = window.innerWidth / window.innerHeight;
                camera.updateProjectionMatrix();
                renderer.setSize(window.innerWidth, window.innerHeight);
                
                // Adjust scale dynamically if passing mobile threshold
                if(iphoneModel) {
                     const isMobile = window.innerWidth < 768;
                     const baseScale = isMobile ? 12 : 25; 
                     iphoneModel.scale.set(baseScale, baseScale, baseScale);
                     iphoneModel.position.set(isMobile ? 0 : 2.5, isMobile ? 0.5 : -0.5, 0);
                }
            });
        };

        initExperience();
    </script>
</body>
</html>
<?php 
$conn->close(); 
?>