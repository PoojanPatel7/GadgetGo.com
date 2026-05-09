<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
ob_start();

// Include your new database connection file
require 'db.php';

// Generate CSRF token if not set
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Initialize variables
$error = '';
$login_success = false;

// Function to log failed attempts
function logFailedAttempt($uname, $type) {
    $log_dir = 'logs';
    $log_file = 'logs/failed_attempts.log';

    if (!is_dir($log_dir)) {
        mkdir($log_dir, 0777, true);
        @chmod($log_dir, 0777);
    }

    $log_message = date('Y-m-d H:i:s') . " - Failed $type attempt for username: $uname\n";
    if (@file_put_contents($log_file, $log_message, FILE_APPEND) === false) {
        error_log("Failed to write to log file: $log_file");
    }
}

// Function to trigger background email sending
function sendEmailInBackground($email, $u_name, $timestamp) {
    // --- UPDATED URL ---
    $url = 'http://gadgetgo.free.nf/go/user/send_email.php';
    $secret_token = 'your-secure-token-123456';
    $post_data = http_build_query([
        'email' => $email,
        'u_name' => $u_name,
        'timestamp' => $timestamp,
        'secret_token' => $secret_token
    ]);

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT_MS, 100);
    curl_setopt($ch, CURLOPT_NOSIGNAL, 1);
    curl_exec($ch);
    curl_close($ch);
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die("CSRF token validation failed.");
    }

    // Handle login form
    if (isset($_POST['form_type']) && $_POST['form_type'] == 'login') {
        $uname = trim($_POST['username']);
        $password = $_POST['password'];
    
        // Check if the connection from db.php was successful
        if (!isset($conn)) {
            $error = "Database configuration is missing. Please contact support.";
        } elseif ($conn->connect_error) {
            $error = "Error connecting to the service. Please try again later.";
        } else {
            // Proceed with login logic
            $stmt = $conn->prepare("SELECT user_id, password, u_name, email FROM user WHERE u_name = ?");
            if ($stmt) {
                $stmt->bind_param("s", $uname);
                $stmt->execute();
                $stmt->store_result();
                $stmt->bind_result($user_id, $hashed_password, $u_name, $email);
                
                if ($stmt->fetch()) {
                    if (password_verify($password, $hashed_password)) {
                        $_SESSION['user_id'] = $user_id;
                        $_SESSION['u_name'] = $u_name;

                        // Trigger background email sending
                        sendEmailInBackground($email, $u_name, date('Y-m-d H:i:s'));

                        $login_success = true;
                    } else {
                        $error = "Invalid username or password.";
                        logFailedAttempt($uname, "login");
                    }
                } else {
                    $error = "User not found.";
                    logFailedAttempt($uname, "login");
                }
                $stmt->close();
            } else {
                $error = "An error occurred while preparing the login request.";
            }
            $conn->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login - GadgetGo</title>
  
  <!-- Fonts & Icons -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  
  <!-- Tailwind CSS -->
  <script src="https://cdn.tailwindcss.com"></script>
  
  <!-- Lottie -->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/bodymovin/5.10.2/lottie.min.js"></script>

  <script>
    tailwind.config = {
      theme: {
        extend: {
          fontFamily: {
            sans: ['Outfit', 'sans-serif'],
          },
          colors: {
            brand: {
              light: '#8ec5fc',
              DEFAULT: '#60B5FF',
              dark: '#3b82f6',
            }
          }
        }
      }
    }
  </script>

  <style>
    body {
      background: radial-gradient(circle at top right, #e0e7ff, #f3f4f6, #ffffff);
      background-attachment: fixed; /* Ensures background stays nice while scrolling */
      overflow-x: hidden;
    }
    
    .glass-card {
      background: rgba(255, 255, 255, 0.85);
      backdrop-filter: blur(16px);
      -webkit-backdrop-filter: blur(16px);
      border: 1px solid rgba(255, 255, 255, 0.4);
    }

    .fade-in-up {
      animation: fadeInUp 0.8s cubic-bezier(0.16, 1, 0.3, 1) forwards;
    }

    .stagger-1 { animation-delay: 0.1s; opacity: 0; }
    .stagger-2 { animation-delay: 0.3s; opacity: 0; }

    @keyframes fadeInUp {
      from { opacity: 0; transform: translateY(40px); }
      to { opacity: 1; transform: translateY(0); }
    }

    .input-icon {
      position: absolute;
      left: 1rem;
      top: 50%;
      transform: translateY(-50%);
      color: #9ca3af;
      transition: color 0.3s ease;
    }

    .form-input:focus ~ .input-icon,
    .form-input:not(:placeholder-shown) ~ .input-icon {
      color: #60B5FF;
    }

    .btn-gradient {
      background: linear-gradient(135deg, #60B5FF 0%, #3b82f6 100%);
      background-size: 200% auto;
      transition: 0.5s;
    }

    .btn-gradient:hover {
      background-position: right center;
      box-shadow: 0 10px 20px -5px rgba(59, 130, 246, 0.4);
      transform: translateY(-2px);
    }

    /* Upgraded Success Overlay Animations */
    .success-overlay {
      position: fixed;
      inset: 0;
      background: rgba(255, 255, 255, 0.85);
      backdrop-filter: blur(20px);
      -webkit-backdrop-filter: blur(20px);
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      z-index: 9999;
      opacity: 0;
      animation: fadeInOverlay 0.5s ease-out forwards;
    }

    .scale-up-anim {
      animation: scaleUp 0.6s cubic-bezier(0.34, 1.56, 0.64, 1) forwards;
      opacity: 0;
      transform: scale(0.8);
    }

    @keyframes fadeInOverlay {
      to { opacity: 1; }
    }

    @keyframes scaleUp {
      to { opacity: 1; transform: scale(1); }
    }

    /* Custom Checkbox */
    .custom-checkbox {
      appearance: none;
      background-color: #fff;
      margin: 0;
      font: inherit;
      color: currentColor;
      width: 1.15em;
      height: 1.15em;
      border: 2px solid #cbd5e1;
      border-radius: 0.25em;
      display: grid;
      place-content: center;
      transition: all 0.2s ease-in-out;
    }

    .custom-checkbox::before {
      content: "";
      width: 0.65em;
      height: 0.65em;
      transform: scale(0);
      transition: 120ms transform ease-in-out;
      box-shadow: inset 1em 1em white;
      background-color: white;
      transform-origin: center;
      clip-path: polygon(14% 44%, 0 65%, 50% 100%, 100% 16%, 80% 0%, 43% 62%);
    }

    .custom-checkbox:checked {
      background-color: #60B5FF;
      border-color: #60B5FF;
    }

    .custom-checkbox:checked::before {
      transform: scale(1);
    }

    /* Video Container specific constraints */
    .video-container {
      background-color: #000000;
      position: relative;
    }

    /* Feature Cards Hover */
    .feature-card:hover .icon-box {
      transform: scale(1.1) rotate(5deg);
    }
  </style>
</head>
<body class="flex flex-col antialiased text-gray-800">

  <!-- Include Header -->
  <?php include 'header.php'; ?>

  <?php if ($login_success): ?>
    <!-- Upgraded Success Screen (Animation Only) -->
    <div class="success-overlay">
      <div class="scale-up-anim w-full h-full flex items-center justify-center">
        <!-- Lottie Loading Animation Only -->
        <div id="successAnimation" class="w-64 h-64 md:w-96 md:h-96"></div>
      </div>
    </div>

    <script>
      // Lottie Success Animation
      lottie.loadAnimation({
        container: document.getElementById('successAnimation'),
        renderer: 'svg',
        loop: true, // Set to loop infinitely like a typical loading spinner
        autoplay: true,
        // Provided a sleek, futuristic loading animation JSON that acts similarly to your reference
        path: 'https://assets1.lottiefiles.com/packages/lf20_p8bfn5to.json' 
      });

      // Auto redirect after showing the animation
      setTimeout(() => {
        document.querySelector('.success-overlay').style.opacity = '0';
        document.querySelector('.success-overlay').style.transition = 'opacity 0.5s ease';
        setTimeout(() => window.location.href = 'home.php', 500);
      }, 3500); // Redirects after 3.5 seconds
    </script>

  <?php else: ?>
    
    <!-- Hero Section (Login) -->
    <main class="w-full min-h-[90vh] flex items-center justify-center p-4 sm:p-6 lg:p-8 relative z-10">
      
      <!-- Login Form Card -->
      <div class="glass-card w-full max-w-6xl rounded-[2rem] shadow-2xl overflow-hidden flex flex-col md:flex-row fade-in-up">
        
        <!-- Left: Form Section -->
        <div class="w-full md:w-[45%] lg:w-[40%] p-8 sm:p-12 flex flex-col justify-center order-2 md:order-1 relative z-10 bg-white/50">
          
          <div class="mb-10 text-center md:text-left">
            <!-- Logo Only (Removed explanatory text) -->
            <img src="logo.png" alt="GadgetGo Logo" class="h-16 md:h-20 mx-auto md:mx-0 object-contain drop-shadow-sm">
          </div>

          <?php if ($error): ?>
            <div class="bg-red-50 border-l-4 border-red-500 p-4 rounded-md mb-8 flex items-start animate-pulse">
              <i class="fas fa-exclamation-circle text-red-500 mt-0.5 mr-3"></i>
              <p class="text-red-700 text-sm font-medium"><?php echo $error; ?></p>
            </div>
          <?php endif; ?>

          <form method="post" action="" class="space-y-6">
            <input type="hidden" name="form_type" value="login">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
            
            <!-- Username Input -->
            <div>
              <label for="username" class="block text-sm font-bold text-gray-700 mb-2">Username</label>
              <div class="relative flex-col focus-within:text-brand-dark">
                <input type="text" id="username" name="username" required placeholder="Enter your username" 
                       class="form-input w-full pl-11 pr-4 py-3.5 bg-gray-50 border border-gray-200 rounded-xl text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-brand focus:border-transparent transition-all shadow-sm">
                <i class="fas fa-user input-icon"></i>
              </div>
            </div>

            <!-- Password Input -->
            <div>
              <label for="password" class="block text-sm font-bold text-gray-700 mb-2">Password</label>
              <div class="relative focus-within:text-brand-dark">
                <input type="password" id="password" name="password" required placeholder="••••••••" 
                       class="form-input w-full pl-11 pr-4 py-3.5 bg-gray-50 border border-gray-200 rounded-xl text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-brand focus:border-transparent transition-all shadow-sm">
                <i class="fas fa-lock input-icon"></i>
              </div>
            </div>

            <!-- Options Row -->
            <div class="flex items-center justify-between text-sm mt-4">
              <label class="flex items-center space-x-2 cursor-pointer group">
                <input type="checkbox" id="showLoginPassword" class="custom-checkbox">
                <span class="text-gray-600 font-medium group-hover:text-gray-900 transition-colors">Show Password</span>
              </label>
              <a href="forgot_password.php" class="font-bold text-brand hover:text-brand-dark transition-colors">Forgot password?</a>
            </div>

            <!-- Submit Button -->
            <button type="submit" class="w-full btn-gradient text-white py-4 rounded-xl font-bold text-lg mt-6 flex items-center justify-center space-x-2">
              <span>Login</span>
              <i class="fas fa-arrow-right text-sm"></i>
            </button>
          </form>

          <!-- Footer Links -->
          <div class="mt-10 text-center">
            <p class="text-gray-500 font-medium">
              Don't have an account? 
              <a href="signup.php" class="font-bold text-brand hover:text-brand-dark transition-colors ml-1 border-b-2 border-transparent hover:border-brand-dark pb-0.5">Create one now</a>
            </p>
          </div>
        </div>

        <!-- Right: Video Section -->
        <!-- Fixed to prevent cutting: using flex-center, pure black background, and object-contain -->
        <div class="video-container w-full md:w-[55%] lg:w-[60%] min-h-[250px] md:min-h-[600px] flex items-center justify-center order-1 md:order-2">
          <video autoplay loop muted playsinline class="w-full h-full object-contain">
            <!-- Retained specific video file -->
            <source src="WIN new3.mp4" type="video/mp4">
            Your browser does not support the video tag.
          </video>
          <!-- Removed all text overlays from the video -->
        </div>

      </div>
    </main>

    <!-- New Section: About the Website -->
    <section class="w-full py-20 px-4 sm:px-6 lg:px-8 max-w-7xl mx-auto relative z-10">
      
      <div class="text-center mb-16 fade-in-up stagger-1">
        <h2 class="text-4xl md:text-5xl font-extrabold text-gray-900 mb-6">Experience the Future with GadgetGo</h2>
        <p class="text-lg text-gray-600 max-w-3xl mx-auto font-medium">
          We bring you the ultimate collection of top-tier technology. Step into a world of seamless connectivity, unmatched performance, and brilliant innovation.
        </p>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-3 gap-8 fade-in-up stagger-2">
        
        <!-- Feature 1 -->
        <div class="feature-card bg-white/60 backdrop-blur-lg p-8 rounded-[2rem] shadow-xl border border-white/60 hover:-translate-y-2 transition-all duration-500 group">
          <div class="icon-box w-16 h-16 bg-blue-100 rounded-2xl flex items-center justify-center text-blue-600 text-2xl mb-6 transition-transform duration-300 shadow-inner">
            <i class="fas fa-microchip"></i>
          </div>
          <h3 class="text-2xl font-bold text-gray-900 mb-4">Premium Tech</h3>
          <p class="text-gray-600 leading-relaxed">
            From high-performance processors to cutting-edge graphics, explore a curated selection of elite computing hardware designed to elevate your digital lifestyle.
          </p>
        </div>

        <!-- Feature 2 -->
        <div class="feature-card bg-white/60 backdrop-blur-lg p-8 rounded-[2rem] shadow-xl border border-white/60 hover:-translate-y-2 transition-all duration-500 group">
          <div class="icon-box w-16 h-16 bg-purple-100 rounded-2xl flex items-center justify-center text-purple-600 text-2xl mb-6 transition-transform duration-300 shadow-inner">
            <i class="fas fa-vr-cardboard"></i>
          </div>
          <h3 class="text-2xl font-bold text-gray-900 mb-4">Exclusive Gadgets</h3>
          <p class="text-gray-600 leading-relaxed">
            Get your hands on rare, limited-edition tech accessories and next-gen wearables that seamlessly merge style with ultimate functionality.
          </p>
        </div>

        <!-- Feature 3 -->
        <div class="feature-card bg-white/60 backdrop-blur-lg p-8 rounded-[2rem] shadow-xl border border-white/60 hover:-translate-y-2 transition-all duration-500 group">
          <div class="icon-box w-16 h-16 bg-teal-100 rounded-2xl flex items-center justify-center text-teal-600 text-2xl mb-6 transition-transform duration-300 shadow-inner">
            <i class="fas fa-home"></i>
          </div>
          <h3 class="text-2xl font-bold text-gray-900 mb-4">Futuristic Gear</h3>
          <p class="text-gray-600 leading-relaxed">
            Transform your space into a smart haven with advanced home automation, intelligent lighting, and voice-activated living solutions.
          </p>
        </div>

      </div>

    </section>

  <?php endif; ?>

  <script>
    // Toggle Password Visibility
    const showPasswordCheckbox = document.getElementById('showLoginPassword');
    const passwordInput = document.getElementById('password');

    if (showPasswordCheckbox && passwordInput) {
      showPasswordCheckbox.addEventListener('change', function() {
        passwordInput.type = this.checked ? 'text' : 'password';
      });
    }
  </script>
</body>
</html>
<?php
ob_end_flush();
?>