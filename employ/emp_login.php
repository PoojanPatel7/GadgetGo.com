<?php
// ---------------------------------------------------------
// 1. AUTHENTICATION LOGIC
// ---------------------------------------------------------
ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();

if (isset($_SESSION['emp_id'])) {
    header("Location: emp.php"); exit();
}

require 'db.php';

$error = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    if (empty($email) || empty($password)) {
        $error = "Please fill in all fields.";
    } else {
        $stmt = $conn->prepare("SELECT emp_id, name, password, assigned_city, status FROM employees WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $row = $result->fetch_assoc();
            
            if ($row['status'] === 'Pending') {
                $error = "Your account is awaiting Admin approval.";
            } elseif ($row['status'] === 'Suspended') {
                $error = "Your account has been suspended. Contact HR.";
            } elseif (password_verify($password, $row['password'])) {
                // SUCCESS
                $_SESSION['emp_id'] = $row['emp_id'];
                $_SESSION['emp_name'] = $row['name'];
                $_SESSION['emp_city'] = $row['assigned_city'];
                header("Location: emp.php");
                exit();
            } else {
                $error = "Incorrect Password.";
            }
        } else {
            $error = "No account found with this email.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agent Login | GadgetGo</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #f8fafc; }
        .input-group:focus-within i { color: #4f46e5; }
        .input-group:focus-within input { border-color: #4f46e5; box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.1); }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center p-4">

    <div class="bg-white w-full max-w-sm rounded-3xl shadow-2xl overflow-hidden border border-slate-100">
        <div class="bg-slate-900 p-8 text-center text-white relative overflow-hidden">
            <div class="absolute top-0 left-0 w-full h-full bg-[url('https://www.transparenttextures.com/patterns/cubes.png')] opacity-10"></div>
            <div class="w-14 h-14 bg-white/10 rounded-2xl flex items-center justify-center mx-auto mb-4 backdrop-blur-md border border-white/20">
                <i class="fas fa-shipping-fast text-2xl"></i>
            </div>
            <h2 class="text-2xl font-bold">Welcome Back</h2>
            <p class="text-slate-400 text-sm">Logistics Partner Login</p>
        </div>

        <div class="p-8">
            <?php if($error): ?>
                <div class="mb-5 p-3 rounded-xl bg-red-50 border border-red-100 flex items-center gap-3 text-red-600 text-sm font-medium animate-pulse">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                </div>
            <?php endif; ?>

            <form method="POST" class="space-y-5">
                
                <div class="space-y-1">
                    <label class="text-xs font-bold text-slate-500 uppercase ml-1">Email</label>
                    <div class="relative input-group transition-all">
                        <i class="fas fa-envelope absolute left-4 top-1/2 -translate-y-1/2 text-slate-400 transition-colors"></i>
                        <input type="email" name="email" class="w-full pl-11 pr-4 py-3 rounded-xl border border-slate-200 bg-slate-50 outline-none font-medium text-slate-700 transition-all placeholder:text-slate-400" placeholder="agent@gadgetgo.com" required>
                    </div>
                </div>

                <div class="space-y-1">
                    <label class="text-xs font-bold text-slate-500 uppercase ml-1">Password</label>
                    <div class="relative input-group transition-all">
                        <i class="fas fa-lock absolute left-4 top-1/2 -translate-y-1/2 text-slate-400 transition-colors"></i>
                        <input type="password" name="password" class="w-full pl-11 pr-4 py-3 rounded-xl border border-slate-200 bg-slate-50 outline-none font-medium text-slate-700 transition-all placeholder:text-slate-400" placeholder="••••••••" required>
                    </div>
                </div>

                <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-bold py-3.5 rounded-xl shadow-lg shadow-blue-600/20 transition-all transform active:scale-95 flex items-center justify-center gap-2 mt-2">
                    <span>Secure Login</span> <i class="fas fa-arrow-right"></i>
                </button>

            </form>

            <div class="mt-6 text-center pt-6 border-t border-slate-50">
                <p class="text-sm text-slate-500">New Agent? <a href="emp_signup.php" class="text-blue-600 font-bold hover:underline">Apply Here</a></p>
            </div>
        </div>
    </div>

</body>
</html>