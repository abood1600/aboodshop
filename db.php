<?php
// db.php

// mbstring Polyfills
if (!function_exists('mb_substr')) {
    function mb_substr($str, $start, $length = null, $encoding = null) {
        if ($length === null) {
            return preg_replace('#^(?:[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|[\xE0-\xEF][\x80-\xBF]{2}|[\xF0-\xF4][\x80-\xBF]{3}){' . $start . '}(.*)#us', '$1', $str);
        }
        return preg_replace('#^(?:[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|[\xE0-\xEF][\x80-\xBF]{2}|[\xF0-\xF4][\x80-\xBF]{3}){' . $start . '}(.{0,' . $length . '}).*#us', '$1', $str);
    }
}

if (!function_exists('mb_strtoupper')) {
    function mb_strtoupper($str, $encoding = null) {
        return strtoupper($str);
    }
}
require_once 'config.php';

try {
    // Connect to PostgreSQL
    $dsn = "pgsql:host=$host;dbname=$dbname";
    $db = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
    $db->exec("SET NAMES 'UTF8'");

    // 0. Settings Table
    $db->exec("CREATE TABLE IF NOT EXISTS settings (
        id SERIAL PRIMARY KEY,
        key_name TEXT UNIQUE NOT NULL,
        value_text TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    // Initialize Currency if not set
    $stmt = $db->prepare("SELECT COUNT(*) FROM settings WHERE key_name = 'currency'");
    $stmt->execute();
    if ($stmt->fetchColumn() == 0) {
        $db->prepare("INSERT INTO settings (key_name, value_text) VALUES ('currency', 'ريال')")->execute();
    }

    // 1. Users Table (users)
    $db->exec("CREATE TABLE IF NOT EXISTS users (
        id SERIAL PRIMARY KEY,
        username TEXT UNIQUE NOT NULL,
        password_hash TEXT NOT NULL,
        full_name TEXT,
        role TEXT DEFAULT 'user',
        permissions TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    $db->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS permissions TEXT");

    // 2. Customers Table (customers)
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

    // 3. Customer Transactions (customer_transactions)
    $db->exec("CREATE TABLE IF NOT EXISTS customer_transactions (
        id SERIAL PRIMARY KEY,
        customer_id INTEGER NOT NULL REFERENCES customers(id) ON DELETE CASCADE,
        type TEXT NOT NULL, 
        amount REAL NOT NULL,
        reference_id INTEGER,
        note TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    // 4. Models (models)
    $db->exec("CREATE TABLE IF NOT EXISTS models (
        id SERIAL PRIMARY KEY,
        name TEXT NOT NULL,
        description TEXT,
        image_path TEXT,
        base_price DECIMAL(10,2) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    $db->exec("ALTER TABLE models ADD COLUMN IF NOT EXISTS image_path TEXT");
    $db->exec("ALTER TABLE models ADD COLUMN IF NOT EXISTS base_price DECIMAL(10,2) DEFAULT 0");

    // 5. Tailors (tailors)
    $db->exec("CREATE TABLE IF NOT EXISTS tailors (
        id SERIAL PRIMARY KEY,
        name TEXT NOT NULL,
        phone TEXT,
        daily_deduction REAL DEFAULT 0,
        start_date DATE,
        total_vacation_days INTEGER DEFAULT 0,
        is_on_vacation BOOLEAN DEFAULT false,
        vacation_start_date DATE
    )");
    $db->exec("ALTER TABLE tailors ADD COLUMN IF NOT EXISTS daily_deduction REAL DEFAULT 0");
    $db->exec("ALTER TABLE tailors ADD COLUMN IF NOT EXISTS start_date DATE");
    $db->exec("ALTER TABLE tailors ADD COLUMN IF NOT EXISTS total_vacation_days INTEGER DEFAULT 0");
    $db->exec("ALTER TABLE tailors ADD COLUMN IF NOT EXISTS is_on_vacation BOOLEAN DEFAULT false");
    $db->exec("ALTER TABLE tailors ADD COLUMN IF NOT EXISTS vacation_start_date DATE");

    // 6. Invoices (invoices)
    $db->exec("CREATE TABLE IF NOT EXISTS invoices (
        id SERIAL PRIMARY KEY,
        invoice_number TEXT,
        client_name TEXT,
        total_amount REAL,
        discount REAL DEFAULT 0,
        invoice_type TEXT DEFAULT 'cash',
        customer_id INTEGER REFERENCES customers(id) ON DELETE SET NULL,
        paid_amount REAL DEFAULT 0,
        remaining_amount REAL DEFAULT 0,
        status TEXT DEFAULT 'paid',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    $db->exec("ALTER TABLE invoices ADD COLUMN IF NOT EXISTS discount REAL DEFAULT 0");
    $db->exec("ALTER TABLE invoices ADD COLUMN IF NOT EXISTS invoice_type TEXT DEFAULT 'cash'");
    $db->exec("ALTER TABLE invoices ADD COLUMN IF NOT EXISTS customer_id INTEGER REFERENCES customers(id) ON DELETE SET NULL");
    $db->exec("ALTER TABLE invoices ADD COLUMN IF NOT EXISTS paid_amount REAL DEFAULT 0");
    $db->exec("ALTER TABLE invoices ADD COLUMN IF NOT EXISTS remaining_amount REAL DEFAULT 0");
    $db->exec("ALTER TABLE invoices ADD COLUMN IF NOT EXISTS status TEXT DEFAULT 'paid'");

    // 7. Items (items)
    $db->exec("CREATE TABLE IF NOT EXISTS items (
        id SERIAL PRIMARY KEY,
        serial_number TEXT UNIQUE NOT NULL,
        model_id INTEGER,
        tailor_id INTEGER,
        location TEXT DEFAULT 'factory',
        production_cost REAL DEFAULT 0,
        production_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        sold_date TIMESTAMP,
        batch_id INTEGER,
        size TEXT,
        color TEXT,
        FOREIGN KEY(model_id) REFERENCES models(id),
        FOREIGN KEY(tailor_id) REFERENCES tailors(id)
    )");
    $db->exec("ALTER TABLE items ADD COLUMN IF NOT EXISTS production_cost REAL DEFAULT 0");
    $db->exec("ALTER TABLE items ADD COLUMN IF NOT EXISTS batch_id INTEGER");
    $db->exec("ALTER TABLE items ADD COLUMN IF NOT EXISTS size TEXT");
    $db->exec("ALTER TABLE items ADD COLUMN IF NOT EXISTS color TEXT");
    $db->exec("ALTER TABLE items ADD COLUMN IF NOT EXISTS cuts_count INTEGER DEFAULT 1");

    // 8. Sales (sales)
    $db->exec("CREATE TABLE IF NOT EXISTS sales (
        id SERIAL PRIMARY KEY,
        item_id INTEGER,
        shop_name TEXT NOT NULL, 
        price REAL NOT NULL,
        sale_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        note TEXT,
        invoice_id INTEGER REFERENCES invoices(id),
        is_returned INTEGER DEFAULT 0,
        return_type TEXT,
        FOREIGN KEY(item_id) REFERENCES items(id)
    )");
    $db->exec("ALTER TABLE sales ADD COLUMN IF NOT EXISTS invoice_id INTEGER REFERENCES invoices(id)");
    $db->exec("ALTER TABLE sales ADD COLUMN IF NOT EXISTS is_returned INTEGER DEFAULT 0");
    $db->exec("ALTER TABLE sales ADD COLUMN IF NOT EXISTS return_type TEXT");

    // 9. Movements (movements)
    $db->exec("CREATE TABLE IF NOT EXISTS movements (
        id SERIAL PRIMARY KEY,
        item_id INTEGER REFERENCES items(id) ON DELETE CASCADE,
        from_loc TEXT,
        to_loc TEXT,
        move_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    // Try to add the constraint if it's already there but without cascade (manual migration for existing tables)
    try {
        // For PostgreSQL, we might need to drop and re-add or use a specific ALTER command.
        // Easiest for this system is to ensure the CREATE TABLE has it. 
        // For existing:
        $db->exec("ALTER TABLE movements DROP CONSTRAINT IF EXISTS movements_item_id_fkey");
        $db->exec("ALTER TABLE movements ADD CONSTRAINT movements_item_id_fkey FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE");
    } catch(Exception $e) {}

    // 10. Expenses (expenses)
    $db->exec("CREATE TABLE IF NOT EXISTS expenses (
        id SERIAL PRIMARY KEY,
        type TEXT NOT NULL,
        amount REAL NOT NULL,
        description TEXT,
        expense_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    // 11. Tailor Payments (tailor_payments)
    $db->exec("CREATE TABLE IF NOT EXISTS tailor_payments (
        id SERIAL PRIMARY KEY,
        tailor_id INTEGER REFERENCES tailors(id),
        amount REAL NOT NULL,
        payment_type TEXT,
        note TEXT,
        payment_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    // 12. Staff (staff)
    $db->exec("CREATE TABLE IF NOT EXISTS staff (
        id SERIAL PRIMARY KEY,
        name TEXT,
        role TEXT,
        fixed_salary REAL,
        start_date DATE,
        total_vacation_days INTEGER DEFAULT 0,
        is_on_vacation BOOLEAN DEFAULT false,
        vacation_start_date DATE,
        daily_deduction REAL DEFAULT 0
    )");
    // Ensure all staff columns
    $staff_cols = ['start_date'=>'DATE', 'total_vacation_days'=>'INTEGER DEFAULT 0', 'is_on_vacation'=>'BOOLEAN DEFAULT false', 'vacation_start_date'=>'DATE', 'daily_deduction'=>'REAL DEFAULT 0'];
    foreach($staff_cols as $col=>$type) {
         $db->exec("ALTER TABLE staff ADD COLUMN IF NOT EXISTS $col $type");
    }

    // 13. Staff Payments (staff_payments)
    $db->exec("CREATE TABLE IF NOT EXISTS staff_payments (
        id SERIAL PRIMARY KEY,
        staff_id INTEGER REFERENCES staff(id),
        amount REAL,
        payment_type TEXT,
        note TEXT,
        payment_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    // ==========================================
    // Seed Default Data & Permissions
    // ==========================================
    
    // Check constraints or specific updates carefully
    // Update Admin Permissions to be latest always
    $all_permissions = [
        'admin', 
        'sales.view', 'sales.add', 'sales.return', 'sales.manage', 
        'inventory.view', 'inventory.add', 'inventory.move', 'inventory.manage',
        'production.view', 'production.add', 'production.delete', 
        'reports.view', 
        'finance.view', 
        'staff.view', 'staff.manage',
        'users.view', 'users.manage',
        'invoices.delete',
        'customers.view', 'customers.manage', 'customers.pay'
    ];
    $admin_perms_json = json_encode($all_permissions);

    $stmt = $db->query("SELECT COUNT(*) FROM users");
    if ($stmt->fetchColumn() == 0) {
        $password = password_hash('admin123', PASSWORD_DEFAULT);
        $db->prepare("INSERT INTO users (username, password_hash, full_name, role, permissions) VALUES ('admin', ?, 'مدير النظام', 'admin', ?)")
           ->execute([$password, $admin_perms_json]);
    } else {
        // Ensure ALL admins have updated permissions automatically
        $db->prepare("UPDATE users SET permissions = ? WHERE role = 'admin'")->execute([$admin_perms_json]);
    }

} catch (PDOException $e) {
    die("<h3>خطأ فادح في قاعدة البيانات</h3><p>تأكد من تثبيت PostgreSQL وتشغيل الامتداد pdo_pgsql.</p><p>تفاصيل الخطأ: " . $e->getMessage() . "</p>");
}

// Helper Functions
function getSetting($key, $default = "")
{
    global $db;
    try {
        $stmt = $db->prepare("SELECT value_text FROM settings WHERE key_name = ?");
        $stmt->execute([$key]);
        $val = $stmt->fetchColumn();
        return $val !== false ? $val : $default;
    } catch (Exception $e) {
        return $default;
    }
}

function getMeta($title = "نظام معمل الفساتين")
{
    return '<meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>' . $title . '</title>
            <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
            <link rel="stylesheet" href="assets/style.css">
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">';
}
?>