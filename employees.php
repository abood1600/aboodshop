<?php 
require_once 'db.php';
require_once 'auth.php';
checkPermission('staff.view');

$currency_symbol = getSetting('currency', 'ريال');

// Handle form submission for Payments/Withdrawals (PRG Pattern)
if (isset($_POST['add_payment'])) {
    if (!hasPermission('staff.manage')) {
        $_SESSION['msg'] = ['title' => 'خطأ', 'text' => 'ليس لديك صلاحية لإضافة عمليات مالية', 'icon' => 'error'];
    } else {
        $tailor_id = $_POST['tailor_id'];
        $amount = $_POST['amount'];
        $type = $_POST['payment_type']; 
        $note = $_POST['note'];

        $stmt = $db->prepare("INSERT INTO tailor_payments (tailor_id, amount, payment_type, note) VALUES (?, ?, ?, ?)");
        if ($stmt->execute([$tailor_id, $amount, $type, $note])) {
            $_SESSION['msg'] = ['title' => 'تم بنجاح', 'text' => 'تم إضافة العملية بنجاح', 'icon' => 'success'];
        } else {
            $_SESSION['msg'] = ['title' => 'خطأ', 'text' => 'حدث خطأ أثناء الإضافة', 'icon' => 'error'];
        }
    }
    header("Location: employees.php?tailor_id=".$_POST['tailor_id']);
    exit;
}

// Handle Delete Payment
if (isset($_POST['delete_payment'])) {
    if (!hasPermission('staff.manage')) {
        $_SESSION['msg'] = ['title' => 'خطأ', 'text' => 'ليس لديك صلاحية لحذف العمليات', 'icon' => 'error'];
    } else {
        $id = $_POST['payment_id_del'];
        $tailor_id = $_POST['tailor_id_ref'] ?? '';
        $db->prepare("DELETE FROM tailor_payments WHERE id = ?")->execute([$id]);
        $_SESSION['msg'] = ['title' => 'تم بنجاح', 'text' => 'تم حذف العملية بنجاح', 'icon' => 'success'];
    }
    header("Location: employees.php" . ($tailor_id ? "?tailor_id=$tailor_id" : ""));
    exit;
}

// Handle Tailor Settings (Start Date)
if (isset($_POST['update_tailor_settings'])) {
    if (!hasPermission('staff.manage')) {
        $_SESSION['msg'] = ['title' => 'خطأ', 'text' => 'ليس لديك صلاحية لتعديل الإعدادات', 'icon' => 'error'];
    } else {
        $id = $_POST['tailor_id_settings'];
        $s_date = $_POST['start_date'];
        $db->prepare("UPDATE tailors SET start_date = ? WHERE id = ?")->execute([$s_date, $id]);
        $_SESSION['msg'] = ['title' => 'تم بنجاح', 'text' => 'تم تحديث تاريخ البدء بنجاح', 'icon' => 'success'];
    }
    header("Location: employees.php?tailor_id=".$_POST['tailor_id_settings']);
    exit;
}

// Handle Vacation Toggle
if (isset($_POST['toggle_vacation'])) {
    if (!hasPermission('staff.manage')) {
        $_SESSION['msg'] = ['title' => 'خطأ', 'text' => 'ليس لديك صلاحية لتعديل حالة الإجازة', 'icon' => 'error'];
    } else {
        $id = $_POST['tailor_id_vac'];
        $action = $_POST['vac_action'];

        $t_data = $db->query("SELECT * FROM tailors WHERE id=$id")->fetch();

        if ($action == 'start') {
            if (!$t_data['is_on_vacation']) {
                $db->prepare("UPDATE tailors SET is_on_vacation=TRUE, vacation_start_date=CURRENT_DATE WHERE id=?")->execute([$id]);
                $_SESSION['msg'] = ['title' => 'تم بنجاح', 'text' => 'تم تسجيل بدء الإجازة. توقف الخصم اليومي.', 'icon' => 'success'];
            }
        } else {
            if ($t_data['is_on_vacation']) {
                $start = new DateTime($t_data['vacation_start_date']);
                $end = new DateTime(); 
                $days = $start->diff($end)->days;
                $new_total = $t_data['total_vacation_days'] + $days;
                $db->prepare("UPDATE tailors SET is_on_vacation=FALSE, vacation_start_date=NULL, total_vacation_days=? WHERE id=?")->execute([$new_total, $id]);
                $_SESSION['msg'] = ['title' => 'تم بنجاح', 'text' => "تم تسجيل العودة من الإجازة. إجمالي أيام الإجازة المضافة: $days", 'icon' => 'success'];
            }
        }
    }
    header("Location: employees.php?tailor_id=".$_POST['tailor_id_vac']);
    exit;
}

