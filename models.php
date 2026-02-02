<?php 
function getPageTitle() { return "إدارة الموديلات"; }
include 'header.php'; 
?>
<?php checkPermission('production.view'); ?>

<div class="row g-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-1">
            <h2 class="fw-bold mb-0 text-primary"><i class="fa-solid fa-shirt me-2"></i> إدارة الموديلات والتصاميم</h2>
            <button class="btn btn-premium btn-primary-pre" onclick="openModelModal()">
                <i class="fa-solid fa-plus me-2"></i> إضافة موديل جديد
            </button>
        </div>
        <p class="text-muted">عرض وتعديل الموديلات المتاحة في النظام.</p>
    </div>

    <!-- Search/Filter -->
    <div class="col-12">
        <div class="card-glass p-3 shadow-sm">
            <div class="row align-items-center g-2">
                <div class="col-md-9">
                    <div class="position-relative">
                        <input type="text" id="modelTableSearch" class="premium-input ps-5" placeholder="ابحث باسم الموديل أو الوصف..." onkeyup="universalFilter('modelTableSearch', 'modelsTable')">
                        <i class="fa-solid fa-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                    </div>
                </div>
                <div class="col-md-3">
                    <button class="btn btn-light w-100" onclick="loadModels()"><i class="fa-solid fa-sync me-2"></i> تحديث القائمة</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Models Table -->
    <div class="col-12">
        <div class="card-glass shadow-sm p-0 overflow-hidden">
            <div class="table-responsive">
                <table class="premium-table" id="modelsTable">
                    <thead>
                        <tr>
                            <th width="80">صورة</th>
                            <th>اسم الموديل</th>
                            <th>الوصف</th>
                            <th>السعر الأساسي</th>
                            <th class="text-center" width="150">إجراءات</th>
                        </tr>
                    </thead>
                    <tbody id="modelsListBody">
                        <!-- Content loaded via AJAX -->
                        <tr><td colspan="5" class="p-5 text-center text-muted"><i class="fa-solid fa-spinner fa-spin me-2"></i> جاري تحميل الموديلات...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Add/Edit Modal -->
<div class="modal fade" id="modelModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
            <div class="modal-header bg-primary text-white border-0" style="border-radius: 20px 20px 0 0;">
                <h5 class="modal-title fw-bold" id="modalTitle"><i class="fa-solid fa-plus-circle me-2"></i> إضافة موديل</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="modelForm">
                <div class="modal-body p-4">
                    <input type="hidden" name="id" id="modelId">
                    <input type="hidden" name="action" id="formAction" value="add">
                    <input type="hidden" name="existing_image" id="existingImage">

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">اسم الموديل</label>
                        <input type="text" name="name" id="modelName" class="premium-input" required placeholder="مثال: فستان سهرة مخمل">
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">الوصف</label>
                        <textarea name="description" id="modelDesc" class="premium-input" rows="3" placeholder="تفاصيل الموديل..."></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">السعر الأساسي (ريال)</label>
                        <input type="text" name="base_price" id="modelPrice" class="premium-input" required inputmode="decimal" oninput="this.value = this.value.replace(/[^0-9.]/g, '')" placeholder="0.00">
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">صورة الموديل</label>
                        <div class="d-flex align-items-center gap-3">
                            <div id="imagePreviewContainer" class="rounded-3 border overflow-hidden" style="width: 80px; height: 80px; background: #f8fafc; display: flex; align-items: center; justify-content: center;">
                                <i class="fa-solid fa-image text-muted fa-2x"></i>
                            </div>
                            <div class="flex-grow-1">
                                <input type="file" name="image" id="modelImage" class="form-control" accept="image/*" onchange="previewImage(this)">
                                <small class="text-muted mt-1 d-block" style="font-size: 0.75rem;">يفضل استخدام صور مربعة (1:1)</small>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 p-4 pt-0">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-premium btn-primary-pre rounded-pill px-5">حفظ الموديل</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', loadModels);

