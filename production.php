<?php
require_once 'db.php';
require_once 'auth.php';
checkPermission('production.view');

$currency_symbol = getSetting('currency', 'ريال');

// Handle Form Submissions (PRG Pattern)
// 1. Add Tailor
if (isset($_POST['add_tailor'])) {
    if (!hasPermission('staff.manage')) {
        $_SESSION['msg'] = ['title' => 'خطأ', 'text' => 'ليس لديك صلاحية لإدارة الخياطين', 'icon' => 'error'];
    } else {
        $name = $_POST['tailor_name'];
        $phone = $_POST['tailor_phone'];
        $daily = $_POST['daily_deduction'] ?: 2000;
        $stmt = $db->prepare("INSERT INTO tailors (name, phone, daily_deduction) VALUES (?, ?, ?)");
        $stmt->execute([$name, $phone ?: null, (int)$daily]);
        $_SESSION['msg'] = ['title' => 'تم بنجاح', 'text' => 'تم إضافة الخياط بنجاح', 'icon' => 'success'];
    }
    header("Location: production.php");
    exit;
}

// 2. Add Model
if (isset($_POST['add_model'])) {
    if (!hasPermission('production.add')) {
        $_SESSION['msg'] = ['title' => 'خطأ', 'text' => 'ليس لديك صلاحية لإضافة موديلات', 'icon' => 'error'];
    } else {
        $name = $_POST['model_name'];
        $desc = $_POST['model_desc'];
        $image_path = null;

        if (isset($_FILES['model_image']) && $_FILES['model_image']['error'] == 0) {
            $upload_dir = 'uploads/models/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
            $ext = pathinfo($_FILES['model_image']['name'], PATHINFO_EXTENSION);
            $filename = uniqid('model_') . '.' . $ext;
            $target = $upload_dir . $filename;
            if (move_uploaded_file($_FILES['model_image']['tmp_name'], $target)) {
                $image_path = $target;
            }
        }

        $stmt = $db->prepare("INSERT INTO models (name, description, image_path) VALUES (?, ?, ?)");
        $stmt->execute([$name, $desc, $image_path]);
        $_SESSION['msg'] = ['title' => 'تم بنجاح', 'text' => 'تم إضافة الموديل بنجاح', 'icon' => 'success'];
    }
    header("Location: production.php");
    exit;
}

// 3. Register Production (Cuts)
if (isset($_POST['register_production'])) {
    if (!hasPermission('production.add')) {
        $_SESSION['msg'] = ['title' => 'خطأ', 'text' => 'ليس لديك صلاحية لتسجيل قصات جديدة', 'icon' => 'error'];
    } else {
        $model_id = (int) $_POST['model_id'];
        $tailor_id = (int) $_POST['tailor_id'];
        $cuts_count = (int) $_POST['quantity']; 
        $dresses_per_cut = (int) $_POST['dresses_per_cut']; 
        $cost_per_cut = (float) $_POST['cost_per_cut']; 

        $total_items = $cuts_count * $dresses_per_cut;
        $total_wage = $total_items * $cost_per_cut;

        try {
            $db->beginTransaction();
            $stmt = $db->prepare("INSERT INTO items (serial_number, model_id, tailor_id, location, production_cost, batch_id, cuts_count) VALUES (?, ?, ?, 'factory', ?, ?, ?)");
            $model_name = $db->query("SELECT name FROM models WHERE id=$model_id")->fetchColumn();
            $batch_id = time(); 

            for ($i = 0; $i < $total_items; $i++) {
                $prefix = mb_strtoupper(mb_substr($model_name, 0, 3, "UTF-8"), "UTF-8");
                $serial = $prefix . '-' . rand(1000, 9999) . '-' . $batch_id . '-' . $i;
                $stmt->execute([$serial, $model_id, $tailor_id, $cost_per_cut, $batch_id, $cuts_count]);
            }
            $db->commit();
            $_SESSION['msg'] = ['title' => 'تم بنجاح', 'text' => "تم تسجيل $cuts_count قصات ($total_items فستان) للموديل $model_name.", 'icon' => 'success'];
        } catch (Exception $e) {
            $db->rollBack();
            $_SESSION['msg'] = ['title' => 'خطأ', 'text' => 'حدث خطأ أثناء التسجيل: ' . $e->getMessage(), 'icon' => 'error'];
        }
    }
    header("Location: production.php");
    exit;
}

// Fetch Data for Dropdowns
$tailors = $db->query("SELECT * FROM tailors")->fetchAll();
$models = $db->query("SELECT * FROM models ORDER BY id DESC")->fetchAll();

