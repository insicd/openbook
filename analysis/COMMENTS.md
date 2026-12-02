# Commenti ai post

## Obiettivo e perimetro

I commenti permettono di partecipare a una discussione dal Web, dalle API REST
e da istanze ActivityPub. Gli stessi servizi mantengono contenuto, struttura
del thread, menzioni, notifiche e contatori nei diversi percorsi.

Il perimetro comprende commenti ai post, risposte annidate, modifica del testo,
cancellazione, destinatari federati e recupero dei thread remoti. La modifica
conserva gli allegati esistenti. La creazione REST accetta testo e padre
facoltativo. Commenti agli eventi, upload REST indipendente e API dei Mi piace
ai commenti hanno contratti separati.

Il contratto pubblico completo è in `docs/api/openapi.json` e nelle guide
`docs/api/clients.md` e `docs/api/clients.it.md`. Questa analisi raccoglie le
scelte di dominio e le responsabilità interne, in relazione a
`analysis/REST_SERVICE.md`.

## Modello e invarianti

Un `Comment` appartiene a un post radice e può avere un commento padre.
`post_id` consente di leggere l'intera discussione con una query;
`parent_comment_id` conserva il collegamento diretto anche nei thread profondi.
Il limite di indentazione riguarda la presentazione. `inReplyTo` in ActivityPub
identifica sempre il padre diretto, oppure il post per i commenti di primo livello.
Le citazioni restano post autonomi con il proprio collegamento al contenuto citato.

Il commento conserva autore, testo, lingua, emoji, allegati ordinati, data di
pubblicazione, eventuale data di modifica e contatori. I commenti remoti hanno
un URI canonico d'origine. Le copie remote sono aggiornate dalle attività
verificate del loro autore.

La visibilità deriva dal post radice e dalla sua community. Le conversazioni
private sono risorse del sistema messaggi. Le letture dei commenti verificano
prima l'accesso al post e poi l'appartenenza del commento a quel post.

Il totale del post conta tutti i commenti pubblicati, comprese le risposte
annidate. Il contatore di un commento conta le sue risposte dirette.
Creazione e cancellazione aggiornano entrambi i livelli interessati una sola
volta. La modifica del testo conserva legami, pubblicazione e contatori.
La migrazione `2026_12_01_000000_recount_post_comments` riallinea i totali dei
post esistenti contando i commenti pubblicati, con aggiornamenti a lotti.

## Scritture, autorizzazioni e notifiche

`CommentComposer` è il servizio condiviso per creazione e modifica. Le nuove
creazioni applicano `ContentCreationGuard`, la verifica email e i controlli
sulle interazioni con autori remoti sospesi. Il padre deve appartenere allo
stesso post. I controller verificano anche disponibilità e stato del padre.

La modifica acquisisce il lock del commento e verifica autore locale e stato
pubblicato nella transazione. Aggiorna testo ed `edited_at`, conservando
identificativo, autore, post, padre, pubblicazione, lingua, emoji e allegati.
Un salvataggio con testo identico conserva il timestamp ed evita un Update
federato. L'autore può modificare un proprio commento anche sotto un post remoto.

La sincronizzazione delle menzioni è condivisa fra creazione e modifica.
Rimuove le menzioni eliminate dal testo, aggiunge quelle nuove ed esclude
l'autore del commento. Solo le nuove menzioni locali generano una notifica.
Le notifiche di commento o risposta seguono il destinatario diretto; la logica
esistente evita che una menzione alla stessa persona duplichi la notifica.

`LocalContentDeleter` e `CommentSoftDeleter` gestiscono la cancellazione,
svuotano il testo, aggiornano i contatori e producono Delete per il contenuto
locale. Le risposte pubblicate rimangono leggibili anche se il padre è stato
cancellato. La UI omette il contenuto del padre cancellato; le API REST
restituiscono 404 per il suo dettaglio.

La modifica è riservata all'autore. La cancellazione Web conserva le regole
di amministrazione del Core; REST richiede esplicitamente la proprietà e
non concede deleghe amministrative. Modifica e cancellazione di contenuti
esistenti restano disponibili senza una nuova verifica email. La sospensione
remota limita le nuove interazioni e lascia gestire i propri contenuti esistenti.

## Interfaccia Web

Il menu del commento mostra Modifica prima di Elimina quando la policy lo
consente, sia sotto il post sia nel thread focalizzato. La pagina di modifica
riusa il compositore con un contesto Comment esplicito, testo precompilato,
Salva e Annulla. Il commento aggiornato mostra la data di modifica.

Le route di modifica sono `GET /commenti/{comment}/modifica` e
`PUT /commenti/{comment}`. I controlli di visibilità e proprietà valgono anche
per richieste dirette. Il testo deve essere non vuoto e rispettare la lunghezza
configurata. La modifica riguarda il testo e conserva gli allegati esistenti.

