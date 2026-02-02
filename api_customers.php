<?php
require_once 'db.php';
require_once 'auth.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_new_customer'])) {
    
    if (!hasPermission('customers.manage') && !hasPermission('sales.add')) {
         echo json_encode(['success' => false, 'message' => 'Permission denied']);
         exit;
    }

    $name = trim($_POST['new_cust_name']);
    $phone = trim($_POST['new_cust_phone']);

    if (empty($name)) {
        echo json_encode(['success' => false, 'message' => 'Name is required']);
        exit;
    }

    try {
        $stmt = $db->prepare("INSERT INTO customers (name, phone) VALUES (?, ?)");
        $stmt->execute([$name, $phone ?: null]);
        $id = $db->lastInsertId();

        echo json_encode([
            'success' => true, 
            'id' => $id, 
            'name' => $name, 
            'message' => 'Customer added successfully'
        ]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid Request']);
?>