// Handle Delete Tailor
if (isset($_POST['delete_tailor'])) {
    if (!hasPermission('staff.manage')) {
        $_SESSION['msg'] = ['title' => 'خطأ', 'text' => 'ليس لديك صلاحية لحذف الخياطين', 'icon' => 'error'];
    } else {
        $id = $_POST['tailor_id_del'];
        $has_items = $db->query("SELECT COUNT(*) FROM items WHERE tailor_id=$id")->fetchColumn();
        if ($has_items > 0) {
            $_SESSION['msg'] = ['title' => 'تنبيه', 'text' => 'لا يمكن حذف الخياط لوجود سجلات إنتاج مرتبطة به. يرجى حذف الإنتاج أولاً.', 'icon' => 'warning'];
            header("Location: employees.php?tailor_id=$id");
            exit;
        } else {
            $db->prepare("DELETE FROM tailor_payments WHERE tailor_id = ?")->execute([$id]);
            $db->prepare("DELETE FROM tailors WHERE id = ?")->execute([$id]);
            $_SESSION['msg'] = ['title' => 'تم بنجاح', 'text' => 'تم حذف الخياط بنجاح', 'icon' => 'success'];
        }
    }
    header('Location: employees.php');
    exit;
}

include 'header.php';
?>

<?php if (isset($_SESSION['msg'])): ?>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            Swal.fire({
                title: '<?= $_SESSION['msg']['title'] ?>',
                text: '<?= $_SESSION['msg']['text'] ?>',
                icon: '<?= $_SESSION['msg']['icon'] ?>'
            });
        });
    </script>
    <?php unset($_SESSION['msg']); ?>
<?php endif; ?>

<?php
// Get selected tailor and date range
$selected_tailor = isset($_GET['tailor_id']) ? $_GET['tailor_id'] : null;
$selected_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-01');
$selected_to = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');

// Fetch Tailors
$tailors = $db->query("SELECT * FROM tailors")->fetchAll();

// Initialize stats
$total_cuts = 0;
$total_items_count = 0;
$total_earned = 0;
$total_withdrawals = 0;
$total_payments = 0;
$cuts_details = [];
$payments_history = [];
$total_daily_deduction = 0;

