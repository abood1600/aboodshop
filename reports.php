<?php 
function getPageTitle() { return "التقارير الإحصائية"; }
include 'header.php'; 
?>
<?php
checkPermission('reports.view');

$currency_symbol = getSetting('currency', 'ريال');

// Date Filter
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
$shop_filter = isset($_GET['shop_filter']) ? $_GET['shop_filter'] : '';

// --- DATA QUERIES ---
$date_where = "date(sale_date) BETWEEN ? AND ?";
$params = [$start_date, $end_date];
if ($shop_filter) { $date_where .= " AND shop_name = ?"; $params[] = $shop_filter; }

// 1. Financials
$income_val = $db->prepare("SELECT SUM(price) FROM sales WHERE $date_where AND is_returned::integer = 0");
$income_val->execute($params);
$income_val = $income_val->fetchColumn() ?: 0;

$expenses_val = $db->prepare("SELECT SUM(amount) FROM expenses WHERE date(expense_date) BETWEEN ? AND ?");
$expenses_val->execute([$start_date, $end_date]);
$expenses_val = $expenses_val->fetchColumn() ?: 0;

$tailor_pay_val = $db->prepare("SELECT SUM(amount) FROM tailor_payments WHERE payment_type != 'withdrawal' AND date(payment_date) BETWEEN ? AND ?");
$tailor_pay_val->execute([$start_date, $end_date]);
$tailor_pay_val = $tailor_pay_val->fetchColumn() ?: 0;

$net_profit = $income_val - ($expenses_val + $tailor_pay_val);

// 2. Models & Tailors
$shop_sales = $db->prepare("SELECT shop_name, SUM(price) as total FROM sales WHERE $date_where AND is_returned::integer = 0 GROUP BY shop_name");
$shop_sales->execute($params);
$shop_sales_data = $shop_sales->fetchAll(PDO::FETCH_KEY_PAIR);

$top_models = $db->prepare("SELECT m.name, COUNT(*) as count FROM sales s JOIN items i ON s.item_id = i.id JOIN models m ON i.model_id = m.id WHERE $date_where AND s.is_returned::integer = 0 GROUP BY m.id, m.name ORDER BY count DESC LIMIT 10");
$top_models->execute($params);
$top_models_data = $top_models->fetchAll();

$tailor_prod = $db->prepare("SELECT t.name, COUNT(*) as count FROM items i JOIN tailors t ON i.tailor_id = t.id WHERE date(i.production_date) BETWEEN ? AND ? GROUP BY t.id, t.name");
$tailor_prod->execute([$start_date, $end_date]);
$tailor_prod_data = $tailor_prod->fetchAll();

// 3. Lists
$sales_list = $db->prepare("SELECT m.name as model_name, COUNT(*) as qty, SUM(s.price) as total_price, STRING_AGG(DISTINCT s.shop_name::text, ',') as locations FROM sales s JOIN items i ON s.item_id = i.id JOIN models m ON i.model_id = m.id WHERE $date_where AND s.is_returned::integer = 0 GROUP BY m.id, m.name ORDER BY total_price DESC");
$sales_list->execute($params);
$sales_list = $sales_list->fetchAll();

$prod_list = $db->prepare("SELECT m.name as model_name, COUNT(*) as qty, SUM(i.production_cost) as total_cost, AVG(i.production_cost) as avg_cost FROM items i JOIN models m ON i.model_id = m.id WHERE date(i.production_date) BETWEEN ? AND ? GROUP BY m.id, m.name ORDER BY qty DESC");
$prod_list->execute([$start_date, $end_date]);
$prod_list = $prod_list->fetchAll();
?>

