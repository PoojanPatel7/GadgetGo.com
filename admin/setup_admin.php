<?php
// setup_admin.php - RUN THIS ONCE TO CREATE THE ADMIN ACCOUNT

// Include your existing DB connection
require_once 'db.php';

// 1. Create the table if it doesn't exist
$sql_create = "CREATE TABLE IF NOT EXISTS admin1 (
    admin_id INT(11) AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL,
    password VARCHAR(255) NOT NULL
)";

if ($conn->query($sql_create) === TRUE) {
    echo "Table 'admin1' check passed.<br>";
} else {
    die("Error creating table: " . $conn->error);
}

// 2. Insert the admin user
$username = "admin"; // <--- THIS IS YOUR USERNAME
$password = "admin123"; // <--- THIS IS YOUR PASSWORD

// Check if user already exists to avoid duplicates
$check = $conn->query("SELECT * FROM admin1 WHERE username = '$username'");
if ($check->num_rows > 0) {
    echo "<strong>User '$username' already exists!</strong><br>";
    echo "You can try logging in with username: <strong>$username</strong>";
} else {
    // Insert new admin
    $sql_insert = "INSERT INTO admin1 (username, password) VALUES ('$username', '$password')";
    if ($conn->query($sql_insert) === TRUE) {
        echo "<h1 style='color:green'>Success!</h1>";
        echo "Admin User Created.<br>";
        echo "Username: <strong>$username</strong><br>";
        echo "Password: <strong>$password</strong><br>";
        echo "<a href='admin_login.php'>Go to Login Page</a>";
    } else {
        echo "Error inserting user: " . $conn->error;
    }
}
$conn->close();
?>