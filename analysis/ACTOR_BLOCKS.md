# Blocchi personali

Il blocco impedisce i contatti sul sito e via REST anche se il server remoto
lo ignora. Si applica agli account personali e ai bot remoti. I contenuti
pubblici restano consultabili senza autenticazione.

## Relazioni e visibilità

Ogni persona può revocare solo il proprio blocco. Basta un blocco in una
delle due direzioni per interrompere follow e richieste reciproche e impedire
nuovi messaggi. Lo storico delle chat resta leggibile. Le operazioni di
follow e blocco ricontrollano lo stato di entrambi gli attori sotto lock
per evitare di ricreare relazioni dopo una cancellazione.

Le timeline escludono gli account prima della paginazione. La moderazione
resta separata dalle viste personali.

## Federazione

OpenBook invia `Block` e `Undo` alla sola inbox personale. In ingresso verifica
il firmatario remoto e il destinatario locale. L’URI dell’attività distingue
blocchi successivi tra gli stessi attori, così un vecchio `Undo` non può
annullare un blocco più recente.

## Commenti

Web e REST mantengono il commento nella sua posizione e mostrano le risposte
visibili. Il segnaposto non espone autore, testo originale o allegati e non
consente interazioni. Elenco e dettaglio REST usano la stessa rappresentazione
con `commentHidden: true`, autore inattivo con UUID nullo (tutti zeri) e URL
locale, perché l’URI remoto può contenere il nome utente. La lingua di nome
e testo segue `Accept-Language` senza parametri aggiuntivi.

## Verifica delle timeline

La richiesta riusa due letture per spettatore, una per direzione. Senza blocchi
la query dei post resta invariata. Fino a 64 attori esclusi si usa un elenco
di ID. Oltre questa soglia si usano due sottoquery per limitare il numero di
parametri ripetuti nei rami di Home. La soglia limita i parametri SQL, mentre
la memoria della richiesta cresce con il numero di relazioni dell’utente.

Su MySQL, con 400 attori remoti, 12.000 post e 3.000 condivisioni sintetiche,
EXPLAIN con 0, 2 e 70 esclusioni ha confermato l’uso degli indici sui post
e sui follow in Home (prima pagina e pagina con cursore) e sui post in Mondo.
Nel ramo Community MySQL può materializzare la sottoquery con una scansione
di `relevant_announces` anche senza blocchi. Le due letture dei blocchi usano la chiave
primaria e l’indice inverso. Restano gli ordinamenti sui risultati intermedi
di Home. Ripetere la verifica con distribuzioni reali prima di trarre conclusioni
sui tempi di risposta.
