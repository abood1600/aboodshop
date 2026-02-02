<?php
include 'header.php';

// Check Admin Permission
if (!hasPermission('admin')) {
    echo "<div class='container mt-5'><div class='alert alert-danger'>يجب أن تكون مديراً للوصول لهذه الصفحة</div></div>";
    include 'footer.php';
    exit;
}
?>

<div class="container mt-5">
    <div class="card shadow">
        <div class="card-header bg-primary text-white">
            <h3 class="mb-0"><i class="fa-solid fa-database"></i> تحديث قاعدة البيانات (مزامنة الهيكلية)</h3>
        </div>
        <div class="card-body">
            <p class="text-muted">يقوم هذا السكربت بالتأكد من وجود جميع الجداول والحقول المطلوبة في قاعدة البيانات وإضافتها إن لم تكن موجودة.</p>
            <hr>
            <ul class="list-group" id="log-list">
                <?php
                function logMsg($msg, $type = 'info') {
                    $color = 'text-dark';
                    $icon = 'fa-info-circle';
                    
                    if ($type == 'success') { $color = 'text-success'; $icon = 'fa-check-circle'; }
                    if ($type == 'warning') { $color = 'text-warning'; $icon = 'fa-exclamation-triangle'; }
                    if ($type == 'error') { $color = 'text-danger'; $icon = 'fa-times-circle'; }

                    echo "<li class='list-group-item $color'><i class='fa-solid $icon'></i> $msg</li>";
                }

                try {
                    // 1. Basic Tables Check
                    $tables = [
                        'tailors', 'models', 'items', 'sales', 'movements', 'expenses', 
                        'tailor_payments', 'invoices', 'users', 'staff', 'staff_payments'
                    ];

                    foreach ($tables as $table) {
                        // In PostgreSQL we can check information_schema or just rely on CREATE TABLE IF NOT EXISTS which is silent on success if exists
                        // But for feedback we can check
                        $exists = $db->query("SELECT to_regclass('public.$table')")->fetchColumn();
                        if ($exists) {
                            logMsg("الجدول <b>$table</b> موجود.", 'success');
                        } else {
                            logMsg("الجدول <b>$table</b> غير موجود، سيتم إنشاؤه عبر db.php...", 'warning');
                        }
                    }

                    // 2. Critical Columns Checks & Updates
                    $updates = [
                        // Table => [Column => Type]
                        'tailors' => [
                            'daily_deduction' => 'REAL DEFAULT 0',
                            'total_vacation_days' => 'INTEGER DEFAULT 0'
                        ],
                        'models' => [
                            'image_path' => 'TEXT',
                            'base_price' => 'DECIMAL(10,2) DEFAULT 0'
                        ],
                        'items' => [
                            'production_cost' => 'REAL DEFAULT 0',
                            'batch_id' => 'INTEGER'
                        ],
                        'sales' => [
                            'invoice_id' => 'INTEGER REFERENCES invoices(id)',
                            'is_returned' => 'INTEGER DEFAULT 0',
                            'return_type' => 'TEXT'
                        ],
                        'invoices' => [
                            'discount' => 'REAL DEFAULT 0'
                        ],
                        'users' => [
                            'permissions' => 'TEXT'
                        ],
                        'staff' => [
                            'daily_deduction' => 'REAL DEFAULT 0'
                        ]
                    ];

                    foreach ($updates as $table => $cols) {
                        foreach ($cols as $col => $def) {
                            try {
                                // PostgreSQL specific check for column
                                $check = $db->query("SELECT column_name FROM information_schema.columns WHERE table_name='$table' AND column_name='$col'")->fetchColumn();
                                
                                if ($check) {
                                    logMsg("الحقل <b>$table.$col</b> موجود.", 'success');
                                } else {
                                    $db->exec("ALTER TABLE $table ADD COLUMN $col $def");
                                    logMsg("تم إضافة الحقل <b>$table.$col</b> بنجاح.", 'warning');
                                }
                            } catch (Exception $e) {
                                logMsg("خطأ في فحص/تحديث <b>$table.$col</b>: " . $e->getMessage(), 'error');
                            }
                        }
                    }
                    
                    // 3. Smart Fixes & Type Corrections
                    
                    // A. Fix 'is_returned' type in 'sales' (Boolean -> Integer)
                    try {
                        $colType = $db->query("SELECT data_type FROM information_schema.columns WHERE table_name='sales' AND column_name='is_returned'")->fetchColumn();
                        if ($colType === 'boolean') {
                            $db->exec("ALTER TABLE sales ALTER COLUMN is_returned TYPE INTEGER USING (CASE WHEN is_returned THEN 1 ELSE 0 END)");
                            $db->exec("ALTER TABLE sales ALTER COLUMN is_returned SET DEFAULT 0");
                            logMsg("تم تصحيح نوع حقل <b>sales.is_returned</b> من Boolean إلى Integer.", 'warning');
                        }
                    } catch (Exception $e) {
                         // Ignore if fails, maybe constraint issue
                    }

                    logMsg("--- انتهت عملية التحديث ---", 'info');

                } catch (Exception $e) {
                    logMsg("خطأ عام: " . $e->getMessage(), 'error');
                }
                ?>
            </ul>
            
            <div class="mt-4 text-center">
                <a href="index.php" class="btn btn-primary">عودة للرئيسية</a>
            </div>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>
