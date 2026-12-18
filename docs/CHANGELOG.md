# Changelog

La numerazione **riparte da zero con questo repository**. Le versioni `2.x`
elencate più in basso sono la cronologia interna dell'installazione da cui il
progetto proviene: nessuno le ha mai installate come pacchetto, e sono
conservate qui perché spiegano *perché* il codice è fatto così. Le decisioni
tecniche che ne derivano stanno in [NOTE-TECNICHE.md](NOTE-TECNICHE.md).

Sotto l'1.0 **il numero di versione era il numero della fase**: la fase 1
della [roadmap](ROADMAP.md) chiude sulla `0.1.0`, e così via fino alla fase 4;
le correzioni prendevano la terza cifra. Le fasi 5 e 6 sono state spostate
alla 1.5, e dalla `0.4.16` si è passati alla `1.0.0`.

Dalla 1.0 si lavora sul branch `dev`, e le versioni salgono una dopo l'altra
(1.0.0, 1.0.1 … 1.1.0), ognuna con il suo tag `vX.Y.Z`. I branch `0.4`, `1.0`,
`1.1`… sono le versioni stabili, da cui si installa: vedi la sezione
*Versioni, branch e installazione da GitHub* delle
[note tecniche](NOTE-TECNICHE.md).

La `0.0.1` sta fuori dal conteggio: è l'estrazione del sorgente
dall'installazione unica, il lavoro che ha reso possibile la roadmap ma che
nessuna fase copre.

---

## 1.2.0

**Scaricare più registrazioni insieme** (2026-12-18).

- **Scaricare più registrazioni insieme.** Nella lista *Registrazioni*, con
  una o più righe selezionate, la barra in basso ha **Scarica**: si sceglie
  *Solo le registrazioni* o *Registrazioni e cue*, si vede quanto pesa, e
  arriva un unico `Fluxus-<data>.zip` con una cartella per registrazione
  (`V047 Sorgente 18.12.2026 10.00/`): il file o i segmenti, i marker in
  CSV/TXT/JSON (sempre) e l'FCPXML, e con i cue una cartella `cue/` con le
  clip pronte (`00-01-05 etichetta.mp4`). Un `LEGGIMI.txt` dice cosa è rimasto
  fuori: cue non pronti, registrazioni su un disco scollegato (di queste ci
  sono solo i marker), registrazioni in corso.
- Lo ZIP si compone **mentre parte** (`includes/zip_stream.php`): sul Pi non
  si scrive nessun archivio, né nginx lo accumula, e non c'è niente da
  cancellare dopo. Oltre i 4 GB usa ZIP64.

## 1.1.0

**La nuova veste grafica** (2026-12-18). Tre temi dell'interfaccia — Classico,
Glass e Flat — ognuno in versione chiara e scura, scelti da un'icona nella
barra in alto e ricordati dal browser. Il Classico chiaro, la grafica di
sempre, resta quello di partenza.

**Temi dell'interfaccia.** Nella barra in alto, accanto
all'ingranaggio, un'icona a mezzaluna apre la tendina del tema: *Classico*,
*Glass*, *Flat*, e sotto *Chiaro* / *Scuro*. Le due scelte sono indipendenti,
il cambio è immediato e resta in questo browser (`localStorage`, una chiave per
ogni installazione: collaudo e produzione sulla stessa macchina non si
scambiano il tema). Niente sul server, nessuna migrazione.

- `assets/tema.js`, nel `<head>`: scrive `data-tema` e `data-luce` su `<html>`
  prima che la pagina si disegni; aggiunge la classe `fm-temato` solo se il
  tema non è Classico chiaro.
- `assets/temi.css`, dopo `style.css`: i cinque temi nuovi, scritti una volta
  sola con i gettoni `--t-*`, e ridipinti solo sotto `.fm-temato`. Il Flat è
  il Glass con vetro, sfocato, luci e riflessi spenti.
- I colori scritti dentro le pagine e nel JavaScript (stati, esiti, tipi di
  sorgente, pulsanti CUE) diventano `var(--t-…, colore di sempre)`: nel
  Classico chiaro la variabile non esiste e vale il colore di prima.
- Restano uguali in tutti i temi: il rosso della registrazione, i lettori
  video su fondo nero, gli editor della forma d'onda (senza selettore).

Provato sul collaudo: tutte le pagine rispondono senza errori, il selettore
c'è dove deve (non nell'accesso e negli editor), e i sei temi sono stati
guardati pagina per pagina da chi mantiene il progetto, senza osservazioni.

## 1.0.1

**Database protetto.** La cartella del database diventa `2770` e il database
`0660`, utente e gruppo dell'istanza:

- **non più leggibile dagli altri utenti della macchina** — prima era `0664`
  in una cartella `0775`, e dentro ci sono l'hash della password e la chiave
  di federazione;
- **non più bloccabile per sbaglio**: un membro del gruppo (un amministratore
  che apre il database con il suo utente) creava i file `-wal`/`-shm` con il
  proprio gruppo, e PHP riceveva *"attempt to write a readonly database"*
  finché qualcuno non li sistemava — anche per sempre, se quella connessione
  veniva interrotta. Con il setgid sulla cartella quei file prendono sempre il
  gruppo dell'istanza. Aprirlo come root era già innocuo: SQLite restituisce
  i file al proprietario del database.

