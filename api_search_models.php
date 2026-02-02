<?php
require_once 'db.php';
require_once 'auth.php';

header('Content-Type: application/json');

if (!isset($_GET['q'])) {
    echo json_encode([]);
    exit;
}

$query = $_GET['q'];
$location = isset($_GET['location']) ? $_GET['location'] : 'store';

if ($location === 'all') {
    // Search in all locations
    $stmt = $db->prepare("
        SELECT m.id, m.name, m.base_price, m.image_path,
        (SELECT COUNT(*) FROM items i WHERE i.model_id = m.id AND i.location IN ('shop1', 'shop2', 'store') AND i.sold_date IS NULL) as stock_qty
        FROM models m
        WHERE m.name LIKE ?
        ORDER BY m.id DESC
        LIMIT 20
    ");
    $stmt->execute(["%$query%"]);
} else {
    // Search in specific location
    $stmt = $db->prepare("
        SELECT m.id, m.name, m.base_price, m.image_path,
        (SELECT COUNT(*) FROM items i WHERE i.model_id = m.id AND i.location = ? AND i.sold_date IS NULL) as stock_qty
        FROM models m
        WHERE m.name LIKE ?
        ORDER BY m.id DESC
        LIMIT 20
    ");
    $stmt->execute([$location, "%$query%"]);
}

$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode($results);
?>
