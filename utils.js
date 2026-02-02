/**
 * Universal table filter function
 * @param {string} inputId - ID of the search input
 * @param {string} tableId - ID of the table to filter
 */
function universalFilter(inputId, tableId) {
    const input = document.getElementById(inputId);
    const filter = input.value.toUpperCase();
    const table = document.getElementById(tableId);
    if (!table) return;
    const tr = table.getElementsByTagName("tr");

    for (let i = 1; i < tr.length; i++) {
        let visible = false;
        const tds = tr[i].getElementsByTagName("td");
        for (let j = 0; j < tds.length; j++) {
            const td = tds[j];
            if (td) {
                const txtValue = td.textContent || td.innerText;
                if (txtValue.toUpperCase().indexOf(filter) > -1) {
                    visible = true;
                    break;
                }
            }
        }
        // Handle tbody/tfoot if needed, but usually we just want to hide rows
        if (tr[i].parentNode.nodeName !== 'TFOOT') {
            tr[i].style.display = visible ? "" : "none";
        }
    }
}

/**
 * Update available stock display
 * @param {string} location 
 * @param {number} modelId 
 * @param {string} targetId 
 */
async function updateAvailableStock(location, modelId, targetId) {
    if (!modelId || !location) {
        document.getElementById(targetId).innerText = "0";
        return;
    }
    try {
        const res = await fetch(`api_inventory.php?action=get_stock&model_id=${modelId}&location=${location}`);
        const result = await res.json();
        if (result.success) {
            document.getElementById(targetId).innerText = result.count;
        }
    } catch (e) {
        console.error("Stock check failed", e);
    }
}

/**
 * AJAX Form Submission
 * @param {HTMLFormElement} form 
 * @param {Function} callback 
 */
