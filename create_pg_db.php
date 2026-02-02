<?php
// create_pg_db.php
require_once 'config.php';

try {
    // Connect to default 'postgres' database to create the new one
    $dsn = "pgsql:host=$host;dbname=postgres";
    $pdo = new PDO($dsn, $user, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "Connected to PostgreSQL server successfully.<br>";

    // Check if database exists
    $stmt = $pdo->query("SELECT 1 FROM pg_database WHERE datname = '$dbname'");
    if ($stmt->fetchColumn()) {
        echo "Database '$dbname' already exists.<br>";
    } else {
        // Create database
        $pdo->exec("CREATE DATABASE $dbname");
        echo "Database '$dbname' created successfully.<br>";
    }

} catch (PDOException $e) {
    die("Error: " . $e->getMessage() . "<br>Could not connect to PostgreSQL. Please check your password in config.php and ensure PostgreSQL service is running.");
}
?>
