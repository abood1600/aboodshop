<?php include 'header.php'; ?>
<?php checkPermission('staff.view'); ?>

<?php
// Handle Submissions
if (isset($_POST['add_staff'])) {
    if (!hasPermission('staff.manage')) {
        echo "<script>alert('ليس لديك صلاحية لإضافة موظفين');</script>";
    } else {
    $name = $_POST['name'];
    $role = $_POST['role'];
    $salary = $_POST['fixed_salary'];
    $daily = $_POST['daily_deduction'] ?: 2000;

    $stmt = $db->prepare("INSERT INTO staff (name, role, fixed_salary, daily_deduction) VALUES (?, ?, ?, ?)");
    $stmt->execute([$name, $role, $salary, $daily]);
    echo "<script>alert('تم إضافة الموظف بنجاح');</script>";
    }
}

if (isset($_POST['add_transaction'])) {
    if (!hasPermission('staff.manage')) {
        echo "<script>alert('ليس لديك صلاحية لإضافة عمليات مالية');</script>";
    } else {
    $staff_id = $_POST['staff_id'];
    $type = $_POST['type']; // 'salary', 'advance'
    $amount = $_POST['amount'];
    $note = $_POST['note'];

    $stmt = $db->prepare("INSERT INTO staff_payments (staff_id, amount, payment_type, note) VALUES (?, ?, ?, ?)");
    $stmt->execute([$staff_id, $amount, $type, $note]);
    echo "<script>alert('تم تسجيل العملية بنجاح');</script>";
    }
}

// Handle Update Staff
if (isset($_POST['update_staff'])) {
    if (!hasPermission('staff.manage')) {
        echo "<script>alert('ليس لديك صلاحية لتعديل بيانات الموظفين');</script>";
    } else {
    $id = $_POST['edit_staff_id'];
    $name = $_POST['name'];
    $role = $_POST['role'];
    $salary = $_POST['fixed_salary'];
    $daily = $_POST['daily_deduction'];

    $db->prepare("UPDATE staff SET name=?, role=?, fixed_salary=?, daily_deduction=? WHERE id=?")->execute([$name, $role, $salary, $daily, $id]);
    echo "<script>alert('تم تحديث بيانات الموظف بنجاح'); window.location='staff.php';</script>";
    }
}

// Fetch for Editing
$edit_staff_data = null;
if (isset($_GET['edit_staff'])) {
    $id = $_GET['edit_staff'];
    $edit_staff_data = $db->query("SELECT * FROM staff WHERE id=$id")->fetch();
}

// Handle Deletions
if (isset($_POST['delete_transaction'])) {
    if (!hasPermission('staff.manage')) {
        echo "<script>alert('ليس لديك صلاحية لحذف العمليات');</script>";
    } else {
    $id = $_POST['trans_id'];
    $db->prepare("DELETE FROM staff_payments WHERE id = ?")->execute([$id]);
    echo "<script>alert('تم حذف المعاملة');</script>";
    }
}

if (isset($_POST['delete_staff'])) {
    if (!hasPermission('staff.manage')) {
        echo "<script>alert('ليس لديك صلاحية لحذف الموظفين');</script>";
    } else {
    $id = $_POST['staff_id_del'];
    // Delete payments first
    $db->prepare("DELETE FROM staff_payments WHERE staff_id = ?")->execute([$id]);
    // Delete staff
    $db->prepare("DELETE FROM staff WHERE id = ?")->execute([$id]);
    echo "<script>alert('تم حذف الموظف وجميع سجلاته'); window.location='staff.php';</script>";
    }
}

// Handle Staff Settings (Start Date)
if (isset($_POST['update_staff_settings'])) {
    if (!hasPermission('staff.manage')) {
        echo "<script>alert('ليس لديك صلاحية لتعديل الإعدادات');</script>";
    } else {
    $id = $_POST['staff_id_settings'];
    $s_date = $_POST['start_date'];
    $db->prepare("UPDATE staff SET start_date = ? WHERE id = ?")->execute([$s_date, $id]);
    echo "<script>alert('تم تحديث تاريخ البدء بنجاح');</script>";
    }
}

