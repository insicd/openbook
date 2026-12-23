# API REST sperimentale

> [English](README.md) · [OpenAPI JSON](openapi.json) · [Integrazione client](clients.it.md)

Le API REST servono le applicazioni OpenBook indipendenti, tra cui app native,
frontend specializzati e integrazioni di terzi. Le operazioni amministrative
sono disponibili nell’interfaccia Web.

**Il supporto è sperimentale per copertura e contratto, ed è utilizzabile anche
in produzione.** REST/OAuth e gestione degli accessi non dipendono da APP_ENV.
Restano obbligatori installazione completata, migrazioni OAuth e configurazione
sicura dell’istanza. Le chiavi di firma vengono inizializzate automaticamente.
Non è un’API Mastodon né una rappresentazione ActivityPub. La preparazione operativa è descritta sotto.

## Funzionalità disponibili

Sono rappresentate Instance, Me, Person, PersonReference, Follow, Hashtag, Notification, Conversation, Message, Share, Post, Comment e Collection.
NewPost e PatchPost descrivono gli input dei post; PatchFollowRequest accetta
le richieste ricevute. Media e Location sono oggetti già incorporati nei Post,
senza endpoint autonomi di upload o gestione.

| Entità | Endpoint | Funzione |
| --- | --- | --- |
| Instance | `GET /rest/v1/instance` | Metadati statici dell’istanza |
| Search | `GET /rest/v1/search` | Ricerca tra le entità supportate |
| Hashtag | `GET /rest/v1/hashtags/{tag}` | Dettaglio di un hashtag noto |
| Hashtag | `GET /rest/v1/me/hashtags` | Elenco dei propri hashtag seguiti |
| Hashtag | `GET /rest/v1/hashtags/trending` | Hashtag in tendenza |
| Hashtag | `GET /rest/v1/hashtags/{tag}/posts` | Elenco dei post associati a un hashtag |
| Follow | `GET /rest/v1/hashtags/{tag}/follow` | Stato del proprio follow di un hashtag |
| Follow | `PUT /rest/v1/hashtags/{tag}/follow` | Segui un hashtag |
| Follow | `DELETE /rest/v1/hashtags/{tag}/follow` | Smetti di seguire un hashtag |
| Me | `GET /rest/v1/me` | Identità autenticata |
| Me | `GET /rest/v1/me/posts` | Propri post, senza rilanci altrui |
| Conversation | `GET /rest/v1/me/conversations` | Elenca le tue conversazioni private |
| Conversation | `GET /rest/v1/conversations/{conversationId}` | Partecipanti, ultimo messaggio e posizione di lettura personale |
| Conversation | `PATCH /rest/v1/conversations/{conversationId}` | Conferma fino a quale messaggio hai letto |
| Message | `POST /rest/v1/persons/{personId}/messages` | Avvia o prosegui una conversazione privata |
| Message | `GET /rest/v1/conversations/{conversationId}/messages` | Consulta lo storico dei messaggi |
| Message | `POST /rest/v1/conversations/{conversationId}/messages` | Invia un messaggio in una conversazione esistente |
| Person | `GET /rest/v1/persons/{personId}` | Dettaglio del profilo |
| Person | `GET /rest/v1/persons/{personId}/followers` | Follower del profilo |
| Person | `GET /rest/v1/persons/{personId}/following` | Persone seguite |
| Person | `GET /rest/v1/persons/{personId}/posts` | Post e rilanci del profilo |
| Collection | `GET /rest/v1/persons/{personId}/collections` | Collezioni visibili del profilo |
| Collection | `GET /rest/v1/me/collections` | Proprie collezioni e presenza di una voce |
| Collection | `GET /rest/v1/collections/{collectionId}`, `GET …/posts`, `GET …/persons` | Dettaglio e contenuti |
| Collection | `POST /rest/v1/collections`, `PATCH /rest/v1/collections/{collectionId}` | Creazione e modifica di descrizione e visibilità |
| Collection | `PUT` / `DELETE …/posts/{postId}` e `…/persons/{personId}` | Salvataggio e rimozione di una voce |
| Follow | `GET /rest/v1/me/follow-requests` | Richiedenti in attesa |
| Follow | `PATCH /rest/v1/me/follow-requests/{personId}` | Accettazione della richiesta |
| Follow | `DELETE /rest/v1/me/follow-requests/{personId}` | Rifiuto della richiesta |
| Follow | `GET /rest/v1/persons/{personId}/follow` | Stato del proprio follow |
| Follow | `PUT /rest/v1/persons/{personId}/follow` | Follow o richiesta |
| Follow | `DELETE /rest/v1/persons/{personId}/follow` | Rimozione o ritiro del follow |
| Post | `GET /rest/v1/posts` | Mondo o timeline personale |
| Post | `POST /rest/v1/posts` | Creazione testuale o con allegati |
| PostPublication | `GET /rest/v1/postPublication/{postPublicationId}` | Monitoraggio di una propria pubblicazione differita |
| PostPublication | `DELETE /rest/v1/postPublication/{postPublicationId}` | Annullamento di una propria pubblicazione in attesa o fallita |
| Post | `GET /rest/v1/posts/{postId}` | Dettaglio del post |
| Post | `PATCH /rest/v1/posts/{postId}` | Modifica dei propri post semplici |
| Post | `DELETE /rest/v1/posts/{postId}` | Eliminazione dei propri post locali |
| Post | `PUT /rest/v1/posts/{postId}/announce` | Rilancio manuale |
| Post | `DELETE /rest/v1/posts/{postId}/announce` | Rimozione del proprio rilancio |
| Post | `PUT /rest/v1/posts/{postId}/like` | Aggiunta del proprio Mi piace |
| Post | `DELETE /rest/v1/posts/{postId}/like` | Rimozione del proprio Mi piace |

