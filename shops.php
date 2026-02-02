<?php include 'header.php'; ?>
<?php checkPermission('sales'); ?>

<?php
// Determine Mode: Landing or Detail
$shop_id = isset($_GET['shop_id']) ? $_GET['shop_id'] : null;
$currency_symbol = getSetting('currency', 'ريال');

// Helper: Get Shop Name
function getShopName($key) {
    if ($key == 'shop1') return 'محل عبدالملك';
    if ($key == 'shop2') return 'محل محمد عادل';
    return 'محل غير معروف';
}

// ----------------------
// DETAIL MODE
// ----------------------
if ($shop_id):
    $shop_name = getShopName($shop_id);

    // 1. Fetch Stats
    $stats = $db->prepare("
        SELECT COUNT(*) as sold_count, COALESCE(SUM(price), 0) as revenue 
        FROM sales WHERE shop_name = ?
    ");
    $stats->execute([$shop_id]);
    $stats_data = $stats->fetch();

    // 2. Fetch Inventory
    $inv_stmt = $db->prepare("
        SELECT m.name as model_name, m.id as model_id, COUNT(i.id) as qty
        FROM items i
        JOIN models m ON i.model_id = m.id
        WHERE i.location = ?
        GROUP BY m.id, m.name
        ORDER BY m.id DESC
    ");
    $inv_stmt->execute([$shop_id]);
    $inventory = $inv_stmt->fetchAll();

    // 3. Fetch Invoices (Recent 10)
    // Search Logic
    $search_query = isset($_GET['search']) ? $_GET['search'] : '';
    $sql = "
        SELECT DISTINCT i.id, i.invoice_number, i.client_name, i.total_amount, i.created_at, 
        (SELECT COUNT(*) FROM sales s2 WHERE s2.invoice_id = i.id) as item_count
        FROM invoices i
        JOIN sales s ON i.id = s.invoice_id
        WHERE s.shop_name = ?
    ";
    
    $params = [$shop_id];
    if ($search_query) {
        $sql .= " AND (i.invoice_number LIKE ? OR i.client_name LIKE ?)";
        $params[] = "%$search_query%";
        $params[] = "%$search_query%";
    }
    
    $sql .= " ORDER BY i.created_at DESC LIMIT 20";
    
    $inv_stmt = $db->prepare($sql);
    $inv_stmt->execute($params);
    $invoices = $inv_stmt->fetchAll();
?>

<div class="row g-4 mb-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-1">
            <h2 class="fw-bold mb-0 text-primary"><i class="fa-solid fa-store me-2"></i> <?= $shop_name ?></h2>
            <a href="shops.php" class="btn btn-premium btn-secondary"><i class="fa-solid fa-arrow-right me-1"></i> عودة</a>
        </div>
        <p class="text-muted">نظرة عامة على المخزون والمبيعات لهذا الفرع.</p>
    </div>
</div>

<!-- Stats Row -->
<div class="row g-4 mb-4">
    <div class="col-md-6">
        <div class="stat-card">
            <div class="d-flex align-items-center">
                <div class="stat-icon bg-success bg-opacity-10 text-success p-3 rounded-circle me-3">
                    <i class="fa-solid fa-chart-line fs-4"></i>
                </div>
                <div class="stat-info">
                    <h4 class="stat-value text-success mb-0"><?= number_format($stats_data['revenue']) ?> <?= $currency_symbol ?></h4>
                    <p class="stat-label small mb-0">إجمالي المبيعات</p>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="stat-card">
            <div class="d-flex align-items-center">
                <div class="stat-icon bg-primary bg-opacity-10 text-primary p-3 rounded-circle me-3">
                    <i class="fa-solid fa-tags fs-4"></i>
                </div>
                <div class="stat-info">
                    <h4 class="stat-value text-primary mb-0"><?= $stats_data['sold_count'] ?></h4>
                    <p class="stat-label small mb-0">قطع مباعة</p>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="grid-2">
    <!-- Inventory Column -->
    <div class="card-glass shadow-sm">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h5 class="fw-bold mb-0 text-primary"><i class="fa-solid fa-boxes-stacked me-2"></i> المخزون الحالي</h5>
            <button class="btn btn-sm btn-gold btn-premium" data-bs-toggle="modal" data-bs-target="#transferModal">
                <i class="fa-solid fa-shuffle me-1"></i> تحويل / تصحيح
            </button>
        </div>

        <input type="text" id="invSearch" class="premium-input mb-4" placeholder="بحث عن موديل..." onkeyup="filterTable('invTable', this.value)">
        
        <div class="table-responsive" style="max-height: 450px;">
            <table class="premium-table" id="invTable">
                <thead>
                    <tr>
                        <th>الموديل</th>
                        <th>العدد</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($inventory)): ?>
                        <tr><td colspan="2" class="text-center text-muted">المخزون فارغ</td></tr>
                    <?php else: ?>
                        <?php foreach($inventory as $item): ?>
                            <tr>
                                <td class="fw-bold text-dark"><?= htmlspecialchars($item['model_name']) ?></td>
                                <td><span class="badge-lux bg-light text-dark border fw-bold"><?= $item['qty'] ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Invoices Column -->
    <div class="card-glass shadow-sm">
        <h5 class="fw-bold mb-4 text-primary"><i class="fa-solid fa-file-invoice-dollar me-2"></i> الفواتير الأخيرة</h5>
        
        <form method="GET" class="d-flex gap-2 mb-4">
            <input type="hidden" name="shop_id" value="<?= $shop_id ?>">
            <input type="text" name="search" class="premium-input" placeholder="رقم الفاتورة او اسم العميل..." value="<?= htmlspecialchars($search_query) ?>">
            <button type="submit" class="btn btn-premium btn-primary-pre">بحث</button>
            <?php if($search_query): ?>
                <a href="shops.php?shop_id=<?= $shop_id ?>" class="btn btn-premium btn-secondary">x</a>
            <?php endif; ?>
        </form>

        <div class="table-responsive" style="max-height: 400px;">
            <table class="premium-table">
                <thead>
                    <tr>
                        <th>رقم الفاتورة</th>
                        <th>العميل</th>
                        <th>المبلغ (<?= $currency_symbol ?>)</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($invoices as $inv): ?>
                        <tr>
                            <td class="text-primary fw-bold">#<?= $inv['invoice_number'] ?: $inv['id'] ?></td>
                            <td class="text-dark fw-bold"><?= htmlspecialchars($inv['client_name']) ?></td>
                            <td class="fw-bold"><?= number_format($inv['total_amount']) ?></td>
                            <td class="text-end"><a href="sales.php?invoice=<?= $inv['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-eye"></i></a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="text-center mt-4">
            <a href="invoices_list.php?shop=<?= $shop_id ?>" class="btn btn-premium btn-gold btn-sm w-100 py-2">عرض كل الفواتير <i class="fa-solid fa-angles-left ms-1"></i></a>
        </div>
    </div>
</div>

<!-- Stock Transfer Modal -->
<div class="modal fade" id="transferModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="stock_transfer.php" method="POST">
                <input type="hidden" name="location" value="<?= $shop_id ?>">
                <input type="hidden" name="return_url" value="shops.php?shop_id=<?= $shop_id ?>">
                
                <div class="modal-header">
                    <h5 class="modal-title">تحويل / تغيير نوع الفساتين</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <p class="text-muted small mb-4">يمكنك استخدام هذه الخاصية لنقل عدد معين من الفساتين من "موديل" إلى "موديل آخر" داخل نفس المحل.</p>
                    
                    <div class="mb-3">
                        <label class="form-label small fw-bold">من موديل (المصدر)</label>
                        <select name="from_model_id" class="premium-input form-select" required>
                            <option value="">-- اختر الموديل --</option>
                            <?php foreach($inventory as $item): ?>
                                <option value="<?= $item['model_id'] ?>"><?= $item['model_name'] ?> (المتوفر: <?= $item['qty'] ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold">إلى موديل (الهدف)</label>
                        <?php $all_models = $db->query("SELECT * FROM models ORDER BY name")->fetchAll(); ?>
                        <select name="to_model_id" class="premium-input form-select" required>
                            <option value="">-- اختر الموديل الجديد --</option>
                            <?php foreach($all_models as $m): ?>
                                <option value="<?= $m['id'] ?>"><?= $m['name'] ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold">العدد</label>
                        <input type="text" name="qty" class="premium-input" min="1" required placeholder="كم حبة؟" inputmode="numeric" oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                    </div>
                </div>
                <div class="modal-footer border-0 p-4 pt-0">
                    <button type="button" class="btn btn-premium btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-premium btn-gold-pre">تنفيذ التحويل</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function filterTable(tableId, query) {
    const filter = query.toUpperCase();
    const table = document.getElementById(tableId);
    const tr = table.getElementsByTagName('tr');
    for (let i = 1; i < tr.length; i++) {
        let visible = false;
        const tds = tr[i].getElementsByTagName('td');
        for (let j = 0; j < tds.length; j++) {
            if (tds[j].textContent.toUpperCase().indexOf(filter) > -1) {
                visible = true;
            }
        }
        tr[i].style.display = visible ? "" : "none";
    }
}
</script>

<?php else: ?>


    <div class="text-center mb-5 mt-4">
        <h2 class="fw-bold text-primary"><i class="fa-solid fa-store me-2"></i> إدارة المحلات والفروع</h2>
        <p class="text-muted">اختر المحل لعرض التفاصيل، الجرد الحالي، وسجل المبيعات.</p>
    </div>

    <div class="row justify-content-center g-4">
        <!-- Shop 1 -->
        <div class="col-md-5">
            <div class="card-glass p-5 text-center hover-scale border-top border-primary border-5" style="cursor: pointer;" onclick="window.location='shops.php?shop_id=shop1'">
                <div class="display-3 mb-4 text-primary"><i class="fa-solid fa-store"></i></div>
                <h3 class="fw-bold mb-3">محل عبدالملك</h3>
                <p class="text-muted small mb-4">الدخول لاستعراض مبيعات ومخزون فرع عبدالملك.</p>
                <a href="shops.php?shop_id=shop1" class="btn btn-premium btn-primary-pre px-4">فتح الفرع <i class="fa-solid fa-chevron-left ms-1"></i></a>
            </div>
        </div>

        <!-- Shop 2 -->
        <div class="col-md-5">
            <div class="card-glass p-5 text-center hover-scale border-top border-secondary border-5" style="cursor: pointer;" onclick="window.location='shops.php?shop_id=shop2'">
                <div class="display-3 mb-4 text-secondary"><i class="fa-solid fa-shop"></i></div>
                <h3 class="fw-bold mb-3">محل محمد عادل</h3>
                <p class="text-muted small mb-4">الدخول لاستعراض مبيعات ومخزون فرع محمد عادل.</p>
                <a href="shops.php?shop_id=shop2" class="btn btn-premium btn-secondary px-4">فتح الفرع <i class="fa-solid fa-chevron-left ms-1"></i></a>
            </div>
        </div>
    </div>

    <style>
        .hover-scale { transition: transform 0.2s; }
        .hover-scale:hover { transform: scale(1.02); box-shadow: 0 10px 20px rgba(0,0,0,0.1); }
    </style>
<?php endif; ?>

<?php include 'footer.php'; ?>