`install.sh` sistema i permessi anche delle installazioni esistenti
(database e `-wal`/`-shm`), un database nuovo nasce `0660`, e `fluxus restore`
lo rimette `0660`.

Sulla macchina di sviluppo l'utente del server RTMP (`mediamtx`) è stato tolto
dal gruppo `www-data`, dove l'installer non lo mette e dove non gli serve: un
servizio che riceve connessioni dalla rete non deve poter leggere o bloccare
il database.

**Caricamento dell'audio di una sessione CLOCK: limite in Impostazioni.**
Un file di 38 MB veniva rifiutato come *troppo grande*: Fluxus non fissava
nessun limite, e valevano quelli di serie di PHP (8 MB per la richiesta, 2 MB
per il file). Ora:

- nuovo riquadro **Impostazioni → Caricamenti**: il limite di tutti i giorni,
  **500 MB** se non lo si cambia;
- il server accetta fino a un **tetto** per istanza, `FLUXUS_UPLOAD_MAX_MB`
  nel file dell'istanza (2048 MB, opzione `--upload-max-mb` dell'installer),
  applicato da nginx e PHP **solo** alla pagina che riceve il caricamento: il
  `php.ini` di sistema e gli altri siti della macchina restano come sono;
- la pagina della registrazione mostra il limite, rifiuta subito un file
  troppo grande invece di caricarlo per niente, e durante l'invio mostra
  quanto è già partito;
- messaggi chiari anche quando a rifiutare è nginx (prima: *"Errore di rete"*).

Serve rilanciare l'installer (`sudo fluxus update`), che rigenera la regola di
nginx dell'istanza. Perché è fatto così: [note tecniche](NOTE-TECNICHE.md),
*Caricamenti*.

**Documentazione**: nuova pagina [SVILUPPO.md](SVILUPPO.md) che raccoglie in
un posto solo le regole di sviluppo, collaudo, rilascio e manutenzione — prima
sparse fra note tecniche, roadmap e appunti locali.

## 1.0.0

**La prima versione stabile.** Fluxus registra, estrae, archivia, si installa
da GitHub con un comando e si governa con `fluxus`. Hotspot, cambio di rete e
di IP restano sperimentali; configurazione guidata e immagine SD sono la 1.5
(vedi la [roadmap](ROADMAP.md)).

**Installazione con un solo comando**: `get.sh` chiede a GitHub quali versioni
esistono, propone l'ultima e le tre precedenti (`t` per tutte), scarica il
sorgente in `/opt/fluxus` e lancia l'installer:

```bash
bash <(curl -fsSL https://raw.githubusercontent.com/rufusinfabula/fluxus/HEAD/get.sh)
```

**Aggiornamenti da GitHub**: per un'installazione fatta così, `sudo fluxus
update` prende le correzioni della versione installata e dice se ne esiste una
più nuova; `sudo fluxus update --to 1.1` ci passa (senza numero le elenca). Un
sorgente di lavoro su `dev` si usa così com'è, come prima.

**MediaMTX scaricato dall'installer**: se manca, `install.sh` lo prende dalle
release ufficiali (v1.14.0, quella in produzione), con l'impronta SHA-256
verificata; prima avvisava e basta, e le sorgenti `rtmp-push` restavano senza
server.

**Fix**: il pulsante **Copia** dell'indirizzo RTMP nel modale delle sorgenti
non copiava niente quando l'interfaccia era aperta in `http://` (il browser
offre gli appunti moderni solo in https).

**Versioni e branch**: `main` diventa `dev`; tag su tutte le versioni dalla
0.0.1; branch stabile `0.4` sulla 0.4.16 e `1.0` su questa versione.

## 0.4.16

**Documentazione**: nuova pagina [COMANDI.md](COMANDI.md) con tutti i comandi
da terminale — `fluxus`, le opzioni principali di `install.sh`, le ricette più
usate (stato, log, backup, controllo di una registrazione in corso,
installazione da GitHub, aggiornamento, istanza di prova).

**Interfaccia**: in Impostazioni, nuovo riquadro **Comandi da terminale**. Le
ricette più usate sono già scritte con il nome dell'istanza, il percorso del
database e la cartella del sorgente, con un pulsante **Copia** (funziona anche
su `http://`, dove il browser non offre gli appunti moderni). Sotto, l'aiuto
completo del comando `fluxus` installato, letto dal vivo: non può restare
indietro rispetto alla versione che gira.

## 0.4.15

**Comando `fluxus`**: con più installazioni sulla stessa macchina e senza
`--instance`, davanti a un terminale ora chiede quale usare con un elenco
numerato (nome, versione, indirizzo), invece di fermarsi con un errore. Si
risponde con il numero o con il nome; invio vuoto esce senza fare niente.
Prima di procedere stampa il comando completo, per esempio
`→ fluxus --instance fluxus status`. Dentro uno script, in una pipe o con
`--yes` il comportamento è quello di prima: errore ed elenco delle istanze.

## 0.4.14

