<?php

require_once __DIR__ . '/BaseRepository.php';
require_once __DIR__ . '/SmestajZaduzenje.php';

/**
 * Zaduženja za stanarinu (tabela smestaj_zaduzenja, uz podatke iz ugovora i sobe),
 * sobe i ugovori o smeštaju (dodela sobe i raskid ugovora na admin_smestaj.php).
 */
class SmestajRepository extends BaseRepository
{
    protected $table = 'smestaj_zaduzenja';

    protected function mapRow(array $row)
    {
        return new SmestajZaduzenje($row);
    }

    /**
     * Admin unosi mesečno zaduženje; rok je 20. u mesecu.
     */
    public function create(array $data)
    {
        $rok = date('Y-m-20', strtotime($data['mesec']));
        $stmt = $this->conn->prepare('INSERT INTO smestaj_zaduzenja (ugovor_id, mesec, iznos, rok_placanja) VALUES (?, ?, ?, ?)');
        $stmt->bind_param('isds', $data['ugovor_id'], $data['mesec'], $data['iznos'], $rok);
        $stmt->execute();
        return $this->conn->insert_id;
    }

    /**
     * Označava zaduženje kao plaćeno (poziva se posle uspešne transakcije).
     */
    public function update(int $id, array $data)
    {
        $stmt = $this->conn->prepare('UPDATE smestaj_zaduzenja SET placeno = 1, datum_placanja = NOW(), transakcija_id = ? WHERE id = ?');
        $stmt->bind_param('ii', $data['transakcija_id'], $id);
        return $stmt->execute();
    }

