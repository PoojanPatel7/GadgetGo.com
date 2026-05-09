<?php
session_start();

// Database connection parameters
$servername = "sql300.infinityfree.com";
$username = "if0_40366701";
$password = "V2rZOHQC5ML7yuN";
$dbname = "if0_40366701_go";

// Connect to the database
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Check if order_id is provided
$order_id = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;
if ($order_id <= 0) {
    // No valid order ID, redirect away
    header("Location: profile.php?page=orders");
    exit;
}

// Verify order exists and belongs to the user
$user_id = $_SESSION['user_id'] ?? 0;
$sql = "SELECT o.order_id 
        FROM orders o
        WHERE o.order_id = ? AND o.user_id = ?";
$stmt = $conn->prepare($sql);
if ($stmt === false) {
    die("Error preparing statement.");
}
$stmt->bind_param("ii", $order_id, $user_id);
if (!$stmt->execute()) {
    die("Error executing statement.");
}
$result = $stmt->get_result();
$order = $result->num_rows > 0 ? $result->fetch_assoc() : null;
$stmt->close();
$conn->close();

// If order is not found or doesn't belong to the user, redirect.
// This prevents showing a success animation for an invalid order.
if (!$order) {
    header("Location: profile.php?page=orders&error=not_found");
    exit;
}

// --- Order is valid, show the success animation ---

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Confirmed!</title>
    
    <!-- This meta tag will redirect to orders.php after 5 seconds -->
    <meta http-equiv="refresh" content="5;url=orders.php">
    
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --brand-color: #2563eb; /* Tailwind blue-600 */
            --brand-color-light: #dbeafe; /* Tailwind blue-100 */
            --text-color-dark: #1f2937; /* Tailwind gray-800 */
            --text-color-light: #6b7280; /* Tailwind gray-500 */
        }

        /* Basic reset and page setup */
        html, body {
            height: 100%;
            width: 100%;
            margin: 0;
            padding: 0;
            overflow: hidden; /* Hide scrollbars */
            font-family: 'Inter', sans-serif;
            background-color: #f9fafb; /* Tailwind gray-50 */
        }

        /* Full-screen container */
        .animation-container {
            display: flex;
            align-items: center;
            justify-content: center;
            flex-direction: column;
            height: 100%;
            width: 100%;
            text-align: center;
            padding: 1rem;
            box-sizing: border-box;
            /* Fade in the whole container */
            animation: fadeIn 0.5s ease-out;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        /* SVG checkmark animation */
        .checkmark-circle {
            width: 100px;
            height: 100px;
            position: relative;
            margin-bottom: 2rem;
            animation: scaleIn 0.5s cubic-bezier(0.68, -0.55, 0.27, 1.55) 0.2s both;
        }

        .checkmark-svg {
            width: 100px;
            height: 100px;
        }

        /* The background circle */
        .checkmark-svg .circle-bg {
            fill: var(--brand-color-light);
            stroke: var(--brand-color);
            stroke-width: 4;
        }

        /* The checkmark path */
        .checkmark-svg .checkmark-path {
            stroke: var(--brand-color);
            stroke-width: 6;
            stroke-linecap: round;
            stroke-linejoin: round;
            fill: none;
            /* Animation setup */
            stroke-dasharray: 48;
            stroke-dashoffset: 48;
            /* Animate the checkmark drawing */
            animation: drawCheck 0.4s ease-out 0.7s forwards;
        }

        @keyframes scaleIn {
            from {
                transform: scale(0.5);
                opacity: 0;
            }
            to {
                transform: scale(1);
                opacity: 1;
            }
        }

        @keyframes drawCheck {
            to {
                stroke-dashoffset: 0;
            }
        }

        /* Text styling and animation */
        .animation-text h1 {
            font-size: 2.25rem; /* 36px */
            font-weight: 700;
            color: var(--text-color-dark);
            margin: 0 0 0.5rem 0;
            animation: textFadeIn 0.5s ease-out 1s both;
            opacity: 0; /* Start hidden */
        }

        .animation-text p {
            font-size: 1.125rem; /* 18px */
            color: var(--text-color-light);
            margin: 0;
            animation: textFadeIn 0.5s ease-out 1.2s both;
            opacity: 0; /* Start hidden */
        }

        @keyframes textFadeIn {
            from {
                opacity: 0;
                transform: translateY(10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Loading spinner for redirection */
        .spinner {
            width: 24px;
            height: 24px;
            border: 3px solid var(--brand-color-light);
            border-top-color: var(--brand-color);
            border-radius: 50%;
            margin: 2rem auto 0 auto;
            animation: spin 1s linear infinite, textFadeIn 0.5s ease-out 1.4s both;
            opacity: 0; /* Start hidden */
        }

        @keyframes spin {
            to {
                transform: rotate(360deg);
            }
        }

    </style>
</head>
<body>

    <div class="animation-container">
        
        <!-- Animated Checkmark -->
        <div class="checkmark-circle">
            <svg class="checkmark-svg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 52 52">
                <circle class="circle-bg" cx="26" cy="26" r="24"/>
                <path class="checkmark-path" d="M14.1 27.2l7.1 7.2 16.7-16.8"/>
            </svg>
        </div>

        <!-- Animated Text -->
        <div class="animation-text">
            <h1>Order Placed Successfully!</h1>
            <p>Your order #<?php echo htmlspecialchars($order_id); ?> is confirmed.</p>
        </div>

        <!-- Spinner and redirect message -->
        <div class="spinner"></div>
        <div class="animation-text" style="margin-top: 0.5rem;">
            <p style="animation-delay: 1.4s;">Redirecting you to your orders...</p>
        </div>

    </div>

</body>
</html>
