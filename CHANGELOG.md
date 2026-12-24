# Changelog

Tutte le modifiche rilevanti a Openbook sono documentate in questo file.
Il formato e' ispirato a [Keep a Changelog](https://keepachangelog.com/).

Da **26.34** in poi le versioni usano il calendario `YY.settimana` e un nome
in codice (aggettivo emozionale + cibo, in inglese). Esempio: `26.34` e'
la prima stable (**Lovable Pancake**); le patch candidate successive della
stessa settimana sono `26.34.rc1`, `26.34.rc2`, … Le sezioni `0.x` restano
lo storico pre-stable.

La versione tecnica del software e' `config('openbook.version')`
(vedi `config/openbook.php`); e' la stessa esposta in NodeInfo e User-Agent.
Il footer mostra anche il nome in codice (`config('openbook.release_label')`).

Per lo stato complessivo della roadmap (fasi completate / in corso) vedi
la [roadmap](docs/roadmap.md).

## [26.48.rc1]

### Added
- In Account e privacy si può attivare la condivisione dei dati di scatto delle nuove foto, anche via ActivityPub (FEP-ee3a). I client REST possono specificare i valori per foto in `postAttachments[].mediaExif`. La condivisione è disattivata per impostazione predefinita.
- Le foto dei post remoti possono mostrare i dati di scatto ricevuti via FEP-ee3a nella galleria e a schermo intero. Le API REST li espongono per singolo allegato in `mediaExif`.
- Nella timeline e nel dettaglio dei post le foto si sfogliano con gesti,
  frecce o tastiera. Le nuove anteprime arrivano a 900 px sul lato lungo.
  Se una foto non si carica, si può leggere il testo alternativo e riprovare
  anche nel visualizzatore a piena risoluzione.
- La pagina pubblica Crediti raccoglie fonti e licenze dei componenti e dei
  dati usati da Openbook. Si apre dal menu laterale o dal fondo della pagina.
- Post, commenti e risposte sul web hanno un editor visuale per grassetto,
  corsivo, barrato e codice in linea. Il testo viene salvato in Markdown.
- Le app possono scegliere con `Accept-Language` la lingua delle notifiche REST,
  degli avvisi automatici sui contenuti sensibili e della dicitura per gli utenti
  cancellati senza modificare la lingua dell’account.
- Le app REST possono citare un post con `postQuotedPostId`. Le risposte
  includono in `postQuotedPost` un solo livello di citazione, se visibile a chi legge.
- Mastodon e gli altri server compatibili con FEP-044f possono citare
  i post pubblici locali. OpenBook approva automaticamente le richieste
  valide e revoca il permesso se il post viene eliminato o reso non pubblico.
- Le foto HDR federate mantengono il JPEG Ultra HDR e segnalano l’AVIF
  a piena risoluzione tramite `schema:encoding`. In ricezione OpenBook
  preferisce questa alternativa e riconosce le rappresentazioni multiple
  dello stesso allegato secondo la bozza FEP-1311.
- Da Admin → Immagini si può attivare libvips per conservare l’HDR dei
  JPEG Ultra HDR e degli AVIF HDR compatibili negli allegati e nelle copertine degli eventi.
  Se fallisce la conversione della principale o della miniatura, OpenBook
  riprova con GD. L’immagine Docker
  include ora GD con supporto AVIF.
- Le istanze con libvips attivo o GD in grado di leggere AVIF accettano immagini
  AVIF negli allegati e nelle copertine degli eventi, anche tramite le API
  REST di creazione dei post.
- In Admin → Applicazioni gli amministratori possono confrontare i post
  pubblici per app, piattaforma e versione dichiarate negli ultimi 7, 30 o
  90 giorni, con conteggi separati per autori locali e remoti.
- Il dettaglio web del post mostra a destra degli hashtag l’applicazione di origine
  e l’eventuale piattaforma, per esempio «Pubblicato tramite ImagoBook (iOS)».
- OpenBook invia e riceve l’applicazione di origine dei post tramite
  `generator` in ActivityPub. La versione, se indicata, è consultabile sui
  post pubblici anche se non compare nelle risposte REST.
- Le app possono indicare nome, piattaforma e versione con `postGenerator`
  alla creazione di un post via REST, anche con allegati. Il server rimuove
  gli spazi iniziali e finali prima di verificare le lunghezze. Le risposte REST
  mostrano solo nome e piattaforma quando disponibili.
- Per i nuovi post pubblicati dal sito, OpenBook registra il nome del
  software, la piattaforma web e la versione in uso al momento dell’invio.
- Le app possono elencare le conversazioni private in ordine di ultima
  attività con anteprima, stato di lettura e possibilità di risposta.
- Le app possono scorrere lo storico di una chat privata con `before` e
  recuperare i nuovi arrivi con `after`, senza segnare i messaggi come letti.
- Le app possono consultare il dettaglio di una conversazione e confermare
  la lettura fino a un messaggio ricevuto. La consultazione lascia invariata
  la lettura. Una conferma arretrata da un altro dispositivo non fa
  ricomparire messaggi già letti.
- Le app possono inviare messaggi privati via REST a una persona o in una
  conversazione esistente. Ogni messaggio può includere testo, un post,
  un profilo, un evento o un hashtag. L’invio lascia invariata la lettura
  dei messaggi precedenti.
- Ogni condivisione ricevuta in chat ha una notifica distinta, anche quando
  è accompagnata da testo. I messaggi di solo testo continuano a usare
  una notifica per conversazione. La chat segna come lette solo le notifiche
  fino all’ultimo messaggio visualizzato.
- **Condivisioni nei messaggi privati federati**. Openbook invia e riceve
  post, profili, eventi e hashtag tramite `attachment`, mantenendo un link
  leggibile anche senza testo. I link ai profili remoti puntano al server
  di origine. In ricezione resta il supporto ai riferimenti FEP-e232.
  La chat mostra la scheda se il destinatario può accedere al contenuto.
  Se i riferimenti sono discordanti, conserva il testo e i link originali.
- Le chat e le anteprime dei messaggi mostrano gli hashtag condivisi.
  Il riferimento apre la pagina del tag senza seguirlo automaticamente
  né aggiungere il messaggio al feed pubblico.
- **Hashtag nelle API REST**: dettaglio, elenco paginato dei tag seguiti
  e classifica delle tendenze come sul web. La ricerca senza filtro include
  profili e hashtag. Con `type=hashtag` o `type=profile` si ottiene una sola
  sezione. Ogni hashtag include lo stato di follow dell’utente.
- **Follow degli hashtag via REST**: i client possono consultare lo stato,
  seguire e smettere di seguire un hashtag con GET, PUT e DELETE su
  `/rest/v1/hashtags/{tag}/follow`. Come sul web, è possibile seguire
  anche un tag che l’istanza non conosce ancora.
- **Post remoti dalla ricerca per URL**: incollando il link di un post Mastodon
  o ActivityPub, Openbook recupera autore e contenuto e apre la copia locale.
  I link alle risposte aprono il commento nel thread, rispettando visibilità
  e blocchi dell’istanza.
- **Posizione nei nuovi post via REST**: l'app può inviare latitudine e longitudine
  facoltative. OpenBook associa la città vicina e salva nome, regione, paese e
  coordinate della città, anche nei post con allegati e video. Se non trova una
  città, pubblica il post senza posizione.
- **Collezioni personali di post e profili**: salvataggio e rimozione dal menu
  sotto i post o dai tre puntini di un profilo. Le raccolte pubbliche e
  private hanno una descrizione facoltativa con Markdown, hashtag e menzioni,
  visibile anche nell’elenco. Un occhio barrato indica le raccolte private nel selettore.
  I profili salvati compaiono sopra i post, con il comando Segui e lo stato
  del follow. I post continuano a rispettare visibilità e preferenze dell’autore.
  Le risposte REST dei post indicano se l’utente li ha salvati in una collezione.
- **Collezioni via REST** per consultare le raccolte dei profili, gestire le
  proprie e salvare o rimuovere post e profili anche dall’app Mobile.
  Le liste delle collezioni avanzano con `after` sia nelle API sia sul Web.
- **Collezioni di profili Mastodon** nel tab Collezioni dei profili remoti.
  Le raccolte pubbliche elencate mantengono l’ordine scelto dal curatore e
  vengono aggiornate a richiesta con una cache di 24 ore.
- **Collezioni pubbliche via ActivityPub**. Le istanze OpenBook si scambiano
  raccolte di profili e post pubblici. I peer scoprono le raccolte dal profilo
  del curatore e ricevono gli aggiornamenti delle voci pubblicabili.
  Le voci sconosciute vengono recuperate all’apertura di una collezione remota.
  La preferenza sui suggerimenti e sulle ricerche decide l’esito delle richieste
  di inclusione sugli account OpenBook, che ricevono una notifica in entrambi i casi.
  Gli aggiornamenti federati invalidano la cache delle raccolte e le modifiche
  alla descrizione vengono inviate ai peer.
- **Profili Friendica e altri profili senza `canFeature`** nelle collezioni
  pubbliche scambiate tra istanze OpenBook, nel rispetto di rifiuti e revoche.
- **Post per hashtag via REST** tramite `/rest/v1/hashtags/{tag}/posts`, con
  paginazione cronologica e i normali controlli di visibilità dei post.
- **Notifiche via REST** in `/rest/v1/me/notifications`, con lista paginata,
  conteggio delle non lette e stato di lettura aggiornabile per una o tutte.
- **Ricerca profili REST** tramite `/rest/v1/search`, con persone, bot, feed e
  community già noti all’istanza secondo le regole di ricerca del sito.

### Changed
- La scheda Account e privacy raggruppa le preferenze in due sezioni e chiarisce chi può vedere i post, inviare messaggi e seguire il profilo.
- Nel compositore web la visibilità del post è in alto a destra sopra il testo.
  Le emoji sono accanto alla formattazione. Ogni allegato ha un campo per il
  testo alternativo e si può rimuovere singolarmente. I controlli di sondaggio
  e posizione sono più compatti.
- OpenBook importa fino a 20 allegati per contenuto federato, indipendentemente
  dal limite configurato nel pannello per le pubblicazioni locali.
- Dal web e dalle REST si possono citare solo post pubblici o non elencati
  fuori dalle community private. Se l’originale diventa riservato, OpenBook
  lo nasconde e smette di inserirne il link nelle nuove risposte federate.
- Per migliorare la compatibilità con Mastodon, le nuove foto JPEG, WebP e
  AVIF vengono pubblicate in WebP 91. Con libvips, le foto HDR riconosciute
  senza trasparenza usano AVIF HDR 90 a piena risoluzione sul web e via REST
  e JPEG Ultra HDR 90 in ActivityPub. Le miniature
  locali usano AVIF 80 o WebP 88 quando disponibile. I PNG restano senza
  perdita e le GIF invariate. Nessuna modifica alle foto già pubblicate.
- **Modifica incompatibile nelle notifiche REST**. Per `directMessage` e
  `contentShared`, `notificationTarget` usa `conversationId` e `messageId`
  al posto di `postId`. Le condivisioni includono `notificationShare` solo
  finché il destinatario può accedere al contenuto.
- La Home e la timeline REST includono i post e i rilanci già visibili degli
  account con richiesta di follow in attesa. I post riservati ai follower
  restano accessibili solo dopo l'accettazione.
- **Payload REST dei post più tolleranti**: creazione e modifica ignorano i campi
  sconosciuti, anche nei metadati annidati e nelle richieste multipart. I campi
  riconosciuti mantengono le normali validazioni.
- **Intestazione dei profili più compatta**: bio e campi aggiuntivi sono mostrati
  solo nel tab Post; data d’iscrizione accanto allo username e pulsante Modifica profilo
  accanto al menu delle azioni.
- **Immagine Docker predefinita**: `compose.yaml` usa `skeyby/openbook:latest`,
  aggiornato a ogni release stabile. Per fissare una versione si può impostare
  `OPENBOOK_IMAGE`.

### Fixed
- Nel composer la posizione e la cronologia delle modifiche vengono azzerate
  alla chiusura. Le emoji funzionano anche nella finestra di composizione e
  il testo letterale con tag o entità HTML viene preservato.
- Le conversazioni con account remoti cancellati mostrano «Utente cancellato»
  sul web e restano consultabili in sola lettura. Le REST espongono
  `personStatus` in `PersonReference` e distinguono `deleted` da `inactive`
  senza mostrare l’identificativo tecnico di anonimizzazione.
- Le citazioni ricevute da Mastodon mostrano una sola scheda anche quando
  il post originale è locale. Se OpenBook non riesce a mostrarlo, conserva
  il link nel testo. «Recupera aggiornamenti» corregge anche le copie già importate.
- Ora puoi condividere in chat anche i profili dei bot remoti, dei gruppi
  e dei feed. Le app ricevevano un errore 422 anche per profili disponibili.
  Le comunità locali private e gli account sospesi restano esclusi.
- I messaggi privati federati e le loro modifiche rispettano le preferenze
  del destinatario. Con «Solo i tuoi follower» serve un follow accettato.
- Per le chat esistenti, l’aggiornamento corregge le posizioni di lettura
  riferite a messaggi propri senza segnare come letti gli arrivi successivi.
- Se una modifica in chat sostituisce un post con un link non raggiungibile,
  OpenBook conserva il nuovo link nel testo e rimuove la vecchia anteprima.
