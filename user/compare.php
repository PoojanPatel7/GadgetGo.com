<?php
// --- UPDATED: Include new database connection file ---
require 'db.php';
include 'header.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Compare Devices - GadgetGo</title>
    <!-- External Libraries -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/choices.js/public/assets/styles/choices.min.css">
    
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                        heading: ['Poppins', 'sans-serif'],
                    },
                    colors: {
                        brand: {
                            50: '#eff6ff',
                            100: '#dbeafe',
                            400: '#60a5fa',
                            500: '#3b82f6',
                            600: '#2563eb',
                            700: '#1d4ed8',
                            900: '#1e3a8a',
                        }
                    },
                    boxShadow: {
                        'right-sm': '4px 0 6px -2px rgba(0, 0, 0, 0.05)',
                        'floating': '0 10px 40px -10px rgba(0,0,0,0.08)',
                    }
                }
            }
        }
    </script>

    <style>
        body {
            background-color: #f8fafc; 
            color: #0f172a; 
            overflow-x: hidden;
        }

        /* Smooth Horizontal Scrollbar */
        .hide-scrollbar::-webkit-scrollbar {
            height: 8px;
        }
        .hide-scrollbar::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 8px;
            margin: 0 16px;
        }
        .hide-scrollbar::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 8px;
            border: 2px solid #f1f5f9;
        }
        .hide-scrollbar::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }

        /* Choices.js Modern Styling */
        .choices[data-type*="select-one"] .choices__inner {
            background-color: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 0.75rem;
            padding: 0.5rem 1rem;
            min-height: 48px;
            font-size: 0.875rem;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
        }
        .choices.is-focused .choices__inner {
            border-color: #3b82f6;
            box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.1);
        }
        .choices__list--dropdown {
            border: 1px solid #e2e8f0;
            border-radius: 0.75rem;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1);
            z-index: 50 !important;
            padding: 4px;
        }
        .choices__item--selectable {
            border-radius: 0.5rem;
            margin-bottom: 2px;
        }
        .choices__item--selectable.is-highlighted {
            background-color: #f0fdf4;
            color: #166534;
        }
        
        .image-slider { touch-action: pan-y pinch-zoom; }
        
        /* Sticky Header Shadow toggle */
        .is-pinned {
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.05);
            border-bottom: 1px solid #e2e8f0;
        }
        
        /* Mobile Sticky Column Magic */
        .sticky-col {
            position: sticky;
            left: 0;
            z-index: 20;
        }
        .sticky-col::after {
            content: '';
            position: absolute;
            top: 0;
            right: -5px;
            width: 5px;
            height: 100%;
            background: linear-gradient(to right, rgba(0,0,0,0.05), transparent);
            pointer-events: none;
        }
    </style>
