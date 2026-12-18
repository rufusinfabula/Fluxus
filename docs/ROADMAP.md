# Roadmap — da installazione unica a prodotto installabile

Fluxus funziona ed è in uso quotidiano, ma finora è esistito come **una sola
installazione**, cresciuta a mano su una macchina. Questo repository serve a
trasformarlo in un pacchetto che chiunque possa installare su un Raspberry Pi
o un mini-PC, con un comando, anche senza monitor collegato.

Le fasi sono pensate per essere lavorate **una per volta**, ognuna verificabile
per conto suo. **Il numero di fase e quello di versione coincidono**: la fase 1
chiude sulla `0.1.0`, la fase 4 sulla `0.4.0`. Le fasi 5 e 6 (configurazione
guidata, immagine SD) sono state spostate alla **1.5** il 2026-11-09: dalla
`0.4.x` si va alla `1.0.0`, vedi *Verso la 1.0* più sotto.

## Punto di partenza

Cosa manca oggi, in concreto:

- ~~**Nessun installer funzionante**~~ — risolto dalla fase 3.
- ~~**Percorsi cablati nel codice**~~ — risolto dalla fase 1.
- ~~**Dipendenza da Internet per l'interfaccia**~~ — risolto dalla fase 2.
- ~~**Nessun modo di configurare la rete** se non da riga di comando~~ —
  risolto dalla fase 4.

---

## Fase 1 — Un solo punto di verità per percorsi e nomi → `0.1.0` ✅

**Fatta.** Un file di configurazione unico, letto sia dall'applicazione sia
dagli script, che stabilisce cartella dati, radice web, sottopercorso, utente di
sistema, indirizzi del server RTMP e **nome dell'istanza**.

Il nome dell'istanza è ciò che permette di installare Fluxus **due volte sulla
stessa macchina** senza collisioni: da esso derivano i nomi dei servizi, del
file di configurazione, delle regole del server web e dei permessi. Serve
subito per collaudare il pacchetto accanto a un'installazione in produzione.

