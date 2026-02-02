<?php include 'header.php'; ?>
<?php checkPermission('admin'); ?>

<?php
$msg = "";
$msg_type = "";

// 0. Update Currency
if (isset($_POST['update_currency'])) {
    $currency = $_POST['currency'];
    $stmt = $db->prepare("UPDATE settings SET value_text = ? WHERE key_name = 'currency'");
    $stmt->execute([$currency]);
    $msg = "تم تحديث العملة بنجاح";
    $msg_type = "success";
}

// 1. Change Password - التصحيح هنا
if (isset($_POST['change_password'])) {
    $new_pass = $_POST['new_password'];
    $confirm_pass = $_POST['confirm_password'];

    if ($new_pass === $confirm_pass) {
        $hash = password_hash($new_pass, PASSWORD_DEFAULT);
        
        // التصحيح: تحديث كلمة مرور المستخدم الحالي في جدول users
        $current_user_id = $_SESSION['user_id'] ?? 0;
        
        if ($current_user_id > 0) {
            // تحديث كلمة مرور المستخدم الحالي
            $stmt = $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
            $stmt->execute([$hash, $current_user_id]);
            
            $msg = "تم تغيير كلمة المرور بنجاح";
            $msg_type = "success";
            
            // يمكنك أيضًا تحديث كلمة مرور المدير الافتراضي في الإعدادات إن أردت
            $stmt2 = $db->prepare("UPDATE settings SET value_text = ? WHERE key_name = 'admin_password'");
            $stmt2->execute([$hash]);
        } else {
            $msg = "لم يتم العثور على المستخدم الحالي";
            $msg_type = "danger";
        }
    } else {
        $msg = "كلمتا المرور غير متطابقتين";
        $msg_type = "danger";
    }
}

// 2. Factory Reset (Transactions Only)
if (isset($_POST['reset_transactions'])) {
    // Delete data from transactional tables
    $db->exec("DELETE FROM sales");
    $db->exec("DELETE FROM items");
    $db->exec("DELETE FROM invoices");
    $db->exec("DELETE FROM movements");
    $db->exec("DELETE FROM expenses");
    $db->exec("DELETE FROM tailor_payments");
    // Vacuum to free space
    $db->exec("VACUUM");

    $msg = "تم حذف جميع البيانات المالية والإنتاجية بنجاح (مع الاحتفاظ بالموديلات والموظفين).";
    $msg_type = "warning";
}

// 3. Full Factory Reset
if (isset($_POST['reset_full'])) {
    // TRUNCATE all tables to clear data and reset sequences
    // Using CASCADE to handle foreign keys automatically
    $tables = [
        'sales', 'items', 'invoices', 'movements', 
        'expenses', 'tailor_payments', 'staff_payments',
        'models', 'tailors', 'staff', 'users'
    ];
    
    // Construct valid TRUNCATE command
    $tableList = implode(', ', $tables);
    $db->exec("TRUNCATE TABLE $tableList RESTART IDENTITY CASCADE");

    // Re-seed Default Admin User
    $defaultPassword = password_hash('admin', PASSWORD_DEFAULT);
    $stmt = $db->prepare("INSERT INTO users (username, password_hash, full_name, role) VALUES (?, ?, ?, ?)");
    $stmt->execute(['admin', $defaultPassword, 'مدير النظام', 'admin']);

    $msg = "تمت إعادة ضبط المصنع بالكامل. تم حذف جميع البيانات وإعادة تعيين الحساب الإداري (admin).";
    $msg_type = "danger";
}
?>

<h1><i class="fa-solid fa-gears"></i> الإعدادات</h1>

<?php if ($msg): ?>
    <div class="alert alert-<?= $msg_type ?> p-3 mb-4 rounded text-white"
        style="background-color: var(--<?= $msg_type ?>);">
        <?= $msg ?>
    </div>
<?php endif; ?>