**Cambiato**: l'hotspot di primo avvio è **dormiente**. `install.sh` installa
`fluxus-hotspot-check.service` ma non la abilita più, e la spegne dove
un'installazione precedente l'aveva abilitata. L'accensione vera dell'hotspot
non è mai stata collaudata dal vivo, e il controllo all'avvio guarda solo il
WiFi: su una macchina collegata solo via cavo si sarebbe acceso a ogni
riavvio. Torna con il collaudo previsto per la 1.5 (vedi la
[roadmap](ROADMAP.md)).

**Interfaccia**: nella pagina Rete il cambio di rete WiFi, il cambio di
indirizzo IP e l'hotspot sono segnati **sperimentale**. Stato, ricerca delle
reti e nome macchina, già collaudati, restano come sono.

**Installazione**: alla fine `install.sh` avvisa se l'accesso è ancora senza
password, e dice dove impostarla (Impostazioni → Nodo). Lo dicono anche il
README e il manuale: un'installazione nuova nasce senza password.

**Helper dei volumi**: in produzione `/usr/local/bin/fluxus-enable-volume.sh`
era ancora la versione dell'installazione unica di prima (un solo argomento,
cartella e utente fissi), diversa da quella del sorgente che le regole sudo di
ogni istanza si aspettano. Allineato con `--volume-helper overwrite`: senza,
il pulsante **Riprova** della 0.4.11 non poteva funzionare.

## 0.4.13

**Cambiato**: la scadenza dei cue (*Max giorni per CUE clip*, *Max CUE clip*)
cancella solo il **file** della clip. Il cue resta nella puntata come
*scaduta*, con etichetta e posizione, e un pulsante **Estrai di nuovo** (freccia
circolare) nella tabella dei marker rifà la clip. Marker e cue se ne vanno dal
database solo con la loro registrazione. Prima un cue scaduto spariva del
tutto, marker compreso.

**Fix**: i giorni di un cue contano da quando la clip è stata estratta, non da
quando è nato il marker. Prima un marker di una puntata di più di 20 giorni fa,
promosso a cue, veniva estratto e cancellato al giro di pulizia successivo.
Nuova colonna `markers.clip_ready_at` (schema 8); le clip già pronte la
ricevono uguale a `created_at`, quindi la loro scadenza non cambia.

**Interfaccia**: nel modale della sorgente "Max clip per marker" e "Max giorni
clip" diventano **"Max CUE clip"** e **"Max giorni per CUE clip"**.

## 0.4.12

**Fix**: i cue video estratti da registrazioni segmentate pesavano centinaia di
MB o più di 1 GB per 2 minuti di contenuto. La lista concat che
`extract_clips.sh` passa a ffmpeg non dichiarava la durata dei segmenti, e
senza durata il demuxer concat rifiuta il seek (`could not seek to position`
nel log): ffmpeg leggeva dall'inizio del segmento e, in copia di flusso,
scriveva nel cue tutto il video precedente al punto richiesto, nascosto da una
edit list. La clip si vedeva giusta, ma conteneva fino a 48 minuti di video.
Ora ogni voce della lista ha la sua riga `duration`, misurata con ffprobe come
già si faceva per il calcolo degli offset. I cue estratti prima della
correzione restano gonfi finché non vengono rifatti.

## 0.4.11

**Fix**: un volume di storage registrato ma scollegato per un calo di
tensione USB (disco che si stacca un attimo e non si rimonta da solo) ora si
può far tornare online dalla card in Impostazioni → Archiviazione, pulsante
**"Riprova"**, senza bisogno di shell — riusa lo stesso script di
abilitazione già esistente, con l'UUID recuperato da `/etc/fstab`.

**Novità**: un disco collegato ma con filesystem che Fluxus non sa leggere
(APFS, HFS+…) ora compare in Impostazioni marcato **"illeggibile"** invece di
restare invisibile: prima la rilevazione dei dischi leggeva solo
`/proc/mounts`, e un disco mai montato non lasciava alcuna traccia in UI.
Nessuna azione possibile su queste card: solo visibilità.

## 0.4.10

**Fix**: `install.sh` non confondeva più una vera collisione di prefisso
systemd con un'istanza il cui nome è per intero il prefisso di un'altra già
installata (es. `fluxus` rispetto a `fluxus-dev`: il confronto era per
prefisso di stringa). Se non è stato chiesto un `--unit-prefix` esplicito,
ora ne assegna uno libero da solo (`<istanza>-fl1`, `-fl2`, ...) invece di
bloccarsi.

## 0.4.9

**Catalogo verso Fluxus Connect**: oltre allo stato delle registrazioni
attive, il Pi ora pubblica anche uno specchio pieno di registrazioni
(storico completo, non solo quelle in corso), marker/cue, sorgenti e orari
programmati — con la stessa whitelist di sicurezza già in vigore (mai
percorsi filesystem, PID, note interne, configurazione delle sorgenti).

- Nuovo script `scripts/connect_catalog_sync.php`, indipendente da
  `connect_sync.php` (che resta a 2s per marker/cue in tempo reale): gira
  ogni 30s via `<prefisso>-connect-catalog-sync.timer`, stessa
  configurazione (`.connect.conf`), stesso spegnimento automatico se URL/
  token sono vuoti.
