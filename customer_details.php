<?php
require_once 'db.php';
require_once 'auth.php';

$customer_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if (!$customer_id) {
    header("Location: customers.php");
    exit;
}

// Process POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 1. Add Payment / Adjustment
    if (isset($_POST['add_payment']) || isset($_POST['adjust_balance'])) {
        if (!hasPermission('customers.pay')) {
            $_SESSION['msg'] = ['type' => 'error', 'title' => 'خطأ', 'text' => 'ليس لديك صلاحية لإضافة عمليات مالية'];
        } else {
            try {
                $db->beginTransaction();
                $amount = floatval($_POST['amount']);
                $note = $_POST['note'];

                if (isset($_POST['add_payment'])) {
                    $db->prepare("UPDATE customers SET current_balance = current_balance - ? WHERE id = ?")->execute([$amount, $customer_id]);
                    $db->prepare("INSERT INTO customer_transactions (customer_id, type, amount, note) VALUES (?, 'payment', ?, ?)")->execute([$customer_id, $amount, $note]);
                } elseif (isset($_POST['adjust_balance'])) {
                    $adjustment_type = $_POST['adj_type']; 
                    if ($adjustment_type == 'add_debt') {
                         $db->prepare("UPDATE customers SET current_balance = current_balance + ? WHERE id = ?")->execute([$amount, $customer_id]);
                    } else {
                         $db->prepare("UPDATE customers SET current_balance = current_balance - ? WHERE id = ?")->execute([$amount, $customer_id]);
                    }
                    $full_note = "تسوية رصيد ($note)";
                    $db->prepare("INSERT INTO customer_transactions (customer_id, type, amount, note) VALUES (?, 'opening', ?, ?)")->execute([$customer_id, $amount, $full_note]);
                }
                $db->commit();
                $_SESSION['msg'] = ['type' => 'success', 'title' => 'تم بنجاح', 'text' => 'تمت العملية بنجاح'];
            } catch (Exception $e) {
                $db->rollBack();
                $_SESSION['msg'] = ['type' => 'error', 'title' => 'خطأ', 'text' => $e->getMessage()];
            }
        }
    }

    // 2. Edit Customer Profile
    if (isset($_POST['edit_customer'])) {
        if (!hasPermission('customers.manage')) {
            $_SESSION['msg'] = ['type' => 'error', 'title' => 'خطأ', 'text' => 'ليس لديك صلاحية لتعديل بيانات العملاء'];
        } else {
            $name = $_POST['name'];
            $phone = $_POST['phone'];
            $address = $_POST['address'];
            $notes = $_POST['notes'];
            $db->prepare("UPDATE customers SET name=?, phone=?, address=?, notes=? WHERE id=?")->execute([$name, $phone, $address, $notes, $customer_id]);
            $_SESSION['msg'] = ['type' => 'success', 'title' => 'تم بنجاح', 'text' => 'تم تحديث بيانات العميل'];
        }
    }

    // 3. Delete Customer
    if (isset($_POST['delete_customer'])) {
        if (!hasPermission('admin')) {
            $_SESSION['msg'] = ['type' => 'error', 'title' => 'خطأ', 'text' => 'ليس لديك صلاحية لحذف العملاء'];
        } else {
            $db->prepare("DELETE FROM customers WHERE id=?")->execute([$customer_id]);
            $_SESSION['msg'] = ['type' => 'success', 'title' => 'تم الحذف', 'text' => 'تم حذف العميل وجميع سجلاته'];
            header("Location: customers.php");
            exit;
        }
    }

    // 4. Update Transaction
    if (isset($_POST['update_transaction'])) {
        if (!hasPermission('customers.pay')) {
            $_SESSION['msg'] = ['type' => 'error', 'title' => 'خطأ', 'text' => 'ليس لديك صلاحية لتعديل العمليات'];
        } else {
            try {
                $db->beginTransaction();
                $trans_id = $_POST['trans_id'];
                $new_amount = floatval($_POST['amount']);
                $new_note = $_POST['note'];

                $old_trans = $db->query("SELECT * FROM customer_transactions WHERE id=$trans_id")->fetch();
                if ($old_trans) {
                    $diff = $new_amount - $old_trans['amount'];
                    // Adjust balance based on type
                    if ($old_trans['type'] == 'payment') {
                        // payment reduces balance, so a diff increases it if positive, or reduces it if negative
                        $db->prepare("UPDATE customers SET current_balance = current_balance - ? WHERE id = ?")->execute([$diff, $customer_id]);
                    } else {
                        // invoice/opening increases balance
                        $db->prepare("UPDATE customers SET current_balance = current_balance + ? WHERE id = ?")->execute([$diff, $customer_id]);
                    }
                    $db->prepare("UPDATE customer_transactions SET amount=?, note=? WHERE id=?")->execute([$new_amount, $new_note, $trans_id]);
                    $db->commit();
                    $_SESSION['msg'] = ['type' => 'success', 'title' => 'تم التعديل', 'text' => 'تم تعديل العملية وتصحيح الرصيد'];
                }
            } catch (Exception $e) { $db->rollBack(); $_SESSION['msg'] = ['type' => 'error', 'title' => 'خطأ', 'text' => $e->getMessage()]; }
        }
    }

    // 5. Delete Transaction
    if (isset($_POST['delete_transaction'])) {
        if (!hasPermission('customers.pay')) {
            $_SESSION['msg'] = ['type' => 'error', 'title' => 'خطأ', 'text' => 'ليس لديك صلاحية لحذف العمليات'];
        } else {
            try {
                $db->beginTransaction();
                $trans_id = $_POST['trans_id'];
                $old_trans = $db->query("SELECT * FROM customer_transactions WHERE id=$trans_id")->fetch();
                if ($old_trans) {
                    if ($old_trans['type'] == 'payment') {
                        $db->prepare("UPDATE customers SET current_balance = current_balance + ? WHERE id = ?")->execute([$old_trans['amount'], $customer_id]);
                    } else {
                        $db->prepare("UPDATE customers SET current_balance = current_balance - ? WHERE id = ?")->execute([$old_trans['amount'], $customer_id]);
                    }
                    $db->prepare("DELETE FROM customer_transactions WHERE id=?")->execute([$trans_id]);
                    $db->commit();
                    $_SESSION['msg'] = ['type' => 'success', 'title' => 'تم الحذف', 'text' => 'تم حذف العملية وتصحيح الرصيد'];
                }
            } catch (Exception $e) { $db->rollBack(); $_SESSION['msg'] = ['type' => 'error', 'title' => 'خطأ', 'text' => $e->getMessage()]; }
        }
    }

    header("Location: customer_details.php?id=$customer_id");
    exit;
}

