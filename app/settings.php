<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
fmTimezone();
fmRequireAuth();

$db = fmDB();
$saved = false;
$errors = [];

// Il box Caricamenti ha un form suo, con un solo campo: non porta avanti gli
// altri valori della pagina e quindi non passa dal salvataggio generale qui
// sotto, che li vuole tutti.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['fm_form'] ?? '') === 'upload') {
    $uploadMaxMb = (int)($_POST['upload_max_mb'] ?? 0);
    if ($uploadMaxMb < 1 || $uploadMaxMb > FM_UPLOAD_CEILING_MB) {
        $errors[] = 'Il limite di caricamento deve essere tra 1 e ' . FM_UPLOAD_CEILING_MB
            . ' MB (il tetto del server per questa istanza).';
    } else {
        fmSetSetting('upload_max_mb', (string)$uploadMaxMb);
        header('Location: settings.php?saved=1#caricamenti');
        exit;
    }
}

// Il box Archiviazione non passa da qui: ordine dei volumi e destinazioni
// audio/video si salvano da soli a ogni movimento, via api/volume_order.php.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['fm_form'] ?? '') !== 'upload') {
    $nodeName = trim($_POST['node_name'] ?? '');
    $timezone = trim($_POST['timezone'] ?? 'Europe/Rome');
    $authEnabled = !empty($_POST['auth_enabled']) ? '1' : '0';
    $newPassword = $_POST['password'] ?? '';
    $cuePreRoll = (int)($_POST['cue_pre_roll'] ?? 30);
    $cuePostRoll = (int)($_POST['cue_post_roll'] ?? 90);
    $markerAutosaveSeconds = (int)($_POST['marker_autosave_seconds'] ?? 8);

    // Fluxus Connect non passa da fmSetSetting: vive in un file di sistema
    // (root:gruppo 0640) che PHP-FPM non può scrivere, vedi fmWriteConnectConf().
    // Il token è in chiaro nel form (il Pi non riceve mai connessioni
    // dall'esterno, vedi NOTE-TECNICHE.md): ogni form della pagina porta
    // avanti il valore attuale in un campo nascosto, quindi qui non serve
    // nessuna logica "vuoto = non modificare".
    $connectUrl = trim($_POST['connect_url'] ?? '');
    $connectToken = trim($_POST['connect_token'] ?? '');
    if ($connectUrl === '') $connectToken = ''; // svuotare l'URL disattiva sempre anche il token

    if ($nodeName === '') $errors[] = 'Il nome nodo è obbligatorio.';

    try {
        new DateTimeZone($timezone);
    } catch (Exception $e) {
        $errors[] = 'Timezone non valida.';
    }

    if ($authEnabled === '1' && $newPassword === '' && fmSetting('password_hash', '') === '') {
        $errors[] = 'Imposta una password per abilitare l\'autenticazione.';
    }

    if ($cuePreRoll < 0 || $cuePreRoll > 120) {
        $errors[] = 'Il pre-roll del cue deve essere tra 0 e 120 secondi (2 minuti).';
    }
    if ($cuePostRoll < 1 || $cuePostRoll > 240) {
        $errors[] = 'Il post-roll del cue deve essere tra 1 e 240 secondi (4 minuti).';
    }
    if ($markerAutosaveSeconds < 3 || $markerAutosaveSeconds > 60) {
        $errors[] = 'Il salvataggio automatico del modale deve essere tra 3 e 60 secondi.';
    }
    if ($connectUrl !== '' && !preg_match('#^https?://[A-Za-z0-9.-]+(:\d{1,5})?(/.*)?$#', $connectUrl)) {
        $errors[] = 'URL di Fluxus Connect non valido.';
    }
    if ($connectUrl !== '' && $connectToken === '') {
        $errors[] = 'Manca il token di Fluxus Connect.';
    }

    if (empty($errors) && ($connectUrl !== FM_CONNECT_URL || $connectToken !== FM_CONNECT_TOKEN)) {
        $r = fmWriteConnectConf($connectUrl, $connectToken);
        if (!$r['ok']) $errors[] = 'Fluxus Connect: ' . $r['error'];
    }

    if (empty($errors)) {
        fmSetSetting('node_name', $nodeName);
        fmSetSetting('timezone', $timezone);
        fmSetSetting('auth_enabled', $authEnabled);
        fmSetSetting('cue_pre_roll', (string)$cuePreRoll);
        fmSetSetting('cue_post_roll', (string)$cuePostRoll);
        fmSetSetting('marker_autosave_seconds', (string)$markerAutosaveSeconds);
        if ($newPassword !== '') {
            fmSetSetting('password_hash', password_hash($newPassword, PASSWORD_DEFAULT));
        }
        header('Location: settings.php?saved=1');
        exit;
    }
}

$saved = isset($_GET['saved']);
$nodeName = fmSetting('node_name', FM_APP_NAME);
$timezone = fmSetting('timezone', 'Europe/Rome');
$authEnabled = fmSetting('auth_enabled', '0') === '1';
$cuePreRoll = (int)fmSetting('cue_pre_roll', '30');
$cuePostRoll = (int)fmSetting('cue_post_roll', '90');
$markerAutosaveSeconds = (int)fmSetting('marker_autosave_seconds', '8');
$uploadMaxMb = fmUploadLimitMb();
$connectUrl = FM_CONNECT_URL;
$connectToken = FM_CONNECT_TOKEN;
$connectConfigured = $connectUrl !== '' && $connectToken !== '';

$storageVolumes = fmStorageVolumes(true);
$storageAudioId = (int)fmSetting('storage_volume_audio', '1');
$storageVideoId = (int)fmSetting('storage_volume_video', '1');
// Stesso elenco e stesso ordine della barra di stato.
$displayVolumes = fmVolumesForDisplay();
// Dischi collegati ma con un filesystem che Fluxus non sa leggere (es. APFS):
// solo da mostrare, nessuna azione possibile.
$unreadableDisks = fmUnreadableDisks();

// Mount point attualmente selezionato per audio e per video: si risale dal
// volume salvato in DB al disco montato che lo contiene.
$pathById = [];
foreach ($storageVolumes as $v) $pathById[$v['id']] = rtrim($v['path'], '/');
$mountFor = function (int $volumeId) use ($pathById, $displayVolumes): string {
    $path = $pathById[$volumeId] ?? FM_BASE;
    foreach ($displayVolumes as $d) {
        if (rtrim($d['path'], '/') === $path) return $d['mount'];
    }
    return '/';
};
$currentAudioMount = $mountFor($storageAudioId);
$currentVideoMount = $mountFor($storageVideoId);

// Volumi scollegati che contengono davvero delle registrazioni: solo quelli
// meritano un avviso, perché è ciò che l'utente non può più aprire. Un disco
// scollegato e vuoto non è un problema da segnalare.
$offlineVolumes = [];
foreach ($storageVolumes as $v) {
    if ($v['online']) continue;
    $n = fmVolumeRecordingCount($v['path']);
    if ($n > 0) {
        $v['recordings'] = $n;
        $offlineVolumes[] = $v;
    }
}