// Handle Vacation Toggle
if (isset($_POST['toggle_vacation'])) {
    if (!hasPermission('staff.manage')) {
        echo "<script>alert('ليس لديك صلاحية لتعديل حالة الإجازة');</script>";
    } else {
    $id = $_POST['staff_id_vac'];
    $action = $_POST['vac_action'];

    $st_data = $db->query("SELECT * FROM staff WHERE id=$id")->fetch();

    if ($action == 'start') {
        if (!$st_data['is_on_vacation']) {
            $db->prepare("UPDATE staff SET is_on_vacation=TRUE, vacation_start_date=CURRENT_DATE WHERE id=?")->execute([$id]);
            echo "<script>alert('تم تسجيل بدء الإجازة.');</script>";
        }
    } else {
        if ($st_data['is_on_vacation']) {
            $start = new DateTime($st_data['vacation_start_date']);
            $end = new DateTime();
            $days = $start->diff($end)->days;

            $new_total = $st_data['total_vacation_days'] + $days;
            $db->prepare("UPDATE staff SET is_on_vacation=FALSE, vacation_start_date=NULL, total_vacation_days=? WHERE id=?")->execute([$new_total, $id]);
            echo "<script>alert('تم تسجيل العودة من الإجازة.');</script>";
        }
    }
    }
}

// Fetch Staff
$staff_list = $db->query("SELECT * FROM staff")->fetchAll();
$selected_staff = isset($_GET['staff_id']) ? $_GET['staff_id'] : null;
$selected_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-01');
$selected_to = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');

$history = [];
$balance = 0;

if ($selected_staff) {
    // Get History
    $stmt = $db->prepare("SELECT * FROM staff_payments WHERE staff_id = ? ORDER BY payment_date DESC");
    $stmt->execute([$selected_staff]);
    $history = $stmt->fetchAll();

    // Calculate Balance (Salary Taken vs Advances)
    // Show Total Taken in selected period vs Fixed Salary.
    $stmt = $db->prepare("SELECT SUM(amount) FROM staff_payments WHERE staff_id = ? AND date(payment_date) BETWEEN ? AND ?");
    $stmt->execute([$selected_staff, $selected_from, $selected_to]);
    $total_taken = $stmt->fetchColumn() ?: 0;

    // Get Staff Details
    $s_info = $db->prepare("SELECT * FROM staff WHERE id = ?");
    $s_info->execute([$selected_staff]);
    $current_staff = $s_info->fetch();

    // Calculate Deduction
    $total_daily_deduction = 0;
    $days_worked = 0;
    if ($current_staff['start_date']) {
        $start_d = new DateTime($current_staff['start_date']);
        $now_d = new DateTime();
        $total_days = $start_d->diff($now_d)->days;

        // Vacation Calculation Removed as per User Request (to avoid deduction mismatch)
        // $vacation_days = $current_staff['total_vacation_days'];
        // if ($current_staff['is_on_vacation'] && $current_staff['vacation_start_date']) {
        //     $v_start = new DateTime($current_staff['vacation_start_date']);
        //     $v_diff = $v_start->diff($now_d);
        //     $vacation_days += $v_diff->days;
        // }

        // $days_worked = max(0, $total_days - $vacation_days);
        $days_worked = max(0, $total_days); // Simple straight days count
        $daily_val = $current_staff['daily_deduction'] ?: 2000;
        $total_daily_deduction = $days_worked * $daily_val;
    }
}

?>

<h1><i class="fa-solid fa-user-tie"></i> إدارة طاقم العمل (رواتب ثابتة)</h1>

