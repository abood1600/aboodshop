<?php
function getPageTitle() { return "لوحة التحكم"; }
include 'header.php'; 
?>

<?php
// Calculate Statistics
// 1. Total Dresses in Store/Shops (Ready for sale)
$stmt = $db->query("SELECT COUNT(*) FROM items WHERE location IN ('store', 'shop1', 'shop2')");
$total_stock = $stmt->fetchColumn();

// 2. Under Production (In Factory)
$stmt = $db->query("SELECT COUNT(*) FROM items WHERE location = 'factory'");
$in_production = $stmt->fetchColumn();

// 3. Sales Today
$today = date('Y-m-d');
$stmt = $db->prepare("SELECT SUM(price) FROM sales WHERE date(sale_date) = ?");
$stmt->execute([$today]);
$sales_today = $stmt->fetchColumn() ?: 0;

// 4. Low Stock Models (Less than 5 items available)
$low_stock = $db->query("
    SELECT m.name, COUNT(i.id) as qty
    FROM models m
    LEFT JOIN items i ON m.id = i.model_id AND i.location IN ('store', 'shop1', 'shop2')
    GROUP BY m.id, m.name
    HAVING COUNT(i.id) < 5
    ORDER BY qty ASC
")->fetchAll();

// 5. Chart Data: Monthly Sales vs Expenses (Last 6 Months)
$chart_months = [];
$chart_sales = [];
$chart_expenses = [];

for ($i = 5; $i >= 0; $i--) {
    $m = date('Y-m', strtotime("-$i months"));
    $chart_months[] = date('M Y', strtotime("-$i months"));

    // Sales
    $s = $db->prepare("SELECT SUM(price) FROM sales WHERE to_char(sale_date, 'YYYY-MM') = ?");
    $s->execute([$m]);
    $chart_sales[] = $s->fetchColumn() ?: 0;

    // Expenses
    $e = $db->prepare("SELECT SUM(amount) FROM expenses WHERE to_char(expense_date, 'YYYY-MM') = ?");
    $e->execute([$m]);
    $chart_expenses[] = $e->fetchColumn() ?: 0;
}
$currency_symbol = getSetting('currency', 'ريال');
?>

<!-- Add Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<div class="stats-grid">
    <!-- Stat 1 -->
    <div class="stat-card">
        <div class="stat-info">
            <h3 class="counter"><?= number_format($total_stock) ?></h3>
            <p>فساتين جاهزة للبيع</p>
        </div>
        <div class="stat-icon blue">
            <i class="fa-solid fa-shirt"></i>
        </div>
    </div>

    <!-- Stat 2 -->
    <div class="stat-card">
        <div class="stat-info">
            <h3 class="counter"><?= number_format($in_production) ?></h3>
            <p>قيد الإنتاج بالمعمل</p>
        </div>
        <div class="stat-icon orange">
            <i class="fa-solid fa-scissors"></i>
        </div>
    </div>

    <!-- Stat 3 -->
    <div class="stat-card">
        <?php
        $total_debts = $db->query("SELECT SUM(current_balance) FROM customers WHERE current_balance > 0")->fetchColumn() ?: 0;
        ?>
        <div class="stat-info">
            <h3 class="counter"><?= number_format($total_debts, 0) ?></h3>
            <p>إجمالي الديون المعلقة (<?= $currency_symbol ?>)</p>
        </div>
        <div class="stat-icon red">
            <i class="fa-solid fa-hand-holding-dollar"></i>
        </div>
    </div>

    <!-- Stat 4 -->
    <div class="stat-card">
        <div class="stat-info">
            <h3 class="counter"><?= number_format($sales_today, 0) ?></h3>
            <p>مبيعات اليوم (<?= $currency_symbol ?>)</p>
        </div>
        <div class="stat-icon green">
            <i class="fa-solid fa-sack-dollar"></i>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Main Charts -->
    <div class="col-lg-8">
        <div class="card-glass h-100">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h5 class="fw-bold mb-0"><i class="fa-solid fa-chart-line text-primary me-2"></i> تحليل الأداء المالي</h5>
                <div class="btn-group btn-group-sm">
                    <button class="btn btn-outline-secondary">6 أشهر</button>
                    <button class="btn btn-outline-secondary">سنة</button>
                </div>
            </div>
            <canvas id="financeChart" style="max-height: 350px;"></canvas>
        </div>
    </div>

    <!-- Inventory Alerts & Quick Actions -->
    <div class="col-lg-4">
        <div class="d-flex flex-column gap-4 h-100">
            <!-- Quick Actions -->
            <div class="card-glass" style="border-right: 4px solid var(--secondary);">
                <h6 class="fw-bold mb-3"><i class="fa-solid fa-bolt text-warning me-2"></i> إجراءات سريعة</h6>
                <div class="d-grid gap-2">
                    <a href="production.php" class="btn btn-premium btn-primary-pre">
                        <i class="fa-solid fa-plus-circle"></i> إضافة قصة جديدة
                    </a>
                    <a href="sales.php" class="btn btn-premium btn-gold">
                        <i class="fa-solid fa-cart-plus"></i> إنشاء فاتورة مبيع
                    </a>
                </div>
            </div>

            <!-- Low Stock Alerts -->
            <div class="card-glass flex-grow-1">
                <h6 class="fw-bold mb-3 text-danger"><i class="fa-solid fa-triangle-exclamation me-2"></i> تنبيهات المخزون</h6>
                <div class="list-group list-group-flush">
                    <?php if (empty($low_stock)): ?>
                        <div class="text-center py-4 text-muted">
                            <i class="fa-solid fa-check-circle fa-2x mb-2 text-success"></i>
                            <p class="small">المخزون بوضع جيد جداً</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($low_stock as $ls): ?>
                            <div class="list-group-item d-flex justify-content-between align-items-center px-0 bg-transparent border-0 mb-2">
                                <div>
                                    <p class="mb-0 fw-bold small text-primary"><?= htmlspecialchars($ls['name']) ?></p>
                                    <span class="text-muted" style="font-size: 0.7rem;">باقي فقط <?= $ls['qty'] ?> قطع</span>
                                </div>
                                <a href="production.php" class="badge-lux bg-danger text-white text-decoration-none">طلب إنتاج</a>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Recent Transactions -->
<div class="card-glass">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h5 class="fw-bold mb-0"><i class="fa-solid fa-clock-rotate-left text-primary me-2"></i> آخر العمليات</h5>
        <a href="activities.php" class="btn btn-sm btn-link text-secondary fw-bold" style="text-decoration:none;">عرض الكل <i class="fa-solid fa-arrow-left"></i></a>
    </div>

    <?php
    // Consolidated Activities logic
    $grouped_moves = $db->query("
        SELECT mo.name as model_name, m.from_loc, m.to_loc, COUNT(m.id) as qty, MAX(m.move_date) as last_date, 'move' as type
        FROM movements m
        JOIN items i ON m.item_id = i.id
        JOIN models mo ON i.model_id = mo.id
        GROUP BY mo.id, mo.name, m.from_loc, m.to_loc, to_char(m.move_date, 'YYYY-MM-DD HH24')
        ORDER BY last_date DESC LIMIT 5
    ")->fetchAll();

    $grouped_sales = $db->query("
        SELECT mo.name as model_name, s.shop_name as from_loc, 'عميل' as to_loc, COUNT(s.id) as qty, MAX(s.sale_date) as last_date, 'sale' as type
        FROM sales s
        JOIN items i ON s.item_id = i.id
        JOIN models mo ON i.model_id = mo.id
        WHERE s.is_returned::int = 0
        GROUP BY mo.id, mo.name, s.shop_name, to_char(s.sale_date, 'YYYY-MM-DD HH24')
        ORDER BY last_date DESC LIMIT 5
    ")->fetchAll();

    $all_activities = array_merge($grouped_moves, $grouped_sales);
    usort($all_activities, function($a, $b) { return strcmp($b['last_date'], $a['last_date']); });
    $all_activities = array_slice($all_activities, 0, 8);

    $loc_names = [
        'factory' => 'المعمل', 'store' => 'المخزن', 'shop1' => 'محل عبدالملك',
        'shop2' => 'محل محمد عادل', 'sold' => 'مباع', 'عميل' => 'عميل'
    ];
    ?>

    <div class="table-responsive">
        <table class="premium-table">
            <thead>
                <tr>
                    <th>النوع</th>
                    <th>الموديل</th>
                    <th>الكمية</th>
                    <th>من -> إلى</th>
                    <th>التاريخ</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($all_activities as $act): ?>
                    <tr>
                        <td>
                            <?php if($act['type'] == 'sale'): ?>
                                <span class="badge-lux bg-success text-white">بيع</span>
                            <?php else: ?>
                                <span class="badge-lux bg-primary text-white">نقل</span>
                            <?php endif; ?>
                        </td>
                        <td class="fw-bold"><?= htmlspecialchars($act['model_name']) ?></td>
                        <td><span class="fw-bold text-secondary"><?= $act['qty'] ?></span> قطعة</td>
                        <td>
                            <span class="small"><?= $loc_names[$act['from_loc']] ?? $act['from_loc'] ?></span>
                            <i class="fa-solid fa-arrow-left-long mx-2 text-muted" style="font-size: 0.7rem;"></i>
                            <span class="small fw-bold"><?= $loc_names[$act['to_loc']] ?? $act['to_loc'] ?></span>
                        </td>
                        <td class="text-muted small"><?= date('H:i | d/m', strtotime($act['last_date'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const ctx = document.getElementById('financeChart').getContext('2d');
        
        // Gradient for Sales
        const salesGradient = ctx.createLinearGradient(0, 0, 0, 400);
        salesGradient.addColorStop(0, 'rgba(16, 185, 129, 0.4)');
        salesGradient.addColorStop(1, 'rgba(16, 185, 129, 0)');

        new Chart(ctx, {
            type: 'line',
            data: {
                labels: <?= json_encode($chart_months) ?>,
                datasets: [{
                    label: 'المبيعات',
                    data: <?= json_encode($chart_sales) ?>,
                    borderColor: '#10b981',
                    backgroundColor: salesGradient,
                    fill: true,
                    tension: 0.4,
                    borderWidth: 3,
                    pointRadius: 4,
                    pointBackgroundColor: '#fff'
                }, {
                    label: 'المصروفات',
                    data: <?= json_encode($chart_expenses) ?>,
                    borderColor: '#ef4444',
                    borderDash: [5, 5],
                    fill: false,
                    tension: 0.4,
                    borderWidth: 2,
                    pointRadius: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'top',
                        rtl: true,
                        labels: { font: { family: 'Tajawal', weight: '600' } }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: { color: '#f1f5f9' },
                        ticks: { font: { family: 'Tajawal' } }
                    },
                    x: {
                        grid: { display: false },
                        ticks: { font: { family: 'Tajawal' } }
                    }
                }
            }
        });
    });
</script>

<?php include 'footer.php'; ?>