$pageTitle = 'Impostazioni';
include __DIR__ . '/includes/head.php';
?>

<h2 class="fm-page-title"><span uk-icon="icon: settings"></span> Impostazioni</h2>

<?php if ($saved): ?><div class="uk-alert-success" uk-alert><span uk-icon="icon: check"></span> Impostazioni salvate.</div><?php endif; ?>
<?php foreach ($errors as $e): ?><div class="uk-alert-danger" uk-alert><span uk-icon="icon: warning"></span> <?= fmH($e) ?></div><?php endforeach; ?>

<div class="uk-grid-small" uk-grid>
<div class="uk-width-1-5@m uk-visible@m" id="fm-toc-col">
    <nav class="fm-toc" id="fm-settings-toc">
        <a href="#marker-cue">Marker &amp; Cue</a>
        <a href="#archiviazione">Archiviazione</a>
        <a href="#caricamenti">Caricamenti</a>
        <a href="#rete">Rete</a>
        <a href="#fluxus-connect">Fluxus Connect</a>
        <a href="#nodo">Nodo</a>
        <a href="#comandi">Comandi da terminale</a>
    </nav>
</div>
<div class="uk-width-4-5@m">

<div class="uk-card uk-card-default uk-card-body fm-card uk-margin-bottom" id="marker-cue">
    <h3 class="fm-section-title uk-margin-small-bottom">Marker &amp; Cue</h3>
    <p class="uk-text-meta uk-margin-remove-top">Intervallo estratto attorno al click di un cue (marker/cue &rarr; clip, vale per audio e video, si applica ai cue creati dopo il salvataggio) e durata del salvataggio automatico del modale Marker/Cue (la barra si riduce mano a mano che i secondi passano; allo scadere il marker/cue viene salvato con l'etichetta inserita, o con il nome di default <span class="fm-mono">marker_ID</span> / <span class="fm-mono">cue_ID</span> se lasciata vuota).</p>
    <form method="post">
        <input type="hidden" name="node_name" value="<?= fmH($nodeName) ?>">
        <input type="hidden" name="timezone" value="<?= fmH($timezone) ?>">
        <?php if ($authEnabled): ?><input type="hidden" name="auth_enabled" value="1"><?php endif; ?>
        <input type="hidden" name="connect_url" value="<?= fmH($connectUrl) ?>">
        <input type="hidden" name="connect_token" value="<?= fmH($connectToken) ?>">
        <div class="uk-grid-small" uk-grid>
            <div class="uk-width-1-3@m">
                <label class="uk-form-label">Pre-roll (secondi prima del click)</label>
                <div class="uk-flex uk-flex-middle" style="gap:8px;">
                    <input type="range" class="uk-range" id="fm-set-cue-pre-roll-range" min="0" max="120" step="1" value="<?= (int)$cuePreRoll ?>" style="flex:1;">
                    <input class="uk-input uk-form-small fm-mono" type="number" name="cue_pre_roll" id="fm-set-cue-pre-roll-number" min="0" max="120" value="<?= (int)$cuePreRoll ?>" required style="width:70px;flex:none;">
                </div>
                <div class="uk-text-meta" style="font-size:11px;">0–120 secondi (max 2 minuti).</div>
            </div>
            <div class="uk-width-1-3@m">
                <label class="uk-form-label">Post-roll (secondi dopo il click)</label>
                <div class="uk-flex uk-flex-middle" style="gap:8px;">
                    <input type="range" class="uk-range" id="fm-set-cue-post-roll-range" min="1" max="240" step="1" value="<?= (int)$cuePostRoll ?>" style="flex:1;">
                    <input class="uk-input uk-form-small fm-mono" type="number" name="cue_post_roll" id="fm-set-cue-post-roll-number" min="1" max="240" value="<?= (int)$cuePostRoll ?>" required style="width:70px;flex:none;">
                </div>
                <div class="uk-text-meta" style="font-size:11px;">1–240 secondi (max 4 minuti).</div>
            </div>
            <div class="uk-width-1-3@m">
                <label class="uk-form-label">Salvataggio automatico modale (secondi di inattività)</label>
                <div class="uk-flex uk-flex-middle" style="gap:8px;">
                    <input type="range" class="uk-range" id="fm-set-autosave-range" min="3" max="60" step="1" value="<?= (int)$markerAutosaveSeconds ?>" style="flex:1;">
                    <input class="uk-input uk-form-small fm-mono" type="number" name="marker_autosave_seconds" id="fm-set-autosave-number" min="3" max="60" value="<?= (int)$markerAutosaveSeconds ?>" required style="width:70px;flex:none;">
                </div>
                <div class="uk-text-meta" style="font-size:11px;">3–60 secondi.</div>
            </div>
        </div>
        <div class="uk-margin-top">
            <button type="submit" class="uk-button uk-button-primary uk-button-small">Salva</button>
        </div>
    </form>
</div>

<script>
(function () {
    function bindRangeNumber(rangeId, numberId) {
        var range = document.getElementById(rangeId);
        var number = document.getElementById(numberId);
        if (!range || !number) return;
        range.addEventListener('input', function () { number.value = range.value; });
        number.addEventListener('input', function () {
            var v = number.value;
            if (v === '') return;
            v = Math.min(Number(number.max), Math.max(Number(number.min), Number(v)));
            range.value = v;
        });
    }
    bindRangeNumber('fm-set-cue-pre-roll-range', 'fm-set-cue-pre-roll-number');
    bindRangeNumber('fm-set-cue-post-roll-range', 'fm-set-cue-post-roll-number');
    bindRangeNumber('fm-set-autosave-range', 'fm-set-autosave-number');
})();
</script>

<div class="uk-card uk-card-default uk-card-body fm-card uk-margin-bottom" id="archiviazione">
    <h3 class="fm-section-title uk-margin-small-bottom">Archiviazione</h3>
    <p class="uk-text-meta uk-margin-remove-top">Dischi collegati al Pi. Trascina il tag <span class="fm-badge-audio">AUDIO</span> o <span class="fm-badge-video">VIDEO</span> sul volume dove vuoi salvare quel tipo di registrazioni, e trascina i volumi per l'impaginazione (lo stesso ordine si vede nella barra di stato). <strong>Ogni movimento si salva da solo.</strong> Fluxus crea sul disco una cartella <span class="fm-mono"><?= fmH(FM_VOLUME_DIR) ?>/</span> con dentro <span class="fm-mono">recordings/</span> e <span class="fm-mono">clips/</span>, senza toccare il resto. Le registrazioni già fatte restano dove sono. Se al momento di registrare il disco non è collegato, si registra sul volume interno e la registrazione lo annota.</p>

    <?php // Rilegge i dischi collegati e annulla le rimozioni dall'elenco. ?>
    <button type="button" class="fm-vol-rescan" id="fm-vol-rescan"
            uk-tooltip="title: Rilegge i dischi collegati e rimette in elenco quelli tolti; pos: right"
            aria-label="Rileva dischi">
        <span uk-icon="icon: refresh; ratio: 0.75"></span>
    </button>

    <div id="fm-volume-list" class="fm-vol-list" uk-sortable="handle: .fm-drag-handle">
    <?php foreach ($displayVolumes as $d):
        $usable = $d['online'] && ($d['is_root'] || $d['writable']);
        $barColor = $d['used_pct'] > 85 ? 'var(--t-err, #f0506e)' : ($d['used_pct'] > 70 ? 'var(--t-warn, #faa05a)' : 'var(--t-ok, #32d296)');
        $isAudio = $currentAudioMount === $d['mount'];
        $isVideo = $currentVideoMount === $d['mount'];
    ?>
        <div class="fm-vol-card<?= $usable ? '' : ' fm-vol-card-disabled' ?>" data-key="<?= fmH($d['key']) ?>" data-mount="<?= fmH($d['mount']) ?>" data-usable="<?= $usable ? '1' : '0' ?>">
            <span class="fm-drag-handle" uk-tooltip="title: Trascina per riordinare; pos: right">
                <span uk-icon="icon: table; ratio: 0.8"></span>
            </span>

            <?php // Cerchio dell'icona: blu se ospita l'audio, viola il video, metà e metà se entrambi. ?>
            <span class="fm-vol-badge" uk-tooltip="title: <?= $d['is_root'] ? 'Disco interno (microSD)' : 'Disco esterno' ?>; pos: top">
                <?= fmVolumeIcon((bool)$d['is_root']) ?>
            </span>

            <?php if ($usable): ?>
            <?php /* Due caselle separate, una per tipo: ogni tag ha il proprio gruppo
                      sortable, così il tag AUDIO non può finire nella casella VIDEO.
                      Niente spazi dentro i div: il segnaposto è :empty::after in CSS. */ ?>
            <div class="fm-vol-drop fm-vol-drop-audio" uk-sortable="group: fm-tag-audio"><?php if ($isAudio): ?><span class="fm-badge-audio fm-media-tag" data-media="audio">AUDIO</span><?php endif; ?></div>
            <div class="fm-vol-drop fm-vol-drop-video" uk-sortable="group: fm-tag-video"><?php if ($isVideo): ?><span class="fm-badge-video fm-media-tag" data-media="video">VIDEO</span><?php endif; ?></div>
            <?php else:
                // Su un disco non abilitato le caselle dei tag non servono: al loro
                // posto va il pulsante, con la stessa larghezza complessiva perché le
                // colonne restino allineate fra le card.
                $mountable = in_array($d['fs'], ['ext2','ext3','ext4','xfs','btrfs','f2fs','vfat','exfat','ntfs','ntfs3','fuseblk'], true);
            ?>
            <div class="fm-vol-slot-enable">
                <?php if ($d['online']): ?>
                <button type="button" class="uk-button uk-button-primary uk-button-small fm-vol-enable"
                        data-mount="<?= fmH($d['mount']) ?>" data-label="<?= fmH($d['label']) ?>"
                        data-fs="<?= fmH($d['fs']) ?>"
                        data-mountable="<?= $mountable ? '1' : '0' ?>"
                        data-used="<?= fmH(number_format($d['used_gb'], 1, ',', '')) ?>">Abilita</button>
                <?php else: ?>
                <?php // Il disco può essere tornato collegato senza essersi rimontato da
                      // solo (capita dopo un calo di tensione USB): questo pulsante rilancia
                      // lo stesso script di abilitazione con l'UUID già noto da /etc/fstab,
                      // senza bisogno di una shell. ?>
                <button type="button" class="uk-button uk-button-default uk-button-small fm-vol-reconnect"
                        data-volume-id="<?= (int)$d['volume_id'] ?>" data-label="<?= fmH($d['label']) ?>"
                        uk-tooltip="title: Se il disco è di nuovo collegato ma non è tornato online da solo, riprova a montarlo; pos: top">Riprova</button>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <div class="fm-vol-info">
                <div>
                    <span class="uk-text-bold"><?= fmH($d['label']) ?></span>
                    <?php if ($d['is_root']): ?>
                        <span class="uk-badge uk-background-muted uk-text-muted fm-version-badge">interno</span>
                    <?php endif; ?>
                </div>
                <?php /* Tutto su una riga sola: una card con più avvisi non deve
                          diventare più alta delle altre. I dettagli stanno nei tooltip. */ ?>
                <div class="uk-text-meta fm-mono fm-vol-meta" style="font-size:11px;">
                    <span><?= fmH($d['mount']) ?> · <?= fmH($d['device']) ?> · <?= fmH($d['fs']) ?></span>
                    <?php if ($d['fs'] === 'vfat'): ?>
                        <?php // FAT32 non regge file oltre 4 GB: uno slot video di 2h in copy ci arriva. ?>
                        <span class="fm-vol-chip fm-vol-chip-warn"
                              uk-tooltip="title: FAT32 non permette file oltre 4 GB: per i video usa la segmentazione o un profilo di qualità; pos: top">max 4 GB/file</span>
                    <?php endif; ?>
                    <?php if (!$d['online']): ?>
                        <span class="fm-vol-chip fm-vol-chip-err">non collegato</span>
                    <?php elseif (!$usable): ?>
                        <span class="fm-vol-chip fm-vol-chip-err"
                              uk-tooltip="title: <?= !empty($d['desktop_mount'])
                                  ? 'Montato dal desktop in ' . fmH(dirname($d['mount'])) . ', una cartella in cui ' . fmH(FM_USER) . ' non può entrare. Il pulsante lo rimonta sotto /mnt in modo permanente.'
                                  : 'La cartella non è scrivibile da ' . fmH(FM_USER) . '. Il pulsante rimonta il disco con i permessi giusti.' ?>; pos: top">non abilitato per <?= fmH(FM_APP_NAME) ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <?php // Spazio sempre mostrato, anche sui dischi non ancora abilitati:
                  // le dimensioni si leggono comunque (vedi fmVolumeSizeFallback). ?>
            <div class="fm-vol-space<?= $usable ? '' : ' fm-vol-space-narrow' ?>">
                <?php if ($d['total_gb'] > 0): ?>
                    <div class="fm-mono uk-text-small"><?= number_format($d['free_gb'], 1) ?> GB liberi di <?= number_format($d['total_gb'], 1) ?></div>
                    <div class="uk-flex uk-flex-middle uk-flex-right" style="gap:6px;margin-top:3px;">
                        <span class="fm-sysbar-bar" style="width:80px;"><span class="fm-sysbar-bar-fill" style="width:<?= min(100, $d['used_pct']) ?>%;background:<?= $barColor ?>;"></span></span>
                        <span class="uk-text-meta" style="font-size:11px;"><?= number_format($d['used_pct'], 0) ?>% usato</span>
                    </div>
                <?php else: ?>
                    <span class="uk-text-meta uk-text-small">dimensione non leggibile</span>
                <?php endif; ?>
            </div>

            <?php /* I volumi non abilitati o scollegati si possono togliere dall'elenco:
                      restano montati e i file non si toccano, semplicemente spariscono
                      di qui e dalla barra di stato. "Rileva dischi" li riporta. */ ?>
            <?php if (!$usable && !$d['is_root']): ?>
            <button type="button" class="fm-vol-remove" data-key="<?= fmH($d['key']) ?>" data-label="<?= fmH($d['label']) ?>"
                    data-online="<?= $d['online'] ? '1' : '0' ?>"
                    uk-tooltip="title: Togli dall'elenco; pos: left" aria-label="Togli dall'elenco">
                <span uk-icon="icon: close; ratio: 0.8"></span>
            </button>
            <?php else: ?>
            <span class="fm-vol-remove-spacer"></span>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    </div>

    <?php if ($unreadableDisks): ?>
    <?php /* Dischi collegati ma illeggibili (es. APFS di un Mac): fuori da
              #fm-volume-list apposta, non partecipano al drag&drop né ai
              pulsanti — non c'è alcuna azione che Fluxus possa offrire su un
              filesystem che non sa aprire. */ ?>
    <div class="fm-vol-list uk-margin-small-top">
    <?php foreach ($unreadableDisks as $u): ?>
        <div class="fm-vol-card fm-vol-card-disabled">
            <span class="fm-vol-badge" uk-tooltip="title: Disco esterno; pos: top">
                <?= fmVolumeIcon(false) ?>
            </span>
            <div class="fm-vol-info">
                <div><span class="uk-text-bold"><?= fmH($u['label']) ?></span></div>
                <div class="uk-text-meta fm-mono fm-vol-meta" style="font-size:11px;">
                    <span>/dev/<?= fmH($u['name']) ?> · <?= fmH($u['fs']) ?></span>
                    <span class="fm-vol-chip fm-vol-chip-err"
                          uk-tooltip="title: Fluxus non sa leggere questo filesystem: nessuna azione possibile da qui, va riformattato in uno supportato; pos: top">illeggibile</span>
                </div>
            </div>
            <div class="fm-vol-space fm-vol-space-narrow">
                <span class="uk-text-meta uk-text-small"><?= number_format($u['size_gb'], 1) ?> GB</span>
            </div>
            <span class="fm-vol-remove-spacer"></span>
        </div>
    <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="uk-margin-small-top" style="font-size:11px;">
        <span class="uk-text-meta">Il volume senza tag non riceve nuove registrazioni.</span>
        <span id="fm-order-hint" style="margin-left:8px;"></span>
    </div>

    <?php if ($offlineVolumes): ?>
    <div class="uk-alert-warning uk-margin-small-top" uk-alert style="font-size:12px;">
        <span uk-icon="icon: warning; ratio: 0.8"></span>
        Ci sono registrazioni su dischi non collegati: restano in elenco, ma i loro file non sono riproducibili finché il disco non torna.
        <?php foreach ($offlineVolumes as $v): ?>
            <div style="font-size:11px;">
                <b><?= fmH($v['label']) ?></b>: <?= (int)$v['recordings'] ?> registrazion<?= $v['recordings'] === 1 ? 'e' : 'i' ?>
                <span class="fm-mono uk-text-meta">(<?= fmH($v['path']) ?>)</span>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="uk-text-meta uk-margin-small-top" style="font-size:11px;">
        Una singola sorgente può usare un volume diverso da questi: campo &laquo;Volume di archiviazione&raquo; nel modale della sorgente.
    </div>
</div>

<script>
// ⚠️ Deve girare DOPO uikit.min.js, che foot.php carica in fondo al body: qui
// UIkit non è ancora definito, e senza l'attesa l'intero blocco muore su
// "UIkit is not defined" (niente drag&drop, niente colori).
document.addEventListener('DOMContentLoaded', function () {
    var list = document.getElementById('fm-volume-list');
    if (!list || typeof UIkit === 'undefined') return;

    var hint = document.getElementById('fm-order-hint');
    var endpoint = <?= json_encode(FM_WEB_BASE . '/api/volume_order.php') ?>;
    // Nome della cartella che Fluxus crea sui dischi esterni: è quello
    // dell'istanza, e va detto all'utente prima che accetti di preparare il disco.
    var volumeDir = <?= json_encode(FM_VOLUME_DIR) ?>;
    // Stessi colori dei tag AUDIO/VIDEO usati in tutta la UI.
    var AUDIO = 'var(--t-audio, #1e87f0)', VIDEO = 'var(--t-video, #a855c9)', NONE = 'var(--t-none, #9aa0ad)';
    var timer = null;

    function say(text, cls) {
        hint.textContent = text;
        hint.className = cls || 'uk-text-meta';
        if (cls === 'uk-text-success') {
            setTimeout(function () { if (hint.textContent === text) hint.textContent = ''; }, 2500);
        }
    }

    // Il colore del cerchio segue i tag presenti sulla card.
    function paintBadges() {
        list.querySelectorAll('.fm-vol-card').forEach(function (card) {
            var hasA = !!card.querySelector('.fm-media-tag[data-media="audio"]');
            var hasV = !!card.querySelector('.fm-media-tag[data-media="video"]');
            var badge = card.querySelector('.fm-vol-badge');
            if (!badge) return;
            if (hasA && hasV) badge.style.background = 'linear-gradient(90deg,' + AUDIO + ' 50%,' + VIDEO + ' 50%)';
            else if (hasA)    badge.style.background = AUDIO;
            else if (hasV)    badge.style.background = VIDEO;
            else              badge.style.background = NONE;
        });
    }

    // Lo stato si legge sempre dal DOM: l'ordine delle card e la card su cui si
    // trova ciascun tag. Non si dipende dai dettagli dell'evento di UIkit, che
    // cambiano fra spostamento interno (moved) e fra liste diverse (added/removed).
    function readState() {
        var state = { order: [], audio: null, video: null, labels: {} };
        list.querySelectorAll('.fm-vol-card[data-key]').forEach(function (card) {
            state.order.push(card.getAttribute('data-key'));
            var mount = card.getAttribute('data-mount');
            var nameEl = card.querySelector('.uk-text-bold');
            state.labels[mount] = nameEl ? nameEl.textContent.trim() : mount;
            card.querySelectorAll('.fm-media-tag').forEach(function (tag) {
                var media = tag.getAttribute('data-media');
                if (media === 'audio' || media === 'video') {
                    state[media] = { mount: mount, usable: card.getAttribute('data-usable') === '1' };
                }
            });
        });
        return state;
    }

    function save() {
        var state = readState();
        if (!state.order.length) return;

        var payload = { order: state.order };
        var parts = [];
        ['audio', 'video'].forEach(function (media) {
            var sel = state[media];
            if (!sel) return;
            if (!sel.usable) {
                // Tag lasciato su un disco non utilizzabile: il server rifiuterebbe,
                // meglio dirlo subito e rimettere le cose com'erano.
                say('quel volume non è utilizzabile', 'uk-text-danger');
                setTimeout(function () { location.reload(); }, 1200);
                payload = null;
                return;
            }
            payload[media] = sel.mount;
            parts.push(media.toUpperCase() + ' → ' + state.labels[sel.mount]);
        });
        if (!payload) return;

        post(payload, parts.length ? 'salvato — ' + parts.join(', ') : 'ordine salvato');
    }

    // Con reload=true la pagina si ricarica dopo il salvataggio: serve quando
    // cambia l'elenco delle card (volume tolto, dischi rilevati).
    function post(payload, okText, reload) {
        say('salvataggio…');
        fetch(endpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        }).then(function (r) {
            return r.json().then(function (d) {
                if (!r.ok) throw new Error(d.error || ('http ' + r.status));
                return d;
            });
        }).then(function () {
            say(okText, 'uk-text-success');
            if (reload) setTimeout(function () { location.reload(); }, 500);
        }).catch(function (e) {
            say(e.message || 'non salvato', 'uk-text-danger');
            if (!reload) setTimeout(function () { location.reload(); }, 1500);
        });
    }

    // Uno spostamento fra card emette added sul contenitore di destinazione e
    // removed su quello di partenza: il debounce li unisce in una sola chiamata.
    function onSortableChange(e) {
        if (!list.contains(e.target)) return;
        paintBadges();
        clearTimeout(timer);
        timer = setTimeout(save, 150);
    }

    ['moved', 'added', 'removed'].forEach(function (evt) {
        UIkit.util.on(document, evt, onSortableChange);
    });

    // Oltre al trascinamento: un clic su una casella vuota ci porta dentro il tag
    // di quel tipo, ovunque si trovi. Più rapido del drag, e usabile da telefono.
    list.addEventListener('click', function (e) {
        var drop = e.target.closest('.fm-vol-drop');
        if (!drop || drop.querySelector('.fm-media-tag')) return;

        var media = drop.classList.contains('fm-vol-drop-audio') ? 'audio' : 'video';
        var card = drop.closest('.fm-vol-card');
        if (card && card.getAttribute('data-usable') !== '1') {
            say('quel volume non è utilizzabile', 'uk-text-danger');
            return;
        }
        var tag = list.querySelector('.fm-media-tag[data-media="' + media + '"]');
        if (!tag) return;

        drop.appendChild(tag);
        paintBadges();
        clearTimeout(timer);
        timer = setTimeout(save, 50);
    });

    // "Abilita per Fluxus": rimonta il disco sotto /mnt da fstab e crea la
    // cartella dati di www-data. Serve per i dischi automontati dal desktop e
    // per quelli senza permessi di scrittura.
    list.addEventListener('click', function (e) {
        var btn = e.target.closest('.fm-vol-enable');
        if (!btn) return;
        e.stopPropagation();

        var label = btn.getAttribute('data-label') || 'il disco';
        var fs = btn.getAttribute('data-fs') || '';
        var used = parseFloat((btn.getAttribute('data-used') || '0').replace(',', '.'));

        // Il filesystem non è montabile così com'è: servirebbe formattare, e
        // Fluxus non formatta. Solo avviso, nessuna operazione.
        if (btn.getAttribute('data-mountable') !== '1') {
            UIkit.modal.alert(
                '<h4 class="uk-margin-remove-bottom">«' + label + '» non può essere abilitato</h4>' +
                '<p class="uk-margin-small-top">Il filesystem <b>' + (fs || 'sconosciuto') + '</b> non è utilizzabile da Fluxus.</p>' +
                '<p class="uk-alert-danger uk-padding-small uk-margin-remove-bottom">' +
                'Per usare questo disco andrebbe <b>formattato</b>, operazione che <b>cancellerebbe tutti i dati presenti</b>. ' +
                'Fluxus non formatta nulla: se vuoi procedere, fallo a mano dopo aver messo al sicuro il contenuto.</p>'
            );
            return;
        }

        var dataLine = used >= 0.05
            ? '<p class="uk-alert-success uk-padding-small uk-margin-remove-bottom">' +
              'Sul disco ci sono già <b>' + used.toFixed(1).replace('.', ',') + ' GB</b> di dati: <b>non vengono toccati</b>. ' +
              'Fluxus non formatta e non cancella nulla, aggiunge solo la cartella <code>' + volumeDir + '/</code>.</p>'
            : '<p class="uk-alert-success uk-padding-small uk-margin-remove-bottom">' +
              'Il disco è praticamente vuoto. Nessun dato viene cancellato: Fluxus aggiunge solo la cartella <code>' + volumeDir + '/</code>.</p>';

        UIkit.modal.confirm(
            '<h4 class="uk-margin-remove-bottom">Preparare «' + label + '» per Fluxus?</h4>' +
            '<p class="uk-margin-small-top">Il disco verrà smontato dal desktop e rimontato sotto ' +
            '<code>/mnt</code> in modo permanente (voce in <code>/etc/fstab</code>), così resta al suo posto a ogni riavvio.</p>' +
            dataLine
        ).then(function () {
            btn.disabled = true;
            btn.textContent = 'preparazione…';
            fetch(<?= json_encode(rtrim(FM_WEB_BASE, '/') . '/api/volume_enable.php') ?>, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ mount: btn.getAttribute('data-mount') })
            }).then(function (r) {
                return r.json().then(function (d) {
                    if (!r.ok) throw new Error(d.error || ('http ' + r.status));
                    return d;
                });
            }).then(function (d) {
                say('«' + (d.label || label) + '» pronto su ' + d.mount, 'uk-text-success');
                setTimeout(function () { location.reload(); }, 900);
            }).catch(function (err) {
                btn.disabled = false;
                btn.textContent = 'Abilita per Fluxus';
                UIkit.modal.alert('Non è stato possibile abilitare il disco:\n\n' + (err.message || 'errore sconosciuto'));
            });
        }, function () {});
    });

    // "Riprova": rilancia l'abilitazione di un volume registrato ma offline,
    // usando l'UUID già scritto in /etc/fstab. Nessuna conferma: non tocca
    // dati nuovi, ripristina solo lo stato di un disco già noto.
    list.addEventListener('click', function (e) {
        var btn = e.target.closest('.fm-vol-reconnect');
        if (!btn) return;
        e.stopPropagation();

        var label = btn.getAttribute('data-label') || 'il disco';
        btn.disabled = true;
        btn.textContent = 'verifica…';
        fetch(<?= json_encode(rtrim(FM_WEB_BASE, '/') . '/api/volume_enable.php') ?>, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ volume_id: btn.getAttribute('data-volume-id') })
        }).then(function (r) {
            return r.json().then(function (d) {
                if (!r.ok) throw new Error(d.error || ('http ' + r.status));
                return d;
            });
        }).then(function (d) {
            say('«' + (d.label || label) + '» di nuovo collegato su ' + d.mount, 'uk-text-success');
            setTimeout(function () { location.reload(); }, 900);
        }).catch(function (err) {
            btn.disabled = false;
            btn.textContent = 'Riprova';
            UIkit.modal.alert('Non è stato possibile ricollegare «' + label + '»:\n\n' + (err.message || 'errore sconosciuto'));
        });
    });

    // Togli un volume dall'elenco (× sulla card).
    list.addEventListener('click', function (e) {
        var btn = e.target.closest('.fm-vol-remove');
        if (!btn) return;
        e.stopPropagation();

        var label = btn.getAttribute('data-label') || 'questo volume';
        var online = btn.getAttribute('data-online') === '1';
        // Il ritorno dipende dallo stato: un disco collegato lo riporta il
        // refresh, uno scollegato solo ricollegandolo davvero.
        var backLine = online
            ? 'Se cambi idea, il pulsante <b>rileva dischi</b> lo rimette in elenco.'
            : 'Il disco non è collegato, quindi <b>il refresh non lo riporterà</b>: ricomparirà da sé quando lo ricolleghi al Pi.';

        UIkit.modal.confirm(
            '<h4 class="uk-margin-remove-bottom">Togliere «' + label + '» dall\'elenco?</h4>' +
            '<p class="uk-margin-small-top">Sparisce da qui e dalla barra di stato. ' + backLine + '</p>' +
            '<p class="uk-alert-success uk-padding-small uk-margin-remove-bottom">' +
            'Nessun file viene cancellato. Le registrazioni già fatte su questo disco restano ' +
            'in elenco e tornano riproducibili appena il disco è di nuovo collegato.</p>'
        ).then(function () {
            post({ hide: btn.getAttribute('data-key') }, '«' + label + '» tolto dall\'elenco', true);
        }, function () {});
    });

    // "Rileva dischi": rilegge i dischi collegati e annulla le rimozioni.
    var rescan = document.getElementById('fm-vol-rescan');
    if (rescan) {
        rescan.addEventListener('click', function () {
            post({ rescan: 1 }, 'elenco aggiornato', true);
        });
    }

    paintBadges();
});
</script>