Il modulo di risposta propone l'autore del messaggio e le persone già
menzionate, escludendo chi sta scrivendo e i duplicati. L'utente può modificare
il testo proposto. Le menzioni dei commenti vengono caricate insieme per
mantenere il numero di query indipendente dal numero di moduli visualizzati.
I commenti importati conservano anche le menzioni di attori remoti già noti,
così le risposte possono continuare a coinvolgerli.

## Destinatari e consegna ActivityPub

`CommentAudience` calcola i destinatari del commento. Il risultato contiene
`to`, `cc`, destinatari diretti, autore della collezione di follower e autore
del messaggio a cui si risponde. `ActivityDelivery::deliverComment` usa questo
risultato sia nella serializzazione sia nel calcolo delle inbox, per Create,
Update e Delete.

Per le discussioni ordinarie i destinatari diretti comprendono autore del
post originale, autore del padre immediato e persone menzionate, escludendo
chi scrive e i duplicati. L'autore del post radice riceve la risposta anche
senza una menzione visibile. La Note mantiene una menzione implicita del
destinatario diretto quando serve a rappresentare la risposta.

La visibilità stabilisce l'audience e la distribuzione.

| Contesto | Audience e consegna |
| --- | --- |
| Pubblico | Public in `to`, follower dell'autore e destinatari diretti in `cc`. |
| Non elencato | Follower dell'autore in `to`, Public e destinatari diretti in `cc`. |
| Solo follower | Collezione dei follower e destinatari diretti in `to`. |
| Diretto | Destinatari diretti, senza distribuzione ai follower. |
| Community privata | Group, suoi follower e destinatario della risposta diretta; la distribuzione personale resta esclusa. |

Una modifica include anche le menzioni della versione immediatamente precedente
fra i destinatari della consegna. Chi viene rimosso riceve quindi l'Update,
mentre i tag della nuova Note rappresentano le menzioni attuali.

`NoteSerializer` rappresenta il commento, `ActivitySerializer` costruisce
l'attività e `ActivityDelivery` risolve le inbox e accoda gli invii. La stessa
inbox riceve una sola consegna anche quando è raggiunta attraverso più
follower o destinatari. I blocchi di dominio e i controlli di visibilità
restano applicati. Solo i contenuti pubblici seguono il normale inoltro ai relay.

Le scritture locali accodano le consegne dopo il commit. Il successo della
richiesta indica che l'operazione è registrata e la consegna predisposta;
i normali job e retry completano il lavoro, anche con cron su shared hosting.

## Ricezione e inoltro delle risposte

L'inbox autentica le attività ricevute. `InboxActivityProcessor` elabora
Create, Update e Delete usando i servizi di dominio esistenti.
`RemoteNoteUpserter` salva post e commenti,
verifica la coerenza di autore e collegamenti e aggiorna i contatori. Le
modifiche remote mantengono la data di pubblicazione; `edited_at` del commento
remoto segue il comportamento corrente di importazione.

`InboxReplyForwarder` distribuisce le risposte pubbliche o non elencate ai
follower degli autori locali coinvolti nel thread. Include l'autore del post
radice e quello del padre immediato quando locale. La regola copre quindi
anche Mario che risponde al commento remoto di Anna sotto un post locale.
Le inbox vengono deduplicate nell'intera operazione.

L'inoltro conserva attività, autore, firma originale e destinatari ricevuti.
Richiede una Linked Data Signature verificabile dell'autore e un thread
pubblico o non elencato. Le community private e le conversazioni mantengono
il proprio accesso ristretto. Update e Delete ricevuti seguono gli stessi
controlli; la nuova creazione viene inoltrata soltanto alla prima importazione.

I job di inoltro vengono scritti nella coda database locale nella stessa
transazione del commento. Un rollback annulla anche le consegne. L'inbox
ricevente verifica l'autore indipendentemente dal firmatario HTTP del trasporto,
tramite firma del documento o recupero verificato all'origine.

## Recupero dei thread e contatori remoti

Il permalink ActivityPub di un post locale pubblico o non elencato espone
`replies` come `OrderedCollection`, con totale e collegamento alla prima pagina.
`PostRepliesCollection` elenca gli URI canonici dei commenti pubblicati,
incluse le risposte annidate, dai più recenti. Le pagine usano `orderedItems`,
`partOf`, `next` e `prev`. L'accesso segue la visibilità anonima del post locale.

`RemoteRepliesFetcher` recupera gli oggetti dalle origini e applica i controlli
di visibilità e appartenenza al thread. Quando lo stesso lotto contiene una
risposta e il suo padre, importa prima il padre. Il recupero è limitato a
40 elementi e 5 pagine, con TTL e aggiornamento forzato dal comando Web di
recupero aggiornamenti. Gli errori remoti lasciano disponibili i dati in cache.

Like e condivisioni sono sincronizzati dai totali esposti all'origine. Il
totale locale costituisce un minimo per le reazioni note all'istanza. La
raccolta dei commenti e i contatori rappresentano quanto l'istanza conosce;
la federazione e il recupero limitato possono lasciare una vista parziale.

