# Blocchi personali

Obiettivo: impedire il contatto fra account personali, inclusi i bot remoti, su web e REST, indipendentemente
dalla collaborazione del server remoto. Nessun silenziamento o motivo pubblico.

1. Relazione direzionale fra attori, identificata anche dall’URI ActivityPub.
   Ogni direzione si revoca separatamente. Interrompere follow e richieste in
   entrambi i sensi. Conservare lo storico dei messaggi senza consentire l’invio.
2. Applicare l’esclusione reciproca prima di ordinamento, cursore e limite.
   Verificare su MySQL i rami Home, Mondo e le ricerche in entrambe le direzioni.
   Tenere separati accessi anonimi, moderazione e contenuti personalizzati.
3. Federare Block e Undo verso la sola inbox personale. Accettare solo attività
   del firmatario remoto verso persone locali. Un vecchio Undo non deve poter
   annullare un blocco successivo.
4. Comandi dal profilo, elenco personale e API autenticate. Verificare isolamento,
   idempotenza, visibilità, interazioni dirette e parità dei client.

Limiti: i contenuti pubblici restano consultabili da anonimi. Un altro server
può ignorare il blocco. Verificare separatamente il costo per liste molto grandi.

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