<div class="uk-card uk-card-default uk-card-body fm-card uk-margin-bottom" id="caricamenti">
    <h3 class="fm-section-title uk-margin-small-bottom">Caricamenti</h3>
    <p class="uk-text-meta uk-margin-remove-top">Dimensione massima del file audio che si può caricare dal browser per collegarlo a una sessione CLOCK. Il server di questa istanza accetta fino a <span class="fm-mono"><?= (int)FM_UPLOAD_CEILING_MB ?> MB</span>: per andare oltre va alzato <span class="fm-mono">FLUXUS_UPLOAD_MAX_MB</span> in <span class="fm-mono"><?= fmH(FM_CONF_FILE) ?></span> e poi lanciato <span class="fm-mono">sudo fluxus --instance <?= fmH(FM_INSTANCE) ?> update</span>.</p>
    <form method="post" action="settings.php#caricamenti">
        <input type="hidden" name="fm_form" value="upload">
        <div class="uk-grid-small" uk-grid>
            <div class="uk-width-1-3@m">
                <label class="uk-form-label" for="fm-set-upload-max">Limite di caricamento (MB)</label>
                <input class="uk-input uk-form-small fm-mono" type="number" name="upload_max_mb" id="fm-set-upload-max" min="1" max="<?= (int)FM_UPLOAD_CEILING_MB ?>" step="1" value="<?= (int)$uploadMaxMb ?>" required style="width:110px;">
                <div class="uk-text-meta" style="font-size:11px;">1–<?= (int)FM_UPLOAD_CEILING_MB ?> MB. Predefinito <?= (int)FM_UPLOAD_DEFAULT_MB ?> MB.</div>
            </div>
        </div>
        <div class="uk-margin-top">
            <button type="submit" class="uk-button uk-button-primary uk-button-small">Salva</button>
        </div>
    </form>
