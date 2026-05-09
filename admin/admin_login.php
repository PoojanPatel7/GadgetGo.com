<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
ob_start();

// Generate CSRF token if not set
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Initialize variables
$error = '';
$login_success = false;

// Function to log failed attempts
function logFailedAttempt($username, $type) {
    $log_dir = 'logs';
    $log_file = 'logs/failed_attempts.log';

    if (!is_dir($log_dir)) {
        mkdir($log_dir, 0777, true);
        @chmod($log_dir, 0777);
    }

    $log_message = date('Y-m-d H:i:s') . " - Failed $type attempt for username: $username\n";
    if (@file_put_contents($log_file, $log_message, FILE_APPEND) === false) {
        error_log("Failed to write to log file: $log_file");
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die("CSRF token validation failed.");
    }

    // Handle login form
    if (isset($_POST['form_type']) && $_POST['form_type'] == 'login') {
        $username = filter_var(trim($_POST['username']), FILTER_SANITIZE_STRING);
        $password = $_POST['password'];
    
        $conn = new mysqli('sql300.infinityfree.com', 'if0_40366701', 'V2rZOHQC5ML7yuN', 'if0_40366701_go');
        if ($conn->connect_error) {
            die("Connection failed: " . $conn->connect_error);
        }
        $stmt = $conn->prepare("SELECT admin_id, username, password FROM admin1 WHERE username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $stmt->store_result();
        $stmt->bind_result($admin_id, $db_username, $db_password);
        if ($stmt->fetch()) {
            if ($password === $db_password) { // Direct comparison as per table structure
                $_SESSION['admin_id'] = $admin_id;
                $_SESSION['username'] = $db_username;
                $login_success = true;
            } else {
                $error = "Invalid username or password.";
                logFailedAttempt($username, "login");
            }
        } else {
            $error = "Admin not found.";
            logFailedAttempt($username, "login");
        }
        $stmt->close();
        $conn->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Login - GadgetGo</title>
  <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
  <style>
    body {
      background: linear-gradient(to bottom, #f3f4f6, #e5e7eb);
      overflow: hidden;
    }
    .form-container {
      transition: all 0.3s ease-in-out;
      backdrop-filter: blur(8px);
      background: rgba(255, 255, 255, 0.95);
    }
    .fade-in {
      animation: fadeIn 0.5s ease-in;
    }
    @keyframes fadeIn {
      from { opacity: 0; transform: translateY(20px); }
      to { opacity: 1; transform: translateY(0); }
    }
    .input-icon {
      position: absolute;
      left: 14px;
      top: 50%;
      transform: translateY(-50%);
      color: #60B5FF;
      font-size: 18px;
      pointer-events: none;
    }
    .form-input {
      padding-left: 48px;
      border-color: #60B5FF !important;
      box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
      font-size: 1.1rem;
      height: 48px;
    }
    .form-input:focus {
      border-color: #60B5FF !important;
      box-shadow: 0 0 0 3px rgba(96, 181, 255, 0.3);
    }
    .btn-primary {
      background: linear-gradient(to right, #60B5FF, #3b82f6);
      font-size: 1.2rem;
      padding: 0.75rem;
    }
    .btn-primary:hover {
      background: linear-gradient(to right, #3b82f6, #60B5FF);
      transform: translateY(-1px);
    }
    .input-group {
      position: relative;
    }
    .form-image {
      width: 65%;
      overflow: hidden;
      min-height: 450px;
    }
    .form-content {
      width: 35%;
      padding-right: 2rem;
    }
    .form-image video {
      width: 100%;
      height: 100%;
      min-height: 450px;
      object-fit: cover;
      border-radius: 0 16px 16px 0;
      display: block;
    }
    .form-content h2 {
      font-weight: 800;
      font-size: 2.25rem;
      line-height: 1.2;
    }
    .form-content label {
      font-size: 1.1rem;
      font-weight: 600;
    }
    .form-content .text-sm {
      font-size: 0.95rem;
    }
    .form-content a {
      margin: 0 0.75rem;
      transition: color 0.2s ease;
    }
    .form-content a:hover {
      color: #1e40af;
    }
    @media (max-width: 768px) {
      .form-image {
        display: none;
      }
      .form-content {
        width: 100%;
        padding-right: 0;
      }
      .input-icon {
        left: 12px;
        font-size: 16px;
      }
      .form-input {
        padding-left: 40px;
        height: 44px;
        font-size: 1rem;
      }
      .form-content h2 {
        font-size: 1.75rem;
      }
      .form-content label {
        font-size: 1rem;
      }
    }
  </style>
</head>
<body class="flex items-center justify-center min-h-screen">

  <?php if ($login_success): ?>
    <script>
      window.location.href = 'admin_dashboard.php';
    </script>
  <?php else: ?>
    <div class="form-container login-container bg-white bg-opacity-95 p-10 rounded-2xl shadow-xl max-w-6xl w-full flex fade-in">
      <div class="form-content w-35 pr-8">
        <h2 class="text-4xl font-extrabold text-gray-800 text-center mb-10">Admin Login to GadgetGo</h2>
        <?php if ($error): ?>
          <div class="bg-red-100 text-red-700 p-4 rounded-lg mb-8 text-center text-lg"><?php echo $error; ?></div>
        <?php endif; ?>
        <form method="post" action="" class="login-form">
          <input type="hidden" name="form_type" value="login">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
          <div class="mb-8 input-group">
            <label for="username" class="block text-gray-700 font-semibold mb-3">Username</label>
            <div class="relative">
              <i class="fas fa-user input-icon"></i>
              <input type="text" id="username" name="username" required placeholder="Enter your username" class="form-input w-full p-4 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
          </div>
          <div class="mb-8 input-group">
            <label for="password" class="block text-gray-700 font-semibold mb-3">Password</label>
            <div class="relative">
              <i class="fas fa-lock input-icon"></i>
              <input type="password" id="password" name="password" required placeholder="Enter your password" class="form-input w-full p-4 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="mt-3 flex items-center">
              <input type="checkbox" id="showLoginPassword" class="mr-2 h-5 w-5">
              <label for="showLoginPassword" class="text-gray-600 text-sm font-medium">Show Password</label>
            </div>
          </div>
          <button type="submit" class="w-full btn-primary text-white p-4 rounded-lg font-semibold transition">Login</button>
        </form>
      </div>
      <div class="form-image w-65">
        <video autoplay loop muted playsinline class="w-full h-full object-cover rounded-r-2xl">
          <source src="z17.mp4" type="video/mp4">
          Your browser does not support the video tag.
        </video>
      </div>
    </div>
  <?php endif; ?>

  <script>
    document.getElementById('showLoginPassword')?.addEventListener('change', () => {
      document.getElementById('password').type = document.getElementById('showLoginPassword').checked ? 'text' : 'password';
    });
  </script>
</body>
</html>
<?php
ob_end_flush();
?>