// Fetch Recent Production
$production_log = $db->query("
    SELECT i.model_id, i.tailor_id, m.name as model_name, t.name as tailor_name, COUNT(i.id) as qty, MIN(i.production_date) as production_date
    FROM items i
    JOIN models m ON i.model_id = m.id
    JOIN tailors t ON i.tailor_id = t.id
    WHERE i.location = 'factory'
    GROUP BY i.model_id, i.tailor_id, m.name, t.name, i.production_date::date
    ORDER BY production_date DESC
")->fetchAll();

// Handle Updates
if (isset($_POST['update_model'])) {
    if (!hasPermission('production.delete')) {
        $_SESSION['msg'] = ['title' => 'خطأ', 'text' => 'ليس لديك صلاحية لتعديل الموديلات', 'icon' => 'error'];
    } else {
        $id = $_POST['edit_model_id'];
        $name = $_POST['model_name'];
        $desc = $_POST['model_desc'];
        $image_sql = "";
        $params = [$name, $desc];
        if (isset($_FILES['model_image']) && $_FILES['model_image']['error'] == 0) {
            $upload_dir = 'uploads/models/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
            $ext = pathinfo($_FILES['model_image']['name'], PATHINFO_EXTENSION);
            $filename = uniqid('model_') . '.' . $ext;
            $target = $upload_dir . $filename;
            if (move_uploaded_file($_FILES['model_image']['tmp_name'], $target)) {
                $image_sql = ", image_path=?";
                $params[] = $target;
            }
        }
        $params[] = $id;
        $db->prepare("UPDATE models SET name=?, description=? $image_sql WHERE id=?")->execute($params);
        $_SESSION['msg'] = ['title' => 'تم بنجاح', 'text' => 'تم تحديث الموديل بنجاح', 'icon' => 'success'];
    }
    header("Location: production.php");
    exit;
}

if (isset($_POST['update_tailor'])) {
    if (!hasPermission('staff.manage')) {
        $_SESSION['msg'] = ['title' => 'خطأ', 'text' => 'ليس لديك صلاحية لتعديل الخياطين', 'icon' => 'error'];
    } else {
        $id = $_POST['edit_tailor_id'];
        $name = $_POST['tailor_name'];
        $phone = $_POST['tailor_phone'];
        $daily = $_POST['daily_deduction'];
        $db->prepare("UPDATE tailors SET name=?, phone=?, daily_deduction=? WHERE id=?")->execute([$name, $phone ?: null, (int)$daily, $id]);
        $_SESSION['msg'] = ['title' => 'تم بنجاح', 'text' => 'تم تحديث بيانات الخياط بنجاح', 'icon' => 'success'];
    }
    header("Location: production.php");
    exit;
}

// Fetch for Editing
$edit_model_data = null;
if (isset($_GET['edit_model'])) {
    $id = $_GET['edit_model'];
    $edit_model_data = $db->query("SELECT * FROM models WHERE id=$id")->fetch();
}

$edit_tailor_data = null;
if (isset($_GET['edit_tailor'])) {
    $id = $_GET['edit_tailor'];
    $edit_tailor_data = $db->query("SELECT * FROM tailors WHERE id=$id")->fetch();
}

// Handle Operations (PRG Pattern)
if (isset($_POST['delete_model'])) {
    if (!hasPermission('production.delete')) {
        $_SESSION['msg'] = ['title' => 'خطأ', 'text' => 'ليس لديك صلاحية لحذف الموديلات', 'icon' => 'error'];
    } else {
        $id = $_POST['model_id_del'];
        $cnt = $db->query("SELECT COUNT(*) FROM items WHERE model_id=$id")->fetchColumn();
        if ($cnt > 0) {
            $_SESSION['msg'] = ['title' => 'تنبيه', 'text' => 'لا يمكن حذف الموديل لارتباطه بإنتاج سابق.', 'icon' => 'warning'];
        } else {
            $db->prepare("DELETE FROM models WHERE id=?")->execute([$id]);
            $_SESSION['msg'] = ['title' => 'تم بنجاح', 'text' => 'تم حذف الموديل بنجاح', 'icon' => 'success'];
        }
    }
    header("Location: production.php");
    exit;
}

if (isset($_POST['delete_tailor'])) {
    if (!hasPermission('staff.manage')) {
        $_SESSION['msg'] = ['title' => 'خطأ', 'text' => 'ليس لديك صلاحية لحذف الخياطين', 'icon' => 'error'];
    } else {
        $id = $_POST['tailor_id_del'];
        $cnt = $db->query("SELECT COUNT(*) FROM items WHERE tailor_id=$id")->fetchColumn();
        if ($cnt > 0) {
            $_SESSION['msg'] = ['title' => 'تنبيه', 'text' => 'لا يمكن حذف الخياط لارتباطه بإنتاج سابق.', 'icon' => 'warning'];
        } else {
            $db->prepare("DELETE FROM tailors WHERE id=?")->execute([$id]);
            $_SESSION['msg'] = ['title' => 'تم بنجاح', 'text' => 'تم حذف الخياط بنجاح', 'icon' => 'success'];
        }
    }
    header("Location: production.php");
    exit;
}

if (isset($_POST['delete_production'])) {
    if (!hasPermission('production.delete')) {
        $_SESSION['msg'] = ['title' => 'خطأ', 'text' => 'ليس لديك صلاحية لحذف الإنتاج', 'icon' => 'error'];
    } else {
        $mid = (int) $_POST['p_model'];
        $tid = (int) $_POST['p_tailor'];
        $pdate = $_POST['p_date']; 
        $sold_cnt = $db->prepare("SELECT COUNT(*) FROM items WHERE model_id=? AND tailor_id=? AND date(production_date)=? AND location != 'factory'");
        $sold_cnt->execute([$mid, $tid, $pdate]);
        if ($sold_cnt->fetchColumn() > 0) {
            $_SESSION['msg'] = ['title' => 'تنبيه', 'text' => 'لا يمكن حذف هذا الإنتاج لأن بعض القطع قد بيعت أو نقلت.', 'icon' => 'warning'];
        } else {
            $db->prepare("DELETE FROM items WHERE model_id=? AND tailor_id=? AND date(production_date)=? AND location='factory'")->execute([$mid, $tid, $pdate]);
            $_SESSION['msg'] = ['title' => 'تم بنجاح', 'text' => 'تم حذف سجل الإنتاج بنجاح', 'icon' => 'success'];
        }
    }
    header("Location: production.php");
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

<div class="row g-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-1">
            <h2 class="fw-bold mb-0 text-primary"><i class="fa-solid fa-industry me-2"></i> إدارة الإنتاج والمعمل</h2>
        </div>
        <p class="text-muted">نظام إدارة الموديلات والقسم الفني (الخياطة والقص).</p>
    </div>
</div>

<div class="grid-2 mt-3">

    <!-- Register New Cuts Form -->
    <div class="card-glass h-100">
        <h3 class="fw-bold fs-4 mb-4 text-primary"><i class="fa-solid fa-scissors me-2"></i> تسجيل قصات جديدة</h3>
        <form method="POST">
            <div class="form-group mb-3">
                <label class="form-label text-muted small">الموديل</label>
                <select name="model_id" class="premium-input form-select" required>
                    <option value="">اختر الموديل...</option>
                    <?php foreach ($models as $m): ?>
                        <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-3">
                <label class="form-label text-muted small">الخياط المسؤول</label>
                <select name="tailor_id" class="premium-input form-select" required>
                    <option value="">اختر الخياط...</option>
                    <?php foreach ($tailors as $t): ?>
                        <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="row g-3">
                <div class="col-6 form-group">
                    <label class="form-label text-muted small">عدد القصات</label>
                    <input type="text" name="quantity" class="premium-input" value="1" required inputmode="numeric"
                        oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                </div>
                <div class="col-6 form-group">
                    <label class="form-label text-muted small">فساتين/قصة</label>
                    <input type="text" name="dresses_per_cut" class="premium-input" value="1" required
                        inputmode="numeric" oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                </div>
            </div>

            <div class="form-group mb-4 mt-3">
                <label class="form-label text-muted small">أجر الخياط للفستان (<?= $currency_symbol ?>)</label>
                <input type="text" name="cost_per_cut" class="premium-input" required inputmode="decimal"
                    oninput="this.value = this.value.replace(/[^0-9.]/g, '')"
                    placeholder="التكلفة...">
            </div>

            <button type="submit" name="register_production" class="btn btn-premium btn-primary-pre w-100 py-3 shadow"><i class="fa-solid fa-save me-2"></i> تسجيل وحفظ</button>
        </form>
    </div>

    <!-- Right Column: Add Data Forms -->
    <div>
        <!-- Add/Edit Model -->
        <div class="card-glass mb-4">
            <?php if ($edit_model_data): ?>
                <h3 class="fw-bold fs-5 mb-3"><i class="fa-solid fa-pen-to-square text-warning me-2"></i> تعديل موديل</h3>
            <?php else: ?>
                <h3 class="fw-bold fs-5 mb-3"><i class="fa-solid fa-shirt text-secondary me-2"></i> إضافة موديل جديد</h3>
            <?php endif; ?>

            <form method="POST" class="mt-3" enctype="multipart/form-data">
                <?php if ($edit_model_data): ?>
                    <input type="hidden" name="edit_model_id" value="<?= $edit_model_data['id'] ?>">
                <?php endif; ?>

                <div class="form-group mb-3">
                    <input type="text" name="model_name" class="premium-input"
                        placeholder="اسم الموديل"
                        value="<?= $edit_model_data ? htmlspecialchars($edit_model_data['name']) : '' ?>" required>
                </div>
                <div class="form-group mb-3">
                    <input type="text" name="model_desc" class="premium-input" placeholder="وصف (اختياري)"
                        value="<?= $edit_model_data ? htmlspecialchars($edit_model_data['description']) : '' ?>">
                </div>

                <div class="form-group mb-3">
                    <label class="form-label text-muted small">صورة</label>
                    <div class="d-flex align-items-center gap-2">
                        <?php if ($edit_model_data && $edit_model_data['image_path']): ?>
                                <img src="<?= $edit_model_data['image_path'] ?>" class="rounded-3 shadow-sm" style="width: 45px; height: 45px; object-fit: cover;">
                        <?php endif; ?>
                        <input type="file" name="model_image" class="form-control form-control-sm" accept="image/*">
                    </div>
                </div>

                <?php if ($edit_model_data): ?>
                    <div class="d-grid gap-2">
                        <button type="submit" name="update_model" class="btn btn-premium btn-gold btn-sm">حفظ</button>
                        <a href="production.php" class="btn btn-outline-secondary btn-sm">إلغاء</a>
                    </div>
                <?php else: ?>
                    <button type="submit" name="add_model" class="btn btn-premium btn-gold btn-sm w-100">إضافة</button>
                <?php endif; ?>
            </form>

            <!-- List Models -->
            <ul class="list-group list-group-flush mt-3 border-top pt-2" style="max-height: 200px; overflow-y:auto;">
                <?php foreach ($models as $m): ?>
                    <li class="list-group-item d-flex justify-content-between p-2 align-items-center">
                        <div class="d-flex align-items-center gap-2">
                            <?php if ($m['image_path']): ?>
                                <img src="<?= $m['image_path'] ?>" style="width: 32px; height: 32px; object-fit: cover; border-radius: 50%;">
                            <?php else: ?>
                                <span class="bg-light rounded-circle d-flex align-items-center justify-content-center text-muted" style="width:32px; height:32px;"><i class="fa-solid fa-shirt"></i></span>
                            <?php endif; ?>
                            <span class="small fw-bold"><?= htmlspecialchars($m['name']) ?></span>
                        </div>
                        <div class="d-flex gap-2">
                            <a href="production.php?edit_model=<?= $m['id'] ?>" class="text-primary"><i class="fa-solid fa-pen small"></i></a>
                            <form method="POST" onsubmit="return confirmDelete(this, 'حذف هذا الموديل؟');">
                                <input type="hidden" name="model_id_del" value="<?= $m['id'] ?>">
                                <button type="submit" name="delete_model" class="text-danger btn btn-link p-0 small"><i class="fa-solid fa-trash"></i></button>
                            </form>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>

        <!-- Add/Edit Tailor -->
        <div class="card-glass">
            <?php if ($edit_tailor_data): ?>
                <h3 class="fw-bold fs-5 mb-3"><i class="fa-solid fa-user-pen text-info me-2"></i> تعديل خياط</h3>
            <?php else: ?>
                <h3 class="fw-bold fs-5 mb-3"><i class="fa-solid fa-user-plus text-info me-2"></i> خياط جديد</h3>
            <?php endif; ?>

            <form method="POST" class="mt-3">
                <?php if ($edit_tailor_data): ?>
                    <input type="hidden" name="edit_tailor_id" value="<?= $edit_tailor_data['id'] ?>">
                <?php endif; ?>

                <div class="form-group mb-2">
                    <input type="text" name="tailor_name" class="premium-input" placeholder="الاسم"
                        value="<?= $edit_tailor_data ? htmlspecialchars($edit_tailor_data['name']) : '' ?>" required>
                </div>
                <div class="form-group mb-2">
                    <input type="text" name="tailor_phone" class="premium-input" placeholder="الهاتف"
                        value="<?= $edit_tailor_data ? htmlspecialchars($edit_tailor_data['phone']) : '' ?>">
                </div>
                <div class="form-group mb-3">
                     <input type="text" name="daily_deduction" class="premium-input" placeholder="الخصم اليومي" inputmode="numeric" oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                            value="<?= $edit_tailor_data ? $edit_tailor_data['daily_deduction'] : '2000' ?>">
                </div>

                <?php if ($edit_tailor_data): ?>
                    <div class="d-grid gap-2">
                        <button type="submit" name="update_tailor" class="btn btn-premium btn-primary-pre btn-sm">حفظ</button>
                        <a href="production.php" class="btn btn-outline-secondary btn-sm">إلغاء</a>
                    </div>
                <?php else: ?>
                    <button type="submit" name="add_tailor" class="btn btn-premium btn-primary-pre btn-sm w-100">حفظ</button>
                <?php endif; ?>
            </form>

            <!-- List Tailors -->
            <ul class="list-group list-group-flush mt-3 border-top pt-2" style="max-height: 150px; overflow-y:auto;">
                <?php foreach ($tailors as $t): ?>
                    <li class="list-group-item d-flex justify-content-between p-2 align-items-center">
                        <span class="small fw-bold"><?= htmlspecialchars($t['name']) ?></span>
                        <div class="d-flex gap-2">
                            <a href="production.php?edit_tailor=<?= $t['id'] ?>" class="text-primary"><i class="fa-solid fa-pen small"></i></a>
                            <form method="POST" onsubmit="return confirmDelete(this, 'حذف هذا الخياط؟');">
                                <input type="hidden" name="tailor_id_del" value="<?= $t['id'] ?>">
                                <button type="submit" name="delete_tailor" class="text-danger btn btn-link p-0 small"><i class="fa-solid fa-trash"></i></button>
                            </form>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>

<!-- Production Log Table -->
<div class="card-glass mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="fw-bold fs-4 mb-0 text-primary"><i class="fa-solid fa-clipboard-list me-2"></i> سجل العمليات الجارية (في المعمل)</h3>
        <input type="text" id="prodSearch" class="premium-input form-control-sm w-25" placeholder="بحث..." onkeyup="filterProdTable()">
    </div>
    <div class="table-responsive">
        <table class="premium-table">
            <thead>
                <tr>
                    <th>التاريخ</th>
                    <th>الموديل</th>
                    <th>الخياط</th>
                    <th>عدد الفساتين</th>
                    <th>الحالة</th>
                    <th>حذف</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($production_log as $log): ?>
                    <tr>
                        <td><?= date('Y-m-d', strtotime($log['production_date'])) ?></td>
                        <td><?= htmlspecialchars($log['model_name']) ?></td>
                        <td><?= htmlspecialchars($log['tailor_name']) ?></td>
                        <td><strong><?= $log['qty'] ?> فستان</strong></td>
                        <td><span class="badge-lux bg-warning text-dark">في المعمل</span></td>
                        <td>
                            <form method="POST"
                                onsubmit="return confirmDelete(this, 'هل أنت متأكد من حذف سجل الإنتاج هذا؟ سيتم حذف جميع الفساتين التابعة له من المخزون.');">
                                <input type="hidden" name="p_model" value="<?= $log['model_id'] ?>">
                                <input type="hidden" name="p_tailor" value="<?= $log['tailor_id'] ?>">
                                <input type="hidden" name="p_date"
                                    value="<?= date('Y-m-d', strtotime($log['production_date'])) ?>">
                                <button type="submit" name="delete_production" class="btn btn-outline-danger btn-sm rounded-circle"
                                    style="width:30px;height:30px;line-height:1;"><i class="fa-solid fa-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'footer.php'; ?>

<script>
function filterProdTable() {
    const input = document.getElementById("prodSearch");
    const filter = input.value.toUpperCase();
    const table = document.querySelector(".table-container table");
    const tr = table.getElementsByTagName("tr");

    for (let i = 1; i < tr.length; i++) {
        if (tr[i].parentNode.nodeName === 'TBODY') {
            const tds = tr[i].getElementsByTagName("td");
            let visible = false;
            for (let j = 0; j < tds.length; j++) {
                if (tds[j].textContent.toUpperCase().indexOf(filter) > -1) {
                    visible = true;
                    break;
                }
            }
            tr[i].style.display = visible ? "" : "none";
        }
    }
}
</script>