- 4 nuovi endpoint riservati al Pi: `POST /api/pi/recordings.php`,
  `/markers.php`, `/sources.php`, `/schedules.php` — da aggiungere al
  repository di Fluxus Connect (non coperti da questo repository, vedi
  [NOTE-TECNICHE.md](NOTE-TECNICHE.md), sezione *Fluxus Connect*).
  Il filtro audio/video/clock e il dettaglio di una singola registrazione
  restano responsabilità di Connect, che specchia i payload e li serve
  sull'API pubblica `/api/v1/follow/*` già esistente.

## 0.4.8

**Fluxus Connect da Impostazioni**: URL e token si impostano ora dalla card
"Fluxus Connect" (Impostazioni, sopra "Nodo"), senza più modificare a mano
`.connect.conf` né rilanciare `install.sh`.

- Nuovo script privilegiato `bin/fluxus-write-connect-conf.sh` (root:root
  0755, unico per macchina, come `fluxus-enable-volume.sh`/
  `fluxus-network.sh`): scrive il file di secreti e attiva/disattiva a caldo
  `<prefisso>-connect-sync.timer`, invocato via `sudo -n` da
  `fmWriteConnectConf()` — `.connect.conf` resta `root:<gruppo> 0640`, PHP-FPM
  può leggerlo ma non scriverlo.
- Nuova regola dedicata in `config/sudoers.fluxus.in`; `install.sh` installa
  l'helper dietro lo stesso interruttore `keep`/`overwrite` degli altri due
  (`--connect-conf-helper`).
- Impostazioni: piccolo indice verticale a sinistra con un link per ciascuna
  card (Marker & Cue, Archiviazione, Rete, Fluxus Connect, Nodo), evidenzia
  quella visibile mentre si scorre.
- Pulsante "Testa connessione" nella card: verifica subito URL e token
  (`GET /api/pi/whoami.php` sul broker) senza aspettare il prossimo giro del
  timer, e mostra le sotto-chiavi configurate. Richiede che Fluxus Connect
  esponga quel nuovo endpoint (repository separato, non coperto da qui).

Vedi [NOTE-TECNICHE.md](NOTE-TECNICHE.md), sezione *Fluxus Connect* →
*Configurazione da Impostazioni* e *Pulsante "Testa connessione"*. Fuori fase
come 0.4.6: nessuna fase della roadmap copre questa capability.

## 0.4.6

**Fluxus Connect**: il Pi può ora seguire ed essere controllato (marker/cue)
da console esterne tramite Fluxus Connect, un broker pubblico separato
(repository/prodotto a parte) — stesso principio di Fluxus Remote (il Pi non
riceve mai connessioni in ingresso), stessa forma di configurazione
(`/etc/fluxus/<istanza>.connect.conf`, root:`<gruppo>`, 640).

- Ogni 2s (`scripts/connect_sync.php`, `fm-connect-sync.timer`) il Pi
  pubblica tutte le registrazioni attive e ritira dalla coda i comandi
  depositati dalle console, indirizzati con `target_id` esplicito — mai
  un'euristica lato Pi, la scelta della registrazione bersaglio è sempre
  della console.
- I marker creati via Connect riportano in interfaccia il nome della
  console che li ha inviati (nuova colonna `markers.origin_label`, schema
  v7).
- `install.sh`/`bin/fluxus` trattano il nuovo file di segreti esattamente
  come quello di Fluxus Remote: timer installato ma attivato solo se
  configurato, incluso in backup/restore/uninstall.

Vedi [NOTE-TECNICHE.md](NOTE-TECNICHE.md), sezione *Fluxus Connect*, per il
flusso completo. Fuori fase (come 0.3.1/0.3.2): nessuna fase della roadmap
copre questa capability.

## 0.4.5

Dashboard: nella sezione "Prossime registrazioni attese", quando non c'è
nessun orario programmato, non venivano più mostrate le ultime due
registrazioni come ripiego — comparivano identiche subito sotto, in "Ultime
registrazioni". Resta solo il messaggio "Nessuna registrazione in programma."

Nessuna modifica di schema.

## 0.4.4

Tre funzionalità già presenti nell'installazione di produzione, portate nel
sorgente e adattate alle sue convenzioni.

- **Dashboard**: le card con una registrazione attiva mostrano ora tempo
  trascorso e barra di avanzamento, aggiornati ogni secondo — piena verso
  l'obiettivo (`slot_duration`) per le sorgenti normali, a righe oblique
  animate e senza obiettivo per le sorgenti CLOCK (che non ne hanno mai, a
  prescindere dal valore in database).
- **`recording.php`**: guardia CLOCK sulla ricerca file su disco (mai
  eseguita per una sorgente che non ne produce), player audio singolo
  ridisegnato nello stesso stile a riga già usato per i segmenti, pulsante
  Anteprima con gli attributi `data-source-*` che gli servono, e upload
  audio CLOCK a posteriori con esito inline (niente più spinner separato),
  gestione esplicita della sessione scaduta (401 da `api/clock_upload.php`)
  e precompilazione dell'orario che non sovrascrive più un valore già
  inserito a mano.
- **Esportazione FCPXML**: le registrazioni audio/video concluse (mai
  quelle in corso, mai le CLOCK non ancora passate ad audio, mai a volume
  scollegato) possono ora esportare marker e cue in un file `.fcpxml`
  importabile in Final Cut Pro X o DaVinci Resolve, con un asset-clip per
  ogni file su disco e i marker posizionati con la stessa logica di
  `content_position()` in `extract_clips.sh`. Vedi
  [NOTE-TECNICHE.md](NOTE-TECNICHE.md) per i vincoli sui timecode allineati
  ai frame.
