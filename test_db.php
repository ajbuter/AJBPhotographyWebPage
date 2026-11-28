<?php
require __DIR__ . '/config/db.php';
header('Content-Type: text/plain');
echo "PHP: " . PHP_VERSION . "\n";
foreach (['pdo_mysql', 'gd', 'exif', 'zip'] as $ext) {
    echo "$ext: " . (extension_loaded($ext) ? 'OK' : 'MISSING') . "\n";
}
$tables = getDb()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
echo "Tables (" . count($tables) . "): " . implode(', ', $tables) . "\n";