</div>

<div class="uk-card uk-card-default uk-card-body fm-card uk-margin-bottom" id="rete">
    <h3 class="fm-section-title uk-margin-small-bottom">Rete</h3>
    <p class="uk-text-meta uk-margin-remove-top">Connessione WiFi, indirizzo IP e nome macchina si gestiscono nella pagina dedicata: scansione e cambio rete, IP fisso o automatico, richiedono un po' più di spazio di una card.</p>
    <div class="uk-flex uk-flex-middle" style="gap:12px;">
        <div class="uk-text-meta fm-mono" id="fm-set-net-summary">verifica in corso…</div>
        <a class="uk-button uk-button-primary uk-button-small" href="<?= rtrim(FM_WEB_BASE, '/') ?>/network.php">Gestisci rete &rarr;</a>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var el = document.getElementById('fm-set-net-summary');
    if (!el) return;
    fetch(<?= json_encode(FM_WEB_BASE . '/api/network_status.php') ?>)
        .then(function (r) { return r.json(); })
        .then(function (d) {
            var label = d.ssid || d.connection || d.device || 'non collegato';
            el.textContent = label + (d.address ? ' · ' + d.address : '');
        })
        .catch(function () { el.textContent = 'stato non disponibile'; });
});
</script>

<div class="uk-card uk-card-default uk-card-body fm-card uk-margin-bottom" id="fluxus-connect">
    <h3 class="fm-section-title uk-margin-small-bottom">Fluxus Connect</h3>
    <p class="uk-text-meta uk-margin-remove-top">Broker esterno, separato da Fluxus, per seguire e controllare le registrazioni (marker/cue) da console di regia o software di scaletta. Il Pi esce sempre lui verso Connect, non riceve mai connessioni in ingresso: lasciando l'URL vuoto la funzione resta disattivata. URL e token li dà il pannello di Fluxus Connect.</p>
    <form method="post">
        <input type="hidden" name="node_name" value="<?= fmH($nodeName) ?>">
        <input type="hidden" name="timezone" value="<?= fmH($timezone) ?>">
        <?php if ($authEnabled): ?><input type="hidden" name="auth_enabled" value="1"><?php endif; ?>
        <input type="hidden" name="cue_pre_roll" value="<?= (int)$cuePreRoll ?>">
        <input type="hidden" name="cue_post_roll" value="<?= (int)$cuePostRoll ?>">
        <input type="hidden" name="marker_autosave_seconds" value="<?= (int)$markerAutosaveSeconds ?>">
        <div class="uk-grid-small" uk-grid>
            <div class="uk-width-1-2@m">
                <label class="uk-form-label">URL di Fluxus Connect</label>
                <input class="uk-input uk-form-small fm-mono" type="url" id="fm-connect-url" name="connect_url" value="<?= fmH($connectUrl) ?>" placeholder="https://connect.tuodominio.it">
            </div>
            <div class="uk-width-1-2@m">
                <label class="uk-form-label">Token</label>
                <input class="uk-input uk-form-small fm-mono" type="text" id="fm-connect-token" name="connect_token" value="<?= fmH($connectToken) ?>" autocomplete="off" spellcheck="false" placeholder="generato dal pannello di Fluxus Connect">
            </div>
        </div>
        <p class="uk-text-meta uk-margin-small-top" style="font-size:11px;">
            Stato: <?= $connectConfigured ? '<span class="uk-text-success">attivo</span>' : 'non configurato' ?>
            — il token è mostrato in chiaro: il Pi non riceve mai connessioni dall'esterno (vedi NOTE-TECNICHE.md).
        </p>
        <div class="uk-margin-top uk-flex uk-flex-middle" style="gap:12px;">
            <button type="submit" class="uk-button uk-button-primary uk-button-small">Salva</button>
            <button type="button" class="uk-button uk-button-default uk-button-small" id="fm-connect-test">Testa connessione</button>
            <span id="fm-connect-test-result" class="uk-text-meta" style="font-size:11px;"></span>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var btn = document.getElementById('fm-connect-test');
    var result = document.getElementById('fm-connect-test-result');
    if (!btn || !result) return;

    btn.addEventListener('click', function () {
        var url = document.getElementById('fm-connect-url').value.trim();
        var token = document.getElementById('fm-connect-token').value.trim();
        if (url === '') {
            result.className = 'uk-text-danger';
            result.textContent = 'inserisci prima l\'URL';
            return;
        }
        btn.disabled = true;
        result.className = 'uk-text-meta';
        result.textContent = 'verifica in corso…';
        fetch(<?= json_encode(FM_WEB_BASE . '/api/connect_test.php') ?>, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ url: url, token: token })
        }).then(function (r) {
            return r.json().then(function (d) {
                if (!r.ok) throw new Error(d.error || ('http ' + r.status));
                return d;
            });
        }).then(function (d) {
            result.className = 'uk-text-success';
            result.textContent = d.subkeys.length
                ? 'connesso — sotto-chiavi: ' + d.subkeys.join(', ')
                : 'connesso (nessuna sotto-chiave configurata)';
        }).catch(function (e) {
            result.className = 'uk-text-danger';
            result.textContent = e.message || 'connessione fallita';
        }).finally(function () {
            btn.disabled = false;
        });
    });
});
</script>