<div class="grid-2 mt-3">
    <!-- Register/Edit Staff -->
    <div class="table-container">
        <?php if ($edit_staff_data): ?>
            <h3><i class="fa-solid fa-pen-to-square"></i> تعديل بيانات موظف</h3>
        <?php else: ?>
            <h3>تسجيل موظف جديد</h3>
        <?php endif; ?>

        <form method="POST" class="mt-3">
            <?php if ($edit_staff_data): ?>
                <input type="hidden" name="edit_staff_id" value="<?= $edit_staff_data['id'] ?>">
            <?php endif; ?>

            <div class="form-group mb-2">
                <label>الاسم الكامل</label>
                <input type="text" name="name" class="form-control" required
                    value="<?= $edit_staff_data ? htmlspecialchars($edit_staff_data['name']) : '' ?>">
            </div>
            <div class="form-group mb-2">
                <label>المسمى الوظيفي (مثال: مبيعات، مشرف)</label>
                <input type="text" name="role" class="form-control" required
                    value="<?= $edit_staff_data ? htmlspecialchars($edit_staff_data['role']) : '' ?>">
            </div>
            <div class="form-group mb-2">
                <label>الراتب الشهري الثابت</label>
                <input type="text" name="fixed_salary" class="form-control" required inputmode="decimal"
                    value="<?= $edit_staff_data ? $edit_staff_data['fixed_salary'] : '' ?>"
                    oninput="this.value = this.value.replace(/[^0-9.]/g, '')">
            </div>
            <div class="form-group mb-2">
                <label>قيمة الخصم اليومي (الصرفة)</label>
                <input type="text" name="daily_deduction" class="form-control" placeholder="الافتراضي 2000" inputmode="numeric" oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                    value="<?= $edit_staff_data ? $edit_staff_data['daily_deduction'] : '2000' ?>">
            </div>

            <?php if ($edit_staff_data): ?>
                <button type="submit" name="update_staff" class="btn btn-warning w-100">حفظ التعديلات</button>
                <a href="staff.php" class="btn btn-secondary w-100 mt-1">إلغاء</a>
            <?php else: ?>
                <button type="submit" name="add_staff" class="btn btn-primary w-100">تسجيل</button>
            <?php endif; ?>
        </form>
    </div>

    <!-- Payment Form -->
    <div class="table-container">
        <h3>صرف راتب / سلفة</h3>
        <form method="POST" class="mt-3">
            <div class="form-group mb-2">
                <label>اختر الموظف</label>
                <select name="staff_id" class="form-control" required>
                    <option value="">-- اختر --</option>
                    <?php foreach ($staff_list as $s): ?>
                        <option value="<?= $s['id'] ?>"><?= $s['name'] ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group mb-2">
                <label>نوع العملية</label>
                <select name="type" class="form-control">
                    <option value="salary">صرف راتب</option>
                    <option value="advance">سلفة (مسحوب)</option>
                </select>
            </div>
            <div class="form-group mb-2">
                <label>المبلغ</label>
                <input type="text" name="amount" class="form-control" required inputmode="decimal"
                    oninput="this.value = this.value.replace(/[^0-9.]/g, '')">
            </div>
            <div class="form-group mb-2">
                <label>ملاحظة</label>
                <input type="text" name="note" class="form-control">
            </div>
            <button type="submit" name="add_transaction" class="btn btn-success w-100">حفظ العملية</button>
        </form>
    </div>
</div>

