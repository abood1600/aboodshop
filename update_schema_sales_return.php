<?php
require 'db.php';

try {
    // Check if column exists
    $check = $db->query("SELECT column_name, data_type FROM information_schema.columns WHERE table_name='sales' AND column_name='is_returned'")->fetch();

    if (!$check) {
        $db->exec("ALTER TABLE sales ADD COLUMN is_returned INTEGER DEFAULT 0");
        $db->exec("ALTER TABLE sales ADD COLUMN return_type TEXT DEFAULT NULL");
        echo "Column created as INTEGER.";
    } else if ($check['data_type'] === 'boolean') {
        // Safe conversion in Postgres: Drop default -> Convert type -> Set new default
        $db->exec("ALTER TABLE sales ALTER COLUMN is_returned DROP DEFAULT");
        $db->exec("ALTER TABLE sales ALTER COLUMN is_returned TYPE INTEGER USING (CASE WHEN is_returned THEN 1 ELSE 0 END)");
        $db->exec("ALTER TABLE sales ALTER COLUMN is_returned SET DEFAULT 0");
        echo "Column converted from BOOLEAN to INTEGER successfully.";
    } else {
        echo "Column already exists as " . $check['data_type'];
    }
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>