<div class="uk-card uk-card-default uk-card-body fm-card uk-margin-bottom" id="nodo">
    <h3 class="fm-section-title uk-margin-small-bottom">Nodo</h3>
    <form method="post">
        <input type="hidden" name="connect_url" value="<?= fmH($connectUrl) ?>">
        <input type="hidden" name="connect_token" value="<?= fmH($connectToken) ?>">
        <input type="hidden" name="cue_pre_roll" value="<?= (int)$cuePreRoll ?>">
        <input type="hidden" name="cue_post_roll" value="<?= (int)$cuePostRoll ?>">
        <input type="hidden" name="marker_autosave_seconds" value="<?= (int)$markerAutosaveSeconds ?>">
        <div class="uk-grid-small" uk-grid>
            <div class="uk-width-1-2@m">
                <label class="uk-form-label">Nome nodo</label>
                <input class="uk-input uk-form-small" type="text" name="node_name" value="<?= fmH($nodeName) ?>" required>
            </div>
            <div class="uk-width-1-2@m">
                <label class="uk-form-label">Timezone</label>
                <input class="uk-input uk-form-small fm-mono" type="text" name="timezone" value="<?= fmH($timezone) ?>" placeholder="Europe/Rome">
            </div>
            <?php // Il sottopercorso web non si cambia da qui: lo decide
                  // l'installazione, e deve corrispondere a ciò che dice nginx.
                  // Il campo che c'era prima salvava un valore che nessuno
                  // leggeva. Si mostra soltanto, insieme all'istanza. ?>
            <div class="uk-width-1-2@m">
                <label class="uk-form-label">Istanza</label>
                <p class="uk-text-small fm-mono uk-margin-remove"><?= fmH(FM_INSTANCE) ?><span class="uk-text-meta"> · <?= fmH(FM_WEB_BASE !== '' ? FM_WEB_BASE . '/' : '/') ?></span></p>
                <p class="uk-text-meta uk-margin-remove">Configurata in <span class="fm-mono"><?= fmH(FM_CONF_FILE) ?></span></p>
            </div>
            <div class="uk-width-1-2@m">
                <label class="uk-form-label uk-display-block">&nbsp;</label>
                <label class="uk-text-small"><input type="checkbox" class="uk-checkbox" name="auth_enabled" <?= $authEnabled ? 'checked' : '' ?>> Richiedi autenticazione</label>
            </div>
            <div class="uk-width-1-2@m">
                <label class="uk-form-label">Nuova password (lascia vuoto per non modificare)</label>
                <input class="uk-input uk-form-small" type="password" name="password" autocomplete="new-password">
            </div>
        </div>
        <div class="uk-margin-top">
            <button type="submit" class="uk-button uk-button-primary uk-button-small">Salva</button>
        </div>
    </form>