Tutte le chiamate REST richiedono Bearer OAuth, account e attore attivi e scope
`api`. Il cookie della sessione Web non basta, neppure per contenuti pubblici.
Ruoli admin/moderatore non conferiscono privilegi aggiuntivi nelle route REST.

## Rappresentazioni e contenuti

- Oggetto o array diretto, senza wrapper `data`. L’OpenAPI definisce campi,
  obbligatorietà, nullabilità ed esempi; proprietà opzionali e null sono distinti.
- Nomi e enum case-sensitive in lowerCamelCase; i nomi del protocollo OAuth
  mantengono il formato standard.
- Person comprende `person`, `application`, `feed` e `group`, con lo stesso
  formato per identità locali/remoti disponibili. La Person group è l’identità
  della community, non il futuro oggetto Community. PersonReference è la forma
  compatta con ID, username, dominio, nome e avatar opzionale.
- `myPerson` è la Person completa dell’utente autenticato. `/me/posts` seleziona
  ownership; `/persons/{personId}/posts` comprende invece anche i rilanci.
- `personSummary` e `postContent` sono testo disponibile in OpenBook, senza nuovo
  rendering HTML: Markdown o testo semplice secondo la fonte. Non si promette
  il documento originale remoto. Il client gestisce rendering e sanitizzazione.
  `personFields` contiene coppie label/value, anche quando il valore non è un URL.
- Instance espone nome, dominio, URL canonico, descrizione, icona opzionale e
  limiti effettivi di upload, senza statistiche. Una descrizione non configurata
  è una stringa vuota.
- I dati federati rappresentano ciò che l’istanza conosce: elenchi e cronologie
  remote possono essere parziali, non sono inventari globali.

## Lingua della risposta

Con `Accept-Language: fi-FI, en;q=0.8` il client preferisce il finlandese e
come seconda scelta l’inglese. OpenBook supporta inglese (`en`), finlandese
(`fi`) e italiano (`it`). Per le varianti regionali usa la lingua di base.
In assenza di una preferenza supportata usa la lingua dell’account, poi
quella dell’istanza. Un peso pari a zero esclude la lingua quando è
disponibile un’alternativa.

Le risposte REST con esito positivo indicano in `Content-Language` la lingua
dei testi generati dal server, come le notifiche, gli avvisi automatici sui
contenuti sensibili e la dicitura per gli utenti cancellati. Contenuti degli utenti,
identificativi delle API e impostazioni dell’account restano invariati. In cache occorre distinguere
le risposte per autorizzazione e preferenza linguistica.

## Limiti di upload

GET /instance include `instanceUploadLimits`, con tutte le dimensioni in byte:

```json
{
  "maxAttachmentsPerPost": 4,
  "maxAttachmentBytes": 8388608,
  "maxVideoAttachmentBytes": null,
  "maxRequestBytes": 67108864
}
```

Numero e dimensioni per file sono il minimo tra il limite OpenBook e quello del
runtime che serve la richiesta; immagini/audio e video possono avere soglie
diverse. Il video è null se disabilitato. Numero zero indica che non si possono
caricare allegati; con upload HTTP disabilitati anche le dimensioni per file sono
zero. `maxRequestBytes` è il limite separato per l'intero body multipart, compresi
tutti i file, il JSON e la struttura; null indica assenza di una soglia finita nel
runtime. Non riempire questa soglia con i soli byte dei file. Server web o proxy
possono imporre un limite inferiore che l'endpoint non può conoscere.
L'ETag cambia quando cambiano i limiti esposti. Sono limiti dell'installazione,
non quote residue dell'account o garanzie di successo di un particolare upload.

## Letture e paginazione

