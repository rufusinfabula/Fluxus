<?php
/**
 * ZIP composto mentre si invia (1.2.0).
 *
 * Perché non ZipArchive: PHP qui non ha l'estensione zip, e ZipArchive scrive
 * l'archivio intero su disco prima di poterlo mandare. Con le registrazioni
 * video vorrebbe dire decine di GB in più sul disco del Pi, e minuti di attesa
 * prima che il browser veda arrivare un byte.
 *
 * Com'è fatto lo ZIP:
 *  - i file sono "stored", non compressi: mp3 e mp4 sono già compressi, e
 *    comprimerli di nuovo costerebbe solo processore;
 *  - il CRC di un file si conosce solo dopo averlo letto: va in un "data
 *    descriptor" dopo i dati (bit 3 dei flag), così ogni file si legge una
 *    volta sola;
 *  - le dimensioni invece si conoscono prima: tutta la lunghezza dell'archivio
 *    si calcola in anticipo e va in Content-Length, così il browser mostra
 *    percentuale e tempo rimanente. Calcolo e scrittura usano lo stesso piano
 *    (piano()): se divergessero, il browser riceverebbe un archivio di
 *    lunghezza diversa da quella annunciata;
 *  - ZIP64 solo dove serve (un file, o la posizione nell'archivio, oltre i
 *    4 GB): uno ZIP piccolo resta uno ZIP classico, che apre chiunque;
 *  - nomi in UTF-8 (bit 11), così le etichette accentate dei cue restano tali.
 */

final class FmZipStream
{
    private const FLAG = 0x0808;       // bit 3: data descriptor · bit 11: nomi UTF-8
    private const LIM  = 0xFFFFFFFF;   // valore che in un campo a 32 bit dice "vedi ZIP64"
    private const SOGLIA = 0xFFFFFFFF; // da qui in su: ZIP64

    /** @var array<int, array{nome:string, file:?string, dati:?string, size:int, mtime:int}> */
    private array $voci = [];

    public function aggiungiFile(string $nome, string $percorso): void
    {
        $size = @filesize($percorso);
        if ($size === false) {
            throw new RuntimeException('File non leggibile: ' . $percorso);
        }
        $mtime = @filemtime($percorso);
        $this->voci[] = ['nome' => $nome, 'file' => $percorso, 'dati' => null,
                         'size' => (int)$size, 'mtime' => $mtime ?: time()];
    }

    public function aggiungiTesto(string $nome, string $dati, ?int $mtime = null): void
    {
        $this->voci[] = ['nome' => $nome, 'file' => null, 'dati' => $dati,
                         'size' => strlen($dati), 'mtime' => $mtime ?? time()];
    }

    public function conteggio(): int
    {
        return count($this->voci);
    }

    /** Lunghezza esatta dell'archivio, prima di scriverne un byte. */
    public function dimensione(): int
    {
        return $this->piano()['totale'];
    }

    /**
     * Il piano dell'archivio: per ogni voce dove comincia e se le serve ZIP64,
     * poi dove comincia la directory centrale, quanto è lunga, e se serve la
     * coda ZIP64. dimensione() e invia() leggono entrambi da qui.
     */
    private function piano(): array
    {
        $pos = 0;
        $centrale = 0;
        $voci = [];
        foreach ($this->voci as $v) {
            $grande = $v['size'] >= self::SOGLIA || $pos >= self::SOGLIA;
            $n = strlen($v['nome']);
            $extraC = $this->extraCentrale($v['size'], $pos);
            $voci[] = ['inizio' => $pos, 'grande' => $grande, 'extraC' => $extraC];
            $pos += 30 + $n + ($grande ? 20 : 0) + $v['size'] + ($grande ? 24 : 16);
            $centrale += 46 + $n + strlen($extraC);
        }
        $zip64 = count($this->voci) >= 0xFFFF || $pos >= self::SOGLIA || $centrale >= self::SOGLIA;
        foreach ($voci as $p) {
            $zip64 = $zip64 || $p['grande'] || $p['extraC'] !== '';
        }
        return [
            'voci'      => $voci,
            'centrale'  => $pos,
            'lCentrale' => $centrale,
            'zip64'     => $zip64,
            'totale'    => $pos + $centrale + ($zip64 ? 56 + 20 : 0) + 22,
        ];
    }

