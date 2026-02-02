<?php
// migrate_to_pg.php
// Script to migrate data from SQLite to PostgreSQL

// 1. Connect to PostgreSQL (New DB)
require_once 'db.php'; // This establishes $db as the PgSQL connection
$pg = $db;

echo "<h2>Starting Migration...</h2>";

try {
    // 2. Connect to SQLite (Old DB)
    $sqlite = new PDO('sqlite:database.sqlite');
    $sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $sqlite->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    echo "Connected to SQLite database.<br>";
} catch (PDOException $e) {
    die("Could not connect to SQLite database: " . $e->getMessage());
}

// Helper: Sanitize UTF-8
function cleanUtf8($str) {
    if (is_string($str)) {
        // Replace invalid utf8 sequences with proper replacement char
        // Let's use iconv with //IGNORE to strip bad bytes
        return iconv('UTF-8', 'UTF-8//IGNORE', $str);
    }
    return $str;
}

// Helper to migrate a table
function migrateTable($tableName, $sqlite, $pg) {
    echo "<h3>Migrating table: $tableName</h3>";
    
    try {
        // Check if table exists in SQLite
        $stmt = $sqlite->query("SELECT name FROM sqlite_master WHERE type='table' AND name='$tableName'");
        if (!$stmt->fetch()) {
            echo "Table $tableName does not exist in SQLite. Skipping.<br>";
            return;
        }

        // Get all data from SQLite
        $data = $sqlite->query("SELECT * FROM $tableName")->fetchAll();
        $count = count($data);
        echo "Found $count rows in SQLite.<br>";

        if ($count == 0) return;

        // Prepare Insert Statement for PgSQL
        $columns = array_keys($data[0]);
        $colsStr = implode(", ", $columns);
        $placeholders = implode(", ", array_fill(0, count($columns), "?"));
        
        // Use ON CONFLICT to avoid transaction aborts
        // Assuming 'id' is always the Primary Key or unique constraint.
        // Most tables have 'id' as PK. 
        // Items uses serial_number as unique too.
        // Simpler approach: ON CONFLICT DO NOTHING implies we skip duplicates.
        
        $sql = "INSERT INTO $tableName ($colsStr) VALUES ($placeholders) ON CONFLICT DO NOTHING";
        
        $pg->beginTransaction();
        $insertStmt = $pg->prepare($sql);
        
        foreach ($data as $row) {
            // Data cleanup
            if (isset($row['is_on_vacation'])) {
                $row['is_on_vacation'] = $row['is_on_vacation'] ? 'true' : 'false';
            }

            foreach ($row as $key => $val) {
                if ($val === '') {
                    $row[$key] = null;
                } else {
                    // Clean UTF8
                    $row[$key] = cleanUtf8($val);
                }
            }

            $insertStmt->execute(array_values($row));
        }
        $pg->commit();
        echo "Successfully migrated $tableName.<br>";

        // Reset Sequence for Serial ID
        $pk = 'id'; 
        try {
            $maxId = $pg->query("SELECT MAX($pk) FROM $tableName")->fetchColumn();
            if ($maxId) {
                $maxId++;
                $seqName = $tableName . "_" . $pk . "_seq";
                $pg->exec("SELECT setval('$seqName', $maxId, false)");
                echo "Updated sequence for $tableName.<br>";
            }
        } catch (Exception $e) {
            // ignore
        }

    } catch (Exception $e) {
        if ($pg->inTransaction()) {
            $pg->rollBack();
        }
        echo "<span style='color:red'>Error migrating $tableName: " . $e->getMessage() . "</span><br>";
    }
}

// Order matters due to foreign keys!
$pg->exec("DELETE FROM users WHERE username = 'admin'");

$tables = [
    'users',
    'tailors',
    'models', 
    'staff', 
    'invoices', 
    'items', 
    'sales',
    'movements',
    'expenses',
    'tailor_payments',
    'staff_payments'
];

foreach ($tables as $table) {
    migrateTable($table, $sqlite, $pg);
}

echo "<h2>Migration Completed.</h2>";
?>
