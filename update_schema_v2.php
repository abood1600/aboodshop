<?php
// update_schema_v2.php
require_once 'db.php';

echo "<h2>Starting Comprehensive Schema Update...</h2>";

try {
    // 1. Update Items Table (Sizes, Colors, Costs)
    $stmt = $db->query("SELECT column_name FROM information_schema.columns WHERE table_name = 'items'");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if (!in_array('size', $columns)) $db->exec("ALTER TABLE items ADD COLUMN size TEXT");
    if (!in_array('color', $columns)) $db->exec("ALTER TABLE items ADD COLUMN color TEXT");
    if (!in_array('image_path', $columns)) $db->exec("ALTER TABLE items ADD COLUMN image_path TEXT");
    if (!in_array('cost_price', $columns)) $db->exec("ALTER TABLE items ADD COLUMN cost_price REAL DEFAULT 0"); // Total calculated cost
    
    echo "Items table updated.<br>";

    // 2. Update Models Table (Base Price, Default Attributes)
    $stmt = $db->query("SELECT column_name FROM information_schema.columns WHERE table_name = 'models'");
    $m_columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    if (!in_array('base_cost', $m_columns)) $db->exec("ALTER TABLE models ADD COLUMN base_cost REAL DEFAULT 0");
    if (!in_array('base_price', $m_columns)) $db->exec("ALTER TABLE models ADD COLUMN base_price REAL DEFAULT 0");
    if (!in_array('profit_margin', $m_columns)) $db->exec("ALTER TABLE models ADD COLUMN profit_margin REAL DEFAULT 0");
    
    echo "Models table updated.<br>";

    // 3. New Table: Cost Allocations (توزيع المصاريف)
    // Used to calculate how much overhead is added to each dress
    $db->exec("CREATE TABLE IF NOT EXISTS cost_allocations (
        id SERIAL PRIMARY KEY,
        name TEXT NOT NULL, -- e.g., 'Electricity Share', 'Transportation'
        amount_per_unit REAL DEFAULT 0,
        is_active BOOLEAN DEFAULT true,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    echo "Cost Allocations table created.<br>";

    // 4. Update Users (Permissions)
    // We already have permissions TEXT, but let's ensure it's treated as JSON if possible, or just TEXT is fine.
    // Adding 'last_login' and 'is_active'
    $stmt = $db->query("SELECT column_name FROM information_schema.columns WHERE table_name = 'users'");
    $u_columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    if (!in_array('last_login', $u_columns)) $db->exec("ALTER TABLE users ADD COLUMN last_login TIMESTAMP");
    if (!in_array('is_active', $u_columns)) $db->exec("ALTER TABLE users ADD COLUMN is_active BOOLEAN DEFAULT true");
    
    echo "Users table updated.<br>";

    // 5. New Table: Activity Logs (سجل النشاط)
    $db->exec("CREATE TABLE IF NOT EXISTS activity_logs (
        id SERIAL PRIMARY KEY,
        user_id INTEGER REFERENCES users(id),
        action TEXT NOT NULL,
        target_table TEXT,
        target_id INTEGER,
        details TEXT,
        ip_address TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    echo "Activity Logs table created.<br>";

    // 6. New Table: Notifications (الإشعارات)
    $db->exec("CREATE TABLE IF NOT EXISTS notifications (
        id SERIAL PRIMARY KEY,
        title TEXT NOT NULL,
        message TEXT,
        type TEXT DEFAULT 'info', -- info, warning, success, error
        is_read BOOLEAN DEFAULT false,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    echo "Notifications table created.<br>";

    // 7. New Table: Inventory Checks (الجرد)
    $db->exec("CREATE TABLE IF NOT EXISTS inventory_checks (
        id SERIAL PRIMARY KEY,
        check_date DATE DEFAULT CURRENT_DATE,
        location TEXT NOT NULL,
        total_system_qty INTEGER,
        total_actual_qty INTEGER,
        status TEXT DEFAULT 'pending', -- pending, completed
        performed_by INTEGER REFERENCES users(id),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    
    $db->exec("CREATE TABLE IF NOT EXISTS inventory_check_items (
        id SERIAL PRIMARY KEY,
        check_id INTEGER REFERENCES inventory_checks(id) ON DELETE CASCADE,
        model_id INTEGER REFERENCES models(id),
        system_qty INTEGER,
        actual_qty INTEGER,
        note TEXT
    )");
    echo "Inventory Check tables created.<br>";

    echo "<h3>Schema Update Completed Successfully!</h3>";

} catch (PDOException $e) {
    echo "<h3 style='color:red'>Error updating schema: " . $e->getMessage() . "</h3>";
}
?>
