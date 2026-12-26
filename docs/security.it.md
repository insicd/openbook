> [OpenBook](README.it.md) · [English](security.md)

# Sicurezza e privacy

## Controlli prima della messa online

- Servi il sito in HTTPS con `APP_ENV=production`, `APP_DEBUG=false`,
  `APP_URL` corretto e `SESSION_SECURE_COOKIE=true`. Se usi un proxy,
  controlla che accesso e reindirizzamenti restino su HTTPS.
- Esponi solo `public/`. Verifica che il server neghi l’accesso a `.env`,
  log, backup e file privati. Consulta gli [esempi per server web](install.it.md#configurazione-del-server-web).
- Conserva `APP_KEY` in modo sicuro. Protegge anche le chiavi degli account
  federati e le chiavi OAuth. Per ripristinarle serve il [backup](backup.it.md)
  con la chiave originale. Non rigenerarla durante gli aggiornamenti.
- Limita gli amministratori. Assegna il ruolo di moderatore a chi deve
  gestire utenti e segnalazioni. Rivedi periodicamente il registro azioni.
- Se usi il [cron web](maintenance.it.md), tratta il suo URL come un segreto.
  Se distribuisci [file direttamente dal bucket](media.it.md), controllane
  l’accesso presso il provider anche dopo cambi di visibilità.

## Accessi dalle app

Ogni utente può revocare gli accessi collegati dalle impostazioni. Per un
accesso sospetto revoca l’autorizzazione e controlla le altre app collegate.
La durata dei nuovi token è [configurabile](configuration.it.md).
Le operazioni amministrative restano sul web.

Per segnalare una vulnerabilità segui [SECURITY.md](../SECURITY.md).

## Verifica email e pubblicazione

Prima della verifica email gli account locali possono navigare, personalizzare
il profilo, seguire utenti, mettere mi piace e ricondividere post esistenti.
Creare post (incluse citazioni e sondaggi), commenti, eventi, messaggi privati e
community richiede la verifica. Anche la pubblicazione video attende la conferma.
Il vincolo vale per sito e REST API, inclusi gli account esistenti non verificati.

Dall'avviso si accede alla pagina di verifica per richiedere una nuova email.
Confermando il link firmato si abilita la pubblicazione senza un nuovo login;
i token esistenti restano utilizzabili. Modifica e cancellazione di contenuti
esistenti conservano i permessi attuali. La verifica non sostituisce i controlli
di visibilità, proprietà e moderazione.

## Attivazione delle API per le app

Completa l’installazione e applica gli [aggiornamenti](updates.it.md).
Le chiavi OAuth si creano al primo utilizzo. Se risultano illeggibili,
controlla la coppia database e `APP_KEY` prima di intervenire. Per configurare
un client pubblico con registrazione manuale puoi eseguire il comando
seguente, sostituendo nome e URL con quelli concordati con il fornitore.
Il reindirizzamento deve coincidere esattamente. Le app che usano la
[registrazione dinamica](api/clients.it.md) non richiedono questo passaggio.

```sh
php artisan passport:client --public --name="Example application" --redirect_uri="https://client.example/callback" --no-interaction
```
