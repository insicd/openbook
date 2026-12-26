> Documentazione: [Italiano](README.it.md) · [English](README.md)

# Installare OpenBook su hosting o server proprio

Per installare e gestire l’immagine già pronta da Docker Hub, vedi
[Installazione Docker](docker.it.md).

## Requisiti

Openbook è progettato per funzionare anche su un normale **shared hosting**, senza
accesso SSH continuo, senza Docker e senza processi permanenti:

- PHP **8.4.1** o superiore, con estensioni: `curl`, `openssl`, `sodium`, `json`, `pdo`,
  `pdo_mysql`, `mbstring`, `fileinfo`, `simplexml`;
- estensione `gd` **consigliata** per miniature e rimozione dei metadati dalle
  immagini compatibili. Per allegati e copertine degli eventi è disponibile
  anche [libvips opzionale](media.it.md#elaborazione-delle-immagini).
  Senza entrambi, le immagini accettate restano invariate.
- Estensione PHP `exif` facoltativa per leggere i dati di scatto dei JPEG.
  Per PNG, WebP e AVIF occorre anche configurare libvips con `vipsheader`.
  I client possono fornire i dati anche senza l’estensione.
- MySQL 8 o MariaDB equivalente;
- Composer per installazione e aggiornamenti da sorgente;
- Apache con `mod_rewrite`, oppure Nginx;
- HTTPS (obbligatorio in produzione: la federazione richiede endpoint sicuri);
- possibilità di schedulare un cron job **oppure**, in alternativa, l'endpoint web
  di cron protetto da token (utile quando l'hosting non consente cron reali);
- filesystem locale scrivibile per allegati, cache e log.

Per la gestione ordinaria bastano MySQL o MariaDB, cron e storage locale.
Docker e lo storage S3 sono opzionali.

PHP **8.4.1 o superiore** deve essere attivo sia per il sito web sia per i comandi
CLI e il cron. Prima di aggiornare un’istanza esistente, verificare la versione
selezionata nel pannello hosting e quella restituita da `php -v`.

Sodium è richiesto dalle dipendenze OAuth/JWT. Abilitarlo sia nel PHP CLI usato
da Composer sia nel PHP che serve il sito. Verificare la CLI con `php --ri sodium`
e `composer check-platform-reqs --lock --no-dev`; se manca, installare o abilitare
l’estensione prima di eseguire `composer install`. Non aggirare il requisito con
`--ignore-platform-req=ext-sodium`.

## Installazione guidata (consigliata su shared hosting)

Il percorso più semplice non richiede Composer né SSH: usa il bootstrap
`setup-openbook.php` e le release zip pubblicate su
[about.openb.app](https://about.openb.app).

1. Scarica [`setup-openbook.php`](https://about.openb.app/dist/setup-openbook.php)
   e caricalo (FTP / File Manager) nella cartella in cui vuoi installare Openbook.
2. Aprilo nel browser (`https://tuo-dominio.example.org/setup-openbook.php`).
3. Il wizard verifica i requisiti PHP, scarica l'ultima release ufficiale
   (archivio con `vendor/` incluso, verificato via SHA-256), prepara `.env`
   e, se serve, il `.htaccess` di root per layout `public_html` piatto.
4. Al termine vieni reindirizzato a `/install` per database, nome istanza e
   account amministratore (installer Laravel già esistente).
5. Configura il cron (vedi [Cron e attività periodiche](maintenance.it.md#cron-e-attività-periodiche)).
6. Facoltativamente importa il catalogo delle città GeoNames per abilitare le
   posizioni nei post (vedi [Posizioni nei post](configuration.it.md#posizione-dei-post)). Questo
   passaggio richiede accesso CLI e non serve alle altre funzioni di Openbook.

## Installazione classica (git / Composer)

1. Scarica il codice sul server (upload via SFTP/pannello, oppure `git clone`) e
   installa le dipendenze di produzione:

   ```bash
   composer install --no-dev --optimize-autoloader
   ```

2. Copia il file di configurazione di esempio:

   ```bash
   cp .env.example .env
   ```

3. Assicurati che le seguenti cartelle siano scrivibili dall'utente del server web
   (tipicamente `www-data`, o l'utente del tuo hosting):

   ```
   storage/
   storage/framework/{cache,sessions,views}
   storage/logs/
   storage/app/public/
   bootstrap/cache/
   ```

   Se Apache restituisce 403 per le immagini, verifica che l’utente che
   serve i file statici possa leggere i file in `storage/app/public/`
   e attraversare le directory superiori.

4. Apri `https://tuo-dominio.example.org/install`. Verifica i requisiti,
   configura il database e il dominio e crea l’amministratore. Conserva
   subito il token del cron web se necessario. Al termine verifica che
   `/install` rimandi alla home.
5. Configura il cron (vedi [Cron e attività periodiche](maintenance.it.md#cron-e-attività-periodiche)).
6. Facoltativamente abilita le posizioni nei post importando il catalogo delle
   città GeoNames:

   ```bash
   php artisan openbook:update-cities
   ```

   Vedi [Posizioni nei post](configuration.it.md#posizione-dei-post) per l'importazione offline e
   i dettagli sulla privacy.

## Installazione da riga di comando

Solo per una **nuova istanza**, prepara il progetto e genera la chiave una volta.

```sh
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

Configura database, dominio e posta in `.env`. Tieni chiuse le registrazioni
con `OPENBOOK_REGISTRATION_OPEN=false` durante le verifiche. Completa ogni
passaggio prima di procedere. Se `public/storage` esiste già, verifica dove
punta prima di eseguire `storage:link`.

```sh
php artisan migrate --force
php artisan storage:link
php artisan openbook:make-admin
```

Dopo aver creato l’amministratore, imposta `OPENBOOK_INSTALLED=true` in
`.env` per applicare le preferenze del pannello. Completa l’installazione
e [programma il cron](maintenance.it.md#cron-e-attività-periodiche).

```sh
php artisan tinker --execute='App\Infrastructure\Installation\InstallationLock::lock((string) config("openbook.version"));'
```

## Prima di aprire le registrazioni

1. Controlla che `APP_URL` usi HTTPS e che `OPENBOOK_DOMAIN` coincida con il suo host.
2. Configura la posta in `.env`. Con `MAIL_MAILER=log` le email finiscono
   nei log e i nuovi utenti non possono confermare l’indirizzo per pubblicare.
   Imposta `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`,
   `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` e `MAIL_FROM_NAME` secondo il fornitore.
   Per TLS implicito usa `MAIL_SCHEME=smtps`.
3. Se usi la cache di configurazione, rigenerala con `php artisan config:cache`.
   Prova il recupero password dell’amministratore e verifica l’arrivo del link.
4. Verifica che il cron sia attivo, che un’immagine caricata si apra e che
   le impostazioni del pannello restino efficaci dopo il ricaricamento.

Per le installazioni esistenti segui la [guida agli aggiornamenti](updates.it.md).

## Configurazione del server web

Openbook è un'applicazione Laravel: il **document root del web server deve puntare
alla cartella `public/`**, mai alla radice del progetto (che contiene codice
applicativo e configurazione sensibile).

### Apache (con accesso alla configurazione del VirtualHost)

```apache
<VirtualHost *:443>
    ServerName social.example.org
    DocumentRoot /var/www/openbook/public

    <Directory /var/www/openbook/public>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

Il file `public/.htaccess` incluso nel progetto (fornito da Laravel) gestisce già il
routing tramite `mod_rewrite`.

### Nginx

```nginx
server {
    listen 443 ssl http2;
    server_name social.example.org;
    root /var/www/openbook/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_split_path_info ^(.+\.php)(/.+)$;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    location ~ /\.(?!well-known) {
        deny all;
    }
}
```

### Hosting con document root non configurabile (progetto dentro `public_html`)

Molti pannelli di hosting condiviso (cPanel, Plesk) impongono che il dominio serva
direttamente `public_html/` senza possibilità di puntare a una sottocartella.
Soluzione consigliata:

1. Carica l'intero progetto **fuori** da `public_html`, ad esempio in
   `~/openbook/` (una cartella sopra la webroot);
2. Copia il **contenuto** di `~/openbook/public/` dentro `public_html/`;
3. Modifica `public_html/index.php` affinché punti alla cartella reale del
   progetto:

   ```php
   require __DIR__.'/../openbook/vendor/autoload.php';
   $app = require_once __DIR__.'/../openbook/bootstrap/app.php';
   ```

   (adatta i percorsi `../openbook/...` in base alla posizione reale del progetto
   rispetto a `public_html/`).

Questo evita di esporre pubblicamente `app/`, `config/`, `.env` e le altre cartelle
sensibili del progetto.

#### Se non puoi nemmeno uscire da `public_html` (tutto il progetto in un'unica cartella pubblica)

Quando il pannello di hosting impone che *l'intero progetto* stia dentro la cartella
pubblica del dominio (niente cartelle "sopra" `public_html/` accessibili), l'unica
strada è un `.htaccess` nella **radice del progetto** che instrada ogni richiesta
verso `public/` tramite `mod_rewrite`, negando esplicitamente l'accesso diretto a
tutto cio' che non deve mai essere raggiungibile:

```apache
# .htaccess nella root del progetto (accanto a .env, artisan, vendor/, ecc.)
RewriteEngine On

# Nega l'accesso diretto al codice e ai file sensibili del progetto, ma NON
# tocca in alcun modo le richieste dirette a /public/. "storage" è
# volutamente ESCLUSO da questo elenco: il symlink public/storage espone
# solo storage/app/public/ (avatar, copertine, allegati dei post), mai le
# sottocartelle davvero sensibili (storage/framework, storage/logs,
# storage/app/private), quindi bloccarlo qui romperebbe la visualizzazione
# di ogni immagine caricata dagli utenti senza aggiungere protezione reale.
RewriteCond %{REQUEST_URI} !^/public/
RewriteCond %{REQUEST_URI} ^/(\.env.*|\.git|composer\.(json|lock)|artisan|app|bootstrap|config|database|resources|routes|tests|vendor)($|/)
RewriteRule ^ - [F,L]

# Instrada tutte le altre richieste (incluse quelle verso /storage/...,
# servite tramite il symlink public/storage) verso la cartella public/
RewriteCond %{REQUEST_URI} !^/public/
RewriteRule ^(.*)$ public/$1 [L]
```

Questo approccio è più fragile delle due opzioni precedenti (dipende da
`mod_rewrite` e da un elenco di percorsi mantenuto a mano) e va preferito solo
quando le altre due non sono percorribili. Se in futuro aggiungi nuove cartelle al
progetto, ricorda di aggiungerle a questo elenco **senza mai includere `storage`**.