- Tolta dalla navbar l'icona Rete: usava `signal`, l'unica icona del set
  UIkit 3 vendorizzato vagamente in tema, ma visivamente è un fumetto di
  conversazione — fuorviante. La pagina Rete resta raggiungibile da
  Impostazioni.

Nessuna modifica di schema.

## 0.4.3

Quattro ritocchi estetici alla lista sorgenti (`sources.php`).

- La tinta di riga per tipo di media (audio/video/CLOCK) era troppo
  marcata: opacità portata dal 30% all'8%.
- Ogni riga ha ora un bordo sinistro di 3px a tinta piena, con lo stesso
  colore già usato dal badge del tipo di media.
- Più distanza fra il nome della sorgente e il bordo della tabella.
- L'icona del tipo di media nella riga si è spostata prima del nome
  invece che dopo.

Solo CSS/markup: nessuna modifica di schema o di API.

## 0.4.2

Due correzioni piccole su recording.php e sul modale Marker/Cue.

- **L'anteprima live di recording.php apriva un modale a sé**, diverso dal
  player inline già introdotto in dashboard.php dalla 0.4.1. Ora
  recording.php usa lo stesso pattern: il player nasce nella card, sotto il
  pulsante Anteprima.
- **La scorciatoia da tastiera per marker/cue lasciava una lettera residua
  nel campo etichetta** dal secondo marker in poi: il campo del modale
  precedente restava con il focus attivo dopo la chiusura, e il tasto
  premuto per il marker successivo (M o C) veniva digitato lì invece di
  riaprire il modale. Fix: il campo perde il focus alla chiusura del
  modale.

Vedi [NOTE-TECNICHE.md](NOTE-TECNICHE.md), sezione *Anteprima live*, per il
dettaglio del primo. Nessuna modifica di schema o di API.

## 0.4.0

**Rete e WiFi dal browser** ([fase 4](ROADMAP.md) della roadmap).

Fino a ieri l'unico modo di configurare la rete era da riga di comando. Ora
c'è una pagina Rete (raggiungibile dall'icona in navbar, oltre che da
Impostazioni), servita da un nuovo script privilegiato unico per la
macchina, `fluxus-network.sh`, invocato via sudo dall'interfaccia.

- **Stato, scansione, cambio rete, IP, nome macchina.** Ogni modifica
  rischiosa (cambio WiFi, cambio IP) si applica subito ma arma un
  ripristino automatico a tempo (45s): se nessuno la conferma dalla stessa
  pagina, torna da sola alla configurazione precedente. Non taglia mai
  fuori chi la sta facendo dalla stessa rete che sta cambiando.
- **Hotspot di primo avvio.** Se al boot la macchina non trova nessuna rete
  nota, ne apre una propria (`Fluxus-XXXX`, dal MAC della scheda) a cui
  collegarsi col telefono per configurarla — nessun captive portal,
  basta aprire il browser su `http://10.42.0.1`. Si chiude da sola dopo 15
  minuti se nessuno la configura, e riprova da capo. Attivabile anche a
  mano dalla pagina Rete, per rientrare da un router cambiato senza
  accesso fisico alla macchina.
- **`network-manager`** è ora fra le dipendenze installate da `install.sh`.