</head>
<body class="min-h-screen flex flex-col font-sans antialiased">

    <!-- Main Container -->
    <main class="flex-grow container mx-auto px-4 sm:px-6 py-8 lg:py-12 max-w-[1400px]">
        
        <!-- Header Section -->
        <div class="text-center mb-10 md:mb-14">
            <span class="inline-block py-1 px-3 rounded-full bg-brand-50 text-brand-600 text-sm font-semibold tracking-wider mb-3 border border-brand-100 uppercase">Device Showdown</span>
            <h1 class="font-heading text-3xl md:text-5xl lg:text-6xl font-extrabold text-slate-900 mb-4 tracking-tight">
                Compare Smartphones
            </h1>
            <p class="text-slate-500 max-w-2xl mx-auto text-base md:text-lg leading-relaxed">
                Select up to three devices to evaluate their specifications, camera capabilities, and performance side-by-side.
            </p>
        </div>

        <!-- Selection Form Card -->
        <div class="bg-white rounded-3xl shadow-floating border border-slate-100 p-5 md:p-8 lg:p-10 mb-12 lg:mb-16">
            
            <div id="errorMessage" class="hidden bg-red-50 text-red-600 text-sm p-4 rounded-xl mb-6 text-center border border-red-100 flex items-center justify-center gap-2 font-medium">
                <i class="fas fa-exclamation-circle"></i> Please select at least two different devices to compare.
            </div>

            <form method="GET" action="" id="compareForm">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 lg:gap-8 relative">
                    
                    <!-- Device 1 -->
                    <div class="relative bg-slate-50/50 rounded-2xl p-5 md:p-6 border border-slate-200 transition-all hover:border-brand-300 hover:bg-white hover:shadow-lg group z-30">
                        <div class="flex items-center gap-3 mb-5">
                            <div class="bg-gradient-to-br from-brand-500 to-brand-600 text-white w-8 h-8 rounded-full flex items-center justify-center font-bold shadow-md shadow-brand-500/30">1</div>
                            <h3 class="font-heading font-bold text-lg text-slate-800">First Device</h3>
                        </div>
                        <div class="space-y-4">
                            <div>
                                <label for="brand1" class="block text-[11px] font-bold text-slate-400 uppercase tracking-widest mb-1.5 ml-1">Brand</label>
                                <select name="brand1" id="brand1" required>
                                    <option value="">Select Brand</option>
                                    <?php
                                    $brand_query = "SELECT DISTINCT brand FROM device ORDER BY brand";
                                    $brand_result = $conn->query($brand_query);
                                    while ($brand_row = $brand_result->fetch_assoc()) {
                                        $selected = (isset($_GET['brand1']) && $_GET['brand1'] === $brand_row['brand']) ? 'selected' : '';
                                        echo "<option value='" . htmlspecialchars($brand_row['brand']) . "' $selected>" . htmlspecialchars($brand_row['brand']) . "</option>";
                                    }
                                    ?>
                                </select>
                            </div>
                            <div>
                                <label for="device1" class="block text-[11px] font-bold text-slate-400 uppercase tracking-widest mb-1.5 ml-1">Model</label>
                                <select name="device1" id="device1" required>
                                    <option value="">Select Model</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- VS Badge (Desktop) -->
                    <div class="hidden lg:flex absolute top-1/2 left-1/3 -translate-x-1/2 -translate-y-1/2 z-40 bg-white shadow-xl border border-slate-100 text-brand-600 text-xs font-black rounded-full w-10 h-10 items-center justify-center">VS</div>

                    <!-- Device 2 -->
                    <div class="relative bg-slate-50/50 rounded-2xl p-5 md:p-6 border border-slate-200 transition-all hover:border-brand-300 hover:bg-white hover:shadow-lg group z-20">
                        <div class="flex items-center gap-3 mb-5">
                            <div class="bg-gradient-to-br from-brand-500 to-brand-600 text-white w-8 h-8 rounded-full flex items-center justify-center font-bold shadow-md shadow-brand-500/30">2</div>
                            <h3 class="font-heading font-bold text-lg text-slate-800">Second Device</h3>
                        </div>
                        <div class="space-y-4">
                            <div>
                                <label for="brand2" class="block text-[11px] font-bold text-slate-400 uppercase tracking-widest mb-1.5 ml-1">Brand</label>
                                <select name="brand2" id="brand2" required>
                                    <option value="">Select Brand</option>
                                    <?php
                                    $brand_result->data_seek(0);
                                    while ($brand_row = $brand_result->fetch_assoc()) {
                                        $selected = (isset($_GET['brand2']) && $_GET['brand2'] === $brand_row['brand']) ? 'selected' : '';
                                        echo "<option value='" . htmlspecialchars($brand_row['brand']) . "' $selected>" . htmlspecialchars($brand_row['brand']) . "</option>";
                                    }
                                    ?>
                                </select>
                            </div>
                            <div>
                                <label for="device2" class="block text-[11px] font-bold text-slate-400 uppercase tracking-widest mb-1.5 ml-1">Model</label>
                                <select name="device2" id="device2" required>
                                    <option value="">Select Model</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <!-- VS Badge (Desktop) -->
                    <div class="hidden lg:flex absolute top-1/2 left-2/3 -translate-x-1/2 -translate-y-1/2 z-40 bg-white shadow-xl border border-slate-100 text-brand-600 text-xs font-black rounded-full w-10 h-10 items-center justify-center">VS</div>

                    <!-- Device 3 (Optional) -->
                    <div class="relative bg-slate-50/50 rounded-2xl p-5 md:p-6 border border-slate-200 transition-all hover:border-slate-300 hover:bg-white hover:shadow-lg group z-10">
                        <div class="flex items-center gap-3 mb-5">
                            <div class="bg-slate-200 text-slate-600 w-8 h-8 rounded-full flex items-center justify-center font-bold">3</div>
                            <h3 class="font-heading font-bold text-lg text-slate-800">Third Device <span class="text-xs font-medium text-slate-400 ml-1 py-0.5 px-2 bg-slate-100 rounded-md">Optional</span></h3>
                        </div>
                        <div class="space-y-4">
                            <div>
                                <label for="brand3" class="block text-[11px] font-bold text-slate-400 uppercase tracking-widest mb-1.5 ml-1">Brand</label>
                                <select name="brand3" id="brand3">
                                    <option value="">Select Brand</option>
                                    <?php
                                    $brand_result->data_seek(0);
                                    while ($brand_row = $brand_result->fetch_assoc()) {
                                        $selected = (isset($_GET['brand3']) && $_GET['brand3'] === $brand_row['brand']) ? 'selected' : '';
                                        echo "<option value='" . htmlspecialchars($brand_row['brand']) . "' $selected>" . htmlspecialchars($brand_row['brand']) . "</option>";
                                    }
                                    $brand_result->close();
                                    ?>
                                </select>
                            </div>
                            <div>
                                <label for="device3" class="block text-[11px] font-bold text-slate-400 uppercase tracking-widest mb-1.5 ml-1">Model</label>
                                <select name="device3" id="device3">
                                    <option value="">Select Model</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Submit Area -->
                <div class="mt-8 md:mt-10 flex flex-col items-center">
                    <div id="compareSpinner" class="hidden mb-4 border-4 border-slate-100 border-t-brand-600 rounded-full w-8 h-8 animate-spin"></div>
                    <button type="submit" id="compareBtn" class="bg-gradient-to-r from-brand-600 to-brand-500 hover:from-brand-700 hover:to-brand-600 text-white font-bold py-4 px-10 rounded-xl transition-all duration-300 shadow-lg shadow-brand-500/30 focus:outline-none focus:ring-4 focus:ring-brand-200 transform hover:-translate-y-1 w-full sm:w-auto text-lg flex items-center justify-center gap-3">
                        <i class="fas fa-bolt"></i> Compare Now
                    </button>
                </div>
            </form>
        </div>

        <!-- Comparison Results Area -->
        <?php
        if (isset($_GET['device1']) && isset($_GET['device2'])) {
            $device_ids = [intval($_GET['device1']), intval($_GET['device2'])];
            $devices = [];
            $device_images = [];
            $scores = [];
            
            if (isset($_GET['device3']) && !empty($_GET['device3'])) {
                $device_ids[] = intval($_GET['device3']);
            }
            $num_devices = count($device_ids);

            // Fetch Devices Data
            foreach ($device_ids as $index => $device_id) {
                $stmt = $conn->prepare("SELECT brand, model_name FROM device WHERE device_id = ?");
                $stmt->bind_param("i", $device_id);
                $stmt->execute();
                $devices[] = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                $stmt = $conn->prepare("SELECT image_name, image_data FROM images WHERE device_id = ?");
                $stmt->bind_param("i", $device_id);
                $stmt->execute();
                $device_images[$device_id] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $stmt->close();

                $stmt = $conn->prepare("SELECT * FROM device_scores WHERE device_id = ?");
                $stmt->bind_param("i", $device_id);
                $stmt->execute();
                $scores[$index] = $stmt->get_result()->fetch_assoc();
                $stmt->close();
            }

            // Fetch Specs
            $tables = ['battery', 'camera', 'design', 'display', 'general', 'key_specs', 'multimedia', 'network_connectivity', 'performance', 'sensors', 'storage'];
            $specs_data = [];

            foreach ($device_ids as $index => $device_id) {
                foreach ($tables as $table) {
                    $stmt = $conn->prepare("SELECT * FROM $table WHERE device_id = ?");
                    $stmt->bind_param("i", $device_id);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    $specs_data[$table][$index] = $result->num_rows > 0 ? $result->fetch_assoc() : [];
                    $stmt->close();
                }
            }

            // Mobile-first Grid Template: 
            // - Fixed first column (110px mobile, 160px desktop)
            // - Device columns (min 160px mobile, 250px desktop)
            $gridStyle = "grid-template-columns: minmax(110px, 160px) repeat({$num_devices}, minmax(160px, 280px));";
            ?>

            <div class="bg-white rounded-3xl shadow-floating border border-slate-200 overflow-hidden relative">
                
                <!-- Horizontal Scroll Wrapper -->
                <div class="w-full overflow-x-auto hide-scrollbar pb-4" id="compareContainer">
                    <div class="min-w-max"> <!-- Allows flexible expansion without strict pixel limits -->

                        <!-- STICKY HEADER ROW -->
                        <div id="stickyHeader" class="sticky top-0 z-[60] bg-white/95 backdrop-blur-md transition-all duration-200 border-b border-slate-200">
                            <div class="grid" style="<?php echo $gridStyle; ?>">
                                
                                <!-- Sticky Top-Left Cell -->
                                <div class="p-3 md:p-5 flex items-center justify-center border-r border-slate-200 sticky-col bg-white/95 backdrop-blur-md z-[70]">
                                    <span class="text-[10px] md:text-xs font-bold text-slate-400 uppercase tracking-widest text-center">Feature<br/>Overview</span>
                                </div>

                                <!-- Device Headers -->
                                <?php foreach ($devices as $index => $device): 
                                    $device_id = $device_ids[$index];
                                    $final_score = $scores[$index]['final_score'] ?? 0;
                                    $score_color = $final_score >= 80 ? 'text-green-600' : ($final_score >= 60 ? 'text-yellow-600' : 'text-red-600');
                                    $score_bg = $final_score >= 80 ? 'bg-gradient-to-r from-green-400 to-green-500' : ($final_score >= 60 ? 'bg-gradient-to-r from-yellow-400 to-yellow-500' : 'bg-gradient-to-r from-red-400 to-red-500');
                                ?>
                                <div class="p-4 md:p-6 flex flex-col items-center border-r border-slate-100 last:border-0 relative bg-white/50">
                                    
                                    <!-- Image Slider -->
                                    <div class="image-slider w-full h-32 md:h-48 relative overflow-hidden bg-slate-50 rounded-xl mb-4 md:mb-5 flex items-center justify-center group border border-slate-100" data-current-index="0">
                                        <div class="slider-images flex w-full h-full transition-transform duration-300 ease-out">
                                            <?php 
                                            $images = $device_images[$device_id] ?? [];
                                            if (!empty($images)): 
                                                foreach ($images as $img): ?>
                                                    <img src="data:image/jpeg;base64,<?php echo base64_encode($img['image_data']); ?>" 
                                                         alt="<?php echo htmlspecialchars($img['image_name']); ?>" 
                                                         class="w-full h-full object-contain flex-shrink-0 p-3 md:p-4 mix-blend-multiply">
                                                <?php endforeach; 
                                            else: ?>
                                                <img src="https://placehold.co/400x400/f8fafc/94a3b8?text=No+Image" alt="No Image" class="w-full h-full object-contain p-4 mix-blend-multiply">
                                            <?php endif; ?>
                                        </div>
                                        
                                        <!-- Slider Controls -->
                                        <?php if (count($images) > 1): ?>
                                            <div class="absolute inset-x-0 top-1/2 -translate-y-1/2 flex justify-between px-2 opacity-100 md:opacity-0 group-hover:opacity-100 transition-opacity">
                                                <button class="prev w-6 h-6 md:w-8 md:h-8 rounded-full bg-white/90 text-slate-800 shadow flex items-center justify-center hover:bg-white disabled:opacity-30 disabled:cursor-not-allowed transition-all" onclick="changeSlide(event, this, -1)" aria-label="Previous"><i class="fas fa-chevron-left text-[10px] md:text-xs"></i></button>
                                                <button class="next w-6 h-6 md:w-8 md:h-8 rounded-full bg-white/90 text-slate-800 shadow flex items-center justify-center hover:bg-white disabled:opacity-30 disabled:cursor-not-allowed transition-all" onclick="changeSlide(event, this, 1)" aria-label="Next"><i class="fas fa-chevron-right text-[10px] md:text-xs"></i></button>
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Name & Overall Score -->
                                    <div class="text-center w-full flex-grow flex flex-col justify-between">
                                        <span class="text-[10px] md:text-xs font-bold text-brand-600 uppercase tracking-wide mb-1 block"><?php echo htmlspecialchars($device['brand']); ?></span>
                                        <h3 class="font-heading font-extrabold text-sm md:text-lg text-slate-900 leading-tight mb-3">
                                            <?php echo htmlspecialchars($device['model_name']); ?>
                                        </h3>
                                        
                                        <div class="w-full mt-auto">
                                            <div class="flex justify-between items-center text-[10px] md:text-xs font-bold mb-1.5 <?php echo $score_color; ?>">
                                                <span class="uppercase tracking-wider">Score</span>
                                                <span class="text-xs md:text-sm"><?php echo round($final_score); ?>%</span>
                                            </div>
                                            <div class="w-full bg-slate-100 rounded-full h-2 md:h-2.5 shadow-inner">
                                                <div class="<?php echo $score_bg; ?> h-full rounded-full transition-all duration-1000 ease-out relative overflow-hidden" style="width: <?php echo $final_score; ?>%">
                                                    <div class="absolute inset-0 bg-white/20" style="background-image: linear-gradient(45deg, rgba(255,255,255,.15) 25%, transparent 25%, transparent 50%, rgba(255,255,255,.15) 50%, rgba(255,255,255,.15) 75%, transparent 75%, transparent); background-size: 1rem 1rem;"></div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- SPECIFICATIONS BODY -->
                        <div class="divide-y divide-slate-100">
                            <?php 
                            foreach ($tables as $table): 
                                $has_data = false;
                                for ($i=0; $i<$num_devices; $i++) {
                                    if (!empty($specs_data[$table][$i])) $has_data = true;
                                }
                                
                                if ($has_data):
                                    $all_fields = [];
                                    for ($i=0; $i<$num_devices; $i++) {
                                        if(isset($specs_data[$table][$i])) {
                                            $all_fields = array_merge($all_fields, array_keys($specs_data[$table][$i]));
                                        }
                                    }
                                    $fields = array_unique($all_fields);
                            ?>
                                
                                <!-- Category Title Row -->
                                <div class="bg-slate-50 border-y border-slate-200">
                                    <div class="grid items-stretch" style="<?php echo $gridStyle; ?>">
                                        
                                        <!-- Sticky Category Title -->
                                        <div class="p-3 md:p-4 pl-4 md:pl-6 font-bold text-slate-900 text-[11px] md:text-sm uppercase tracking-wider sticky-col bg-slate-50 z-20 flex items-center">
                                            <?php echo str_replace('_', ' ', $table); ?>
                                        </div>
                                        
                                        <!-- Category Scores -->
                                        <?php 
                                        $score_key = ($table === 'network_connectivity') ? 'network_score' : $table . '_score';
                                        foreach (range(0, $num_devices - 1) as $index): 
                                            $cat_score = $scores[$index][$score_key] ?? 0;
                                            $cat_color = $cat_score >= 80 ? 'text-green-700 bg-green-50 border-green-200' : ($cat_score >= 60 ? 'text-yellow-700 bg-yellow-50 border-yellow-200' : 'text-red-700 bg-red-50 border-red-200');
                                        ?>
                                            <div class="p-3 border-l border-slate-200/50 flex items-center justify-center">
                                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-[10px] md:text-xs font-bold border <?php echo $cat_color; ?>">
                                                    <i class="fas fa-star text-[9px] md:text-[10px]"></i> <?php echo round($cat_score); ?>%
                                                </span>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <!-- Specification Rows -->
                                <?php foreach ($fields as $key): 
                                    if ($key !== 'device_id' && strpos($key, '_id') === false): ?>
                                    <div class="grid hover:bg-brand-50/40 transition-colors group" style="<?php echo $gridStyle; ?>">
                                        
                                        <!-- Sticky Label -->
                                        <div class="p-3 md:p-4 pl-4 md:pl-6 border-r border-slate-100 flex items-center text-[11px] md:text-sm font-semibold text-slate-500 leading-snug sticky-col bg-white group-hover:bg-brand-50/40 transition-colors z-20">
                                            <?php echo ucfirst(str_replace('_', ' ', $key)); ?>
                                        </div>
                                        
                                        <!-- Values -->
                                        <?php foreach (range(0, $num_devices - 1) as $index): 
                                            $value = $specs_data[$table][$index][$key] ?? '-';
                                            $value = $value == '1' ? 'Yes <i class="fas fa-check-circle text-green-500 ml-1"></i>' : ($value == '0' ? 'No <i class="fas fa-times-circle text-slate-300 ml-1"></i>' : htmlspecialchars($value));
                                            if($value == '') $value = '-';
                                        ?>
                                            <div class="p-3 md:p-4 border-r border-slate-100 last:border-0 text-[11px] md:text-sm text-slate-800 flex items-center leading-relaxed font-medium">
                                                <?php echo $value; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; endforeach; ?>
                                
                            <?php endif; endforeach; ?>
                        </div> <!-- End Specs Body -->

                    </div> <!-- End min-w wrapper -->
                </div> <!-- End x-auto scroller -->
            </div>
            
            <div class="flex items-center justify-center gap-2 mt-6 text-slate-400 bg-white py-2 px-4 rounded-full w-max mx-auto shadow-sm border border-slate-100">
                <i class="fas fa-arrows-alt-h animate-pulse"></i>
                <span class="text-xs font-medium uppercase tracking-wider">Swipe to view more</span>
            </div>
        <?php } ?>
    </main>

    <?php include 'footer.php'; ?>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/choices.js/public/assets/scripts/choices.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            
            // --- Sticky Header Shadow Toggle ---
            const stickyHeader = document.getElementById('stickyHeader');
            const compareContainer = document.getElementById('compareContainer');
            
            if (stickyHeader && compareContainer) {
                window.addEventListener('scroll', () => {
                    if (window.scrollY > compareContainer.offsetTop - 10) {
                        stickyHeader.classList.add('is-pinned');
                    } else {
                        stickyHeader.classList.remove('is-pinned');
                    }
                });
            }

            // --- Choices.js Initialization ---
            const compareForm = document.getElementById('compareForm');
            const compareBtn = document.getElementById('compareBtn');
            const compareSpinner = document.getElementById('compareSpinner');
            const errorMessage = document.getElementById('errorMessage');

            const isMobile = window.innerWidth <= 768;

            const choicesConfig = {
                searchEnabled: !isMobile, // Disable search on mobile for native-like feel
                shouldSort: false,
                itemSelectText: '',
                placeholderValue: 'Select...',
                searchPlaceholderValue: 'Search...',
                position: 'bottom'
            };

            const brand1Choices = new Choices('#brand1', choicesConfig);
            const device1Choices = new Choices('#device1', choicesConfig);
            const brand2Choices = new Choices('#brand2', choicesConfig);
            const device2Choices = new Choices('#device2', choicesConfig);
            const brand3Choices = new Choices('#brand3', choicesConfig);
            const device3Choices = new Choices('#device3', choicesConfig);

            // --- AJAX Model Population ---
            function populateModels(brandChoices, deviceChoices, brandValue, selectedDeviceId) {
                deviceChoices.clearStore();
                deviceChoices.setChoices([{ value: '', label: 'Select Model', disabled: true }], 'value', 'label', true);

                if (brandValue) {
                    deviceChoices.disable();
                    fetch(`get_devices.php?brand=${encodeURIComponent(brandValue)}`)
                        .then(response => {
                            if (!response.ok) throw new Error('Network error');
                            return response.json();
                        })
                        .then(data => {
                            const choices = data.map(device => ({
                                value: device.device_id,
                                label: device.model_name,
                                selected: device.device_id == selectedDeviceId
                            }));
                            deviceChoices.setChoices(choices, 'value', 'label', false);
                            deviceChoices.enable();
                        })
                        .catch(error => {
                            console.error('Error fetching models:', error);
                            deviceChoices.enable();
                        });
                }
            }

            // Event Listeners for Brand Change
            document.getElementById('brand1').addEventListener('change', function() {
                populateModels(brand1Choices, device1Choices, this.value, null);
            });
            document.getElementById('brand2').addEventListener('change', function() {
                populateModels(brand2Choices, device2Choices, this.value, null);
            });
            document.getElementById('brand3').addEventListener('change', function() {
                populateModels(brand3Choices, device3Choices, this.value, null);
            });

            // Pre-populate if values exist in URL
            const initialDeviceId1 = '<?php echo isset($_GET['device1']) ? $_GET['device1'] : ''; ?>';
            const initialDeviceId2 = '<?php echo isset($_GET['device2']) ? $_GET['device2'] : ''; ?>';
            const initialDeviceId3 = '<?php echo isset($_GET['device3']) ? $_GET['device3'] : ''; ?>';

            if (brand1Choices.getValue(true)) populateModels(brand1Choices, device1Choices, brand1Choices.getValue(true), initialDeviceId1);
            if (brand2Choices.getValue(true)) populateModels(brand2Choices, device2Choices, brand2Choices.getValue(true), initialDeviceId2);
            if (brand3Choices.getValue(true)) populateModels(brand3Choices, device3Choices, brand3Choices.getValue(true), initialDeviceId3);

            // --- Form Validation ---
            compareForm.addEventListener('submit', function(e) {
                const device1 = device1Choices.getValue(true);
                const device2 = device2Choices.getValue(true);
                const device3 = device3Choices.getValue(true);

                if (!device1 || !device2 || (device1 === device2) || (device3 && (device3 === device1 || device3 === device2))) {
                    e.preventDefault();
                    errorMessage.classList.remove('hidden');
                    errorMessage.classList.add('flex');
                    setTimeout(() => { 
                        errorMessage.classList.add('hidden');
                        errorMessage.classList.remove('flex');
                    }, 5000);
                    return;
                }

                compareSpinner.classList.remove('hidden');
                const icon = compareBtn.querySelector('i');
                if(icon) icon.className = 'fas fa-circle-notch animate-spin';
                compareBtn.classList.add('opacity-80', 'cursor-wait');
                compareBtn.disabled = true;
            });

            // --- Image Slider Setup ---
            document.querySelectorAll('.image-slider').forEach(slider => {
                const images = slider.querySelectorAll('img');
                if (images.length <= 1) return;
                
                const prevButton = slider.querySelector('.prev');
                const nextButton = slider.querySelector('.next');
                
                function updateSlider(currentIndex) {
                    const sliderImages = slider.querySelector('.slider-images');
                    sliderImages.style.transform = `translateX(-${currentIndex * 100}%)`;
                    if(prevButton) prevButton.disabled = currentIndex === 0;
                    if(nextButton) nextButton.disabled = currentIndex === images.length - 1;
                }
                updateSlider(0);

                // Touch / Swipe logic for images
                let touchStartX = 0;
                let touchEndX = 0;
                slider.addEventListener('touchstart', e => { touchStartX = e.changedTouches[0].screenX; }, {passive: true});
                slider.addEventListener('touchend', e => {
                    touchEndX = e.changedTouches[0].screenX;
                    handleSwipe(slider, touchStartX, touchEndX);
                }, {passive: true});
            });
        });

        // --- Global Slider Function ---
        function changeSlide(event, button, direction) {
            event.preventDefault();
            event.stopPropagation();
            const slider = button.closest('.image-slider');
            const images = slider.querySelectorAll('img');
            let currentIndex = parseInt(slider.dataset.currentIndex || 0);
            
            currentIndex += direction;
            if (currentIndex < 0) currentIndex = 0;
            if (currentIndex >= images.length) currentIndex = images.length - 1;
            
            slider.dataset.currentIndex = currentIndex;
            slider.querySelector('.slider-images').style.transform = `translateX(-${currentIndex * 100}%)`;
            slider.querySelector('.prev').disabled = currentIndex === 0;
            slider.querySelector('.next').disabled = currentIndex === images.length - 1;
        }

        function handleSwipe(slider, startX, endX) {
            const threshold = 40;
            if (endX < startX - threshold) { // Swipe Left (Next)
                const nextBtn = slider.querySelector('.next');
                if(nextBtn && !nextBtn.disabled) nextBtn.click();
            }
            if (endX > startX + threshold) { // Swipe Right (Prev)
                const prevBtn = slider.querySelector('.prev');
                if(prevBtn && !prevBtn.disabled) prevBtn.click();
            }
        }
    </script>
</body>
</html>