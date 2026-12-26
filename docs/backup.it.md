> [OpenBook](README.it.md) · [English](backup.md)

# Backup e ripristino

## Cosa conservare insieme

| Componente | Perché serve |
|---|---|
| Database completo | Account, contenuti, configurazione del pannello, chiavi cifrate e riferimenti ai file |
| Configurazione e segreti, inclusa la `APP_KEY` originale | Accesso alle chiavi di federazione, OAuth e credenziali cifrate |
| Intera directory `storage/` o volume persistente | File locali pubblici e privati, lavori video e `installed.lock` |
| Oggetti S3, se usati | Anche i vecchi allegati possono dipendere dal bucket |
| Versione e configurazione del deploy | Per ripartire dalla stessa versione prima di aggiornare |

## Preparare la copia

1. Scegli un intervallo in base a quanti dati puoi permetterti di perdere.
   Prima di aggiornare o eliminare dati crea una copia aggiuntiva.
2. Sospendi le scritture, compresi cron e processi separati. Attendi che
   i lavori attivi terminino. Su hosting condiviso usa esportazione database
   e file manager del provider, includendo i file nascosti come `.env`.
3. Per Docker salva anche Compose, `docker/openbook.env`, segreti e volume
   `openbook-storage`. Per Helm salva valori, Secret e contenuto del volume.
   Copia gli oggetti esterni mantenendo le chiavi.
4. Annota data, versione e dominio. Conserva le copie cifrate fuori dal server
   e dalla directory pubblica. Riattiva il servizio e controlla le code.

## Ripristinare e verificare

1. Prepara la stessa versione con processi sospesi. Per le prove isola
   l’ambiente dalla rete esterna, dalla posta e dai bucket di produzione.
2. Ripristina configurazione, chiave originale, database e file prima di
   avviare i servizi. Non eseguire il wizard né rigenerare `APP_KEY`.
   Se compare l’installer, verifica il volume montato e `storage/installed.lock`.
3. Controlla proprietario e permessi dello storage, collegamento `public/storage`
   e accesso agli oggetti. Verifica login, preferenze e allegati vecchi e nuovi.
4. Per il rientro in produzione conserva il dominio originale e assicurati
   che la vecchia istanza sia spenta. Controlla i lavori pendenti prima di
   riprendere le consegne. Verifica posta e avanzamento delle code.

Ripeti periodicamente la prova su una copia isolata. La sostituzione
dell’immagine Docker da sola non ripristina dati e configurazione.