<div class="grid-2">
    <!-- Security Settings -->
    <div class="table-container">
        <h3><i class="fa-solid fa-lock"></i> تغيير كلمة المرور</h3>
        <form method="POST" class="mt-3">
            <div class="form-group mb-2">
                <label>كلمة المرور الجديدة</label>
                <input type="password" name="new_password" class="form-control" required>
            </div>
            <div class="form-group mb-2">
                <label>تأكيد كلمة المرور</label>
                <input type="password" name="confirm_password" class="form-control" required>
            </div>
            <button type="submit" name="change_password" class="btn btn-primary w-100">حفظ التغييرات</button>
        </form>
    </div>

    <!-- Global Settings -->
    <div class="table-container">
        <h3><i class="fa-solid fa-earth-americas"></i> إعدادات عامة</h3>
        <form method="POST" class="mt-3">
            <div class="form-group mb-3">
                <label class="form-label">العملة الافتراضية</label>
                <select name="currency" class="premium-input form-select" required>
                    <?php
                    $current_curr = getSetting('currency', 'ريال');
                    $currencies = ['ريال', 'د.إ', 'ريال يمني'];
                    foreach ($currencies as $c) {
                        $sel = ($current_curr == $c) ? 'selected' : '';
                        echo "<option value='$c' $sel>$c</option>";
                    }
                    ?>
                </select>
                <small class="text-muted">سيتم استخدام هذه العملة في جميع أنحاء النظام.</small>
            </div>
            <button type="submit" name="update_currency" class="btn btn-premium btn-primary-pre w-100">حفظ العملة</button>
        </form>
    </div>

    <!-- Danger Zone -->
    <div class="table-container" style="border: 2px solid #e74c3c;">
        <h3 class="text-danger"><i class="fa-solid fa-triangle-exclamation"></i> منطقة الخطر (تصفير النظام)</h3>

        <div class="alert alert-warning mt-3">
            <strong>خيار 1: تصفير العمليات فقط</strong><br>
            يحذف المبيعات، الإنتاج، الفواتير، والحسابات.<br>
            <small>يحتفظ بأسماء الموديلات وأسماء الخياطين.</small>
            <form method="POST" onsubmit="return confirm('هل أنت متأكد؟ سيتم حذف جميع المبيعات والبيانات المالية!')">
                <button type="submit" name="reset_transactions" class="btn btn-warning w-100 mt-2">تصفير العمليات (مع
                    الابقاء على الموديلات)</button>
            </form>
        </div>

        <div class="alert alert-danger mt-3">
            <strong>خيار 2: ضبط المصنع الكامل</strong><br>
            يحذف كل شيء في النظام نهائياً.<br>
            <form method="POST"
                onsubmit="return confirm('تحذير نهائي! سيتم مسح قاعدة البيانات بالكامل ولا يمكن التراجع. هل أنت متأكد؟')">
                <button type="submit" name="reset_full" class="btn btn-danger w-100 mt-2">حذف كل شيء (ضبط مصنع)</button>
            </form>
        </div>
    </div>

    <!-- Backup & Restore -->
    <div class="table-container header-span">
        <h3><i class="fa-solid fa-database"></i> النسخ الاحتياطي والاستعادة</h3>
        
        <div class="d-flex gap-2 mt-3">
            <a href="backup.php?action=create" class="btn btn-success w-100"><i class="fa-solid fa-download"></i> إنشاء نسخة احتياطية جديدة</a>
        </div>

        <h4 class="mt-4">النسخ الاحتياطية المتوفرة</h4>
        <table class="mt-2">
            <thead>
                <tr>
                    <th>اسم الملف</th>
                    <th>التاريخ</th>
                    <th>الحجم</th>
                    <th>إجراءات</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $backupFiles = glob(__DIR__ . '/backups/*.sql');
                rsort($backupFiles); // Newest first
                foreach ($backupFiles as $file):
                    $filename = basename($file);
                    $size = round(filesize($file) / 1024, 2) . ' KB';
                    $date = date('Y-m-d H:i', filemtime($file));
                ?>
                <tr>
                    <td dir="ltr"><?= $filename ?></td>
                    <td><?= $date ?></td>
                    <td><?= $size ?></td>
                    <td>
                        <a href="backup.php?action=download&file=<?= $filename ?>" class="btn btn-primary btn-sm"><i class="fa-solid fa-cloud-arrow-down"></i> تحميل</a>
                        <a href="backup.php?action=restore&file=<?= $filename ?>" onclick="return confirm('تحذير: سيتم استبدال قاعدة البيانات الحالية بهذه النسخة. هل أنت متأكد؟')" class="btn btn-warning btn-sm"><i class="fa-solid fa-rotate-left"></i> استعادة</a>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($backupFiles)) echo "<tr><td colspan='4'>لا توجد نسخ احتياطية</td></tr>"; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'footer.php'; ?>