</div>

<?php
// Comandi da terminale: le ricette più usate, già con il nome di questa
// istanza, e l'aiuto completo letto dal vivo dal comando 'fluxus' installato,
// così il riquadro non può restare indietro rispetto alla versione che gira.
// Il riferimento completo è docs/COMANDI.md nel sorgente.
$fmCmdIst = FM_INSTANCE;
$fmCmdSrc = '';
$fmCmdManifest = FM_CONF_DIR . '/' . FM_INSTANCE . '.install';
if (is_readable($fmCmdManifest)) {
    foreach (file($fmCmdManifest, FILE_IGNORE_NEW_LINES) as $fmCmdRiga) {
        if (str_starts_with($fmCmdRiga, 'FLUXUS_SOURCE=')) $fmCmdSrc = trim(substr($fmCmdRiga, 14));
    }
}
$fmCmdHelp = is_executable('/usr/local/bin/fluxus') ? (string)shell_exec('/usr/local/bin/fluxus --help 2>/dev/null') : '';
$fmCmdRicette = [
    ['Come sta questa installazione', "sudo fluxus --instance $fmCmdIst status"],
    ['Cosa sta succedendo, in diretta', "sudo fluxus --instance $fmCmdIst logs -f"],
    ['Il log di una registrazione (al posto di ID il suo numero)', "sudo fluxus --instance $fmCmdIst logs record ID"],
    ['C\'è una registrazione in corso? (non deve stampare niente prima di un aggiornamento)',
        "sudo -u " . FM_USER . " sqlite3 -cmd \".timeout 5000\" " . FM_DB . " \"SELECT id, source_name FROM recordings WHERE status='recording';\""],
    ['Backup di database, configurazione e chiavi', "sudo fluxus --instance $fmCmdIst backup"],
    ['Aggiornare: le correzioni della versione installata (se installata da GitHub)', "sudo fluxus --instance $fmCmdIst update"],
    ['Passare a una versione più nuova (le elenca e chiede quale)', "sudo fluxus --instance $fmCmdIst update --to"],
    ['Reinstallare dal sorgente, con la prova a vuoto prima',
        "cd " . ($fmCmdSrc !== '' ? $fmCmdSrc : '<cartella del sorgente>') . "\n"
        . "sudo ./install.sh --instance $fmCmdIst --dry-run\nsudo ./install.sh --instance $fmCmdIst"],
];
?>
<div class="uk-card uk-card-default uk-card-body fm-card uk-margin-bottom" id="comandi">
    <h3 class="fm-section-title uk-margin-small-bottom">Comandi da terminale</h3>
    <p class="uk-text-meta uk-margin-remove-top">Per chi gestisce la macchina: si lanciano da un terminale sul Pi, anche via SSH, e vogliono <span class="fm-mono">sudo</span>. Quelli qui sotto sono già scritti per questa installazione (<span class="fm-mono"><?= fmH($fmCmdIst) ?></span>). Il riferimento completo, con le opzioni dell'installer, è <span class="fm-mono">docs/COMANDI.md</span> nel sorgente.</p>
    <?php foreach ($fmCmdRicette as [$fmCmdTitolo, $fmCmdTesto]): ?>
    <div class="uk-margin-small-bottom">
        <div class="uk-text-small"><?= fmH($fmCmdTitolo) ?></div>
        <div class="uk-flex uk-flex-top" style="gap:8px;">
            <pre class="fm-mono fm-cmd uk-margin-remove" style="flex:1;font-size:12px;padding:6px 8px;white-space:pre-wrap;word-break:break-all;"><?= fmH($fmCmdTesto) ?></pre>
            <button type="button" class="uk-button uk-button-default uk-button-small fm-cmd-copy">Copia</button>
        </div>
    </div>
    <?php endforeach; ?>
    <details class="uk-margin-top">
        <summary class="uk-text-small" style="cursor:pointer;">Tutti i comandi di <span class="fm-mono">fluxus</span> (aiuto del comando installato)</summary>
        <?php if (trim($fmCmdHelp) !== ''): ?>
        <pre class="fm-mono uk-margin-small-top" style="font-size:12px;padding:8px;white-space:pre-wrap;"><?= fmH($fmCmdHelp) ?></pre>
        <?php else: ?>
        <p class="uk-text-meta">Il comando <span class="fm-mono">/usr/local/bin/fluxus</span> non risponde: va reinstallato con <span class="fm-mono">install.sh</span>.</p>
        <?php endif; ?>
    </details>
