<?php
require_once 'db.php';

if (isset($_GET['id']) && isset($_GET['type'])) {
    $id = (int) $_GET['id'];
    $type = $conn->real_escape_string($_GET['type']);

    $stmt = $conn->prepare("SELECT image_data FROM sell_request_images WHERE request_id = ? AND image_type = ?");
    $stmt->bind_param("is", $id, $type);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows > 0) {
        $stmt->bind_result($image_data);
        $stmt->fetch();

        header("Content-Type: image/jpeg");
        echo $image_data;
        exit;
    }
}

// Fallback empty image or transparent 1x1
header("Content-Type: image/png");
echo base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
?>