Vedi la sezione *Rete* delle [note tecniche](NOTE-TECNICHE.md) per il
dettaglio di design (perché NetworkManager, il meccanismo di
snapshot+rollback, le scelte sull'hotspot).

⚠️ Collaudato su `fluxus-dev`: installazione (con la nuova unit systemd
abilitata ma mai avviata dall'installer), stato, scansione, nome macchina,
e la sola logica di rilevamento dell'hotspot (che ha correttamente
riconosciuto la rete già presente senza attivarsi). **Non ancora collaudata
dal vivo l'attivazione vera e propria dell'hotspot** — su una macchina con
una sola scheda WiFi raggiunta proprio via quella rete, andrebbe fatta con
un percorso di rientro indipendente (cavo Ethernet). Eventuali correzioni
prendono `0.4.1`/`0.4.2`.

---

## 0.3.3

Nuovo tipo di sorgente **CLOCK** (`sources.media_type='clock'`): nessun
flusso, nessun file audio/video, nessun Cue — solo un registro di marker con
orario reale, per annotare eventi anche senza una diretta in corso. Avvio e
Ferma restano manuali (come le altre sorgenti) e producono comunque una riga
vera in `recordings`, visibile in `recordings.php` e apribile in
`recording.php` con inizio/fine/durata reali ed export CSV/TXT/JSON dei
marker. Le sorgenti CLOCK sono escluse dagli Orari programmati (avvio solo
manuale) e non compaiono mai come processo `record.sh` in esecuzione.

Nessuna modifica di schema (`media_type` era già testo libero), nessuna riga
di `record.sh` toccata (non viene mai invocato per questo tipo) — fuori fase
come già 0.3.1/0.3.2. Codice registrazione con prefisso **`K`** (es. `K007`),
badge **CLOCK** (ambra). Vedi "Sorgente CLOCK — marker senza flusso" in
[NOTE-TECNICHE.md](NOTE-TECNICHE.md).

## 0.3.2

Due bug in `scripts/retention_cleanup.sh`, entrambi trovati collaudando la
rotazione dei log della 0.3.1, non a vista, ed entrambi già presenti in
produzione.

- **La retention dei cue si fermava dopo ogni cancellazione.** Una variabile
  non `local` (`SRC_ID`) veniva svuotata dentro `delete_recording()` e
  corrompeva il ciclo per-sorgente più esterno: dopo aver cancellato una
  registrazione, ogni query successiva nello stesso giro per la stessa
  sorgente falliva in silenzio con un errore SQL. Fix: tre variabili rese
  `local`.
- **I marker restavano orfani dopo una cancellazione automatica.** Il lato PHP
  attiva `PRAGMA foreign_keys = ON` per ogni connessione, quindi cancellare
  una registrazione dall'interfaccia fa sparire in cascata anche i suoi
  marker. Il bash della retention no: cancellava i file delle clip ma non le
  righe in `markers`, che restavano nel database senza una registrazione a cui
  appartenere. Trovati 3 marker orfani già in produzione, lasciati lì — sono
  innocui e non si scrive nel database di produzione per una pulizia che può
  aspettare.

Vedi [NOTE-TECNICHE.md](NOTE-TECNICHE.md), sezione *Retention automatica*, per
il dettaglio di entrambi. Nessuna modifica al comportamento visibile
dall'interfaccia.

---

## 0.3.1

Non chiude una fase: tre voci dall'elenco *Prima della 1.0*, tutte lo stesso
giorno.

- **Licenza: AGPL-3.0.** Le dipendenze vendorizzate (UIkit, hls.js,
  wavesurfer.js, il font Recursive) restano ciascuna con la propria licenza
  originale, elencate in `app/assets/vendor/LICENSES/`.
- **Rotazione dei log, decisa log per log** — non con una politica unica. I
  numeri reali su un'installazione con una settimana di vita hanno spostato
  l'attenzione da dove sembrava il problema (i quattro log "di servizio",
  poche centinaia di KB in tutto) a dove lo era davvero: `fm-record-{id}.log`,
  mai cancellato, alcuni già a 19 MB.
  - `fm-record-{id}.log` non ruota: resta finché esiste la registrazione, poi
    30 giorni di grazia dalla cancellazione — automatica (`retention_cleanup.sh`)
    o manuale (`api/recordings.php`), tenute allineate apposta.
  - Gli altri cinque li ruota `logrotate`, di sistema, installato da
    `install.sh` a partire da `config/logrotate.fluxus.in`. Trovato collaudando
    e non a vista: un logrotate recente rifiuta di default una cartella di log
    scrivibile dal gruppo se quel gruppo non è `root` — e la cartella dei log di
    Fluxus lo è, apposta, perché gli script ci scrivono senza essere root. Senza
    la direttiva `su`, la rotazione non sarebbe mai partita, in silenzio.
- **Il repository è pubblico.** Prima, la storia è stata riscritta per togliere
  un indirizzo di rete locale finito per errore in `docs/MANUALE.md`: non era
  un segreto, ma la regola del progetto (niente valori di questa macchina nel
  repository) non fa eccezioni per la cronologia.

Trovato collaudando, non incluso in questa versione: un bug preesistente in
`retention_cleanup.sh` (una variabile non `local` che, dopo la cancellazione di
una registrazione, corrompe il ciclo del giro corrente) fa fallire in silenzio
la pulizia dei cue per quella sorgente nello stesso giro. Già presente prima di
questa versione, verificato anche sull'installazione in produzione.

---

## 0.3.0

**Fluxus si installa** ([fase 3](ROADMAP.md) della roadmap).

Fino a ieri questo repository era un sorgente e basta: l'installer ereditato era
fermo a una versione molto precedente e non copiava nemmeno i file
dell'applicazione, per cui ogni installazione era nata a mano. Soprattutto, non
c'era modo di **provare** una modifica se non sulla macchina che registra tutti
i giorni.

Ora ci sono `install.sh` e il comando `fluxus`, e con loro la prima
installazione di collaudo accanto a una in produzione, sulla stessa macchina,
senza che si sfiorino.

- **`install.sh`** installa dipendenze, cartelle, applicazione, script,
  configurazione, servizi, permessi, server web, server RTMP e database, e
  stampa alla fine l'indirizzo a cui collegarsi. Opzioni per percorsi, utente,
  sottopercorso, istanza e porte; senza un terminale non fa domande, così
  funziona anche dentro uno script.
- **Rilanciarlo è il modo di aggiornare**: i valori non ripetuti si rileggono
  dalla configurazione esistente, il database non viene mai toccato — se ne
  occupano l'applicazione e le sue migrazioni — e registrazioni, clip, log e
  segreti restano dove sono.
- **`--dry-run`** mostra ogni singola azione senza compierne nessuna. Con
  un'installazione in servizio a fianco non è un lusso.
- **Le guardie**: non si scrive dentro una radice web o una cartella dati che
  non portino la firma di questa istanza, non si toccano servizi con un prefisso
  altrui (i timer storici `fm-*` sono al sicuro), ci si ferma se c'è una
  registrazione in corso, e il database si apre solo come utente di Fluxus,
  mai come root.
