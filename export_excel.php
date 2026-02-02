<?php
require_once 'db.php';
require_once 'auth.php';

// Check for permission – general reports view or export
if (!hasPermission('reports.view') && !hasPermission('reports.export')) {
    die("Unauthorized access.");
}

$type = isset($_GET['type']) ? $_GET['type'] : 'sales';
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
$shop_filter = isset($_GET['shop_filter']) ? $_GET['shop_filter'] : '';

$filename = "report_" . $type . "_" . date('Ymd_His') . ".xls";

// Output headers for Excel download (MIME type trick)
header('Content-Type: application/vnd.ms-excel; charset=utf-8');
header('Content-Disposition: attachment; filename=' . $filename);
header('Cache-Control: max-age=0');

// Start HTML output for Excel
echo '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">';
echo '<head><meta http-equiv="content-type" content="application/vnd.ms-excel; charset=UTF-8"></head>';
echo '<body>';
echo '<table border="1">';

if ($type == 'sales') {
    // Sales Report (By Model)
    $date_where = "date(sale_date) BETWEEN ? AND ?";
    $params = [$start_date, $end_date];
    if ($shop_filter) {
        $date_where .= " AND shop_name = ?";
        $params[] = $shop_filter;
    }

    $sql = "
        SELECT 
            m.name as model_name, 
            COUNT(*) as qty, 
            SUM(s.price) as total_price,
            STRING_AGG(DISTINCT s.shop_name::text, ', ') as locations
        FROM sales s 
        JOIN items i ON s.item_id = i.id 
        JOIN models m ON i.model_id = m.id
        WHERE $date_where
        GROUP BY m.id, m.name
        ORDER BY total_price DESC
    ";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    
    echo '<tr style="background-color: #f2f2f2; font-weight: bold;">';
    echo '<td>الموديل</td><td>العدد المباع</td><td>الإجمالي (ريال)</td><td>مواقع البيع</td>';
    echo '</tr>';
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        // Map shop names to Arabic
        $locs = explode(', ', $row['locations']);
        $locs_ar = [];
        foreach($locs as $l) {
            if ($l == 'shop1') $locs_ar[] = 'محل عبدالملك';
            elseif ($l == 'shop2') $locs_ar[] = 'محل محمد عادل';
            else $locs_ar[] = $l;
        }
        echo '<tr>';
        echo '<td>' . htmlspecialchars($row['model_name']) . '</td>';
        echo '<td>' . $row['qty'] . '</td>';
        echo '<td>' . number_format($row['total_price'], 2, '.', '') . '</td>';
        echo '<td>' . htmlspecialchars(implode(', ', $locs_ar)) . '</td>';
        echo '</tr>';
    }

} elseif ($type == 'production') {
    // Production Report (By Model)
    $sql = "
        SELECT 
            m.name as model_name, 
            COUNT(*) as qty, 
            SUM(i.production_cost) as total_cost,
            AVG(i.production_cost) as avg_cost
        FROM items i 
        JOIN models m ON i.model_id = m.id 
        WHERE date(i.production_date) BETWEEN ? AND ?
        GROUP BY m.id, m.name
        ORDER BY qty DESC
    ";
    $stmt = $db->prepare($sql);
    $stmt->execute([$start_date, $end_date]);

    echo '<tr style="background-color: #f2f2f2; font-weight: bold;">';
    echo '<td>الموديل</td><td>العدد المنتج</td><td>إجمالي التكلفة</td><td>متوسط التكلفة للقطعة</td>';
    echo '</tr>';
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo '<tr>';
        echo '<td>' . htmlspecialchars($row['model_name']) . '</td>';
        echo '<td>' . $row['qty'] . '</td>';
        echo '<td>' . number_format($row['total_cost'], 2, '.', '') . '</td>';
        echo '<td>' . number_format($row['avg_cost'], 2, '.', '') . '</td>';
        echo '</tr>';
    }

} elseif ($type == 'inventory') {
    // Inventory Snapshot
    $inv_where_loc = "items.location IN ('shop1', 'shop2', 'store')";
    if ($shop_filter == 'shop1') $inv_where_loc = "items.location = 'shop1'";
    if ($shop_filter == 'shop2') $inv_where_loc = "items.location = 'shop2'";

    $sql = "
        SELECT m.name, 
            SUM(CASE WHEN location='shop1' THEN 1 ELSE 0 END) as shop1,
            SUM(CASE WHEN location='shop2' THEN 1 ELSE 0 END) as shop2,
            SUM(CASE WHEN location='store' THEN 1 ELSE 0 END) as store,
            COUNT(items.id) as total
        FROM items 
        JOIN models m ON items.model_id = m.id
        WHERE $inv_where_loc
        GROUP BY m.id, m.name
    ";
    $stmt = $db->query($sql);

    echo '<tr style="background-color: #f2f2f2; font-weight: bold;">';
    echo '<td>الموديل</td><td>محل عبدالملك</td><td>محل محمد عادل</td><td>المخزن الرئيسي</td><td>الإجمالي الكلي</td>';
    echo '</tr>';
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo '<tr>';
        echo '<td>' . htmlspecialchars($row['name']) . '</td>';
        echo '<td>' . $row['shop1'] . '</td>';
        echo '<td>' . $row['shop2'] . '</td>';
        echo '<td>' . $row['store'] . '</td>';
        echo '<td>' . $row['total'] . '</td>';
        echo '</tr>';
    }

} elseif ($type == 'expenses') {
    // Expenses Report
    $sql = "SELECT * FROM expenses WHERE date(expense_date) BETWEEN ? AND ? ORDER BY expense_date DESC";
    $stmt = $db->prepare($sql);
    $stmt->execute([$start_date, $end_date]);

    echo '<tr style="background-color: #f2f2f2; font-weight: bold;">';
    echo '<td>المبلغ</td><td>البيان</td><td>التاريخ</td>';
    echo '</tr>';
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo '<tr>';
        echo '<td>' . number_format($row['amount'], 2, '.', '') . '</td>';
        echo '<td>' . htmlspecialchars($row['description']) . '</td>';
        echo '<td>' . htmlspecialchars($row['expense_date']) . '</td>';
        echo '</tr>';
    }

} elseif ($type == 'invoices') {
    // Invoices List
    // We optionally respect $shop_filter if called from invoices_list.php
    $sql = "SELECT * FROM invoices WHERE 1=1";
    $params = [];
    
    if ($shop_filter) {
        $sql = "
            SELECT DISTINCT i.* 
            FROM invoices i
            JOIN sales s ON i.id = s.invoice_id
            WHERE s.shop_name = ?
        ";
        $params[] = $shop_filter;
    }
    
    $sql .= " ORDER BY created_at DESC";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    echo '<tr style="background-color: #f2f2f2; font-weight: bold;">';
    echo '<td>رقم الفاتورة</td><td>العميل</td><td>التاريخ</td><td>الإجمالي</td><td>النوع</td><td>الحالة</td>';
    echo '</tr>';
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo '<tr>';
        echo '<td>#' . htmlspecialchars($row['id']) . '</td>';
        echo '<td>' . htmlspecialchars($row['client_name']) . '</td>';
        echo '<td>' . htmlspecialchars($row['created_at']) . '</td>';
        echo '<td>' . number_format($row['total_amount'], 2, '.', '') . '</td>';
        echo '<td>' . htmlspecialchars(($row['invoice_type'] == 'cash' ? 'نقدا' : 'آجل')) . '</td>';
        echo '<td>' . htmlspecialchars($row['status']) . '</td>';
        echo '</tr>';
    }
}

echo '</table>';
echo '</body></html>';
exit();