- Una risposta privata federata indirizzata a un’altra persona va nella
  chat con il nuovo destinatario. Una menzione nel testo non dà accesso
  alla chat o al messaggio tramite il suo link. Un aggiornamento remoto
  non può rendere pubblico un messaggio privato.
- La chat applica anche gli aggiornamenti del solo allegato ricevuti
  nello stesso secondo. Se il database confonde due hashtag con accenti
  diversi, viene conservato il link originale senza mostrare il tag errato.
- Dopo l’invio di un evento in chat, ricaricare la pagina non ripropone
  l’evento nel modulo di invio.
- La chat segna i messaggi come letti quando compaiono nella scheda visibile.
  Inviare un messaggio o caricare la conversazione in background lascia
  invariati i messaggi non letti e le relative notifiche.
- La chat verifica i permessi di chi legge prima di mostrare le schede
  dei contenuti condivisi, anche dopo un cambio di visibilità.
- **Commenti federati**. Le istanze possono recuperare il thread di un post
  OpenBook tramite la collezione ActivityPub `replies`, dalle risposte più
  recenti. Il totale include le risposte federate annidate e la migrazione
  riallinea i post esistenti.
- **Inoltro delle risposte federate**. OpenBook inoltra ai follower remoti
  dell’autore del post originale anche le risposte pubbliche o non elencate
  ai commenti annidati quando
  l’attività può essere verificata con la firma originale. Le modifiche e le
  cancellazioni verificabili seguono lo stesso percorso per i commenti inoltrati.
- **Destinatari dei commenti federati**. Le risposte raggiungono l’autore
  del post originale, l’autore del commento a cui si risponde e le persone
  menzionate, con destinatari JSON e consegne coerenti. La modifica raggiunge
  anche le menzioni rimosse. Il modulo di risposta propone le menzioni del
  messaggio precedente, che restano modificabili.
- **Contatori dei post via ActivityPub**: il JSON dei post locali pubblici e
  non elencati espone i totali di Mi piace, commenti e condivisioni, comprese
  le citazioni nel totale delle condivisioni.
- **Modifiche federate inoltrate**: OpenBook può aggiornare un post remoto già
  noto con la versione verificata all’origine quando l’ID dell’Update rimanda
  direttamente al post.
- **Video PeerTube federati**: i nuovi import riconoscono la copertina e
  mostrano il player PeerTube al clic su Riproduci. Se il server di origine
  disabilita il player incorporato, la copertina rimanda al video originale.
- **Conferma dei follow federati**: i follow in attesa vengono ricontrollati con
  intervalli crescenti senza registrare l’attesa come errore del job.
- **Prestazioni del feed personale con hashtag seguiti**: su MySQL, quando le
  altre fonti riempiono già la pagina, la ricerca limita gli hashtag ai post
  pubblici abbastanza recenti da entrarvi. Se serve completare la pagina, la
  ricerca può estendersi allo storico. Per chi non segue hashtag, viene saltata.
- **Orientamento delle foto JPEG**: gli allegati e le miniature rispettano
  l’orientamento EXIF, anche quando i metadati vengono rimossi al caricamento.

## [26.48] - Happy Nacho

### Added
- **Allegati nei post REST**: creazione multipart con immagini, audio e video,
  ordine e testi alternativi; risposta `201` con il post o `202` con la
  pubblicazione differita. Monitoraggio e annullamento riservati all’autore
  tramite `/rest/v1/postPublication/{postPublicationId}`, con specifica OpenAPI
  e guide API aggiornate. `/rest/v1/instance` espone i limiti effettivi di upload
  per numero, singolo allegato e richiesta complessiva, combinando OpenBook e PHP.
- **Chart Helm opzionale essenziale**: una singola istanza con web e worker
  nello stesso Pod, MySQL esterno, Secret esistente, storage persistente e
  Ingress/video opzionali. Verificato con lint, rendering e schemi Kubernetes,
  non su cluster reale.
- **Distribuzione Docker opzionale**: immagine PHP 8.5 con Apache, dipendenze
  di produzione e FFmpeg; configurazione esterna con supporto ai segreti su
  file, storage persistente e Compose distinti per build locale e immagini
  Docker Hub, con cron, worker permanenti inbox e delivery e worker video
  opzionale separati.
  Migrazioni e pulizia delle viste automatiche all’avvio web, con avvio dei
  worker subordinato alla disponibilità del sito; creazione amministratore da
  CLI e guide separate per amministratori e sviluppatori in italiano e inglese.
- **Eventi nei trend degli hashtag e miniticker in Tendenze**: creazione,
  modifica, annullamento e cancellazione degli eventi aggiornano gli stessi
  bucket dei post. Popolamento e ricalcolo includono entrambe le entità;
  Tendenze mostra per ogni tag un piccolo grafico SVG a sette giorni con una
  sola lettura dei bucket e allineamento stabile dei pulsanti Segui.
- **Storico persistente degli hashtag**: bucket giornalieri per 30 giorni e
  mensili per 24 mesi, indipendenti dalla pulizia dei post. Il dettaglio del
  tag mostra un trend Chart.js compatto nell'intestazione; Stats legge i bucket mensili invece del
  corpus dei post. Conteggi best effort senza ricevute, con correzioni limitate
  alla retention configurata, popolamento iniziale nella migrazione, ricalcolo
  opzionale e pulizia dei bucket dal cron e dalla pagina Database admin.
- **Statistiche per relay nel pannello admin**: ogni relay mostra i contenuti
  ricevuti oggi e negli ultimi sette giorni, sommando le statistiche esistenti
  per giorni UTC (oggi incluso).
- **Modifica dei commenti ai post**: voce Modifica nel menu dei propri commenti,
  con conservazione degli allegati e invio ActivityPub Update. API REST per
  elenco, dettaglio, creazione testuale, modifica e cancellazione sotto
  `/rest/v1/posts/{postId}/comments`; creazione sui post direct esclusa.
- **Visibilità pubblica configurabile**: nuovo tab in Questa istanza con modalità
  Tutto visibile, Solo contenuti locali e Tutto chiuso, più controllo di tag e
  tendenze. Post, eventi, profili, community e commenti rispettano la scelta anche
  nei frammenti e nelle citazioni. Il controllo del feed ospiti passa qui da
  Aspetto e segue la stessa modalità. I valori impliciti conservano il
  comportamento attuale; federazione e utenti autenticati restano invariati.
- **Avatar ingrandibili**: nelle pagine dei profili locali, remoti e delle
  community, cliccare l’immagine del profilo apre lo stesso visualizzatore
  delle immagini dei post, utilizzabile anche da tastiera.
- **Object storage S3 opzionale**: pagina admin `/admin/object-storage` con
  preset Cloudflare R2, Amazon S3, DigitalOcean Spaces, OVHcloud e S3 generico.
  Nuovi allegati immagine/audio/video, miniature, poster, avatar e copertine
  di profili e comunità, favicon, icone PWA e sfondo salvabili sul bucket,
  con URL pubblico diretto o streaming dall'istanza; audio/video intermediati
  supportano HEAD e intervalli byte per riproduzione e avanzamento nel player.
  Disattivare i nuovi upload conserva la lettura degli oggetti già sul bucket;
  scritture fallite non producono fallback locali e le sostituzioni conservano
  i vecchi file fino al salvataggio riuscito dei nuovi riferimenti. Parametri
  amministrativi con sola secret cifrata tramite `APP_KEY`, test di connessione
  e configurazione ricaricata dal processo video per ogni pubblicazione.
  Richiede PHP `simplexml`. I file preesistenti restano nella posizione attuale:
  strumenti di trasferimento dell'archivio e procedura completa di ripristino
  non sono inclusi.
- **Provenienza di acquisizione dei post**: metadato locale `received_via`
  registrato al primo inserimento per relay, comunità e feed RSS/Atom, con
  conservazione del contesto anche quando un Announce richiede il fetch del
  post originale. Gli aggiornamenti mantengono la provenienza iniziale;
  post locali, acquisizioni ordinarie e archivio preesistente restano NULL.
  Una piccola icona grigia di percorso nella card mostra la provenienza in
  un riquadro informativo coerente con il suggerimento Markdown dell’editor.
- **Ricerca profili e post noti**: suggerimenti e pagina `/cerca` includono
  anche bot, feed RSS/Atom e community pubbliche gia' conosciuti
  dall'istanza, oltre alle persone. L'invio dalla pagina cerca nel testo
  dei post pubblici in cache (locali e remoti); i post dei Person locali
  restano subordinati al consenso `indexable`. I suggerimenti mentre si
  digita restano su profili e hashtag.
- **API REST sperimentale, primo sprint**: endpoint `/rest/v1` per Instance,
  Me, Person/PersonReference, Post e Follow. Include Mondo e timeline personale,
  dettaglio e raccolte dei profili, ownership `/me/posts`, creazione/modifica
  di post testuali semplici, eliminazione dei propri post locali, Mi piace,
  rilanci manuali, follow e richieste ricevute con accettazione/rifiuto.
  Riusa i servizi esistenti e i controlli di visibilità, senza privilegi staff
  aggiuntivi. Contratto OpenAPI pubblico, paginazione tramite Link e confini
  ID/data, cache privata con ETag e errori Problem Details.
- **Accesso delle applicazioni esterne**: OAuth 2 Passport con Authorization
  Code/PKCE S256, login/consenso Web, client pubblici registrabili tramite
  RFC 7591 e metadata RFC 8414. Accessi revocabili dalle impostazioni senza
  chiudere la sessione Web; durata dei nuovi token configurabile in giorni
  con `OPENBOOK_OAUTH_TOKEN_DURATION` (default 365). Applicare le migrazioni
  OAuth e aggiornare le cache. Chiavi di firma generate automaticamente e
  conservate nel database cifrate con APP_KEY, senza comandi o file da gestire;
  includere database e APP_KEY nei backup. Supporto autenticato disponibile
  anche in produzione. Commenti, community, eventi,
  notifiche, hashtag e upload media
  saranno completati negli sprint successivi.
