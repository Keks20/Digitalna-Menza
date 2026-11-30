<?php

require_once __DIR__ . '/Database.php';

/**
 * Podešavanja aplikacije koja menja administrator (tabela podesavanja: kljuc → vrednost).
 *
 * Ključ je tekst, a ne broj, pa klasa ne nasleđuje BaseRepository (CrudInterface radi sa id-jem);
 * podešavanja se samo čitaju i postavljaju, ne brišu se.
 *
 * Ključevi koji se koriste:
 *   samofinansiranje_nacin   'faktor' | 'rucno'   (src/Cenovnik.php)
 *   samofinansiranje_faktor  '3', '2.5' ...
 */
class PodesavanjaRepository
{
    /** @var mysqli */
    private $conn;

    public function __construct()
    {
        $this->conn = Database::getInstance();
    }

    /** Vrednost jednog podešavanja ili $podrazumevano kad red ne postoji */
    public function procitaj(string $kljuc, ?string $podrazumevano = null): ?string
    {
        $stmt = $this->conn->prepare('SELECT vrednost FROM podesavanja WHERE kljuc = ?');
        $stmt->bind_param('s', $kljuc);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return $row ? (string)$row['vrednost'] : $podrazumevano;
    }

    /** Sva podešavanja: ['samofinansiranje_nacin' => 'faktor', ...] */
    public function sva(): array
    {
        $sva = [];
        $result = $this->conn->query('SELECT kljuc, vrednost FROM podesavanja');
        foreach ($result->fetch_all(MYSQLI_ASSOC) as $row) {
            $sva[$row['kljuc']] = (string)$row['vrednost'];
        }
        return $sva;
    }

    /** Upisuje vrednost (novi red ili izmena postojećeg) i vreme izmene */
    public function postavi(string $kljuc, string $vrednost): bool
    {
        $stmt = $this->conn->prepare(
            'INSERT INTO podesavanja (kljuc, vrednost, izmenjeno) VALUES (?, ?, NOW())
             ON DUPLICATE KEY UPDATE vrednost = VALUES(vrednost), izmenjeno = NOW()'
        );
        $stmt->bind_param('ss', $kljuc, $vrednost);
        return $stmt->execute();
    }
}
