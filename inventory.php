<?php 
require_once 'db.php';
require_once 'auth.php';

// Handle Add Ready-Made Items
if (isset($_POST['add_ready_made'])) {
    if (!hasPermission('inventory.move')) {
        $_SESSION['msg'] = ['type' => 'error', 'title' => 'خطأ', 'text' => 'ليس لديك صلاحية لإضافة بضاعة'];
    } else {
        $model_id = $_POST['rm_model_id'];
        $location = $_POST['rm_location'];
        $qty = (int) $_POST['rm_quantity'];
        $cost = 0;

        if ($qty > 0) {
            $model_name = $db->query("SELECT name FROM models WHERE id=$model_id")->fetchColumn();
            $batch_id = time();
            $stmt = $db->prepare("INSERT INTO items (serial_number, model_id, tailor_id, location, production_cost, batch_id) VALUES (?, ?, NULL, ?, ?, ?)");

            for ($i = 0; $i < $qty; $i++) {
                $prefix = mb_strtoupper(mb_substr($model_name, 0, 3, "UTF-8"), "UTF-8");
                $serial = 'RM-' . $prefix . '-' . rand(1000, 9999) . '-' . $batch_id . '-' . $i;
                $stmt->execute([$serial, $model_id, $location, $cost, $batch_id]);
            }
            $_SESSION['msg'] = ['type' => 'success', 'title' => 'تم بنجاح', 'text' => "تم إضافة $qty قطعة جاهزة إلى $location بنجاح."];
        }
    }
    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

// Handle Move Action
if (isset($_POST['move_items'])) {
    if (!hasPermission('inventory.move')) {
        $_SESSION['msg'] = ['type' => 'error', 'title' => 'خطأ', 'text' => 'ليس لديك صلاحية لنقل المخزون'];
    } else {
        $model_id = $_POST['model_id'];
        $from_loc = $_POST['from_loc'];
        $to_loc = $_POST['to_loc'];
        $qty = (int) $_POST['quantity'];
        
        $sql = "SELECT id FROM items WHERE model_id = ? AND location = ? AND sold_date IS NULL LIMIT ?";
        $stmt = $db->prepare($sql);
        $stmt->execute([$model_id, $from_loc, $qty]);
        $items_to_move = $stmt->fetchAll(PDO::FETCH_COLUMN);

        if (count($items_to_move) < $qty) {
            $available = count($items_to_move);
            $_SESSION['msg'] = ['type' => 'warning', 'title' => 'خطأ', 'text' => "العدد المطلوب غير متوفر. المتوفر فقط $available قطعة."];
        } else {
            $db->beginTransaction();
            try {
                $updateStmt = $db->prepare("UPDATE items SET location = ? WHERE id = ?");
                $logStmt = $db->prepare("INSERT INTO movements (item_id, from_loc, to_loc) VALUES (?, ?, ?)");

                foreach ($items_to_move as $id) {
                    $updateStmt->execute([$to_loc, $id]);
                    $logStmt->execute([$id, $from_loc, $to_loc]);
                }
                $db->commit();
                $_SESSION['msg'] = ['type' => 'success', 'title' => 'تم بنجاح', 'text' => "تم نقل $qty قطعة بنجاح"];
            } catch (Exception $e) {
                $db->rollBack();
                $_SESSION['msg'] = ['type' => 'error', 'title' => 'خطأ', 'text' => 'حدث خطأ أثناء النقل'];
            }
        }
    }
    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

function getPageTitle() { return "إدارة المخزون والتوزيع"; }
include 'header.php'; 
?>
<?php checkPermission('inventory.view'); ?>

<?php
// Display Session Message if exists
if (isset($_SESSION['msg'])) {
    $msg = $_SESSION['msg'];
    echo "<script>Swal.fire('{$msg['title']}', '{$msg['text']}', '{$msg['type']}');</script>";
    unset($_SESSION['msg']);
}

// Handle Search
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$where_clause = "";
$params = [];

if (!empty($search_query)) {
    $where_clause = "WHERE m.name LIKE ?";
    $params[] = "%$search_query%";
}

// Fetch Inventory Data
$sql = "
    SELECT 
        m.name as model_name, m.id as model_id,
        COUNT(i.id) as total_produced,
        SUM(CASE WHEN i.location = 'sold' THEN 1 ELSE 0 END) as total_sold,
        SUM(CASE WHEN i.location IN ('shop1', 'shop2', 'store') THEN 1 ELSE 0 END) as remaining_total,
        SUM(CASE WHEN i.location = 'shop1' THEN 1 ELSE 0 END) as shop1_count,
        SUM(CASE WHEN i.location = 'shop2' THEN 1 ELSE 0 END) as shop2_count,
        SUM(CASE WHEN i.location = 'store' THEN 1 ELSE 0 END) as store_count
    FROM models m
    LEFT JOIN items i ON m.id = i.model_id
    $where_clause
    GROUP BY m.id, m.name
    ORDER BY m.id DESC
";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$inventory = $stmt->fetchAll();

$models_list = $db->query("SELECT * FROM models ORDER BY id DESC")->fetchAll();
$loc_names = [
    'factory' => 'المعمل', 'store' => 'المخزن', 'shop1' => 'محل عبدالملك',
    'shop2' => 'محل محمد عادل', 'sold' => 'مباع', 'عميل' => 'عميل'
];
?>

<div class="row g-4">
    <!-- Transfer Controls -->
    <div class="col-lg-12">
        <div class="card-glass mb-4 border-top border-warning" style="border-top-width: 4px !important;">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h5 class="fw-bold mb-0 text-warning"><i class="fa-solid fa-truck-moving me-2"></i> إدارة التوزيع والتحويلات</h5>
                <button class="btn btn-sm btn-outline-warning" type="button" data-bs-toggle="collapse" data-bs-target="#transferForms">
                    إظهار/إخفاء النوافذ
                </button>
            </div>
            
            <div class="collapse show" id="transferForms">
                <div class="row g-4">
                    <!-- Ready Made Registration -->
                    <div class="col-md-6">
                        <div class="p-3 bg-light rounded-3 h-100">
                            <h6 class="fw-bold mb-3"><i class="fa-solid fa-plus-circle text-success me-2"></i> تسجيل بضاعة جاهزة (خارجي)</h6>
                            <form method="POST">
                                <div class="row g-2">
                                    <div class="col-8">
                                        <select name="rm_model_id" class="premium-input form-select" required>
                                            <option value="">اختر الموديل...</option>
                                            <?php foreach ($models_list as $m): ?>
                                                <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-4">
                                        <input type="number" name="rm_quantity" class="premium-input" placeholder="الكمية" value="1" min="1" required>
                                    </div>
                                    <div class="col-8">
                                        <select name="rm_location" class="premium-input form-select" required>
                                            <option value="store">المخزن الرئيسي</option>
                                            <option value="shop1">محل عبدالملك</option>
                                            <option value="shop2">محل محمد عادل</option>
                                        </select>
                                    </div>
                                    <div class="col-4">
                                        <button type="submit" name="add_ready_made" class="btn btn-premium btn-gold w-100">إضافة</button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Internal Move -->
                    <div class="col-md-6">
                        <div class="p-3 bg-light rounded-3 h-100">
                            <h6 class="fw-bold mb-3"><i class="fa-solid fa-right-left text-primary me-2"></i> نقل بين الفروع / المواقع</h6>
                            <form method="POST">
                                <input type="hidden" name="move_items" value="1">
                                <div class="row g-2">
                                    <div class="col-12">
                                        <select name="model_id" id="transfer_model_id" class="premium-input form-select" required onchange="updateAvailableStock(document.getElementById('from_loc_sel').value, this.value, 'avail_badge')">
                                            <option value="">اختر الموديل لنقله...</option>
                                            <?php foreach ($models_list as $m): ?>
                                                <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-5">
                                        <select name="from_loc" id="from_loc_sel" class="premium-input form-select" required onchange="updateAvailableStock(this.value, document.getElementById('transfer_model_id').value, 'avail_badge')">
                                            <option value="factory">المعمل</option>
                                            <option value="store" selected>المخزن</option>
                                            <option value="shop1">محل عبدالملك</option>
                                            <option value="shop2">محل محمد عادل</option>
                                        </select>
                                    </div>
                                    <div class="col-2 text-center align-self-center"><i class="fa-solid fa-arrow-left"></i></div>
                                    <div class="col-5">
                                        <select name="to_loc" class="premium-input form-select" required>
                                            <option value="shop1" selected>محل عبدالملك</option>
                                            <option value="shop2">محل محمد عادل</option>
                                            <option value="store">المخزن الرئيسي</option>
                                        </select>
                                    </div>
                                    <div class="col-8 align-self-center">
                                        <span class="badge bg-info text-dark" id="avail_badge">المتوفر بالمصدر: 0</span>
                                    </div>
                                    <div class="col-4">
                                        <div class="input-group">
                                            <input type="number" name="quantity" class="premium-input border-end-0" placeholder="العدد" value="1" min="1" required style="border-radius: 12px 0 0 12px;">
                                            <button type="submit" class="btn btn-premium btn-primary-pre" style="border-radius: 0 12px 12px 0;">نقل</button>
                                        </div>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Inventory Table -->
    <div class="col-lg-12">
        <div class="card-glass">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h5 class="fw-bold mb-0"><i class="fa-solid fa-list-check me-2 text-primary"></i> تقرير جرد المخزون والفرز</h5>
                <div class="d-flex gap-2">
                    <!-- Search Form -->
                    <form method="GET" class="d-flex gap-2" id="searchForm">
                        <div class="input-group input-group-sm" style="width: 250px;">
                            <input type="text" 
                                   name="search" 
                                   class="premium-input form-control" 
                                   placeholder="ابحث عن موديل..." 
                                   value="<?= htmlspecialchars($search_query) ?>"
                                   onkeyup="filterModelOnly(this.value)">
                            <?php if(!empty($search_query)): ?>
                                <a href="<?= $_SERVER['PHP_SELF'] ?>" class="btn btn-outline-secondary" title="مسح البحث">
                                    <i class="fa-solid fa-times"></i>
                                </a>
                            <?php endif; ?>
                            <button type="submit" class="btn btn-premium btn-primary-pre">
                                <i class="fa-solid fa-search"></i>
                            </button>
                        </div>
                        <button onclick="window.print()" class="btn btn-premium btn-primary-pre btn-sm"><i class="fa-solid fa-print"></i></button>
                    </form>
                </div>
            </div>

            <div class="table-responsive">
                <table class="premium-table" id="inventoryTable">
                    <thead>
                        <tr>
                            <th>الموديل</th>
                            <th>المتبقي الكلي</th>
                            <th>المخزن</th>
                            <th>عبدالملك</th>
                            <th>محمد عادل</th>
                            <th>إجمالي الإنتاج</th>
                            <th>إجمالي المباع</th>
                            <th class="no-print">إدارة</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(empty($inventory)): ?>
                            <tr>
                                <td colspan="8" class="text-center py-4 text-muted">
                                    <?php if(empty($search_query)): ?>
                                        لا توجد بيانات مخزون
                                    <?php else: ?>
                                        لا توجد نتائج لـ "<?= htmlspecialchars($search_query) ?>"
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($inventory as $row): ?>
                                <tr class="model-row" data-model-name="<?= htmlspecialchars(strtolower($row['model_name'])) ?>">
                                    <td class="fw-bold pt-3"><?= htmlspecialchars($row['model_name']) ?></td>
                                    <td><span class="badge-lux bg-primary text-white" style="font-size: 1rem;"><?= $row['remaining_total'] ?></span></td>
                                    <td><span class="text-secondary fw-bold"><?= $row['store_count'] ?></span></td>
                                    <td><?= $row['shop1_count'] ?></td>
                                    <td><?= $row['shop2_count'] ?></td>
                                    <td><span class="text-muted"><?= $row['total_produced'] ?></span></td>
                                    <td><span class="text-success fw-bold"><?= $row['total_sold'] ?></span></td>
                                    <td class="no-print">
                                        <button class="btn btn-sm btn-premium btn-gold" onclick="openDetailsModal(<?= $row['model_id'] ?>, '<?= htmlspecialchars($row['model_name']) ?>')">
                                            <i class="fa-solid fa-magnifying-glass-plus"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                    <tfoot class="bg-light fw-bold">
                        <tr>
                            <td>الإجماليات</td>
                            <td><?= array_sum(array_column($inventory, 'remaining_total')) ?></td>
                            <td><?= array_sum(array_column($inventory, 'store_count')) ?></td>
                            <td><?= array_sum(array_column($inventory, 'shop1_count')) ?></td>
                            <td><?= array_sum(array_column($inventory, 'shop2_count')) ?></td>
                            <td><?= array_sum(array_column($inventory, 'total_produced')) ?></td>
                            <td><?= array_sum(array_column($inventory, 'total_sold')) ?></td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            
            <?php if(!empty($search_query)): ?>
                <div class="mt-3 text-center">
                    <a href="<?= $_SERVER['PHP_SELF'] ?>" class="btn btn-outline-secondary btn-sm">
                        <i class="fa-solid fa-times me-1"></i> مسح البحث وعرض الكل
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Details Modal -->
<div class="modal fade" id="itemDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
            <div class="modal-header bg-primary text-white border-0" style="border-radius: 20px 20px 0 0;">
                <h5 class="modal-title fw-bold"><i class="fa-solid fa-info-circle me-2"></i> تفاصيل الموديل: <span id="modalModelName"></span></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div id="modalSummary" class="mb-4 d-flex flex-wrap gap-2 justify-content-center">
                    <!-- Injected via JS -->
                </div>
                
                <div class="table-responsive">
                    <table class="premium-table text-center" id="detailsTable">
                        <thead>
                            <tr>
                                <th>الموقع</th>
                                <th>الكمية المتوفرة</th>
                                <th>متوسط التكلفة</th>
                                <th>إجراءات النقل السريع / الحذف</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
let currentModelId = null;

// فلترة الموديلات فقط
function filterModelOnly(searchTerm) {
    const rows = document.querySelectorAll('.model-row');
    const term = searchTerm.toLowerCase().trim();
    
    rows.forEach(row => {
        const modelName = row.dataset.modelName;
        if (term === '' || modelName.includes(term)) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}

// إذا كان هناك بحث مسبق، طبقه عند تحميل الصفحة
window.addEventListener('DOMContentLoaded', () => {
    const searchInput = document.querySelector('input[name="search"]');
    if (searchInput && searchInput.value) {
        filterModelOnly(searchInput.value);
    }
});

async function openDetailsModal(modelId, modelName) {
    currentModelId = modelId;
    document.getElementById('modalModelName').innerText = modelName;
    const modal = new bootstrap.Modal(document.getElementById('itemDetailsModal'));
    modal.show();
    await loadItems(modelId);
}

async function loadItems(modelId) {
    const tbody = document.querySelector('#detailsTable tbody');
    tbody.innerHTML = '<tr><td colspan="4" class="py-5 text-muted"><div class="spinner-border spinner-border-sm me-2"></div> جاري تحميل البيانات...</td></tr>';
    
    try {
        const res = await fetch(`api_inventory.php?action=get_items&model_id=${modelId}`);
        const result = await res.json();
        
        if (result.success) {
            tbody.innerHTML = '';
            const summary = { store: 0, shop1: 0, shop2: 0, factory: 0, sold: 0 };
            const groups = {};

            result.data.forEach(item => {
                if(summary[item.location] !== undefined) summary[item.location]++;
                if (item.location !== 'sold') {
                    if (!groups[item.location]) groups[item.location] = { qty: 0, total_cost: 0 };
                    groups[item.location].qty++;
                    groups[item.location].total_cost += parseFloat(item.production_cost || 0);
                }
            });
            
            document.getElementById('modalSummary').innerHTML = Object.entries(summary).map(([k, v]) => {
                const colors = { store: 'bg-primary', shop1: 'bg-success', shop2: 'bg-info', factory: 'bg-warning', sold: 'bg-danger' };
                const names = { store: 'المخزن', shop1: 'عبدالملك', shop2: 'محمد عادل', factory: 'المعمل', sold: 'المباع' };
                return `<div class="badge-lux ${colors[k]} text-white border-0">${names[k]}: ${v}</div>`;
            }).join('');

            Object.keys(groups).forEach(loc => {
                const group = groups[loc];
                const avgCost = group.qty > 0 ? (group.total_cost / group.qty).toFixed(2) : 0;
                const locNames = { 'factory': 'المعمل', 'store': 'المخزن', 'shop1': 'محل عبدالملك', 'shop2': 'محل محمد عادل' };
                
                const row = document.createElement('tr');
                row.innerHTML = `
                    <td class="align-middle fw-bold">${locNames[loc] || loc}</td>
                    <td class="align-middle"><span class="badge rounded-pill bg-light text-primary px-3 border" style="font-size:1.1rem;">${group.qty}</span></td>
                    <td class="align-middle">
                        <input type="number" class="premium-input text-center py-1" value="${avgCost}" 
                               style="width: 120px;" step="0.01"
                               onchange="batchUpdateCost(${modelId}, '${loc}', this.value)">
                    </td>
                    <td class="align-middle">
                        <div class="d-flex gap-2 justify-content-center">
                            <div class="input-group input-group-sm" style="width: 200px;">
                                <input type="number" class="form-control text-center bg-light" placeholder="الكمية" id="qty_${loc}" value="${group.qty}" max="${group.qty}">
                                <select class="form-select" id="to_${loc}">
                                    <option value="store">المخزن</option>
                                    <option value="shop1">عبدالملك</option>
                                    <option value="shop2">محمد عادل</option>
                                </select>
                                <button class="btn btn-warning" onclick="batchMove(${modelId}, '${loc}')">نقل</button>
                            </div>
                            <button class="btn btn-outline-danger btn-sm rounded-circle" onclick="batchDelete(${modelId}, '${loc}')" title="حذف الكل">
                                <i class="fa-solid fa-trash"></i>
                            </button>
                        </div>
                    </td>
                `;
                tbody.appendChild(row);
            });
            
            if (Object.keys(groups).length === 0) {
                tbody.innerHTML = '<tr><td colspan="4" class="py-5 text-muted">لا يوجد بضاعة متوفرة حالياً</td></tr>';
            }
        }
    } catch (e) {
        tbody.innerHTML = '<tr><td colspan="4" class="text-danger py-5">حدث خطأ في جلب البيانات</td></tr>';
    }
}

async function batchUpdateCost(modelId, location, newCost) {
    const res = await Swal.fire({ title: 'تأكيد', text: 'تحديث التكلفة لجميع القطع؟', icon: 'question', showCancelButton: true });
    if (!res.isConfirmed) return;
    
    const formData = new FormData();
    formData.append('action', 'batch_update_items');
    formData.append('model_id', modelId);
    formData.append('from_location', location);
    formData.append('new_cost', newCost);
    
    await fetch('api_inventory.php', { method: 'POST', body: formData });
    loadItems(modelId);
}

async function batchMove(modelId, location) {
    const to = document.getElementById(`to_${location}`).value;
    const qty = document.getElementById(`qty_${location}`).value;
    if (to === location) return Swal.fire('تنبيه', 'الموقع المصدر والهدف متطابقان', 'info');
    
    const formData = new FormData();
    formData.append('action', 'batch_update_items');
    formData.append('model_id', modelId);
    formData.append('from_location', location);
    formData.append('to_location', to);
    formData.append('quantity', qty);
    
    const res = await fetch('api_inventory.php', { method: 'POST', body: formData });
    const result = await res.json();
    if (result.success) loadItems(modelId);
    else Swal.fire('خطأ', result.message, 'error');
}

async function batchDelete(modelId, location) {
    const qty = document.getElementById(`qty_${location}`).value;
    const res = await Swal.fire({ title: 'حذف عشوائي؟', text: `سيتم حذف ${qty} قطعة من هذا الموقع!`, icon: 'warning', showCancelButton: true, confirmButtonColor: '#ef4444' });
    if (!res.isConfirmed) return;
    
    const formData = new FormData();
    formData.append('action', 'batch_delete_items');
    formData.append('model_id', modelId);
    formData.append('location', location);
    formData.append('quantity', qty);
    
    const response = await fetch('api_inventory.php', { method: 'POST', body: formData });
    const result = await response.json();
    if (result.success) loadItems(modelId);
    else Swal.fire('خطأ', result.message, 'error');
}

async function updateAvailableStock(loc, modelId, badgeId) {
    if(!loc || !modelId) return;
    try {
        const res = await fetch(`api_inventory.php?action=get_items&model_id=${modelId}`);
        const result = await res.json();
        if (result.success) {
            const count = result.data.filter(i => i.location === loc).length;
            document.getElementById(badgeId).innerText = `المتوفر بالمصدر: ${count}`;
        }
    } catch(e) {}
}
</script>

<?php include 'footer.php'; ?>