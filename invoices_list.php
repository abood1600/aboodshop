<?php include 'header.php'; ?>

<?php
$shop_filter = isset($_GET['shop']) ? $_GET['shop'] : '';
$shop_name_display = '';

if ($shop_filter == 'shop1') {
    $shop_name_display = 'محل عبدالملك';
} elseif ($shop_filter == 'shop2') {
    $shop_name_display = 'محل محمد عادل';
}

// Build Query
// We need to find invoices that have items from the selected shop.
// Since an invoice might (theoretically) mix items, we check if EXISTS sales with this shop in the invoice.
// However, 'shop_name' is on the sales record. 
// A cleaner way: Select invoices where ID IN (SELECT invoice_id FROM sales WHERE shop_name = ?)

// Search Logic
$search = isset($_GET['search']) ? $_GET['search'] : '';

$invoices = [];
if ($shop_filter) {
    $sql = "
        SELECT DISTINCT i.* 
        FROM invoices i
        JOIN sales s ON i.id = s.invoice_id
        WHERE s.shop_name = ?
    ";
    $params = [$shop_filter];

    if ($search) {
        $sql .= " AND (i.invoice_number LIKE ? OR i.client_name LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }

    $sql .= " ORDER BY i.created_at DESC";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $invoices = $stmt->fetchAll();
} else {
    // No shop filter (General List)
    $sql = "SELECT * FROM invoices WHERE 1=1";
    $params = [];
    
    if ($search) {
        $sql .= " AND (invoice_number LIKE ? OR client_name LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
    
    $sql .= " ORDER BY created_at DESC";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $invoices = $stmt->fetchAll();
    
    if(!$shop_filter) $shop_name_display = 'الكل';
}

$currency_symbol = getSetting('currency', 'ريال');
?>

<div class="row g-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-1">
            <h2 class="fw-bold mb-0 text-primary"><i class="fa-solid fa-file-invoice me-2"></i> سجل فواتير - <?= $shop_name_display ?></h2>
            <div class="d-flex gap-2">
                <a href="export_excel.php?type=invoices&shop_filter=<?= $shop_filter ?>" class="btn btn-premium btn-success">
                    <i class="fa-solid fa-file-excel me-1"></i> تصدير إكسل
                </a>
                <a href="shops.php" class="btn btn-premium btn-secondary"><i class="fa-solid fa-arrow-right me-1"></i> عودة</a>
            </div>
        </div>
        <p class="text-muted">استعراض وتدقيق فواتير المبيعات الصادرة.</p>
    </div>
</div>

<!-- Search Form -->
<div class="card-glass mb-4 shadow-sm">
    <form method="GET" class="row g-2 align-items-end">
        <?php if ($shop_filter): ?>
            <input type="hidden" name="shop" value="<?= $shop_filter ?>">
        <?php endif; ?>
        <div class="col-md-9">
            <input type="text" name="search" class="premium-input" placeholder="بحث برقم الفاتورة أو اسم العميل..." 
                   value="<?= isset($_GET['search']) ? htmlspecialchars($_GET['search']) : '' ?>">
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-premium btn-primary-pre w-100">بحث</button>
            <?php if(isset($_GET['search'])): ?>
                <a href="invoices_list.php<?= $shop_filter ? '?shop='.$shop_filter : '' ?>" class="btn btn-premium btn-secondary">إلغاء</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card-glass shadow-sm p-0 overflow-hidden">
    <div class="table-responsive">
        <table class="premium-table">
            <thead>
                <tr>
                    <th>رقم الفاتورة</th>
                    <th>العميل</th>
                    <th>التاريخ</th>
                    <th>الإجمالي (<?= $currency_symbol ?>)</th>
                    <th>عرض</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($invoices as $inv): ?>
                    <tr>
                        <td class="fw-bold text-primary">#<?= $inv['id'] ?> <small class="text-muted d-block" style="font-size: 0.75rem;"><?= $inv['invoice_number'] ?></small></td>
                        <td class="fw-bold text-dark"><?= htmlspecialchars($inv['client_name']) ?></td>
                        <td class="text-muted small"><?= date('Y-m-d h:i a', strtotime($inv['created_at'])) ?></td>
                        <td class="fw-bold"><?= number_format($inv['total_amount']) ?></td>
                        <td>
                            <a href="sales.php?invoice=<?= $inv['id'] ?>" class="btn btn-sm btn-outline-primary fw-bold">
                                <i class="fa-solid fa-eye me-1"></i> عرض
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($invoices)): ?>
                    <tr>
                        <td colspan="5" class="text-center py-5 text-muted">لا توجد فواتير مسجلة لهذا المحل.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'footer.php'; ?>