| Raccolta | Confine e dimensione | Ordine |
| --- | --- | --- |
| Follower, seguiti e richieste ricevute | `after` = ultimo personId; `limit` 20 predefinito, massimo 100 | `sort=personId`; `direction=asc` predefinita o `desc` |
| `/me/hashtags` | `after` = ultimo hashtagName, `limit` 20/100 | `sort=hashtagName`, `direction=asc` |
| `/me/posts`, `/posts?engine=world` e `/hashtags/{tag}/posts` | `after` = ultimo postId; `limit` 20/100 | `sort=postPublishedAt`; `direction=desc` |
| `/posts?engine=timeline` | `after` + `afterAt`; `limit` 20/100 | `sort=postTimelineAt`; `direction=desc` |
| `/persons/{personId}/posts` | `after` + `afterAt`; dimensione pagina configurata per il Web, `limit` non ammesso | `sort=postTimelineAt`; `direction=desc` |

Seguire l’header standard `Link: <URL>; rel="next"` quando presente. Non ci sono
cursori persistiti sul server, né parametri `cursor` o `page` per queste liste.
Nella timeline/profilo `afterAt` è la data ISO restituita come postTimelineAt:
il link fornisce sempre entrambi i parametri, anche se l’ancora viene rimossa.
Nei gruppi la data di ordinamento del profilo è quella di pubblicazione.
Per World, `/me/posts` e i post di un hashtag l’ancora deve essere ancora
disponibile nella raccolta. Con `422`, il client riparte dalla prima pagina.
La navigazione non è uno snapshot immutabile.

Un `Hashtag` contiene il nome canonico `hashtagName` e il proprio `followStatus`
(`none` o `accepted`). Il dettaglio restituisce 404 per nomi sconosciuti o non
validi. L’elenco `/me/hashtags` include i tag seguiti anche senza post. Seguire
il Link alla pagina successiva. Se il tag di riferimento non è più seguito,
la risposta è 422 e si riparte dalla prima pagina.

`/hashtags/trending` restituisce in un unico array i primi 100 tag della
classifica web, ordinati per `hashtagUsageCount` decrescente e poi per nome.
Il conteggio compare solo in questa lista. Comprende post ed eventi pubblici
e non elencati noti all’istanza nel periodo configurato (sette giorni di
default), con le regole di moderazione del web. Per il dettaglio del tag
#trending usare `/hashtags/%23trending`.

Per i percorsi hashtag si usa il nome canonico minuscolo senza `#`, come in
`/rest/v1/hashtags/fotografia/posts`. La risposta è un array di `Post` con i
post pubblicati e visibili già noti all’istanza per il tag. Un tag noto senza
post visibili restituisce `[]`. Un tag invalido o sconosciuto restituisce `404`.

World è il motore predefinito e segue la selezione del Mondo Web; timeline segue
la home personale. `postAnnounce` è il contesto di un rilancio selezionato dal
feed e può essere assente. Non viene inventato per dettagli, World o /me/posts.
`postMyInteractions.postDirectAnnounced` indica invece il proprio rilancio
manuale; `postAnnounced` comprende anche le condivisioni implicite delle citazioni.
`postMyInteractions.postBookmarked` vale true quando il post è salvato in
almeno una collezione dell’utente autenticato.

Il dettaglio Person aggiorna metadati e conteggi remoti secondo le cache
esistenti; il suo elenco post importa i contenuti quando scade il TTL.
Il dettaglio Post usa l’aggiornamento remoto del Web. Gli errori remoti
conservano i dati in cache quando ancora accessibili. Le autorizzazioni sono
ricontrollate dopo i refresh. Le liste di persone/richieste non avviano fetch.

## Collezioni

Il proprietario vede le proprie collezioni pubbliche e private. Gli altri
vedono quelle pubbliche, comprese le collezioni remote disponibili. L’elenco
dei post rispetta la visibilità del post originale e le preferenze di
raccolta dell’autore. L’elenco dei profili usa `PersonReference` con
`followStatus`.

Per popolare il menu di salvataggio, usa `GET /rest/v1/me/collections?postId=…`
oppure `personId` per un profilo. Ogni collezione dell’utente ha il campo
`collectionContainsItem` per indicare se contiene già l’elemento. Segui
l’header `Link` per la pagina successiva. Le liste accettano `limit`
(predefinito 20, massimo 100) e `after`, l’ID dell’ultima voce ricevuta.
Ometti `after` alla prima richiesta. Se la voce indicata non è più
disponibile nella lista, la risposta è `422`.

`POST /rest/v1/collections` accetta `postId` oppure `personId` per salvare
il primo elemento insieme alla nuova collezione. La risposta `201`
contiene la collezione e il suo `Location`. `PUT` e `DELETE` sulla voce
la aggiungono o la rimuovono dalla collezione indicata e rispondono `204`.

## Notifiche

`GET /rest/v1/me/notifications` restituisce le notifiche dell’account
autenticato dalla più recente. Usa `limit` (20 per impostazione predefinita,
massimo 100) e segui l’header `Link`, che fornisce l’ancora `after` per la
pagina successiva. Se l’ancora non è disponibile, la risposta è `422`.

Ogni voce include il tipo, la data, lo stato di lettura e il testo. Quando
disponibili, include anche il profilo che ha generato la notifica e la
destinazione.
`GET /rest/v1/me/notifications/unread-count` restituisce `notificationUnreadCount`
per il badge. Entrambi i GET supportano `If-None-Match` e lasciano intatto lo
stato di lettura.