function getPageTitle() { return "كشف حساب عميل"; }
require_once 'header.php';

// Display Session Message
if (isset($_SESSION['msg'])) {
    $msg = $_SESSION['msg'];
    echo "<script>Swal.fire('{$msg['title']}', '{$msg['text']}', '{$msg['type']}');</script>";
    unset($_SESSION['msg']);
}

$currency_symbol = getSetting('currency', 'ريال');

$stmt = $db->prepare("SELECT * FROM customers WHERE id = ?");
$stmt->execute([$customer_id]);
$customer = $stmt->fetch();

if (!$customer) {
    echo "<div class='alert alert-warning'>العميل غير موجود</div>";
    require_once 'footer.php';
    exit;
}

$stmt = $db->prepare("SELECT * FROM customer_transactions WHERE customer_id = ? ORDER BY created_at DESC");
$stmt->execute([$customer_id]);
$transactions = $stmt->fetchAll();
?>

<div class="row g-4">
    <!-- Header/Profile Section -->
    <div class="col-12">
        <div class="card-glass border-top border-primary" style="border-top-width: 4px !important;">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="avatar-lg bg-primary bg-opacity-10 rounded-circle d-flex align-items-center justify-content-center text-primary" style="width: 70px; height: 70px; font-size: 2rem;">
                        <i class="fa-solid fa-user"></i>
                    </div>
                    <div>
                        <h2 class="fw-bold mb-1"><?= htmlspecialchars($customer['name']) ?></h2>
                        <div class="text-muted small"><i class="fa-solid fa-phone me-1"></i> <?= htmlspecialchars($customer['phone']) ?></div>
                        <?php if($customer['address']): ?><div class="text-muted small"><i class="fa-solid fa-location-dot me-1"></i> <?= htmlspecialchars($customer['address']) ?></div><?php endif; ?>
                    </div>
                </div>
                
                <div class="d-flex gap-4 align-items-center">
                    <div class="text-end">
                        <div class="text-muted small fw-bold">الرصيد المستحق الحالي</div>
                        <h2 dir="ltr" class="mb-0 fw-bold <?= $customer['current_balance'] > 0 ? 'text-danger' : 'text-success' ?>">
                            <?= number_format($customer['current_balance']) ?>
                            <span class="fs-6 fw-normal"><?= $currency_symbol ?></span>
                        </h2>
                    </div>
                    <div class="vr"></div>
                    <div class="d-flex flex-column gap-2">
                        <button class="btn btn-premium btn-primary-pre btn-sm" data-bs-toggle="modal" data-bs-target="#paymentModal">
                            <i class="fa-solid fa-hand-holding-dollar me-1"></i> استلام دفعة
                        </button>
                        <button class="btn btn-premium btn-gold btn-sm" data-bs-toggle="modal" data-bs-target="#adjustModal">
                            <i class="fa-solid fa-sliders me-1"></i> تسوية رصيد
                        </button>
                    </div>
                    <div class="d-flex flex-column gap-2">
                        <button class="btn btn-sm btn-outline-primary rounded-pill" data-bs-toggle="modal" data-bs-target="#editCustomerModal">
                            <i class="fa-solid fa-edit me-1"></i> تعديل البيانات
                        </button>
                        <form method="POST" onsubmit="return confirmDelete(this, 'هل أنت متأكد من حذف العميل تماماً؟');">
                            <button type="submit" name="delete_customer" class="btn btn-sm btn-outline-danger rounded-pill w-100">
                                <i class="fa-solid fa-trash me-1"></i> حذف العميل
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Navigation actions -->
    <div class="col-12">
        <a href="customers.php" class="btn btn-link text-muted p-0"><i class="fa-solid fa-arrow-right me-1"></i> العودة لقائمة العملاء</a>
    </div>

    <!-- Transactions Table -->
    <div class="col-12">
        <div class="card-glass shadow-sm">
            <h5 class="fw-bold mb-4"><i class="fa-solid fa-history me-2 text-primary"></i> سجل العمليات المالية والكشوفات</h5>
            
            <div class="table-responsive">
                <table class="premium-table">
                    <thead>
                        <tr>
                            <th>التاريخ</th>
                            <th>نوع العملية</th>
                            <th>المبلغ</th>
                            <th>ملاحظات / مرجع</th>
                            <th class="text-center">إجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($transactions as $trans): ?>
                            <tr>
                                <td dir="ltr" class="text-muted small">
                                    <i class="fa-regular fa-clock me-1"></i>
                                    <?= date('Y/m/d H:i', strtotime($trans['created_at'])) ?>
                                </td>
                                <td>
                                    <?php
                                    if ($trans['type'] == 'invoice') echo '<span class="badge-lux bg-danger text-white">فاتورة مبيعات (دين)</span>';
                                    elseif ($trans['type'] == 'payment') echo '<span class="badge-lux bg-success text-white">دفعة مالية (تحصيل)</span>';
                                    elseif ($trans['type'] == 'opening') echo '<span class="badge-lux bg-warning text-dark">تسوية / رصيد افتتاحي</span>';
                                    else echo '<span class="badge-lux bg-secondary text-white">'.$trans['type'].'</span>';
                                    ?>
                                </td>
                                <td class="fw-bold fs-5 <?= $trans['type'] == 'payment' ? 'text-success' : 'text-danger' ?>">
                                    <?= $trans['type'] == 'payment' ? '-' : '+' ?>
                                    <?= number_format($trans['amount']) ?>
                                    <small class="fs-6 fw-normal"><?= $currency_symbol ?></small>
                                </td>
                                <td>
                                    <span class="text-muted small"><?= htmlspecialchars($trans['note']) ?></span>
                                </td>
                                <td class="text-center">
                                    <div class="d-flex gap-2 justify-content-center">
                                        <?php if ($trans['reference_id']): ?>
                                            <a href="sales.php?invoice=<?= $trans['reference_id'] ?>" class="btn btn-sm btn-light border rounded-pill">
                                                <i class="fa-solid fa-link"></i> الفاتورة
                                            </a>
                                        <?php else: ?>
                                            <button class="btn btn-sm btn-outline-primary rounded-circle" style="width:30px; height:30px; padding:0;" onclick="editTrans(<?= $trans['id'] ?>, <?= $trans['amount'] ?>, '<?= addslashes($trans['note']) ?>')">
                                                <i class="fa-solid fa-pen" style="font-size:0.75rem;"></i>
                                            </button>
                                            <form method="POST" onsubmit="return confirmDelete(this, 'تأكيد حذف العملية؟ سيتم تعديل الرصيد تلقائياً.');" style="display:inline;">
                                                <input type="hidden" name="trans_id" value="<?= $trans['id'] ?>">
                                                <button type="submit" name="delete_transaction" class="btn btn-sm btn-outline-danger rounded-circle" style="width:30px; height:30px; padding:0;">
                                                    <i class="fa-solid fa-trash" style="font-size:0.75rem;"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if(empty($transactions)): ?>
                            <tr><td colspan="5" class="py-5 text-center text-muted">لا توجد عمليات مسجلة لهذا العميل حتى الآن.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Forms & Modals -->