## Contratto REST

I percorsi hanno prefisso `/rest/v1`, richiedono Bearer con scope `api` e un
account/Actor attivo. Risorse e liste sono restituite direttamente.

| Metodo e percorso | Risultato |
| --- | --- |
| `GET /posts/{postId}/comments` | 200 con lista piatta paginata di commenti pubblicati. |
| `POST /posts/{postId}/comments` | 201 con Comment e Location del dettaglio. |
| `GET /posts/{postId}/comments/{commentId}` | 200 con Comment. |
| `PATCH /posts/{postId}/comments/{commentId}` | 200 con il proprio commento locale aggiornato. |
| `DELETE /posts/{postId}/comments/{commentId}` | 204 dopo cancellazione del proprio commento locale. |

### Risorsa e input

Comment contiene `commentId`, `commentUri`, `commentPostId`,
`commentParentId`, `commentAuthor`, `commentContent` e `commentPublishedAt`.
Il padre è nullable e può riferire un commento successivamente cancellato.
L'autore usa PersonReference e il contenuto conserva la rappresentazione
locale o remota disponibile nel Core.

`commentEditedAt`, `commentLanguage`, `commentCustomEmojis` e
`commentAttachments` sono facoltativi e vengono omessi quando assenti.
Gli allegati sono risorse Media ordinate. I contenitori `commentCounters`
e `commentMyInteractions` sono obbligatori e non nullable, con
`commentLikesCount`, `commentRepliesCount` e `commentLiked`.

`NewComment` è separato dalla risorsa di risposta. Richiede `commentContent`,
stringa non vuota con massimo configurato. `commentParentId` è facoltativo e
nullable; un UUID deve indicare un padre pubblicato dello stesso post.
`PatchComment` accetta soltanto `commentContent`, obbligatorio. Il JSON è
rigoroso e le proprietà sconosciute vengono rifiutate. REST crea commenti
testuali e modifica il testo conservando gli allegati già presenti.

### Letture, accesso ed errori

La lista include le risposte a ogni livello. Il client ricostruisce l'albero
tramite `commentParentId`. `limit` è 20 per impostazione predefinita e arriva
a 100; `sort` accetta `commentPublishedAt`, `direction` è `asc` o `desc`.
L'ordine usa data di pubblicazione e ID nella stessa direzione. `after` è
l'ID dell'ultima voce e deve appartenere alla raccolta visibile e pubblicata.
Il seguito è esposto dal Link `rel="next"`. La modifica del testo conserva
la posizione nella lista; le pagine riflettono i dati disponibili al momento.

Ogni operazione risolve il post leggibile e pubblicato prima del commento.
Risorse assenti, invisibili, appartenenti ad altri post o prive della proprietà
richiesta restituiscono 404. Padre e ancora non ammissibili negli input danno
422 senza rivelare dati di altre discussioni. La creazione su post direct dà
409; le conversazioni private sono escluse dalla risorsa Comment.

Per i post remoti le letture riusano fetcher e TTL del dettaglio Post e
ricontrollano la disponibilità dopo il refresh, prima di rispondere o dare 304.
La cache delle letture è privata, con ETag e `Vary: Authorization`.
Scritture ed errori usano `no-store`. Gli altri errori seguono le convenzioni
REST con 400 per JSON malformato, 401 per autenticazione, 403 per permessi,
415 per tipo di contenuto, 422 per validazione e 429 per limiti di richiesta.

## Responsabilità e verifica

I controller Web e REST validano input, accesso e appartenenza, invocano i
servizi condivisi e costruiscono le risposte. `CommentPolicy` applica le
regole di proprietà. Parser, rendering, allegati e notifiche riusano il Core.
OpenAPI e guide pubbliche descrivono il contratto esterno in inglese;
le pagine utente e di federazione mantengono allineate le versioni linguistiche.

La copertura verifica proprietà e visibilità anche sulle richieste dirette,
preservazione di allegati e metadati, notifiche, contatori, paginazione e cache.
Per la federazione confronta destinatari del JSON con i job realmente accodati,
comprese menzioni rimosse, risposte annidate, inbox condivise e rollback.
Le consegne automatiche sono simulate. L'interoperabilità con server reali
è una verifica distinta.

Le query di lista e recupero sono limitate al post. Gli indici principali
sono `(post_id, created_at)`, `parent_comment_id` e l'URI canonico. I piani
MySQL delle query effettive vanno controllati anche dopo l'ancora, in entrambe
le direzioni. I test SQLite coprono comportamento e migrazioni; il test
`PostCommentMysqlTest` esercita schemi isolati e controlla EXPLAIN.

I comandi e i requisiti delle verifiche Web, REST, MySQL e browser sono in
`development/testing.md` e `development/testing.it.md`. Le suite pertinenti
sono `tests/Feature/Comments`, `tests/Feature/Rest/PostCommentTest.php` e i
test di federazione per audience, inbox, negoziazione e recupero delle risposte.