Invia `{"notificationRead": true}` con `PATCH /rest/v1/me/notifications` per
segnare tutte le notifiche come lette, oppure aggiungi `/{notificationId}` al
percorso per segnarne una sola. Una richiesta riuscita restituisce `204`. Lo
stato di lettura delle notifiche è distinto da quello delle conversazioni.

### Messaggi privati e condivisioni

**Modifica incompatibile.** Per `directMessage` e `contentShared` usa
`notificationTarget.conversationId` e `notificationTarget.messageId` al
posto di `notificationTarget.postId`. La destinazione viene omessa se
la conversazione o il messaggio non sono disponibili.

I messaggi di testo aggiornano una notifica per conversazione. Ogni
condivisione riconosciuta genera una notifica `contentShared` distinta,
anche se accompagnata da testo. `notificationActor` identifica il mittente.
Per aprire direttamente il contenuto usa `notificationShare`, se presente.

| `shareType` | Campo | Destinazione |
| --- | --- | --- |
| `post` | `postId` | `GET /rest/v1/posts/{postId}` |
| `person` | `personId` | `GET /rest/v1/persons/{personId}` |
| `event` | `eventId` | Il dettaglio evento non è disponibile in REST v1 |
| `hashtag` | `hashtagName` | `GET /rest/v1/hashtags/{tag}` |

Se cambia l’accesso, il server può omettere `notificationShare` mantenendo
la destinazione della chat. Scarta eventuali riferimenti precedenti in cache.
Se mostri solo le condivisioni, segna come lette le singole notifiche.

## Invio di messaggi privati

Usa `POST /rest/v1/persons/{personId}/messages` al primo contatto o per
riutilizzare la stessa conversazione individuale. Per rispondere usa il
`messageConversationId` restituito con
`POST /rest/v1/conversations/{conversationId}/messages`.
Entrambe le POST accettano lo stesso corpo JSON `NewMessage`. Questo esempio
condivide un hashtag senza testo aggiuntivo.

```json
{
  "messageShare": {
    "shareType": "hashtag",
    "hashtagName": "photography"
  }
}
```

Invia `messageContent` (testo semplice, massimo 5.000 caratteri), una
`messageShare` nello stesso formato di `notificationShare`, oppure entrambi.
Ometti i campi inutilizzati. L’hashtag deve già esistere sull’istanza.
Una condivisione non valida fa fallire l’intero invio con `422`, anche
in presenza di testo.

Servono email verificata e permesso di scrivere al destinatario (`403`).
Una conversazione inesistente o estranea restituisce `404`. Il server
ricava il destinatario dal percorso. La risposta `201` contiene il
`Message` salvato. La consegna remota può avvenire in seguito. L’invio
lascia invariata la posizione di lettura. Ripetere la richiesta può
creare un secondo messaggio.

## Elenco delle conversazioni

`GET /rest/v1/me/conversations` restituisce le tue chat a partire dal primo
messaggio, ordinate per ultimo arrivo e poi per `conversationId`, entrambi
decrescenti. Ogni elemento ha gli stessi campi del dettaglio. Se tutti i
messaggi sono stati eliminati, `conversationLastMessage` può essere nullo.
La GET supporta `If-None-Match` e lascia invariata la lettura.

La pagina contiene fino a 20 chat per impostazione predefinita (`limit` da
1 a 100). Segui il link `rel="next"` con `after` uguale all’ultimo ID.
Un cursore estraneo all’elenco dà `422`. I nuovi arrivi possono riportare
una chat in testa. Quando aggiorni la lista, unisci le chat per `conversationId`.

## Storico dei messaggi

`GET /rest/v1/conversations/{conversationId}/messages` restituisce gli ultimi
20 messaggi (`limit` da 1 a 100). Ogni pagina è in ordine crescente di
`messageReceivedAt` e poi di `messageId`, anche per gli arrivi federati tardivi.
Usa `before` con il primo ID per risalire nello storico oppure `after` con
l’ultimo per recuperare i nuovi arrivi. Il messaggio indicato è escluso.
Il link `rel="next"` prosegue nella stessa direzione, verso il passato
se parti senza cursore.

La GET supporta `If-None-Match` e lascia invariata la lettura di messaggi e
notifiche. Una conversazione inesistente o estranea dà `404`. Due cursori
insieme o un ID non disponibile nella chat danno `422`.

## Dettaglio della conversazione e posizione di lettura

Usa l’ID della conversazione ricevuto nel messaggio o nella notifica con
`GET /rest/v1/conversations/{conversationId}`. La GET è privata, supporta
`If-None-Match` e lascia invariata la lettura di messaggi e notifiche.
Restituisce entrambi i partecipanti, la tua posizione di lettura,
`conversationUnread`, `conversationCanSend` e l’ultimo messaggio disponibile,
anche se inviato da te. In una chat vuota l’ultimo messaggio è nullo.