    /**
     * Manda l'archivio al browser. Va chiamato prima di qualunque altro output:
     * scrive le intestazioni HTTP e svuota i buffer di PHP.
     */
    public function invia(string $nomeZip): void
    {
        $piano = $this->piano();

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/zip');
        header('Content-Length: ' . $piano['totale']);
        header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', $nomeZip) . '"');
        header('Cache-Control: no-store');
        // nginx non deve accumulare su disco uno ZIP di molti GB prima di
        // mandarlo: senza, il browser resta fermo finché nginx non ha finito.
        header('X-Accel-Buffering: no');

        $centrale = '';
        foreach ($this->voci as $i => $v) {
            $p = $piano['voci'][$i];
            $grande = $p['grande'];
            [$ora, $data] = $this->dos($v['mtime']);

            // Voce ZIP64 in streaming: dimensioni a 0xFFFFFFFF nell'intestazione,
            // extra ZIP64 a zero, dimensioni vere a 64 bit nel descrittore.
            $extra = $grande ? pack('vvPP', 0x0001, 16, 0, 0) : '';
            $this->scrivi(pack('VvvvvvVVVvv', 0x04034b50, $grande ? 45 : 20, self::FLAG, 0,
                               $ora, $data, 0, $grande ? self::LIM : 0, $grande ? self::LIM : 0,
                               strlen($v['nome']), strlen($extra)) . $v['nome'] . $extra);

            $crc = hash_init('crc32b');
            if ($v['file'] !== null) {
                $this->scriviFile($v['file'], $v['size'], $crc);
            } else {
                hash_update($crc, $v['dati']);
                $this->scrivi($v['dati']);
            }
            $crcVal = unpack('N', hash_final($crc, true))[1];

            $this->scrivi($grande
                ? pack('VVPP', 0x08074b50, $crcVal, $v['size'], $v['size'])
                : pack('VVVV', 0x08074b50, $crcVal, $v['size'], $v['size']));

            $sizeC = $this->c32($v['size']);
            $offC  = $this->c32($p['inizio']);
            $centrale .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 0x033F,
                              $p['extraC'] !== '' ? 45 : 20, self::FLAG, 0, $ora, $data,
                              $crcVal, $sizeC, $sizeC, strlen($v['nome']), strlen($p['extraC']),
                              0, 0, 0, 0100644 << 16, $offC)
                       . $v['nome'] . $p['extraC'];
        }

        $this->scrivi($centrale);
        $n = count($this->voci);
        if ($piano['zip64']) {
            $fine64 = $piano['centrale'] + $piano['lCentrale'];
            $this->scrivi(pack('VPvvVVPPPP', 0x06064b50, 44, 45, 45, 0, 0,
                               $n, $n, $piano['lCentrale'], $piano['centrale']));
            $this->scrivi(pack('VVPV', 0x07064b50, 0, $fine64, 1));
        }
        $this->scrivi(pack('VvvvvVVv', 0x06054b50, 0, 0, min($n, 0xFFFF), min($n, 0xFFFF),
                           $this->c32($piano['lCentrale']), $this->c32($piano['centrale']), 0));
    }

    /** Copia un file nell'archivio, a pezzi da 1 MB, calcolando il CRC strada facendo. */
    private function scriviFile(string $percorso, int $size, $crc): void
    {
        $f = @fopen($percorso, 'rb');
        if ($f === false) {
            // L'archivio ha già una lunghezza annunciata: non si può saltare un
            // file a metà. Fermarsi lascia uno ZIP troncato, che il browser
            // segnala come scaricamento non riuscito.
            throw new RuntimeException('File non più leggibile: ' . $percorso);
        }
        $letti = 0;
        while ($letti < $size) {
            $pezzo = fread($f, min(1 << 20, $size - $letti));
            if ($pezzo === false || $pezzo === '') break;
            hash_update($crc, $pezzo);
            $letti += strlen($pezzo);
            $this->scrivi($pezzo);
            if (connection_aborted()) {
                fclose($f);
                exit;
            }
        }
        fclose($f);
        if ($letti !== $size) {
            throw new RuntimeException('File cambiato durante lo scaricamento: ' . $percorso);
        }
    }

    /** Extra ZIP64 della directory centrale: solo i campi che non entrano in 32 bit. */
    private function extraCentrale(int $size, int $offset): string
    {
        $campi = '';
        if ($size >= self::SOGLIA) $campi .= pack('PP', $size, $size);
        if ($offset >= self::SOGLIA) $campi .= pack('P', $offset);
        return $campi === '' ? '' : pack('vv', 0x0001, strlen($campi)) . $campi;
    }

    /** Valore per un campo a 32 bit: oltre la soglia, il segnaposto ZIP64. */
    private function c32(int $x): int
    {
        return $x >= self::SOGLIA ? self::LIM : $x;
    }

    /** Data e ora nel formato MS-DOS dello ZIP, in ora locale. */
    private function dos(int $ts): array
    {
        $d = getdate(max($ts, mktime(0, 0, 0, 1, 1, 1980)));
        $ora  = ($d['hours'] << 11) | ($d['minutes'] << 5) | intdiv($d['seconds'], 2);
        $data = (($d['year'] - 1980) << 9) | ($d['mon'] << 5) | $d['mday'];
        return [$ora, $data];
    }

    private function scrivi(string $b): void
    {
        echo $b;
        flush();
    }
}
