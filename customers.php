<?php
function getPageTitle() { return "دليل العملاء والديون"; }
require_once 'header.php';

if (!hasPermission('customers.view')) {
    echo "<div class='alert alert-danger'>ليس لديك صلاحية للوصول لهذه الصفحة</div>";
    require_once 'footer.php';
    exit;
}

// Handle Add Customer (PRG Pattern)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_customer'])) {
    if (!hasPermission('customers.manage')) {
        $_SESSION['msg'] = ['title' => 'خطأ', 'text' => 'ليس لديك صلاحية لإضافة عملاء', 'icon' => 'error'];
    } else {
        $name = $_POST['name'];
        $phone = $_POST['phone'];
        $notes = $_POST['notes'];
        
        $stmt = $db->prepare("INSERT INTO customers (name, phone, notes) VALUES (?, ?, ?)");
        if ($stmt->execute([$name, $phone, $notes])) {
            $_SESSION['msg'] = ['title' => 'تم بنجاح', 'text' => 'تم إضافة العميل بنجاح', 'icon' => 'success'];
        } else {
            $_SESSION['msg'] = ['title' => 'خطأ', 'text' => 'حدث خطأ أثناء الإضافة', 'icon' => 'error'];
        }
    }
    header('Location: customers.php');
    exit;
}

$currency_symbol = getSetting('currency', 'ريال');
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

<div class="row g-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-1">
            <h2 class="fw-bold mb-0 text-primary"><i class="fa-solid fa-users me-2"></i> دليل العملاء والديون</h2>
            <?php if (hasPermission('customers.manage')): ?>
                <button class="btn btn-premium btn-primary-pre" data-bs-toggle="modal" data-bs-target="#addCustomerModal">
                    <i class="fa-solid fa-plus me-2"></i> إضافة عميل جديد
                </button>
            <?php endif; ?>
        </div>
        <p class="text-muted">إدارة بيانات العملاء، الحسابات الجارية، وتتبع الديون المستحقة.</p>
    </div>

    <!-- Stats Overview -->
    <?php
    $stats = $db->query("SELECT COUNT(*) as total, SUM(CASE WHEN current_balance > 0 THEN current_balance ELSE 0 END) as total_debts FROM customers")->fetch();
    ?>
    <div class="col-md-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-info">
                <h3 class="stat-value"><?= number_format($stats['total']) ?></h3>
                <p class="stat-label">إجمالي العملاء</p>
            </div>
            <div class="stat-icon-wrapper bg-primary bg-opacity-10">
                <i class="fa-solid fa-users text-primary"></i>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-info">
                <h3 class="stat-value text-danger"><?= number_format($stats['total_debts']) ?> <small class="fs-6 fw-normal text-muted"><?= $currency_symbol ?></small></h3>
                <p class="stat-label">إجمالي المديونيات</p>
            </div>
            <div class="stat-icon-wrapper bg-danger bg-opacity-10">
                <i class="fa-solid fa-money-bill-trend-up text-danger"></i>
            </div>
        </div>
    </div>

    <!-- Customer List -->
    <div class="col-12">
        <div class="card-glass shadow-sm">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h5 class="fw-bold mb-0"><i class="fa-solid fa-list me-2"></i> قائمة العملاء</h5>
                <div class="search-box">
                    <input type="text" id="custSearch" class="premium-input form-control-sm" placeholder="بحث بالاسم أو الهاتف..." onkeyup="universalFilter('custSearch', 'customersTable')">
                </div>
            </div>

            <div class="table-responsive">
                <table class="premium-table" id="customersTable">
                    <thead>
                        <tr>
                            <th>الاسم</th>
                            <th>رقم الهاتف</th>
                            <th>الرصيد الحالي</th>
                            <th>ملاحظات</th>
                            <th class="text-center">إدارة</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $customers = $db->query("SELECT * FROM customers ORDER BY name ASC")->fetchAll();
                        foreach ($customers as $cust): 
                            $balanceClass = $cust['current_balance'] > 0 ? 'text-danger fw-bold' : ($cust['current_balance'] < 0 ? 'text-success fw-bold' : 'text-muted');
                        ?>
                            <tr>
                                <td class="fw-bold">
                                    <div class="d-flex align-items-center">
                                        <div class="avatar-sm bg-light rounded-circle d-flex align-items-center justify-content-center me-2 text-primary fw-bold" style="width: 35px; height: 35px;">
                                            <?= mb_substr($cust['name'], 0, 1, 'UTF-8') ?>
                                        </div>
                                        <?= htmlspecialchars($cust['name']) ?>
                                    </div>
                                </td>
                                <td><?= htmlspecialchars($cust['phone']) ?></td>
                                <td class="<?= $balanceClass ?>" dir="ltr">
                                    <?= number_format($cust['current_balance']) ?>
                                    <small class="fw-normal"><?= $currency_symbol ?></small>
                                    <?php if($cust['current_balance'] > 0): ?>
                                        <small class="d-block text-muted opacity-50" style="font-size: 0.7rem;">عليه دين</small>
                                    <?php elseif($cust['current_balance'] < 0): ?>
                                        <small class="d-block text-muted opacity-50" style="font-size: 0.7rem;">له رصيد</small>
                                    <?php endif; ?>
                                </td>
                                <td class="text-truncate" style="max-width: 200px;"><?= htmlspecialchars($cust['notes']) ?></td>
                                <td class="text-center">
                                    <a href="customer_details.php?id=<?= $cust['id'] ?>" class="btn btn-sm btn-premium btn-gold">
                                        <i class="fa-solid fa-file-invoice-dollar me-1"></i> كشف حساب
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Add Customer Modal -->
<div class="modal fade" id="addCustomerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
            <div class="modal-header bg-primary text-white border-0 py-3" style="border-radius: 20px 20px 0 0;">
                <h5 class="modal-title fw-bold"><i class="fa-solid fa-user-plus me-2"></i> إضافة عميل جديد</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body p-4">
                    <div class="mb-4">
                        <label class="form-label fw-bold small">اسم العميل بالكامل *</label>
                        <input type="text" name="name" class="premium-input" placeholder="مثال: محمد أحمد علي" required>
                    </div>
                    <div class="mb-4">
                        <label class="form-label fw-bold small">رقم الهاتف</label>
                        <input type="text" name="phone" class="premium-input" placeholder="7XXXXXXXX">
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-bold small">ملاحظات إضافية</label>
                        <textarea name="notes" class="premium-input" rows="3" placeholder="أي بيانات إضافية عن العميل..."></textarea>
                    </div>
                </div>
                <div class="modal-footer border-0 p-4 pt-0">
                    <button type="submit" name="add_customer" class="btn btn-premium btn-primary-pre w-100 py-2">
                        <i class="fa-solid fa-save me-2"></i> حفظ البيانات
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once 'footer.php'; ?>