Controlla `personStatus` per ogni partecipante. Con `deleted`, il riferimento
mantiene `personId` e un nome di cortesia in `personName`. Username e dominio
sono stringhe vuote e l’avatar è omesso. Mostra «Utente cancellato» nella
lingua del client, senza indirizzo o link al profilo. La conversazione resta
consultabile anche se vuota e `conversationCanSend` è falso. Usa questo campo
per abilitare l’invio anche con partecipanti `active` o `inactive`.

Dopo aver mostrato un messaggio ricevuto, invia il suo ID a
`PATCH /rest/v1/conversations/{conversationId}`.

```json
{
  "conversationLastReadMessageId": "01900000-0000-7000-8000-000000000006"
}
```

La PATCH restituisce `200 Conversation` con la posizione effettiva.
Le conferme ripetute o arretrate non la fanno retrocedere. Vengono segnate
come lette solo le notifiche fino a quel messaggio. Conta l’ordine di arrivo
locale e, a parità di data, l’ID del messaggio. Un messaggio inviato da te,
eliminato o estraneo alla chat dà `422`. Entrambi gli endpoint restituiscono
`404` per chat inesistenti o di cui non fai parte.

## Ricerca

`GET /rest/v1/search?q=alex` restituisce un array per ogni tipo di entità
cercato. Il parametro facoltativo `type` limita la ricerca a un tipo di entità.
Senza filtro la risposta include sia `profiles` sia `hashtags`. Ogni sezione
senza corrispondenze contiene un array vuoto. Il limite vale per sezione.

- `type=profile` restituisce solo `profiles` come elenco di `PersonReference`.
  La ricerca per nome, username o handle include persone, bot, feed e community
  già noti all’istanza, anche remoti.
- `type=hashtag` restituisce solo `hashtags` come elenco di `Hashtag`. Ad esempio
  `/rest/v1/search?q=%23foto&type=hashtag` trova i nomi che contengono foto.
  La corrispondenza esatta precede gli altri risultati in ordine alfabetico.

Il termine di ricerca è obbligatorio. Lunghezza minima e limite dei risultati
sono decisi dall’istanza. I valori predefiniti sono due caratteri e dieci
risultati. La ricerca restituisce un insieme limitato di risultati e supporta
la rivalidazione privata via ETag.

## Scritture e relazioni

POST /posts accetta NewPost con `postContent` e `postVisibility` obbligatori.

Per citare un post, impostare `postQuotedPostId` al `postId` dell’originale
su questa istanza, anche per autori remoti. Il campo è facoltativo sia in JSON
sia in multipart. Si possono citare solo post pubblici o non elencati al di
fuori delle community private. ID non validi e originali riservati o non
disponibili restituiscono 422 anche per l’autore. Se l’originale diventa
riservato o non disponibile, la risposta omette `postQuotedPost`.
Per seguire eventuali altre citazioni, richiedere il
dettaglio tramite il `postId` dell’originale.

Inviare `application/json` per post senza allegati. `postAttachments` viene
ignorato nelle richieste JSON.
Per gli allegati usare `multipart/form-data`: la parte `post` contiene il JSON di
NewPost con `Content-Type: application/json` e senza filename; le parti binarie
nominate contengono i file referenziati. L'ordine fisico delle parti non conta.

Esempio della parte JSON:

```json
{
  "postContent": "A walk by the lake.",
  "postVisibility": "public",
  "postAttachments": [
    {"filePart": "attachment1", "mediaAltText": "The lake surrounded by mountains."}
  ]
}
```

Inviare l'immagine in una parte file chiamata `attachment1`. Ogni allegato
referenzia un file distinto nella stessa richiesta; riferimenti mancanti o ripetuti
vengono rifiutati. File non referenziati e campi form aggiuntivi vengono ignorati.
I nomi iniziano con una lettera ASCII e contengono solo lettere ASCII o cifre,
fino a 64 caratteri; `post` è riservato.
L'ordine nell'array determina la presentazione. Immagini, audio e video abilitati
usano la stessa struttura e i limiti esistenti dell'istanza per tipo, dimensioni
e numero. `mediaAltText` è facoltativo e nullable, massimo 1.000 caratteri; stringa
vuota significa nessuna descrizione. `postAttachments` è facoltativo e solo
multipart. `postContent` vuoto è consentito solo in multipart con almeno un
allegato valido; testo composto soltanto da spazi è rifiutato. Il limite testuale
dell'istanza vale per entrambe le modalità.

Per indicare l’applicazione di origine, il client può includere `postGenerator`
nel corpo JSON o nella parte `post` del multipart. Può anche ometterlo del tutto.
Questo frammento mostra i tre campi facoltativi.

```json
{
  "postGenerator": {
    "name": "ImagoBook",
    "platform": "iOS",
    "version": "0.1.0"
  }
}
```

