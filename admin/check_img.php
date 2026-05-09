<?php
require 'db.php';
$r = $conn->query("SELECT image_data FROM images LIMIT 1");
if($r && $r->num_rows){
    $d = $r->fetch_assoc()['image_data'];
    if(strpos($d, 'data:image') === 0) {
        echo "YES: Starts with data:image\n";
    } else {
        echo "NO: Binary data.\n";
    }
} else {
    echo "NO IMAGES\n";
}
