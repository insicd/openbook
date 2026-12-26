# Cancellazione degli account locali e Delete federato

Web, amministrazione e REST usano la stessa procedura. La cancellazione
locale è immediata anche quando i server remoti sono irraggiungibili.

## Autorizzazione

Sul sito chi avvia la cancellazione conferma con la propria password.
Solo un amministratore può eliminare un altro utente senza ruolo amministrativo.
L’ultimo amministratore attivo deve prima nominarne un altro.

Via REST il token identifica l’unico account eliminabile. Lo scope condiviso
con le altre API richiede una conferma indipendente. Il codice inviato via
email evita di affidare la password al client.

## Rimozione locale

La transazione registra le consegne prima di rimuovere i legami. Riusa la
pulizia degli attori remoti, lasciando la verifica del mittente al percorso
di ricezione ActivityPub. Rimuove accessi, profilo, contenuti e pubblicazioni
in attesa. Le risposte altrui restano leggibili. Le community passano
all’amministratore attivo con l’account più vecchio tra quelli rimasti.
La rimozione dei file avviene dopo il commit.

Il nome utente resta riservato anche dopo l’anonimizzazione dell’attore.
Senza destinatari l’attore passa subito a `deleted`. Altrimenti `pending_delete`
ha gli stessi effetti per le letture finché il cron conclude le consegne.

## Consegna

La coda `local_delivery` registra un `Delete` pubblico per inbox nota dei
follower, degli account seguiti e dei contatti delle chat. Il documento
non elenca i destinatari. Un’interazione isolata come un Mi piace non basta
a includere un server. La transazione non effettua richieste di rete.

Il job usa l’URI originale e la chiave cifrata per firmare la consegna.
Un’impronta lega la firma all’inbox e al documento esatto. Ogni esito
definitivo rimuove l’impronta per impedire il riuso. Il cron elimina la chiave
e passa a `deleted` a consegne concluse o dopo sette giorni da `deleted_at`.
Senza cron la pulizia resta in attesa.

## Verifiche e limiti

Il codice REST resta valido dieci minuti e dipende da account, email, password
e token. Un nuovo codice per lo stesso token sostituisce il precedente.
Servono un trasporto email funzionante e una cache persistente fra richieste.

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