Sia per JSON sia per multipart, il server rimuove gli spazi iniziali e finali prima della validazione.
Il limite è di 64 caratteri per `name` e di 32 ciascuno per `platform` e
`version`. I campi nulli o vuoti vengono ignorati. I dati sono dichiarati dal
client. Le modifiche conservano i valori originali. Le risposte REST includono
solo `name` e `platform` quando disponibili e omettono l’oggetto se mancano
entrambi. La versione è di sola scrittura nelle REST e può essere condivisa
tramite ActivityPub.

È possibile includere `postAttributes.postLocation` in entrambe le modalità con
`locationLatitude` e `locationLongitude` come numeri JSON, rispettivamente negli
intervalli [-90, 90] e [-180, 180]. Per esempio:

```json
{
  "postContent": "A walk in Helsinki.",
  "postVisibility": "public",
  "postAttributes": {
    "postLocation": {"locationLatitude": 60.1708, "locationLongitude": 24.9375}
  }
}
```

Il server seleziona una città vicina e salva il suo nome, regione, paese e
coordinate della città. Il punto GPS inviato non viene salvato come posizione
del post. Omettere `postAttributes`, oppure inviarlo come oggetto vuoto, non
aggiunge una posizione. Quando presente, `postLocation` deve contenere entrambe
le coordinate; i campi sconosciuti vengono ignorati e null non è accettato.
Se non è disponibile una città vicina, il post viene creato senza posizione. Coordinate malformate o
fuori intervallo restano errori 422. La posizione viene mantenuta anche durante
l'elaborazione dei post con video prima della pubblicazione.

Le visibilità in creazione/modifica sono public, unlisted e followers. I campi
sconosciuti vengono ignorati, anche negli oggetti annidati della creazione.
Vengono applicate solo le proprietà documentate come scrivibili. Una PATCH non
vuota con soli campi sconosciuti restituisce il post invariato senza marcarlo
come modificato. Valori non validi o null nei campi riconosciuti danno 422;
JSON malformato dà 400, Content-Type della richiesta non supportato 415. Un upload troppo grande può
essere rifiutato direttamente dal server web, con errore non necessariamente JSON.

La creazione restituisce 201 con Post e relativa Location dopo la pubblicazione
locale. Invii con video restituiscono 202 con PostPublication e URL di monitoraggio
in Location, dopo il salvataggio privato dell'intera richiesta. I post misti
vengono pubblicati insieme dopo l'elaborazione. Nessuno dei codici conferma la
consegna remota completata; 202 non conferma ancora la pubblicazione. Ripetere
POST può duplicare l'invio, anche dopo una risposta persa.

GET /postPublication/{postPublicationId} restituisce solo `postPublicationId`,
`postPublicationStatus` (`pending`, `processing`, `failed`, `published`) e `postId`
nullable. Interrogare Location durante pending/processing; con published leggere
il risultato tramite GET /posts/{postId}. Tentativi interni del backend possono
riportare processing a pending senza nuovi invii del client. Non ci sono
percentuali o scadenze di completamento. I record terminali restano consultabili
fino alla pulizia secondo la retention dell'istanza: default sette giorni
dall'ultimo aggiornamento. Dopo, GET dà 404 senza eliminare il post pubblicato.
Un post finale eliminato viene rappresentato con postId null.

DELETE /postPublication/{postPublicationId} annulla lavori pending/failed e pulisce
i temporanei, restituendo 204. Processing dà 409; pubblicazioni published, assenti
o altrui danno 404. GET e DELETE sono riservate all'autore, richiedono account
Bearer attivo e scope api, senza obbligo di email verificata. Record esistenti
restano consultabili/annullabili se la creazione video viene disabilitata.
Risposte con Cache-Control: no-store. Nessuna delega staff o upload media indipendente.

PATCH accetta un oggetto PatchPost non vuoto con testo e visibilità opzionali;
quando presente, il testo non può essere vuoto. La modifica restituisce 200 con Post solo per
propri post locali semplici. Allegati, posizione, sondaggi, community, citazioni e
direct restano esclusi dalla modifica: 409. Titolo/CW/lingua omessi si conservano.
DELETE /posts/{postId} elimina solo propri post locali: 204; post già eliminato
404. Gli admin non possono modificare post altrui.

| Relazione | PUT | DELETE |
| --- | --- | --- |
| Mi piace | 201 alla creazione, 204 se già presente | 204 anche se già assente |
| Rilancio manuale | 201 all’attivazione, 204 se già attivo | 204 anche se già assente su un post leggibile |
| Follow | 201 con Follow alla creazione, 200 con Follow se esistente | 204 anche se già assente per una Person disponibile o un hashtag valido |

Queste operazioni non richiedono body. Follow contiene solo `followStatus`:
none, pending o accepted. GET restituisce 200 anche per none; per i profili la direzione è
utente autenticato → Person nel percorso. Rifiuto/ritiro tornano a none.
Locali aperti e Feed sono accettati subito; locali protetti e remoti non Feed
possono restare pending fino alla conferma. PUT può ritentare la richiesta
remota pendente, senza duplicare la relazione. Self-follow/target non attivi
rifiutati dal servizio danno 422.

