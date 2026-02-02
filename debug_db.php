<?php
require_once 'db.php';

try {
    echo "<h1>Database Diagnostics</h1>";
    
    // Check Items Count
    $count = $db->query("SELECT COUNT(*) FROM items")->fetchColumn();
    echo "Total Items: " . $count . "<br>";
    
    // Check Tailors
    $count = $db->query("SELECT COUNT(*) FROM tailors")->fetchColumn();
    echo "Total Tailors: " . $count . "<br>";
    
    // Check Models
    $count = $db->query("SELECT COUNT(*) FROM models")->fetchColumn();
    echo "Total Models: " . $count . "<br>";

    // Check Factory Items specifically
    $count = $db->query("SELECT COUNT(*) FROM items WHERE location = 'factory'")->fetchColumn();
    echo "Items in Factory: " . $count . "<br>";

    // Show raw items if any
    if ($count > 0) {
        $stmt = $db->query("SELECT * FROM items LIMIT 5");
        echo "<pre>";
        print_r($stmt->fetchAll());
        echo "</pre>";
    }

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>
