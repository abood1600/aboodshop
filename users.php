<?php include 'header.php'; ?>

<?php
// Ensure only logged in users can access (handled in header/auth, but good to be safe)
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Check Permission
checkPermission('users');

// Handle Form Submissions

// 1. Add New User
if (isset($_POST['add_user'])) {
    $username = trim($_POST['username']);
    $full_name = trim($_POST['full_name']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $role = 'user'; // Default role, can be expanded later
    // Permissions (JSON)
    $perms = isset($_POST['permissions']) ? json_encode($_POST['permissions']) : json_encode([]);

    if (isset($_POST['is_admin'])) {
        $role = 'admin';
        $perms = null; // Admin has all rights implicitly
    }

    // Validation
    if (empty($username) || empty($password)) {
        echo "<script>alert('يرجى ملء جميع الحقول المطلوبة');</script>";
    } elseif ($password !== $confirm_password) {
        echo "<script>alert('كلمات المرور غير متطابقة');</script>";
    } else {
        // Check if username exists
        $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->fetchColumn() > 0) {
            echo "<script>alert('اسم المستخدم هذا موجود بالفعل');</script>";
        } else {
            // Insert
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $db->prepare("INSERT INTO users (username, full_name, password_hash, role, permissions) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$username, $full_name, $hash, $role, $perms]);
            echo "<script>alert('تم إضافة المستخدم بنجاح'); window.location='users.php';</script>";
        }
    }
}

// 2. Delete User
if (isset($_POST['delete_user'])) {
    $id = $_POST['user_id'];

    // Prevent deleting self
    if ($id == $_SESSION['user_id']) {
        echo "<script>alert('لا يمكنك حذف حسابك الحالي!');</script>";
    } else {
        $db->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
        echo "<script>alert('تم حذف المستخدم بنجاح'); window.location='users.php';</script>";
    }
}

// 3. Change Password
if (isset($_POST['change_password'])) {
    $id = $_POST['user_id'];
    $new_pass = $_POST['new_password'];

    if (!empty($new_pass)) {
        $hash = password_hash($new_pass, PASSWORD_DEFAULT);
        $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([$hash, $id]);
        echo "<script>alert('تم تغيير كلمة المرور بنجاح'); window.location='users.php';</script>";
    }
}

// Fetch All Users
$users = $db->query("SELECT * FROM users ORDER BY id DESC")->fetchAll();
?>

<h1><i class="fa-solid fa-users-gear"></i> إدارة المستخدمين الصلاحيات</h1>

<div class="grid-2 mt-3">

    <!-- Add User Form -->
    <div class="table-container">
        <h3>إضافة مستخدم جديد</h3>
        <form method="POST" class="mt-3">
            <div class="form-group">
                <label>اسم المستخدم</label>
                <input type="text" name="username" class="form-control" required placeholder="example: ali">
            </div>
            <div class="form-group">
                <label>الاسم الكامل</label>
                <input type="text" name="full_name" class="form-control" placeholder="اسم الموظف">
            </div>
            <div class="row">
                <div class="col-6 form-group">
                    <label>كلمة المرور</label>
                    <input type="password" name="password" class="form-control" required>
                </div>
                <div class="col-6 form-group">
                    <label>تأكيد كلمة المرور</label>
                    <input type="password" name="confirm_password" class="form-control" required>
                </div>
            </div>

            <div class="form-group mt-3">
                <label><strong>نوع الحساب:</strong></label>
                <div>
                    <input type="checkbox" id="isAdmin" name="is_admin" value="1" onchange="togglePerms()">
                    <label for="isAdmin">مدير نظام (جميع الصلاحيات)</label>
                </div>
            </div>

            <div class="form-group mt-2" id="permsDiv">
                <label><strong>الصلاحيات المسموحة:</strong></label>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <h6 class="border-bottom pb-1">المبيعات</h6>
                        <div><input type="checkbox" name="permissions[]" value="sales.view"> عرض المبيعات</div>
                        <div><input type="checkbox" name="permissions[]" value="sales.add"> إنشاء فاتورة</div>
                        <div><input type="checkbox" name="permissions[]" value="sales.return"> إدارة المرتجعات</div>
                        <div><input type="checkbox" name="permissions[]" value="invoices.delete"> حذف الفواتير</div>
                    </div>

                    <div class="col-md-6 mb-3">
                        <h6 class="border-bottom pb-1">الإنتاج</h6>
                        <div><input type="checkbox" name="permissions[]" value="production.view"> عرض الإنتاج</div>
                        <div><input type="checkbox" name="permissions[]" value="production.add"> إضافة قصات</div>
                        <div><input type="checkbox" name="permissions[]" value="production.delete"> حذف/تعديل</div>
                    </div>

                    <div class="col-md-6 mb-3">
                        <h6 class="border-bottom pb-1">المخزون</h6>
                        <div><input type="checkbox" name="permissions[]" value="inventory.view"> عرض المخزون</div>
                        <div><input type="checkbox" name="permissions[]" value="inventory.move"> نقل المخزون</div>
                        <div><input type="checkbox" name="permissions[]" value="stocktaking.manage"> الجرد والتسوية</div>
                    </div>

                    <div class="col-md-6 mb-3">
                        <h6 class="border-bottom pb-1">المالية</h6>
                        <div><input type="checkbox" name="permissions[]" value="finance.view"> عرض المصاريف</div>
                        <div><input type="checkbox" name="permissions[]" value="expenses.add"> إضافة مصروف</div>
                        <div><input type="checkbox" name="permissions[]" value="expenses.delete"> حذف مصروف</div>
                    </div>

                    <div class="col-md-6 mb-3">
                        <h6 class="border-bottom pb-1">الموظفين</h6>
                        <div><input type="checkbox" name="permissions[]" value="staff.view"> عرض القائمة</div>
                        <div><input type="checkbox" name="permissions[]" value="staff.manage"> إدارة (إضافة/خصم)</div>
                    </div>

                    <div class="col-md-6 mb-3">
                        <h6 class="border-bottom pb-1">أخرى</h6>
                        <div><input type="checkbox" name="permissions[]" value="reports.view"> التقارير العامة</div>
                        <div><input type="checkbox" name="permissions[]" value="reports.export"> تصدير البيانات</div>
                    </div>
                </div>
            </div>

            <button type="submit" name="add_user" class="btn btn-success w-100 mt-3">إضافة المستخدم</button>
        </form>
    </div>

    <!-- Users List -->
    <div class="table-container">
        <h3>قائمة المستخدمين</h3>
        <div style="overflow-x:auto;">
            <table class="mt-3">
                <thead>
                    <tr>
                        <th>الاسم</th>
                        <th>الدور</th>
                        <th>الصلاحيات</th>
                        <th>إجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td>
                                <strong><?= htmlspecialchars($u['username']) ?></strong>
                                <?php if ($u['id'] == $_SESSION['user_id'])
                                    echo '<span class="badge badge-success">أنت</span>'; ?>
                                <br><small><?= htmlspecialchars($u['full_name']) ?></small>
                            </td>
                            <td>
                                <?php if ($u['role'] == 'admin'): ?>
                                    <span class="badge badge-primary">مسؤول (Admin)</span>
                                <?php else: ?>
                                    <span class="badge badge-secondary">مستخدم</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php
                                if ($u['role'] == 'admin') {
                                    echo "الكل";
                                } else {
                                    $p = json_decode($u['permissions'], true);
                                    echo !empty($p) ? implode(", ", $p) : "لا يوجد";
                                }
                                ?>
                            </td>
                            <td>
                                <div class="d-flex gap-2">
                                    <!-- Change Password Button (Toggle Manual Modal or Simple Prompt for now, let's use a simple details/summary or existing form pattern) -->
                                    <!-- Easier: Just a delete button for now, maybe edit logic later if complex. User asked for modification. -->

                                    <button type="button" class="btn btn-primary btn-sm"
                                        onclick="promptPassword(<?= $u['id'] ?>, '<?= htmlspecialchars($u['username']) ?>')">
                                        <i class="fa-solid fa-key"></i>
                                    </button>

                                    <form method="POST" onsubmit="return confirmDelete(this, 'هل أنت متأكد من حذف هذا المستخدم؟');" style="display:inline;">
                                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                        <button type="submit" name="delete_user" class="btn btn-danger btn-sm"
                                            <?= $u['id'] == $_SESSION['user_id'] ? 'disabled' : '' ?>>
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Simple Hidden Form for Password Change -->
<form id="passwordForm" method="POST" style="display:none;">
    <input type="hidden" name="change_password" value="1">
    <input type="hidden" name="user_id" id="pass_user_id">
    <input type="hidden" name="new_password" id="pass_new_val">
</form>

<script>
    function promptPassword(id, name) {
        Swal.fire({
            title: 'تغيير كلمة المرور',
            text: 'أدخل كلمة المرور الجديدة للمستخدم: ' + name,
            input: 'password',
            inputAttributes: {
                autocapitalize: 'off',
                autocorrect: 'off'
            },
            showCancelButton: true,
            confirmButtonText: 'تغيير',
            cancelButtonText: 'إلغاء',
            showLoaderOnConfirm: true,
            preConfirm: (newPass) => {
                if (!newPass) {
                    Swal.showValidationMessage('يرجى إدخال كلمة المرور');
                }
                return newPass;
            },
            allowOutsideClick: () => !Swal.isLoading()
        }).then((result) => {
            if (result.isConfirmed) {
                document.getElementById('pass_user_id').value = id;
                document.getElementById('pass_new_val').value = result.value;
                document.getElementById('passwordForm').submit();
            }
        });
    }
</script>

<?php include 'footer.php'; ?>