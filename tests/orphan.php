<?php
// Place an inconsistent row in the disposable database to exercise both public and admin rendering.
if (PHP_SAPI !== 'cli' || getenv('TYPECHO_SITE_URL') !== 'http://127.0.0.1:20109') exit(1);
if (getenv('TYPECHO_DB_ADAPTER') === 'Pdo_SQLite') {
    $db = new PDO('sqlite:/app/usr/diary.db');
    $prefix = 'typecho_';
} else {
    $db = new PDO('mysql:host=127.0.0.1;dbname=diary_test;charset=utf8mb4', 'diary_test', getenv('TYPECHO_DB_PASSWORD'));
    $prefix = 'qa_';
}
$db->exec("INSERT INTO {$prefix}diary_logs (movie, watched, kind, stars, note, submission, created)
           VALUES (9876543, '2022-01-01', '首看', 0, 'orphan-fixture', '00000000000000000000000000000000', 1)");
