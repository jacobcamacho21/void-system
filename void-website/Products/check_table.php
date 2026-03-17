<?php
include_once '../../config/dbInventory.php';
$result = $conn->query('DESCRIBE products');
if ($result) {
    echo '<pre>';
    while ($row = $result->fetch_assoc()) {
        echo $row['Field'] . ' - ' . $row['Type'] . "\n";
    }
    echo '</pre>';
} else {
    echo 'Error: ' . $conn->error;
}
?>