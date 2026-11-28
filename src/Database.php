<?php

/**
 * Konekcija sa bazom – Singleton: u celoj aplikaciji postoji samo jedna mysqli konekcija.
 *
 * Ovde se podešava i vremenska zona, i za PHP (date(), time()) i za bazu (NOW()):
 * kasa, kupovina i rokovi (IPS, refundacija, pokušaji prijave) porede vreme iz oba izvora,
 * pa moraju da rade u istoj zoni i kad php.ini ili server baze imaju drugačije podešavanje.
 */
class Database
{
    /** Zona kad je nema u config.php */
    private const PODRAZUMEVANA_ZONA = 'Europe/Belgrade';

    private static $instance = null;
    private $conn;

    private function __construct(array $config)
    {
        date_default_timezone_set($config['vremenska_zona'] ?? self::PODRAZUMEVANA_ZONA);

        // Ukljucujemo izuzetke za mysqli greske (mysqli_sql_exception)
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $this->conn = new mysqli(
            $config['db_host'],
            $config['db_user'],
            $config['db_pass'],
            $config['db_name']
        );
        $this->conn->set_charset('utf8mb4');

        // Baza dobija isti pomak od UTC kao PHP (npr. '+01:00', leti '+02:00'); imena zona baza na XAMPP-u ne zna
        $pomak = date('P');
        $stmt = $this->conn->prepare('SET time_zone = ?');
        $stmt->bind_param('s', $pomak);
        $stmt->execute();
    }

    private function __clone()
    {
    }

    public static function getInstance(): mysqli
    {
        if (self::$instance === null) {
            $config = include __DIR__ . '/../config.php';
            self::$instance = new Database($config);
        }
        return self::$instance->conn;
    }
}
