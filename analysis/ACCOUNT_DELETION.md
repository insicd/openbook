# Cancellazione degli account locali e Delete federato

L'operazione elimina un account locale e riusa la rimozione dell'attore remoto
per mantenere leggibili i rami di conversazione altrui. Web, amministrazione e REST usano la stessa transazione.
Prima di rimuovere i legami si accoda un Delete pubblico per inbox nota dei
contatti remoti (follow nei due sensi e conversazioni). Nessun elenco di
destinatari nel documento, nessuna richiesta di rete nella transazione.
Gli accessi e i contenuti spariscono subito. Senza destinatari si conclude
subito, altrimenti `pending_delete` equivale a `deleted` per le letture.
Resta la chiave cifrata per firmare solo le consegne registrate. Ogni esito
definitivo rimuove l'impronta di inbox e attività. Il cron elimina la chiave
e passa a `deleted` a consegne concluse o dopo sette giorni, anche se un job
si perde. Senza cron la pulizia resta in attesa. La rimozione locale non garantisce la cancellazione di copie
esterne, backup, registri operativi o riferimenti scritti da altri.

1. Isolare la pulizia comune. Mantenere separato il controllo sull'origine
   nelle attività remote. Anonimizzare l'attore, riservare il vecchio indirizzo
   per evitare che un nuovo account erediti l'identità federata, svuotare i
   contenuti, cancellare profilo, accessi e pubblicazioni in attesa. Eliminare
   i file dopo il commit. Trasferire le community al primo altro amministratore
   attivo per anzianità. Proteggere l'ultimo amministratore attivo.
2. Usare una conferma esplicita sul web con password dell'operatore.
   Solo un amministratore può eliminare altri utenti non amministratori.
3. Per REST limitare il destinatario al titolare del token. Lo scope condiviso
   con le altre API richiede una conferma indipendente. Inviare un codice
   temporaneo alla casella dell'account senza chiedere password al client.
4. Verificare revoca, autorizzazioni, anonimizzazione, rollback e file.
   Documentare le limitazioni e aggiornare le tre lingue e OpenAPI.

## Consegna

La coda `local_delivery` condivide la transazione con la cancellazione.
Il job mantiene l’URI originale per la firma HTTP, mentre l’attore viene
già anonimizzato. La chiave privata rimane cifrata nel database. L’impronta
associa l’inbox e il documento esatto alla consegna, così un vecchio job
o un duplicato già completato non può riutilizzare la firma.
La scadenza decorre da `deleted_at`, istante della rimozione locale.
Non si contattano server estranei ai legami noti. Un’interazione pubblica
isolata, per esempio un like, non basta a includere un server.

## Verifiche e limiti

Il codice REST resta valido dieci minuti e dipende da account, email, password e token.
Richiedere un nuovo codice dallo stesso accesso sostituisce il precedente.
La verifica usa una cache condivisa fra le richieste. Servono un trasporto
email funzionante e una cache persistente fra richieste.

Prova su MySQL con 1.800 utenti di contorno e dati sintetici per post,
commenti, reazioni, follow, blocchi e token. EXPLAIN mostra che la ricerca
del successore può esaminare tutti gli utenti attivi tramite l'indice sullo
stato. Si cerca quindi l'ID senza lock e si ricontrollano i requisiti sotto
lock sulla chiave primaria. Per le destinazioni, il join sui contatti usa gli indici dei due versi
di follow e conversazioni e la chiave primaria degli attori. Il cron usa
l’indice su stato e data di cancellazione e la chiave primaria delle consegne.
Il test non misura tempi su istanze reali.

Il segnaposto interno, le relazioni con contenuti altrui e la riserva del
nome sono forme di pseudonimizzazione. Restano da trattare separatamente
conservazione di log, backup, attività già in coda, copie federate e
verifica della rimozione fisica se lo storage non risponde.