async function loadModels() {
    const tbody = document.getElementById('modelsListBody');
    try {
        const res = await fetch('api_models.php?action=list');
        const result = await res.json();
        
        if (result.success) {
            tbody.innerHTML = '';
            if (result.data.length === 0) {
                tbody.innerHTML = '<tr><td colspan="5" class="p-5 text-center text-muted">لا توجد موديلات مسجلة بعد.</td></tr>';
                return;
            }

            result.data.forEach(m => {
                const tr = document.createElement('tr');
                tr.id = `model-row-${m.id}`;
                tr.innerHTML = `
                    <td>
                        <img src="${m.image_path || 'https://ui-avatars.com/api/?name=' + encodeURIComponent(m.name) + '&background=f1f5f9&color=64748b&size=128'}" 
                             class="rounded-3 shadow-sm" width="60" height="60" style="object-fit:cover; border: 1px solid #eee;">
                    </td>
                    <td class="fw-bold text-main">${m.name}</td>
                    <td class="text-muted small">${m.description || '---'}</td>
                    <td class="fw-bold">${parseFloat(m.base_price).toLocaleString()} <small class="fw-normal text-muted">ريال</small></td>
                    <td>
                        <div class="d-flex gap-2 justify-content-center">
                            <button class="btn btn-sm btn-outline-primary rounded-circle" onclick='editModel(${JSON.stringify(m).replace(/'/g, "&apos;")})' style="width:34px; height:34px; padding:0;">
                                <i class="fa-solid fa-pen" style="font-size: 0.85rem;"></i>
                            </button>
                            <button class="btn btn-sm btn-outline-danger rounded-circle" onclick="deleteModel(${m.id})" style="width:34px; height:34px; padding:0;">
                                <i class="fa-solid fa-trash" style="font-size: 0.85rem;"></i>
                            </button>
                        </div>
                    </td>
                `;
                tbody.appendChild(tr);
            });
        }
    } catch (e) {
        tbody.innerHTML = '<tr><td colspan="5" class="p-5 text-center text-danger">حدث خطأ في تحميل البيانات.</td></tr>';
    }
}

function openModelModal() {
    document.getElementById('modelForm').reset();
    document.getElementById('modelId').value = '';
    document.getElementById('formAction').value = 'add';
    document.getElementById('modalTitle').innerText = 'إضافة موديل جديد';
    document.getElementById('imagePreviewContainer').innerHTML = '<i class="fa-solid fa-image text-muted fa-2x"></i>';
    document.getElementById('existingImage').value = '';
    
    new bootstrap.Modal(document.getElementById('modelModal')).show();
}

function editModel(m) {
    document.getElementById('modelId').value = m.id;
    document.getElementById('formAction').value = 'update';
    document.getElementById('modalTitle').innerText = 'تعديل الموديل';
    document.getElementById('modelName').value = m.name;
    document.getElementById('modelDesc').value = m.description;
    document.getElementById('modelPrice').value = m.base_price;
    document.getElementById('existingImage').value = m.image_path || '';
    
    if (m.image_path) {
        document.getElementById('imagePreviewContainer').innerHTML = `<img src="${m.image_path}" style="width:100%; height:100%; object-fit:cover;">`;
    } else {
        document.getElementById('imagePreviewContainer').innerHTML = '<i class="fa-solid fa-image text-muted fa-2x"></i>';
    }
    
    new bootstrap.Modal(document.getElementById('modelModal')).show();
}

async function deleteModel(id) {
    const confirm = await Swal.fire({
        title: 'تأكيد الحذف',
        text: 'هل أنت متأكد من حذف هذا الموديل؟ لا يمكن التراجع عن هذا الإجراء.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ef4444',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'نعم، حذف',
        cancelButtonText: 'إلغاء'
    });

    if (confirm.isConfirmed) {
        const formData = new FormData();
        formData.append('id', id);
        formData.append('action', 'delete');

        try {
            const res = await fetch('api_models.php', {
                method: 'POST',
                body: formData
            });
            const result = await res.json();
            
            if (result.success) {
                const row = document.getElementById(`model-row-${id}`);
                row.style.transition = 'all 0.5s ease';
                row.style.opacity = '0';
                row.style.transform = 'translateX(20px)';
                setTimeout(() => row.remove(), 500);
                Swal.fire('تم بنجاح', result.message, 'success');
            } else {
                Swal.fire('خطأ', result.message, 'error');
            }
        } catch (e) {
            Swal.fire('خطأ', 'حدث خطأ غير متوقع', 'error');
        }
    }
}

document.getElementById('modelForm').onsubmit = async function(e) {
    e.preventDefault();
    const btn = this.querySelector('button[type="submit"]');
    const originalText = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-2"></i> جاري الحفظ...';

    const formData = new FormData(this);

    try {
        const res = await fetch('api_models.php', {
            method: 'POST',
            body: formData
        });
        const result = await res.json();
        
        if (result.success) {
            bootstrap.Modal.getInstance(document.getElementById('modelModal')).hide();
            Swal.fire('تم بنجاح', result.message, 'success');
            loadModels();
        } else {
            Swal.fire('خطأ', result.message, 'error');
        }
    } catch (err) {
        Swal.fire('خطأ', 'حدث خطأ في الاتصال بالسيرفر', 'error');
    } finally {
        btn.disabled = false;
        btn.innerHTML = originalText;
    }
}

function previewImage(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            document.getElementById('imagePreviewContainer').innerHTML = `<img src="${e.target.result}" style="width:100%; height:100%; object-fit:cover;">`;
        };
        reader.readAsDataURL(input.files[0]);
    }
}
</script>

<style>
.fw-900 { font-weight: 900; }
.premium-table tbody tr { transition: all 0.2s; }
.premium-table tbody tr:hover { background-color: #f8fafc; }
</style>

<?php include 'footer.php'; ?>
