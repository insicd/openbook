> [OpenBook](README.it.md) · [English](troubleshooting.md)

# Risolvere problemi sull’istanza

Annota ora, fuso, versione e ultima modifica. Verifica se il problema riguarda
un solo account, un solo dominio remoto o tutta l’istanza. Prima di ritentare
un’operazione controlla se ha già avuto effetto.

## Dove guardare

- **Pannello → Code e processi** mostra attività in attesa, fallite e ricevute.
  Leggi l’errore prima di scegliere se riprovare.
- Con `LOG_CHANNEL=stack` e `LOG_STACK=single` consulta `storage/logs/laravel.log`.
  Se la richiesta non raggiunge OpenBook controlla il log del server web.
- In Docker usa `docker compose logs --tail=100 web cron inbox delivery`.
  In Kubernetes controlla gli eventi del Pod e i log di `prepare` e `web`.
  Una risposta da `/up` da sola non conferma il funzionamento delle code.

## Sintomi e prime verifiche

| Sintomo | Cosa verificare |
|---|---|
| Non arrivano post | Controlla se arrivano attività in Inbox, poi verifica blocchi del dominio, [cron](maintenance.it.md) e arretrato. |
| I post non raggiungono altri server | Verifica visibilità e destinatari, poi le consegne fallite e il dominio interessato. Controlla HTTPS e orologio del server. |
| Una richiesta di follow resta in attesa | Il destinatario può richiedere l’approvazione. Verifica la consegna e attendi i controlli periodici prima di ripetere la richiesta. |
| Il cron web restituisce un errore | Controlla [abilitazione, token e intervallo](maintenance.it.md#cron-e-attivita-periodiche). |
| Le email non arrivano | Se `MAIL_MAILER=log`, configura [SMTP](install.it.md#prima-di-aprire-le-registrazioni). Controlla mittente, porta, credenziali e spam. |
| Una foto locale non si carica | Prova un file piccolo. Verifica limiti del proxy e di PHP, spazio e permessi. Per S3 controlla separatamente connessione e URL pubblico. |
| Manca una foto remota | Riprova e verifica se il server originale offre ancora il file. |
| Un video resta in coda | Il cron ordinario non elabora video. Verifica [processo video](media.it.md#video), FFmpeg e ffprobe con l’utente del servizio. |
| Una modifica a `.env` non ha effetto | Verifica [preferenze del pannello e cache](configuration.it.md). Controlla che i processi abbiano riletto i valori. |
| Dopo un aggiornamento compare l’installer | Fermati e verifica [volume, configurazione e blocco di installazione](backup.it.md). |

Dopo la correzione ripeti una sola prova e controlla il risultato. Se chiedi
assistenza, includi versione, metodo di installazione ed errore ripulito da
dati personali, credenziali, cookie, token e link privati.
