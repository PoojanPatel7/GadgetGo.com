<?php
// get_devices.php

require 'db.php';

if (isset($_GET['brand'])) {
    $brand = $_GET['brand'];

    $query = "SELECT device_id, model_name FROM device WHERE brand = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $brand);
    $stmt->execute();
    $result = $stmt->get_result();

    $devices = [];
    while ($row = $result->fetch_assoc()) {
        $devices[] = $row;
    }

    echo json_encode($devices);
}
?>
