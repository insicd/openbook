# FEP-ee3a — Dati di scatto

La [bozza FEP-ee3a](https://codeberg.org/fediverse/fep/src/branch/main/fep/ee3a/fep-ee3a.md)
usa `exifData` sul singolo allegato. [Vernissage](https://github.com/VernissageApp/VernissageServer/blob/main/Sources/VernissageServer/VernissageServer.docc/ActivityPub.md)
usa Image, [Pixelfed](https://github.com/pixelfed/pixelfed/blob/dev/app/Services/MediaService.php)
anche Document. Il vecchio campo proprietario exif resta fuori dal primo intervento.

## 1. Ricezione e consultazione

Importare i dati tecnici esplicitamente inviati da un server remoto, senza
richiedere il file. Conservare solo i campi ammessi, con valori testuali
limitati. Escludere localizzazione, date, software, proprietario, seriali e
campi liberi. I dati sono dichiarazioni della sorgente, prive di verifica.

Un autore può riusare lo stesso URL in più post con metadati differenti.
Salvare il JSON opzionale su post_attachments, caricato insieme alla posizione,
per isolare le pubblicazioni e rimuovere i dati se spariscono in un Update.
Mostrare i dettagli della singola foto nella galleria web e nel visualizzatore.
Esporre postAttachments[].mediaExif in lettura con le autorizzazioni del post.
Nessuna retroimportazione massiva. I post già presenti si aggiornano alla
successiva sincronizzazione con la sorgente.

## 2. Preferenze locali

In **Account e privacy** la casella per condividere i dati di scatto è disattivata
per account nuovi ed esistenti. La bozza FEP-ee3a include i dettagli del dispositivo
tra le informazioni sensibili. Anche senza GPS, la fotografia può rivelare
il modello del telefono. La scelta resta locale e non modifica il profilo federato.

La preferenza si applica
alle nuove foto al caricamento, senza alterare post già pubblicati o dati ricevuti.
GPS, data e ora, numeri di serie e proprietario restano esclusi anche con consenso.
La pulizia dei file resta indipendente dalla scelta.

## 3. Upload e invio

Per le nuove foto dei post, anche aggiunte durante una modifica, leggere
i dati tecnici prima della conversione solo se la preferenza è attiva.
Usare ext-exif facoltativa per JPEG. Per PNG, WebP e AVIF serve anche
vipsheader per leggere il blocco EXIF, quando presente. Nessuna lettura
dalle GIF. Se i metadati mancano o sono illeggibili il post resta pubblicabile.

In REST accettare mediaExif per foto nel multipart. I valori validi del client
prevalgono campo per campo. Scartare le chiavi sconosciute e ignorare i dati
senza consenso. Nei post con video conservare nella coda solo i valori ammessi
e ricontrollare il consenso alla pubblicazione. Eliminare i dati temporanei
dopo la pubblicazione. Federare exifData sul singolo allegato senza alterare
testo alternativo, formato o varianti HDR. I dati già pubblicati non cambiano.
