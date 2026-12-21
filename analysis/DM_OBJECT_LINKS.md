# Condivisioni nei messaggi privati federati

Il web conserva una relazione con un post, un profilo o un evento. Il link HTML
da solo perde questa informazione e la pagina locale di un profilo remoto
richiede un account sull’istanza del mittente.

## Decisioni e limiti

1. Nelle sole conversazioni, aggiungere al testo un riferimento
   [FEP-e232](https://fediverse.codeberg.page/fep/fep/e232/) in `tag`. Usare
   l’ID ActivityPub dell’oggetto. Conservare il link HTML e, per i post,
   `quoteUrl`. I destinatari e le menzioni restano invariati.
2. In ricezione interpretare un unico riferimento non ambiguo. Il tag non
   certifica il tipo né l’autore. Consultare prima i dati locali, poi il
   documento all’URI indicato con le protezioni HTTP della federazione.
   Evitare di importare risposte, conversazioni o oggetti privati da URL.
   Una condivisione non concede permessi. Verificare la visibilità anche
   quando si carica la conversazione. Conservare il testo se manca la scheda.
3. Verificare invio, ricezione, fallback e revoca dell’accesso con test
   locali e trasporto simulato. Nessuna modifica REST o allo schema dati.

FEP-e232 identifica un riferimento. La scelta di mostrare una singola scheda
è di Openbook. La gestione di più schede per messaggio resta fuori ambito.
