<?php
// -------------------------------------------------------------------------
// 1. PHP LOGIC & DATABASE
// -------------------------------------------------------------------------

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect to login if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

require_once 'db.php';

$user_id = (int)$_SESSION['user_id'];

// Fetch User Info
$stmt = $conn->prepare("SELECT u_name, email, city, phone_no FROM user WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user_info = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Set variables (Default to empty string if null)
$u_name = $user_info['u_name'] ?? 'User';
$email = $user_info['email'] ?? ''; // This will be read-only
$city = $user_info['city'] ?? '';
$phone_no = $user_info['phone_no'] ?? '';

// Handle Form Submission
$edit_msg = $edit_error = "";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $new_u_name = trim($_POST['u_name']);
    $new_city = trim($_POST['city']);
    $new_phone_no = trim($_POST['phone_no']);
    // We do NOT get email from POST because it is disabled/read-only

    // 1. Validation: Username Length
    if (strlen($new_u_name) < 6) {
        $edit_error = "Username must be at least 6 characters long.";
    } 
    // 2. Validation: Phone Format
    elseif (!preg_match('/^\d{10}$/', $new_phone_no)) {
        $edit_error = "Phone number must be exactly 10 digits.";
    } 
    else {
        // 3. Check Username Duplicate (if changed)
        if ($new_u_name !== $u_name) {
            $stmt = $conn->prepare("SELECT user_id FROM user WHERE u_name = ? AND user_id != ?");
            $stmt->bind_param("si", $new_u_name, $user_id);
            $stmt->execute();
            if ($stmt->get_result()->num_rows > 0) $edit_error = "Username already exists.";
            $stmt->close();
        }

        // 4. Update Database (Excluding Email)
        if (empty($edit_error)) {
            $stmt = $conn->prepare("UPDATE user SET u_name = ?, city = ?, phone_no = ? WHERE user_id = ?");
            $stmt->bind_param("sssi", $new_u_name, $new_city, $new_phone_no, $user_id);
            
            if ($stmt->execute()) {
                $edit_msg = "Profile updated successfully.";
                
                // Update local variables
                $u_name = $new_u_name;
                $city = $new_city;
                $phone_no = $new_phone_no;

                // ---------------------------------------------------------
                // SEND EMAIL NOTIFICATION
                // ---------------------------------------------------------
                $to = $email;
                $subject = "Security Alert: Profile Updated - GadgetGo";
                $message = "Hello $u_name,\n\n";
                $message .= "This is a notification that your profile details (Username, Phone, or City) were successfully updated on GadgetGo.\n\n";
                $message .= "Time: " . date('Y-m-d H:i:s') . "\n";
                $message .= "If you did not make these changes, please contact support immediately.\n\n";
                $message .= "Regards,\nThe GadgetGo Team";
                
                $headers = "From: no-reply@gadgetgo.com\r\n";
                $headers .= "Reply-To: support@gadgetgo.com\r\n";
                $headers .= "X-Mailer: PHP/" . phpversion();

                // Note: This requires a configured mail server (like Postfix or Sendmail) 
                // or SMTP configuration in php.ini to work on localhost.
                @mail($to, $subject, $message, $headers); 

            } else {
                $edit_error = "Failed to update profile.";
            }
            $stmt->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Profile - GadgetGo</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { 
            font-family: 'Plus Jakarta Sans', sans-serif; 
            background-color: #f8fafc; 
        }
        
        /* Smooth Entrance Animations */
        .fade-in-up { 
            animation: fadeInUp 0.5s cubic-bezier(0.16, 1, 0.3, 1) forwards; 
            opacity: 0; 
            transform: translateY(15px); 
        }
        @keyframes fadeInUp { 
            to { opacity: 1; transform: translateY(0); } 
        }

        /* Form Input Enhancements */
        .input-group-icon { 
            position: absolute; 
            left: 1.25rem; 
            top: 50%; 
            transform: translateY(-50%); 
            color: #94a3b8; 
            transition: color 0.3s ease; 
        }
        .form-input:focus ~ .input-group-icon { 
            color: #4f46e5; /* Indigo-600 */
        }
        .suggestion-chip:active { 
            transform: scale(0.95); 
        }
        
        /* Disabled/Read-Only Input Style */
        .form-input:read-only {
            background-color: #f1f5f9; /* Slate-100 */
            color: #64748b; /* Slate-500 */
            cursor: not-allowed;
            border-color: #e2e8f0;
            box-shadow: inset 0 2px 4px 0 rgb(0 0 0 / 0.02);
        }
    </style>
</head>
<body class="flex flex-col min-h-screen text-slate-800 selection:bg-indigo-100 selection:text-indigo-900">

    <?php include 'header.php'; ?>

    <main class="flex-grow pt-24 pb-16 px-4 sm:px-6 lg:px-8 max-w-7xl mx-auto w-full">
        <div class="fade-in-up" style="animation-delay: 50ms;">
            
            <!-- Breadcrumbs -->
            <nav class="flex mb-8 text-sm text-slate-500">
                <ol class="inline-flex items-center space-x-1 md:space-x-2">
                    <li class="inline-flex items-center"><a href="dashboard.php" class="hover:text-indigo-600 transition-colors"><i class="fas fa-home mr-2"></i>Dashboard</a></li>
                    <li><i class="fa-solid fa-chevron-right text-[10px] mx-2 text-slate-400"></i></li>
                    <li class="inline-flex items-center"><a href="profile.php" class="hover:text-indigo-600 transition-colors">My Profile</a></li>
                    <li><i class="fa-solid fa-chevron-right text-[10px] mx-2 text-slate-400"></i></li>
                    <li class="text-slate-800 font-semibold">Edit Profile</li>
                </ol>
            </nav>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">
                
                <!-- Sidebar Profile Card -->
                <div class="lg:col-span-4 xl:col-span-3">
                    <div class="bg-white rounded-3xl shadow-sm border border-slate-200 overflow-hidden sticky top-28">
                        <!-- Gradient Banner -->
                        <div class="h-28 bg-gradient-to-r from-indigo-500 to-blue-500 relative overflow-hidden">
                            <div class="absolute top-0 right-0 w-32 h-32 bg-white opacity-10 rounded-full -mr-16 -mt-16 blur-xl"></div>
                        </div>
                        
                        <div class="px-6 pb-6 text-center relative">
                            <!-- Avatar -->
                            <div class="w-24 h-24 mx-auto -mt-12 bg-white rounded-full p-1.5 shadow-lg relative z-10">
                                <div class="w-full h-full bg-gradient-to-br from-indigo-100 to-blue-50 rounded-full flex items-center justify-center text-indigo-600 text-3xl font-extrabold uppercase border border-indigo-100">
                                    <?php echo substr($u_name, 0, 1); ?>
                                </div>
                            </div>
                            
                            <h2 class="mt-4 text-xl font-bold text-slate-900 tracking-tight"><?php echo htmlspecialchars($u_name); ?></h2>
                            <p class="text-sm text-slate-500 mb-6 flex items-center justify-center gap-1.5 mt-1">
                                <i class="fas fa-map-marker-alt text-slate-400"></i> <?php echo htmlspecialchars($city); ?>
                            </p>
                            
                            <!-- Navigation Links -->
                            <div class="border-t border-slate-100 pt-5 flex flex-col gap-2">
                                <a href="profile.php" class="w-full py-2.5 px-4 rounded-xl text-sm font-semibold text-slate-600 hover:bg-slate-50 hover:text-indigo-600 text-left flex items-center gap-3 transition-colors">
                                    <div class="w-8 flex justify-center"><i class="fa-regular fa-user text-lg"></i></div>
                                    Overview
                                </a>
                                <!-- Active Link -->
                                <a href="edit_profile.php" class="w-full py-2.5 px-4 rounded-xl text-sm font-semibold bg-indigo-50 text-indigo-700 text-left flex items-center gap-3 border border-indigo-100/50 shadow-sm transition-colors">
                                    <div class="w-8 flex justify-center"><i class="fa-solid fa-pen-to-square text-lg"></i></div>
                                    Edit Details
                                </a>
                                <a href="change_password.php" class="w-full py-2.5 px-4 rounded-xl text-sm font-semibold text-slate-600 hover:bg-slate-50 hover:text-indigo-600 text-left flex items-center gap-3 transition-colors">
                                    <div class="w-8 flex justify-center"><i class="fa-solid fa-shield-alt text-lg"></i></div>
                                    Security
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Main Form Area -->
                <div class="lg:col-span-8 xl:col-span-9">
                    <div class="bg-white rounded-3xl shadow-sm border border-slate-200 p-6 sm:p-10 relative overflow-hidden">
                        
                        <!-- Decorative background element -->
                        <div class="absolute top-0 right-0 w-64 h-64 bg-slate-50 rounded-full blur-3xl opacity-50 -mr-32 -mt-32 pointer-events-none"></div>

                        <div class="relative z-10 mb-8">
                            <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Edit Personal Details</h1>
                            <p class="text-slate-500 mt-2">Update your personal information. Email address updates are disabled for account security.</p>
                        </div>

                        <!-- Alerts -->
                        <?php if ($edit_msg): ?>
                            <div class="mb-8 p-5 rounded-2xl bg-emerald-50 border border-emerald-100 text-emerald-800 flex items-start gap-4 shadow-sm">
                                <div class="w-8 h-8 rounded-full bg-emerald-100 flex items-center justify-center shrink-0 mt-0.5">
                                    <i class="fa-solid fa-check text-emerald-600"></i>
                                </div>
                                <div>
                                    <h4 class="font-bold text-sm text-emerald-900">Update Successful</h4>
                                    <p class="text-sm mt-1"><?php echo htmlspecialchars($edit_msg); ?></p>
                                    <p class="text-xs mt-2 text-emerald-600 font-medium"><i class="fas fa-envelope mr-1"></i> A confirmation email has been sent.</p>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($edit_error): ?>
                            <div class="mb-8 p-5 rounded-2xl bg-rose-50 border border-rose-100 text-rose-800 flex items-start gap-4 shadow-sm">
                                <div class="w-8 h-8 rounded-full bg-rose-100 flex items-center justify-center shrink-0 mt-0.5">
                                    <i class="fa-solid fa-exclamation text-rose-600"></i>
                                </div>
                                <div>
                                    <h4 class="font-bold text-sm text-rose-900">Update Failed</h4>
                                    <p class="text-sm mt-1"><?php echo htmlspecialchars($edit_error); ?></p>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Form -->
                        <form method="post" action="edit_profile.php" id="editProfileForm" class="space-y-6 relative z-10">
                            
                            <!-- Email Field (Readonly) -->
                            <div>
                                <label for="email" class="block text-sm font-semibold text-slate-700 mb-2 flex justify-between items-center">
                                    Email Address 
                                    <span class="text-xs text-slate-400 font-medium px-2 py-1 bg-slate-100 rounded-md border border-slate-200">
                                        <i class="fa-solid fa-lock mr-1.5"></i>Locked
                                    </span>
                                </label>
                                <div class="relative">
                                    <i class="fa-solid fa-envelope input-group-icon"></i>
                                    <input type="email" id="email" value="<?php echo htmlspecialchars($email); ?>" 
                                        class="form-input w-full pl-11 pr-4 py-3 rounded-xl text-sm border focus:outline-none transition-all" 
                                        readonly>
                                </div>
                                <p class="mt-2 text-xs text-slate-500"><i class="fas fa-info-circle mr-1"></i> To change your associated email address, please contact our customer support team.</p>
                            </div>

                            <!-- Username Field -->
                            <div class="pt-2">
                                <label for="u_name" class="block text-sm font-semibold text-slate-700 mb-2">Username <span class="text-slate-400 font-normal text-xs ml-1">(Min 6 chars)</span></label>
                                <div class="relative">
                                    <i class="fa-regular fa-id-card input-group-icon"></i>
                                    <input type="text" name="u_name" id="u_name" value="<?php echo htmlspecialchars($u_name); ?>" 
                                        class="form-input w-full pl-11 pr-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:bg-white focus:outline-none focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-500 transition-all font-medium text-slate-800" required>
                                </div>
                                <div id="username-validation" class="mt-2 text-xs font-medium h-4"></div>
                                <div id="username-suggestions" class="flex flex-wrap gap-2 mt-2"></div>
                            </div>

                            <!-- Phone & City Grid -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 pt-2">
                                
                                <div>
                                    <label for="phone_no" class="block text-sm font-semibold text-slate-700 mb-2">Phone Number</label>
                                    <div class="relative">
                                        <i class="fa-solid fa-phone input-group-icon"></i>
                                        <input type="text" name="phone_no" id="phone_no" value="<?php echo htmlspecialchars($phone_no); ?>" 
                                            class="form-input w-full pl-11 pr-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:bg-white focus:outline-none focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-500 transition-all font-medium text-slate-800" required>
                                    </div>
                                    <div id="phone-validation" class="mt-2 text-xs font-medium h-4"></div>
                                </div>

                                <div>
                                    <label for="city" class="block text-sm font-semibold text-slate-700 mb-2">City / Location</label>
                                    <div class="relative">
                                        <i class="fa-solid fa-location-dot input-group-icon"></i>
                                        <input type="text" name="city" id="city" value="<?php echo htmlspecialchars($city); ?>" 
                                            class="form-input w-full pl-11 pr-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:bg-white focus:outline-none focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-500 transition-all font-medium text-slate-800" required>
                                    </div>
                                </div>
                                
                            </div>

                            <!-- Actions -->
                            <div class="pt-8 mt-4 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-end gap-3 sm:gap-4">
                                <a href="profile.php" class="w-full sm:w-auto px-6 py-3 rounded-xl text-sm font-bold text-slate-600 bg-white border border-slate-200 hover:bg-slate-50 hover:text-slate-900 transition-all text-center shadow-sm">
                                    Cancel
                                </a>
                                <button type="submit" id="saveBtn" class="w-full sm:w-auto px-8 py-3 rounded-xl text-sm font-bold text-white bg-indigo-600 hover:bg-indigo-700 shadow-lg shadow-indigo-600/25 hover:shadow-indigo-600/40 hover:-translate-y-0.5 transition-all focus:ring-4 focus:ring-indigo-500/30 outline-none">
                                    Save Changes
                                </button>
                            </div>
                        </form>
                        
                    </div>
                </div>
            </div>
        </div>
    </main>

    <?php include 'footer.php'; ?>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const inputs = {
                u_name: document.getElementById('u_name'),
                phone_no: document.getElementById('phone_no')
            };
            const validations = {
                u_name: document.getElementById('username-validation'),
                phone_no: document.getElementById('phone-validation')
            };
            const suggestionsEl = document.getElementById('username-suggestions');
            const saveBtn = document.getElementById('saveBtn');
            const form = document.getElementById('editProfileForm');

            // Store initial values to detect changes
            const initial = {
                u_name: '<?php echo addslashes($u_name); ?>',
                phone_no: '<?php echo addslashes($phone_no); ?>'
            };

            // Status flags
            let status = { u_name: true, phone_no: true };

            async function checkField(field, value, endpoint) {
                // UI Reset
                inputs[field].classList.remove('border-rose-500', 'bg-rose-50', 'border-emerald-500', 'bg-emerald-50', 'ring-rose-500/20', 'ring-emerald-500/20');
                validations[field].textContent = '';
                validations[field].classList.remove('text-rose-500', 'text-emerald-600');
                if(field === 'u_name') suggestionsEl.innerHTML = '';

                // Skip if same as initial
                if (value === initial[field]) {
                    status[field] = true;
                    return;
                }

                // Local checks
                if (field === 'u_name' && value.length < 6) {
                    setError(field, 'Must be at least 6 characters.');
                    status[field] = false;
                    return;
                }

                // Server Check
                try {
                    const formData = new URLSearchParams();
                    formData.append('value', value);
                    formData.append('user_id', <?php echo $user_id; ?>);

                    const res = await fetch(endpoint, {
                        method: 'POST',
                        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                        body: formData
                    });

                    if(!res.ok) throw new Error("API Error");

                    const data = await res.json();

                    if (data.available) {
                        setSuccess(field, data.message);
                        status[field] = true;
                    } else {
                        setError(field, data.message);
                        status[field] = false;
                        
                        // Handle Suggestions
                        if(field === 'u_name' && data.suggestions) {
                            suggestionsEl.innerHTML = '<span class="text-xs text-slate-500 font-semibold w-full mb-1">Available alternatives:</span>' + 
                                data.suggestions.map(s => `<span class="suggestion-chip cursor-pointer px-3.5 py-1.5 rounded-lg bg-indigo-50 text-indigo-700 text-xs font-bold border border-indigo-100/50 hover:bg-indigo-100 hover:border-indigo-200 transition-colors mr-2 mb-2" onclick="fillUsername('${s}')">${s}</span>`).join('');
                        }
                    }
                } catch (e) {
                    console.error(e);
                    // Don't block submit on network error
                    validations[field].textContent = "Could not verify availability.";
                    validations[field].classList.add('text-amber-600');
                }
            }

            function setError(field, msg) {
                inputs[field].classList.add('border-rose-500', 'bg-rose-50', 'ring-4', 'ring-rose-500/10');
                validations[field].innerHTML = `<i class="fas fa-times-circle mr-1"></i> ${msg}`;
                validations[field].classList.add('text-rose-600');
            }

            function setSuccess(field, msg) {
                inputs[field].classList.add('border-emerald-500', 'bg-emerald-50', 'ring-4', 'ring-emerald-500/10');
                validations[field].innerHTML = `<i class="fas fa-check-circle mr-1"></i> ${msg}`;
                validations[field].classList.add('text-emerald-600');
            }

            // Expose function to global scope for the suggestions onclick
            window.fillUsername = function(name) {
                inputs.u_name.value = name;
                checkField('u_name', name, 'check_username.php');
            };

            // Event Listeners with Debounce
            let timers = {};
            function setupListener(field, endpoint) {
                inputs[field].addEventListener('input', () => {
                    clearTimeout(timers[field]);
                    timers[field] = setTimeout(() => {
                        checkField(field, inputs[field].value.trim(), endpoint);
                    }, 500);
                });
            }

            setupListener('u_name', 'check_username.php');
            setupListener('phone_no', 'check_phone.php');

            // Form Submit Intercept
            form.addEventListener('submit', (e) => {
                if (!status.u_name || !status.phone_no) {
                    e.preventDefault();
                    
                    // Simple shake animation on the save button to indicate error
                    saveBtn.classList.add('animate-pulse', 'bg-rose-600');
                    setTimeout(() => {
                        saveBtn.classList.remove('animate-pulse', 'bg-rose-600');
                    }, 1000);
                }
            });
        });
    </script>
</body>
</html>
<?php 
if(isset($conn)) {
    $conn->close(); 
}
?>