Il follow di un hashtag è locale e immediato. Gli unici stati sono `none` e
`accepted`. Per un nome valido sconosciuto GET restituisce 200 con `none` e
DELETE restituisce 204. Nessuno dei due crea il tag. PUT lo crea se necessario
e restituisce `accepted`, con header Location alla creazione del follow.
I nomi non validi restituiscono 404.

Nuovi rilanci richiedono post public/unlisted fuori da community private.
Contenuti leggibili ma non rilanciabili danno 403. Il rilancio esistente può
essere rimosso dopo perdita di visibilità; a rimozione avvenuta, ulteriori
DELETE su un post invisibile danno 404. Post cancellati e messaggi privati sono
sempre esclusi. La rimozione conserva citazioni e condivisioni implicite.
Remoti sospesi rifiutano nuovi follow/Mi piace/rilanci con 403; le rimozioni
restano possibili se l’identità/risorsa è ancora disponibile. Community group
rispettano i permessi di membership; il proprietario non può uscirne.

### Richieste ricevute

GET /me/follow-requests restituisce le PersonReference dei richiedenti pendenti
verso l’account autenticato. Non mostra richieste altrui o di community.
PATCH sul dettaglio richiede `{"followStatus":"accepted"}` come PatchFollowRequest
e restituisce 204; DELETE rifiuta e restituisce 204. Richieste assenti, già gestite,
ritirate, altrui o non disponibili danno 404. DELETE non rimuove follower già
accettati. Le richieste rimangono gestibili anche se il profilo è stato aperto
nel frattempo. Solo lo stato in attesa determina la presenza nella raccolta.

## Autenticazione e accessi collegati

OAuth 2 Authorization Code con PKCE S256, scope unico `api` e consenso tramite
login Web esistente. Non è OpenID Connect: niente ID token/userinfo, grant
password, credenziali utente affidate al client o polling. Endpoint di protocollo
alla root, senza il prefisso /rest/v1:

- `GET /.well-known/oauth-authorization-server`: metadata OAuth.
- `POST /oauth/register`: registrazione pubblica RFC 7591, senza client secret.
- `GET/POST/DELETE /oauth/authorize`: avvio, consenso/rifiuto con sessione e CSRF.
- `POST /oauth/token`: scambio codice e rinnovo con refresh token.

Registrare il client una volta per istanza e conservarne client_id; le chiamate
di registrazione non sono deduplicate per nome. Una registrazione non è una
sessione utente. Sono supportati callback HTTPS, HTTP loopback per test/app
native e schemi privati con nome di dominio invertito; nessun frammento o
credenziale nell’URI. Il redirect deve corrispondere a quello registrato.
Token request form-urlencoded con i nomi standard grant_type, client_id,
code, redirect_uri, code_verifier. Le librerie client gestiscono PKCE e state:
vedi [integrazione](clients.it.md).

Access token JWT con verifica e revoca server-side. Durata implicita 365 giorni
per accesso e refresh; `OPENBOOK_OAUTH_TOKEN_DURATION` controlla i nuovi token
in giorni, non modifica quelli emessi. Rinnovo senza nuovo login.
Disponibilità dell’account verificata in autorizzazione, emissione, rinnovo
e chiamate REST.

Nelle impostazioni, Applicazioni collegate elenca i singoli accessi e permette
di chiuderli con i relativi refresh token. Altri accessi e sessione Web restano
aperti. I token non sono mostrati. Se il client ha già ruotato un accesso,
l’elenco segnala il cambiamento: ricaricare e chiudere quello corrente.
Il logout Web non revoca automaticamente gli accessi OAuth. Password, email,
eliminazione account, staff e amministrazione rimangono nella UI nativa.

## HTTP, cache e sicurezza

Le letture usano `Cache-Control: private, no-cache`, ETag e `Vary: Authorization, Accept-Language`.
Inviare If-None-Match per ottenere 304 solo dopo autenticazione e controlli
attuali di accessibilità. Separare la cache del client per utente e URL;
invalidare/rivalidare i dati interessati dopo le scritture.
Le scritture e gli errori usano no-store. Last-Modified/If-Modified-Since non
sono ancora implementati: usare ETag. Gli stati HTTP sono autorevoli;
gli errori REST sono Problem Details, con errors per la validazione.
Gli errori OAuth mantengono il formato del protocollo. 401 per credenziali
mancanti/non valide; 403 per account non attivo o permessi insufficienti.
404 tutela le risorse non accessibili, come descritto per ogni operazione.

CORS espone ETag, Link, Location, Retry-After e WWW-Authenticate ai client
Bearer senza cookie Web. Limiti per indirizzo: 60 chiamate REST, 30 scambi token
e 10 registrazioni al minuto. Servizi di federazione e protezioni degli URL
restano quelli di OpenBook; successo locale non garantisce consegna remota.
I client devono trattare contenuti, nomi e URL come dati non fidati.

