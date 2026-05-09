<?php
// db.php
$servername = "sql300.infinityfree.com"; // Your Host
$username = "if0_40366701";              // Your Username
$password = "V2rZOHQC5ML7yuN";           // Your Password
$dbname = "if0_40366701_go";             // Your DB Name

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>