<?php
require 'db.php';
try {
    // Add base_price to models
    $db->exec("ALTER TABLE models ADD COLUMN IF NOT EXISTS base_price DECIMAL(10,2) DEFAULT 0");
    echo "Added base_price to models\n";
    
    // Add size and color to items if missing (just in case)
    $db->exec("ALTER TABLE items ADD COLUMN IF NOT EXISTS size TEXT DEFAULT NULL");
    $db->exec("ALTER TABLE items ADD COLUMN IF NOT EXISTS color TEXT DEFAULT NULL");
    echo "Added size/color to items\n";

    echo "Schema Fix Completed Successfully.";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>
