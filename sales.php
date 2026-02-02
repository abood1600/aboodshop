<?php 
require_once 'db.php'; 
require_once 'auth.php'; 

checkPermission('sales.view');

$currency_symbol = getSetting('currency', 'ريال');



// Handle Invoice Creation
// Helper to set flash message
function setFlashMsg($type, $msg) {
    $_SESSION['flash_msg'] = ['type' => $type, 'text' => $msg];
}

// Handle Invoice Creation
if (isset($_POST['create_invoice'])) {
    if (!hasPermission('sales.add')) {
        setFlashMsg('error', 'ليس لديك صلاحية لإنشاء فواتير جديدة');
        header('Location: sales.php');
        exit;
    } 

    try {
        $db->beginTransaction();

        $inv_type = $_POST['invoice_type']; // 'cash' or 'credit'
        $client_name = $_POST['client_name']; // For cash invoices or display
        $customer_id = ($inv_type === 'credit') ? $_POST['customer_id'] : null;
        $inv_ref = $_POST['invoice_ref'];
        $sale_source = $_POST['sale_source']; // 'shop1' or 'shop2'

        $models = $_POST['model_id']; // Array
        $qtys = $_POST['qty']; // Array
        $prices = $_POST['price']; // Array
        $notes = $_POST['note']; // Array
        $discount = isset($_POST['discount']) ? floatval($_POST['discount']) : 0;
        
        $paid_amount = isset($_POST['paid_amount']) ? floatval($_POST['paid_amount']) : 0; // For credit initial payment

        if ($inv_type === 'credit' && empty($customer_id)) {
            throw new Exception("يجب اختيار عميل للفواتير الآجلة.");
        }

        if ($inv_type === 'credit') {
            // Get Customer Name
            $stmt = $db->prepare("SELECT name FROM customers WHERE id = ?");
            $stmt->execute([$customer_id]);
            $client_name = $stmt->fetchColumn();
        }

        // Calculate Grand Total
        $grand_total = 0;
        $items_to_sell = []; // Store item IDs to update later

        // 1. Verify Stock Availability
        $errors = [];
        for ($i = 0; $i < count($models); $i++) {
            $mid = $models[$i];
            $req_qty = $qtys[$i];

            if ($mid && $req_qty > 0) {
                // A. Try to get from Selected Shop
                $sql_shop = "SELECT id FROM items WHERE model_id = ? AND location = ? AND sold_date IS NULL LIMIT ?";
                $stmt = $db->prepare($sql_shop);
                $stmt->execute([$mid, $sale_source, $req_qty]);
                $shop_items = $stmt->fetchAll(PDO::FETCH_COLUMN);

                $collected_count = count($shop_items);
                $still_needed = $req_qty - $collected_count;

                $store_items = [];
                // B. If needed, get from Store
                if ($still_needed > 0) {
                    $sql_store = "SELECT id FROM items WHERE model_id = ? AND location = 'store' AND sold_date IS NULL LIMIT ?";
                    $stmt = $db->prepare($sql_store);
                    $stmt->execute([$mid, $still_needed]);
                    $store_items = $stmt->fetchAll(PDO::FETCH_COLUMN);
                }

                $final_count = count($shop_items) + count($store_items);

                if ($final_count < $req_qty) {
                    $m_name = $db->query("SELECT name FROM models WHERE id=$mid")->fetchColumn();
                    $errors[] = "الكمية المطلوبة للموديل ($m_name) غير متوفرة. المحل: " . count($shop_items) . "، المخزن: " . count($store_items);
                } else {
                    $items_to_sell[$i] = array_merge($shop_items, $store_items);
                    $grand_total += ($req_qty * $prices[$i]);
                }
            }
        }

        if (!empty($errors)) {
            throw new Exception(implode("\\n", $errors));
        }

        // Apply Discount
        $final_total = $grand_total - $discount;
        $remaining_amount = 0;
        $inv_status = 'paid';

        if ($inv_type === 'credit') {
            $remaining_amount = $final_total - $paid_amount;
            if ($remaining_amount > 0) $inv_status = 'unpaid'; // or partial
            // Ensure paid amount is not more than total
            if ($paid_amount > $final_total) {
                throw new Exception("المبلغ المدفوع أكبر من إجمالي الفاتورة!");
            }
        } else {
            // Cash: paid = total, remaining = 0
            $paid_amount = $final_total;
        }

        // 2. Create Invoice Record
        $stmt = $db->prepare("INSERT INTO invoices (invoice_number, client_name, total_amount, discount, invoice_type, customer_id, paid_amount, remaining_amount, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$inv_ref, $client_name, $final_total, $discount, $inv_type, $customer_id, $paid_amount, $remaining_amount, $inv_status]);
        $invoice_id = $db->lastInsertId();

        // 3. Process Sales (Update Items & Add to Sales)
        for ($i = 0; $i < count($models); $i++) {
            $req_qty = $qtys[$i];
            if ($models[$i] && $req_qty > 0) {
                $ids = $items_to_sell[$i]; 
                $price = $prices[$i];
                $note = $notes[$i];

                foreach ($ids as $item_id) {
                    $db->prepare("UPDATE items SET location = 'sold', sold_date = CURRENT_TIMESTAMP WHERE id = ?")->execute([$item_id]);
                    $db->prepare("INSERT INTO sales (item_id, invoice_id, shop_name, price, note) VALUES (?, ?, ?, ?, ?)")
                        ->execute([$item_id, $invoice_id, $sale_source, $price, $note]);
                }
            }
        }

        // 4. Update Customer Balance (If Credit)
        if ($inv_type === 'credit' && $customer_id) {
            // Update Balance
            $db->prepare("UPDATE customers SET current_balance = current_balance + ? WHERE id = ?")
               ->execute([$remaining_amount, $customer_id]);
            
            // Log Transaction (Invoice Debt)
            $db->prepare("INSERT INTO customer_transactions (customer_id, type, amount, reference_id, note) VALUES (?, 'invoice', ?, ?, ?)")
               ->execute([$customer_id, $remaining_amount, $invoice_id, "فاتورة مبيعات #$invoice_id"]);
        }

        $db->commit();
        setFlashMsg('success', "تم إصدار الفاتورة رقم $invoice_id بنجاح!");
        header("Location: sales.php?invoice=$invoice_id");
        exit;

    } catch (Exception $e) {
        $db->rollBack();
        setFlashMsg('error', $e->getMessage());
        echo "<script>window.history.back();</script>";
        exit;
    }
}

// Fetch Detailed Inventory Split (Shop1, Shop2, Store)
$inventory = $db->query("
    SELECT 
        m.id, 
        m.name, 
        m.image_path,
        m.base_price,
        SUM(CASE WHEN i.location = 'shop1' THEN 1 ELSE 0 END) as shop1,
        SUM(CASE WHEN i.location = 'shop2' THEN 1 ELSE 0 END) as shop2,
        SUM(CASE WHEN i.location = 'store' THEN 1 ELSE 0 END) as store,
        COUNT(i.id) as total_qty
    FROM models m
    LEFT JOIN items i ON m.id = i.model_id AND i.location IN ('shop1', 'shop2', 'store') AND i.sold_date IS NULL
    GROUP BY m.id
")->fetchAll();

// Fetch Customers for Dropdown
$customers = $db->query("SELECT * FROM customers ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);


// If 'invoice' parameter is present, show the Invoice Receipt
if (isset($_GET['invoice'])) {
    $inv_id = $_GET['invoice'];
    $invoice = $db->prepare("SELECT * FROM invoices WHERE id = ?");
    $invoice->execute([$inv_id]);
    $inv_data = $invoice->fetch();

    $inv_items = $db->prepare("
        SELECT 
            m.id as model_id,
            m.name as model_name, 
            m.image_path,
            s.price,
            s.note,
            s.is_returned,
            s.return_type,
            s.shop_name,
            COUNT(s.id) as qty,
            SUM(s.price) as subtotal
        FROM sales s
        JOIN items i ON s.item_id = i.id
        JOIN models m ON i.model_id = m.id
        WHERE s.invoice_id = ?
        GROUP BY m.id, s.price, s.note, s.is_returned, s.return_type, s.shop_name
        ORDER BY s.is_returned ASC, m.name ASC
    ");
    $inv_items->execute([$inv_id]);
    $items_data = $inv_items->fetchAll();

    // Calculate Financial Summary for Return/Exchange
    $original_gross_total = 0;
    foreach ($items_data as $item) {
        $is_replacement = (strpos($item['note'], 'بدل مسترجع') !== false);
        if (!$is_replacement) {
            $original_gross_total += ($item['qty'] * $item['price'] + ($item['is_returned'] ? $item['subtotal'] : 0));
            // Wait, this is getting complicated with grouping. 
        }
    }
    
    // Simpler way: get all sales records
    $stmt_all = $db->prepare("SELECT price, is_returned, note FROM sales WHERE invoice_id = ?");
    $stmt_all->execute([$inv_id]);
    $all_sales_records = $stmt_all->fetchAll();
    
    $orig_gross = 0;
    foreach ($all_sales_records as $sr) {
        // We consider an item "original" if it's NOT a replacement
        if (strpos($sr['note'], 'بدل مسترجع') === false) {
            $orig_gross += $sr['price'];
        }
    }
    
    $current_gross = 0;
    foreach ($all_sales_records as $sr) {
        if ($sr['is_returned'] == 0) {
            $current_gross += $sr['price'];
        }
    }
    
    $orig_net = $orig_gross - $inv_data['discount'];
    $current_net = $inv_data['total_amount'];
    $diff = $current_net - $orig_net;
}

// Handle Delete Invoice
if (isset($_POST['delete_invoice'])) {
    if (!hasPermission('invoices.delete')) {
        setFlashMsg('error', 'ليس لديك صلاحية لحذف الفواتير');
    } else {
        $inv_id_del = $_POST['invoice_id_delete'];
        try {
            $db->beginTransaction();

            $stmt = $db->prepare("SELECT item_id, shop_name FROM sales WHERE invoice_id = ?");
            $stmt->execute([$inv_id_del]);
            $sold_items = $stmt->fetchAll();

            foreach ($sold_items as $item) {
                $loc = $item['shop_name'] ? $item['shop_name'] : 'store';
                $db->prepare("UPDATE items SET location = ?, sold_date = NULL WHERE id = ?")->execute([$loc, $item['item_id']]);
            }

            $db->prepare("DELETE FROM sales WHERE invoice_id = ?")->execute([$inv_id_del]);
            $db->prepare("DELETE FROM invoices WHERE id = ?")->execute([$inv_id_del]);
            $db->prepare("DELETE FROM customer_transactions WHERE reference_id = ? AND type = 'invoice'")->execute([$inv_id_del]);

            $db->commit();
            setFlashMsg('success', 'تم حذف الفاتورة واسترجاع المخزون بنجاح!');
            header('Location: sales.php');
            exit;

        } catch (Exception $e) {
            $db->rollBack();
            setFlashMsg('error', 'خطأ في الحذف: ' . $e->getMessage());
        }
    }
}

// Handle AJAX Requests
$is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

function sendJson($success, $msg, $data = []) {
    header('Content-Type: application/json');
    echo json_encode(['success' => $success, 'message' => $msg, 'data' => $data]);
    exit;
}

// Handle Edit Sale Item (Price/Note)
if (isset($_POST['edit_sale_item'])) {
    if (!hasPermission('sales.manage')) {
        if ($is_ajax) sendJson(false, 'ليس لديك صلاحية لتعديل المبيعات');
        setFlashMsg('error', 'ليس لديك صلاحية لتعديل المبيعات');
        header("Location: sales.php?invoice=".$_POST['invoice_id_edit']);
        exit;
    } else {
        $invoice_id = $_POST['invoice_id_edit'];
        $model_id = $_POST['model_id_edit'];
        $old_price = floatval($_POST['old_price_edit']);
        $new_price = floatval($_POST['new_price']);
        $note = $_POST['edit_note'];
        
        try {
            $db->beginTransaction();
            
            $stmt = $db->prepare("
                UPDATE sales 
                SET price = ?, note = ? 
                WHERE invoice_id = ? AND item_id IN (
                    SELECT s.item_id FROM sales s 
                    JOIN items i ON s.item_id = i.id 
                    WHERE s.invoice_id = ? AND i.model_id = ? AND s.price = ? AND s.is_returned::int = 0
                )
            ");
            $stmt->execute([$new_price, $note, $invoice_id, $invoice_id, $model_id, $old_price]);
            
            $stmt_total = $db->prepare("SELECT SUM(price) FROM sales WHERE invoice_id = ? AND is_returned::int = 0");
            $stmt_total->execute([$invoice_id]);
            $new_gross_total = $stmt_total->fetchColumn() ?: 0;
            
            $db->prepare("UPDATE invoices SET total_amount = ? WHERE id = ?")->execute([$new_gross_total, $invoice_id]);
            
            $db->commit();
            
            if ($is_ajax) {
                // Fetch info for AJAX
                $stmt_inv = $db->prepare("SELECT total_amount, discount FROM invoices WHERE id = ?");
                $stmt_inv->execute([$invoice_id]);
                $inv_info = $stmt_inv->fetch();
                
                sendJson(true, 'تم تعديل البيانات بنجاح', [
                    'new_price' => number_format($new_price, 2),
                    'total_amount' => $inv_info['total_amount'],
                    'discount' => $inv_info['discount']
                ]);
            }
            
            // Standard POST Fallback
            setFlashMsg('success', 'تم تعديل البيانات بنجاح.');
            header("Location: sales.php?invoice=$invoice_id");
            exit;
            
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            if ($is_ajax) sendJson(false, 'خطأ: ' . $e->getMessage());
            setFlashMsg('error', 'خطأ في التعديل');
            header("Location: sales.php?invoice=$invoice_id");
            exit;
        }
    }
}

// Handle Return Items (Refund/Exchange)
if (isset($_POST['return_items'])) {
    if (!hasPermission('sales.return')) {
        if ($is_ajax) sendJson(false, 'ليس لديك صلاحية لإدارة المرتجعات');
        setFlashMsg('error', 'ليس لديك صلاحية لإدارة المرتجعات');
        header("Location: sales.php?invoice=".$_POST['invoice_id_return']);
        exit;
    } else {
    $inv_id_ret = (int) $_POST['invoice_id_return'];
    $model_id_ret = (int) $_POST['model_id_return'];
    $qty_ret = intval($_POST['qty_return']);
    $price_ret = floatval($_POST['price_return']);
    $ret_type = $_POST['return_type']; // 'refund' or 'exchange'
    
    // For exchange:
    $exchange_model_id = isset($_POST['exchange_model_id']) && $_POST['exchange_model_id'] !== '' ? (int)$_POST['exchange_model_id'] : null;

    try {
        $db->beginTransaction();

        $stmt_inv = $db->prepare("SELECT * FROM invoices WHERE id = ?");
        $stmt_inv->execute([$inv_id_ret]);
        $invoice = $stmt_inv->fetch();
        if (!$invoice) throw new Exception("فاتورة غير موجودة");

        $stmt = $db->prepare("
            SELECT s.id as sale_id, s.item_id, s.shop_name, s.price 
            FROM sales s
            JOIN items i ON s.item_id = i.id
            WHERE s.invoice_id = ? AND i.model_id = ? AND s.price = ? AND s.is_returned::int = 0
            LIMIT ?
        ");
        $stmt->execute([$inv_id_ret, $model_id_ret, $price_ret, $qty_ret]);
        $items_to_return = $stmt->fetchAll();

        if (count($items_to_return) < $qty_ret) {
            throw new Exception("الكمية المطلوبة للاسترجاع غير متوفرة (ربما تم استرجاعها سابقاً).");
        }

        foreach ($items_to_return as $ret_item) {
            $db->prepare("UPDATE sales SET is_returned = '1', return_type = ? WHERE id = ?")
               ->execute([$ret_type, $ret_item['sale_id']]);
            
            $target_loc = $ret_item['shop_name'] ?: 'store';
            $db->prepare("UPDATE items SET location = ?, sold_date = NULL WHERE id = ?")
               ->execute([$target_loc, $ret_item['item_id']]);
        }

        $refund_value = $qty_ret * $price_ret;
        $exchange_value = 0;

        if ($ret_type === 'exchange' && $exchange_model_id) {
            $exchange_qty = isset($_POST['exchange_qty']) ? intval($_POST['exchange_qty']) : $qty_ret;
            $new_price = floatval($_POST['exchange_price']);
            $exchange_value = $exchange_qty * $new_price;

            $request_shop = $items_to_return[0]['shop_name'] ?: 'store';
            
            $stmt_new = $db->prepare("SELECT id, location FROM items WHERE model_id = ? AND location = ? AND sold_date IS NULL LIMIT ?");
            $stmt_new->execute([$exchange_model_id, $request_shop, $exchange_qty]);
            $new_items = $stmt_new->fetchAll();

            if (count($new_items) < $exchange_qty) {
                $m_name = $db->query("SELECT name FROM models WHERE id=$exchange_model_id")->fetchColumn();
                throw new Exception("الموديل البديل ($m_name) غير متوفر بالكامل في ($request_shop). المتوفر: " . count($new_items));
            }

            foreach ($new_items as $new_item) {
                $db->prepare("UPDATE items SET location = 'sold', sold_date = CURRENT_TIMESTAMP WHERE id = ?")
                   ->execute([$new_item['id']]);
                
                $db->prepare("INSERT INTO sales (item_id, invoice_id, shop_name, price, note, is_returned, return_type) VALUES (?, ?, ?, ?, ?, '0', NULL)")
                   ->execute([$new_item['id'], $inv_id_ret, $new_item['location'], $new_price, "بدل مسترجع"]);
            }
        }

        $amount_diff = $exchange_value - $refund_value;
        $new_total = $invoice['total_amount'] + $amount_diff;
        
        $db->prepare("UPDATE invoices SET total_amount = ? WHERE id = ?")->execute([$new_total, $inv_id_ret]);

        if ($invoice['invoice_type'] === 'cash') {
            $new_paid = $invoice['paid_amount'] + $amount_diff;
            $db->prepare("UPDATE invoices SET paid_amount = ? WHERE id = ?")->execute([$new_paid, $inv_id_ret]);
        } else {
            $new_remaining = $invoice['remaining_amount'] + $amount_diff;
            $db->prepare("UPDATE invoices SET remaining_amount = ? WHERE id = ?")->execute([$new_remaining, $inv_id_ret]);
            
            if ($invoice['customer_id']) {
                $db->prepare("UPDATE customers SET current_balance = current_balance + ? WHERE id = ?")
                   ->execute([$amount_diff, $invoice['customer_id']]);
                
                if (abs($amount_diff) > 0.01) {
                     $c_note = "تعديل فاتورة #$inv_id_ret ($ret_type)";
                     $db->prepare("INSERT INTO customer_transactions (customer_id, type, amount, reference_id, note) VALUES (?, ?, ?, ?, ?)")
                        ->execute([$invoice['customer_id'], 'invoice', $amount_diff, $inv_id_ret, $c_note]);
                }
            }
        }

        $db->commit();
        
        // Message
        $msg = 'تمت العملية بنجاح.';
        if ($amount_diff > 0) $msg .= " (على العميل دفع: " . number_format($amount_diff, 2) . ")";
        if ($amount_diff < 0) $msg .= " (يجب إرجاع: " . number_format(abs($amount_diff), 2) . " للعميل)";

        if ($is_ajax) {
             $stmt_inv = $db->prepare("SELECT total_amount, discount FROM invoices WHERE id = ?");
             $stmt_inv->execute([$inv_id_ret]);
             $inv_info = $stmt_inv->fetch();
            sendJson(true, $msg, [
                'total_amount' => $inv_info['total_amount'],
                'discount' => $inv_info['discount'],
                'return_type' => $ret_type
            ]);
        }

        setFlashMsg('success', $msg);
        header("Location: sales.php?invoice=$inv_id_ret");
        exit;

    } catch (Exception $e) {
        $db->rollBack();
        if ($is_ajax) sendJson(false, 'خطأ: ' . $e->getMessage());
        
        setFlashMsg('error', 'خطأ: ' . $e->getMessage());
        header("Location: sales.php?invoice=$inv_id_ret");
        exit;
    }
    }
}

?>

<?php include 'header.php'; ?>

<?php if (isset($_GET['invoice']) && !$inv_data): ?>
    <div class="alert alert-warning text-center m-5">
        <h3><i class="fa-solid fa-triangle-exclamation"></i> عذراً، الفاتورة المطلوبة غير موجودة</h3>
        <p>ربما تم حذفها أو أن الرقم غير صحيح.</p>
        <a href="sales.php" class="btn btn-primary">عودة للمبيعات</a>
    </div>
<?php elseif (isset($_GET['invoice']) && $inv_data): ?>
    <style>
        :root {
            --inv-primary: #1a237e;      /* Deep Royal Blue */
            --inv-secondary: #c5a059;    /* Elegant Gold */
            --inv-text: #2c3e50;
            --inv-muted: #7f8c8d;
            --inv-border: #e0e0e0;
            --bg-return: #fff5f5;
            --bg-exchange: #fffcf0;
            --text-return: #d32f2f;
            --text-exchange: #f57c00;
        }

        .premium-invoice-container {
            font-family: 'Cairo', 'Inter', sans-serif;
            background: white;
            max-width: 780px;
            margin: 30px auto;
            border-radius: 12px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.08);
            overflow: hidden;
            position: relative;
            direction: rtl;
        }

        /* Decorative Header Bar */
        .invoice-border-top {
            height: 8px;
            background: linear-gradient(90deg, var(--inv-primary) 0%, var(--inv-secondary) 100%);
        }

        .invoice-content {
            padding: 30px;
        }

        /* Header Layout */
        .inv-header-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 40px;
            border-bottom: 2px dashed #ccc; /* Darkened from #eee */
            padding-bottom: 30px;
            margin-bottom: 30px;
        }


        .brand-section { text-align: right; }
        .brand-logo-text {
            font-size: 1.5rem;
            font-weight: 800;
            color: var(--inv-primary);
            margin-bottom: 8px;
            line-height: 1.2;
        }
        .brand-slogan {
            font-size: 0.85rem;
            color: var(--inv-secondary);
            font-weight: 600;
            margin-bottom: 20px;
        }
        .contact-item {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 8px;
            font-size: 0.95rem;
            color: var(--inv-muted);
        }
        .contact-item i {
            width: 20px;
            color: var(--inv-primary);
        }

        .inv-meta-section {
            text-align: left;
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
            align-items: flex-end;
        }
        .inv-title {
            font-size: 2.5rem;
            font-weight: 900;
            color: #eee;
            text-transform: uppercase;
            letter-spacing: 2px;
            line-height: 1;
            margin-bottom: 15px;
        }
        .inv-badge {
            background: #f8f9fa;
            border: 1px solid var(--inv-border);
            padding: 15px 25px;
            border-radius: 8px;
            text-align: center;
            min-width: 200px;
        }
        .inv-badge-label { font-size: 0.8rem; color: var(--inv-muted); text-transform: uppercase; margin-bottom: 5px; }
        .inv-badge-value { font-size: 1.4rem; font-weight: 700; color: var(--inv-primary); }

        /* Client & Info Bar */
        .client-info-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #fcfcfc;
            border: 1px solid #f1f1f1;
            padding: 20px 30px;
            border-radius: 8px;
            margin-bottom: 40px;
        }
        .client-box h4 { font-size: 0.9rem; color: var(--inv-muted); margin-bottom: 8px; }
        .client-box .name { font-size: 1.5rem; font-weight: 700; color: var(--inv-text); }

        /* Elegant Table Styling */
        .premium-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 40px;
        }
        .premium-table th {
            background: #fdfdfd;
            border-bottom: 2px solid var(--inv-primary);
            padding: 15px;
            font-weight: 800;
            color: var(--inv-primary);
            font-size: 1rem;
            text-align: center;
        }
        .premium-table td {
            padding: 18px 15px;
            border-bottom: 1px solid #ddd;
            vertical-align: middle;
            text-align: center;
        }
        .premium-table tr:last-child td { border-bottom: none; }
        
        /* Row Statuses */
        .premium-table tr.row-returned td { background-color: var(--bg-return); color: var(--text-return); }
        .premium-table tr.row-exchange td { background-color: var(--bg-exchange); color: var(--text-exchange); }

        /* Mini Badges */
        .status-pill {
            padding: 4px 10px;
            border-radius: 5px;
            font-size: 0.8rem;
            font-weight: 700;
        }
        .pill-sold { background: #e8f5e9; color: #2e7d32; }
        .pill-returned { background: #ffebee; color: #c62828; }
        .pill-exchange { background: #fff3e0; color: #ef6c00; }

        /* Footer & Summary */
        .inv-footer-grid {
            display: grid;
            grid-template-columns: 1fr 280px;
            gap: 20px;
            margin-top: 50px;
            padding-top: 40px;
            border-top: 2px solid #f8f9fa;
        }

        .summary-card {
            background: #fcfcfc;
            border-radius: 12px;
            padding: 25px;
            border: 1px solid #f1f1f1;
        }
        .summary-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 12px;
            font-size: 1rem;
            color: var(--inv-text);
        }
        .summary-item.total-row {
            margin-top: 20px;
            padding-top: 20px;
            border-top: 2px dashed #ddd;
            font-size: 1.2rem;
            font-weight: 900;
            color: var(--inv-primary);
        }
        .discount-item { color: #d32f2f; font-weight: 600; }

        .policy-section {
            font-size: 0.9rem;
            color: var(--inv-muted);
            line-height: 1.8;
        }
        .policy-title { font-weight: 800; color: var(--inv-text); margin-bottom: 12px; display: block; }
        
        .signature-area {
            margin-top: 60px;
            display: flex;
            justify-content: flex-start;
            gap: 100px;
        }
        .sig-box { text-align: center; width: 200px; }
        .sig-line { border-top: 1px solid var(--inv-muted); margin-top: 40px; padding-top: 8px; font-size: 0.85rem; font-weight: 600; }

        /* --- DARK MODE PROTECTION (Nuclear Override) --- */
        /* Ensure Invoice ALWAYS looks like paper (White BG, Dark Text) even in Dark Mode */
        [data-theme="dark"] .premium-invoice-container * {
            color: var(--inv-text) !important;
            border-color: rgba(0,0,0,0.1) !important;
        }

        /* Specific text colors that need to stay colored */
        [data-theme="dark"] .premium-invoice-container .inv-title { color: #eee !important; } /* White title on dark blue */
        [data-theme="dark"] .premium-invoice-container .brand-logo-text { color: var(--inv-primary) !important; }
        [data-theme="dark"] .premium-invoice-container .brand-slogan { color: var(--inv-secondary) !important; }
        [data-theme="dark"] .premium-invoice-container .inv-badge-value { color: var(--inv-primary) !important; }
        [data-theme="dark"] .premium-invoice-container .premium-table th { color: var(--inv-primary) !important; border-bottom-color: var(--inv-primary) !important; }
        [data-theme="dark"] .premium-invoice-container .premium-table td { border-bottom-color: #ddd !important; }
        [data-theme="dark"] .premium-invoice-container .total-row { color: var(--inv-primary) !important; }
        [data-theme="dark"] .premium-invoice-container .discount-item { color: #d32f2f !important; }
        [data-theme="dark"] .premium-invoice-container .status-pill.pill-sold { color: #2e7d32 !important; background-color: #e8f5e9 !important; }
        [data-theme="dark"] .premium-invoice-container .status-pill.pill-returned { color: #c62828 !important; background-color: #ffebee !important; }
        [data-theme="dark"] .premium-invoice-container .status-pill.pill-exchange { color: #ef6c00 !important; background-color: #fff3e0 !important; }
        
        /* Re-assert background white */
        [data-theme="dark"] .premium-invoice-container {
            background: #ffffff !important;
            box-shadow: 0 10px 40px rgba(0,0,0,0.5) !important;
        }

        /* Enhanced Summary Styles */
        .summary-card {
            background: #f8f9fa;
            border-radius: 16px;
            padding: 30px;
            border: 1px solid #edf2f7;
            box-shadow: inset 0 2px 4px rgba(0,0,0,0.02);
        }
        .summary-header-label {
            font-size: 0.85rem;
            color: #718096;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
            display: block;
        }
        .summary-value {
            font-size: 1.25rem;
            font-weight: 700;
            color: #2d3748;
        }
        .impact-box {
            padding: 15px;
            border-radius: 12px;
            margin: 15px 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .impact-positive { background: #f0fff4; border: 1px solid #c6f6d5; color: #2f855a; }
        .impact-negative { background: #fff5f5; border: 1px solid #fed7d7; color: #c53030; }
        
        .final-total-box {
            background: var(--inv-primary);
            color: white !important;
            padding: 20px;
            border-radius: 12px;
            margin-top: 20px;
            text-align: center;
            box-shadow: 0 4px 12px rgba(26, 35, 126, 0.2);
        }
        .final-total-box span { color: white !important; }
        .final-total-label { font-size: 0.9rem; opacity: 0.9; margin-bottom: 5px; display: block; }
        .final-total-amount { font-size: 1.75rem; font-weight: 900; }

        /* --- Global Print Fixes --- */
        @media print {
            body { background: white !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            .premium-invoice-container { box-shadow: none !important; margin: 0 !important; width: 100% !important; }
            * { color: black !important; }
            .brand-logo-text, .inv-badge-value, .total-row { color: var(--inv-primary) !important; }
        }
    </style>


    <!-- Flash Message Logic -->
    <?php if (isset($_SESSION['flash_msg'])): ?>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                Swal.fire({
                    icon: '<?= $_SESSION['flash_msg']['type'] ?>',
                    title: '<?= $_SESSION['flash_msg']['type'] == 'success' ? 'تمت العملية بنجاح' : 'تنبيه' ?>',
                    text: '<?= addslashes($_SESSION['flash_msg']['text']) ?>',
                    timer: 3000,
                    showConfirmButton: false
                });
            });
        </script>
        <?php unset($_SESSION['flash_msg']); ?>
    <?php endif; ?>

    <div class="premium-invoice-container">
        <div class="invoice-border-top"></div>
        
        <div class="invoice-content">
            <!-- Action Overlay (Delete Button) -->
            <form method="POST" class="d-print-none" style="position:absolute; top:20px; left:20px;"
                onsubmit="return confirmDelete(this, 'هل أنت متأكد من حذف هذه الفاتورة بالكامل؟ سيتم استرجاع جميع القطع للمخزن.');">
                <input type="hidden" name="invoice_id_delete" value="<?= $inv_data['id'] ?>">
                <button type="submit" name="delete_invoice" class="btn btn-outline-danger btn-sm" title="حذف الفاتورة">
                    <i class="fa-solid fa-trash"></i>
                </button>
            </form>

            <div class="inv-header-grid">
                <div class="brand-section">
                    <div class="brand-logo-text">محلات ومعمل صادق المجنون</div>
                    <div class="brand-slogan">للأناقة والرقي.. عالم من الجمال</div>
                    
                    <div class="contact-item">
                        <i class="fa-solid fa-location-dot"></i>
                        <span>باب السلام - شارع موسى</span>
                    </div>
                    <div class="contact-item">
                        <i class="fa-solid fa-phone"></i>
                        <span dir="ltr">+967 772 553 020</span>
                    </div>
                </div>

                <div class="inv-meta-section">
                    <!-- <div class="inv-title">INVOICE</div> -->
                    <div class="inv-badge">
                        <div class="inv-badge-label">رقم الفاتورة</div>
                        <div class="inv-badge-value">#<?= str_pad($inv_data['id'], 5, '0', STR_PAD_LEFT) ?></div>
                    </div>
                    <div style="margin-top:20px; text-align:left;">
                        <div style="font-size:0.9rem; color:var(--inv-muted);">تاريخ الإصدار:</div>
                        <div style="font-weight:700; color:var(--inv-text); font-size:1.1rem;">
                            <?= date('Y/m/d', strtotime($inv_data['created_at'])) ?>
                        </div>
                        <div style="font-size:0.85rem; color:var(--inv-muted);">
                            <i class="fa-regular fa-clock"></i> <?= date('h:i A', strtotime($inv_data['created_at'])) ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="client-info-bar">
                <div class="client-box">
                    <h4>العميل / السيد:</h4>
                    <div class="name"><?= htmlspecialchars($inv_data['client_name']) ?></div>
                </div>
                <?php if ($inv_data['invoice_number']): ?>
                <div class="client-box" style="text-align:left;">
                    <h4>رقم الفاتورة اليدوي:</h4>
                    <div class="name" style="color:var(--inv-secondary);"><?= htmlspecialchars($inv_data['invoice_number']) ?></div>
                </div>
                <?php endif; ?>
            </div>

            <table class="premium-table">
                <thead>
                    <tr>
                        <th style="width:10%;">#</th>
                        <th style="width:35%; text-align:right;">الموديل والوصف</th>
                        <th style="width:15%;">الحالة</th>
                        <th style="width:15%;">سعر الوحدة</th>
                        <th style="width:10%;">العدد</th>
                        <th style="width:15%;">الإجمالي</th>
                        <th class="d-print-none" style="width:40px;"></th>
                    </tr>
                </thead>
                <tbody>
                    <?php $counter = 1; foreach ($items_data as $item): ?>
                        <?php 
                            $is_ret = $item['is_returned'];
                            $is_exch = ($item['return_type'] == 'exchange');
                            $row_class = '';
                            $pill_class = 'pill-sold';
                            $status_label = 'مباع';

                            if ($is_ret) {
                                if ($is_exch) {
                                    $row_class = 'row-exchange';
                                    $pill_class = 'pill-exchange';
                                    $status_label = 'مستبدل';
                                } else {
                                    $row_class = 'row-returned';
                                    $pill_class = 'pill-returned';
                                    $status_label = 'مرتجع';
                                }
                            }
                        ?>
                        <tr class="<?= $row_class ?>">
                            <td style="font-family:'Inter', sans-serif; font-weight:600;"><?= $counter++ ?></td>
                            <td style="text-align:right;">
                                <div style="font-weight:700; font-size:1.1rem; color:var(--inv-primary);"><?= htmlspecialchars($item['model_name']) ?></div>
                                <?php if ($item['note']): ?>
                                    <div style="font-size:0.85rem; color:var(--inv-muted); margin-top:4px;">
                                        <i class="fa-solid fa-info-circle"></i> <?= htmlspecialchars($item['note']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="status-pill <?= $pill_class ?>"><?= $status_label ?></span>
                            </td>
                            <td style="font-family:'Inter', sans-serif; font-weight:600;">
                                <?= number_format($item['price']) ?> 
                                <small style="font-size: 0.7rem; font-weight: normal;"><?= $currency_symbol ?></small>
                            </td>
                            <td style="font-family:'Inter', sans-serif; font-weight:700;"><?= $item['qty'] ?></td>
                            <td style="font-family:'Inter', sans-serif; font-weight:800; color:var(--inv-primary);">
                                <?= number_format($item['subtotal']) ?>
                                <small style="font-size: 0.7rem; font-weight: normal;"><?= $currency_symbol ?></small>
                            </td>
                            <td class="d-print-none text-end" style="white-space: nowrap;">
                                <?php if (!$is_ret): ?>
                                    <a class="btn btn-outline-primary btn-sm btn-edit-item me-1" href="#" 
                                           data-id="<?= $inv_data['id'] ?>"
                                           data-model-id="<?= $item['model_id'] ?>"
                                           data-price="<?= $item['price'] ?>"
                                           data-model-name="<?= htmlspecialchars($item['model_name']) ?>"
                                           title="تعديل السعر">
                                           <i class="fa-solid fa-pen-to-square"></i>
                                    </a>
                                    <a class="btn btn-outline-danger btn-sm btn-return-item" href="#"
                                           data-model-id="<?= $item['model_id'] ?>"
                                           data-model-name="<?= htmlspecialchars($item['model_name']) ?>"
                                           data-price="<?= $item['price'] ?>"
                                           data-qty="<?= $item['qty'] ?>"
                                           data-shop-name="<?= htmlspecialchars($item['shop_name']) ?>"
                                           title="مرتجع / استبدال">
                                           <i class="fa-solid fa-rotate-left"></i>
                                    </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="inv-footer-grid">
                <div class="policy-section">
                    <span class="policy-title">تعليمات وسياسة المحل:</span>
                    <ul style="padding-right: 20px;">
                        <li>البضاعة المباعة لا ترد ولا تستبدل إلا خلال 24 ساعة من تاريخ الشراء.</li>
                        <li>يجب إحضار أصل الفاتورة عند الرغبة في التبديل أو الاسترجاع.</li>
                        <li>لا يتحمل المعمل مسؤولية البضاعة في حال سوء الغسيل أو الاستخدام.</li>
                    </ul>
                    <!-- <div class="signature-area">
                        <div class="sig-box">
                            <div class="sig-line">توقيع البائع</div>
                        </div>
                        <div class="sig-box">
                            <div class="sig-line">توقيع المستلم</div>
                        </div>
                    </div> -->
                </div>

                <div class="summary-card">
                    <div class="row g-3">
                        <div class="col-6">
                            <span class="summary-header-label">الإجمالي قبل التعديل</span>
                            <div class="summary-value" style="color: #718096; font-weight: 500;">
                                <?= number_format($orig_net) ?> <small><?= $currency_symbol ?></small>
                            </div>
                        </div>
                        <div class="col-6 text-start">
                            <span class="summary-header-label">الإجمالي بعد التعديل</span>
                            <div class="summary-value" style="color: var(--inv-primary);">
                                <?= number_format($current_net) ?> <small><?= $currency_symbol ?></small>
                            </div>
                        </div>
                    </div>

                    <?php 
                        $impact_class = $diff >= 0 ? 'impact-positive' : 'impact-negative';
                        $impact_icon = $diff >= 0 ? 'fa-circle-plus' : 'fa-circle-minus';
                    ?>
                    <div class="impact-box <?= $impact_class ?>">
                        <div>
                            <i class="fa-solid <?= $impact_icon ?> me-2"></i>
                            <span class="fw-bold">فارق العملية (Impact)</span>
                        </div>
                        <div class="fw-bold fs-5">
                            <?= ($diff > 0 ? '+' : '') . number_format($diff) ?> <small><?= $currency_symbol ?></small>
                        </div>
                    </div>

                    <?php if (abs($diff) > 0.01): ?>
                    <div class="p-3 mb-3 rounded-3 text-center" style="background: <?= $diff > 0 ? '#e6fffa' : '#fff5f5' ?>; border: 1px dashed <?= $diff > 0 ? '#38b2ac' : '#f56565' ?>;">
                        <div class="small fw-bold mb-1"><?= $diff > 0 ? 'المبلغ المطلوب سداده من العميل' : 'المبلغ الواجب إرجاعه للعميل' ?></div>
                        <div class="fs-4 fw-900 <?= $diff > 0 ? 'text-success' : 'text-danger' ?>">
                             <?= number_format(abs($diff)) ?> <?= $currency_symbol ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <div class="final-total-box">
                        <span class="final-total-label">الإجمالي النهائي المستحق للدفع</span>
                        <div class="final-total-amount">
                            <?= number_format($inv_data['total_amount']) ?> <span><?= $currency_symbol ?></span>
                        </div>
                    </div>
                    
                    <div class="text-center d-print-none" style="margin-top: 30px;">
                        <button onclick="window.print()" class="btn btn-primary w-100 mb-2">
                             <i class="fa-solid fa-print me-2"></i> طباعة الفاتورة
                        </button>
                        <a href="sales.php" class="btn btn-outline-secondary w-100">
                             <i class="fa-solid fa-plus me-2"></i> فاتورة جديدة
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Full Screen Action Overlay -->
    <div id="action-overlay" class="action-overlay">
        <div class="overlay-header">
            <h2 id="overlay-title">عنوان العملية</h2>
            <button type="button" class="btn-close-overlay" onclick="closeOverlay()">
                <i class="fa-solid fa-xmark"></i> إغلاق
            </button>
        </div>
        
        <div class="overlay-content">
            <!-- Forms will be injected here or toggled -->
            
            <!-- Edit Form Container -->
            <div id="edit-form-container" class="overlay-form-section" style="display:none;">
                <form method="POST" id="edit-form">
                    <input type="hidden" name="invoice_id_edit" id="edit_invoice_id">
                    <input type="hidden" name="model_id_edit" id="edit_model_id">
                    <input type="hidden" name="old_price_edit" id="edit_old_price">
                    
                    <div class="form-group-lg">
                        <label>الموديل Item</label>
                        <input type="text" class="form-control form-control-lg" id="edit_model_name" disabled>
                    </div>

                    <div class="row mt-4">
                        <div class="col-md-6">
                            <div class="form-group-lg">
                                <label>السعر الجديد (للقطعة)</label>
                                <input type="text" name="new_price" id="edit_new_price" class="form-control form-control-lg" required inputmode="decimal" oninput="this.value = this.value.replace(/[^0-9.]/g, '')">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group-lg">
                                <label>ملاحظة Note</label>
                                <input type="text" name="edit_note" class="form-control form-control-lg" placeholder="سبب التعديل...">
                            </div>
                        </div>
                    </div>

                    <div class="action-buttons mt-5">
                        <button type="submit" name="edit_sale_item" class="btn btn-primary btn-xl w-100">
                            <i class="fa-solid fa-save"></i> حفظ التعديلات
                        </button>
                    </div>
                </form>
            </div>

            <!-- Return/Exchange Form Container -->
            <div id="return-form-container" class="overlay-form-section" style="display:none;">

                <form method="POST" id="return-form">
                    <input type="hidden" name="invoice_id_return" value="<?= $inv_data['id'] ?>">
                    <input type="hidden" name="model_id_return" id="ret_model_id">
                    <input type="hidden" name="price_return" id="ret_price">
                    <input type="hidden" name="origin_shop" id="ret_origin_shop"> <!-- Hidden Field for Shop -->
                    
                    <div class="row">
                        <div class="col-md-6 border-start ps-5">
                            <h4 class="mb-4 text-primary">تفاصيل العنصر المسترجع</h4>
                            <div class="mb-3">
                                <h2 id="ret_model_name" class="fw-bold"></h2>
                                <div class="text-muted fs-5">سعر البيع: <span id="ret_price_display"></span></div>
                            </div>
                            
                            <div class="form-group-lg mt-4">
                                <label>نوع العملية Action</label>
                                <select name="return_type" id="ret_type" class="form-select form-select-lg" onchange="toggleRetType()">
                                    <option value="refund">استرجاع (Refund)</option>
                                    <option value="exchange">استبدال (Exchange)</option>
                                </select>
                            </div>

                            <div class="form-group-lg mt-4">
                                <label>الكمية Qty (الحد الأقصى: <span id="ret_max_qty"></span>)</label>
                                <input type="text" name="qty_return" id="ret_qty" class="form-control form-control-lg" value="1" required inputmode="numeric" oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                            </div>
                        </div>

                        <div class="col-md-6 pe-5">
                            <div id="exchange_section" style="display:none; animation: fadeIn 0.3s;">
                                <h4 class="mb-4 text-warning-dark">تفاصيل الاستبدال (الجديد)</h4>
                                
                                <div class="form-group-lg mb-3" style="position:relative;">
                                    <label>ابحث عن الموديل الجديد (Live Search)</label>
                                    <input type="text" id="ex_search_input_real" class="form-control form-control-lg" placeholder="اكتب اسم الموديل..." 
                                           onkeyup="handleExchangeSearch(this)" autocomplete="off">
                                    <input type="hidden" name="exchange_model_id" id="ex_model_id_val">
                                    <div id="ex_search_results" class="search-results-dropdown" style="display:none; max-height:250px; overflow-y:auto; border:1px solid #ddd; position:absolute; width:100%; z-index:1000; background:white;"></div>
                                </div>

                                <div class="row mt-3">
                                    <div class="col-6">
                                        <div class="form-group-lg">
                                            <label>الكمية الجديدة</label>
                                            <input type="text" name="exchange_qty" class="form-control form-control-lg" value="1" inputmode="numeric" oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="form-group-lg">
                                            <label>سعر القطعة الجديدة</label>
                                            <input type="text" name="exchange_price" id="ex_price_input" class="form-control form-control-lg" inputmode="decimal" oninput="this.value = this.value.replace(/[^0-9.]/g, '')">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div id="refund_msg" class="text-center text-muted mt-5" style="display:block;">
                                <i class="fa-solid fa-arrow-rotate-left fa-3x mb-3"></i>
                                <h3>سيتم استرجاع المبلغ للمخزون</h3>
                            </div>
                        </div>
                    </div>

                    <div class="action-buttons mt-5 pt-4 border-top">
                        <button type="submit" name="return_items" class="btn btn-success btn-xl w-100">
                             تأكيد العملية
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Toast Container -->
    <div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index: 10001;">
        <div id="liveToast" class="toast align-items-center text-white bg-success border-0" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body" id="toastMessage">
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
        </div>
    </div>

    <script>
    // --- Overlay Logic ---
    function openOverlay(type) {
        document.getElementById('action-overlay').classList.add('active');
        document.body.style.overflow = 'hidden'; // Lock Scroll
        
        // Hide all sections
        document.querySelectorAll('.overlay-form-section').forEach(el => el.style.display = 'none');
        
        if (type === 'edit') {
            document.getElementById('edit-form-container').style.display = 'block';
            document.getElementById('overlay-title').innerText = 'تعديل الصنف Edit Item';
        } else if (type === 'return') {
            document.getElementById('return-form-container').style.display = 'block';
            document.getElementById('overlay-title').innerText = 'استرجاع / استبدال Return or Exchange';
        }
    }

    function closeOverlay() {
        document.getElementById('action-overlay').classList.remove('active');
        document.body.style.overflow = ''; // Unlock Scroll
    }

    // Escape Key to Close
    document.addEventListener('keydown', function(event) {
        if (event.key === "Escape") closeOverlay();
    });

    // --- Search Filter ---
    function filterModels() {
        const input = document.getElementById('ex_search_input');
        const filter = input.value.toLowerCase();
        const select = document.getElementById('ex_model_select');
        const options = select.getElementsByTagName('option');
        
        // Ensure select is visible as list or dropdown
        // With size=5 it is a list.

        for (let i = 0; i < options.length; i++) {
            const txt = options[i].text;
            if (txt.toLowerCase().indexOf(filter) > -1) {
                options[i].style.display = "";
            } else {
                options[i].style.display = "none";
            }
        }
    }

    function toggleRetType() {
        const type = document.getElementById('ret_type').value;
        const exSec = document.getElementById('exchange_section');
        const refMsg = document.getElementById('refund_msg');
        
        if (type === 'exchange') {
            exSec.style.display = 'block';
            refMsg.style.display = 'none';
            // Enable inputs
            exSec.querySelectorAll('input, select').forEach(el => el.disabled = false);
        } else {
            exSec.style.display = 'none';
            refMsg.style.display = 'block';
            // Disable inputs to prevent validation error
            exSec.querySelectorAll('input, select').forEach(el => el.disabled = true);
        }
    }

    // --- AJAX Handling ---
    async function handleAjaxSubmit(event) {
        event.preventDefault();
        const form = event.target;
        const btn = form.querySelector('button[type="submit"]');
        const originalText = btn.innerHTML;
        
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> جاري المعالجة...';
        
        const formData = new FormData(form);
        const actionName = btn.name; 
        formData.append(actionName, '1');

        try {
            const response = await fetch('sales.php', {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            
            const result = await response.json();
            
            if (result.success) {
                closeOverlay(); // Close immediately on success
                showToast(result.message, 'success');
                
                if (result.data) {
                    updateTotals(result.data.total_amount, result.data.discount);
                }

                // Fast user feeling, then sync
                setTimeout(() => window.location.reload(), 800); 

            } else {
                showToast(result.message, 'danger');
            }
        } catch (error) {
            console.error('Error:', error);
            showToast('حدث خطأ في الاتصال', 'danger');
        } finally {
            btn.disabled = false;
            btn.innerHTML = originalText;
        }
    }

    function updateTotals(total, discount) {
        const fmt = new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const rows = document.querySelectorAll('.summary-row.final span:last-child, .total-row.final span:last-child');
        rows.forEach(el => el.innerText = fmt.format(total));
    }

    function showToast(msg, type = 'success') {
        const toastEl = document.getElementById('liveToast');
        document.getElementById('toastMessage').innerText = msg;
        toastEl.className = `toast align-items-center text-white bg-${type} border-0`;
        const toast = new bootstrap.Toast(toastEl);
        toast.show();
    }

    // Attach Listeners
    document.getElementById('edit-form').onsubmit = handleAjaxSubmit;
    document.getElementById('return-form').onsubmit = handleAjaxSubmit;

    // --- Trigger Logic ---
    const exchangeInventoryData = <?= json_encode($inventory, JSON_UNESCAPED_UNICODE) ?>;

    document.addEventListener('click', function(e) {
        // Edit Button
        const editBtn = e.target.closest('.btn-edit-item');
        if (editBtn) {
            const d = editBtn.dataset;
            document.getElementById('edit_invoice_id').value = d.id;
            document.getElementById('edit_model_id').value = d.modelId;
            document.getElementById('edit_old_price').value = d.price;
            document.getElementById('edit_model_name').value = d.modelName;
            document.getElementById('edit_new_price').value = d.price;
            openOverlay('edit');
        }

        // Return Button
        const retBtn = e.target.closest('.btn-return-item');
        if (retBtn) {
            const d = retBtn.dataset;
            
            // Populate Return Fields
            document.getElementById('ret_model_id').value = d.modelId;
            document.getElementById('ret_model_name').innerText = d.modelName;
            
            const qtyInput = document.getElementById('ret_qty');
            qtyInput.value = 1; 
            document.getElementById('ret_max_qty').innerText = d.qty;
            // validation logic
            qtyInput.onblur = function() {
                let val = parseInt(this.value) || 0;
                let max = parseInt(d.qty) || 0;
                if(val > max) this.value = max;
                if(val < 1) this.value = 1;
            };

            document.getElementById('ret_price').value = d.price;
            document.getElementById('ret_price_display').innerText = d.price;
            document.getElementById('ret_origin_shop').value = d.shopName; // Capture Shop Name
            
            // Clear Exchange Fields
            document.getElementById('ex_search_input_real').value = '';
            document.getElementById('ex_model_id_val').value = '';
            document.getElementById('ex_price_input').value = '';
            document.getElementById('ex_search_results').style.display = 'none';

            // Reset UI
            document.getElementById('ret_type').value = 'refund';
            toggleRetType();
            
            openOverlay('return');
        }
    });

    // Exchange Search Logic
    let exSearchTimeout;
    async function handleExchangeSearch(input) {
        const query = input.value;
        const dropdown = document.getElementById('ex_search_results');
        const originShop = document.getElementById('ret_origin_shop').value || 'store';
        
        if (query.length < 1) {
            dropdown.style.display = 'none';
            return;
        }

        clearTimeout(exSearchTimeout);
        exSearchTimeout = setTimeout(async () => {
            try {
                // Search ONLY in the origin shop
                const response = await fetch(`api_search_models.php?q=${encodeURIComponent(query)}&location=${originShop}`);
                const results = await response.json();
                
                dropdown.innerHTML = '';
                if (results.length > 0) {
                    results.forEach(item => {
                        const div = document.createElement('div');
                        div.className = 'search-item';
                        div.innerHTML = `
                            <div class="d-flex align-items-center">
                                ${item.image_path ? `<img src="${item.image_path}" style="width:30px;height:30px;object-fit:cover;border-radius:4px;margin-left:5px;">` : ''}
                                <div>
                                    <div class="fw-bold">${item.name}</div>
                                    <div style="font-size:0.8rem;color:#666;">السعر: ${item.base_price} | متوفر: ${item.stock_qty}</div>
                                </div>
                            </div>
                        `;
                        div.onclick = () => selectExchangeModel(item);
                        dropdown.appendChild(div);
                    });
                    dropdown.style.display = 'block';
                } else {
                    dropdown.innerHTML = '<div class="p-2 text-muted">لا توجد نتائج في ' + originShop + '</div>';
                    dropdown.style.display = 'block';
                }
            } catch (e) {
                console.error("Search error", e);
            }
        }, 300);
    }

    function selectExchangeModel(item) {
        document.getElementById('ex_search_input_real').value = item.name;
        document.getElementById('ex_model_id_val').value = item.id;
        document.getElementById('ex_price_input').value = item.base_price;
        document.getElementById('ex_search_results').style.display = 'none';
    }

    // Close search dropdown on click outside
    document.addEventListener('click', function(e) {
        if (!e.target.closest('#ex_search_results') && e.target.id !== 'ex_search_input_real') {
            document.getElementById('ex_search_results').style.display = 'none';
        }
    });

    // Auto-Scroll Logic
    document.addEventListener("DOMContentLoaded", function() {
        const scrollPos = localStorage.getItem('scrollPos');
        if (scrollPos) {
            window.scrollTo(0, scrollPos);
            localStorage.removeItem('scrollPos');
        }
    });
    </script>
    
    <style>
        /* Overlay CSS */
        .action-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: #fff;
            z-index: 99999; /* Top level */
            display: none; /* JS toggles class 'active' */
            flex-direction: column;
            overflow-y: auto;
        }
        
        .action-overlay.active {
            display: flex;
            animation: slideUp 0.3s ease-out;
        }
        
        @keyframes slideUp {
            from { transform: translateY(100%); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        .overlay-header {
            padding: 20px 40px;
            background: #f8f9fa;
            border-bottom: 1px solid #eee;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .overlay-header h2 { margin: 0; font-weight: 800; color: #2d3436; }
        
        .btn-close-overlay {
            background: transparent;
            border: 2px solid #dfe6e9;
            padding: 10px 20px;
            border-radius: 30px;
            font-weight: bold;
            color: #636e72;
            transition: all 0.2s;
        }
        .btn-close-overlay:hover { background: #ff7675; border-color: #ff7675; color: white; }

        .overlay-content {
            padding: 40px;
            max-width: 1000px;
            margin: 0 auto;
            width: 100%;
            flex: 1;
        }

        .form-group-lg { margin-bottom: 25px; }
        .form-group-lg label { font-size: 1.1rem; font-weight: 600; color: #636e72; margin-bottom: 8px; display: block; }
        .form-control-lg, .form-select-lg { padding: 15px; font-size: 1.2rem; border-radius: 12px; }
        
        .btn-xl { padding: 15px 30px; font-size: 1.3rem; font-weight: bold; border-radius: 12px; }

        .text-warning-dark { color: #d35400; }
        
        body.modal-open { overflow: hidden; } /* Ensure body doesn't scroll behind */
    </style>
<?php include 'footer.php'; ?>

<?php else: ?>
    <!-- New Invoice Form -->
    <h1><i class="fa-solid fa-file-invoice-dollar"></i> فاتورة بيع جديدة</h1>

    <div class="card p-3">
        <form method="POST" id="invoiceForm">
            <!-- Invoice Header: Type, Client, Source -->
            <div class="row mb-3">
                <div class="col-md-3">
                    <label>البيع من (الموقع)</label>
                    <select name="sale_source" id="sale_source" class="form-control" onchange="refreshStockDisplay()" required>
                        <option value="shop1">محل عبدالملك</option>
                        <option value="shop2">محل محمد عادل</option>
                    </select>
                </div>
                
                <div class="col-md-3">
                    <label>نوع الفاتورة Invoice Type</label>
                    <div class="d-flex gap-3 mt-2">
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="invoice_type" id="type_cash" value="cash" checked onchange="toggleInvoiceType()">
                            <label class="form-check-label fw-bold text-success" for="type_cash">نقدًا (Cash)</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="invoice_type" id="type_credit" value="credit" onchange="toggleInvoiceType()">
                            <label class="form-check-label fw-bold text-danger" for="type_credit">آجل (Credit)</label>
                        </div>
                    </div>
                </div>

                <!-- Cash Client Name -->
                <div class="col-md-3" id="cash_client_div">
                    <label>اسم العميل</label>
                    <input type="text" name="client_name" class="form-control" required>
                </div>

                <!-- Credit Customer Select -->
                <div class="col-md-3" id="credit_client_div" style="display:none;">
                    <label>اختر العميل (Customer)</label>
                    <div class="d-flex gap-1">
                        <select name="customer_id" id="customer_select" class="form-control">
                            <option value="">-- اختر عميل --</option>
                            <?php foreach ($customers as $cust): ?>
                                <option value="<?= $cust['id'] ?>"><?= htmlspecialchars($cust['name']) ?> (رصيد: <?= $cust['current_balance'] ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="openAddCustomerModal()"><i class="fa-solid fa-plus"></i></button>
                    </div>
                </div>

                <div class="col-md-3">
                    <label>رقم مرجعي (اختياري)</label>
                    <input type="text" name="invoice_ref" class="form-control">
                </div>
            </div>

            <!-- Items Table -->
            <table class="table-input" id="itemsTable">
                <thead>
                    <tr>
                        <th width="35%">الموديل (بحث مباشر)</th>
                        <th width="10%">المتوفر</th>
                        <th width="10%">العدد</th>
                        <th width="15%">السعر</th>
                        <th width="20%">ملاحظة</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <!-- JS will add rows here -->
                </tbody>
            </table>

            <button type="button" class="btn btn-factory btn-sm mt-2" onclick="addRow()">+ إضافة موديل</button>

            <!-- Totals & Payment -->
            <div class="row mt-4 justify-content-end">
                <div class="col-md-4">
                    <div class="card bg-light p-3">
                        <div class="d-flex justify-content-between mb-2">
                            <span>الإجمالي Total:</span>
                            <span id="grandTotal" class="fw-bold fs-4">0</span>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span>الخصم Discount:</span>
                            <input type="text" name="discount" id="discountInput" class="form-control form-control-sm w-50" value="0" oninput="this.value = this.value.replace(/[^0-9.]/g, ''); calcTotal();">
                        </div>
                        
                        <div id="credit_payment_div" style="display:none; border-top:1px solid #ccc; padding-top:10px;">
                            <div class="d-flex justify-content-between mb-2">
                                <span class="text-success">المدفوع مقدمًا Paid:</span>
                                <input type="text" name="paid_amount" class="form-control form-control-sm w-50" value="0" oninput="this.value = this.value.replace(/[^0-9.]/g, '');">
                            </div>
                        </div>

                        <button type="submit" name="create_invoice" class="btn btn-success w-100 mt-3 fs-5">حفظ وإصدار الفاتورة</button>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <!-- Add Customer Modal -->
    <div class="modal fade" id="addCustomerModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">إضافة عميل جديد</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="newCustomerForm">
                        <div class="mb-3">
                            <label>اسم العميل</label>
                            <input type="text" name="new_cust_name" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label>رقم الهاتف</label>
                            <input type="text" name="new_cust_phone" class="form-control">
                        </div>
                        <!-- We can handle this via simple AJAX later -->
                        <button type="button" class="btn btn-primary w-100" onclick="saveNewCustomer()">حفظ</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Invoices & Search -->
    <div class="card p-3 mt-4">
        <h3><i class="fa-solid fa-search"></i> البحث في الفواتير</h3>
        <form method="GET" class="row align-items-end mb-3">
            <div class="col-md-4">
                <label>رقم الفاتورة (المرجع)</label>
                <input type="text" name="filter_ref" class="form-control" value="<?= isset($_GET['filter_ref']) ? htmlspecialchars($_GET['filter_ref']) : '' ?>" placeholder="رقم الفاتورة...">
            </div>
            <div class="col-md-4">
                <label>اسم العميل</label>
                <input type="text" name="filter_client" class="form-control" value="<?= isset($_GET['filter_client']) ? htmlspecialchars($_GET['filter_client']) : '' ?>" placeholder="اسم العميل...">
            </div>
            <div class="col-md-4">
                <button type="submit" class="btn btn-primary w-100">بحث</button>
            </div>
        </form>

        <table class="table table-bordered table-striped">
            <thead class="table-dark">
                <tr>
                    <th>رقم الفاتورة</th>
                    <th>العميل</th>
                    <th>التاريخ</th>
                    <th>الإجمالي</th>
                    <th>عرض</th>
                </tr>
            </thead>
            <tbody>
                <?php
                // Build Query
                $sql = "SELECT * FROM invoices WHERE 1=1";
                $params = [];

                if (!empty($_GET['filter_ref'])) {
                    $sql .= " AND (invoice_number LIKE ? OR id::text LIKE ?)";
                    $params[] = '%' . $_GET['filter_ref'] . '%';
                    $params[] = '%' . $_GET['filter_ref'] . '%';
                }

                if (!empty($_GET['filter_client'])) {
                    $sql .= " AND client_name LIKE ?";
                    $params[] = '%' . $_GET['filter_client'] . '%';
                }

                $sql .= " ORDER BY created_at DESC LIMIT 20";

                $stmt = $db->prepare($sql);
                $stmt->execute($params);
                $recent_invoices = $stmt->fetchAll();

                if (empty($recent_invoices)) {
                    echo "<tr><td colspan='5' class='text-center text-muted'>لا توجد فواتير مطابقة</td></tr>";
                }

                foreach ($recent_invoices as $inv): ?>
                    <tr>
                        <td>
                            <?php if ($inv['invoice_number']): ?>
                                <span class="badge bg-secondary"><?= htmlspecialchars($inv['invoice_number']) ?></span>
                            <?php else: ?>
                                <span class="text-muted">#<?= $inv['id'] ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($inv['client_name']) ?></td>
                        <td dir="ltr"><?= date('Y-m-d H:i', strtotime($inv['created_at'])) ?></td>
                        <td><?= number_format($inv['total_amount'], 2) ?></td>
                        <td>
                            <a href="sales.php?invoice=<?= $inv['id'] ?>" class="btn btn-sm btn-info text-white">
                                <i class="fa-solid fa-eye"></i>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Models Data to JS -->
    <script>
        // Data for initial load (optional, mostly relied on API now, but kept for fallback if needed)
        // const inventoryData = ...; // Not using full load anymore for search, only for stock check after selection maybe.
        // Actually we should fetch stock for the selected item via API or data attributes.
        // For simplicity, search API returns stock.

        function toggleInvoiceType() {
            const isCredit = document.getElementById('type_credit').checked;
            document.getElementById('cash_client_div').style.display = isCredit ? 'none' : 'block';
            document.querySelector('input[name="client_name"]').required = !isCredit;
            
            document.getElementById('credit_client_div').style.display = isCredit ? 'block' : 'none';
            document.getElementById('customer_select').required = isCredit;

            document.getElementById('credit_payment_div').style.display = isCredit ? 'block' : 'none';
        }

        function addRow() {
            const tbody = document.querySelector('#itemsTable tbody');
            const tr = document.createElement('tr');
            
            // Generate Unique ID for search elements
            const uniqueId = 'search_' + Math.random().toString(36).substr(2, 9);

            tr.innerHTML = `
                <td style="position:relative;">
                    <input type="text" class="form-control model-search" placeholder="ابحث عن موديل..." 
                           onkeyup="handleSearch(this)" autocomplete="off">
                    <input type="hidden" name="model_id[]" class="model-id" required>
                    <div class="search-results-dropdown" style="display:none;"></div>
                    <div class="selected-model-info mt-1 text-muted" style="font-size:0.85rem;"></div>
                </td>
                <td><span class="stock-display text-muted">-</span></td>
                <td>
                    <input type="text" name="qty[]" class="form-control qty-input" value="1" 
                        inputmode="numeric" oninput="this.value = this.value.replace(/[^0-9]/g, ''); checkStock(this);"
                        required>
                </td>
                <td>
                    <input type="text" name="price[]" class="form-control price-input" 
                        inputmode="decimal" oninput="this.value = this.value.replace(/[^0-9.]/g, ''); calcTotal();"
                        required>
                </td>
                <td>
                    <input type="text" name="note[]" class="form-control" placeholder="لون/مقاس...">
                </td>
                <td>
                    <button type="button" class="btn btn-danger btn-sm" onclick="removeRow(this)">x</button>
                </td>
            `;
            tbody.appendChild(tr);
        }

        // Live Search Logic
        let searchTimeout;
        async function handleSearch(input) {
            const query = input.value;
            const dropdown = input.parentElement.querySelector('.search-results-dropdown');
            const source = document.getElementById('sale_source').value;
            
            if (query.length < 1) {
                dropdown.style.display = 'none';
                return;
            }

            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(async () => {
                try {
                    const response = await fetch(`api_search_models.php?q=${encodeURIComponent(query)}&location=${source}`);
                    const results = await response.json();
                    
                    dropdown.innerHTML = '';
                    if (results.length > 0) {
                        results.forEach(item => {
                            const div = document.createElement('div');
                            div.className = 'search-item';
                            div.innerHTML = `
                                <div class="d-flex align-items-center">
                                    ${item.image_path ? `<img src="${item.image_path}" style="width:30px;height:30px;object-fit:cover;border-radius:4px;margin-left:5px;">` : ''}
                                    <div>
                                        <div class="fw-bold">${item.name}</div>
                                        <div style="font-size:0.8rem;color:#666;">السعر: ${item.base_price} | متوفر: ${item.stock_qty}</div>
                                    </div>
                                </div>
                            `;
                            div.onclick = () => selectModel(input, item);
                            dropdown.appendChild(div);
                        });
                        dropdown.style.display = 'block';
                    } else {
                        dropdown.innerHTML = '<div class="p-2 text-muted">لا توجد نتائج</div>';
                        dropdown.style.display = 'block';
                    }
                } catch (e) {
                    console.error("Search error", e);
                }
            }, 300); // Debounce 300ms
        }

        function selectModel(input, item) {
            const tr = input.closest('tr');
            // Set Hidden ID
            tr.querySelector('.model-id').value = item.id;
            // Set Input Value
            input.value = item.name;
            // Hide Dropdown
            input.parentElement.querySelector('.search-results-dropdown').style.display = 'none';
            // Set Price
            tr.querySelector('.price-input').value = item.base_price;
            // Store Stock Info for validation
            const stockDisplay = tr.querySelector('.stock-display');
            stockDisplay.innerHTML = `<span class="badge bg-info text-dark">${item.stock_qty}</span>`;
            
            // Save max stock data to input for validation
            tr.querySelector('.qty-input').dataset.max = item.stock_qty;
            
            calcTotal();
        }

        // Close dropdowns if clicked outside
        document.addEventListener('click', function(e) {
            if (!e.target.closest('.search-results-dropdown') && !e.target.classList.contains('model-search')) {
                document.querySelectorAll('.search-results-dropdown').forEach(el => el.style.display = 'none');
            }
        });

        function checkStock(input) {
            const max = parseInt(input.dataset.max) || 0;
            const val = parseInt(input.value) || 0;
            // Simple validation: just warn or red border
            // Note: Data is from 'store' + 'shop' combined logic in API? 
            // The API returns sum of `location = ?`. 
            // Ideally we need sum of Shop + Store. 
            // For now let's just calc totals.
            
            calcTotal();
        }

        function removeRow(btn) {
            btn.closest('tr').remove();
            calcTotal();
        }

        function calcTotal() {
            let total = 0;
            const rows = document.querySelectorAll('#itemsTable tbody tr');
            rows.forEach(row => {
                const q = parseFloat(row.querySelector('.qty-input').value) || 0;
                const p = parseFloat(row.querySelector('.price-input').value) || 0;
                total += (q * p);
            });

            const discount = parseFloat(document.getElementById('discountInput').value) || 0;
            const final = total - discount;

            document.getElementById('grandTotal').innerText = final.toLocaleString();
        }
        
        // Save New Customer
        async function saveNewCustomer() {
            const form = document.getElementById('newCustomerForm');
            const formData = new FormData(form);
            formData.append('add_new_customer', '1');
            
            // We can send to a separate handler or re-post to self. 
            // Let's create a quick API-like handler in same file or separate.
            // For now, assume we post to self and get JSON? 
            // I'll create `api_add_customer.php` quickly? No, simpler to just use fetch.
            
            try {
                // We'll create a small endpoint file for this action to be clean.
                const res = await fetch('api_customers.php', {
                    method: 'POST',
                    body: formData
                });
                const data = await res.json();
                if(data.success) {
                    // Add to dropdown
                    const sel = document.getElementById('customer_select');
                    const opt = document.createElement('option');
                    opt.value = data.id;
                    opt.text = data.name + ' (جديد)';
                    opt.selected = true;
                    sel.add(opt);
                    
                    // Close Modal
                     var myModalEl = document.getElementById('addCustomerModal');
                     var modal = bootstrap.Modal.getInstance(myModalEl);
                     modal.hide();
                } else {
                    Swal.fire('خطأ', data.message, 'error');
                }
            } catch(e) {
                Swal.fire('خطأ', 'فشل الاتصال بالخادم', 'error');
            }
        }

        function openAddCustomerModal() {
            var myModal = new bootstrap.Modal(document.getElementById('addCustomerModal'));
            myModal.show();
        }

        // Add first row
        window.onload = function() {
            addRow();
            // Also need to define bootstrap modal if not auto-init
        };

        // Re-implement refreshStockDisplay?
        // With live search, stock is fetched on search. 
        // If source changes, we might want to clear or re-validate? 
        function refreshStockDisplay() {
            // Optional: reset all rows
            document.querySelectorAll('.model-search').forEach(i => i.value = '');
            document.querySelectorAll('.model-id').forEach(i => i.value = '');
            document.querySelector('#itemsTable tbody').innerHTML = '';
            addRow();
        }
    </script>
    
    <style>
        .search-results-dropdown {
            position: absolute;
            background: #ffffff;
            border: 1px solid #ccc;
            width: 100%;
            z-index: 1000;
            max-height: 200px;
            overflow-y: auto;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            border-radius: 0 0 4px 4px;
        }
        .search-item {
            padding: 8px;
            border-bottom: 1px solid #eee;
            cursor: pointer;
            color: #000; /* Default light mode text */
        }
        .search-item:hover {
            background-color: #f8f9fa;
        }

        /* Dark Mode Support for Dropdown */
        [data-theme="dark"] .search-results-dropdown {
            background: #2c3e50; /* Dark Blue-Grey */
            border-color: #444;
        }
        [data-theme="dark"] .search-item {
            color: #ecf0f1 !important; /* Force White Text */
            border-bottom-color: #444;
        }
        [data-theme="dark"] .search-item:hover {
            background-color: #34495e;
        }
        
        /* Ensure text inside (e.g. price/stock) is also visible */
        [data-theme="dark"] .search-item .text-muted,
        [data-theme="dark"] .search-item div[style*="color:#666"] {
            color: #bdc3c7 !important;
        }
    </style>
<?php endif; ?>




    <script>
    // Restore Scroll Position and Selections if saved
    document.addEventListener("DOMContentLoaded", function() {
        const scrollPos = localStorage.getItem('scrollPos');
        if (scrollPos) {
            window.scrollTo(0, scrollPos);
            localStorage.removeItem('scrollPos');
        }

        // Sticky Shop Selection
        const saleSource = document.getElementById('sale_source');
        if (saleSource) {
            const savedShop = localStorage.getItem('selected_shop');
            if (savedShop) {
                saleSource.value = savedShop;
                // If there's a stock display refresh function, call it
                if (typeof refreshStockDisplay === 'function') refreshStockDisplay();
            }
            
            saleSource.addEventListener('change', function() {
                localStorage.setItem('selected_shop', this.value);
            });
        }

        // Force cleanup of stuck modals
        const backdrops = document.querySelectorAll('.modal-backdrop');
        if (backdrops.length > 0 && !document.querySelector('.modal.show')) {
            backdrops.forEach(bd => bd.remove());
            document.body.classList.remove('modal-open');
            document.body.style.overflow = '';
        }
    });

    // Additional safeguard: Fix body overflow when modal closes
    document.addEventListener('hidden.bs.modal', function () {
        if (!document.querySelector('.modal.show')) {
            document.body.classList.remove('modal-open');
            document.body.style.overflow = 'auto'; // Force scroll
        }
    });
    </script>
    
    <style>
        /* Failsafe to ensure body is never permanently stuck */
        body:not(.modal-open) {
            overflow: auto !important;
        }
    </style>
<?php include 'footer.php'; ?>

