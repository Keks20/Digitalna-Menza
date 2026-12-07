<?php
/**
 * Odjava zaposlenog (administrator ili kasir) i povratak na administratorsku prijavu.
 */
require_once __DIR__ . '/src/AdminAuth.php';
require_once __DIR__ . '/src/AdminRepository.php';
require_once __DIR__ . '/src/AdminDnevnikRepository.php';

$adminAuth = new AdminAuth();

// Odjava se upisuje u dnevnik akcija (i kad je zaposleni u međuvremenu odjavljen zbog neaktivnosti)
$odjavljeniId = $adminAuth->check() ? $adminAuth->adminId() : $adminAuth->istekaoNalogId();
$odjavljeni = $odjavljeniId !== null ? (new AdminRepository())->read($odjavljeniId) : null;
if ($odjavljeni) {
    (new AdminDnevnikRepository())->upisi($odjavljeni, 'odjava', $adminAuth->istekaoNalogId() !== null
        ? 'Odjava zbog neaktivnosti (' . BaseAuth::NEAKTIVNOST_MIN . ' min).' : 'Odjava.');
}

$adminAuth->logout();
header('Location: admin_login.php');
exit;
