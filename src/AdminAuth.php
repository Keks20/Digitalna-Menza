<?php

require_once __DIR__ . '/BaseAuth.php';

/**
 * Prijava zaposlenih u SC-u (administrator i kasir) korisničkim imenom i lozinkom.
 *
 * Podaci o prijavi zaposlenog čuvaju se pod drugim ključevima u sesiji nego student
 * (admin_id, admin_uloga), pa se studentska i administratorska prijava ne mešaju.
 * Ograničenje pokušaja prijave i odjava posle neaktivnosti su nasleđeni iz BaseAuth.
 */
class AdminAuth extends BaseAuth
{
    /** Gde svaka uloga ide posle prijave */
    public const POCETNA_ZA_ULOGU = [
        'admin' => 'admin_pocetna.php',
        'kasir' => 'kasir_bonovi.php',
    ];

    /**
     * Zašto poslednja prijava nije uspela (za dnevnik akcija): null posle uspešne prijave, inače
     * ['razlog' => 'pauza' | 'nepostoji' | 'lozinka', 'admin_id' => id naloga ili null, 'pauza_posle' => bool]
     * pauza_posle = posle ovog pokušaja prijava za taj nalog / adresu je zaustavljena zbog previše pogrešnih pokušaja.
     */
    private ?array $neuspeh = null;

    /** Id zaposlenog koji je upravo odjavljen zbog neaktivnosti (za dnevnik akcija) */
    private ?int $istekaoNalogId = null;

    protected function kljucAktivnosti(): string
    {
        return 'admin_aktivnost';
    }

    protected function vrstaPrijave(): string
    {
        return 'zaposleni';
    }

    public function login(string $korisnickoIme, string $lozinka): bool
    {
        $korisnickoIme = mb_substr(mb_strtolower(trim($korisnickoIme)), 0, 50);

        // Previše pogrešnih pokušaja za ovo ime ili sa ove adrese -> pauza
        if ($this->prijavaNaPauzi($korisnickoIme)) {
            $this->neuspeh = ['razlog' => 'pauza', 'admin_id' => null, 'pauza_posle' => true];
            return false;
        }

        $stmt = $this->conn->prepare('SELECT id, lozinka_hash, ime_prezime, uloga FROM admini WHERE korisnicko_ime = ? LIMIT 1');
        $stmt->bind_param('s', $korisnickoIme);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        // Ista poruka za nepostojeće ime i pogrešnu lozinku
        if (!$row || !password_verify($lozinka, $row['lozinka_hash'])) {
            $this->neuspelaPrijava($korisnickoIme, 'Pogrešno korisničko ime ili lozinka.');
            $this->neuspeh = [
                'razlog' => $row ? 'lozinka' : 'nepostoji',
                'admin_id' => $row ? (int)$row['id'] : null,
                'pauza_posle' => (new PokusajiPrijave())->pauzaSekundi($this->vrstaPrijave(), $korisnickoIme, $this->adresaKlijenta()) > 0,
            ];
            return false;
        }

        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int)$row['id'];
        $_SESSION['admin_uloga'] = $row['uloga'];
        $_SESSION['admin_ime'] = $row['ime_prezime'];
        $this->uspesnaPrijava($korisnickoIme);
        $this->neuspeh = null;
        return true;
    }

    /** Razlog poslednje neuspele prijave (vidi $neuspeh) */
    public function neuspeh(): ?array
    {
        return $this->neuspeh;
    }

    /** Pamti ko je odjavljen zbog neaktivnosti, da bi se to upisalo u dnevnik */
    protected function aktivnaSesija(): bool
    {
        $id = (int)($_SESSION['admin_id'] ?? 0);
        $aktivna = parent::aktivnaSesija();
        if (!$aktivna && $id > 0) {
            $this->istekaoNalogId = $id;
        }
        return $aktivna;
    }

    /** Id zaposlenog koji je u ovom zahtevu odjavljen zbog neaktivnosti, ili null */
    public function istekaoNalogId(): ?int
    {
        return $this->istekaoNalogId;
    }

    /**
     * Odjavljuje samo zaposlenog – ako je u istom pregledaču prijavljen i student, on ostaje.
     */
    public function logout(): void
    {
        unset($_SESSION['admin_id'], $_SESSION['admin_uloga'], $_SESSION['admin_ime'],
            $_SESSION[$this->kljucAktivnosti()]);
        session_regenerate_id(true);
    }

    /** Prijavljen je i nije predugo neaktivan (posle NEAKTIVNOST_MIN minuta sledi odjava) */
    public function check(): bool
    {
        return !empty($_SESSION['admin_id']) && $this->aktivnaSesija();
    }

    public function adminId(): ?int
    {
        return $this->check() ? (int)$_SESSION['admin_id'] : null;
    }

    public function uloga(): ?string
    {
        return $this->check() ? $_SESSION['admin_uloga'] : null;
    }

    /** Da li prijavljeni zaposleni ima jednu od datih uloga, npr. ['admin'] ili ['admin', 'kasir'] */
    public function imaUlogu(array $uloge): bool
    {
        return $this->check() && in_array($this->uloga(), $uloge, true);
    }

    /** Početna stranica za ulogu prijavljenog zaposlenog */
    public function pocetnaStrana(): string
    {
        return self::POCETNA_ZA_ULOGU[$this->uloga()] ?? 'admin_login.php';
    }
}
