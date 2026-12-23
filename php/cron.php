<?php
// Eseguire ogni minuto da cron: * * * * * php /var/www/colloqui/php/cron.php
require_once __DIR__ . '/db.php';

$enabled = settingGet('auto_reset_enabled','0') === '1';
$time = settingGet('auto_reset_time','22:00');
$today = date('Y-m-d');
$last = settingGet('auto_reset_last_run','');

if ($enabled && date('H:i') >= $time && $last !== $today) {
    $pdo->exec('DELETE FROM tickets');
    $pdo->exec('VACUUM');
    settingSet('auto_reset_last_run',$today);
    echo "Reset eseguito\n";
}
