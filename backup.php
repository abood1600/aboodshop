<?php
// backup.php
require_once 'auth.php';
require_once 'config.php';

// Only admin can backup
if (!hasPermission('admin')) {
    die("Access Denied");
}

$action = $_GET['action'] ?? 'list';

$backupDir = __DIR__ . '/backups';
if (!file_exists($backupDir)) {
    mkdir($backupDir, 0777, true);
}

if ($action === 'create') {
    $filename = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
    $filepath = $backupDir . '/' . $filename;
    
    // Command to dump database
    // Assumes pg_dump is in the system PATH. If not, you might need to specify full path within XAMPP or Postgres installation.
    // For Windows, it might be something like "C:\Program Files\PostgreSQL\16\bin\pg_dump.exe"
    // We will try generic first.
    
    // Password needs to be passed via PGPASSWORD env var for non-interactive
    putenv("PGPASSWORD=$password");
    
    // Use configured path or default to global
    $bin = isset($pg_dump_path) ? '"' . $pg_dump_path . '"' : 'pg_dump';
    $cmd = "$bin -h $host -U $user -d $dbname -f \"$filepath\"";
    
    $output = [];
    $returnVar = 0;
    exec($cmd, $output, $returnVar);
    
    if ($returnVar === 0) {
        $_SESSION['flash_message'] = "تم إنشاء النسخة الاحتياطية بنجاح: $filename";
        $_SESSION['flash_type'] = "success";
    } else {
        $_SESSION['flash_message'] = "فشل إنشاء النسخة الاحتياطية. تأكد من إعدادات pg_dump.";
        $_SESSION['flash_type'] = "danger";
    }
    
    header("Location: settings.php");
    exit;
}

if ($action === 'download' && isset($_GET['file'])) {
    $file = basename($_GET['file']);
    $filepath = $backupDir . '/' . $file;
    
    if (file_exists($filepath)) {
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="'.basename($filepath).'"');
        header('Content-Length: ' . filesize($filepath));
        readfile($filepath);
        exit;
    }
}

if ($action === 'restore' && isset($_GET['file'])) {
     $file = basename($_GET['file']);
     $filepath = $backupDir . '/' . $file;
     
     if (file_exists($filepath)) {
         // Close current connection to allow drop/create if needed, though pg_restore usually handles data.
         // For simple SQL dump, psql is used.
         
         putenv("PGPASSWORD=$password");
         $bin = isset($psql_path) ? '"' . $psql_path . '"' : 'psql';
         $cmd = "$bin -h $host -U $user -d $dbname -f \"$filepath\"";
         
         $output = [];
         $returnVar = 0;
         exec($cmd, $output, $returnVar);
         
         if ($returnVar === 0) {
             $_SESSION['flash_message'] = "تم استعادة النسخة الاحتياطية بنجاح.";
             $_SESSION['flash_type'] = "success";
         } else {
             $_SESSION['flash_message'] = "فشل الاستعادة. تفاصيل: " . implode("\n", $output);
             $_SESSION['flash_type'] = "danger";
         }
         header("Location: settings.php");
         exit;
     }
}
?>