- **Un MediaMTX per istanza**, con porte scelte fra quelle libere e i protocolli
  che Fluxus non usa spenti: il server RTMP non si può condividere, perché i
  percorsi di ingresso sono numerati per id di sorgente e due installazioni si
  sovrapporrebbero.
- **nginx**: i blocchi `location` vanno in uno snippet per istanza, incluso nel
  vhost subito dopo `server {` — l'ordine conta, o il timeout lungo
  dell'estrazione clip non viene applicato. Con copia di sicurezza, `nginx -t` e
  ripristino automatico se la verifica non passa.
- **Il comando `fluxus`** — uno per macchina, che conosce tutte le istanze — per
  `status`, `list`, `config`, `logs`, `update`, `backup`, `restore` e
  `uninstall`. Con più installazioni e nessuna indicata si ferma ed elenca:
  un'istanza indovinata, disinstallando, sarebbe quella sbagliata.
- La disinstallazione conserva i dati (`--purge` per rimuoverli) e li lascia
  riconoscibili, così reinstallando la stessa istanza li si ritrova.

`config/mediamtx.yml` è diventato il modello `config/mediamtx.yml.in`, e si
aggiunge `systemd/mediamtx.service.in`. Nessuna modifica alla registrazione,
all'estrazione delle clip o allo schema del database.

Collaudato sul campo installando `fluxus-dev` accanto all'installazione in
produzione: registrazione da push RTMP, cue in diretta, clip estratta dal timer,
aggiornamento, backup, ripristino, disinstallazione e reinstallazione sopra i
dati conservati. L'installazione in produzione non è stata sfiorata.

---

## 0.2.0

**L'interfaccia funziona senza Internet** ([fase 2](ROADMAP.md) della roadmap).

Prima, aprire una pagina di Fluxus voleva dire chiedere sei file a tre CDN
diverse: il foglio di stile e il JavaScript di UIkit, le sue icone, Font
Awesome, il font della firma, il player dell'anteprima. Su una macchina senza
connessione arrivava una pagina senza stile e senza icone — ed è esattamente la
condizione in cui si trova un Raspberry Pi appena portato in un posto nuovo,
cioè quando servirà la pagina di rete della fase 4.

Ora quei file li serve Fluxus, da `app/assets/vendor/`. Sono versionati nel
repository, non scaricati al momento dell'installazione: installare non deve
richiedere che una CDN sia raggiungibile, e l'immagine SD della fase 6 deve
poter funzionare appena accesa.

Nel dettaglio:

- UIkit 3.21.6 (stile, JavaScript e icone), hls.js 1.6.16 e il font *Recursive*
  serviti in locale; **wavesurfer.js 7.12.11** incluso anche se la pagina che lo
  usa è in quarantena, così «nessuna dipendenza esterna» resta una proprietà che
  si verifica con un grep;
- **Font Awesome eliminato**: serviva per due icone, quella del disco interno e
  quella del disco esterno, ed erano 106 KB fra foglio di stile e font. Ora sono
  disegnate in linea da `fmVolumeIcon()`, un solo punto per la pagina
  Impostazioni e per la barra dei volumi;
- di hls.js si usa la build `light`: l'anteprima è un flusso HLS a variante
  singola prodotto in casa, e le tracce audio alternative, i sottotitoli e il
  DRM che la build completa porta con sé non servono a nulla — 180 KB in meno;
- del font *Recursive* solo il sottoinsieme latino al peso 700, 23 KB: serve per
  la firma nel piè di pagina;
- ogni file porta la versione nel nome e nginx li dichiara immutabili: la cache
  del browser non può servire il file vecchio dopo un aggiornamento;
- `packaging/vendor-assets.sh` tiene l'elenco di versioni, indirizzi e impronte
  `sha256`, e rifà la cartella quando si aggiorna qualcosa.

In tutto circa 950 KB, serviti dalla rete locale una volta sola.

Nessuna modifica alla registrazione, all'estrazione delle clip o allo schema del
database.

---

## 0.1.0

**Un solo punto di verità per percorsi e nomi** ([fase 1](ROADMAP.md) della
roadmap).

Prima, ogni percorso era scritto nel codice e ripetuto in più punti: la cartella
dati compariva nell'applicazione e poi di nuovo in ognuno dei sei script,
l'utente di sistema e l'indirizzo del server RTMP in una decina di file fra
servizi, regole del server web e permessi. Ora tutto arriva da **un file di
configurazione per installazione**, letto sia dall'applicazione sia dagli
script.

Il file dichiara il **nome dell'istanza**, e da quello si ricava tutto il resto:
cartelle, sottopercorso web, nomi dei servizi, cartella creata sui dischi
esterni. È ciò che permette di installare Fluxus **due volte sulla stessa
macchina** — una in produzione e una di collaudo — senza che si tocchino, e
quindi di collaudare il pacchetto senza rischiare l'installazione che registra
tutti i giorni.

Nel dettaglio:

- configurazione dell'istanza in `/etc/fluxus/<istanza>.conf`, con le chiavi e i
  loro valori derivati documentati in
  [config/fluxus.conf.example](../config/fluxus.conf.example);
