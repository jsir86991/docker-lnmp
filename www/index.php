<?php
// LNMP 连通性测试页（PHP 7.0 兼容）
header('Content-Type: text/html; charset=utf-8');
echo '<h1>LNMP 测试页</h1>';
echo '<p>PHP: ' . PHP_VERSION . '</p>';

foreach (array('gd', 'mysqli', 'pdo_mysql', 'redis', 'zip', 'fileinfo', 'Zend OPcache') as $ext) {
    echo '<p>' . $ext . ': ' . (extension_loaded($ext) ? 'OK' : 'MISSING') . '</p>';
}

try {
    $db = new mysqli(
        getenv('DB_HOST') ?: 'mysql',
        getenv('DB_USERNAME') ?: 'app',
        getenv('DB_PASSWORD') ?: '',
        getenv('DB_DATABASE') ?: 'app'
    );
    echo '<p>MySQL: ' . $db->server_info . '</p>';
    $db->close();
} catch (Exception $e) {
    echo '<p>MySQL: ERROR ' . htmlspecialchars($e->getMessage()) . '</p>';
}

if (class_exists('Redis')) {
    try {
        $r = new Redis();
        $r->connect(getenv('REDIS_HOST') ?: 'redis', 6379, 2);
        $r->auth(getenv('REDIS_PASSWORD') ?: '');
        echo '<p>Redis: ' . $r->ping() . '</p>';
    } catch (Exception $e) {
        echo '<p>Redis: ERROR ' . htmlspecialchars($e->getMessage()) . '</p>';
    }
}
