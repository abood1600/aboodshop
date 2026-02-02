<?php
require_once 'db.php';
header('Content-Type: application/json');

// Ensure user is logged in
session_start();
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$query = $_GET['q'] ?? '';
if (strlen($query) < 2) {
    echo json_encode(['success' => true, 'results' => []]);
    exit;
}

$results = [];

try {
    // 1. Search Models
    $stmt = $db->prepare("SELECT id, name, description, image_path FROM models WHERE name LIKE ? OR description LIKE ? LIMIT 5");
    $stmt->execute(["%$query%", "%$query%"]);
    while ($row = $stmt->fetch()) {
        $results[] = [
            'type' => 'model',
            'label' => $row['name'],
            'sub' => 'موديل',
            'img' => $row['image_path'],
            'url' => 'models.php?search=' . urlencode($row['name'])
        ];
    }

    // 2. Search Customers
    $stmt = $db->prepare("SELECT id, name, phone FROM customers WHERE name LIKE ? OR phone LIKE ? LIMIT 5");
    $stmt->execute(["%$query%", "%$query%"]);
    while ($row = $stmt->fetch()) {
        $results[] = [
            'type' => 'customer',
            'label' => $row['name'],
            'sub' => 'عميل - ' . $row['phone'],
            'url' => 'customer_details.php?id=' . $row['id']
        ];
    }

    // 3. Search Invoices
    $invoice_query = "%$query%";
    $stmt = $db->prepare("SELECT id, invoice_number, client_name, total_amount FROM invoices WHERE id::text LIKE ? OR invoice_number LIKE ? OR client_name LIKE ? LIMIT 5");
    $stmt->execute([$invoice_query, $invoice_query, $invoice_query]);
    while ($row = $stmt->fetch()) {
        $results[] = [
            'type' => 'invoice',
            'label' => 'فاتورة #' . ($row['invoice_number'] ?: $row['id']),
            'sub' => $row['client_name'] . ' (' . number_format($row['total_amount']) . ')',
            'url' => 'sales.php?invoice=' . $row['id']
        ];
    }

    echo json_encode(['success' => true, 'results' => $results]);

} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => 'Database Error']);
}
