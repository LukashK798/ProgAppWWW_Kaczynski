<?php
$adminLogin = 'admin';
$adminHash  = '$2y$10$vGRfy9Bxn7thhGe4rbBzY..brLnet14uRQQCj4nc6KlCw7d0IQprK';

$adminDbHost = '127.0.0.1';
$adminDbPort = '3306';
$adminDbName = 'moja_strona';
$adminDbUser = 'cms_admin';
$adminDbPass = '2525';

function PolaczenieAdmina(): PDO
{
    global $adminDbHost, $adminDbPort, $adminDbName, $adminDbUser, $adminDbPass;
    $dsn = 'mysql:host=' . $adminDbHost . ';port=' . $adminDbPort . ';dbname=' . $adminDbName . ';charset=utf8mb4';

    return new PDO($dsn, $adminDbUser, $adminDbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}