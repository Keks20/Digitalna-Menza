<?php
// Podrazumevana podešavanja za XAMPP (root bez lozinke).
// Za drugačije podešenu bazu: kopija ovog fajla kao config.local.php sa svojim vrednostima
// (config.local.php se ne šalje na GitHub).
return [
    'db_host' => '127.0.0.1',
    'db_name' => 'menza_db',
    'db_user' => 'root',
    'db_pass' => '',
    // Tajni ključ za potpis QR bonova (na pravom serveru obavezno drugačiji, u config.local.php)
    'qr_tajna' => 'digitalna-menza-razvoj-2026',
    // Vremenska zona za PHP i za bazu (src/Database.php) – radno vreme kase i rokovi zavise od nje
    'vremenska_zona' => 'Europe/Belgrade',
    // false: korisnik umesto PHP greške vidi stranu za greške, a greška se upisuje u PHP dnevnik (src/Greske.php).
    // true (samo u config.local.php, dok se programira): greške se ispisuju na stranici.
    'prikazi_greske' => false,
];
