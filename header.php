<?php require_once 'db.php'; ?>
<?php require_once 'auth.php'; ?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= getMeta() ?>
    <!-- Bootstrap 5.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css?v=1.0.2">
    <!-- FontAwesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        // Immediate theme application to prevent light flash
        (function() {
            const savedTheme = localStorage.getItem('theme') || 'light';
            document.documentElement.setAttribute('data-theme', savedTheme);
        })();
    </script>
    <script src="assets/utils.js?v=1.0.2" defer></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
</head>

<body>

    <div class="main-wrapper">
        <!-- Sidebar -->
        <aside class="sidebar">
            <div class="brand">
                <i class="fa-solid fa-gem"></i>
                <span>نظام صادق المجنون</span>
            </div>

            <nav>
                <a href="index.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'index.php' ? 'active' : '' ?>">
                    <i class="fa-solid fa-gauge-high"></i> <span>الرئيسية</span>
                </a>

                <?php if (hasPermission('production.view')): ?>
                    <a href="models.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'models.php' ? 'active' : '' ?>">
                        <i class="fa-solid fa-shirt"></i> <span>الموديلات</span>
                    </a>
                    <a href="production.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'production.php' ? 'active' : '' ?>">
                        <i class="fa-solid fa-layer-group"></i> <span>الإنتاج</span>
                    </a>
                <?php endif; ?>

                <?php if (hasPermission('inventory.view')): ?>
                    <a href="inventory.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'inventory.php' ? 'active' : '' ?>">
                        <i class="fa-solid fa-boxes-stacked"></i> <span>المخزون</span>
                    </a>
                <?php endif; ?>

                <?php if (hasPermission('sales.view')): ?>
                    <a href="sales.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'sales.php' ? 'active' : '' ?>">
                        <i class="fa-solid fa-receipt"></i> <span>المبيعات</span>
                    </a>
                <?php endif; ?>

                <?php if (hasPermission('customers.view')): ?>
                    <a href="customers.php" class="nav-link <?= in_array(basename($_SERVER['PHP_SELF']), ['customers.php', 'customer_details.php']) ? 'active' : '' ?>">
                        <i class="fa-solid fa-user-tie"></i> <span>العملاء</span>
                    </a>
                <?php endif; ?>

                <a href="shops.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'shops.php' ? 'active' : '' ?>">
                    <i class="fa-solid fa-shop"></i> <span>المحلات</span>
                </a>

                <?php if (hasPermission('staff.view')): ?>
                    <a href="employees.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'employees.php' ? 'active' : '' ?>">
                        <i class="fa-solid fa-user-gear"></i> <span>الخياطين</span>
                    </a>
                    <a href="staff.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'staff.php' ? 'active' : '' ?>">
                        <i class="fa-solid fa-users"></i> <span>طاقم العمل</span>
                    </a>
                <?php endif; ?>

                <?php if (hasPermission('finance.view')): ?>
                    <a href="finance.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'finance.php' ? 'active' : '' ?>">
                        <i class="fa-solid fa-wallet"></i> <span>المالية</span>
                    </a>
                <?php endif; ?>

                <?php if (hasPermission('reports.view')): ?>
                    <a href="reports.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'reports.php' ? 'active' : '' ?>">
                        <i class="fa-solid fa-chart-pie"></i> <span>التقارير</span>
                    </a>
                <?php endif; ?>

                <div style="margin: 1rem 0; height: 1px; background: rgba(255,255,255,0.05);"></div>

                <?php if (hasPermission('admin')): ?>
                    <a href="users.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'users.php' ? 'active' : '' ?>">
                        <i class="fa-solid fa-user-shield"></i> <span>المستعملين</span>
                    </a>
                    <a href="settings.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'settings.php' ? 'active' : '' ?>">
                        <i class="fa-solid fa-sliders"></i> <span>الإعدادات</span>
                    </a>
                <?php endif; ?>

                <a href="logout.php" class="nav-link" style="color: #f87171 !important;">
                    <i class="fa-solid fa-power-off"></i> <span>تسجيل خروج</span>
                </a>
            </nav>
        </aside>

        <!-- Main Content Area -->
        <div class="content-area">
            <!-- Top Navbar -->
            <header class="top-bar">
                <div class="d-flex align-items-center gap-3">
                    <button id="sidebarToggle" class="btn btn-sm btn-light d-lg-none">
                        <i class="fa-solid fa-bars"></i>
                    </button>
                    <h5 class="mb-0 fw-bold" style="font-family: 'Tajawal', sans-serif;"><?= function_exists('getPageTitle') ? getPageTitle() : 'الرئيسية' ?></h5>
                </div>
                
                <div class="d-flex align-items-center gap-4">
                    <!-- Search -->
                    <div class="search-box d-none d-md-block" style="width: 250px;">
                        <div class="position-relative">
                            <input type="text" id="globalSearchInput" class="premium-input ps-5" placeholder="بحث سريع..." style="font-size: 0.9rem;" autocomplete="off">
                            <i class="fa-solid fa-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                            <div id="globalSearchResults" class="search-dropdown-menu"></div>
                        </div>
                    </div>

                    <!-- Theme Toggle -->
                    <button id="themeToggle" class="btn btn-light rounded-circle" style="width: 40px; height: 40px;" title="تبديل الوضع">
                        <i class="fa-solid fa-moon"></i>
                    </button>
                    
                    <!-- User Profile -->
                    <div class="user-profile d-flex align-items-center gap-3 cursor-pointer">
                        <div class="text-start d-none d-sm-block">
                            <p class="mb-0 small fw-bold text-main"><?= $_SESSION['user_name'] ?? 'مستخدم' ?></p>
                            <span class="text-muted small" style="font-size: 0.75rem;"><?= $_SESSION['user_role'] ?? 'مسؤول' ?></span>
                        </div>
                        <div class="position-relative">
                            <img src="https://ui-avatars.com/api/?name=<?= urlencode($_SESSION['user_name'] ?? 'U') ?>&background=d4af37&color=fff&size=128" class="rounded-circle shadow-sm" width="42" style="border: 2px solid #fff;">
                            <span class="position-absolute bottom-0 start-0 bg-success border border-white rounded-circle p-1"></span>
                        </div>
                    </div>
                </div>
            </header>

            <main class="content">