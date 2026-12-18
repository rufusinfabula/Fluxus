<?php
/**
 * Più registrazioni in un solo ZIP (1.2.0).
 *
 * POST ids=1,2,3  cue=0|1  [anteprima=1]
 *
 * Con anteprima=1 risponde in JSON con quanto peserà lo ZIP, senza mandarlo:
 * la finestra di recordings.php lo mostra prima di partire. Senza, manda lo
 * ZIP, composto mentre parte (vedi includes/zip_stream.php): sul Pi non
 * resta nessun file.
 *
 * Una cartella per registrazione, "A012 Sorgente 18.12.2026 15.41/":
 *  - il file della registrazione, o i suoi segmenti;
 *  - marker.csv/.txt/.json, sempre, e l'FCPXML se si può fare;
 *  - con cue=1, cue/ con le clip dei cue pronte, "00-12-34 etichetta.mp3".
 * In cima LEGGIMI.txt dice cosa è rimasto fuori e perché.
 *
 * Restano fuori: le registrazioni in corso (il file sta ancora crescendo e la
 * lunghezza dello ZIP va fissata prima di partire), i media su un disco
 * scollegato (si mettono comunque i marker), i cue non ancora estratti o
 * scaduti, le clip dell'editor EDIT.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/zip_stream.php';
fmTimezone();
fmRequireAuth();

// Lo scaricamento può durare minuti: tenere la sessione aperta bloccherebbe
// ogni altra pagina di Fluxus nello stesso browser fino alla fine.
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fmError('Metodo non consentito', 405);
}

$ids = array_values(array_unique(array_filter(
    array_map('intval', explode(',', (string)($_POST['ids'] ?? ''))),
    fn($i) => $i > 0
)));
$conCue    = !empty($_POST['cue']);
$anteprima = !empty($_POST['anteprima']);

if (!$ids) {
    fmError('Nessuna registrazione selezionata', 400);
}

$db = fmDB();

/** Nome sicuro per un file o una cartella dello ZIP. */
function fmZipNome(string $s, int $max = 80): string {
    $s = preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', ' ', $s) ?? '';
    $s = trim(preg_replace('/\s+/u', ' ', $s) ?? '', " .");
    // Taglio per caratteri, non per byte: niente lettere accentate spezzate a
    // metà. Senza mbstring, che l'installer non chiede.
    if (preg_match('/^.{' . $max . '}/us', $s, $m)) $s = rtrim($m[0], " .");
    return $s;
}

/** Aggiunge "(2)", "(3)"… se il nome c'è già. */
function fmZipUnico(string $nome, array &$usati): string {
    $prova = $nome;
    $ext = '';
    $base = $nome;
    if (preg_match('/^(.*)(\.[A-Za-z0-9]{1,5})$/', $nome, $m)) { $base = $m[1]; $ext = $m[2]; }
    for ($n = 2; isset($usati[strtolower($prova)]); $n++) {
        $prova = $base . ' (' . $n . ')' . $ext;
    }
    $usati[strtolower($prova)] = true;
    return $prova;
}

/** True se $path è un file vero dentro una delle cartelle clip. */
function fmZipClipValida(string $path): bool {
    $real = realpath($path);
    if ($real === false || !is_file($real)) return false;
    foreach (fmClipRoots() as $root) {
        $r = realpath($root);
        if ($r !== false && str_starts_with($real, $r . '/')) return true;
    }
    return false;
}

$tz = new DateTimeZone(fmTimezone());
$zip = new FmZipStream();
$note = [];
$cartelleUsate = [];
$incluse = 0;

$stmtRec = $db->prepare('SELECT * FROM recordings WHERE id = ?');
$stmtCue = $db->prepare("SELECT * FROM markers WHERE recording_id = ? AND type = 'cue' ORDER BY elapsed_seconds ASC");

