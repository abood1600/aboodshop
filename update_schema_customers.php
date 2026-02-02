<?php
require_once 'db.php';

echo "<h2>تحديث قاعدة البيانات - العملاء والديون</h2>";

try {
    // 1. users Permissions Update (Add 'customers.view', 'customers.manage')
    $admin_role = 'admin';
    $stmt = $db->prepare("SELECT permissions FROM users WHERE role = ? LIMIT 1");
    $stmt->execute([$admin_role]);
    $perms_json = $stmt->fetchColumn();
    
    if ($perms_json) {
        $perms = json_decode($perms_json, true);
        $new_perms = ['customers.view', 'customers.manage', 'customers.pay'];
        $updated = false;
        foreach ($new_perms as $p) {
            if (!in_array($p, $perms)) {
                $perms[] = $p;
                $updated = true;
            }
        }
        if ($updated) {
            $db->prepare("UPDATE users SET permissions = ? WHERE role = ?")
               ->execute([json_encode($perms), $admin_role]);
            echo "✅ تم تحديث صلاحيات المدير.<br>";
        }
    }

    // 2. Customers Table
    $db->exec("CREATE TABLE IF NOT EXISTS customers (
        id SERIAL PRIMARY KEY,
        name TEXT NOT NULL,
        phone TEXT,
        address TEXT,
        opening_balance REAL DEFAULT 0,
        current_balance REAL DEFAULT 0,
        notes TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    echo "✅ تم إنشاء جدول العملاء (customers).<br>";

    // 3. Customer Transactions Table
    $db->exec("CREATE TABLE IF NOT EXISTS customer_transactions (
        id SERIAL PRIMARY KEY,
        customer_id INTEGER NOT NULL REFERENCES customers(id) ON DELETE CASCADE,
        type TEXT NOT NULL, -- 'invoice', 'payment', 'opening'
        amount REAL NOT NULL,
        reference_id INTEGER, -- invoice_id or NULL
        note TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    echo "✅ تم إنشاء جدول حركات العملاء (customer_transactions).<br>";

    // 4. Invoices Table Updates
    $cols = [
        'invoice_type' => "TEXT DEFAULT 'cash'", 
        'customer_id' => "INTEGER REFERENCES customers(id) ON DELETE SET NULL", 
        'paid_amount' => "REAL DEFAULT 0", 
        'remaining_amount' => "REAL DEFAULT 0",
        'status' => "TEXT DEFAULT 'paid'" // paid, partial, unpaid
    ];

    foreach ($cols as $col => $def) {
        try {
            $db->exec("ALTER TABLE invoices ADD COLUMN $col $def");
            echo "✅ تمت إضافة العمود $col إلى جدول الفواتير.<br>";
        } catch (PDOException $e) {
            // Check if error is 'duplicate column' (code 42701 in Postgres)
            if (strpos($e->getMessage(), '42701') !== false) {
                 echo "ℹ️ العمود $col موجود مسبقاً.<br>";
            } else {
                 // For SQLite/Other compatibility or genuine errors
                 echo "⚠️ تنبيه حول $col: " . $e->getMessage() . "<br>";
            }
        }
    }

    echo "<h3>تم التحديث بنجاح!</h3>";
    echo "<a href='index.php'>العودة للصفحة الرئيسية</a>";

} catch (Exception $e) {
    echo "❌ خطأ: " . $e->getMessage();
}
?>
