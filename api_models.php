<?php
require_once 'db.php';
require_once 'auth.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($action === 'list') {
    $stmt = $db->query("SELECT * FROM models ORDER BY id DESC");
    $models = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['success' => true, 'data' => $models]);
    exit;
}

if ($action === 'add' || $action === 'update') {
    if (!hasPermission('production.add')) {
        echo json_encode(['success' => false, 'message' => 'Permission denied']);
        exit;
    }

    $id = $_POST['id'] ?? null;
    $name = $_POST['name'] ?? '';
    $desc = $_POST['description'] ?? '';
    $price = $_POST['base_price'] ?? 0;
    
    if (empty($name)) {
        echo json_encode(['success' => false, 'message' => 'Name is required']);
        exit;
    }

    $image_path = $_POST['existing_image'] ?? null;
    if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
        $upload_dir = 'uploads/models/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
        
        // Delete old image if exists
        if ($image_path && file_exists($image_path)) {
            unlink($image_path);
        }

        $ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
        $filename = uniqid('model_') . '.' . $ext;
        $image_path = $upload_dir . $filename;
        move_uploaded_file($_FILES['image']['tmp_name'], $image_path);
    }

    if ($action === 'add') {
        $stmt = $db->prepare("INSERT INTO models (name, description, base_price, image_path) VALUES (?, ?, ?, ?)");
        $stmt->execute([$name, $desc, $price, $image_path]);
        $new_id = $db->lastInsertId();
        echo json_encode(['success' => true, 'message' => 'Model added successfully', 'id' => $new_id]);
    } else {
        $stmt = $db->prepare("UPDATE models SET name = ?, description = ?, base_price = ?, image_path = ? WHERE id = ?");
        $stmt->execute([$name, $desc, $price, $image_path, $id]);
        echo json_encode(['success' => true, 'message' => 'Model updated successfully']);
    }
    exit;
}

if ($action === 'delete') {
    if (!hasPermission('production.delete')) {
        echo json_encode(['success' => false, 'message' => 'Permission denied']);
        exit;
    }

    $id = $_POST['id'] ?? null;
    if (!$id) {
        echo json_encode(['success' => false, 'message' => 'ID is required']);
        exit;
    }

    // Check if model has items
    $stmt = $db->prepare("SELECT COUNT(*) FROM items WHERE model_id = ?");
    $stmt->execute([$id]);
    if ($stmt->fetchColumn() > 0) {
        echo json_encode(['success' => false, 'message' => 'Cannot delete model with existing items production.']);
        exit;
    }

    // Get image path to delete file
    $stmt = $db->prepare("SELECT image_path FROM models WHERE id = ?");
    $stmt->execute([$id]);
    $image_path = $stmt->fetchColumn();
    if ($image_path && file_exists($image_path)) {
        unlink($image_path);
    }

    $stmt = $db->prepare("DELETE FROM models WHERE id = ?");
    $stmt->execute([$id]);
    echo json_encode(['success' => true, 'message' => 'Model deleted successfully']);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action']);
?>
