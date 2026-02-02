<?php
function getPageTitle() { return "سجل العمليات الشامل"; }
require_once 'header.php';

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 50;
$offset = ($page - 1) * $limit;

// Fetch Data (Combined Sales & Movements)
// Similar query to index.php but with OFFSET/LIMIT
// Note: We need to do this efficiently. 
// A full UNION query with order might be heavy but given local deployment it's fine.

// We fetch slightly more to handle the sort in PHP if simple UNION isn't easy 
// OR we use SQL UNION.
// Let's use SQL UNION for correct pagination.

$sql = "
    SELECT type, model_name, from_loc, to_loc, qty, last_date, image_path FROM (
        SELECT 
            'move' as type,
            mo.name as model_name,
            m.from_loc,
            m.to_loc,
            COUNT(m.id) as qty,
            MAX(m.move_date) as last_date,
            mo.image_path
        FROM movements m
        JOIN items i ON m.item_id = i.id
        JOIN models mo ON i.model_id = mo.id
        GROUP BY mo.id, mo.name, m.from_loc, m.to_loc, to_char(m.move_date, 'YYYY-MM-DD HH24'), mo.image_path
        
        UNION ALL
        
        SELECT 
            'sale' as type,
            mo.name as model_name,
            s.shop_name as from_loc,
            'عميل' as to_loc,
            COUNT(s.id) as qty,
            MAX(s.sale_date) as last_date,
            mo.image_path
        FROM sales s
        JOIN items i ON s.item_id = i.id
        JOIN models mo ON i.model_id = mo.id
        WHERE s.is_returned::int = 0
        GROUP BY mo.id, mo.name, s.shop_name, to_char(s.sale_date, 'YYYY-MM-DD HH24'), mo.image_path
    ) AS combined_activities
    ORDER BY last_date DESC
    LIMIT $limit OFFSET $offset
";

$stmt = $db->query($sql);
$activities = $stmt->fetchAll();

$loc_names = [
    'factory' => 'المعمل', 'store' => 'المخزن', 'shop1' => 'محل عبدالملك',
    'shop2' => 'محل محمد عادل', 'sold' => 'مباع', 'عميل' => 'عميل'
];
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2 class="fw-bold mb-0 text-primary"><i class="fa-solid fa-clock-rotate-left me-2"></i> سجل العمليات الشامل</h2>
    <a href="index.php" class="btn btn-outline-secondary"><i class="fa-solid fa-arrow-right me-2"></i> عودة للرئيسية</a>
</div>

<div class="card-glass">
    <div class="table-responsive">
        <table class="premium-table">
            <thead>
                <tr>
                    <th>النوع</th>
                    <th>الموديل</th>
                    <th>الكمية</th>
                    <th>المسار (من -> إلى)</th>
                    <th>الوقت والتاريخ</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($activities)): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">لا توجد عمليات لعرضها.</td></tr>
                <?php endif; ?>

                <?php foreach ($activities as $act): ?>
                    <tr>
                        <td>
                            <?php if($act['type'] == 'sale'): ?>
                                <span class="badge-lux bg-success text-white">بيع</span>
                            <?php else: ?>
                                <span class="badge-lux bg-primary text-white">نقل</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <?php if($act['image_path']): ?>
                                    <img src="<?= htmlspecialchars($act['image_path']) ?>" class="rounded shadow-sm" style="width: 40px; height: 40px; object-fit: cover;">
                                <?php endif; ?>
                                <span class="fw-bold"><?= htmlspecialchars($act['model_name']) ?></span>
                            </div>
                        </td>
                        <td><span class="fw-bold text-gold fs-5"><?= $act['qty'] ?></span></td>
                        <td>
                            <span class="badge bg-light text-dark border"><?= $loc_names[$act['from_loc']] ?? $act['from_loc'] ?></span>
                            <i class="fa-solid fa-arrow-left text-muted mx-2"></i>
                            <span class="badge bg-light text-dark border"><?= $loc_names[$act['to_loc']] ?? $act['to_loc'] ?></span>
                        </td>
                        <td class="text-muted" dir="ltr">
                            <?= date('Y-m-d h:i A', strtotime($act['last_date'])) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Simple Pagination -->
    <div class="d-flex justify-content-center mt-4 gap-2">
        <?php if ($page > 1): ?>
            <a href="?page=<?= $page - 1 ?>" class="btn btn-outline-primary"><i class="fa-solid fa-chevron-right me-1"></i> السابق</a>
        <?php endif; ?>
        
        <?php if (count($activities) == $limit): ?>
            <a href="?page=<?= $page + 1 ?>" class="btn btn-outline-primary">التالي <i class="fa-solid fa-chevron-left ms-1"></i></a>
        <?php endif; ?>
    </div>
</div>

<?php require_once 'footer.php'; ?>
