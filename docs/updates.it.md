> [OpenBook](README.it.md) · [English](updates.md)

# Aggiornare un’istanza

Usa il metodo con cui hai installato OpenBook. Per [Docker](docker.it.md#aggiornamenti)
e [Kubernetes](kubernetes.it.md#aggiornamenti-e-conservazione-dei-dati) segui
la procedura dedicata, senza applicare archivi dal pannello.

## Prima di iniziare

- Leggi il [changelog](../CHANGELOG.md) e controlla i [requisiti](install.it.md#requisiti)
  sia per il sito sia per il cron.
- Conserva una [copia coerente](backup.it.md) di database, `.env` con `APP_KEY`, storage
  e oggetti esterni. Annota la versione installata.
- Pianifica una finestra di manutenzione. Ferma cron e processi separati,
  attendi i lavori in corso e sospendi le scritture. Su istanze grandi,
  il primo calcolo dello [storico hashtag](maintenance.it.md#storico-persistente-degli-hashtag)
  può richiedere tempo perché copre fino a 24 mesi.

## Dal pannello su hosting condiviso

Apri **Pannello → Aggiornamenti**, verifica la versione proposta e applica
l’archivio ufficiale. OpenBook ne verifica l’integrità, attiva la manutenzione
e aggiorna il database conservando `.env` e `storage/`.

## Da terminale

Aggiorna il codice alla versione scelta senza sovrascrivere la configurazione.
Dalla directory del progetto, con l’utente del sito, esegui in ordine:

```sh
composer install --no-dev --optimize-autoloader
php artisan migrate --force
```

Se utilizzi le cache, rigenera quelle attive con `php artisan config:cache`,
`php artisan route:cache` e `php artisan view:cache`.

## Verifiche finali

Controlla versione nel footer, accesso, immagini e impostazioni. Riattiva
cron e processi con la nuova versione e controlla che le code avanzino.
Se una migrazione fallisce, mantieni sospese le scritture. Per tornare
indietro ripristina insieme codice, dati e configurazione della stessa versione.
