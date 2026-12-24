> [OpenBook](README.it.md) · [English](media.md)

# Immagini, video e archiviazione

[Immagini](#elaborazione-delle-immagini) · [Storage S3](#object-storage--media-e-immagini) · [Video](#video)

In **Questa istanza → Contenuti** scegli quanti file accettare per post o
commento e la dimensione di ciascuno. Il limite locale iniziale è 4.
Da altri server si importano fino a 20 allegati per contenuto.

Verifica anche `upload_max_filesize`, `max_file_uploads` e `post_max_size`
nel PHP del sito e il limite del proxy. La richiesta deve contenere tutti
i file insieme e i dati del modulo. Prova anche un invio multiplo.

## Elaborazione delle immagini

GD è il motore predefinito. In **Admin → Immagini** puoi attivare libvips
per gli allegati di post e commenti e le copertine degli eventi. Installa
`vips` e `vipsheader` anche sul worker video per i post misti. Indica `vips`
se disponibile nel PATH di PHP o il percorso assoluto, ad esempio
`/usr/local/bin/vips`. PHP deve poter avviare processi esterni.

All’attivazione OpenBook verifica libvips 8.19.0 o successivo, i codec
JPEG, Ultra HDR, PNG, WebP e HEIF e la scrittura e lettura AVIF a 10 bit.
Per le nuove foto HDR compatibili senza trasparenza, prevedi spazio per
due file a piena risoluzione (JPEG Ultra HDR e AVIF HDR), oltre all’eventuale
miniatura. Disattivare libvips non modifica i file già pubblicati.
Per i JPEG Ultra HDR che richiedono rotazione EXIF serve spazio nella
directory temporanea di PHP (circa 12 byte per pixel). OpenBook rigenera
la Gain Map dopo la rotazione e rimuove il file temporaneo a fine elaborazione.
Se fallisce solo la codifica AVIF a piena risoluzione, anche Web e REST
usano il JPEG Ultra HDR. Se fallisce la conversione del file principale
o della miniatura, OpenBook registra un avviso e riprova con GD, con
possibile perdita dell’HDR. Senza un decoder disponibile rifiuta il file.
Con libvips disattivato e GD assente, i formati accettati vengono salvati
senza ricodifica, rimozione dei metadati o miniature.

Con la conversione attiva, le foto standard JPEG, WebP e AVIF vengono
normalmente pubblicate in WebP. I PNG restano senza perdita e le GIF
invariate. Per le immagini statiche oltre 900 px sul lato lungo OpenBook
genera una miniatura in AVIF o, se disponibile in alternativa, WebP.
Verifica la resa con una nuova foto. Le precedenti non vengono riconvertite.

### Dati di scatto e privacy

La condivisione dei dati di scatto è disattivata per impostazione predefinita.
Per leggerli dai JPEG abilita `exif` in PHP. Per PNG, WebP e AVIF serve anche
libvips con `vipsheader`. Le app possono fornire i valori anche senza questi
strumenti. Solo i campi tecnici ammessi vengono condivisi con il consenso
dell’autore. La scelta non ripulisce i file conservati senza ricodifica.
Controlla un nuovo caricamento prima di descrivere la tua policy agli utenti.

## Object storage — media e immagini

**Admin → Object storage** (`/admin/object-storage`) configura una destinazione
compatibile S3 per i nuovi media: allegati immagine, audio, video preparati e
relative miniature/anteprime, avatar e copertine di persone e comunità,
favicon, icone PWA e sfondo dell'istanza. I file esistenti restano nella loro
posizione; attivare il servizio non trasferisce l'archivio.

### Configurazione e verifica

Scegli Cloudflare R2, Amazon S3, DigitalOcean Spaces, OVHcloud Object Storage S3
o «Altro compatibile S3», quindi inserisci bucket e credenziali. R2 richiede
l'Account ID; AWS e Spaces la regione; OVHcloud e Altro regione ed endpoint
HTTPS fornito dal servizio. Per Altro è disponibile path-style. I preset
semplificano la compilazione e vanno verificati con il proprio bucket.

Salva prima di usare **Verifica connessione**: scrive, rilegge e confronta un
piccolo oggetto temporaneo, poi lo cancella. Se la pulizia fallisce, controlla
`openbook-connection-test/` nel bucket. Il test usa la configurazione salvata,
ha un timeout di 15 secondi per operazione e non verifica l'URL pubblico.

Lascia vuota la password per conservare quella già salvata. Proteggi
`APP_KEY` insieme al database per poter recuperare il segreto.

### Nuovi upload e distribuzione

**Attiva per i nuovi upload** sceglie il bucket per i nuovi file. Spegnerlo
riporta i nuovi upload sul disco locale; quelli già registrati su S3 continuano
a usare il bucket. Conserva quindi configurazione e credenziali finché esistono
oggetti. Se una scrittura S3 fallisce, l'upload segnala un errore e non ripiega
sul disco locale.

**Pubblica direttamente da object storage** sceglie come distribuire gli oggetti
S3, compresi quelli precedenti. Inserisci l'URL pubblico di base del bucket/CDN,
incluso l'eventuale percorso bucket richiesto dal provider. Browser, REST e
ActivityPub usano direttamente tale URL, senza trasferire i byte dall'istanza.
Non usare l'endpoint API autenticato come URL pubblico.

L'accesso pubblico si configura presso il provider: OpenBook non cambia le
policy del bucket e non imposta ACL sugli oggetti. Spegnere la distribuzione
diretta non revoca URL già diffusi, accesso pubblico o copie nelle cache.
La scelta non modifica gli URL dei file locali.

Con distribuzione diretta disabilitata, OpenBook legge dal bucket e serve in
streaming gli allegati tramite `/media-files/...` e gli altri asset tramite
`/asset-files/...`. Il bucket può restare privato. Gli URL degli asset cambiano
quando l'immagine viene sostituita; manifest e documenti ActivityPub usano gli
URL correnti. Le immagini federate esterne restano esterne.

### Cambiare destinazione

È configurata una sola destinazione S3. Prima di cambiare provider, bucket o
endpoint, trasferisci esternamente gli oggetti conservandone le chiavi e
verifica la nuova destinazione. OpenBook non gestisce i bucket precedenti.

Conserva anche i file locali. Copiarli nel bucket non cambia gli URL già
distribuiti. Proteggi separatamente gli oggetti e mantieni spazio locale
per le lavorazioni temporanee. Prova sia un file precedente sia un nuovo
allegato dopo ogni cambio. Se OpenBook serve il file, 404 indica un oggetto
mancante e 503 un problema di accesso o configurazione.

## Video

Per Docker e Kubernetes segui le istruzioni per attivare il servizio video
nella guida della tua installazione. Su server tradizionale procedi come segue.

### Worker video (solo quando il supporto video è abilitato)

Gli upload video locali sono **disabilitati per default**. Un amministratore
deve abilitarli dalle impostazioni dell'istanza dopo aver configurato binari
`ffmpeg` e `ffprobe` funzionanti. Le istanze che lasciano la funzione spenta
non richiedono i due strumenti e continuano ad accettare immagini e audio come
prima.

La transcodifica video è volutamente esclusa da `openbook:cron` e
dall'endpoint cron web. La configurazione consigliata usa un processo CLI
permanente:

```bash
php /percorso/openbook/artisan openbook:process-videos
```

Il worker interroga la coda ogni cinque secondi, gestisce SIGTERM/SIGINT in
modo graceful e verifica FFmpeg/ffprobe prima di acquisire un lavoro. `--once`
elabora al massimo un post ed è utile per la diagnostica. Più worker possono
convivere: ogni lavoro viene assegnato in modo esclusivo per evitare
pubblicazioni duplicate.

Come alternativa più semplice, ma con maggiore latenza, un cron di sistema
può elaborare un post in coda per ogni esecuzione:

```cron
* * * * * php /percorso/openbook/artisan openbook:process-videos --once >/dev/null 2>&1
```

Il comando è esclusivamente CLI e non va esposto tramite endpoint web. Poiché
ogni esecuzione gestisce al massimo un post, il worker permanente è preferibile
nelle istanze dove gli upload video possono accumularsi.

Esempio di `ExecStart` systemd:

```ini
ExecStart=/usr/bin/php /percorso/openbook/artisan openbook:process-videos
Restart=always
RestartSec=5
TimeoutStopSec=960
```

Programma Supervisor equivalente:

```ini
command=/usr/bin/php /percorso/openbook/artisan openbook:process-videos
autostart=true
autorestart=true
stopwaitsecs=960
numprocs=1
```

Va usato un percorso assoluto e lo stesso utente di sistema proprietario delle
directory storage di Openbook. Aumentare `numprocs` solo se CPU, memoria e I/O
sono sufficienti a sostenere più processi FFmpeg contemporanei.