- gli script trovano la propria configurazione **partendo da dove si trovano**:
  lanciati a mano, da un timer o dall'applicazione, finiscono sempre
  sull'istanza a cui appartengono;
- servizi systemd, regole del server web e permessi diventano **modelli** con
  segnaposto, pronti per l'installer della fase 3;
- la chiave del relay esterno passa in un file separato con permessi più
  stretti, anch'esso per istanza;
- il numero di **versione** è ora uno solo: l'interfaccia mostra quello del file
  `VERSION`, non più una costante scritta a mano nel codice;
- tolto dalle Impostazioni il campo *Web base path*, che salvava un valore che
  nessuno leggeva; al suo posto la pagina mostra istanza, sottopercorso e file
  di configurazione in uso.

Nessuna modifica al comportamento della registrazione, all'estrazione delle clip
o allo schema del database. Con istanza `fluxus-media` ogni percorso coincide
con quelli di prima.

---

## 0.0.1

Primo commit del repository, **fuori dal conteggio delle fasi**. Il codice
dell'applicazione, degli script di registrazione, dei servizi e della
configurazione, estratto dall'installazione esistente e ripulito da tutto ciò
che apparteneva a quella macchina: indirizzi, etichette dei dischi, chiavi,
database.

Non è ancora installabile: è il punto di partenza da cui costruire l'installer.

> Questa voce e la successiva sono state **rinumerate a posteriori**, quando si
> è deciso che numero di fase e numero di versione dovessero coincidere. Prima
> l'estrazione era la `0.1.0` e ogni fase chiudeva sulla versione successiva al
> proprio numero, il che rendeva impossibile capire a che punto si fosse
> guardando un numero di versione da solo. Nessuna versione era stata
> etichettata né distribuita, quindi non c'era niente da rompere.

---

# Cronologia interna precedente

### 2.5.2
Anteprima dei segmenti video **in linea** nella riga sotto quella cliccata,
invece che in una finestra che copriva proprio il nome del file. Durata reale
di ogni segmento audio in elenco. Barra dei marker a posteriori compattata in
fondo alla scheda dei file. Zona pericolosa spostata in fondo alla pagina.
Piè di pagina con versione e firma.

### 2.5.1
Il percorso di ingresso delle sorgenti push **non si assume più ma si chiede al
server RTMP**: gli encoder con i campi "indirizzo" e "stream" separati li
concatenano sempre, e pubblicavano dove Fluxus non guardava.

Fine delle perdite silenziose di marker: la finestra non si chiude più prima di
sapere l'esito, non esiste più alcun errore ingoiato, le API rispondono con un
codice di errore invece che con una pagina di login, la sessione dura sei ore in
un'area propria, e i marker si possono inserire **a posteriori** indicando
l'istante.

### 2.5.0
**Archiviazione su più volumi**: registrazioni e clip possono andare su un
disco esterno, con destinazioni distinte per audio e video e possibilità di
sovrascriverle per singola sorgente. Elenco dei dischi trascinabile, disco USB
abilitabile dal browser.

### 2.4.4
Nuovo profilo di qualità video `hd` e forbice fra i profili allargata: prima
fra il più alto e il più basso c'era un fattore 2,5 di peso con qualità quasi
indistinguibili, ora il fattore è circa 5,8.

### 2.4.3
`duration_seconds` è la durata del **contenuto** e non il tempo trascorso, e le
clip vengono tagliate nel punto giusto anche quando la registrazione ha dei
buchi (stream partito in ritardo, riprese dopo una caduta).

### 2.4.2
**Watchdog di stallo**: uno stream che si congela senza chiudere la connessione
lasciava il processo di registrazione appeso a tempo indefinito, oltre la fine
dello slot e sordo al comando di stop. Corretta anche la perdita dei segmenti
non chiusi, che erano irrecuperabili.

### 2.4.1
Anteprima live riscritta su un relay locale: quella basata sul server RTMP non
ha mai funzionato su nessuna sorgente reale. Estesa anche alle sorgenti audio e
disponibile durante la registrazione. Pulsante di verifica raggiungibilità di
una sorgente.

### 2.4.0
**Ripresa automatica** della registrazione dopo una caduta dello stream, e fine
delle scritture perse per contesa sul database.

### 2.3.0
**Profili di qualità video per sorgente**, che rendono finalmente controllabile
il peso delle registrazioni: prima erano sempre in copia diretta e il peso lo
decideva interamente l'encoder a monte.

### 2.2.1
Nomi predefiniti dei marker lato server, barra di avanzamento
dell'autosalvataggio, durata dell'autosalvataggio configurabile, fix del
segmento finale vuoto quando la durata dello slot è un multiplo esatto di
quella dei segmenti.

### 2.2.0
Margini prima e dopo il click configurabili dall'interfaccia, prima erano
scritti nel codice.

### 2.1.0
**Marker da fuori LAN** tramite un relay esterno opzionale: la macchina non
riceve mai connessioni in ingresso, è lei a chiedere.

### 2.0
Supporto **video** oltre all'audio, mantenendo architettura, interfaccia e
logica dei marker. Ogni sorgente ha un tipo che determina formato di output,
parametri di codifica e funzioni disponibili.

### 1.0
Registratore **solo audio** con palinsesto, marker e ritaglio manuale delle
clip.