</div>

<script>
// navigator.clipboard esiste solo in un contesto sicuro (https o localhost):
// su http://<indirizzo-della-macchina> non c'è, e si ripiega su execCommand.
document.querySelectorAll('.fm-cmd-copy').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var text = btn.parentNode.querySelector('.fm-cmd').textContent;
        var fatto = function () {
            var orig = btn.textContent;
            btn.textContent = 'Copiato!';
            setTimeout(function () { btn.textContent = orig; }, 1500);
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(fatto);
            return;
        }
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        try { if (document.execCommand('copy')) fatto(); } catch (e) {}
        document.body.removeChild(ta);
    });
});
</script>

</div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var toc = document.getElementById('fm-settings-toc');
    var col = document.getElementById('fm-toc-col');
    var topbar = document.getElementById('fm-topbar');
    if (!toc || !col) return;

    // L'indice deve comportarsi come un vero "sticky": restare al suo posto
    // naturale (accanto alla prima card, sotto titolo ed eventuali avvisi)
    // finché lo si raggiunge scorrendo, e solo allora fermarsi sotto la barra
    // in cima (#fm-topbar, anch'essa sticky a top:0). "position:sticky" puro
    // non basta: la colonna che lo contiene, dentro un uk-grid flex, è alta
    // solo quanto il suo contenuto, quindi l'elemento uscirebbe subito dai
    // bordi della colonna. Soluzione: si misura la posizione naturale a ogni
    // scroll e si passa a "fixed" solo quando la si supera — appena si
    // torna sopra quella soglia si torna al flusso normale.
    var isFixed = false;
    function posiziona() {
        if (!window.matchMedia('(min-width: 960px)').matches) {
            if (isFixed) {
                toc.style.position = '';
                toc.style.top = '';
                toc.style.left = '';
                toc.style.width = '';
                col.style.height = '';
                isFixed = false;
            }
            return;
        }
        var topbarHeight = topbar ? topbar.getBoundingClientRect().height : 0;
        var minTop = topbarHeight + 16;
        var colRect = col.getBoundingClientRect();

        if (colRect.top <= minTop) {
            if (!isFixed) {
                // Fissata solo ORA: si misura l'altezza mentre è ancora nel
                // flusso normale, e si riserva lo spazio sulla colonna perché
                // non collassi (altrimenti la prossima lettura di colRect.top
                // perderebbe il riferimento a "dove sarebbe" senza fixed).
                col.style.height = toc.offsetHeight + 'px';
                toc.style.position = 'fixed';
                isFixed = true;
            }
            toc.style.top = minTop + 'px';
            toc.style.left = colRect.left + 'px';
            toc.style.width = colRect.width + 'px';
        } else if (isFixed) {
            toc.style.position = '';
            toc.style.top = '';
            toc.style.left = '';
            toc.style.width = '';
            col.style.height = '';
            isFixed = false;
        }
    }
    posiziona();
    window.addEventListener('scroll', posiziona, { passive: true });
    window.addEventListener('resize', posiziona);

    // Indice delle card: evidenzia la voce della card più visibile mentre si
    // scorre. Nessuna libreria: qui basta un IntersectionObserver leggero.
    if (typeof IntersectionObserver === 'undefined') return;

    var links = {};
    toc.querySelectorAll('a[href^="#"]').forEach(function (a) {
        links[a.getAttribute('href').slice(1)] = a;
    });

    var observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            var link = links[entry.target.id];
            if (!link) return;
            if (entry.isIntersecting) {
                toc.querySelectorAll('a').forEach(function (a) { a.classList.remove('fm-toc-active'); });
                link.classList.add('fm-toc-active');
            }
        });
    }, { rootMargin: '-96px 0px -70% 0px' });

    Object.keys(links).forEach(function (id) {
        var el = document.getElementById(id);
        if (el) observer.observe(el);
    });
});
</script>

<?php include __DIR__ . '/includes/foot.php'; ?>
