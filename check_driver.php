<?php
echo "PDO Drivers: " . implode(", ", pdo_drivers());
if (class_exists('PDO')) {
    echo "\nPDO is installed";
}
?>