async function submitAjaxForm(form, callback) {
    const formData = new FormData(form);
    const btn = form.querySelector('button[type="submit"]');
    const originalText = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> جاري التنفيذ...';

    try {
        const res = await fetch(form.action || window.location.href, {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const result = await res.json();
        if (callback) callback(result);
    } catch (e) {
        alert("حدث خطأ في الاتصال بالسيرفر");
    } finally {
        btn.disabled = false;
        btn.innerHTML = originalText;
    }
}

// --- Theme Management (Execute Immediately to prevent flash) ---
(function () {
    const savedTheme = localStorage.getItem('theme') || 'light';
    document.documentElement.setAttribute('data-theme', savedTheme);
})();

function updateThemeIcon(theme) {
    const themeToggle = document.getElementById('themeToggle');
    if (!themeToggle) return;
    const icon = themeToggle.querySelector('i');
    if (!icon) return;

    if (theme === 'dark') {
        icon.className = 'fa-solid fa-sun';
        icon.style.color = '#f59e0b';
    } else {
        icon.className = 'fa-solid fa-moon';
        icon.style.color = '';
    }
}

// Add simple bounce animation trigger
document.addEventListener('DOMContentLoaded', () => {
    // Re-check theme icon on load
    updateThemeIcon(localStorage.getItem('theme') || 'light');

    // Defines Keyframes for JS animation if needed, or rely on CSS
    const style = document.createElement('style');
    style.innerHTML = `
        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
    `;
    document.head.appendChild(style);

    const cards = document.querySelectorAll('.stat-card');
    cards.forEach((card, index) => {
        card.style.animation = `fadeInUp 0.5s cubic-bezier(0.4, 0, 0.2, 1) forwards ${index * 0.1}s`;
        card.style.opacity = '0';
    });

    const themeToggle = document.getElementById('themeToggle');
    if (themeToggle) {
        themeToggle.addEventListener('click', () => {
            const currentTheme = document.documentElement.getAttribute('data-theme');
            const newTheme = currentTheme === 'dark' ? 'light' : 'dark';

            document.documentElement.setAttribute('data-theme', newTheme);
            localStorage.setItem('theme', newTheme);
            updateThemeIcon(newTheme);
        });
    }

    // --- Sidebar Toggle for Mobile ---
    const sidebarToggle = document.getElementById('sidebarToggle');
    const sidebar = document.querySelector('.sidebar');

    if (sidebarToggle && sidebar) {
        // Create overlay
        const overlay = document.createElement('div');
        overlay.className = 'overlay';
        document.body.appendChild(overlay);

        sidebarToggle.addEventListener('click', (e) => {
            e.stopPropagation();
            sidebar.classList.toggle('active');
            overlay.classList.toggle('active');
        });

        overlay.addEventListener('click', () => {
            sidebar.classList.remove('active');
            overlay.classList.remove('active');
        });
    }

    // --- Global Quick Search ---
    const searchInput = document.getElementById('globalSearchInput');
    const resultsContainer = document.getElementById('globalSearchResults');

    if (searchInput && resultsContainer) {
        let debounceTimer;

        searchInput.addEventListener('input', (e) => {
            clearTimeout(debounceTimer);
            const query = e.target.value.trim();

            if (query.length < 2) {
                resultsContainer.classList.remove('show');
                resultsContainer.innerHTML = '';
                return;
            }

            debounceTimer = setTimeout(async () => {
                try {
                    resultsContainer.innerHTML = '<div class="p-3 text-center text-muted"><i class="fa-solid fa-spinner fa-spin"></i> جاري البحث...</div>';
                    resultsContainer.classList.add('show');

                    const res = await fetch(`api_search.php?q=${encodeURIComponent(query)}`);
                    const data = await res.json();

                    resultsContainer.innerHTML = '';

                    if (data.success && data.results.length > 0) {
                        const list = document.createElement('div');
                        list.className = 'list-group list-group-flush';

                        data.results.forEach(item => {
                            const a = document.createElement('a');
                            a.href = item.url;
                            a.className = 'list-group-item list-group-item-action d-flex justify-content-between align-items-center bg-transparent border-bottom p-3';

                            let icon = 'fa-circle';
                            let color = 'text-primary';
                            let imgHtml = '';

                            if (item.type === 'customer') { icon = 'fa-user'; color = 'text-info'; }
                            if (item.type === 'model') {
                                icon = 'fa-shirt';
                                color = 'text-warning';
                                if (item.img) {
                                    imgHtml = `<img src="${item.img}" class="rounded-circle me-2" style="width:30px; height:30px; object-fit:cover; border:1px solid #eee;">`;
                                }
                            }
                            if (item.type === 'invoice') { icon = 'fa-file-invoice'; color = 'text-success'; }

                            a.innerHTML = `
                                <div class="d-flex align-items-center">
                                    ${imgHtml ? imgHtml : `<i class="fa-solid ${icon} ${color} me-2" style="width:30px; text-align:center;"></i>`}
                                    <div>
                                        <div class="fw-bold text-main" style="font-size:0.95rem;">${item.label}</div>
                                        <div class="text-muted" style="font-size:0.75rem;">${item.sub}</div>
                                    </div>
                                </div>
                                <i class="fa-solid fa-chevron-left text-muted small"></i>
                            `;
                            list.appendChild(a);
                        });
                        resultsContainer.appendChild(list);
                    } else {
                        resultsContainer.innerHTML = '<div class="p-3 text-center text-muted">لا توجد نتائج</div>';
                    }
                } catch (err) {
                    console.error('Search error', err);
                    resultsContainer.classList.remove('show');
                }
            }, 300);
        });

        // Close on click outside
        document.addEventListener('click', (e) => {
            if (!searchInput.contains(e.target) && !resultsContainer.contains(e.target)) {
                resultsContainer.classList.remove('show');
            }
        });

        // Open if input has value and focused
        searchInput.addEventListener('focus', () => {
            if (searchInput.value.length >= 2) {
                resultsContainer.classList.add('show');
            }
        });
    }
});
/**
 * Global SweetAlert2 Deletion Confirmation
 * @param {HTMLFormElement|string} target - The form to submit or URL to redirect to
 * @param {string} message - Custom message (optional)
 * @returns {boolean} - Always returns false to prevent immediate browser action
 */
function confirmDelete(target, message = 'هل أنت متأكد من حذف هذا السجل؟') {
    Swal.fire({
        title: 'تأكيد العملية',
        text: message,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ef4444',
        cancelButtonColor: '#6b7280',
        confirmButtonText: 'نعم، تنفيذ',
        cancelButtonText: 'إلغاء',
        reverseButtons: true
    }).then((result) => {
        if (result.isConfirmed) {
            if (target instanceof HTMLFormElement) {
                // Find all possible submit buttons in this form
                const submitButtons = target.querySelectorAll('button[type="submit"], input[type="submit"]');

                // If we found submit buttons, we need to ensure their names are preserved
                // because form.submit() doesn't include them.
                submitButtons.forEach(btn => {
                    if (btn.name) {
                        // Create a hidden input for each submit button found
                        // (Usually there's only one in these delete forms)
                        const hidden = document.createElement('input');
                        hidden.type = 'hidden';
                        hidden.name = btn.name;
                        hidden.value = btn.value || '1';
                        target.appendChild(hidden);
                    }
                    btn.disabled = true; // Visual feedback
                });

                target.submit();
            } else if (typeof target === 'string') {
                window.location.href = target;
            }
        }
    });
    return false;
}
