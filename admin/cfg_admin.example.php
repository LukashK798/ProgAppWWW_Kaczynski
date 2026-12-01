<?php
$adminLogin = 'UZUPELNIJ_LOGIN';
$adminHash  = 'UZUPELNIJ_SKROT_HASLA';

$adminDbHost = '127.0.0.1';
$adminDbPort = '3306';
$adminDbName = 'moja_strona';
$adminDbUser = 'UZUPELNIJ_UZYTKOWNIKA_BAZY';
$adminDbPass = 'UZUPELNIJ_HASLO_BAZY';

function PolaczenieAdmina(): PDO
{
    global $adminDbHost, $adminDbPort, $adminDbName, $adminDbUser, $adminDbPass;
    $dsn = 'mysql:host=' . $adminDbHost . ';port=' . $adminDbPort . ';dbname=' . $adminDbName . ';charset=utf8mb4';

    return new PDO($dsn, $adminDbUser, $adminDbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}