<!-- Include Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<div class="row g-4">
    <div class="col-12 no-print">
        <div class="d-flex justify-content-between align-items-center mb-1">
            <h2 class="fw-bold mb-0 text-primary"><i class="fa-solid fa-chart-line me-2"></i> التقارير والتحليلات</h2>
            <button onclick="window.print()" class="btn btn-premium btn-primary-pre"><i class="fa-solid fa-print me-2"></i> طباعة التقرير</button>
        </div>
        <p class="text-muted">نظرة شاملة على أداء المبيعات، الإنتاج، والوضع المالي للمنشأة.</p>
    </div>

    <!-- Filter Section -->
    <div class="col-12 no-print">
        <div class="card-glass shadow-sm">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small fw-bold">من تاريخ</label>
                    <input type="date" name="start_date" class="premium-input" value="<?= $start_date ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold">إلى تاريخ</label>
                    <input type="date" name="end_date" class="premium-input" value="<?= $end_date ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold">الموقع</label>
                    <select name="shop_filter" class="premium-input form-select">
                        <option value="">-- كل المواقع --</option>
                        <option value="shop1" <?= $shop_filter == 'shop1' ? 'selected' : '' ?>>محل عبدالملك</option>
                        <option value="shop2" <?= $shop_filter == 'shop2' ? 'selected' : '' ?>>محل محمد عادل</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-premium btn-primary-pre w-100"><i class="fa-solid fa-sync me-2"></i> تحديث التقرير</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Financial KPIs -->
    <div class="col-md-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-info">
                <h3 class="stat-value"><?= number_format($income_val) ?> <small class="fs-6 fw-normal text-muted"><?= $currency_symbol ?></small></h3>
                <p class="stat-label">إجمالي المبيعات</p>
            </div>
            <div class="stat-icon-wrapper bg-success bg-opacity-10"><i class="fa-solid fa-money-bill-wave text-success"></i></div>
        </div>
    </div>
    <div class="col-md-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-info">
                <h3 class="stat-value text-danger"><?= number_format($expenses_val + $tailor_pay_val) ?> <small class="fs-6 fw-normal text-muted"><?= $currency_symbol ?></small></h3>
                <p class="stat-label">إجمالي المصاريف</p>
            </div>
            <div class="stat-icon-wrapper bg-danger bg-opacity-10"><i class="fa-solid fa-file-invoice-dollar text-danger"></i></div>
        </div>
    </div>
    <div class="col-md-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-info">
                <h3 class="stat-value <?= $net_profit >= 0 ? 'text-primary' : 'text-danger' ?>"><?= number_format($net_profit) ?> <small class="fs-6 fw-normal text-muted"><?= $currency_symbol ?></small></h3>
                <p class="stat-label">صافي الربح</p>
            </div>
            <div class="stat-icon-wrapper bg-primary bg-opacity-10"><i class="fa-solid fa-sack-dollar text-primary"></i></div>
        </div>
    </div>
    <div class="col-md-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-info">
                <h3 class="stat-value text-gold"><?= count($prod_list) ?></h3>
                <p class="stat-label">إجمالي الإنتاج (موديل)</p>
            </div>
            <div class="stat-icon-wrapper bg-gold bg-opacity-10"><i class="fa-solid fa-shirt text-gold"></i></div>
        </div>
    </div>

    <!-- Charts Row -->
    <div class="col-lg-6">
        <div class="card-glass h-100">
            <h5 class="fw-bold mb-4 text-center">توزيع المبيعات حسب المحل</h5>
            <div style="height: 300px;"><canvas id="salesPie"></canvas></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card-glass h-100">
            <h5 class="fw-bold mb-4 text-center">أعلى 10 موديلات مبيعاً</h5>
            <div style="height: 300px;"><canvas id="modelsBar"></canvas></div>
        </div>
    </div>

    <!-- Tabs Container -->
    <div class="col-12 mt-4">
        <div class="card-glass shadow-sm p-0 overflow-hidden">
            <ul class="nav nav-pills custom-pills no-print bg-light p-2" id="reportTabs" role="tablist">
                <li class="nav-item flex-fill"><button class="nav-link w-100 active" id="sales-tab" data-bs-toggle="pill" data-bs-target="#sales-p" type="button"><i class="fa-solid fa-shopping-cart me-1"></i> مبيعات الموديلات</button></li>
                <li class="nav-item flex-fill"><button class="nav-link w-100" id="prod-tab" data-bs-toggle="pill" data-bs-target="#prod-p" type="button"><i class="fa-solid fa-industry me-1"></i> الإنتاج والتكاليف</button></li>
                <li class="nav-item flex-fill"><button class="nav-link w-100" id="exp-tab" data-bs-toggle="pill" data-bs-target="#exp-p" type="button"><i class="fa-solid fa-wallet me-1"></i> المصاريف العامة</button></li>
            </ul>
            
            <div class="tab-content p-4" id="reportTabsContent">
                <!-- Sales Tab -->
                <div class="tab-pane fade show active" id="sales-p" role="tabpanel">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="fw-bold mb-0">تقرير تفصيلي للمبيعات</h5>
                        <a href="export_excel.php?type=sales&start_date=<?= $start_date ?>&end_date=<?= $end_date ?>&shop_filter=<?= $shop_filter ?>" class="btn btn-sm btn-outline-success"><i class="fa-solid fa-file-excel me-1"></i> تصدير إكسل</a>
                    </div>
                    <div class="table-responsive">
                        <table class="premium-table">
                            <thead><tr><th>الموديل</th><th>الكمية</th><th>الإجمالي</th><th>الفروع</th></tr></thead>
                            <tbody>
                                <?php foreach($sales_list as $s): ?>
                                <tr>
                                    <td class="fw-bold"><?= htmlspecialchars($s['model_name']) ?></td>
                                    <td><span class="badge-lux bg-primary text-white"><?= $s['qty'] ?></span></td>
                                    <td class="fw-bold"><?= number_format($s['total_price']) ?> <small><?= $currency_symbol ?></small></td>
                                    <td>
                                        <?php foreach(explode(',', $s['locations']) as $l) echo "<span class='badge bg-light text-dark border me-1 small'>".($l=='shop1'?'عبدالملك':'محمد عادل')."</span>"; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Production Tab -->
                <div class="tab-pane fade" id="prod-p" role="tabpanel">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="fw-bold mb-0">تقرير الإنتاج والتكاليف</h5>
                        <a href="export_excel.php?type=production&start_date=<?= $start_date ?>&end_date=<?= $end_date ?>" class="btn btn-sm btn-outline-success"><i class="fa-solid fa-file-excel me-1"></i> تصدير إكسل</a>
                    </div>
                    <div class="table-responsive">
                        <table class="premium-table">
                            <thead><tr><th>الموديل</th><th>الكمية المنتجة</th><th>إجمالي التكلفة</th><th>متوسط التكلفة</th></tr></thead>
                            <tbody>
                                <?php foreach($prod_list as $p): ?>
                                <tr>
                                    <td class="fw-bold"><?= htmlspecialchars($p['model_name']) ?></td>
                                    <td><span class="badge-lux bg-gold text-white"><?= $p['qty'] ?></span></td>
                                    <td><?= number_format($p['total_cost']) ?> <small><?= $currency_symbol ?></small></td>
                                    <td class="text-muted"><?= number_format($p['avg_cost']) ?> <small><?= $currency_symbol ?></small></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Expenses Tab -->
                <div class="tab-pane fade" id="exp-p" role="tabpanel">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="fw-bold mb-0">سجل المصاريف العامة</h5>
                        <a href="export_excel.php?type=expenses&start_date=<?= $start_date ?>&end_date=<?= $end_date ?>" class="btn btn-sm btn-outline-success"><i class="fa-solid fa-file-excel me-1"></i> تصدير إكسل</a>
                    </div>
                    <?php $exp_list = $db->prepare("SELECT * FROM expenses WHERE date(expense_date) BETWEEN ? AND ? ORDER BY expense_date DESC"); $exp_list->execute([$start_date, $end_date]); ?>
                    <div class="table-responsive">
                        <table class="premium-table">
                            <thead><tr><th>التاريخ</th><th>البيان</th><th>المبلغ</th></tr></thead>
                            <tbody>
                                <?php while($r = $exp_list->fetch()): ?>
                                <tr>
                                    <td class="text-muted small"><?= $r['expense_date'] ?></td>
                                    <td><?= htmlspecialchars($r['description']) ?></td>
                                    <td class="fw-bold text-danger"><?= number_format($r['amount']) ?> <small><?= $currency_symbol ?></small></td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>



<script>
document.addEventListener("DOMContentLoaded", () => {
    // Sales Pie Chart
    new Chart(document.getElementById('salesPie'), {
        type: 'doughnut',
        data: {
            labels: ['عبدالملك', 'محمد عادل'],
            datasets: [{
                data: [<?= $shop_sales_data['shop1']??0 ?>, <?= $shop_sales_data['shop2']??0 ?>],
                backgroundColor: ['#1e293b', '#c5a059'],
                borderWidth: 0
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
    });

    // Top Models Bar Chart
    new Chart(document.getElementById('modelsBar'), {
        type: 'bar',
        data: {
            labels: [<?php foreach($top_models_data as $m) echo "'".addslashes($m['name'])."',"; ?>],
            datasets: [{
                label: 'الكمية المباعة',
                data: [<?php foreach($top_models_data as $m) echo $m['count'].","; ?>],
                backgroundColor: 'rgba(197, 160, 89, 0.7)',
                borderColor: '#c5a059',
                borderWidth: 1,
                borderRadius: 5
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true } } }
    });
});
</script>

<?php include 'footer.php'; ?>