if ($selected_tailor) {
    $stmt = $db->prepare("
        SELECT 
            MAX(COALESCE(i.cuts_count, 1)) as real_cuts,
            COUNT(*) as dresses_count, 
            SUM(i.production_cost) as earned,
            AVG(i.production_cost) as unit_price,
            m.name as model_name,
            i.batch_id,
            date(i.production_date) as pdate
        FROM items i
        JOIN models m ON i.model_id = m.id
        WHERE i.tailor_id = ? 
        AND date(i.production_date) BETWEEN ? AND ?
        GROUP BY i.batch_id, m.name, date(i.production_date)
        ORDER BY pdate DESC, i.batch_id DESC
    ");
    $stmt->execute([$selected_tailor, $selected_from, $selected_to]);
    $cuts_details = $stmt->fetchAll();

    foreach ($cuts_details as $c) {
        $total_cuts += (int) $c['real_cuts']; // Total cuts entered
        $total_items_count += (int) $c['dresses_count']; // Total dresses
        $total_earned += (float) $c['earned'];
    }
    // Re-assign for summary display
    $total_cuts_final = $total_cuts;
    $total_dresses_final = $total_items_count;

    // 2. Get Payments/Withdrawals
    $stmt = $db->prepare("
        SELECT * FROM tailor_payments 
        WHERE tailor_id = ? 
        AND date(payment_date) BETWEEN ? AND ?
        ORDER BY payment_date DESC
    ");
    $stmt->execute([$selected_tailor, $selected_from, $selected_to]);
    $payments_history = $stmt->fetchAll();

    foreach ($payments_history as $p) {
        if ($p['payment_type'] == 'withdrawal') {
            $total_withdrawals += $p['amount'];
        } elseif ($p['payment_type'] == 'payment' || $p['payment_type'] == 'salary') {
            $total_payments += $p['amount'];
        }
    }

    // 3. Daily Deduction Calculation
    // Only calculate if start_date is set
    $stmt = $db->prepare("SELECT * FROM tailors WHERE id = ?");
    $stmt->execute([$selected_tailor]);
    $tailor_info = $stmt->fetch();

    $total_daily_deduction = 0;
    $days_worked = 0;

    // Determine Effective Start Date
    $effective_start_date = $tailor_info['start_date'];
    $is_auto_date = false;

    if (!$effective_start_date) {
        // Try to find the first production date
        $first_production = $db->query("SELECT MIN(production_date) FROM items WHERE tailor_id = $selected_tailor")->fetchColumn();
        if ($first_production) {
            $effective_start_date = date('Y-m-d', strtotime($first_production));
            $is_auto_date = true;
        }
    }

    if ($effective_start_date) {
        $start_d = new DateTime($effective_start_date);
        $now_d = new DateTime();

        // Calculate total days since start until now
        $diff = $start_d->diff($now_d);
        $total_days = $diff->days;

        $days_worked = max(0, $total_days); // Simple straight days count
        $daily_val = $tailor_info['daily_deduction'] ?: 2000;
        $total_daily_deduction = $days_worked * $daily_val;
    }
}

// Net Salary Calculation
$total_received = $total_withdrawals + $total_payments;
$net_salary = $total_earned - $total_received;
$final_balance = $total_earned - $total_received - $total_daily_deduction;

// Recalculate Lifetime stats for the Balance Box if we are using start_date logic.
if ($selected_tailor && $effective_start_date) {
    // Get Lifetime Production Cost
    $lifetime_earned = $db->query("
        SELECT SUM(production_cost) FROM items WHERE tailor_id=$selected_tailor
    ")->fetchColumn() ?: 0;

    // Get Lifetime Payments/Withdrawals
    $lifetime_paid = $db->query("
        SELECT SUM(amount) FROM tailor_payments WHERE tailor_id=$selected_tailor
    ")->fetchColumn() ?: 0;

    $global_balance = $lifetime_earned - $lifetime_paid - $total_daily_deduction;
} else {
    // Fallback if no start date set (Old Logic)
    $global_balance = $total_earned - $total_received;
}
?>

<div class="row g-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-1">
            <h2 class="fw-bold mb-0 text-primary"><i class="fa-solid fa-users-gear me-2"></i> إدارة حسابات الموظفين (الخياطين)</h2>
        </div>
        <p class="text-muted">تتبع الإنتاج، إدارة السلف والرواتب، والخصم اليومي التلقائي.</p>
    </div>
</div>

<!-- Filter Bar -->
<div class="card-glass mb-4">
    <form method="GET" class="row g-3 align-items-end">
        <div class="col-md-4">
            <label class="form-label small fw-bold">اختر الخياط</label>
            <input type="text" id="tailorSearch" class="premium-input mb-1" placeholder="بحث سريع..." onkeyup="filterTailors()" style="font-size: 0.9em;">
            <select name="tailor_id" id="tailorSelect" class="premium-input form-select" onchange="this.form.submit()">
                <option value="">-- اختر خياط --</option>
                <?php foreach ($tailors as $t): ?>
                    <option value="<?= $t['id'] ?>" <?= $selected_tailor == $t['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($t['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small fw-bold">من تاريخ</label>
            <input type="date" name="date_from" class="premium-input" value="<?= $selected_from ?>" onchange="this.form.submit()">
        </div>
        <div class="col-md-3">
            <label class="form-label small fw-bold">إلى تاريخ</label>
            <input type="date" name="date_to" class="premium-input" value="<?= $selected_to ?>" onchange="this.form.submit()">
        </div>
        <div class="col-md-2">
            <button type="submit" class="btn btn-premium btn-primary-pre w-100"><i class="fa-solid fa-sync"></i> عرض</button>
        </div>
    </form>
</div>

<?php if ($selected_tailor): ?>
    <div class="row g-4">
        <!-- Report Column -->
        <div class="col-lg-8">
            <!-- Salary Calc Card -->
            <div class="card-glass mb-4 shadow-sm">
                <h4 class="fw-bold mb-4 text-primary"><i class="fa-solid fa-calculator me-2"></i> ملخص الحساب (الشامل)</h4>

                <!-- Settings & Vacation Controls -->
                <div class="accordion mb-4" id="settingsAccord">
                    <button class="btn btn-sm btn-outline-secondary w-100 fw-bold py-2 mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#settingsBox">
                        <i class="fa-solid fa-gear me-1"></i> إعدادات وتاريخ البدء
                    </button>
                    <div id="settingsBox" class="collapse p-3 border rounded-3 bg-light bg-opacity-50">
                        <form method="POST" class="row g-2 align-items-end">
                            <input type="hidden" name="tailor_id_settings" value="<?= $selected_tailor ?>">
                            <div class="col-md-9 text-right">
                                <label class="small fw-bold mb-1">تاريخ بداية العمل</label>
                                <input type="date" name="start_date" class="premium-input" value="<?= $tailor_info['start_date'] ?>">
                            </div>
                            <div class="col-md-3">
                                <button class="btn btn-premium btn-primary-pre w-100" type="submit" name="update_tailor_settings">حفظ</button>
                            </div>
                        </form>

                        <div class="mt-3 p-2 bg-white rounded border d-flex justify-content-between align-items-center">
                            <span class="small fw-bold">حالة الإجازة الحالية:</span>
                            <?php if ($tailor_info['is_on_vacation']): ?>
                                <span class="badge-lux bg-warning text-dark"><i class="fa-solid fa-sun me-1"></i> في إجازة (الخصم متوقف)</span>
                            <?php else: ?>
                                <span class="badge-lux bg-success text-white"><i class="fa-solid fa-briefcase me-1"></i> نشط (يتم الخصم)</span>
                            <?php endif; ?>

                            <form method="POST" class="ms-2">
                                <input type="hidden" name="tailor_id_vac" value="<?= $selected_tailor ?>">
                                <?php if ($tailor_info['is_on_vacation']): ?>
                                    <input type="hidden" name="vac_action" value="end">
                                    <button class="btn btn-sm btn-outline-success fw-bold" type="submit" name="toggle_vacation">تسجيل عودة</button>
                                <?php else: ?>
                                    <input type="hidden" name="vac_action" value="start">
                                    <button class="btn btn-sm btn-outline-danger fw-bold" type="submit" name="toggle_vacation">تسجيل إجازة</button>
                                <?php endif; ?>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-6 col-lg-4">
                        <div class="stat-card" style="padding: 1rem;">
                            <div class="stat-info">
                                <h4 class="stat-value text-primary mb-0"><?= $total_dresses_final ?></h4>
                                <p class="stat-label small">إجمالي الفساتين</p>
                            </div>
                            <div class="ms-auto bg-primary bg-opacity-10 p-2 rounded-circle"><i class="fa-solid fa-shirt text-primary"></i></div>
                        </div>
                    </div>
                    <?php if ($effective_start_date): ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="stat-card" style="padding: 1rem;">
                            <div class="stat-info">
                                <h4 class="stat-value text-danger mb-0"><?= number_format($total_daily_deduction) ?></h4>
                                <p class="stat-label small">إجمالي الخصم (<?= $currency_symbol ?>)</p>
                            </div>
                            <div class="ms-auto bg-danger bg-opacity-10 p-2 rounded-circle"><i class="fa-solid fa-minus-circle text-danger"></i></div>
                        </div>
                    </div>
                    <div class="col-md-6 col-lg-4">
                        <div class="stat-card" style="padding: 1rem;">
                            <div class="stat-info">
                                <h4 class="stat-value <?= $global_balance >= 0 ? 'text-success' : 'text-danger' ?> mb-0"><?= number_format($global_balance) ?></h4>
                                <p class="stat-label small">الرصيد المستحق (<?= $currency_symbol ?>)</p>
                            </div>
                            <div class="ms-auto <?= $global_balance >= 0 ? 'bg-success' : 'bg-danger' ?> bg-opacity-10 p-2 rounded-circle">
                                <i class="fa-solid fa-wallet <?= $global_balance >= 0 ? 'text-success' : 'text-danger' ?>"></i>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="salary-calc">
                    <?php if ($effective_start_date): ?>
                        <div class="list-group list-group-flush border rounded-3 overflow-hidden">
                            <div class="list-group-item d-flex justify-content-between align-items-center bg-light">
                                <span class="fw-bold">تاريخ البدء<?= $is_auto_date ? ' (أول إنتاج)' : '' ?>:</span>
                                <span class="badge-lux bg-secondary text-white"><?= $effective_start_date ?></span>
                            </div>
                            <div class="list-group-item d-flex justify-content-between align-items-center">
                                <span class="fw-bold">أيام العمل المحسوبة:</span>
                                <span class="fw-bold text-dark"><?= $days_worked ?> يوم</span>
                            </div>
                            <div class="list-group-item d-flex justify-content-between align-items-center">
                                <span class="fw-bold text-success">إجمالي كسب العمل (طوال الفترة):</span>
                                <span class="fw-bold text-success"><?= number_format($lifetime_earned) ?> <?= $currency_symbol ?></span>
                            </div>
                            <div class="list-group-item d-flex justify-content-between align-items-center">
                                <span class="fw-bold text-warning">إجمالي المسحوبات (طوال الفترة):</span>
                                <span class="fw-bold text-warning">-<?= number_format($lifetime_paid) ?> <?= $currency_symbol ?></span>
                            </div>
                            <div class="list-group-item d-flex justify-content-between align-items-center bg-primary bg-opacity-10 py-3">
                                <span class="h5 mb-0 fw-bold">الرصيد الحالي المستحق:</span>
                                <span class="h4 mb-0 fw-bold <?= $global_balance < 0 ? 'text-danger' : 'text-primary' ?>">
                                    <?= number_format($global_balance) ?> <small class="fs-6"><?= $currency_symbol ?></small>
                                </span>
                            </div>
                        </div>

                    <?php else: ?>
                        <!-- Fallback Monthly View if no start date -->
                        <div class="alert alert-warning">يرجى تحديد "تاريخ بداية العمل" لتفعيل حساب الخصم اليومي (الصرفة).</div>
                        <div class="d-flex justify-content-between mb-2">
                            <span>إجمالي القصات (في الفترة):</span>
                            <strong><?= $total_cuts_final ?> قصة</strong>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span>إجمالي الفساتين المنجزة (في الفترة):</span>
                            <strong><?= $total_dresses_final ?> فستان</strong>
                        </div>
                        <div class="d-flex justify-content-between mb-2 text-success">
                            <span>المستحق (في الفترة):</span>
                            <strong><?= number_format($total_earned, 2) ?></strong>
                        </div>
                        <div class="d-flex justify-content-between mb-2 text-danger">
                            <span>المسحوبات (في الفترة):</span>
                            <strong><?= number_format($total_received, 2) ?></strong>
                        </div>
                        <hr>
                        <div class="d-flex justify-content-between" style="font-size: 1.2rem;">
                            <span>الصافي (في الفترة):</span>
                            <strong class="<?= $net_salary < 0 ? 'text-danger' : 'text-success' ?>">
                                <?= number_format($net_salary, 2) ?>
                            </strong>
                        </div>
                    <?php endif; ?>
                </div>

                <form method="POST" onsubmit="return confirmDelete(this, 'هل أنت متأكد من حذف هذا الخياط؟ يجب أن لا يكون لديه إنتاج مسجل.');" class="text-center mt-4">
                    <input type="hidden" name="tailor_id_del" value="<?= $selected_tailor ?>">
                    <button type="submit" name="delete_tailor" class="btn btn-outline-danger btn-sm w-100 fw-bold border-2">
                        <i class="fa-solid fa-trash-can me-1"></i> حذف الخياط نهائياً
                    </button>
                </form>
            </div>

                </form>
            </div>

            <!-- Monthly Breakdown Section -->
            <div class="card p-3 mt-4 mb-3">
                <h4><i class="fa-solid fa-calendar-alt"></i> التصفية الشهرية</h4>
                <?php
                if ($effective_start_date) {
                    $start = new DateTime($effective_start_date);
                    $end = new DateTime();
                    $end->modify('last day of this month');
                    
                    $interval = DateInterval::createFromDateString('1 month');
                    $period = new DatePeriod($start, $interval, $end);

                    // Fetch Lifetime Data for Mapping
                    // 1. Production by Month
                    $prod_map = [];
                    $prod_q = $db->prepare("
                        SELECT to_char(production_date, 'YYYY-MM') as m, SUM(production_cost) as total 
                        FROM items WHERE tailor_id = ? GROUP BY to_char(production_date, 'YYYY-MM')
                    ");
                    $prod_q->execute([$selected_tailor]);
                    while ($row = $prod_q->fetch()) {
                        $prod_map[$row['m']] = $row['total'];
                    }

                    // 2. Payments by Month
                    $pay_map = [];
                    $pay_q = $db->prepare("
                        SELECT to_char(payment_date, 'YYYY-MM') as m, SUM(amount) as total 
                        FROM tailor_payments WHERE tailor_id = ? GROUP BY to_char(payment_date, 'YYYY-MM')
                    ");
                    $pay_q->execute([$selected_tailor]);
                    while ($row = $pay_q->fetch()) {
                        $pay_map[$row['m']] = $row['total'];
                    }
                ?>
                <div class="table-responsive">
                    <table class="premium-table mt-2">
                        <thead>
                            <tr>
                                <th>الشهر</th>
                                <th>الأيام</th>
                                <th>الإنتاج (+)</th>
                                <th>الخصم (-)</th>
                                <th>المسحوبات (-)</th>
                                <th>الصافي الشهري</th>
                            </tr>
                        </thead>
                    <tbody>
                        <?php
                        // Vacation Logic for Loop? 
                        // It's complex to track vacation ranges per month historically without a dedicated dates table.
                        // Assuming simple logic: Total Days in month - vacation days if they fall in this month?
                        // For MVP: We will use simple day count, or maybe strict 30? 
                        // Let's use actual days count for accuracy with Staff logic.
                        
                        foreach ($period as $dt) {
                            $month_key = $dt->format('Y-m');
                            
                            // Date Range for this month
                            $m_start = new DateTime($month_key . '-01');
                            if ($start > $m_start) $m_start = clone $start;
                            
                            $m_end = new DateTime($month_key . '-01');
                            $m_end->modify('last day of this month');
                            $now = new DateTime();
                            if ($m_end > $now) $m_end = clone $now; // Cap at today

                            if ($m_start > $m_end) continue;
                            
                            $days = $m_end->diff($m_start)->days + 1;
                            
                            // DEDUCTION
                            // Simple logic: We don't have historical vacation logs by date range yet (only total days).
                            // So we can't accurately deduct vacations per OLD month retrospectively unless we log them.
                            // For now, we will just show the Calc.
                            $m_deduction = $days * ($tailor_info['daily_deduction'] ?: 2000);
                            
                            // PRODUCTION
                            $m_prod = isset($prod_map[$month_key]) ? $prod_map[$month_key] : 0;
                            
                            // WITHDRAWALS
                            $m_taken = isset($pay_map[$month_key]) ? $pay_map[$month_key] : 0;
                            
                            // NET
                            $m_net = $m_prod - $m_deduction - $m_taken;
                            ?>
                            <tr>
                                <td dir="ltr" class="fw-bold"><?= $month_key ?></td>
                                <td class="small"><?= $days ?> يوم</td>
                                <td class="text-success fw-bold"><?= number_format($m_prod) ?></td>
                                <td class="text-danger small"><?= number_format($m_deduction) ?></td>
                                <td class="text-warning small"><?= number_format($m_taken) ?></td>
                                <td class="fw-bold" style="color: <?= $m_net < 0 ? 'var(--danger)' : 'var(--success)' ?>">
                                    <?= number_format($m_net) ?> <small><?= $currency_symbol ?></small>
                                </td>
                            </tr>
                            <?php
                        }
                        ?>
                    </tbody>
                </table>
                <!-- Warning Removed -->
                <?php } ?>
            </div>

            <!-- Detailed Cuts -->
            <div class="card-glass shadow-sm header-print-only">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h5 class="fw-bold mb-0 text-primary"><i class="fa-solid fa-list-check me-2"></i> تفاصيل الإنتاج للفترة المختارة</h5>
                    <button onclick="window.print()" class="btn btn-sm btn-gold btn-premium no-print">
                        <i class="fa-solid fa-print me-1"></i> طباعة الكشف
                    </button>
                </div>

                <div class="table-responsive">
                    <table class="premium-table">
                        <thead>
                            <tr>
                                <th>التاريخ</th>
                                <th>الموديل</th>
                                <th>القصات</th>
                                <th>الفساتين</th>
                                <th>السعر</th>
                                <th>الإجمالي</th>
                            </tr>
                        </thead>
                    <tbody>
                        <?php foreach ($cuts_details as $row): ?>
                            <tr>
                                <td class="text-muted small"><?= $row['pdate'] ?></td>
                                <td class="fw-bold text-primary"><?= htmlspecialchars($row['model_name']) ?></td>
                                <td><span class="badge-lux bg-light text-dark border"><?= $row['real_cuts'] > 0 ? $row['real_cuts'] : '-' ?></span></td>
                                <td class="fw-bold"><?= $row['dresses_count'] ?></td>
                                <td class="small text-muted"><?= number_format($row['unit_price']) ?></td>
                                <td class="fw-bold text-success"><?= number_format($row['earned']) ?> <small><?= $currency_symbol ?></small></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($cuts_details))
                            echo "<tr><td colspan='6' class='text-center'>لا يوجد إنتاج هذا الشهر</td></tr>"; ?>
                    </tbody>
                        <tfoot class="bg-light">
                            <tr class="fw-bold">
                                <td colspan="2" class="text-end">الإجمالي للفترة:</td>
                                <td><?= $total_cuts_final ?></td>
                                <td><?= $total_dresses_final ?></td>
                                <td>-</td>
                                <td class="text-success h5 mb-0"><?= number_format($total_earned) ?> <small><?= $currency_symbol ?></small></td>
                            </tr>
                        </tfoot>
                </table>
            </div>
        </div>

        <!-- Payments Column -->
        <div class="col-lg-4">
            <!-- Add Payment Form -->
            <div class="card-glass shadow-sm mb-4">
                <h5 class="fw-bold mb-4 text-primary"><i class="fa-solid fa-hand-holding-dollar me-2"></i> تسجيل دفعة / مسحوب</h5>
                <form method="POST">
                    <input type="hidden" name="tailor_id" value="<?= $selected_tailor ?>">

                    <div class="mb-3">
                        <label class="form-label small fw-bold">نوع العملية</label>
                        <select name="payment_type" class="premium-input form-select" required>
                            <option value="withdrawal">مسحوب (سلفة)</option>
                            <option value="payment">دفعة راتب</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold">المبلغ (<?= $currency_symbol ?>)</label>
                        <input type="text" name="amount" class="premium-input" required inputmode="decimal"
                            oninput="this.value = this.value.replace(/[^0-9.]/g, '')">
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold">ملاحظة</label>
                        <input type="text" name="note" class="premium-input">
                    </div>

                    <button type="submit" name="add_payment" class="btn btn-gold btn-premium w-100 fw-bold py-2"><i class="fa-solid fa-save me-1"></i> حفظ العملية</button>
                </form>
            </div>

            <!-- History Table -->
            <div class="card-glass shadow-sm">
                <h5 class="fw-bold mb-4 text-primary"><i class="fa-solid fa-history me-2"></i> سجل العمليات المالية</h5>
                <div class="table-responsive">
                    <table class="premium-table">
                        <thead>
                            <tr>
                                <th>التاريخ</th>
                                <th>النوع</th>
                                <th>المبلغ</th>
                                <th>حذف</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payments_history as $ph): ?>
                                <tr>
                                    <td class="small text-muted"><?= date('d-m', strtotime($ph['payment_date'])) ?></td>
                                    <td>
                                        <?php if ($ph['payment_type'] == 'withdrawal'): ?>
                                            <span class="badge-lux bg-soft-danger text-danger">سلفة</span>
                                        <?php else: ?>
                                            <span class="badge-lux bg-soft-success text-success">دفعة</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="fw-bold"><?= number_format($ph['amount']) ?></td>
                                    <td>
                                        <form method="POST" onsubmit="return confirmDelete(this, 'حذف هذه العملية؟');">
                                            <input type="hidden" name="payment_id_del" value="<?= $ph['id'] ?>">
                                            <input type="hidden" name="tailor_id_ref" value="<?= $selected_tailor ?>">
                                            <button type="submit" name="delete_payment" class="btn text-danger p-0 border-0">
                                                <i class="fa-solid fa-circle-xmark"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

<?php else: ?>
    <div class="text-center mt-5">
        <h3 class="text-muted">الرجاء اختيار خياط لعرض بياناته</h3>
    </div>
<?php endif; ?>

<style>
    @media print {
        body * {
            visibility: hidden;
        }

        .main-container {
            margin: 0;
            padding: 0;
            display: block;
        }

        .sidebar,
        .card,
        h1,
        .no-print {
            display: none !important;
        }

        .header-print-only,
        .header-print-only * {
            visibility: visible;
        }

        .header-print-only {
            position: absolute;
            left: 0;
            top: 0;
            width: 100%;
        }

        .salary-calc {
            border: 1px solid #000;
            padding: 20px;
            margin-bottom: 20px;
        }
    }
</style>
<?php include 'footer.php'; ?>