- **Segnalazioni federate (#119)**: le attività `Flag`
  vengono elaborate dall'inbox ActivityPub ordinaria e registrate come casi di
  moderazione su persone e contenuti locali, con riferimenti multipli e
  protezione dalle riconsegne. I contenuti non più disponibili risultano già
  gestiti positivamente; nessuna notifica al segnalato o sanzione automatica.
  Il pannello distingue casi locali e federati, mostra mittente, istanza,
  motivazione e riferimenti e consente revisione e archiviazione anche dopo
  l'esame. Le anteprime rispettano gli ordinari permessi di lettura, senza
  mostrare contenuti privati inaccessibili allo staff. Applicare le nuove
  migration, incluse estensione della motivazione e indici delle code.
  I provvedimenti manuali consentono di selezionare i singoli contenuti locali
  da eliminare e aprire gli strumenti utenti; admin e moderatori possono
  cancellare anche eventi e commenti evento tramite i servizi ordinari, con
  pulizia media e Delete federato senza dati della segnalazione. I provvedimenti
  sono tracciati nell’audit e gli invii ripetuti non duplicano le cancellazioni.
  Dettaglio riorganizzato in lettura e gestione del caso, con link affiancati,
  spiegazioni dei comandi e label esplicite: esaminare lascia il caso aperto,
  chiudere senza interventi archivia e il comando finale distingue la sola
  chiusura dall’eliminazione dei contenuti selezionati. I casi locali e federati
  chiusi scadono dopo 12 mesi di calendario dalla chiusura effettiva, configurabili
  con `OPENBOOK_CLOSED_REPORT_RETENTION_MONTHS` (minimo 1), nella manutenzione
  ordinaria e nel pannello Database. I casi aperti, soltanto esaminati o privi
  di data di chiusura restano conservati; dopo la scadenza rimane la ricevuta
  tecnica minima per impedire duplicati. Applicare anche la migration dell’indice
  di conservazione. La risoluzione dei profili locali gestisce anche i domini
  di sviluppo con porta, in modo coerente con quella dei contenuti. I file
  degli allegati rimossi vengono eliminati dopo il commit, così restano
  disponibili se un provvedimento viene annullato dalla transazione.
- **Retention nei grafici Stats**: linee verticali con legenda indicano le
  durate configurate per post remoti pertinenti e non pertinenti nei grafici
  temporali. Le fasce disabilitate o fuori periodo sono nascoste; durate uguali
  condividono una sola linea. Nessuna nuova query aggregata.
- **Stats**: pagina accessibile dal footer agli utenti autenticati,
  con ritmo dei post nelle ultime 360 ore complete e distribuzione delle lingue
  di post ed eventi pubblici conservati, account totali per istanza, volume
  settimanale dei post e autori attivi, trend degli hashtag, geografia dei
  contenuti, calendario degli eventi, attività delle community, immagini e video
  allegati, quota di post con sondaggio e delivery di post ed eventi per sorgente/relay,
  sommati negli stessi bucket giornalieri senza distinzione per tipo.
  La raccolta delivery è best effort, include contenuti già noti e aggiorna
  i bucket dopo il commit senza far fallire l’importazione. Nessuno storico retroattivo;
  applicare la nuova migration. I grafici caricano i dati solo
  avvicinandosi alla zona visibile. Cache condivisa con TTL da 5 minuti a un’ora;
  la «i» sotto ogni grafico mostra frequenza e una sola data di aggiornamento
  nel fuso dell’utente. In Admin → Database → Manutenzione è disponibile
  «Svuota cache delle statistiche», senza cancellare i contatori raccolti.
  Aggiornamento solo alla scadenza del TTL o su richiesta esplicita admin.
  Le statistiche aggregate includono anche gli account che non consentono
  la scoperta o l’indicizzazione, mantenendo i filtri di visibilità e moderazione.
  Aggiornare le cache di configurazione e delle route.
- **CSV dei seguiti (#117)**: nella nuova scheda «Importa ed esporta» puoi
  scaricare i seguiti in formato compatibile con Mastodon e importare un CSV.
  Il caricamento crea subito le richieste di follow, conserva quelle esistenti
  e mostra un riepilogo. Le consegne remote passano dalla normale coda in uscita.
  Aggiornare la cache delle route.
- **Impostazioni in cinque schede**: Profilo, Account e privacy, Notifiche,
  Trasferimento account e Importa ed esporta, con azioni principali allineate sotto le rispettive schede.
  Salvataggi e messaggi di errore riportano alla sezione corrispondente.
- **Partenza verso un altro server (#117)**: verifica del nuovo account tramite
  alias, conferma con password e annuncio Move ai follower remoti con il normale
  flusso di consegna. I follower locali ricevono una notifica e scelgono se
  seguire il nuovo profilo. Il vecchio account resta utilizzabile; nelle
  impostazioni puoi rimuovere l’indicazione di trasferimento e trasferirti
  nuovamente. Aggiornare la cache delle route.
- **Arrivo da un’altra istanza (#117)**: nelle impostazioni puoi dichiarare fino
  a dieci vecchi account come alias pubblici (`alsoKnownAs`) e rimuoverli.
  Il trasferimento si avvia dal server precedente; i Follow ricevuti rispettano
  l’approvazione degli account protetti. I Move verificati verso account sulla
  stessa istanza Openbook notificano i follower locali senza modificare i loro
  follow, mantenendo la scelta della #116. Post e messaggi non vengono importati.
- **Fuso orario personale**: nelle impostazioni puoi scegliere un fuso oppure
  lasciare «Automatico», che segue il dispositivo anche durante i viaggi.
  Date e orari dell'interfaccia, inclusi messaggi, sondaggi e amministrazione,
  seguono il fuso effettivo; gli ospiti usano quello del browser.
  Gli eventi mantengono il proprio orario e affiancano quello personale quando
  differisce. Il composer propone il fuso personale per i nuovi eventi.
  Gli account esistenti passano ad Automatico con la migration; log, cron e
  timestamp federati mantengono il riferimento dell'istanza.
- **Lingua finlandese**: interfaccia disponibile in «Suomi», inclusi pannello
  amministrativo, messaggi di validazione, autenticazione e paginazione.
  Selezione e rilevamento dal browser usano i flussi esistenti; i conteggi
  compatti rispettano la virgola decimale finlandese.
- **Flusso pubblico sulla home per gli ospiti**: in Aspetto, un'opzione
  (disattivata di default) sposta le informazioni sull'istanza a sinistra e
  mostra al centro i post pubblici visibili a questa istanza (locali e remoti
  già in cache), con scorrimento infinito. La colonna sinistra scorre da sola,
  anche su desktop, così il blocco in basso resta raggiungibile mentre il
  flusso centrale continua. Su schermi stretti il blocco sinistro si apre con
  una freccia. Se l'opzione è spenta, la home resta il layout attuale.
- **Sondaggi locali (#121)**: creazione dall’icona nella barra del composer, con
  2–6 opzioni di massimo 50 caratteri, aggiunta progressiva, scelta singola o
  multipla e durata da 5 minuti a 7 giorni (predefinita: un giorno). Allegati,
  video e community locali anche private seguono i flussi dei post. Definizione e visibilità restano
  fissate alla pubblicazione; il testo può essere corretto.
- **Voto e risultati (#120, #121)**: sondaggi remoti importati come `Question`
  tramite inbox, outbox, condivisioni e refresh esistenti, visibili nelle card e
  nel dettaglio. Voto definitivo, confermato alla registrazione locale e
  all’accodamento del lavoro federato; risposta personale e data del voto visibili
  anche dopo variazioni delle opzioni remote. I conteggi remoti restano quelli
  dell’origine; quelli locali sono aggiornati in modo transazionale. I risultati
  locali si mostrano dopo il voto o la chiusura, oppure con «Anteprima risultati».
  Form e link funzionano anche senza JavaScript; nessun polling dei risultati.
- **Risposte riservate all’autore (#121)**: pagina con una scheda per opzione e
  partecipanti locali/remoti paginati. Gli altri lettori vedono gli aggregati e
  la propria scelta. Le identità cancellate restano soltanto nei conteggi.
- **Federazione dei sondaggi (#120, #121)**: voti remoti recapitati al solo autore,
  senza generare commenti o messaggi. Per i sondaggi locali, pubblicazione,
  correzioni, risultati e chiusura programmata usano snapshot recuperabili e
  consegne a batch nel cron generale. Le risposte incorporate ricevute entro
  la scadenza valgono anche se elaborate dopo; quelle tramite URI richiedono
  anche il recupero in tempo. Deduplicazione, ID stabili nei retry e ricontrollo
  di accesso, audience e blocchi prima dell’invio. Intenzionalmente esclusi
  sondaggi in conversazioni private, commenti/eventi e pubblicazione verso Group
  remoti; chiusura soltanto programmata, senza modifica della scadenza.
- **Aggiornamento dello schema dei sondaggi**: modello unico `Poll` collegato al
  post; le quattro tabelle `remote_poll*` vengono rinominate in `polls`,
  `poll_options`, `poll_votes`, `poll_vote_choices`, preservando UUID, dati e voti
  già accodati. Applicare le migration e rigenerare le cache di configurazione
  e route, se usate. `openbook:cron` include `openbook:process-polls` prima della
  consegna; `openbook:deliver` consuma anche la coda database del dominio con
  driver globale `sync` o backend separato. Nessun cron aggiuntivo o worker
  permanente richiesto. Il replay storico dell’inbox preserva lo snapshot
  remoto più recente.
- **Campanella sui Group**: Mastodon tiene `notify` solo in locale e non lo
  mette nel Follow; l'Announce FEP-1b12 e' un boost e non fa suonare la
  campanella. I nuovi post sul wall di un Group locale vengono quindi
  consegnati anche come `Create` originale del Group (Note non elencata,
  `/users/{group}/avvisi/{post}`) a tutti i membri remoti, cosi' Mastodon
  puo' notificare chi ha acceso la campanella. I Follow in ingresso che
  dichiarano `notify` restano memorizzati. In locale, la campanella sul
  profilo di un Group remoto genera una notifica in-app per ogni nuovo
  post ritrasmesso dal Group.
- **Community locali, FEP-1b12 in ingresso**: un `Create` remoto (Note/Page)
  che menziona o indirizza un Group locale pubblico viene agganciato al
  wall (`posts.community_id`) e ritrasmesso con Announce del Group, come i
  post dei membri locali. I membri ricevono la notifica in-app. Per le
  community private l'autore deve essere gia' iscritto.
- **Migrazioni degli account remoti (#116)**: gli annunci `Move` verificati
  notificano i follower locali e indicano il nuovo profilo. Seguirlo resta
  una scelta esplicita dell’utente; follow precedenti e retention sono invariati.
  L’avviso compare anche quando il vecchio profilo dichiara `movedTo` durante
  la normale consultazione, senza generare notifiche.
  L’avviso è nella card sotto nome e handle; le informazioni sul profilo
  remoto sono disponibili dal globo accanto al nome.
- **Post fissati remoti**: nuova scheda «Post fissati» nei profili remoti,
  con i contenuti scelti dall'autore nel loro ordine, senza alterarli nella
  timeline ordinaria. La scheda compare solo quando ci sono post visibili.
- **Profili commemorativi remoti**: indicazione discreta nel profilo quando
  dichiarato commemorativo dal server di origine, senza limitare follow e
  interazioni.
- **Sospensione degli account remoti**: il profilo indica quando un account è
  sospeso sul server di origine e impedisce nuove interazioni, conservando i
  contenuti già importati. La riattivazione ripristina le interazioni senza
  annullare eventuali blocchi locali.
- **Campi dei profili federati**: i profili locali permettono di compilare
  fino a 8 link e informazioni aggiuntive, pubblicati anche alle altre istanze.
  I campi testuali e i link dei profili remoti vengono importati e mostrati
  sotto la bio. Entrambi i flussi gestiscono modifiche e rimozioni. Il salvataggio
  del profilo torna alla sua visualizzazione con un messaggio di conferma.
- **Lingua del post originale**: le card mostrano accanto alla data la lingua
  dichiarata dall'autore, con nome localizzato e codice di fallback.
  L'informazione viene importata e aggiornata quando attribuibile senza
  ambiguità al testo; nessuna etichetta in caso di lingua assente o multipla.
  La stessa indicazione compare anche accanto alla data dei commenti remoti.
- **Database sanity**: pulizia di like, menzioni e notifiche rimasti senza
  oggetto di riferimento, anche con retention disabilitata. Il cron ordinario,
  anche via web, la esegue una volta al giorno in un giro distinto dalla
  Maintenance. Anteprima e pulizia manuale sono disponibili nel pannello Database
  e con `openbook:database-sanity`; registro audit e contenuti presenti restano.
- **Retention dei post remoti**: due durate configurabili per Pertinenti e
  Non pertinenti, inizialmente disabilitate. Il comando dedicato
  `openbook:prune-remote-posts` offre anteprima e pulizia a batch. Alla scadenza
  elimina il thread remoto, compresi commenti locali e segnalazioni; conserva
  post locali, conversazioni dirette e originali citati da contenuti locali,
  senza inviare cancellazioni alle altre istanze.
- **Pannello Database**: tab Retention, Maintenance e Database sanity, con
  dimensione stimata dell'intero database nella testata e azioni in fondo a
  ciascuna sezione. L'anteprima retention mostra fino a 10 post per fascia,
  con link al dettaglio in una nuova scheda.
- **Anteprime dei link nei post**: i post pubblici con un solo link idoneo e
  senza immagini allegate mostrano una card Open Graph con titolo, eventuale
  immagine e descrizione, caricata senza bloccare la pagina. I link Markdown
  di menzioni e hashtag non contano come secondo link; YouTube e PeerTube
  mantengono i propri embed. I metadati sono recuperati con limiti di tempo e
  dimensione, conservati in cache e inclusi nella pulizia periodica del
  database.
- **Informazioni d'istanza per i client Mastodon**: Openbook espone
  `/api/v1/instance`, `/api/v2/instance` e `/api/v1/instance/peers` con
  metadati, limiti media e conteggi reali. L'amministrazione puo' indicare
  un'email pubblica e scegliere un account di contatto. I conteggi v1 sono
  conservati per 15 minuti nella cache configurata, l'elenco dei domini e
  gli utenti attivi per 6 ore. La v2 include gli utenti con accesso negli
  ultimi 30 giorni e le icone dell'istanza, quando presenti.
- **Condivisione automatica dei contatti**: dal menu a tre puntini sul
  profilo di un Actor seguito (locale, remoto, community pubblica o feed
  RSS/Atom) si puo' attivare la condivisione diretta dei suoi nuovi post
  pubblici. La stessa tendina include "Condividi a utente"; le spiegazioni
  lunghe si aprono in un modale con conferma. Il cron
  (`openbook:auto-announce`, richiamato da `openbook:cron` dopo inbox e
  fetch dei feed) pubblica le condivisioni dal proprio account senza
  notificare l'autore e senza ripescare i post precedenti.
- **Moderazione della timeline Mondo**: dal pannello amministrativo è possibile
  escludere i post dotati di content warning e configurare fino a 100 hashtag
  che applicano localmente un avviso generico anche quando il post originale
  non lo dichiara. La policy è retroattiva, non modifica gli oggetti ActivityPub
  in uscita e lascia i contenuti accessibili nelle altre sezioni dietro al CW.
  Quando l'esclusione da Mondo è attiva, gli hashtag configurati vengono
  nascosti anche dalla pagina e dal box laterale delle tendenze.
- **Relay ActivityPub Mastodon, Actor-based e LitePub**: il pannello amministrativo
  permette di configurare relay in ingresso e in uscita, sottoscriverli tramite
  il normale handshake `Follow`/`Accept` e controllarne separatamente le due
  direzioni. Oltre agli hub Mastodon sono supportati gli Actor tecnici
  `Application`/`Service` usati come sorgenti d'istanza da software come
  Mobilizon e Gancio, configurabili tramite identità federata o URI ActivityPub
  completo grazie al discovery WebFinger, e gli hub LitePub compatibili con
  Pleroma/Akkoma tramite Follow reciproco. Openbook espone un Actor tecnico
  `Application`, conserva la provenienza dei contenuti inoltrati e accetta dal
  relay soltanto post ed eventi pubblici; post, eventi e relativi commenti
  pubblici locali vengono consegnati ai relay attivi riutilizzando firma, coda,
  retry e blocchi di dominio gia' impiegati dalla federazione ordinaria. Anche
  i boost pubblici e i relativi annullamenti vengono distribuiti agli hub
  Mastodon-like abilitati, mantenendo l'identita' dell'Actor che condivide. Gli
  Actor remoti possono seguire `/relay` per ricevere `Announce` tecnici dei
  contenuti pubblici; le
  relative collection outbox, followers e following sono esposte senza creare
  boost o contatori sociali fittizi. Stato, ultimi scambi ed errori di consegna
  sono visibili nel pannello di controllo. Nome,
  descrizione pubblica e icona dell'istanza sono inoltre esposti nei metadati
  NodeInfo per migliorare la presentazione nei servizi federati.
- **Eventi federati ActivityPub**: Openbook importa gli oggetti `Event`
  ricevuti tramite `Create` e `Announce`, ne gestisce aggiornamenti,
  cancellazioni e audience e li presenta nella nuova sezione Eventi con
  prossimi appuntamenti, archivio, dettaglio, ricerca e hashtag. Gli utenti
  possono creare eventi pubblici o non elencati con cover, luogo fisico o
  online, timezone, hashtag e partecipazione libera, moderata o gestita su un
  sito esterno. Creazione, modifica, annullamento e cancellazione producono le
  corrispondenti attività ActivityPub e gli eventi locali sono esposti sia
  nell'outbox sia nella collection dedicata dell'Actor. È possibile esprimere
  interesse (`Like`), inviare o annullare una partecipazione
  (`Join`/`Undo`/`Leave`) e condividere un evento nei messaggi senza ampliarne
  la visibilità; gli organizzatori ricevono e gestiscono le richieste di
  partecipazione. I commenti supportano thread, media, Like, notifiche e
  federazione come `Note` collegate all'evento. Sono supportati anche refresh
  dei contatori, contenuti sensibili e tombstone; il comando
  `openbook:reprocess-inbox` permette di rimettere in coda le attività
  precedentemente ignorate dopo un aggiornamento. I profili Actor includono
  un tab Eventi con appuntamenti futuri e archivio; per gli Actor remoti
  Openbook importa opportunisticamente gli eventi pubblici dalle collection
  dedicate Mobilizon o, come fallback, dalla normale outbox ActivityPub. La
  ricerca riconosce anche gli URL di singoli eventi prima del fallback RSS;
  quando una location remota ha coordinate ma dati geografici incompleti,
  Openbook tenta di completarli tramite il catalogo locale delle citta'. Gli
  hashtag degli eventi pubblici e non elencati partecipano inoltre al calcolo
  delle tendenze insieme a quelli dei post.

### Changed
- **Verifica email prima della pubblicazione**: gli account non verificati possono
  leggere, personalizzare il profilo, seguire, mettere mi piace e ricondividere.
  Nuovi post, commenti, eventi, messaggi e community richiedono la conferma email
  anche via REST; i video pendenti attendono senza consumare tentativi. La verifica
  abilita la pubblicazione con la stessa sessione o token.
- **Pannello amministrativo riorganizzato**: Impostazioni diventa Questa istanza,
  con tab Generali, Registrazioni e policy, Contenuti e Visibilità pubblica.
  Video e Moderazione hanno pagine dedicate; Domini bloccati è un tab di
  Moderazione. Code e processi
  e Segnalazioni usano gli stessi tab di Database. Menu laterale ordinato per
  argomento con divisori discreti e salvataggi separati per ciascuna schermata.
- **Requisiti PHP e dipendenze**: requisito minimo allineato a PHP **8.4.1**
  in Composer, installer e distribuzione; documentazione di installazione
  aggiornata. La piattaforma Composer è fissata a 8.4.1 per mantenere il lock
  compatibile con il minimo supportato anche durante gli aggiornamenti su
  versioni PHP successive. Aggiornate tutte le dipendenze Composer entro le
  major esistenti, incluso Laravel **12.70.1**, con le relative correzioni di
  sicurezza.
- **Registrazione e primi passi (#103)**: selettore della lingua condiviso tra
  pagine pubbliche e applicazione autenticata. La scelta è ricordata nel browser
  per un anno, aggiorna la preferenza dell'account dopo l'accesso ed è ereditata
  dai nuovi account alla registrazione. Form, navigazione e messaggi di errore
  usano traduzioni coerenti; gli username con maiuscole vengono accettati e
  salvati in minuscolo, con controllo dei doppioni sul valore normalizzato.
  Il benvenuto nel feed propone persone, community e argomenti in tendenza,
  restando sopra i post fino a 9 persone/hashtag seguiti complessivamente.
  Community e tendenze precedono la lista di persone; «Scopri altre persone»
  resta in fondo e la lista «Dal fediverso» compare soltanto a zero seguiti.
- **Documentazione per utenti e amministratori**: guide d’uso, sondaggi,
  federazione e limiti del prodotto riscritte in italiano e inglese; istruzioni
  operative mantenute nelle guide di installazione/configurazione. Riferimenti
  a codice, test e preparazione delle release spostati in `development/`, con
  indici e collegamenti aggiornati. Chiariti chat, spostamenti degli account
  e disponibilità degli upload senza GD.
- **Homepage ospite**: nome e descrizione dell'istanza sono in evidenza;
  i riferimenti al software Openbook restano piu' in basso. I box e la
  navbar sono semitrasparenti. Dalle impostazioni admin si puo' caricare
  un'immagine di sfondo usata solo su quella pagina.
- L'elenco `/community` separa le community in «Le tue», «Locali» e
  «Remote». Ogni scheda carica progressivamente venti Group alla volta in
  ordine di handle, inclusi quelli già seguiti. Iscrizione, disiscrizione e
  annullamento delle richieste aggiornano la riga senza ricaricare la pagina.
  Le community remote note non richiedono più un iscritto locale per
  comparire nella directory; i Group non scopribili
  restano visibili solo a chi li segue o ha una richiesta in attesa.
- **Ricerca persone**: la lente e la sezione Persone di `/cerca` cercano con
  le stesse regole gli Actor locali e remoti gia' noti all'istanza. La `@`
  iniziale e' facoltativa, i nomi con spazi vengono riconosciuti e i risultati
  rispettano `discoverable` anche per i remoti. L'autocompletamento continua
  a mostrare persone e hashtag; eventi e altri contenuti restano nella pagina
  completa dopo l'invio.
- **Navbar ospite su mobile**: Eventi, Accedi e Registrati restano testuali
  su desktop; sotto i 768 px diventano icone (calendario, accesso,
  nuovo account) con etichetta accessibile, cosi' stanno su una sola riga.
- **Login persistente da mobile**: sui telefoni la casella "Resta connesso"
  e' pre-selezionata. Il cookie remember di Laravel mantiene l'accesso per
  mesi anche dopo la scadenza della sessione (2 ore). Si puo' ancora
  togliere la spunta.
- **Composer su mobile**: le icone delle opzioni di scrittura restano su
  una sola riga (niente wrap), con gap e padding della toolbar ridotti.
- Mondo mostra subito la cornice e carica separatamente i post e le persone
  "Da scoprire nel fediverso". Il primo blocco e lo scorrimento dei post usano
  lo stesso frammento HTML, senza ripetere la query dei suggerimenti; anche lo
  scorrimento di `/mondo/scopri` riceve solo le righe successive.
- Lo scorrimento infinito di `/eventi` e `/eventi/passati` carica dalle pagine
  successive solo le card degli eventi. La prima pagina e l'apertura diretta
  degli URL paginati continuano a mostrare la pagina completa, inclusa la
  sezione "I tuoi eventi" quando prevista.
- La Home mostra subito layout e composer; lo stesso endpoint `/home` carica
  poi via AJAX le card o, se il feed e' vuoto, il kit di benvenuto. Anche lo
  scorrimento scarica solo le card successive e il relativo cursore, evitando
  di ricostruire l'intera pagina a ogni blocco. In caso di errore compare un
  link per riprovare il caricamento.
- Il box laterale delle tendenze si carica quando diventa visibile sui
  desktop. La Home e le altre pagine autenticate non attendono più la query
  degli hashtag in tendenza per mostrare il layout; su viewport sotto i
  1024 px la richiesta non parte. Il risultato è conservato in cache per
  cinque minuti e aggiornato subito quando si apre `/tendenze` o cambiano
  le impostazioni che influenzano la classifica.
- **Documentazione in `/docs`**: i README inglese e italiano restano una
  pagina breve (cos'e' Openbook, installazione rapida, badge, link a sito,
  istanza e changelog). Guide complete, architettura, federazione, cron e
  roadmap sono in [`docs/`](docs/README.it.md), divise per argomento e in
  entrambe le lingue.

### Fixed
- **Prestazioni del feed personale con hashtag seguiti**: i post pubblici
  recenti vengono verificati per primi e la ricerca si estende allo storico
  quando serve a completare la pagina. Per chi non segue hashtag, questa
  ricerca viene saltata.
- **Hashtag federati**: i post con hashtag dichiarano il tipo JSON-LD
  `Hashtag`, così Mastodon può associarli alle timeline dei tag anche quando
  l'attività è firmata. La definizione è inclusa anche nei sondaggi e negli
  eventi con hashtag.
- **Emoji nei profili remoti**: le emoji personalizzate vengono mostrate anche
  nelle etichette e nei valori dei campi aggiuntivi della biografia.
- **Integrità delle statistiche di consegna**: eliminare una sorgente statistica
  elimina in cascata i suoi contatori giornalieri; il database impedisce bucket
  orfani. La migration ripulisce prima i bucket privi di sorgente. La rimozione
  di un relay continua a conservare lo storico statistico.
- **Requisiti PHP per OAuth**: Sodium dichiarato esplicitamente in Composer,
  nel controllo bloccante dell’installer e nelle guide di installazione.
  Abilitare l’estensione sia per PHP CLI sia per il sito prima del deploy.
- **Statistiche**: rimosso il filtro che escludeva gli attori `Application`
  dai conteggi degli account per istanza e dei contenuti pubblici. Restano
  applicati i controlli di visibilità e moderazione.
- **Esportazione CSV dei seguiti**: lettura dei soli campi necessari e nuovo
  indice per proprietario, stato e destinazione, per evitare scansioni complete
  e ordinamenti aggiuntivi durante l’esportazione paginata. Applicare la
  migration `2026_10_24_000000_add_follow_export_index`.
- **Ritorno dal dettaglio post**: lo stato salvato in sessione viene riallineato
  passando avanti o indietro tra le ancore, mantenendo coerente il ritorno alla
  lista anche dopo un aggiornamento della pagina.
- **Statistiche di pubblicazioni e autori**: su MySQL la query condivisa usa
  l'indice temporale esistente, riducendo il costo della scansione dello storico.
- **Statistiche degli allegati**: su MySQL la query privilegia gli allegati
  come punto di partenza del join, evitando di filtrare prima l'intero corpus.
- **Statistiche dei sondaggi**: «La voglia di chiedere» mostra il numero di
  sondaggi per settimana al posto della percentuale sui post. La query considera
  solo i contenuti con sondaggio, evitando il conteggio dell'intero corpus.
- **Statistiche geografiche**: rimossa la percentuale di contenuti con luogo
  e i relativi conteggi sull'intero corpus, che rallentavano il grafico sulle
  istanze più popolate. Restano il totale dei contenuti geotaggati e i paesi.
- **Footer**: il nome dell’istanza in fondo alla pagina rimanda alla home locale,
  come nel footer sotto il menù.
- Lo sfondo della home ospite (immagine o alone di default) resta della
  dimensione dello schermo, fisso dietro i contenuti, invece di ingrandirsi
  con il flusso pubblico.
- **Post remoti dal futuro** (#125): le date di pubblicazione future vengono
  limitate all'ora corrente al salvataggio, dopo la conversione del fuso orario.
  Gli aggiornamenti con date future conservano la data valida gia' in cache,
  evitando che lo stesso post risalga continuamente nella timeline.
- Il proprio profilo con richieste di follow in attesa non va piu' in errore
  se il richiedente e' un account remoto (senza utente locale): la lista usa
  l'Actor, come gia' fanno le richieste di iscrizione alle community.
- **Condivisione con citazione** (#107): pubblicare una citazione non aggiunge
  piu' un boost separato dell'originale nel feed personale, nel profilo o
  nelle consegne federate. Restano il contatore delle condivisioni e la
  notifica della citazione; i boost espliciti e i post delle community
  mantengono il proprio comportamento.
- Lo sfondo dell'intestazione delle card nelle liste apre il dettaglio del
  post senza anchor. Autore, data e menu mantengono i propri collegamenti;
  il nuovo link non compare nel dettaglio gia' aperto o nelle citazioni.
- **Indietro nel dettaglio post** (#105): su desktop e mobile una riga
  dedicata sotto la testata torna alla pagina interna di provenienza tramite
  la cronologia, saltando i passaggi aggiunti dai form del dettaglio. Non
  compare per accessi diretti o da siti esterni; il recupero della lista e
  dello scroll resta affidato al browser.
- Le conversazioni non lette mostrano un badge esplicito nella lista delle
  chat; lo sfondo usa una variabile CSS definita, rendendo visibile l'indicatore.
- Le notifiche push dei messaggi diretti vengono accodate anche quando la
  notifica della chat è riutilizzata. Più messaggi prima della consegna
  condividono una sola push pendente, senza riavviare il periodo di grazia.
- Il badge «Messaggi» si aggiorna tramite lo stesso polling delle notifiche,
  contando le conversazioni non lette anche mentre è aperta un'altra chat.
  La lettura di una chat aggiorna il badge anche se la notifica era già letta.
- Le chat ordinano e recuperano i messaggi per arrivo locale (`created_at`),
  includendo anche quelli federati pubblicati prima dell'ultima lettura.
  Ogni partecipante ha un cursore sull'ultimo messaggio visualizzato:
  messaggi nello stesso secondo e quelli oltre il limite di una risposta
  restano distinguibili come non letti. La data sul singolo messaggio
  continua a indicare la pubblicazione originale (`published_at`).
- Le notifiche dei messaggi diretti non si moltiplicano durante una chat:
  ogni conversazione riutilizza la stessa notifica, che torna non letta e
  rimanda al messaggio più recente quando ne arriva uno nuovo. Aprire la chat
  segna letta anche la relativa notifica. Una migration rimuove i duplicati
  già presenti, conservando la notifica più recente e lo stato non letto
  della conversazione ([issue #101](https://github.com/insicd/openbook/issues/101)).
- La chat accetta Actor `Application` remoti attivi con inbox come destinatari,
  mantenendo esclusi community e relay locale. Un handle remoto sconosciuto
  restituisce l'errore di destinatario anziche' causare un errore 500.
- Il comando `openbook:repair-federation-urls` conserva i percorsi dedicati
  dell'Actor tecnico `/relay` invece di convertirli erroneamente in
  `/users/relay` quando ripara gli URI degli Actor locali.
- Le anteprime dei link hanno un limite autonomo di 120 richieste al minuto:
  sfogliare molti post con link non consuma più il limite condiviso da ricerca,
  suggerimenti e notifiche.
- Condivisione dei post ([issue #94](https://github.com/insicd/openbook/issues/94)):
  il menu si apre anche per i visitatori e offre sempre "Copia link",
  spostato dai tre puntini. La condivisione nativa resta disponibile sui
  browser che la supportano; ripubblicazione, citazione e invio a utente
  richiedono ancora l'accesso.
- Timeline Home: la sonda cronologica considera una finestra più ampia prima
  di ricorrere alla scansione completa dei post degli Actor seguiti, evitando
  rallentamenti sulle istanze che ricevono molti contenuti tramite relay.
- Messaggi non letti ([issue #55](https://github.com/insicd/openbook/issues/55)):
  l'invio di un messaggio aggiorna lo stato di lettura del mittente, evitando
  che la propria conversazione compaia con un nuovo messaggio appena si cambia
  pagina. Lo stato non letto del destinatario resta invariato.
- Aggiornamenti federati fuori ordine
  ([issue #84](https://github.com/insicd/openbook/issues/84)): i post remoti
  conservano la versione temporale dell'oggetto ActivityPub e ignorano le
  rappresentazioni più vecchie, evitando che una `Create` ritardata possa
  ripristinare testo o allegati precedenti dopo un `Update`. Il refresh
  manuale può comunque riallineare una copia locale incompleta.
- Anteprime degli eventi ([issue #85](https://github.com/insicd/openbook/issues/85)):
  le pagine degli eventi pubblici espongono metadati Open Graph con titolo,
  descrizione e immagine di copertina per migliorare le preview nelle
  applicazioni di messaggistica e condivisione.
- Location degli eventi federati: gli array ActivityPub contenenti sia una
  `VirtualLocation` sia un `Place` conservano il luogo fisico e usano l'URL
  virtuale come collegamento di partecipazione online. Se un luogo remoto non
  espone coordinate o un indirizzo strutturato, le componenti finali
  dell'indirizzo testuale vengono confrontate in modo conservativo con il
  catalogo locale delle città per completare località, regione e paese.
- Blocchi di dominio federati: nuovi post, commenti ed eventi provenienti da
  un dominio bloccato vengono ignorati anche se inoltrati da un relay
  autorizzato o se il relativo Actor era già presente nella cache locale. Il
  controllo copre firmatario, URI dell'oggetto, attribuzioni e fetch remote,
  senza cancellare retroattivamente i contenuti già importati.
- Relay ActivityPub: gli `Announce` usati come contenitori di trasporto
  importano post ed eventi senza essere registrati come condivisioni sociali
  e senza alterarne i relativi contatori.
- Manutenzione database: la pulizia periodica rimuove dalla coda di
  pubblicazione i lavori video conclusi o falliti oltre la retention
  configurata, insieme agli allegati di staging e alle eventuali directory
  temporanee residue, senza toccare post e media gia' pubblicati.
- Condivisione di un post RSS/Atom: l'Announce federato espone una Note
  locale (`GET /posts/{id}`) con titolo e contenuto del feed, attribuita a
  un Actor proxy (`GET /feeds/{id}`), invece dell'URL dell'articolo. Le
  altre istanze possono cosi' mostrare il post completo, non solo un link.

## [26.38] - Melancholy Taco

### Added
- **Anteprime dei post condivisi**: le pagine dei post pubblici espongono
  metadati Open Graph con titolo, estratto e prima immagine o copertina video,
  permettendo alle applicazioni compatibili di generare preview piu' complete.
- **Custom emoji federate** ([issue #76](https://github.com/insicd/openbook/issues/76)):
  le emoji dichiarate nei `tag` ActivityPub vengono conservate e mostrate
  inline nei post, nei commenti, nei nomi e nelle biografie degli Actor remoti.
  Shortcode e URL sono validati, mentre i file restano ospitati sull'istanza
  di origine senza introdurre cataloghi o download locali.
- **Condivisione nativa dei post pubblici**
  ([issue #75](https://github.com/insicd/openbook/issues/75)): sui browser che
  supportano la Web Share API, il menu di condivisione permette agli utenti
  autenticati di inviare il permalink locale tramite il menu del dispositivo.
- **Follow locale degli hashtag**: dalla pagina di un tag e dall'elenco delle
  tendenze gli utenti possono seguire o smettere di seguire un hashtag. I post
  pubblici gia' conosciuti dall'istanza entrano nella Home personale senza
  duplicati; i tag seguiti restano privati e compaiono, mescolati per data agli
  Actor, soltanto nell'elenco "Seguiti" del proprietario.
- **Posizione facoltativa nei post**: il composer permette di scegliere una
  citta' dal catalogo locale GeoNames oppure di proporre quella piu' vicina
  tramite la geolocalizzazione del browser. La posizione puo' essere aggiunta,
  modificata o rimossa, viene mostrata nelle card e federata come `Place`
  ActivityStreams; sono supportate anche le location ricevute dai post remoti.
  Il catalogo `cities500` si installa o aggiorna con il comando dedicato
  `openbook:update-cities`; fino al primo import riuscito i controlli location
  restano nascosti e il resto di Openbook funziona normalmente. Le coordinate
  precise del dispositivo sono usate soltanto per la ricerca, senza essere mai
  salvate, mostrate o federate.
- **Supporto video locale opt-in**: dal pannello amministrativo si configurano
  FFmpeg/ffprobe e limiti di upload, durata, risoluzione, fps e copy-through.
  I post con video vengono salvati in staging privato, analizzati con ffprobe
  e pubblicati solo dopo l'eventuale conversione MP4 H.264/AAC e la generazione
  del poster. Il worker CLI dedicato (`openbook:process-videos`) puo' restare
  residente oppure essere richiamato da cron con `--once`; claim con lease,
  retry limitati e collegamento idempotente evitano doppie pubblicazioni. La
  home mostra i lavori in attesa/falliti e permette all'autore di eliminarli.

### Fixed
- Custom emoji federate: i nomi degli Actor ora renderizzano correttamente le
  emoji anche in notifiche, attivita', commenti, messaggi, segnalazioni e liste
  delle reazioni; nei contesti solo testuali gli shortcode dichiarati vengono
  rimossi senza alterare eventuali sequenze sconosciute.
- Commenti remoti ([issue #74](https://github.com/insicd/openbook/issues/74)):
  il timestamp ActivityPub `published` viene conservato in `created_at` sia
  per le reply ricevute in inbox sia per quelle recuperate aprendo un post;
  un successivo aggiornamento corregge anche gli orari importati in precedenza.
- Composer con allegati: l'upload usa XHR e mostra avanzamento percentuale,
  disabilitando il pulsante durante l'invio per rendere evidente che i file
  piu' grandi sono in caricamento. Errori e redirect conservano il flusso
  esistente; i post senza allegati continuano a usare il submit tradizionale.
- Actor remoti ([issue #62](https://github.com/insicd/openbook/issues/62)):
  le date di pubblicazione fuori dal range supportato da MySQL `TIMESTAMP`
  vengono ignorate, senza impedire il salvataggio del profilo.
- Dettaglio post (`GET /posts/{post}`): `PostPublicationStager` non viene
  piu' risolto nel costruttore del controller. Serve solo allo staging dei
  video in pubblicazione; iniettarlo su ogni azione faceva fallire la
  pagina se l'autoloader non aveva ancora la classe.
- Pannello Impostazioni istanza (`GET /admin/impostazioni`): `VideoCapability`
  viene usata solo se il supporto video e' attivo (o lo si sta attivando),
  non su ogni apertura della pagina.
- Inbox ActivityPub: le `Delete` di Actor o contenuti remoti gia' assenti sono
  accettate in modo idempotente; gli Actor cancellati vengono anonimizzati come
  tombstone liberando URI e handle, senza recuperare da remoto chiavi ormai non
  disponibili. Normalizzazione centralizzata degli URI e log sintetici rendono
  piu' affidabili autenticazione e diagnosi delle attivita' inoltrate.
- Interfaccia profilo e mobile: il tab media indica esplicitamente "Foto e
  video"; sugli schermi piccoli la campanella con il numero delle notifiche
  non lette resta visibile accanto al menu e porta alla pagina notifiche.
- Composer: la dimensione degli allegati viene controllata nel browser prima
  dell'upload, usando i limiti media e video configurati dall'istanza; i file
  troppo grandi vengono segnalati immediatamente senza attendere il server.

## [26.36] - Grumpy Waffle

### Added
- **Notifiche Web Push** per browser desktop e mobile, attivabili per ogni
  dispositivo da Impostazioni account. Una coppia VAPID per istanza e le
  subscription cifrate alimentano un'outbox dedicata; il poller la sopprime
  quando l'utente e' attivo, altrimenti `openbook:cron` consegna dopo 75
  secondi con testo localizzato e icona dell'istanza. Consegna best effort
  senza retry, pulizia automatica degli endpoint scaduti e click sulla
  notifica verso `/notifiche` tramite service worker.
- Menu condividi del post: voce **Condividi a utente**
  (`GET /posts/{post}/condividi-a-utente`). Apre i messaggi privati con il
  post gia' citato: scegli il destinatario e invia (commento opzionale).
  La citazione riusa `posts.quoted_post_id` come le quote pubbliche, senza
  incrementare il contatore di condivisione ne' notificare l'autore originale.
- **Condividi a utente** anche sui profili (icona accanto al messaggio
  privato): `GET /@{user}/condividi-a-utente` e
  `GET /attori/{actor}/condividi-a-utente`. Il messaggio cita il profilo
  (`posts.quoted_actor_id`) con link alla pagina Openbook locale
  (`/@username` o `/attori/{id}`), non all'URI ActivityPub originale, cosi'
  il destinatario puo' seguire da questa istanza.
- Pannello di controllo, impostazioni istanza: upload della **favicon**
  del sito. Da un'unica immagine (consigliato quadrato 512×512) vengono
  generate la favicon 32×32, l'Apple Touch Icon 180×180 (iOS) e le icone
  Android 192/512 (anche maskable) per «Aggiungi alla schermata Home»,
  piu' un web app manifest in `GET /manifest.webmanifest`.
- Profili remoti (`GET /attori/{actor}`): follower e seguiti usano i
  conteggi `totalItems` delle collection ActivityPub del server di origine,
  con cache di 24 ore (`OPENBOOK_COLLECTIONS_CACHE_TTL_HOURS`). La data di
  iscrizione arriva dal campo `published` del documento Person (o equivalenti
  JSON-LD / `createdAt`). Visitando il profilo si rilegge l'Actor se la data
  non e' ancora in cache. Si conserva anche un campione della prima pagina
  della lista (non l'intero grafo, e non nel grafo locale `follows`).
- Pannello di controllo, sezione **Aspetto** (`GET /admin/aspetto`): CSS
  personalizzato che sovrascrive il template sul sito pubblico (non sul
  pannello). Anteprima live in iframe su una pagina di esempio
  (`GET /admin/aspetto/anteprima`); il sito reale cambia solo al salvataggio.
- Impostazioni istanza: **finestra in giorni** per gli hashtag in tendenza
  (sidebar e `GET /tendenze`, default 7). I conteggi oltre 999 si mostrano
  in forma compatta (`19,6k` in italiano, `19.6k` in inglese).
- Cliccando il numero di **Mi piace** o **Condivisioni** di un post si apre
  un dropdown con chi ha reagito (`GET /posts/{post}/piace-a` e
  `GET /posts/{post}/condiviso-da`). L'icona continua a mettere mi piace o
  ad aprire il menu condividi. Senza JavaScript le stesse URL mostrano una
  pagina con l'elenco. Massimo 40 nomi, poi "e altri N". La visibilita'
  e' la stessa del post.
- Post remoti: i contatori **Mi piace** e **Condivisioni** sulle card
  usano i `totalItems` delle collection `likes`/`shares` del server di
  origine (stesso GET della Note usato per i commenti, TTL
  `OPENBOOK_REPLIES_CACHE_TTL_HOURS`). Se il totale non e' inline, al
  massimo un GET in piu' per collection, senza scaricare l'elenco
  completo. Il conteggio locale resta un pavimento. I totali arrivano
  anche dall'outbox quando si importa il post.
- Tab **Attività** sui profili Person (`GET /@{username}/attivita` e
  `GET /attori/{actor}/attivita`): stream cronologico di **commenti
  (risposte)** e **condivisioni** visibili a questa istanza, **solo per
  utenti autenticati**. I visitatori anonimi non vedono il tab e
  `/attivita` reindirizza al login. I mi piace, i post propri e i follow
  non compaiono: i post restano nel tab dedicato. Scorrimento infinito
  (`OPENBOOK_ACTIVITY_PER_PAGE`, default 20). Sui profili remoti la
  cronologia e' solo cio' che l'istanza gia' conosce (non l'outbox
  completo). Community e feed RSS non hanno il tab.
- Menu del post: voce **Modifica** per i propri post locali pubblicati
  (non i messaggi privati). Apre lo stesso composer della pubblicazione,
  in un dialog se JavaScript e' disponibile (`GET /posts/{post}/modifica`
  come fallback senza JS). Il salvataggio (`PUT /posts/{post}`) aggiorna
  testo, titolo, avviso e visibilita', consente di aggiungere allegati,
  e ritrasmette un'attivita' ActivityPub `Update` alla stessa audience.

### Changed
- Box «In tendenza» della sidebar: il titolo include la finestra in
  giorni impostata dall'istanza, es. `In tendenza (7d)`.
- Tab Foto del profilo (`GET /@{username}/foto` e
  `GET /attori/{actor}/foto`): scorrimento infinito come gli altri feed,
  al posto della paginazione a numeri di pagina. Senza JavaScript resta
  un link "Foto successive".
- Titoli dei post (campo titolo, `.ob-post__title`): stessa dimensione del
  testo del corpo, solo in grassetto. Prima ereditavano l'h2 del browser
  e risultavano sproporzionati.
- Thread dei commenti sotto al post: un solo livello di indentazione.
  Le risposte piu' profonde restano visibili nello stesso elenco, con il
  collegamento "in risposta a" verso il padre. Cliccando l'orario si apre
  la pagina del commento (`GET /comments/{comment}`): il post e i padri
  sopra, i figli sotto. I client ActivityPub continuano a ricevere la Note.
- Reply in uscita: il composer e la UI locale restano senza `@` automatico
  (reply e citazione restano distinte, una sola notifica in-app). La Note
  federata antepone pero' la menzione dell'autore a cui si risponde
  (`tag` Mention, HTML, audience `to`/`cc`), cosi' Mastodon e gli altri
  client remoti inviano la notifica che si aspettano.

### Fixed
- Allegati dei post annunciati da community remote: quando l'outbox del
  Group espone sia gli attachment originali sia una preview locale in
  `image`/`icon`, la preview non viene piu' aggiunta come seconda immagine
  alla galleria. `image` e `icon` restano il fallback per i post senza
  attachment immagine e la copertina per media video/audio.
- Reply in arrivo (locali o remote) che menzionano anche l'autore del
  post/commento padre: una sola notifica in-app. Commento/risposta e
  menzione condividono l'id del commento (`notifiable`); se il thread e'
  gia' stato notificato, la menzione non viene creata. Una menzione a
  un'altra persona nello stesso commento continua ad arrivare.

- Ottimizzazione feed personale e suggerimenti: riduce il costo delle query usate dal feed personale e dalla pagina Mondo, evitando liste di UUID materializzate in PHP e subquery correlate ripetute.
- Profili remoti: la data di iscrizione non restava vuota sugli Actor gia'
  in cache. Visitando il profilo si rilegge il documento Person e si
  accettano anche `published` in JSON-LD e `createdAt`.
- Bio nel documento Actor ActivityPub (`summary`): gli a-capo non vengono
  piu' appiattiti in un unico paragrafo. Si usa lo stesso HTML dei post
  (`<br>` per i singoli a-capo, `<p>` distinti per i paragrafi), cosi'
  Mastodon e gli altri client remoti mostrano la formattazione.
- Iscrizione a una community locale: la notifica al proprietario non dice
  piu' che l'utente «ha iniziato a seguirti». Distingue iscrizione
  (`:name si e' iscritto a :community`) e richiesta su community privata.
- HTML federato dei post (e della bio): i link agli hashtag hanno
  `rel="tag"` e `class="mention hashtag"`, come Mastodon. Senza, Mastodon
  trattava il primo hashtag come URL normale e mostrava la preview della
  pagina tag di questa istanza (`/tag/…`).
- Titolo dei post federati: la Note include `name` (oltre al fallback
  `<p><b>…</b></p>` nel content per Mastodon). Un'altra istanza Openbook
  che apre il profilo remoto mostra il titolo come titolo, senza
  duplicarlo nel corpo. Le Note vecchie, con solo il `<b>` iniziale,
  vengono riconosciute allo stesso modo.
- Query «In tendenza» su MySQL/MariaDB: su `post_hashtags` il campione
  delle statistiche InnoDB passa da 20 a 100 pagine
  (`STATS_SAMPLE_PAGES`). Con il default l'optimizer a volte partiva da
  un full scan di `hashtags` invece che dai post recenti. SQLite non e'
  toccato.
- Post in una community locale (e verso un Group remoto): l'HTML federato
  aggiunge in coda una menzione visibile `in @community@dominio` (stesso
  href del tag Mention, `class="u-url mention"`). Mastodon mostra cosi'
  l'appartenenza nel testo; audience e tag da soli non bastano. In locale
  il corpo del post resta pulito: la community resta il badge della card.

## [26.34] — Lovable Pancake

### Added
- Documento Actor ActivityPub: proprieta' Mastodon **`discoverable`** e
  **`indexable`** (FEP-5feb, namespace `http://joinmastodon.org/ns#`).
  Nelle Impostazioni, accanto alla presenza nei suggerimenti, c'e' il
  consenso all'indicizzazione dei post pubblici. Un `Update` federato
  parte quando cambiano questi flag. In ricerca locale i post/commenti
  pubblici altrui compaiono solo se l'autore ha dato il consenso
  (`indexable`); l'autore trova comunque i propri. In ingresso i flag
  remoti vengono messi in cache (`actors.discoverable` / `actors.indexable`).

### Changed
- Ricerca di un **URL**: si prova prima il Fediverso (documento Actor,
  WebFinger da path tipo `/@utente`, link HTML `application/activity+json`)
  e solo dopo un eventuale feed RSS/Atom. I profili Mastodon non vengono
  piu' importati come feed solo perche' espongono anche un RSS.

### Fixed
- Iscrizione a una **community pubblica** locale: un utente Openbook non
  riceve piu' l'errore «Non puoi seguire questo account». Il Group della
  community non ha un User collegato; il controllo sull'account attivo
  vale solo per gli Actor Person (`FollowManager`, `POST` join community).

## [0.9.1] — Allegati remoti

### Added
- **Feed RSS/Atom come contatti** (stile Friendica): dalla ricerca puoi
  incollare l'URL di un feed o di un sito con feed rintracciabile; Openbook
  crea un Actor di tipo `feed`, importa le voci come post pubblici e ti
  permette di seguirlo nella home (relazione one-way, senza ActivityPub).
  Aggiornamento periodico via `openbook:fetch-feeds` incluso in
  `openbook:cron`.
- Menu laterale: voce **Tendenze** sotto Community, con la stessa
  destinazione della pagina hashtag popolari (`/tag`).
- **Notifiche** di like e condivisione: nome e avatar di chi ha agito
  portano al suo profilo Openbook; il resto della riga (e «Vedi») resta
  sul contenuto coinvolto.

### Changed
- **Ricerca**: mentre si digita nella navbar o nella pagina `/cerca`
  compaiono suggerimenti (persone locali discoverable, account remoti gia'
  in cache, hashtag), sullo stesso schema delle menzioni. Frecce per
  selezionare, Invio sul suggerimento apre profilo/tag; Invio senza
  selezione avvia la ricerca completa. Nessuna chiamata WebFinger in
  autocomplete (`GET /cerca/suggerimenti`).
- **Condividi / repost** sui post: condivisione diretta e annullamento
  avvengono via AJAX (come i Mi piace), senza ricaricare la pagina.
- Menu condividi: **Annulla condivisione** compare solo dopo un repost
  diretto; la sola citazione con commento lascia **Condivisione diretta**
  (il contatore resta aggiornato anche per le citazioni).
- **Persone da seguire** (sidebar): su pagine hashtag e ricerca per keyword
  propone profili (locali discoverable e remoti in cache) la cui bio
  menziona il tag o la parola cercata; altrove resta il suggerimento
  predefinito. Se non ci sono corrispondenze, si ripiega sul box
  standard.
- Box **Persone da seguire**: handle lunghi vanno a capo senza spingere
  fuori dal riquadro il pulsante Segui.
- Tab **Community remote**: sezione **Community popolari su questa istanza**
  con Group remoti gia' seguiti da altri utenti locali (classificati per
  iscritti sull'istanza), con pulsante per richiedere l'iscrizione; visibile
  anche agli ospiti. Le community gia' seguite o in attesa non compaiono
  tra i suggerimenti.
- **Allegati audio** sui post: in ingresso federato (Mastodon e simili,
  `Document`/`Audio` con `audio/*`) e in uscita dal composer locale
  (MP3, OGG, WAV, M4A, FLAC, AAC); riproduzione inline con `<audio controls>`.
- **Rifiuto richiesta di follow**: notifica locale a chi aveva richiesto
  di seguire (accettazione o rifiuto da profilo protetto o da remoto via
  `Reject`).

### Fixed
- **Avviso sul contenuto**: il soffietto copre anche immagini, audio, video
  e citazioni allegate, non solo il testo del post.
- Menu condivisi: «Annulla condivisione» non compare piu' insieme a
  «Condivisione diretta» sui post non ancora ripostati (il CSS del menu
  annullava l'attributo `hidden` sui form).
- Post federati con **una sola immagine** non mostrano piu' duplicati in
  galleria quando il server remoto invia piu' varianti dello stesso file
  (es. WordPress ActivityPub con thumbnail `-150x150` e media `-1024x572`,
  o Mastodon con URL `original` e `small`): si conserva la variante a
  risoluzione piu' alta. I post gia' in cache si correggono al refresh
  remoto del documento.
- Actor remoti con **preferredUsername lungo** (tipico WordPress ActivityPub,
  che usa il dominio del blog come username, es.
  `@blog.example.com@blog.example.com`) non falliscono piu' in inserimento
  per limite MySQL su `actors.preferred_username` (esteso a 255 caratteri;
  resta 32 per gli account locali).
- Elenchi **follower / seguiti** (e box suggerimenti): gli avatar non vengono
  piu' allungati orizzontalmente dal layout flex del testo accanto.
- **Scorrimento infinito** nei feed: la paginazione usa un cursore ancorato
  all'ultimo post mostrato invece del numero di pagina, evitando duplicati
  quando arrivano nuovi post mentre si scrolla; deduplica lato client come
  rete di sicurezza. Il cursore del feed home/profilo ripete la subquery di
  `shared_at` nel WHERE (l'alias SELECT non e' usabile su MySQL/MariaDB).
  La pagina hashtag accetta correttamente la relation `BelongsToMany` dei
  post (non solo un `Builder`).
- **Create** consegnati all'inbox personale di un utente (es. messaggio
  opzionale dopo un rifiuto da bridge ActivityPub) non vengono piu' ignorati:
  vengono trattati come messaggio diretto in `/messaggi` quando non sono
  post pubblici.
- Pagine che interrogano server remoti (profili/community federate, post
  remoti, ricerca `@utente@dominio`) non mostrano piu' l'error page di
  Laravel quando l'host esterno e' irraggiungibile o va in timeout cURL:
  la richiesta fallisce in silenzio e resta visibile il contenuto gia'
  in cache locale.

## [0.9.0] — Messaggistica privata federata

### Added
- **Messaggi** (`/messaggi`): chat 1:1 con UX dedicata (lista conversazioni,
  thread, composer). I messaggi restano Note ActivityPub `direct` verso
  destinatari menzionati, compatibili con Mastodon e il resto del fediverso.
- Conversazioni stabili per coppia di Actor (locale/remoto); badge non letti
  in sidebar; notifica `direct_message` con link al thread.
- Pulsante **Messaggio** sui profili locali e remoti; i post DM aprono il
  thread anziche' la pagina post.
- Impostazione **Chi puo scriverti in privato**: chiunque, solo follower,
  nessuno (`user_settings.direct_message_policy`).
- Comando `openbook:repair-dm-comments` per spostare in `/messaggi` i reply
  DM gia' salvati per errore come commenti (`--dry-run` per anteprima).

### Changed
- Ricezione DM federati: visibilita' corretta quando `to`/`cc` contengono
  solo destinatari specifici; inbox accetta Note indirizzate a un actor
  locale anche senza tag `Mention`.
- Profili: azioni **Segui/Smetti di seguire** e messaggio (icona) sulla
  stessa riga dei contatori follower/seguiti.
- Thread messaggi: invio Ajax e aggiornamento automatico (polling ogni 5s)
  senza ricaricare la pagina.
- **Nuova conversazione** in `/messaggi`: campo destinatario con
  autocompletamento (persone locali e remoti in cache) senza passare dal profilo.
- Feed, profili, ricerca locale e media: i post collegati a conversazioni
  private (`conversation_id`) non compaiono piu' nelle timeline pubbliche,
  solo in `/messaggi`.
- Pagina **Notifiche** (`/notifiche`): scorrimento infinito al posto della
  paginazione a numeri (fallback `<noscript>` invariato).

### Fixed
- Invio messaggio: errore SQL su `conversation_reads` (chiave composta senza
  colonna `id`); aggiornamento lettura via query diretta.
- Ricezione DM federati: testo mancante in conversazione quando la Note
  arriva come stub senza `content` (typical Mastodon). OpenBook ora recupera
  il documento completo con fetch firmato come destinatario locale e unisce
  l'audience `to`/`cc` dell'attivita' Create.
- Risposte DM federate (`inReplyTo` su un messaggio privato): restano nel
  thread chat anziche' essere salvate come commenti fuori conversazione;
  riconosciuto anche il flag Mastodon `directMessage: true`, il campo
  `inReplyToAtomUri` e il `conversation_id` del messaggio padre (rete di
  sicurezza se il fetch HTTP del Note remoto perde i metadati Mastodon).
- Routing inbox riscritto: qualsiasi Note con `directMessage: true` o
  audience `direct` va sempre in conversazione, senza passare dal percorso
  commenti (elimina doppia notifica menzione + commento).

## [0.8.12] — Composer rapido dalla navbar

### Added
- Pulsante + in header/FAB: fuori dalla home apre un dialog con lo stesso
  composer della home (layout e opzioni identici); alla pubblicazione si
  va al dettaglio del post. In home resta lo scroll/focus sul composer
  inline.
- Voce **Copia link** nel menu di ogni post: copia l'URL locale del post
  negli appunti.
- Impostazione admin **Mostra amministrazione sulla home**: rende
  visibile o nasconde il blocco guest con amministratori e moderatori
  dell'istanza (default: visibile).
- Pannello admin **Database** (`/admin/database`): dimensioni e righe
  eliminabili per tabelle operative (inbox grezzo, job falliti, cache,
  sessioni, token reset); pulizia singola o totale con retention di 24 ore
  (le voci inbox `pending` non vengono mai eliminate).
- Pulizia database automatica in `openbook:cron` (`openbook:purge-database`):
  al massimo una volta ogni 24 ore, stessa retention del pannello admin.

### Fixed
- Post con GIF animate (locali o federati): le immagini inline nel content
  HTML remoto vengono estratte come allegati in galleria; gli upload locali
  conservano l'animazione (niente ricodifica GD) e nel feed si usa il file
  originale anziche' una miniatura statica. Supporto anche alle GIF Mastodon
  convertite in MP4 loop (`video/mp4` in attachment o tag `<video>` inline).
- Impostazioni admin: salvataggio solo in database; il file `.env` non viene
  piu' riscritto dal pannello (modifica manuale o installer al primo setup).
- Pagine `/regole` e `/privacy`: layout a tutta larghezza della colonna
  centrale, allineato al resto del sito (niente colonna stretta da 420px).
- Sidebar sinistra: firma in fondo con nome istanza (link alla home locale)
  e link al progetto Openbook, come nel footer globale.
- Moderazione utenti: sospensione/disabilitazione sincronizzano lo stato
  ActivityPub (`actors.status`); esclusi da "Persone da seguire" e ricerca;
  profilo sospeso oscurato, profilo disabilitato 404. Migrazione allinea i
  dati gia\' presenti.
- Hashtag con nome vuoto (es. tag ActivityPub malformati): esclusi da
  "In tendenza", dal feed e dalla creazione futura; migrazione rimuove i
  record invalidi gia\' presenti (niente piu' errore URL dopo il login).
- Like/unlike su post e commenti via Ajax: niente piu' ricarica della
  timeline che riporta in cima. Senza JS resta il redirect con anchor
  (`#post-…` / `#commento-…`).
- Nelle Note ActivityPub in uscita, i link HTML delle menzioni remote
  usano l'URI ActivityPub dell'attore (es. openb.app) e non la pagina
  locale `/attori/…`: su Mastodon e simili la menzione apre l'istanza
  di destinazione. Dentro Openbook restano i link alla cache locale.
- Firme HTTP in ingresso da tags.pub / activitypub-bot / Mastodon 4.5+:
  - `keyId` su documento CryptographicKey (`…/publickey`): si usa la PEM
    gia' in cache dall'Actor (dopo il Follow) oppure si recupera il
    documento chiave *senza* authorized fetch (i GET firmati verso
    tags.pub spesso tornano 400);
  - verifica RFC 9421 (`Signature-Input` / `Content-Digest`), anche senza
    `alg` e con spazi dopo `;` come Mastodon; fallback a draft-cavage;
    Digest `sha-256` case-insensitive.
  - Log `federation.delivery_queued` / `delivery_ok` / `delivery_rejected` /
    `delivery_skipped` per diagnosticare Follow in uscita; se l'Actor remoto
    non ha inbox in cache si ritenta un refresh prima di abbandonare.
  - Follow remoti bloccati in pending senza Accept (tags.pub / activitypub-bot
    aggiunge ai followers ma non consegna l'Accept): dopo un Follow 2xx si
    verifica la collection `followers` remota e si conferma in locale
    (`openbook:confirm-outgoing-follows` nel cron).
  Sblocca Accept/follow-back da bot come `@_followback@tags.pub`.
- Announce (boost) da Person/bot di Note remote non ancora in cache: si
  recupera/incorpora il post come gia' per i Group, cosi' le ricondivisioni
  di bot seguiti (es. tags.pub) compaiono nel feed. Prima venivano ignorate
  se l'oggetto non era un post locale gia' presente in DB. Se l'Announce
  porta solo l'URI (tipico tags.pub), si recupera anche l'Actor autore
  remoto via fetch — senza di cio' restavano `ignored` in `inbox_items`.
- Citazioni remote (`quoteUrl` / `quote` FEP-044f / `_misskey_quote`): il
  post citato viene recuperato in cache e mostrato nella card annidata
  (`ob-post__quote`), togliendo dal testo il fallback "RE: …" / link nudo.
- "Recupera aggiornamenti" su un post remoto con un proprio commento locale
  nella collection replies: non fallisce piu' con UniqueConstraint (non si
  tenta di re-ingerire il commento locale ne' di creare un Actor remoto
  sul dominio dell'istanza).
- Inbox forwarding ActivityPub: se la firma HTTP e' di un Actor diverso da
  `activity.actor` (tipico delle risposte inoltrate), si autentica l'attivita'
  in ordine con (1) Linked Data Signature `RsaSignature2017` (stile Mastodon)
  e (2) GET same-origin sull'id dichiarato. Le attivita' in uscita vengono
  firmate anche con LD Signature, cosi' i peer possono inoltrarle. Sblocca i
  commenti remoti ai thread che prima restavano `actor_mismatch`.

## [0.8.11] — Deploy e aggiornamenti guidati su shared hosting

### Added
- Bootstrap `setup-openbook.php`: wizard pre-Laravel che scarica la release
  ufficiale da about.openb.app (zip + SHA-256), prepara `.env` / `.htaccess`
  e avvia `/install`.
- Pannello admin **Aggiornamenti**: confronta la versione locale con
  `releases/latest.json`, applica l'archivio preservando `.env` e `storage/`,
  esegue le migration e registra l'azione in audit.
- Script `bin/build-release.sh` e template in `distribution/` per pubblicare
  pacchetti shared hosting (con `vendor/`) e il manifesto JSON.
- Elenco membri delle community pubbliche (`/c/{slug}/membri`) con infinite
  scroll, come follower/seguiti.
- Impostazioni community per il creatore: avatar e copertina (come i profili),
  piu' nome e descrizione, con `Update` ActivityPub ai follower del Group.

### Changed
- Getting Started del README centrato sul flusso setup + about.openb.app;
  resta documentata anche l'installazione classica con Composer.

### Fixed
- Follow da istanze remote verso community pubbliche Openbook: Accept con
  `to` (compatibile Lemmy), risoluzione dell'URI profilo `/c/{slug}`,
  consegna sulla `sharedInbox` del richiedente e auto-accettazione dei
  Follow pending verso Group locali aperti (cosi' la join non resta
  "in attesa" e `members_count` si aggiorna).
- Timestamp `published` remoti con offset (es. `+02:00` di ziobudda.org /
  Friendica): convertiti al timezone dell'app prima del salvataggio, cosi'
  nel feed non compare piu' "tra xx min/ore" al posto del tempo trascorso.

## [0.8.10] — Onboarding, menzioni e recupero post remoti

### Added
- Welcome kit sulla home vuota: suggerimenti di staff, persone locali e
  account remoti noti, con link a Mondo e alle community.
- Notifica ai membri locali quando qualcuno pubblica in una community.
- Autocomplete `@` nel composer di post e commenti (utenti locali e remoti
  gia' in cache).
- Voce di menu "Recupera aggiornamenti" sui post remoti: ri-scarica la Note
  e forza il fetch delle replies, ignorando il TTL.
- Dopo la pubblicazione di un post normale, redirect alla pagina del post
  (non piu' solo alla home).
- Privacy policy gestibile dal pannello admin (Markdown), pagina pubblica
  `/privacy` e link in footer e sidebar.
- Markdown ampio (GFM) in post e commenti: grassetto, corsivo, titoli,
  elenchi, citazioni, codice, tabelle, barrato e link; hashtag/menzioni
  restano linkificati. Le immagini Markdown sono ignorate (usare gli
  allegati).
- Allegati immagine su commenti e risposte (stessi limiti dei post), con
  galleria/lightbox in thread e `attachment` ActivityPub in uscita e in
  ingresso.

### Changed
- Gli elenchi follower/seguiti usano lo scorrimento infinito come gli altri
  feed (la paginazione classica resta solo in `<noscript>`).
- Composer unificato per post, commenti e risposte: tip Markdown dietro
  icona info, Pubblica a tutta larghezza sotto le opzioni, pannelli a
  fisarmonica e layout piu' usabile su mobile (senza community nei
  commenti).

- Le community private compaiono nell'elenco locali per il creatore e per
  lo staff dell'istanza (badge "Privata"); gli altri utenti vedono solo le
  pubbliche.
- La pagina di attesa MySQL (connessioni transienti) e' uno schermo di
  caricamento con retry automatico e backoff, non piu' un messaggio di
  "servizio non disponibile".
- Ricerca con `#tag`: un solo hashtag trovato apre direttamente la pagina
  del tag; con piu' risultati resta l'elenco di ricerca.
- Hashtag e menzioni nei post remoti puntano alle pagine locali di Openbook
  (o alla ricerca federata `user@dominio` se l'attore non e' ancora in cache).
- La registrazione atterra sulla home con il welcome kit, non sul profilo.

### Fixed
- La mail di verifica veniva inviata due volte alla registrazione (listener
  `Registered` duplicato rispetto a quello di Laravel).
- A capo nei post/commenti federati verso Mastodon: niente piu' newline
  residui dopo `<br>` che raddoppiavano le interruzioni di riga.

## [0.8.9] — Profili Threads senza cronologia outbox

### Changed
- I profili `@utente@threads.net` spiegano perche' l'elenco post e' vuoto:
  Threads non espone l'outbox ActivityPub (solo stub/`404`). I post arrivano
  solo in push dopo un Follow, se l'account ha abilitato la condivisione sul
  Fediverso. Non e' un difetto di Openbook: stesso limite noto su Mastodon,
  Ghost ActivityPub, ecc.

## [0.8.8] — Avatar Threads: URL lunghi

### Fixed
- La ricerca di profili Threads/Instagram (es. `@barackobama@threads.net`)
  falliva perche' `actors.icon_url` / `image_url` erano VARCHAR(255) e gli
  URL CDN firmati superano facilmente quel limite. Ora accettano fino a
  2048 caratteri.

## [0.8.7] — Commenti in community private

### Fixed
- I commenti ai post di community private non vengono piu' consegnati ai
  follower dell'autore del commento ne' marcati `as:Public`: audience e
  fan-out restano sui membri remoti del Group. In locale solo chi puo'
  vedere il post puo' commentarlo.

## [0.8.6] — Community private: post non pubblici

### Fixed
- I post nelle community private non sono piu' trattati come pubblici sul
  Fediverso ne' sui feed/profili di chi non e' membro: `visibleTo` richiede
  l'iscrizione al Group, niente Create ai follower dell'autore, audience e
  Announce senza `as:Public`, outbox e feed Locale/Mondo senza quei contenuti.
  Il wall della community resta leggibile ai membri accettati e all'autore.

## [0.8.5] — Community private: richiesta di iscrizione

### Fixed
- Visitare il link di una community privata non restituisce piu' 403 ai
  non-membri: si vede la pagina (nome, descrizione) con "Richiedi iscrizione"
  (o login per gli ospiti). Il wall resta nascosto fino all'accettazione della
  richiesta da parte del proprietario/moderatore.

## [0.8.4] — Profili Wafrn: post da API blog

### Fixed
- Le istanze Wafrn espongono un outbox ActivityPub vuoto (`200 OK` senza
  collection). Visitando un profilo `@utente@istanza.wafrn`, Openbook ricade
  sull'API pubblica `/api/v2/blog?id=…`, recupera i post pubblici/non elencati
  e preferisce il documento Note in `/fediverse/post/{id}` (con fallback
  sintetico se il GET AP risponde 401).

## [0.8.3] — Elenco completo "Da scoprire" su Mondo

### Added
- Link "Vedi altro" sotto i 5 suggerimenti remoti della pagina Mondo; apre
  `/mondo/scopri` con l'elenco completo degli account suggeriti, con
  scorrimento infinito come gli altri feed (paginazione classica in
  `<noscript>`).

## [0.8.2] — Fallback Atom per outbox Pixelfed

### Fixed
- Molte istanze Pixelfed espongono un outbox ActivityPub "stub" (solo
  `totalItems`, senza `first`/`orderedItems`): visitando un profilo remoto
  Openbook ricade sul feed Atom `{actor}.atom`, recupera le Note AP e le
  immagini in allegato. Ritenta anche dentro il TTL se la cache e' ancora
  vuota.

## [0.8.1] — Rullino fotografico sul profilo

### Added
- Tab Post / Foto sui profili locali (`/@utente/foto`) e remoti
  (`/attori/{id}/foto`): griglia di tutte le immagini allegate ai post
  visibili, con lightbox e link al post di origine.

## [0.8.0] — Interoperabilita' Fediverso (Article, Video, media remoti)

### Added
- Ingestione di oggetti ActivityStreams `Article` (WordPress, WriteFreely),
  `Video` (PeerTube) e `Image`, oltre a `Note`/`Page` gia' supportati.
- Allegati immagine remoti (`attachment` / anteprime): salvati come URL
  https in `media.remote_url` e mostrati nella galleria del post, senza
  scaricare i file (Pixelfed, WordPress, thumb PeerTube).
- Create con `object` solo-id: fetch del documento remoto prima dell'upsert.

### Changed
- `attributedTo` accetta stringa, oggetto o lista Person+Group (PeerTube):
  il firmatario deve essere tra gli autori dichiarati.
- Corpo remoto: `content` → `contentMap` → `source` → `summary` → URL
  `text/html` → `name`.

## [0.7.9] — Elenco community locali / remote

### Added
- Nella pagina Community uno switch Locali / Remote: le locali restano le
  pubbliche dell'istanza; le remote sono i Group di altre istanze a cui
  l'utente e' iscritto (Follow accettato).

## [0.7.8] — Link etichettati nei post remoti

### Fixed
- I post federati (community Lemmy/Group e Note remote) non perdono piu'
  l'`href` degli `<a>` HTML: in ingest l'ancora diventa `[etichetta](url)`
  e `PostBodyRenderer` la mostra come link cliccabile sul testo. Restano
  esclusi schemi non `http`/`https`.

## [0.7.7] — URI Actor `/users/{username}` (compat. Lemmy)

### Changed
- Identificatore ActivityPub locale canonico: da `/@{username}` a
  `/users/{username}` (come Mastodon). Lemmy percent-encoda `@` (`%40`) e
  rifiuta il documento se l'URL richiesto non coincide con `id`; con il
  nuovo schema l'`Accept` dei Follow verso community Lemmy puo' completarsi.
- WebFinger `self` punta a `/users/...`; `/@...` e `/c/...` restano le pagine
  HTML (le richieste AP su quei path fanno redirect 301 all'id canonico).

### Fixed
- `ObjectResolver` riconosce ancora gli alias locali `/@nome` dopo la
  migrazione dell'uri.
- Follow, firme HTTP (`keyId`) e Note usano sempre l'id `/users/...` anche
  se la colonna `actors.uri` e' ancora legacy: altrimenti Lemmy vede un
  mismatch tra documento Actor e attivita' firmata.

## [0.7.6] — Fix inbox Actor su host errato (Lemmy)

### Fixed
- Il documento ActivityPub degli Actor locali espone inbox/outbox/sharedInbox
  sempre da `APP_URL`, non da valori obsoleti in `actor_endpoints`. Un
  mismatch di host (es. id su `openb.app` e inbox su un dominio vecchio)
  faceva rifiutare i Follow da Lemmy, mentre Friendica restava tollerante.

### Added
- Comando `php artisan openbook:repair-federation-urls` per allineare uri ed
  endpoint locali all'`APP_URL` corrente.

## [0.7.5] — Fix iscrizione a community Lemmy (Accept Follow)

### Fixed
- L'`Accept` di un Follow verso Group remoti (Lemmy) viene riconosciuto anche
  con URI percent-encodati (`%40`), object solo-id, o actor annidato; prima
  l'iscrizione poteva restare "in attesa" per sempre.
- Un nuovo click su Iscriviti, se la richiesta e' ancora pending, ritenta la
  consegna del `Follow` (utile se il primo invio era fallito).

### Changed
- Le attivita' `Follow` in uscita includono `to` (allineamento Lemmy).

## [0.7.4] — UI community: ordine wall e gestisci moderatori

### Fixed
- Wall delle community remote (profilo Group): i post sono ordinati dal piu'
  recente al piu' vecchio (per `published_at`), allineati al resto dei feed.

### Changed
- Pannello moderatori sulle community locali: nascosto di default, si apre
  da **Gestisci moderatori**.

## [0.7.3] — Fase 5: Ingestione post Lemmy (`Page`)

### Added
- I post delle community Lemmy (`Announce` → `Create` → `Page`) vengono
  ingeriti come post locali: `name` → titolo, `content`/`url` → corpo.
  Vale per inbox (ritrasmissioni ai follower) e per il fetch dell'outbox
  sul profilo del Group remoto.

## [0.7.2] — Fase 5: Composer verso community remote

### Added
- Composer sul profilo di una community remota (Group) se sei iscritto:
  il post viene indirizzato al Group (Mention + `to` + consegna Create
  all'inbox remota), come nel modello Friendica / FEP-1b12.
- Le menzioni `@nome@dominio` verso Actor remoti gia' in cache (anche Group)
  vengono risolte in scrittura, non solo quelle locali.

### Changed
- `ActivityDelivery::deliverContent` consegna anche ai Group remoti
  menzionati (oltre ai follower dell'autore).

## [0.7.1] — Fase 5 (slice 2): Community remote e moderatori

### Added
- Ingestione FEP-1b12: un `Announce` da Actor `Group` remoto mette in cache
  la Note (anche se remota, da oggetto embedded o fetch HTTP) e la mostra
  nel feed di chi e' iscritto al Group.
- Profilo community remota (`/attori/{id}`): badge, testi "Iscriviti/Lascia",
  wall alimentato anche dall'outbox (Announce del Group).
- Ricerca `nome@dominio` risolve anche le community locali (Group), non solo
  gli utenti.
- Moderatori delegati sulle community locali (oltre al proprietario):
  gestiscono le richieste di iscrizione alle community private.
- I Follow verso un Group locale (anche remoti in ingresso) aggiornano
  `members_count` e notificano il proprietario.

### Changed
- Le Note pubblicate verso una community locale includono l'URI del Group
  in `to` e un tag Mention (allineamento Friendica / FEP-1b12 in uscita).

## [0.7.0] — Fase 5 (slice 1): Community locali

Prima slice delle community in stile Friendica / FEP-1b12: Actor `Group`,
iscrizione via Follow, wall e ritrasmissione locale con Announce.

### Added
- Community locali: creazione, elenco `/community`, pagina `/c/{slug}`,
  Actor ActivityPub di tipo `Group` con WebFinger `nome@dominio`.
- Iscrizione / uscita (Follow verso il Group); community private con
  approvazione del proprietario.
- Pubblicazione sul wall della community (`posts.community_id`); il Group
  ritrasmette con `Announce` agli iscritti; i post compaiono anche nel
  feed di chi e' membro.
- Composer: scelta della community (home e wall); badge community sulla
  card del post; voce di menu **Community**; contatore community sul profilo.

### Changed
- WebFinger, inbox/outbox/followers/following per-username risolvono qualsiasi
  Actor locale (Person o Group), non solo gli utenti.

## [0.6.9]

### Added
- Nella home pubblica, nel riquadro **Questa istanza**, elenco di
  amministratori e moderatori locali attivi (avatar, nome, ruolo, link
  al profilo).
- Nei feed (home, mondo, profilo, hashtag) i post piu' lunghi di
  150 caratteri mostrano un'anteprima con link **Altro...** che espande
  subito il testo completo; la pagina del singolo post resta integrale.
  Soglia configurabile con `OPENBOOK_FEED_BODY_EXCERPT`.

### Changed
- Il dettaglio delle release e' stato spostato dal README a questo
  file; il README mantiene solo la roadmap a grandi linee con link qui.

## [0.6.8]

### Fixed
- Eliminare un commento aggiorna i contatori denormalizzati
  (`posts.comments_count` e, se e' una risposta, `replies_count` del padre),
  anche per soft-delete da UI, pannello admin e `Delete` federato.
- L'installer scrive in `storage/installed.lock` la stessa versione di
  `config('openbook.version')` (prima usava `config('app.version')`,
  chiave inesistente, con fallback a valori di milestone obsoleti).

### Added
- Mini-footer prodotto in fondo alla sidebar sinistra
  (`Openbook · Regole · Openbook v…`), utile su feed lunghi.
- Sezione hashtag **In tendenza** in sidebar destra: classifica dai post
  pubblici/unlisted in cache (locali e remoti), massimo 5 voci, con link
  **Mostra tutti** verso `/tendenze` quando ce ne sono di piu'.

## [0.6.7]

### Fixed
- `&#039;` (apostrofo HTML-escaped) non viene piu' interpretato come
  hashtag `#039` in post/commenti, ne' nel `content` ActivityPub in uscita
  (`PostBodyRenderer`).

## [0.6.6]

### Changed
- Polling notifiche a basso costo: `If-None-Match` / ETag sulla revisione
  utente; se nulla e' cambiato risponde 304 con una sola lettura leggera,
  senza rieseguire count/elenco.

## [0.6.5]

### Added
- Notifiche live: polling leggero su `/notifiche/feed` aggiorna badge
  (header + sidebar) e dropdown senza ricaricare la pagina.

## [0.6.4]

### Fixed
- Audience ActivityStreams (`to`/`cc`) come stringa singola (GoToSocial)
  non fa piu' scartare Note pubbliche.
- Collection `replies` senza `first` vengono dereferenziate via `id`.

## [0.6.3]

### Added
- Signed fetch / authorized fetch: i GET ActivityPub (Actor, outbox,
  replies) sono firmati con la chiave di un Actor locale
  (`OPENBOOK_FETCH_SIGNED`), cosi' le istanze che richiedono Signature
  non rispondono piu' 401.

## [0.6.1] – [0.6.2]

### Added
- Aprendo un post remoto si interroga la collection `replies` della Note
  originale (`RemoteRepliesFetcher`), seguendo la paginazione `next`
  tipica di Mastodon.
- L'orario del post apre il dettaglio Openbook; l'originale remoto e'
  nel menu «Apri post originale».

## [0.6.0]

### Added
- Pannello di controllo completo: limiti post/commenti/media, regole
  istanza in Markdown (`/regole`), blocchi dominio federato, ispezione
  coda (`jobs` / `failed_jobs` / `inbox_items`), promozione admin da UI,
  segnalazioni commenti, registro azioni staff.

## [0.5.0]

### Added
- Pannello di controllo (slice 1): ruoli admin/moderatore, coda
  segnalazioni, gestione utenti locali, impostazioni base (`site_name`,
  registrazioni aperte/chiuse).

### Out of scope in questa slice
- Limiti media/post, regole testuali, ban federation, coda inbox/outbox,
  audit log (arrivati in 0.6.0).

## Dopo la Fase 4 (pre-0.5)

Funzionalita' successive al Milestone 4 e precedenti alla numerazione
0.5.x, documentate qui per continuita' storica.

### Added
- **Personalizzazione del profilo e impostazioni account**: avatar,
  copertina, biografia, link, lingua dell'interfaccia, visibilita'
  predefinita dei post, account protetto, presenza nei suggerimenti,
  federazione via `Update` (in entrambe le direzioni) di ogni cambio al
  profilo pubblico e all'account protetto.
- **Sezione "Mondo"**: timeline dei post remoti pubblici gia' in cache
  locale e account remoti da scoprire, classificati sui soli segnali
  visibili da questa istanza (nessun indice globale del fediverso).
- **Post recenti su un profilo remoto**: la pagina profilo di un Actor
  remoto recupera al bisogno la prima pagina del suo outbox reale, cosi'
  da mostrare i suoi post pubblici piu' recenti anche prima che un
  qualunque Actor locale inizi a seguirlo.
- **Condivisioni visibili su profilo e feed** di chi condivide: prima
  comparivano solo nel feed di chi segue chi condivide.

## Fasi della roadmap (riepilogo)

| Fase | Tema | Stato |
|------|------|--------|
| 1 | Struttura e installazione | Completata |
| 2 | Dominio sociale locale | Completata |
| 3 | Identita' federata | Completata |
| 4 | Federazione sociale | Completata |
| 5 | Community (`Group`) | In corso / pianificata |
| 6 | Sicurezza e interoperabilita' | Pianificata |
