> [OpenBook](README.it.md) · [English](configuration.md)

# Configurare il server

Per cambiare registrazioni, limiti e funzioni facoltative usa il [pannello](administration.it.md).
I valori salvati nel pannello prevalgono sui corrispondenti valori iniziali
di `.env`. Il pannello non riscrive il file.

Per database, posta e parametri del server parti da `.env.example`. Se usi
la cache di configurazione, rigenerala con `php artisan config:cache`.
Riavvia i processi permanenti. Con Docker ricrea i servizi, con Helm applica
i valori aggiornati. Verifica l’effetto con una nuova richiesta.

## Variabili principali

| Variabile | Descrizione |
|---|---|
| `OPENBOOK_OAUTH_TOKEN_DURATION` | Durata in giorni dei nuovi token OAuth di accesso e rinnovo. Intero positivo; se assente, vuoto o non valido si usano 365 giorni. I token esistenti conservano la loro scadenza. Dopo la modifica eseguire `php artisan config:cache`.  Per il supporto REST/OAuth sperimentale, anche in produzione; vedere [guida API](api/README.it.md). |
| `OPENBOOK_DOMAIN` | Dominio pubblico dell'istanza, usato negli indirizzi `utente@dominio`. Deve coincidere con l'host di `APP_URL`. Se cambi dominio, aggiorna entrambi e poi `php artisan openbook:repair-federation-urls` (altrimenti Lemmy rifiuta i Follow se id e inbox sono su host diversi). Il comando aggiorna anche l'Actor tecnico `/relay` mantenendo i suoi percorsi dedicati; usa `--dry-run` per vedere prima le modifiche. |
| `OPENBOOK_INSTALLED` | Il wizard imposta `true`. Per le installazioni manuali segui la guida di installazione. |
| `OPENBOOK_WEB_CRON_ENABLED` / `OPENBOOK_WEB_CRON_TOKEN` | Abilitano l'esecuzione dei processi periodici via richiesta HTTP, per hosting privi di cron reale. |
| `OPENBOOK_REGISTRATION_OPEN` / `OPENBOOK_REGISTRATION_REQUIRES_APPROVAL` | Controllano l'apertura delle registrazioni. |
| `OPENBOOK_MEDIA_MAX_SIZE_KB` / `OPENBOOK_MEDIA_MAX_ATTACHMENTS` | Dimensione massima per file (KB) e numero massimo di allegati per post o commento locale (4 di default). Il pannello permette di modificare entrambi i valori. Il limite per le importazioni remote è separato e fisso a 20 allegati. |
| `OPENBOOK_POST_MAX_LENGTH` | Lunghezza massima (caratteri) del testo di un post. |
| `OPENBOOK_COMMENT_MAX_DEPTH` | Livelli di annidamento dei commenti considerati "normali" in configurazione (la struttura reale non ha un limite rigido, vedi [Limitazioni](roadmap.it.md#limitazioni-note)). |
| `OPENBOOK_SEARCH_MIN_LENGTH` / `OPENBOOK_SEARCH_PER_SECTION` | Lunghezza minima della query e risultati massimi per sezione nella pagina Cerca, incluse le persone locali e remote gia' note. |
| `DB_PERSISTENT` | Se `true`, riusa le connessioni PDO MySQL/MariaDB fra richieste. Consigliato su hosting con limite di nuove connessioni/secondo (es. Hostinger: errore `2002 Operation not permitted`). |
| `OPENBOOK_FEED_PER_PAGE` | Numero di post per pagina nel feed personale, nel feed locale e nelle pagine profilo/hashtag. |
| `OPENBOOK_CLOSED_REPORT_RETENTION_MONTHS` | Mesi di calendario per conservare le segnalazioni locali e federate dalla chiusura effettiva: default 12, minimo 1. I casi aperti, solo esaminati o senza data di chiusura sono conservati. |
| `OPENBOOK_ACTOR_KEY_BITS` | Lunghezza (bit) delle chiavi RSA generate per i nuovi Actor ActivityPub (minimo consigliato: 2048). |
| `OPENBOOK_SIGNATURE_MAX_SKEW` | Scarto massimo (secondi) tollerato tra l'header `Date` di una richiesta firmata in ingresso e l'orologio locale, prima di rifiutarla. |
| `OPENBOOK_FETCH_MAX_REDIRECTS` / `OPENBOOK_FETCH_TIMEOUT` / `OPENBOOK_FETCH_CONNECT_TIMEOUT` / `OPENBOOK_FETCH_MAX_BYTES` | Limiti applicati dal client HTTP protetto da SSRF usato per recuperare Actor e risorse remote. |
| `OPENBOOK_FETCH_ALLOW_INSECURE` | Consente richieste in uscita su HTTP semplice (solo per sviluppo locale; in produzione resta sempre richiesto HTTPS). |
| `OPENBOOK_ACTOR_CACHE_TTL_HOURS` | Per quante ore un Actor remoto gia' risolto viene considerato "fresco" prima di essere ri-scaricato. |
| `OPENBOOK_INBOX_MAX_BODY_BYTES` / `OPENBOOK_INBOX_MAX_JSON_DEPTH` | Limiti di dimensione e profondita' JSON applicati alle attivita' in ingresso, prima ancora della verifica crittografica. |
| `OPENBOOK_DELIVERY_MAX_ATTEMPTS` | Numero massimo di tentativi per la consegna di una singola attivita' in uscita, prima che finisca in `failed_jobs`. Gli intervalli di backoff tra un tentativo e l'altro (1, 5, 15, 60, 360, 1440 minuti) sono fissi. |
| `OPENBOOK_EVENT_DEFAULT_DURATION_HOURS` | Durata visualizzata degli eventi remoti senza ora di fine (12 ore). Non modifica le date. |
| `OPENBOOK_EVENT_CACHE_TTL_HOURS` | Intervallo minimo fra aggiornamenti dello stesso evento remoto (4 ore). |
| `OPENBOOK_PUBLICATION_QUEUE_RETENTION_DAYS` | Giorni di conservazione dei lavori video conclusi o falliti e dei file temporanei residui (7). |

## Fusi orari personali

Il pannello mostra gli orari nel fuso scelto in **Account e privacy**.
Per confrontarli con log e cron verifica il fuso del server (`APP_TIMEZONE`).
Non serve cambiarlo per personalizzare il fuso di un account.

## Posizione dei post

La posizione dei post è una funzionalità facoltativa e usa un catalogo locale
[GeoNames](https://www.geonames.org/). I relativi controlli restano nascosti
finché un amministratore non completa correttamente l'importazione; tutte le
altre funzioni di Openbook continuano a funzionare normalmente. Dopo
l'installazione o un aggiornamento, scarica il dataset predefinito `cities500`
con:

```bash
php artisan openbook:update-cities
```

Il download predefinito importa anche i dizionari ufficiali di paesi e regioni
amministrative di primo livello, usati per produrre label leggibili. Per
importare l'archivio ZIP serve l'estensione PHP `zip`. Nelle installazioni
offline è possibile indicare un archivio GeoNames o il TSV già estratto:

```bash
php artisan openbook:update-cities /percorso/cities500.zip
php artisan openbook:update-cities /percorso/cities500.txt
```

La modalità da file non effettua richieste di rete. Se nella stessa directory
sono presenti `admin1CodesASCII.txt` e `countryInfo.txt`, vengono usati per
completare le label. Senza un catalogo importato Openbook continua a funzionare,
ma gli utenti locali non possono scegliere la posizione di un post.

La posizione viene aggiunta sempre in modo esplicito. Le coordinate richieste
dal browser tramite il pulsante “Posizione attuale” vengono usate solo in modo
transitorio per trovare la città più vicina: non sono salvate, registrate nei
log, mostrate o federate. Openbook conserva e pubblica esclusivamente la città
GeoNames selezionata e le coordinate del suo centro. I dati geografici sono
forniti da GeoNames con licenza
[CC BY 4.0](https://creativecommons.org/licenses/by/4.0/).

Per pianificare le attività automatiche vedi [Manutenzione](maintenance.it.md).
