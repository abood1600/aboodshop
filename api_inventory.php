<?php
require_once 'db.php';
require_once 'auth.php';

header('Content-Type: application/json');

if (!hasPermission('inventory.view')) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($action === 'get_stock') {
    $model_id = $_GET['model_id'];
    $location = $_GET['location'];
    
    $stmt = $db->prepare("SELECT COUNT(*) FROM items WHERE model_id = ? AND location = ? AND sold_date IS NULL");
    $stmt->execute([$model_id, $location]);
    $count = $stmt->fetchColumn();
    
    echo json_encode(['success' => true, 'count' => (int)$count]);
    exit;
}

if ($action === 'get_items') {
    $model_id = $_GET['model_id'];
    // Fetch all items for this model that are NOT sold (or show sold too? Maybe just stock for now)
    // Let's show all but distinguish sold.
    $stmt = $db->prepare("SELECT i.*, i.production_date as created_at, t.name as tailor_name 
                          FROM items i 
                          LEFT JOIN tailors t ON i.tailor_id = t.id 
                          WHERE i.model_id = ? 
                          ORDER BY i.production_date DESC");
    $stmt->execute([$model_id]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode(['success' => true, 'data' => $items]);
    exit;
}

if ($action === 'delete_item') {
    if (!hasPermission('inventory.move')) {
        echo json_encode(['success' => false, 'message' => 'Permission denied']);
        exit;
    }
    
    $id = $_POST['id'];
    // Check if sold?
    $stmt = $db->prepare("SELECT location FROM items WHERE id = ?");
    $stmt->execute([$id]);
    $check = $stmt->fetchColumn();
    if ($check === 'sold') {
        echo json_encode(['success' => false, 'message' => 'Cannot delete sold item via Inventory. Use Sales Return.']);
        exit;
    }
    
    $db->prepare("DELETE FROM items WHERE id=?")->execute([$id]);
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'update_item') {
    if (!hasPermission('inventory.move')) {
        echo json_encode(['success' => false, 'message' => 'Permission denied']);
        exit;
    }
    
    $id = $_POST['id'];
    $location = $_POST['location'] ?? null;
    $serial = $_POST['serial_number'] ?? null;
    $cost = isset($_POST['production_cost']) ? (float)$_POST['production_cost'] : null;

    $sql = "UPDATE items SET ";
    $updates = [];
    $params = [];

    if ($location !== null) { $updates[] = "location = ?"; $params[] = $location; }
    if ($serial !== null) { $updates[] = "serial_number = ?"; $params[] = $serial; }
    if ($cost !== null) { $updates[] = "production_cost = ?"; $params[] = $cost; }

    if (empty($updates)) {
        echo json_encode(['success' => false, 'message' => 'No fields to update']);
        exit;
    }

    $sql .= implode(", ", $updates) . " WHERE id = ?";
    $params[] = $id;
    
    $db->prepare($sql)->execute($params);
    echo json_encode(['success' => true]);
    exit;
}
if ($action === 'batch_update_items') {
    if (!hasPermission('inventory.move')) {
        echo json_encode(['success' => false, 'message' => 'Permission denied']);
        exit;
    }
    
    $model_id = $_POST['model_id'];
    $from_location = $_POST['from_location'];
    $to_location = $_POST['to_location'] ?? null;
    $new_cost = isset($_POST['new_cost']) ? (float)$_POST['new_cost'] : null;
    $quantity = isset($_POST['quantity']) ? (int)$_POST['quantity'] : null;

    if ($to_location) {
        // Move items
        $db->beginTransaction();
        try {
            // Get the item IDs first to log them
            $stmt = $db->prepare("SELECT id, location FROM items 
                                 WHERE model_id = ? AND location = ? AND sold_date IS NULL
                                 LIMIT ?");
            $stmt->execute([$model_id, $from_location, $quantity]);
            $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (!empty($items)) {
                $ids = array_column($items, 'id');
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                
                // Update locations
                $updateSql = "UPDATE items SET location = ? WHERE id IN ($placeholders)";
                $db->prepare($updateSql)->execute(array_merge([$to_location], $ids));

                // Log movements
                $logStmt = $db->prepare("INSERT INTO movements (item_id, from_loc, to_loc) VALUES (?, ?, ?)");
                foreach ($ids as $id) {
                    $logStmt->execute([$id, $from_location, $to_location]);
                }
            }
            $db->commit();
        } catch (Exception $e) {
            $db->rollBack();
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            exit;
        }
    }

    if ($new_cost !== null) {
        // Update cost for all in this model + location
        $sql = "UPDATE items SET production_cost = ? WHERE model_id = ? AND location = ? AND sold_date IS NULL";
        $db->prepare($sql)->execute([$new_cost, $model_id, $from_location]);
    }

    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'batch_delete_items') {
    if (!hasPermission('inventory.move')) {
        echo json_encode(['success' => false, 'message' => 'Permission denied']);
        exit;
    }
    
    $model_id = $_POST['model_id'];
    $location = $_POST['location'];
    $quantity = isset($_POST['quantity']) && $_POST['quantity'] !== '' ? (int)$_POST['quantity'] : null;

    if ($quantity !== null && $quantity > 0) {
        // Quantified delete
        $sql = "DELETE FROM items WHERE id IN (
                    SELECT id FROM items 
                    WHERE model_id = ? AND location = ? AND sold_date IS NULL 
                    AND id NOT IN (SELECT item_id FROM sales)
                    LIMIT ?
                )";
        $stmt = $db->prepare($sql);
        $stmt->execute([$model_id, $location, $quantity]);
    } else {
        // Delete all available
        $sql = "DELETE FROM items WHERE model_id = ? AND location = ? AND sold_date IS NULL 
                AND id NOT IN (SELECT item_id FROM sales)";
        $stmt = $db->prepare($sql);
        $stmt->execute([$model_id, $location]);
    }
    $deleted_count = $stmt->rowCount();
    
    echo json_encode(['success' => true, 'deleted_count' => $deleted_count]);
    exit;
}
?>
