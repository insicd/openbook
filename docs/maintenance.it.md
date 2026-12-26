> [OpenBook](README.it.md) · [English](maintenance.md)

# Manutenzione dell’istanza

[Cron](#cron-e-attività-periodiche) · [Post remoti](#retention-dei-post-remoti) · [Statistiche](#statistiche-dellistanza-e-cache) · [Recupero attività](#recuperare-attività-ignorate-dopo-un-aggiornamento)

## Cron e attività periodiche

Configura **un solo cron ogni minuto**. In Docker e Kubernetes è già previsto.
Gestisce messaggi e consegne federate, sondaggi, notifiche push, richieste
di follow, feed, condivisioni automatiche e pulizia ordinaria. Un ritardo
può essere normale fino al ciclo successivo. Controlla in **Code e processi**
che il lavoro in attesa diminuisca e che non si accumulino errori.

Su un server con cron di sistema usa l’utente del sito e il percorso del PHP
corretto. Verifica prima l’esecuzione da terminale.

```cron
* * * * * cd /percorso/openbook && /usr/bin/php artisan openbook:cron
```

Senza accesso CLI abilita `OPENBOOK_WEB_CRON_ENABLED=true` e programma una
richiesta HTTPS ogni minuto a `/cron/run?token=TOKEN`. Il token del wizard
ha precedenza su `OPENBOOK_WEB_CRON_TOKEN`. Proteggi l’URL anche nei log.
Un 404 indica la funzione disattivata, 403 un token assente o errato e 429
un intervallo inferiore a `OPENBOOK_WEB_CRON_MIN_INTERVAL` (55 secondi di default).

Due lavori richiedono una configurazione separata quando servono:
[video](media.it.md#video) e [pulizia dei post remoti](#retention-dei-post-remoti).

## Conservazione delle segnalazioni

In **Database → Maintenance** controlla quante segnalazioni chiuse scadono.
La pulizia ordinaria elimina i casi archiviati o gestiti dopo 12 mesi dalla
chiusura. Regola `OPENBOOK_CLOSED_REPORT_RETENTION_MONTHS` (minimo 1, anche
se imposti 0). I casi aperti, solo esaminati o senza data di chiusura restano.
Riaprire e richiudere un caso fa ripartire il periodo.

## Retention dei post remoti

La retention permette di conservare i post remoti per un periodo configurabile.
Apri **Amministrazione → Database → Retention** e imposta i giorni per le due fasce:

- **Pertinenti:** possono comparire nella Home di almeno un utente locale oppure
  hanno commenti di attori locali.
- **Non pertinenti:** non soddisfano questi criteri; il caso tipico è un post
  che compare soltanto in Mondo.

Le durate decorrono dalla prima importazione in Openbook. Nuovi commenti o
interazioni non fanno ripartire il conteggio. Entrambe le fasce sono inizialmente
**disabilitate (0)**; puoi abilitarle separatamente. Quando sono entrambe attive,
i Pertinenti devono essere conservati almeno quanto i Non pertinenti.

**Alla scadenza si eliminano definitivamente il post remoto e tutti i suoi
commenti, anche locali, insieme alle segnalazioni collegate.** Restano esclusi
post locali e relativi commenti, conversazioni dirette e post remoti citati da
contenuti locali. Media e file non vengono rimossi da questa pulizia. Le altre
istanze non ricevono richieste di cancellazione.

**Salva durate di conservazione** salva soltanto le impostazioni. **Anteprima**
usa le durate già salvate e mostra fino a 10 post per fascia, con link apribili
in una nuova scheda. Un elenco vuoto è normale quando la fascia è disabilitata
o non ci sono post abbastanza vecchi. I post già segnati come cancellati possono
essere ancora da ripulire, anche se la loro pagina non è più consultabile.

La pulizia si esegue da terminale o con un cron dedicato; **non è inclusa nel
cron ordinario**, neppure quando quest'ultimo viene richiamato via web.
Per vedere prima un campione dei post da eliminare:

```bash
php artisan openbook:prune-remote-posts --dry-run
```

Per eseguire la pulizia con i parametri ordinari:

```bash
php artisan openbook:prune-remote-posts
```

Il comando procede a batch fino a esaurimento dei candidati o per un massimo
indicativo di 30 minuti. Il batch in corso termina anche se supera il limite.
Puoi rilanciare il comando per continuare; il riepilogo conta i post eliminati
per fascia, senza sommare i commenti. La cancellazione è definitiva: conserva
un backup se vuoi poter recuperare anche i contributi locali dei thread rimossi.

I parametri opzionali consentono di adattare la pulizia:

| Parametro | Default | Significato |
| --- | --- | --- |
| `--batch-size` | 100 | Post per fascia in ciascun batch, non limite totale dell'esecuzione. |
| `--max-time` | 1800 | Secondi disponibili, controllati fra i batch. |
| `--sample` | 10 | Link mostrati per fascia nel dry-run; 0 li nasconde. |

I conteggi del dry-run riguardano un solo batch per fascia, **non il totale** dei
post da eliminare. I link usano `APP_URL`: aprili con il tuo account per vedere
soltanto i contenuti ai quali hai accesso. Se un post eliminato viene importato
nuovamente, riceve una nuova data d'importazione e un nuovo link locale.

Per una pulizia giornaliera, aggiungi un cron dedicato in un orario poco trafficato,
adattando i percorsi di PHP e dell'installazione:

```cron
0 3 * * * cd /percorso/openbook && /usr/bin/php artisan openbook:prune-remote-posts >> storage/logs/remote-post-retention.log 2>&1
```

La testata di **Amministrazione → Database** mostra la dimensione stimata
dell'intero database, dati e indici inclusi. Il tab **Maintenance** contiene
statistiche e pulizia delle tabelle operative; **Database sanity** gestisce
invece i riferimenti rimasti dopo una cancellazione, come descritto sotto.

## Database sanity

Dopo un [backup](backup.it.md), controlla l’anteprima in **Database → Database
sanity**. I numeri sono campioni. La pulizia rimuove Mi piace, menzioni e
notifiche senza oggetto, insieme alle relative notifiche push. Non libera
spazio occupato dai file. Il cron la esegue al massimo una volta al giorno.
Per verificare senza modificare nulla usa `php artisan openbook:database-sanity --dry-run`.
Dopo la verifica puoi usare **Pulisci gli orfani** o `php artisan openbook:database-sanity`.

## Statistiche dell’istanza e cache

Se i dati sembrano vecchi, controlla il tempo di aggiornamento del grafico.
In **Database → Maintenance → Svuota cache delle statistiche** puoi forzare
il ricalcolo alla prossima consultazione, anche dopo una moderazione.
Lo storico resta intatto. Usa `CACHE_STORE=database` o `file` per condividere
la cache. Le durate in `config/stats.php` hanno un minimo di 300 secondi.

| Grafico | Aggregazione | TTL predefinito |
| --- | --- | ---: |
| Quindici giorni, ora per ora | Oraria, ultimi 15 giorni | 5 minuti |
| Le lingue che si incontrano qui | Per lingua, ultimi 2 anni | 1 ora |
| Un mondo di istanze | Account per dominio, situazione attuale | 15 minuti |
| Due anni di pubblicazioni | Settimanale | 1 ora |
| Quante voci, ogni settimana | Autori distinti per settimana | 1 ora |
| Di cosa si parla | Top 10 hashtag di ogni mese, ultimi 24 mesi | 1 ora |
| Da dove arrivano le storie | Per paese, ultimi 2 anni | 15 minuti |
| Il calendario degli eventi | Mese di inizio dell’evento | 1 ora |
| I luoghi dove si conversa | Community attive per settimana | 1 ora |
| Le storie prendono forma | Totali immagini/video degli ultimi 2 anni | 1 ora |
| Immagini e video, settimana per settimana | Settimanale | 1 ora |
| La voglia di chiedere | Numero settimanale di sondaggi | 1 ora |
| Come arrivano i contenuti | Settimanale per sorgente, da bucket giornalieri | 15 minuti |

## Storico persistente degli hashtag

La manutenzione conserva 30 giorni di dati giornalieri e 24 mesi di dati
mensili. Lo storico può includere contenuti già eliminati.

**Il ricalcolo completo perde definitivamente i conteggi dei contenuti rimossi.**
Usalo solo se devi ricostruire lo storico dai post e dagli eventi conservati.
Prima fai un backup e sospendi cron, ricezione e pubblicazione. Esegui
`php artisan down` e poi `php artisan openbook:backfill-hashtag-stats --reset`.
Se si interrompe, riprendi senza `--reset`. Al termine esegui `php artisan up`
e riattiva i processi sospesi.

## Recuperare attività ignorate dopo un aggiornamento

Se una versione introduce il supporto a contenuti precedentemente ignorati,
un amministratore può riprocessare le attività ancora conservate:

```bash
php artisan openbook:reprocess-inbox
```

Il comando accoda gli elementi `ignored` e `pending`, senza includere quelli
`processed` o `failed`. Con la coda database, esegui poi
`php artisan openbook:process-inbox`; con `QUEUE_CONNECTION=sync` l’elaborazione
avviene subito. Il comando modifica la coda e non offre un’anteprima: usarlo
come recupero manuale. Può accodare job già presenti; quelli già elaborati
vengono riconosciuti e saltati.