<!-- Edit Customer Modal -->
<div class="modal fade" id="editCustomerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
            <div class="modal-header bg-primary text-white border-0">
                <h5 class="modal-title fw-bold">تعديل بيانات العميل</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">الاسم الحالي</label>
                        <input type="text" name="name" class="premium-input" value="<?= htmlspecialchars($customer['name']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">رقم الهاتف</label>
                        <input type="text" name="phone" class="premium-input" value="<?= htmlspecialchars($customer['phone']) ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">العنوان</label>
                        <input type="text" name="address" class="premium-input" value="<?= htmlspecialchars($customer['address']) ?>">
                    </div>
                    <div class="mb-0">
                        <label class="form-label small fw-bold">ملاحظات عامة</label>
                        <textarea name="notes" class="premium-input" rows="3"><?= htmlspecialchars($customer['notes']) ?></textarea>
                    </div>
                </div>
                <div class="modal-footer border-0 p-4 pt-0">
                    <button type="submit" name="edit_customer" class="btn btn-premium btn-primary-pre w-100">حفظ التعديلات</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Transaction Modal -->
<div class="modal fade" id="editTransModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
            <div class="modal-header bg-primary text-white border-0">
                <h5 class="modal-title fw-bold">تعديل العملية المالية</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="trans_id" id="edit_t_id">
                <div class="modal-body p-4">
                    <div class="mb-3 text-center">
                        <label class="form-label small fw-bold">المبلغ</label>
                        <input type="number" step="0.01" name="amount" id="edit_t_amount" class="premium-input text-center fs-3" required>
                    </div>
                    <div class="mb-0">
                        <label class="form-label small fw-bold">البيان / الملاحظة</label>
                        <input type="text" name="note" id="edit_t_note" class="premium-input">
                    </div>
                </div>
                <div class="modal-footer border-0 p-4 pt-0">
                    <button type="submit" name="update_transaction" class="btn btn-premium btn-primary-pre w-100">تحديث وحفظ</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Payment Modal -->