## Preparazione e produzione

Installare le dipendenze Composer e applicare le migrazioni OAuth con
`php artisan migrate --force`. Le chiavi di firma vengono generate automaticamente
al primo utilizzo OAuth e salvate nel database cifrate con APP_KEY. Non servono
comandi manuali né file OAuth da conservare. Includere nei backup il database e
APP_KEY e mantenerli nei deploy: cambiare o perdere la coppia invalida i token
esistenti; perdere APP_KEY impedisce di decifrarla. Chiavi esistenti non leggibili
producono un errore, senza essere sostituite automaticamente.
Per la produzione usare APP_ENV=production, APP_DEBUG=false, APP_URL HTTPS e
cookie di sessione sicuri (SESSION_SECURE_COOKIE=true). Aggiornare cache di
configurazione e route dopo il deploy; una vecchia cache può conservare
l’assenza delle route REST. Nessun Redis, worker permanente o servizio esterno
nuovo è richiesto.

```sh
php artisan passport:client --public --name="Example application" --redirect_uri="https://client.example/callback" --no-interaction
```

Paw: OAuth 2, Authorization Code, client_id registrato, secret vuoto,
scope api e PKCE S256. Il callback deve coincidere con quello registrato.
Se il client non supporta PKCE, non completa il flusso automaticamente.

## Estensioni previste

Le estensioni previste comprendono le risorse Community ed Event e la ricerca
di altre entità. Modifica degli allegati e delle citazioni, sondaggi,
messaggistica e ulteriori impostazioni richiedono contratti dedicati.

## Verifica email

Gli account non verificati possono autorizzare applicazioni, ottenere e rinnovare
token, leggere risorse, seguire utenti, mettere mi piace e ricondividere post.
Creare un post richiede la verifica email: altrimenti `POST /rest/v1/posts`
restituisce HTTP 403, `application/problem+json` e
`code: "emailVerificationRequired"`. Dopo la conferma tramite il sito, lo stesso
Bearer permette di creare post senza una nuova autorizzazione. I permessi di
modifica e cancellazione dei post esistenti restano invariati.

## Commenti ai post

| Metodo | Percorso | Funzione |
| --- | --- | --- |
| GET | `/rest/v1/posts/{postId}/comments` | Elenco dei commenti pubblicati e delle risposte annidate |
| POST | `/rest/v1/posts/{postId}/comments` | Creazione di un commento testuale o risposta |
| GET | `/rest/v1/posts/{postId}/comments/{commentId}` | Dettaglio del commento |
| PATCH | `/rest/v1/posts/{postId}/comments/{commentId}` | Modifica del testo del proprio commento |
| DELETE | `/rest/v1/posts/{postId}/comments/{commentId}` | Cancellazione del proprio commento |

Comment include autore PersonReference, ID del post radice e ID nullable del
commento padre, testo, date di pubblicazione/modifica, allegati Media esistenti,
contatori noti e stato del proprio Mi piace. Il commento eredita l'audience del
post, che deve essere pubblicato e visibile. Le conversazioni private sono
escluse. Ogni commentId è verificato nel post indicato nel percorso.

NewComment richiede solo `commentContent`. Il campo facoltativo
`commentParentId` identifica un padre pubblicato nello stesso post; omesso o
null crea un commento di primo livello. La creazione richiede email verificata
e restituisce 409 sui post direct. PatchComment accetta solo il campo
obbligatorio `commentContent`, conservando allegati e collegamenti alle risposte.
Il testo deve contenere caratteri diversi dagli spazi e rispettare il limite
configurato dei commenti. Le proprietà sconosciute sono rifiutate. Queste
operazioni non espongono upload o gestione dei Mi piace dei commenti.

PATCH e DELETE richiedono un proprio commento locale pubblicato, anche per gli
admin. Non richiedono verifica email. POST restituisce 201 con Comment e
Location, PATCH 200 con Comment, DELETE 204. Ripetere la cancellazione dà 404.
Le modifiche generano i normali Create/Update/Delete ActivityPub; il successo
conferma l'azione locale, non la consegna remota completata.

La lista è piatta e include ogni livello di risposta, conservando i rapporti
tramite `commentParentId`. I cancellati sono omessi, ma le loro risposte
pubblicate restano disponibili: l'ID di un padre cancellato può quindi restare
in una risposta. Valori predefiniti: `sort=commentPublishedAt`, `direction=asc`,
`limit=20` (massimo 100). asc e desc ordinano per pubblicazione con spareggio
per commentId. `after` identifica l'ultimo commento; ancore estranee o non più
disponibili danno 422. Seguire Link next; page, cursor e afterAt non sono
supportati. Le letture remote riusano il refresh delle risposte esistente,
conservano i dati disponibili in cache in caso di errore remoto e ricontrollano
la visibilità prima dei dati o del 304. Le discussioni remote possono essere
incomplete. Le letture supportano ETag privato; scritture ed errori usano no-store.