<!-- Statement Section -->
<div class="card p-3 mt-4">
    <h3>كشف حساب موظف</h3>
    <form method="GET" class="d-flex gap-3 align-items-end">
        <div class="form-group">
            <label>اختر الموظف</label>
            <select name="staff_id" class="form-control" style="min-width:200px;" onchange="this.form.submit()">
                <option value="">-- اختر موظف للكشف --</option>
                <?php foreach ($staff_list as $s): ?>
                    <option value="<?= $s['id'] ?>" <?= $selected_staff == $s['id'] ? 'selected' : '' ?>><?= $s['name'] ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>من تاريخ</label>
            <input type="date" name="date_from" class="form-control" value="<?= $selected_from ?>"
                onchange="this.form.submit()">
        </div>
        <div class="form-group">
            <label>إلى تاريخ</label>
            <input type="date" name="date_to" class="form-control" value="<?= $selected_to ?>"
                onchange="this.form.submit()">
        </div>
        <button type="submit" class="btn btn-primary">عرض</button>
    </form>

    <?php if ($selected_staff): ?>
        <div class="mt-4">

            <!-- Settings & Stats -->
            <div class="accordion mb-3" id="stSettings">
                <button class="btn btn-sm btn-outline-secondary w-100" type="button" data-bs-toggle="collapse"
                    data-bs-target="#stSetBox">
                    <i class="fa-solid fa-gear"></i> إعدادات الموظف (البدء والإجازات)
                </button>
                <div id="stSetBox" class="collapse mt-2 p-2 border rounded">
                    <form method="POST">
                        <input type="hidden" name="staff_id_settings" value="<?= $current_staff['id'] ?>">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text">تاريخ بدابة العمل</span>
                            <input type="date" name="start_date" class="form-control"
                                value="<?= $current_staff['start_date'] ?>">
                            <button class="btn btn-primary" type="submit" name="update_staff_settings">حفظ</button>
                        </div>
                    </form>

                    <div class="mt-2 d-flex justify-content-between align-items-center">
                        <span>الحالة:
                            <?php if ($current_staff['is_on_vacation']): ?>
                                <span class="badge bg-warning text-dark">إجازة</span>
                            <?php else: ?>
                                <span class="badge bg-success">دوام</span>
                            <?php endif; ?>
                        </span>

                        <form method="POST">
                            <input type="hidden" name="staff_id_vac" value="<?= $current_staff['id'] ?>">
                            <?php if ($current_staff['is_on_vacation']): ?>
                                <input type="hidden" name="vac_action" value="end">
                                <button class="btn btn-outline-success btn-sm" type="submit" name="toggle_vacation">إنهاء
                                    الإجازة</button>
                            <?php else: ?>
                                <input type="hidden" name="vac_action" value="start">
                                <button class="btn btn-outline-danger btn-sm" type="submit" name="toggle_vacation">بدء
                                    إجازة</button>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>
            </div>

                <div class="card bg-white p-3 border-0 shadow-sm" style="max-width: 600px; margin: 0 auto;">
                    <div class="d-flex justify-content-between align-items-center mb-3 border-bottom pb-2">
                        <h4 class="m-0 text-primary">الموظف: <?= htmlspecialchars($current_staff['name']) ?></h4>
                        <span class="badge bg-secondary"><?= htmlspecialchars($current_staff['role']) ?></span>
                    </div>

                    <?php
                    // Salary Accumulation Logic
                    $earned_salary = 0;
                    if ($current_staff['start_date']) {
                        // Calculate total days from start date to now (inclusive) - same as days_worked
                        $salary_per_day = $current_staff['fixed_salary'] / 30;
                        $earned_salary = $days_worked * $salary_per_day;
                    }
                    ?>

                    <div class="payslip-row d-flex justify-content-between mb-2">
                        <span>الراتب الشهري الثابت:</span>
                        <strong class="text-dark"><?= number_format($current_staff['fixed_salary']) ?></strong>
                    </div>

                    <?php if ($current_staff['start_date']): ?>
                        <div class="payslip-row d-flex justify-content-between mb-2 text-primary">
                            <span>
                                الراتب المستحق (تراكمي منذ البدء):
                                <br>
                                <small class="text-muted">(<?= $days_worked ?> يوم عمل × <?= number_format($salary_per_day, 0) ?>/يوم)</small>
                            </span>
                            <strong>+<?= number_format($earned_salary) ?></strong>
                        </div>

                        <div class="payslip-row d-flex justify-content-between mb-2 text-danger">
                            <span>
                                إجمالي الخصم اليومي (الصرفة):
                                <br>
                                <small class="text-muted">(<?= $days_worked ?> يوم × <?= number_format($current_staff['daily_deduction'] ?: 2000) ?>)</small>
                            </span>
                            <strong>-<?= number_format($total_daily_deduction) ?></strong>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-warning text-center">يرجى تحديد تفاصيل تاريخ البدء لحساب الرواتب والخصومات</div>
                    <?php endif; ?>

                    <div class="payslip-row d-flex justify-content-between mb-2 text-warning">
                        <span>المسحوبات (في الفترة):</span>
                        <strong>-<?= number_format($total_taken) ?></strong>
                    </div>

                    <hr class="my-2">

                    <div class="payslip-row d-flex justify-content-between align-items-center">
                        <span class="h5 m-0">الباقي (الصافي المستحق):</span>
                        <?php 
                            // Net = Earned - Deductions - Withdrawals
                            $net = $earned_salary - $total_taken - $total_daily_deduction;
                        ?>
                        <strong class="h4 m-0 <?= $net < 0 ? 'text-danger' : 'text-success' ?>">
                            <?= number_format($net) ?>
                        </strong>
                    </div>
                </div>

                </div>

                <!-- Monthly Breakdown Section -->
                <div class="card p-3 mt-4">
                    <h4><i class="fa-solid fa-calendar-alt"></i> التفاصيل الشهرية</h4>
                    <?php
                    if ($current_staff['start_date']) {
                        $start = new DateTime($current_staff['start_date']);
                        $end = new DateTime();
                        $end->modify('last day of this month');
                        
                        $interval = DateInterval::createFromDateString('1 month');
                        $period = new DatePeriod($start, $interval, $end);
                        
                        // Fetch all payments for this staff to map them
                        $payments_map = [];
                        foreach ($history as $sp) {
                            $m = date('Y-m', strtotime($sp['payment_date']));
                            if (!isset($payments_map[$m])) $payments_map[$m] = 0;
                            // Only count advances/withdrawals here as "Taken"
                            // If you have 'salary' payment type, maybe treat differently?
                            // For now, assuming all payments are "withdrawals" from the accrued balance.
                            // But usually 'salary' payment clears balance. 
                            // Current logic: All payments subtract from Net.
                            $payments_map[$m] -= $sp['amount']; // Store as negative for display
                        }
                    ?>
                    <table class="table table-bordered table-striped mt-3">
                        <thead class="table-dark">
                            <tr>
                                <th>الشهر</th>
                                <th>الأيام المحسوبة</th>
                                <th>الراتب المستحق (+)</th>
                                <th>الصرفة اليومية (-)</th>
                                <th>المسحوبات (-)</th>
                                <th>الصافي الشهري</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $total_net_chk = 0;
                            foreach ($period as $dt) {
                                $month_key = $dt->format('Y-m');
                                $month_name = $dt->format('F Y'); // Arabic months would be better but keeping simple for now
                                
                                // Calculate Days in this month relative to start date
                                // Start of this month iteration
                                $m_start = new DateTime($month_key . '-01');
                                // If actual start date is after this month start, use actual start
                                if ($start > $m_start) $m_start = clone $start;
                                
                                // End of this month iteration
                                $m_end = new DateTime($month_key . '-01');
                                $m_end->modify('last day of this month');
                                // If today is before month end (current month), use today? 
                                // Or calculate full month entitlement? 
                                // Usually for past months use full, for current use up to today.
                                $now = new DateTime();
                                if ($m_end > $now) $m_end = clone $now;

                                // If start > end (future), skip
                                if ($m_start > $m_end) continue;
                                
                                $days = $m_end->diff($m_start)->days + 1; // Inclusive
                                
                                // Salary Entitlement
                                // Daily Rate * Days
                                $m_salary = ($current_staff['fixed_salary'] / 30) * $days;
                                
                                // Deductions
                                $m_deduction = $days * ($current_staff['daily_deduction'] ?: 2000);
                                
                                // Withdrawals
                                $m_taken = isset($payments_map[$month_key]) ? abs($payments_map[$month_key]) : 0;
                                
                                $m_net = $m_salary - $m_deduction - $m_taken;
                                $total_net_chk += $m_net;
                                ?>
                                <tr>
                                    <td dir="ltr"><?= $month_key ?></td>
                                    <td><?= $days ?> يوم</td>
                                    <td class="text-success"><?= number_format($m_salary) ?></td>
                                    <td class="text-danger"><?= number_format($m_deduction) ?></td>
                                    <td class="text-warning"><?= number_format($m_taken) ?></td>
                                    <td style="font-weight:bold; color: <?= $m_net < 0 ? 'red' : 'green' ?>">
                                        <?= number_format($m_net) ?>
                                    </td>
                                </tr>
                                <?php
                            }
                            ?> 
                        </tbody>
                        <tfoot class="table-light">
                            <tr>
                                <th colspan="5" class="text-end">الإجمالي الصافي (مطابقة):</th>
                                <th><?= number_format($total_net_chk) ?></th>
                            </tr>
                        </tfoot>
                    </table>
                    <!-- Warning Removed -->
                    <?php } else { echo "<p class='alert alert-info mt-2'>يرجى تحديد تاريخ البدء لعرض الكشف الشهري.</p>"; } ?>
                </div>

                <div class="mt-3">
                    <a href="staff.php?edit_staff=<?= $current_staff['id'] ?>" class="btn btn-primary btn-sm">تعديل
                        بيانات</a>
                    <form method="POST" class="d-inline"
                        onsubmit="return confirmDelete(this, 'هل أنت متأكد من حذف هذا الموظف؟ سيتم حذف جميع سجلاته المالية!');">
                        <input type="hidden" name="staff_id_del" value="<?= $current_staff['id'] ?>">
                        <button type="submit" name="delete_staff" class="btn btn-danger btn-sm">حذف الموظف</button>
                    </form>
                </div>
            </div>

            <!-- Transaction History Card -->
            <div class="card p-3 mt-4">
            <h4><i class="fa-solid fa-list"></i> سجل العمليات بالتفصيل</h4>
            <table class="table table-bordered">
                <thead>
                    <tr>
                        <th>التاريخ</th>
                        <th>النوع</th>
                        <th>المبلغ</th>
                        <th>ملاحظة</th>
                        <th>حذف</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($history as $h): ?>
                        <tr>
                            <td><?= $h['payment_date'] ?></td>
                            <td><?= $h['payment_type'] == 'salary' ? '<span class="badge badge-success">راتب</span>' : '<span class="badge badge-warning">سلفة</span>' ?>
                            </td>
                            <td><?= number_format($h['amount'], 2) ?></td>
                            <td><?= $h['note'] ?></td>
                            <td>
                                <form method="POST" onsubmit="return confirmDelete(this, 'حذف هذه العملية؟');">
                                    <input type="hidden" name="trans_id" value="<?= $h['id'] ?>">
                                    <button type="submit" name="delete_transaction" class="btn btn-danger btn-sm"
                                        style="padding:0 5px;">x</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php include 'footer.php'; ?>