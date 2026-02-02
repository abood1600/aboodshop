<?php 
require_once 'db.php';
require_once 'auth.php';

// Handle New Expense/Purchase
$currency_symbol = getSetting('currency', 'ريال');

if (isset($_POST['add_expense'])) {
    if (!hasPermission('finance.manage')) {
        $_SESSION['msg'] = ['type' => 'error', 'title' => 'خطأ', 'text' => 'ليس لديك صلاحية لإضافة مصاريف'];
    } else {
        $type = $_POST['type'];
        $amount = floatval($_POST['amount']);
        $desc = $_POST['description'];
        $date = !empty($_POST['expense_date']) ? $_POST['expense_date'] : date('Y-m-d H:i:s');

        $stmt = $db->prepare("INSERT INTO expenses (type, amount, description, expense_date) VALUES (?, ?, ?, ?)");
        $stmt->execute([$type, $amount, $desc, $date]);

        $_SESSION['msg'] = ['type' => 'success', 'title' => 'تم بنجاح', 'text' => 'تم تسجيل العملية بنجاح'];
    }
    header("Location: finance.php");
    exit;
}

// Handle Update Expense
if (isset($_POST['update_expense'])) {
    if (!hasPermission('finance.manage')) {
        $_SESSION['msg'] = ['type' => 'error', 'title' => 'خطأ', 'text' => 'ليس لديك صلاحية لتعديل المصاريف'];
    } else {
        $id = $_POST['edit_id'];
        $type = $_POST['type'];
        $amount = floatval($_POST['amount']);
        $desc = $_POST['description'];
        $date = $_POST['expense_date'];

        $db->prepare("UPDATE expenses SET type=?, amount=?, description=?, expense_date=? WHERE id=?")->execute([$type, $amount, $desc, $date, $id]);
        $_SESSION['msg'] = ['type' => 'success', 'title' => 'تم بنجاح', 'text' => 'تم تعديل العملية بنجاح'];
    }
    header("Location: finance.php");
    exit;
}

// Handle Delete Expense
if (isset($_POST['delete_expense'])) {
    if (!hasPermission('finance.manage')) {
        $_SESSION['msg'] = ['type' => 'error', 'title' => 'خطأ', 'text' => 'ليس لديك صلاحية لحذف المصاريف'];
    } else {
        $id = $_POST['expense_id'];
        $db->prepare("DELETE FROM expenses WHERE id = ?")->execute([$id]);
        $_SESSION['msg'] = ['type' => 'success', 'title' => 'تم بنجاح', 'text' => 'تم حذف العملية بنجاح'];
    }
    header("Location: finance.php");
    exit;
}

function getPageTitle() { return "المالية والمصاريف"; }
include 'header.php'; 
?>
<?php checkPermission('finance.view'); ?>

<?php
// Display Session Message
if (isset($_SESSION['msg'])) {
    $msg = $_SESSION['msg'];
    echo "<script>Swal.fire('{$msg['title']}', '{$msg['text']}', '{$msg['type']}');</script>";
    unset($_SESSION['msg']);
}

// Fetch for Edit
$edit_expense = null;
if (isset($_GET['edit_expense'])) {
    $id = intval($_GET['edit_expense']);
    $edit_expense = $db->query("SELECT * FROM expenses WHERE id=$id")->fetch();
}

// Financial Summary Calculations
$total_sales = $db->query("SELECT SUM(price) FROM sales WHERE is_returned::integer = 0")->fetchColumn() ?: 0;
$total_expenses = $db->query("SELECT SUM(amount) FROM expenses")->fetchColumn() ?: 0;
$net_profit = $total_sales - $total_expenses;

// Fetch Transactions
$transactions = $db->query("SELECT * FROM expenses ORDER BY expense_date DESC LIMIT 50")->fetchAll();
?>