<div class="modal fade" id="paymentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
            <div class="modal-header bg-success text-white border-0 py-3" style="border-radius: 20px 20px 0 0;">
                <h5 class="modal-title fw-bold">استلام دفعة نقدية</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body p-4 text-center">
                    <div class="mb-4">
                        <label class="form-label fw-bold small">المبلغ المستلم *</label>
                        <input type="number" step="0.01" name="amount" class="premium-input text-center fs-3 py-3" placeholder="0.00" required autofocus>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-bold small">ملاحظات التحصيل</label>
                        <input type="text" name="note" class="premium-input" value="سداد دفعة نقدية من الحساب">
                    </div>
                </div>
                <div class="modal-footer border-0 p-4 pt-0">
                    <button type="submit" name="add_payment" class="btn btn-premium btn-primary-pre w-100 py-2">تأكيد استلام المبلغ</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Adjustment Modal -->
<div class="modal fade" id="adjustModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
            <div class="modal-header bg-warning text-dark border-0 py-3" style="border-radius: 20px 20px 0 0;">
                <h5 class="modal-title fw-bold">تسوية رصيد الحساب</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body p-4">
                    <div class="mb-4">
                        <label class="form-label fw-bold small">نوع التسوية</label>
                        <select name="adj_type" class="premium-input form-select">
                            <option value="add_debt">إضافة مديونية (رصيد سابق عليه)</option>
                            <option value="reduce_debt">خصم مديونية (رصيد له)</option>
                        </select>
                    </div>
                    <div class="mb-4">
                        <label class="form-label fw-bold small">المبلغ *</label>
                        <input type="number" step="0.01" name="amount" class="premium-input text-center fs-4" placeholder="0.00" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-bold small">السبب / الملاحظة</label>
                        <input type="text" name="note" class="premium-input" value="رصيد افتتاحي سابق">
                    </div>
                </div>
                <div class="modal-footer border-0 p-4 pt-0">
                    <button type="submit" name="adjust_balance" class="btn btn-premium btn-gold w-100 py-2">حفظ التسوية المالية</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function editTrans(id, amount, note) {
    document.getElementById('edit_t_id').value = id;
    document.getElementById('edit_t_amount').value = amount;
    document.getElementById('edit_t_note').value = note;
    new bootstrap.Modal(document.getElementById('editTransModal')).show();
}
</script>

<?php require_once 'footer.php'; ?>
