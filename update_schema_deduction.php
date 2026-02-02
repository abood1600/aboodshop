<?php
include 'db.php';

try {
    // Add to tailors
    $db->exec("ALTER TABLE tailors ADD COLUMN daily_deduction DECIMAL(10,2) DEFAULT 2000");
    echo "Added daily_deduction to tailors.<br>";
} catch (PDOException $e) {
    echo "Column daily_deduction likely already exists in tailors or error: " . $e->getMessage() . "<br>";
}

try {
    // Add to staff
    $db->exec("ALTER TABLE staff ADD COLUMN daily_deduction DECIMAL(10,2) DEFAULT 2000");
    echo "Added daily_deduction to staff.<br>";
} catch (PDOException $e) {
    echo "Column daily_deduction likely already exists in staff or error: " . $e->getMessage() . "<br>";
}

echo "Database schema update check complete.";
?>