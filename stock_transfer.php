<?php
include 'db.php';
include 'auth.php';

// Check permissions
checkPermission('inventory'); // Or sales, depending on policy

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $from_model = (int) $_POST['from_model_id'];
    $to_model = (int) $_POST['to_model_id'];
    $qty = (int) $_POST['qty'];
    $location = $_POST['location']; 
    $return_url = $_POST['return_url'] ?: 'shops.php';

    if ($from_model == $to_model) {
        $_SESSION['msg'] = ['title' => 'تنبيه', 'text' => 'لا يمكن التحويل لنفس الموديل!', 'icon' => 'warning'];
        header("Location: $return_url");
        exit;
    }

    if ($qty <= 0) {
        $_SESSION['msg'] = ['title' => 'خطأ', 'text' => 'الكمية يجب أن تكون أكبر من صفر', 'icon' => 'error'];
        header("Location: $return_url");
        exit;
    }

    try {
        $db->beginTransaction();

        $stmt = $db->prepare("SELECT id FROM items WHERE model_id = ? AND location = ? ORDER BY id ASC LIMIT ?");
        $stmt->execute([$from_model, $location, $qty]);
        $items = $stmt->fetchAll(PDO::FETCH_COLUMN);

        if (count($items) < $qty) {
            throw new Exception("الكمية المتوفرة غير كافية للتحويل.");
        }

        $update_start = $db->prepare("UPDATE items SET model_id = ? WHERE id = ?");
        foreach ($items as $id) {
            $update_start->execute([$to_model, $id]);
        }

        $db->commit();
        $_SESSION['msg'] = ['title' => 'تم بنجاح', 'text' => "تم تحويل $qty قطعة بنجاح.", 'icon' => 'success'];

    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['msg'] = ['title' => 'خطأ', 'text' => $e->getMessage(), 'icon' => 'error'];
    }
    header("Location: $return_url");
    exit;
}
?>