foreach ($ids as $id) {
    $stmtRec->execute([$id]);
    $rec = $stmtRec->fetch();
    if (!$rec) continue;

    $codice = fmRecCode((int)$rec['id'], (string)$rec['media_type']);
    if ($rec['status'] === 'recording') {
        $note[] = "$codice: in corso, non inclusa.";
        continue;
    }

    try {
        $inizio = (new DateTime((string)$rec['start_time'], new DateTimeZone('UTC')))->setTimezone($tz);
        $quando = $inizio->format('d.m.Y H.i');
    } catch (Exception $e) {
        $quando = '';
    }
    $cartella = fmZipUnico(fmZipNome(trim("$codice {$rec['source_name']} $quando"), 100), $cartelleUsate) . '/';
    $usati = [];
    $incluse++;

    // Media: file singolo e/o segmenti, come in recording.php.
    $offline = fmRecordingVolumeOffline($rec);
    if ($rec['media_type'] === 'clock') {
        // Una CLOCK senza audio caricato non ha file: solo marker.
    } elseif ($offline) {
        $note[] = "$codice: il disco con la registrazione non è collegato, ci sono solo i marker.";
    } else {
        $ext = $rec['media_type'] === 'video' ? 'mp4' : 'mp3';
        $dir = rtrim((string)$rec['output_dir'], '/');
        $file = [];
        $singolo = $dir . '/' . $rec['filename_base'] . '.' . $ext;
        if (is_file($singolo)) $file[] = $singolo;
        $parti = glob($dir . '/' . $rec['filename_base'] . '_[0-9][0-9][0-9].' . $ext) ?: [];
        sort($parti);
        $file = array_merge($file, $parti);
        if (!$file) {
            $note[] = "$codice: file della registrazione non trovato.";
        }
        foreach ($file as $f) {
            $zip->aggiungiFile($cartella . fmZipUnico(basename($f), $usati), $f);
        }
    }

    // Marker: sempre. Sono piccoli e stanno sul volume interno.
    foreach (fmGenerateMarkersFiles((int)$rec['id']) as $fmt => $path) {
        if (is_file($path)) {
            $zip->aggiungiFile($cartella . fmZipUnico('marker.' . $fmt, $usati), $path);
        }
    }
    // FCPXML: lancia ffprobe su ogni file, quindi solo nello scaricamento vero.
    if (!$anteprima && !$offline && in_array($rec['media_type'], ['audio', 'video'], true)) {
        $fcp = fmGenerateFCPXML((int)$rec['id']);
        if ($fcp && is_file($fcp)) {
            $zip->aggiungiFile($cartella . fmZipUnico(basename($fcp), $usati), $fcp);
        }
    }

    if (!$conCue) continue;

    $stmtCue->execute([$id]);
    $nonPronti = 0;
    $clipDir = fmRecordingClipsDir($rec);
    foreach ($stmtCue->fetchAll() as $cue) {
        $path = $cue['clip_filename'] ? $clipDir . '/' . $cue['clip_filename'] : '';
        if ($cue['clip_status'] !== 'ready' || $path === '' || !fmZipClipValida($path)) {
            $nonPronti++;
            continue;
        }
        $ext = strtolower(pathinfo($cue['clip_filename'], PATHINFO_EXTENSION));
        $ora = str_replace(':', '-', (string)($cue['elapsed_hms'] ?: fmFormatDuration((int)$cue['elapsed_seconds'])));
        $nome = fmZipNome(trim($ora . ' ' . (string)$cue['label']));
        $zip->aggiungiFile($cartella . 'cue/' . fmZipUnico($nome . '.' . $ext, $usati), $path);
    }
    if ($nonPronti) {
        $note[] = "$codice: $nonPronti cue non " . ($nonPronti === 1 ? 'pronto' : 'pronti')
                . ' (da estrarre, non riuscit' . ($nonPronti === 1 ? 'o' : 'i') . ' o scadut' . ($nonPronti === 1 ? 'o' : 'i') . ').';
    }
}

if ($incluse === 0) {
    fmError('Nessuna registrazione da scaricare: ' . ($note ? implode(' ', $note) : 'non trovate.'), 400);
}

$adesso = new DateTime('now', $tz);
$leggimi = "Fluxus " . FM_VERSION . " — scaricato il " . $adesso->format('d/m/Y \a\l\l\e H:i') . "\n"
         . "Registrazioni: $incluse" . ($conCue ? ', con i cue pronti' : '') . ".\n\n"
         . ($note ? "Rimasto fuori:\n- " . implode("\n- ", $note) . "\n" : "Tutto incluso.\n");
$zip->aggiungiTesto('LEGGIMI.txt', str_replace("\n", "\r\n", $leggimi));

if ($anteprima) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok'            => true,
        'registrazioni' => $incluse,
        'file'          => $zip->conteggio(),
        'byte'          => $zip->dimensione(),
        'dimensione'    => fmFormatBytes($zip->dimensione()),
        'note'          => $note,
    ]);
    exit;
}

set_time_limit(0);
ignore_user_abort(false);
try {
    $zip->invia('Fluxus-' . $adesso->format('Y-m-d') . '.zip');
} catch (RuntimeException $e) {
    // A metà strada le intestazioni sono già partite: si può solo smettere.
    // Lo ZIP arriva più corto di quanto annunciato e il browser lo dà per
    // non riuscito, invece di consegnare un archivio rotto senza dirlo.
    error_log('Fluxus ZIP: ' . $e->getMessage());
}
exit;
