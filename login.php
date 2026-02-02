<?php
session_start();
$error = '';

// Default Credentials (before database setup)
// In a real scenario, these should be in the DB.
// For now, checks against DB 'settings' table or defaults to admin/admin
// Include Database Connection
require_once 'db.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = $_POST['username'];
    $password = $_POST['password'];

    $stmt = $db->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['permissions'] = $user['permissions']; // Load permissions json
        header("Location: index.php");
        exit;
    } else {
        $error = "اسم المستخدم أو كلمة المرور غير صحيحة";
    }
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تسجيل الدخول - نظام صادق المجنون</title>
    
    <!-- Bootstrap 5.3 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Custom Styles -->
    <link rel="stylesheet" href="assets/style.css">
    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    
    <style>
        body {
            background: var(--bg-body);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }
        
        .login-bg-decoration {
            position: absolute;
            top: 0; left: 0; width: 100%; height: 100%;
            background: var(--grad-primary);
            z-index: -2;
        }
        
        .login-bg-overlay {
            position: absolute;
            top: 0; left: 0; width: 100%; height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23d4af37' fill-opacity='0.05'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
            z-index: -1;
        }

        .login-card-wrapper {
            width: 100%;
            max-width: 450px;
            padding: 2rem;
            animation: fadeIn 0.8s ease-out;
        }

        .theme-toggle-fixed {
            position: absolute;
            top: 20px;
            left: 20px;
            z-index: 10;
        }
    </style>
</head>

<body>
    <!-- Backgrounds -->
    <div class="login-bg-decoration"></div>
    <div class="login-bg-overlay"></div>

    <!-- Theme Toggle -->
    <button id="themeToggle" class="btn btn-light rounded-circle theme-toggle-fixed shadow-lg" style="width: 50px; height: 50px;">
        <i class="fa-solid fa-moon"></i>
    </button>

    <div class="login-card-wrapper">
        <div class="card-glass text-center p-5 shadow-gold border-0">
            <div class="mb-4">
                <div class="d-inline-flex align-items-center justify-content-center bg-gold text-white rounded-circle shadow-lg" style="width: 80px; height: 80px; font-size: 2.5rem;">
                    <i class="fa-solid fa-gem"></i>
                </div>
            </div>
            
            <h1 class="fw-bold mb-2" style="font-family: 'Montserrat', sans-serif; letter-spacing: -1px;">Sadeq System</h1>
            <p class="text-muted mb-4 opacity-75">نظام الإدارة الفاخر</p>

            <?php if ($error): ?>
                <div class="alert alert-danger border-0 shadow-sm rounded-3 mb-4 text-start">
                    <i class="fa-solid fa-circle-exclamation me-2"></i> <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST">
                <div class="form-group mb-3 text-start">
                    <label class="form-label text-muted small fw-bold ms-1">اسم المستخدم</label>
                    <div class="position-relative">
                        <input type="text" name="username" class="premium-input ps-5" placeholder="Username" required autofocus style="border-radius: 12px; height: 50px;">
                        <i class="fa-solid fa-user position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                    </div>
                </div>

                <div class="form-group mb-4 text-start">
                    <label class="form-label text-muted small fw-bold ms-1">كلمة المرور</label>
                    <div class="position-relative">
                        <input type="password" name="password" class="premium-input ps-5" placeholder="Password" required style="border-radius: 12px; height: 50px;">
                        <i class="fa-solid fa-lock position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                    </div>
                </div>

                <button type="submit" class="btn btn-premium btn-gold w-100 py-3 fs-5 shadow-lg mb-4" style="border-radius: 12px;">
                    تسجيل الدخول <i class="fa-solid fa-arrow-left ms-2"></i>
                </button>
            </form>

            <div class="text-muted small opacity-50">
                &copy; <?= date('Y') ?> Advanced Luxury Systems by ENG : Moath
            </div>
        </div>
    </div>

    <script src="assets/utils.js"></script>
</body>
</html>