Servizi, regole del server web e permessi sono diventati **modelli** con
segnaposto: la fase 3 deve solo renderli. Vedi il
[changelog](CHANGELOG.md#010) e, per il perché di ogni scelta, la sezione
*Configurazione dell'istanza* delle [note tecniche](NOTE-TECNICHE.md).

## Fase 2 — L'interfaccia funziona senza Internet → `0.2.0` ✅

**Fatta.** Fogli di stile, icone, player e font sono nel pacchetto e li serve
Fluxus stesso. Nessuna pagina chiede più niente a nessuno.

Non era una rifinitura: è la fase 4 a dipenderne. Una macchina appena portata in
un posto nuovo **non ha ancora una connessione** — se la pagina che serve a
configurare il WiFi prendesse il foglio di stile da Internet, arriverebbe senza
stile e senza icone proprio nel momento in cui serve.

Sono circa 950 KB, non i 400 preventivati: quella stima valeva per i file
compressi, e hls.js da solo è più di un terzo del totale. In cambio è sparita
una dipendenza intera — Font Awesome, 106 KB fra foglio di stile e font per due
sole icone, ora disegnate in linea. Vedi il [changelog](CHANGELOG.md#020) e
`app/assets/vendor/README.md`.

## Fase 3 — Installer e comando di gestione → `0.3.0` ✅

**Fatta.** `install.sh` installa dipendenze, cartelle, applicazione, servizi,
permessi, server web e server RTMP, inizializza il database e stampa alla fine
l'indirizzo a cui collegarsi. Rilanciarlo è il modo di aggiornare: i valori non
ripetuti si rileggono dalla configurazione esistente e i dati non si toccano.
Con opzioni per percorsi, utente, sottopercorso, istanza e porte, e senza
domande quando non c'è un terminale.

Accanto, il comando `fluxus` — uno per macchina, che conosce tutte le istanze —
per stato, aggiornamento, backup, ripristino, log e disinstallazione.

È la prima fase **collaudata sul campo e non solo a vista**: l'installazione di
prova `fluxus-dev` esiste, registra da un push RTMP, estrae le clip dai cue e
convive con quella in produzione sulla stessa macchina senza sfiorarla. Da qui
in avanti ogni fase si prova lì.

La forma `curl -fsSL .../install.sh | sudo bash` resta per quando il repository
sarà pubblico: oggi non ci sarebbe niente da scaricare senza credenziali, quindi
l'installer lavora sul sorgente che ha accanto. Vedi il
[changelog](CHANGELOG.md#030) e la sezione *Installazione* delle
[note tecniche](NOTE-TECNICHE.md).

## Fase 4 — Rete e WiFi dal browser → `0.4.0` — collaudata in parte

Una pagina Rete: stato della connessione, scansione delle reti WiFi, cambio
rete, IP fisso o automatico, nome della macchina. Ogni modifica rischiosa
(cambio WiFi, cambio IP) si applica subito ma con un ripristino automatico a
tempo se nessuno la conferma. E l'**hotspot di primo avvio**: se al boot non
trova nessuna rete conosciuta, la macchina ne apre una propria a cui
collegarsi col telefono. Vedi il [changelog](CHANGELOG.md#040) e la sezione
*Rete* delle [note tecniche](NOTE-TECNICHE.md).

**Collaudati**: stato, scansione, nome macchina, la sola logica di
rilevamento dell'hotspot. **Mai collaudati dal vivo**: l'accensione vera
dell'hotspot, il cambio di rete WiFi e il cambio di IP con il loro
ripristino. Dalla `0.4.14` questi tre sono segnati *sperimentale*
nell'interfaccia e l'hotspot è **dormiente** (installato, non abilitato). Il
loro collaudo è spostato alla 1.5, dove serve davvero.

---

## 1.0 — `1.0.0`

La 1.0 è Fluxus **completo per chi lo installa da terminale**: registra,
estrae, archivia, si installa da GitHub e si governa con `fluxus`. Niente di
non collaudato acceso di default.

- ~~**Licenza**~~ — AGPL-3.0, fatta il 2026-08-01. Vedi [LICENSE](../LICENSE) e
  la sezione *Licenza* del [README](../README.md).
- ~~Rotazione dei log~~ — fatta il 2026-08-01, decisa log per log. Vedi
  [NOTE-TECNICHE.md](NOTE-TECNICHE.md), sezione *Rotazione dei log*.
- ~~Decidere se il repository diventa pubblico~~ — pubblico dal 2026-08-01:
  <https://github.com/rufusinfabula/fluxus>.
- ~~**Fluxus Connect**~~ — marker/cue da console esterne tramite un broker
  pubblico separato (repository/prodotto a parte). Vedi
  [CHANGELOG.md](CHANGELOG.md#046) e la sezione *Fluxus Connect* delle
  [note tecniche](NOTE-TECNICHE.md).
- ~~**Catalogo verso Fluxus Connect**~~ — oltre allo stato attivo, anche
  registrazioni (storico), marker/cue, sorgenti e orari (`0.4.9`).
- ~~**Hotspot dormiente, rete sperimentale**~~ — `0.4.14`.
- ~~**Helper dei volumi allineato**~~ — `0.4.14`: la copia machine-wide era
  ancora quella dell'installazione unica di prima.
- ~~**Installazione senza password dichiarata**~~ — `0.4.14`: lo dicono
  l'installer, il README e il manuale.
- ~~**MediaMTX scaricato dall'installer**~~ — `1.0.0`: versione fissata e
  impronta SHA-256 verificata; prima l'installer avvisava e basta.
- ~~**Pulsanti "Copia" anche su `http://`**~~ — `1.0.0`.
- ~~**Installazione con un solo comando**~~ — `1.0.0`: `get.sh`, con il menu
  delle versioni; `fluxus update` scarica le correzioni e cambia versione con
  `--to`.
- ~~**Versioni e branch**~~ — `1.0.0`: si lavora su `dev`, le versioni stabili
  sono i branch `0.4`, `1.0`…, tag su tutte le versioni.
- **Installazione su una macchina pulita** — da GitHub, su un sistema appena
  scritto, senza nulla di già presente. Finora l'installer è stato provato
  solo su una macchina che aveva già le dipendenze. **Si farà sulla 1.0 già
  rilasciata** (scelta del 2026-11-09): eventuali correzioni usciranno
  come `1.1.x`, perché dal 2026-12-18 `dev` è sulla 1.1. Da controllare in particolare che
  l'installazione di NetworkManager non disturbi la rete su sistemi che non lo
  usano già (Debian/Ubuntu server).

Sotto la 1.0 valeva la regola "versione = fase". Dalla 1.0 si lavora su
`dev` e le versioni salgono una dopo l'altra; i branch stabili si spostano solo
per una decisione esplicita. Vedi la sezione *Versioni, branch e installazione
da GitHub* delle [note tecniche](NOTE-TECNICHE.md).

---

## 1.1 — Veste grafica — `1.1.0`, fatta il 2026-12-18

Tre temi dell'interfaccia, ognuno in versione **chiara e scura**:

- **Classico** — la grafica di sempre. Il chiaro resta **identico al pixel** ed
  è quello di partenza: nessuno si trova la grafica cambiata senza averla
  scelta. Lo scuro è nuovo.
- **Glass** — pannelli di vetro sfocati, luci colorate sullo sfondo: lo stesso
  sistema delle altre applicazioni della famiglia, con il rosso di Fluxus come
  accento.
- **Flat** — le forme e i colori del Glass, curve comprese, senza
  trasparenze, sfocato, luci e riflessi.

Decisioni (2026-12-18):

- **Niente utenti**: resta la password unica facoltativa. La scelta del tema
  si ricorda **nel browser**, con una chiave separata per ogni istanza, e si
  applica prima che la pagina si disegni. Nessuna migrazione del database.
- **Si sceglie da un'icona nella barra in alto**, accanto alle Impostazioni:
  tema e luce sono due scelte indipendenti, e il cambio è immediato.
- Il **rosso di Fluxus** resta il colore della registrazione (REC, STOP,
  registrazione in corso).

Com'è stata fatta:

- ~~**Classico chiaro invariato**~~ — `style.css` non è stato toccato; i colori
  scritti nelle pagine sono diventati `var(--t-…, colore di sempre)`, che nel
  Classico chiaro valgono il colore di prima. Per costruzione, non per
  confronto a foto.
- ~~**Selettore del tema**~~ — la mezzaluna nella barra in alto, `tema.js`.
- ~~**Glass, Flat, Classico scuro**~~ — `temi.css`, un foglio solo con i
  gettoni `--t-*`; il Flat è il Glass con gli effetti spenti.
- ~~**Pagina per pagina**~~ — guardate nei sei temi sul collaudo. Esclusi
  per scelta: gli editor della forma d'onda e il vetro sopra i video.
- ~~**Documentazione**~~ — manuale, note tecniche, architettura, CHANGELOG.

---

## 1.2 — Scaricare più registrazioni insieme — `1.2.0`, fatta il 2026-12-18

Richiesta del 2026-12-18. Dalla lista *Registrazioni* si selezionano più
registrazioni e si sceglie se scaricare **solo le registrazioni** o **anche
tutti i loro cue**. Arriva un unico **ZIP diviso in cartelle**, scaricato dal
browser che ha fatto la richiesta.

Decisioni (2026-12-18): i marker ci sono sempre; i cue non pronti si saltano;
niente scelta "solo cue". Le registrazioni su un disco scollegato si saltano
(restano i marker) con una nota nel `LEGGIMI.txt`; lo ZIP si chiama
`Fluxus-<data>.zip`. ZIP composto al volo, mai su disco: nessuno spazio
libero da controllare, niente da pulire.

Provata dall'utente sul collaudo il 2026-12-18. Prove fatte sul collaudo (600 MB, segmenti, cue doppi e falliti,
scaricamento interrotto a metà) e da riga di comando il percorso ZIP64, con
la soglia abbassata a 1 MB.

---

## 1.5 — Pronto all'uso

Per chi un terminale non lo usa: si accende, ci si collega dal telefono, si
configura. Erano le fasi 5 e 6 della roadmap originale, spostate dopo la 1.0
perché non aggiungono funzioni a Fluxus ma un modo diverso di consegnarlo.

- **Collaudo dal vivo della rete**: accensione dell'hotspot, cambio di rete
  WiFi e di IP con ripristino. Va fatto con un percorso di rientro
  indipendente (cavo Ethernet), meglio su un secondo Raspberry che sulla
  macchina di produzione: con una sola scheda WiFi l'hotspot toglie la rete a
  tutto il resto. Poi l'hotspot torna abilitato, e il controllo all'avvio deve
  tenere conto anche del cavo.
- **Configurazione guidata al primo accesso** (ex fase 5): nome e fuso orario,
  rete, password, archiviazione, prima sorgente. Riutilizza le parti che già
  esistono (rilevamento dei dischi, verifica di raggiungibilità di una
  sorgente). Le installazioni esistenti devono risultare già configurate.
- **Immagine SD pronta** (ex fase 6): un'immagine da scrivere su microSD con
  tutto già installato. Ogni macchina flashata deve essere **distinta dalle
  altre** — identificativo, nome host e chiavi rigenerati al primo avvio —
  altrimenti due Fluxus sulla stessa rete si pestano i piedi.

---

## Più avanti

- **Fluxus Connect e i cue scaduti — da verificare.** Dalla `0.4.13` il
  catalogo inviato a Connect (`scripts/connect_catalog_sync.php`, campo
  `clip_status`) può contenere cue con stato `expired`: la clip è stata
  cancellata alla scadenza, il cue resta. Connect sta in un repository a parte
  e non è stato controllato se mostra questo valore in modo sensato o lo
  tratta come un errore. Lasciato in sospeso per scelta il 2026-11-09.
- **Federazione multi-nodo**: lo schema del database la prevede già (tabelle
  dei nodi remoti e relativo registro), ma non esiste alcuna interfaccia né
  alcun endpoint. Da riprendere solo se serve davvero. Da non confondere con
  **Fluxus Connect** (sopra, già implementata): quella farebbe sincronizzare
  *configurazione* fra nodi Fluxus paritari (scrittura, bidirezionale), Connect
  fa vedere/seguire *stato e catalogo* (sources/schedules/registrazioni, sola
  lettura) e controllare via marker/cue a console e software di scaletta
  terzi — problemi diversi, non un sostituto l'una dell'altra. Dalla `0.4.9`
  il catalogo sources/schedules in sola lettura passa già da Connect: se un
  giorno servirà la federazione vera (scrittura fra pari), non ripartirà da
  zero ma non è comunque la stessa cosa.
- **EDIT/TRIM per cue, segmenti e file unici** → `2.0`: una sezione EDIT unica
  con tre schede — Segmenti, File unici, Cue — da cui ritagliare una porzione
  di qualunque registrazione audio e salvarla come nuova clip, con editor a
  forma d'onda (punti IN/OUT, zoom, scorciatoie da tastiera). Riprende ed
  estende il ritaglio manuale già scritto ma disattivato — copre oggi solo i
  cue audio via `edit.php`/`edit-trim.php` — allargandolo anche ai segmenti e
  ai file audio unici in un'unica vista. Vedi la sezione *TRIM/EDIT manuale —
  in quarantena* in [NOTE-TECNICHE.md](NOTE-TECNICHE.md).
- **Bitrate garantito** al posto della qualità costante, se un giorno servisse
  un tetto di spazio prevedibile per slot.