    /**
     * Sva zaduženja jednog studenta, najnovija prva: ['student_id' => 1].
     */
    public function list(array $conditions = [])
    {
        $stmt = $this->conn->prepare(
            'SELECT z.*, s.dom, s.paviljon, s.broj AS soba
             FROM smestaj_zaduzenja z
             JOIN smestaj_ugovori u ON u.id = z.ugovor_id
             JOIN sobe s ON s.id = u.soba_id
             WHERE u.student_id = ?
             ORDER BY z.mesec DESC'
        );
        $stmt->bind_param('i', $conditions['student_id']);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    /**
     * Zaduženje za karticu "Stanarina" na početnoj:
     * najstarije neplaćeno, a ako je sve plaćeno – zaduženje za tekući mesec.
     * Neplaćeno zaduženje se prikazuje i posle raskida ugovora (student ga i dalje duguje).
     * Vraća null ako student ne živi u domu i ništa ne duguje.
     */
    public function tekuceZaduzenje(int $studentId): ?SmestajZaduzenje
    {
        $stmt = $this->conn->prepare(
            'SELECT z.*, s.dom, s.paviljon, s.broj AS soba
             FROM smestaj_zaduzenja z
             JOIN smestaj_ugovori u ON u.id = z.ugovor_id
             JOIN sobe s ON s.id = u.soba_id
             WHERE u.student_id = ?
               AND (z.placeno = 0 OR (u.aktivan = 1 AND z.mesec = DATE_FORMAT(CURDATE(), \'%Y-%m-01\')))
             ORDER BY z.placeno ASC, z.mesec ASC
             LIMIT 1'
        );
        $stmt->bind_param('i', $studentId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return $row ? $this->mapRow($row) : null;
    }

    /**
     * Nazivi svih domova (za izbor "Kome se šalje" kod obaveštenja): ['Dom 1', ...]
     */
    public function domovi(): array
    {
        $result = $this->conn->query('SELECT DISTINCT dom FROM sobe ORDER BY dom');
        return array_column($result->fetch_all(MYSQLI_ASSOC), 'dom');
    }

    // =================================================================
    // Stranica Smeštaj (student)
    // =================================================================

    /**
     * Aktivan ugovor studenta sa podacima o sobi ili null ako ne živi u domu:
     * ['id', 'skolska_godina', 'mesecna_cena', 'vazi_od', 'vazi_do', 'dom', 'paviljon', 'soba', 'broj_kreveta']
     */
    public function ugovorStudenta(int $studentId): ?array
    {
        $stmt = $this->conn->prepare(
            'SELECT u.id, u.skolska_godina, u.mesecna_cena, u.vazi_od, u.vazi_do,
                    s.dom, s.paviljon, s.broj AS soba, s.broj_kreveta
             FROM smestaj_ugovori u
             JOIN sobe s ON s.id = u.soba_id
             WHERE u.student_id = ? AND u.aktivan = 1
             ORDER BY u.vazi_od DESC
             LIMIT 1'
        );
        $stmt->bind_param('i', $studentId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return $row ?: null;
    }

    /** Zaduženje samo ako pripada tom studentu (za plaćanje i potvrdu), inače null */
    public function zaduzenjeStudenta(int $studentId, int $zaduzenjeId): ?SmestajZaduzenje
    {
        $stmt = $this->conn->prepare(
            'SELECT z.*, s.dom, s.paviljon, s.broj AS soba
             FROM smestaj_zaduzenja z
             JOIN smestaj_ugovori u ON u.id = z.ugovor_id
             JOIN sobe s ON s.id = u.soba_id
             WHERE z.id = ? AND u.student_id = ?'
        );
        $stmt->bind_param('ii', $zaduzenjeId, $studentId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return $row ? $this->mapRow($row) : null;
    }

    // =================================================================
    // Admin – smeštaj (admin_smestaj.php)
    // =================================================================

    /**
     * Zaduženja za jedan mesec sa studentom i sobom, za admin tabelu.
     * Filter: ['status' => '' | 'placeno' | 'neplaceno' | 'kasni', 'dom' => 'Dom 1', 'pretraga' => 'Marko']
     */
    public function zaduzenjaZaMesec(string $mesec, array $filter = []): array
    {
        $sql = 'SELECT z.id, z.mesec, z.iznos, z.rok_placanja, z.placeno, z.datum_placanja, z.transakcija_id,
                       st.ime, st.prezime, st.broj_indeksa, k.broj_kartice,
                       s.dom, s.paviljon, s.broj AS soba
                FROM smestaj_zaduzenja z
                JOIN smestaj_ugovori u ON u.id = z.ugovor_id
                JOIN sobe s ON s.id = u.soba_id
                JOIN studenti st ON st.id = u.student_id
                JOIN kartice k ON k.student_id = st.id
                WHERE z.mesec = ?';
        $tipovi = 's';
        $vrednosti = [$mesec];

        $status = $filter['status'] ?? '';
        if ($status === 'placeno') {
            $sql .= ' AND z.placeno = 1';
        } elseif ($status === 'neplaceno') {
            $sql .= ' AND z.placeno = 0';
        } elseif ($status === 'kasni') {
            $sql .= ' AND z.placeno = 0 AND z.rok_placanja < CURDATE()';
        }

        if (($filter['dom'] ?? '') !== '') {
            $sql .= ' AND s.dom = ?';
            $tipovi .= 's';
            $vrednosti[] = $filter['dom'];
        }

        if (($filter['pretraga'] ?? '') !== '') {
            // Broj kartice se traži samo po ciframa ("0012 3456" -> "00123456"); bez cifara se ne traži po kartici
            // % i _ iz unosa se traže kao obični znaci, a ne kao džokeri u LIKE
            $tekst = '%' . addcslashes($filter['pretraga'], '\\%_') . '%';
            $cifre = preg_replace('/\D/', '', $filter['pretraga']);
            $sql .= ' AND (CONCAT(st.ime, \' \', st.prezime) LIKE ? OR st.broj_indeksa LIKE ?'
                  . ($cifre !== '' ? ' OR k.broj_kartice LIKE ?' : '') . ')';
            $tipovi .= 'ss';
            array_push($vrednosti, $tekst, $tekst);
            if ($cifre !== '') {
                $tipovi .= 's';
                $vrednosti[] = '%' . $cifre . '%';
            }
        }

        $sql .= ' ORDER BY z.placeno ASC, s.dom, s.paviljon, s.broj, st.prezime';

        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param($tipovi, ...$vrednosti);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    /**
     * Zbir za mesec: ['broj' => 24, 'placeno_broj' => 18, 'kasni_broj' => 3, 'ukupno' => 67200.0, 'naplaceno' => 50400.0]
     */
    public function zbirZaMesec(string $mesec): array
    {
        $stmt = $this->conn->prepare(
            'SELECT COUNT(*) AS broj,
                    COALESCE(SUM(placeno = 1), 0) AS placeno_broj,
                    COALESCE(SUM(placeno = 0 AND rok_placanja < CURDATE()), 0) AS kasni_broj,
                    COALESCE(SUM(iznos), 0) AS ukupno,
                    COALESCE(SUM(CASE WHEN placeno = 1 THEN iznos END), 0) AS naplaceno
             FROM smestaj_zaduzenja
             WHERE mesec = ?'
        );
        $stmt->bind_param('s', $mesec);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return [
            'broj' => (int)$row['broj'],
            'placeno_broj' => (int)$row['placeno_broj'],
            'kasni_broj' => (int)$row['kasni_broj'],
            'ukupno' => (float)$row['ukupno'],
            'naplaceno' => (float)$row['naplaceno'],
        ];
    }

    // =================================================================
    // Admin – sobe i ugovori (admin_smestaj.php?deo=sobe)
    // =================================================================

    /**
     * Sve sobe po domu, paviljonu i broju, sa popunjenošću (zauzeto = broj aktivnih ugovora):
     * [['id', 'dom', 'paviljon', 'broj', 'broj_kreveta', 'zauzeto'], ...]
     */
    public function sobe(): array
    {
        $result = $this->conn->query(
            'SELECT s.id, s.dom, s.paviljon, s.broj, s.broj_kreveta, COUNT(u.id) AS zauzeto
             FROM sobe s
             LEFT JOIN smestaj_ugovori u ON u.soba_id = s.id AND u.aktivan = 1
             GROUP BY s.id, s.dom, s.paviljon, s.broj, s.broj_kreveta
             ORDER BY s.dom, s.paviljon, s.broj'
        );
        $sobe = $result->fetch_all(MYSQLI_ASSOC);
        foreach ($sobe as &$soba) {
            $soba['broj_kreveta'] = (int)$soba['broj_kreveta'];
            $soba['zauzeto'] = (int)$soba['zauzeto'];
        }
        return $sobe;
    }

    /**
     * Aktivni ugovori sa studentom, karticom i sobom, po domu i sobi:
     * [['id', 'student_id', 'ime', 'prezime', 'broj_indeksa', 'broj_kartice', 'dom', 'paviljon', 'soba',
     *   'skolska_godina', 'mesecna_cena', 'vazi_od', 'vazi_do'], ...]
     */
    public function aktivniUgovori(): array
    {
        $result = $this->conn->query(
            'SELECT u.id, u.student_id, st.ime, st.prezime, st.broj_indeksa, k.broj_kartice,
                    s.dom, s.paviljon, s.broj AS soba, u.skolska_godina, u.mesecna_cena, u.vazi_od, u.vazi_do
             FROM smestaj_ugovori u
             JOIN studenti st ON st.id = u.student_id
             LEFT JOIN kartice k ON k.student_id = st.id
             JOIN sobe s ON s.id = u.soba_id
             WHERE u.aktivan = 1
             ORDER BY s.dom, s.paviljon, s.broj, st.prezime, st.ime'
        );
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    /**
     * Studenti bez aktivnog ugovora (za dodelu sobe), po prezimenu; pretraga po imenu, indeksu ili broju kartice.
     * Vraća [['id', 'ime', 'prezime', 'broj_indeksa', 'broj_kartice', 'prebivaliste'], ...] – najviše $limit.
     */
    public function studentiBezUgovora(string $pretraga, int $limit = 10): array
    {
        $sql = 'SELECT st.id, st.ime, st.prezime, st.broj_indeksa, k.broj_kartice, st.prebivaliste
                FROM studenti st
                LEFT JOIN kartice k ON k.student_id = st.id
                WHERE NOT EXISTS (SELECT 1 FROM smestaj_ugovori u WHERE u.student_id = st.id AND u.aktivan = 1)';
        $tipovi = '';
        $vrednosti = [];

        $pretraga = trim($pretraga);
        if ($pretraga !== '') {
            // % i _ iz unosa se traže kao obični znaci; broj kartice se traži samo po ciframa
            $tekst = '%' . addcslashes($pretraga, '\\%_') . '%';
            $cifre = preg_replace('/\D/', '', $pretraga);
            $sql .= ' AND (CONCAT(st.ime, \' \', st.prezime) LIKE ? OR CONCAT(st.prezime, \' \', st.ime) LIKE ? OR st.broj_indeksa LIKE ?'
                  . ($cifre !== '' ? ' OR k.broj_kartice LIKE ?' : '') . ')';
            $tipovi .= 'sss';
            array_push($vrednosti, $tekst, $tekst, $tekst);
            if ($cifre !== '') {
                $tipovi .= 's';
                $vrednosti[] = '%' . $cifre . '%';
            }
        }

        $sql .= ' ORDER BY st.prezime, st.ime, st.id LIMIT ?';
        $tipovi .= 'i';
        $vrednosti[] = $limit;

        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param($tipovi, ...$vrednosti);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    /** Koliko studenata nema aktivan ugovor (kartica zbira na delu „Sobe i ugovori“) */
    public function brojBezUgovora(): int
    {
        $result = $this->conn->query(
            'SELECT COUNT(*) AS broj FROM studenti st
             WHERE NOT EXISTS (SELECT 1 FROM smestaj_ugovori u WHERE u.student_id = st.id AND u.aktivan = 1)'
        );
        return (int)$result->fetch_assoc()['broj'];
    }

    /** Jedan student za formu dodele: ['id', 'ime', 'prezime', 'broj_indeksa', 'broj_kartice', 'ima_ugovor'] ili null */
    public function studentZaDodelu(int $studentId): ?array
    {
        $stmt = $this->conn->prepare(
            'SELECT st.id, st.ime, st.prezime, st.broj_indeksa, k.broj_kartice,
                    EXISTS(SELECT 1 FROM smestaj_ugovori u WHERE u.student_id = st.id AND u.aktivan = 1) AS ima_ugovor
             FROM studenti st
             LEFT JOIN kartice k ON k.student_id = st.id
             WHERE st.id = ?'
        );
        $stmt->bind_param('i', $studentId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return $row ?: null;
    }

    /** Mesečna cena iz poslednjeg ugovora (predlog u formi za dodelu) ili null kad ugovora nema */
    public function poslednjaMesecnaCena(): ?float
    {
        $row = $this->conn->query('SELECT mesecna_cena FROM smestaj_ugovori ORDER BY id DESC LIMIT 1')->fetch_assoc();
        return $row ? (float)$row['mesecna_cena'] : null;
    }

    /**
     * Dodela sobe: novi aktivan ugovor. $podaci: ['student_id', 'soba_id', 'skolska_godina', 'mesecna_cena', 'vazi_od', 'vazi_do']
     * (format i opsezi su provereni na stranici).
     *
     * U jednoj transakciji baze, redom zaključava red studenta pa red sobe (SELECT … FOR UPDATE) i tek onda proverava:
     * student nema drugi aktivan ugovor, soba ima slobodan krevet. Tako dva administratora u isto vreme
     * ne mogu da popune isti poslednji krevet niti da istom studentu daju dve sobe.
     *
     * Vraća ['ugovor_id', 'student' => 'Ime Prezime (indeks)', 'soba' => 'Dom 1 · A 110'].
     * Baca RuntimeException sa porukom za administratora.
     */
    public function dodeliSobu(array $podaci): array
    {
        $studentId = (int)$podaci['student_id'];
        $sobaId = (int)$podaci['soba_id'];

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare('SELECT ime, prezime, broj_indeksa FROM studenti WHERE id = ? FOR UPDATE');
            $stmt->bind_param('i', $studentId);
            $stmt->execute();
            $student = $stmt->get_result()->fetch_assoc();
            if (!$student) {
                throw new RuntimeException('Student ne postoji.');
            }

            $stmt = $this->conn->prepare('SELECT dom, paviljon, broj, broj_kreveta FROM sobe WHERE id = ? FOR UPDATE');
            $stmt->bind_param('i', $sobaId);
            $stmt->execute();
            $soba = $stmt->get_result()->fetch_assoc();
            if (!$soba) {
                throw new RuntimeException('Soba ne postoji.');
            }
            $opisSobe = $soba['dom'] . ' · ' . $soba['paviljon'] . ' ' . $soba['broj'];
            $opisStudenta = $student['ime'] . ' ' . $student['prezime'] . ' (' . $student['broj_indeksa'] . ')';

            $stmt = $this->conn->prepare('SELECT COUNT(*) AS broj FROM smestaj_ugovori WHERE student_id = ? AND aktivan = 1');
            $stmt->bind_param('i', $studentId);
            $stmt->execute();
            if ((int)$stmt->get_result()->fetch_assoc()['broj'] > 0) {
                throw new RuntimeException($opisStudenta . ' već ima aktivan ugovor – prvo ga raskini.');
            }

            $stmt = $this->conn->prepare('SELECT COUNT(*) AS broj FROM smestaj_ugovori WHERE soba_id = ? AND aktivan = 1');
            $stmt->bind_param('i', $sobaId);
            $stmt->execute();
            if ((int)$stmt->get_result()->fetch_assoc()['broj'] >= (int)$soba['broj_kreveta']) {
                throw new RuntimeException('Soba ' . $opisSobe . ' je popunjena (' . (int)$soba['broj_kreveta'] . ' od '
                    . (int)$soba['broj_kreveta'] . ' kreveta). Izaberi drugu sobu.');
            }

            $stmt = $this->conn->prepare(
                'INSERT INTO smestaj_ugovori (student_id, soba_id, skolska_godina, mesecna_cena, vazi_od, vazi_do, aktivan)
                 VALUES (?, ?, ?, ?, ?, ?, 1)'
            );
            $stmt->bind_param('iisdss', $studentId, $sobaId, $podaci['skolska_godina'], $podaci['mesecna_cena'],
                $podaci['vazi_od'], $podaci['vazi_do']);
            $stmt->execute();
            $ugovorId = $this->conn->insert_id;

            $this->conn->commit();
            return ['ugovor_id' => $ugovorId, 'student' => $opisStudenta, 'soba' => $opisSobe];
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /**
     * Raskid ugovora: aktivan = 0, važi do = danas. Neplaćena zaduženja za tekući i ranije mesece ostaju
     * (student ih i dalje duguje), a neplaćena zaduženja za buduće mesece se brišu. Plaćena zaduženja se ne diraju.
     * Sve u jednoj transakciji, sa zaključanim redom ugovora.
     *
     * Vraća ['student' => 'Ime Prezime (indeks)', 'soba' => 'Dom 1 · A 214', 'obrisano' => 1].
     * Baca RuntimeException kad ugovor ne postoji ili je već raskinut.
     */
    public function raskiniUgovor(int $ugovorId): array
    {
        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare(
                'SELECT u.aktivan, st.ime, st.prezime, st.broj_indeksa, s.dom, s.paviljon, s.broj
                 FROM smestaj_ugovori u
                 JOIN studenti st ON st.id = u.student_id
                 JOIN sobe s ON s.id = u.soba_id
                 WHERE u.id = ? FOR UPDATE'
            );
            $stmt->bind_param('i', $ugovorId);
            $stmt->execute();
            $ugovor = $stmt->get_result()->fetch_assoc();
            if (!$ugovor || !(int)$ugovor['aktivan']) {
                throw new RuntimeException('Ugovor ne postoji ili je već raskinut.');
            }

            $stmt = $this->conn->prepare('UPDATE smestaj_ugovori SET aktivan = 0, vazi_do = CURDATE() WHERE id = ?');
            $stmt->bind_param('i', $ugovorId);
            $stmt->execute();

            $stmt = $this->conn->prepare(
                'DELETE FROM smestaj_zaduzenja
                 WHERE ugovor_id = ? AND placeno = 0 AND mesec > DATE_FORMAT(CURDATE(), \'%Y-%m-01\')'
            );
            $stmt->bind_param('i', $ugovorId);
            $stmt->execute();
            $obrisano = $stmt->affected_rows;

            $this->conn->commit();
            return [
                'student' => $ugovor['ime'] . ' ' . $ugovor['prezime'] . ' (' . $ugovor['broj_indeksa'] . ')',
                'soba' => $ugovor['dom'] . ' · ' . $ugovor['paviljon'] . ' ' . $ugovor['broj'],
                'obrisano' => $obrisano,
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /**
     * Pravi zaduženja za mesec svim aktivnim ugovorima koji važe u tom mesecu
     * (iznos = mesečna cena iz ugovora, rok 20. u mesecu). Ugovori koji već imaju
     * zaduženje za taj mesec se preskaču. Vraća broj novih zaduženja.
     */
    public function napraviZaduzenja(string $mesec): int
    {
        $stmt = $this->conn->prepare(
            'INSERT INTO smestaj_zaduzenja (ugovor_id, mesec, iznos, rok_placanja)
             SELECT u.id, ?, u.mesecna_cena, DATE_FORMAT(?, \'%Y-%m-20\')
             FROM smestaj_ugovori u
             WHERE u.aktivan = 1 AND u.vazi_od <= LAST_DAY(?) AND u.vazi_do >= ?
               AND NOT EXISTS (SELECT 1 FROM smestaj_zaduzenja z WHERE z.ugovor_id = u.id AND z.mesec = ?)'
        );
        $stmt->bind_param('sssss', $mesec, $mesec, $mesec, $mesec, $mesec);
        $stmt->execute();
        return $stmt->affected_rows;
    }
}