<div class="row g-4">
    <!-- Header/Stats Section -->
    <div class="col-12">
        <div class="card-glass border-top border-primary" style="border-top-width: 4px !important;">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                <h2 class="fw-bold mb-0"><i class="fa-solid fa-wallet text-primary me-2"></i> الإدارة المالية</h2>
                <button onclick="window.print()" class="btn btn-premium btn-primary-pre">
                    <i class="fa-solid fa-print me-1"></i> طباعة التقرير
                </button>
            </div>
            
            <div class="row mt-4 g-3">
                <div class="col-md-4">
                    <div class="p-3 rounded-4 bg-success bg-opacity-10 border border-success border-opacity-20">
                        <div class="text-muted small fw-bold mb-1">إجمالي المبيعات (الوارد)</div>
                        <h3 class="text-success fw-bold mb-0"><?= number_format($total_sales) ?> <small class="fs-6 fw-normal"><?= $currency_symbol ?></small></h3>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="p-3 rounded-4 bg-danger bg-opacity-10 border border-danger border-opacity-20">
                        <div class="text-muted small fw-bold mb-1">إجمالي المصاريف والمشتريات</div>
                        <h3 class="text-danger fw-bold mb-0"><?= number_format($total_expenses) ?> <small class="fs-6 fw-normal"><?= $currency_symbol ?></small></h3>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="p-3 rounded-4 bg-primary bg-opacity-10 border border-primary border-opacity-20">
                        <div class="text-muted small fw-bold mb-1">صافي الأرباح</div>
                        <h3 class="text-primary fw-bold mb-0"><?= number_format($net_profit) ?> <small class="fs-6 fw-normal"><?= $currency_symbol ?></small></h3>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <!-- Form Section -->
        <div class="card-glass h-100">
            <h5 class="fw-bold mb-4">
                <i class="fa-solid <?= $edit_expense ? 'fa-pen-to-square' : 'fa-plus-circle' ?> me-2 text-primary"></i>
                <?= $edit_expense ? 'تعديل عملية' : 'تسجيل مصروف / شراء' ?>
            </h5>

            <form method="POST">
                <?php if ($edit_expense): ?>
                    <input type="hidden" name="edit_id" value="<?= $edit_expense['id'] ?>">
                <?php endif; ?>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">نوع العملية</label>
                    <select name="type" class="premium-input form-select" required>
                        <?php
                        $tvals = [
                            'fabric' => 'شراء قماش',
                            'accessory' => 'شراء إكسسوارات',
                            'rent' => 'إيجار',
                            'electricity' => 'كهرباء / ماء',
                            'salary' => 'رواتب',
                            'other' => 'نثريات أخرى'
                        ];
                        foreach ($tvals as $v => $l) {
                            $sel = ($edit_expense && $edit_expense['type'] == $v) ? 'selected' : '';
                            echo "<option value='$v' $sel>$l</option>";
                        }
                        ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">المبلغ</label>
                    <div class="input-group">
                        <input type="number" step="0.01" name="amount" class="premium-input text-center fs-4 fw-bold" placeholder="0.00" required
                               value="<?= $edit_expense ? $edit_expense['amount'] : '' ?>">
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">التاريخ</label>
                    <input type="datetime-local" name="expense_date" class="premium-input" 
                           value="<?= $edit_expense ? date('Y-m-d\TH:i', strtotime($edit_expense['expense_date'])) : date('Y-m-d\TH:i') ?>">
                </div>

                <div class="mb-4">
                    <label class="form-label small fw-bold text-muted">التفاصيل / ملاحظات</label>
                    <textarea name="description" class="premium-input" rows="3" placeholder="أدخل تفاصيل العملية هنا..."><?= $edit_expense ? htmlspecialchars($edit_expense['description']) : '' ?></textarea>
                </div>

                <div class="d-grid gap-2">
                    <button type="submit" name="<?= $edit_expense ? 'update_expense' : 'add_expense' ?>" class="btn btn-premium <?= $edit_expense ? 'btn-gold' : 'btn-primary-pre' ?> py-3">
                        <i class="fa-solid fa-save me-2"></i> <?= $edit_expense ? 'حفظ التعديلات' : 'تأكيد تسجيل المصرف' ?>
                    </button>
                    <?php if ($edit_expense): ?>
                        <a href="finance.php" class="btn btn-light rounded-pill">إلغاء التعديل</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <div class="col-lg-8">
        <!-- Table Section -->
        <div class="card-glass">
            <h5 class="fw-bold mb-4"><i class="fa-solid fa-list-ul me-2 text-primary"></i> سجل المصاريف والمشتريات</h5>
            <div class="table-responsive">
                <table class="premium-table">
                    <thead>
                        <tr>
                            <th>النوع</th>
                            <th>الوصف</th>
                            <th class="text-end">المبلغ (<?= $currency_symbol ?>)</th>
                            <th>التاريخ</th>
                            <th class="text-center no-print">إجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $types_map = [
                            'fabric' => 'شراء قماش',
                            'accessory' => 'شراء إكسسوارات',
                            'rent' => 'إيجار',
                            'electricity' => 'كهرباء / ماء',
                            'salary' => 'رواتب',
                            'other' => 'نثريات أخرى'
                        ];
                        foreach ($transactions as $t): 
                        ?>
                            <tr>
                                <td>
                                    <span class="badge-lux bg-light text-dark border fw-bold">
                                        <?= $types_map[$t['type']] ?? $t['type'] ?>
                                    </span>
                                </td>
                                <td><span class="text-muted small"><?= htmlspecialchars($t['description']) ?></span></td>
                                <td class="text-end fw-bold text-danger">
                                    -<?= number_format($t['amount']) ?>
                                </td>
                                <td dir="ltr" class="small text-muted">
                                    <?= date('Y-m-d', strtotime($t['expense_date'])) ?>
                                </td>
                                <td class="text-center no-print">
                                    <div class="d-flex gap-2 justify-content-center">
                                        <a href="finance.php?edit_expense=<?= $t['id'] ?>" class="btn btn-sm btn-outline-primary rounded-circle" style="width: 32px; height: 32px; padding: 0; line-height: 32px;">
                                            <i class="fa-solid fa-pen" style="font-size: 0.8rem;"></i>
                                        </a>
                                        <form method="POST" onsubmit="return confirmDelete(this, 'هل أنت متأكد من حذف هذه المعاملة؟');" style="display:inline;">
                                            <input type="hidden" name="expense_id" value="<?= $t['id'] ?>">
                                            <button type="submit" name="delete_expense" class="btn btn-sm btn-outline-danger rounded-circle" style="width: 32px; height: 32px; padding: 0; line-height: 32px;">
                                                <i class="fa-solid fa-trash" style="font-size: 0.8rem;"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if(empty($transactions)): ?>
                            <tr><td colspan="5" class="py-5 text-center text-muted">لا توجد عمليات مسجلة حالياً.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>