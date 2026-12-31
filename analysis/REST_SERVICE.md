# API REST per applicazioni indipendenti — sprint 1

Stato consolidato: 1 novembre 2026 · ramo `rest_service`. Questo documento
descrive le decisioni e l’implementazione dello sprint nel loro insieme, non
il diario delle prove. Il contratto pubblico è in [OpenAPI](../docs/api/openapi.json)
e nelle guide [italiana](../docs/api/README.it.md) / [inglese](../docs/api/README.md).

## 1. Obiettivo, disponibilità e confini

API di integrazione per client indipendenti, anche sviluppati da terzi:
app native, frontend specializzati e cataloghi. Non sostituisce la UI nativa,
non replica l’API Mastodon e non esporta gli oggetti ActivityPub come payload REST.
Semplicità: risorse esplicite, metodi standard, path prevedibili e rappresentazioni
comuni a locali/remoti; nomenclatura ActivityPub conservata quando appropriata.

Lo sprint è sperimentale per copertura e contratto, ma disponibile anche in
produzione. Bootstrap registra REST/OAuth in ogni ambiente; middleware e
impostazioni non applicano filtri su APP_ENV. Restano i controlli di installazione,
autenticazione e autorizzazione. Le chiavi OAuth sono generate automaticamente
al primo utilizzo e salvate cifrate in system_settings; migrazioni e config/route
cache seguono il normale deploy. Le app possono inviare segnalazioni e gestire
i blocchi personali. L’eliminazione via REST riguarda solo il proprio account
e richiede una conferma via email. Gestione delle segnalazioni, amministrazione,
credenziali e revoca degli accessi restano sul sito. Il ruolo di amministratore
non concede privilegi REST sugli altri account.

Ogni risorsa di contenuto richiede Bearer, scope api, User e Actor attivi.
Nessun accesso anonimo né autenticazione tramite il solo cookie Web. I controlli
valgono anche prima del 304. OAuth è naturalmente avviabile senza Bearer.

## 2. Convenzioni e inventario corrente

Prefisso `/rest/v1`, nomi in inglese, campi prefissati per tipo; enum
case-sensitive lowerCamelCase. I campi standard OAuth restano invariati.
Oggetto/array diretto senza wrapper data, riferimenti PersonReference per le
raccolte. Obbligatorietà e nullabilità sono distinte; nei campi annidati
l’obbligatorietà vale quando è presente il padre. Date ISO 8601, UUID locali
come identificatori e URI canonici dove specificati. Nessuna serializzazione
indiscriminata dei modelli, chiavi o campi privati.

| Entità | Endpoint | Funzione |
| --- | --- | --- |
| Instance | `GET /rest/v1/instance` | Metadati statici dell’istanza |
| Search | `GET /rest/v1/search` | Ricerca tra le entità supportate |
| Hashtag | `GET /rest/v1/hashtags/{tag}` | Dettaglio di un hashtag noto |
| Hashtag | `GET /rest/v1/me/hashtags` | Elenco dei propri hashtag seguiti |
| Hashtag | `GET /rest/v1/hashtags/trending` | Hashtag in tendenza |
| Hashtag | `GET /rest/v1/hashtags/{tag}/posts` | Post associati a un hashtag |
| Follow | `GET /rest/v1/hashtags/{tag}/follow` | Stato del proprio follow di un hashtag |
| Follow | `PUT /rest/v1/hashtags/{tag}/follow` | Segui un hashtag |
| Follow | `DELETE /rest/v1/hashtags/{tag}/follow` | Smetti di seguire un hashtag |
| Me | `POST /rest/v1/me/delete/code`, `POST /rest/v1/me/delete` | [Conferma ed eliminazione del proprio account](ACCOUNT_DELETION.md) |
| Block | `GET /rest/v1/me/blocks` | Elenco dei propri blocchi |
| Block | `GET`, `PUT`, `DELETE /rest/v1/persons/{personId}/block` | [Stato reciproco e gestione del proprio blocco](ACTOR_BLOCKS.md) |
| NewReport | `POST /rest/v1/posts/{postId}/reports`, `POST /rest/v1/posts/{postId}/comments/{commentId}/reports` | Segnalazione ai moderatori locali con gli stessi controlli di visibilità del sito. Anche i duplicati restituiscono 204. |
| Me | `GET /rest/v1/me` | Identità autenticata |
| Me | `GET /rest/v1/me/posts` | Propri post, senza rilanci altrui |
| Conversation | `GET /rest/v1/me/conversations` | Elenca le tue conversazioni private |
| Conversation | `GET /rest/v1/conversations/{conversationId}` | Partecipanti, ultimo messaggio e posizione di lettura personale |
| Conversation | `PATCH /rest/v1/conversations/{conversationId}` | Conferma fino a quale messaggio hai letto |
| Message | `POST /rest/v1/persons/{personId}/messages` | Avvia o prosegui una conversazione privata |
| Message | `GET /rest/v1/conversations/{conversationId}/messages` | Consulta lo storico dei messaggi |
| Message | `POST /rest/v1/conversations/{conversationId}/messages` | Invia un messaggio in una conversazione esistente |
| Notification | `GET /rest/v1/me/notifications` | Notifiche ricevute, ordinate dalla più recente |
| Notification | `GET /rest/v1/me/notifications/unread-count` | Conteggio per il badge |
| Notification | `PATCH /rest/v1/me/notifications`, `PATCH /rest/v1/me/notifications/{notificationId}` | Segna tutte o una sola come lette |
| Person | `GET /rest/v1/persons/{personId}` | Dettaglio del profilo |
| Person | `GET /rest/v1/persons/{personId}/followers` | Follower del profilo |
| Person | `GET /rest/v1/persons/{personId}/following` | Persone seguite |
| Person | `GET /rest/v1/persons/{personId}/posts` | Post e rilanci del profilo |
| Collection | `GET /rest/v1/persons/{personId}/collections`, `GET /rest/v1/me/collections` | Collezioni del profilo e selettore personale |
| Collection | `GET /rest/v1/collections/{collectionId}`, `GET …/posts`, `GET …/persons` | Dettaglio e contenuti |
| Collection | `POST /rest/v1/collections`, `PATCH /rest/v1/collections/{collectionId}` | Creazione e modifica di visibilità e descrizione |
| Collection | `PUT` / `DELETE …/posts/{postId}` e `…/persons/{personId}` | Salvataggio e rimozione delle voci |
| Follow | `GET /rest/v1/me/follow-requests` | Richiedenti in attesa |
| Follow | `PATCH /rest/v1/me/follow-requests/{personId}` | Accettazione della richiesta |
| Follow | `DELETE /rest/v1/me/follow-requests/{personId}` | Rifiuto della richiesta |
| Follow | `GET /rest/v1/persons/{personId}/follow` | Stato del proprio follow |
| Follow | `PUT /rest/v1/persons/{personId}/follow` | Follow o richiesta |
| Follow | `DELETE /rest/v1/persons/{personId}/follow` | Rimozione o ritiro del follow |
| Post | `GET /rest/v1/posts` | Mondo o timeline personale |
| Post | `POST /rest/v1/posts` | Creazione testuale |
| Post | `GET /rest/v1/posts/{postId}` | Dettaglio del post |
| Post | `PATCH /rest/v1/posts/{postId}` | Modifica dei propri post semplici |
| Post | `DELETE /rest/v1/posts/{postId}` | Eliminazione dei propri post locali |
| Post | `PUT /rest/v1/posts/{postId}/announce` | Rilancio manuale |
| Post | `DELETE /rest/v1/posts/{postId}/announce` | Rimozione del proprio rilancio |
| Post | `PUT /rest/v1/posts/{postId}/like` | Aggiunta del proprio Mi piace |
| Post | `DELETE /rest/v1/posts/{postId}/like` | Rimozione del proprio Mi piace |

## 3. Entità rappresentate

### Instance

Metadati da InstanceSettings e limiti effettivi di upload, senza conteggi o statistiche. URL e dominio configurati, non derivati dall’header Host. Icona omessa se assente.

| Nome campo | Tipo campo | Obbligatorio | Nullable | Descrizione |
| --- | --- | --- | --- | --- |
| `instanceName` | string | Sì | No | Nome configurato dell’istanza; riusa InstanceSettings::siteName. |
| `instanceSoftware` | string | Sì | No | Nome del software del server, indipendente dal nome dell’istanza. |
| `instanceVersion` | string | Sì | No | Versione tecnica, con eventuale suffisso di prerelease e senza nome in codice. |
| `instanceDomain` | string | Sì | No | Dominio configurato, come usato dagli indirizzi federati. |
| `instanceUrl` | string; uri | Sì | No | URL base configurato dell’istanza, senza slash finale. |
| `instanceDescription` | string | Sì | No | Descrizione configurata, senza rendering aggiuntivo; stringa vuota se assente. |
| `instanceIcon` | string; uri | No | No | Icona personalizzata PNG 512; omessa se non configurata. |
| `instanceContactEmail` | string | No | No | Solo l’indirizzo pubblico configurato per l’istanza. |
| `instanceContactPerson` | PersonReference | No | No | Referente configurato, se ancora amministratore con account e attore attivi. |
| `instancePrivacyPolicyUrl` | string; uri | No | No | URL assoluto dell’informativa, se presente. |
| `instanceRulesUrl` | string; uri | No | No | URL assoluto del regolamento, se presente. |
| `instanceCapabilities` | object | Sì | No | Flag booleani per video, audio, avif, hdr, geotagging ed exif. Descrivono le funzionalità dell’istanza per i nuovi post. La preferenza personale di condivisione EXIF rimane separata. |
| `instanceUploadLimits` | object | Sì | No | Limiti pubblici per controllare l'upload prima dell'invio; dimensioni in byte. |
| `instanceUploadLimits.maxAttachmentsPerPost` | integer | Sì | No | Minimo tra limite OpenBook e PHP `max_file_uploads`; zero se gli upload sono disabilitati. |
| `instanceUploadLimits.maxAttachmentBytes` | integer | Sì | No | Minimo tra limite immagini/audio OpenBook e PHP `upload_max_filesize`, quando quest'ultimo è positivo. |
| `instanceUploadLimits.maxVideoAttachmentBytes` | integer | Sì | Sì | Analogo limite per video; null quando i video sono disabilitati. |
| `instanceUploadLimits.maxVideoDurationSeconds` | integer | Sì | Sì | Durata massima in secondi, null se il caricamento video non è disponibile. |
| `instanceUploadLimits.acceptedImageMimeTypes`, `acceptedAudioMimeTypes`, `acceptedVideoMimeTypes` | array | Sì | No | Formati in ingresso per tipo di allegato, lista vuota se non disponibile. |
| `instanceUploadLimits.maxRequestBytes` | integer | Sì | Sì | PHP `post_max_size` per l'intera richiesta multipart, JSON e struttura inclusi; null se non positivo, quindi senza soglia finita. |

I valori PHP sono letti durante la richiesta web, non dalla configurazione CLI.
Gli override amministrativi OpenBook sono inclusi nel calcolo. Con `file_uploads`
disabilitato, numero e dimensioni per file valgono zero (video resta null se già
disabilitato). PHP `upload_max_filesize` non positivo non limita il singolo file;
OpenBook mantiene comunque il proprio limite. Il limite complessivo resta separato:
il client deve rispettarlo anche quando ciascun file è sotto il proprio limite.
Non dedurre un budget esatto per la somma degli allegati né eventuali soglie di
proxy/server web che l'applicazione non può conoscere. L'ETag comprende i limiti.


### Person

Identità Person/Application/Feed/Group disponibili, con profili locali e remoti normalizzati nella stessa struttura. I Group sono identità di community: Community sarà una risorsa distinta. La disponibilità usa PersonQuery; attori tecnici, cancellati o profili locali redatti sono esclusi. Conteggi, date e ruoli seguono la UI e non attribuiscono privilegi. personSummary usa il testo disponibile nel Core (locale sorgente, remoto normalizzato), senza promettere l’HTML originale.

| Nome campo | Tipo campo | Obbligatorio | Nullable | Descrizione |
| --- | --- | --- | --- | --- |
| `personId` | string; uuid | Sì | No | Identificativo della Person nell'istanza. |
| `personUri` | string; uri | Sì | No | Identificatore ActivityPub canonico. |
| `personType` | string; enum person, application, feed, group | Sì | No | Natura dell’identità: persona, applicazione, feed o gruppo. Valori case-sensitive. group identifica l’attore della community; Community rimane una risorsa distinta. |
| `personUsername` | string | Sì | No | Username senza dominio. |
| `personDomain` | string | Sì | No | Dominio dell'account. |
| `personStatus` | string; enum active, inactive, deleted | Sì | No | Stato condiviso con PersonReference. inactive include account bloccati, disabilitati o sospesi. deleted distingue le identità cancellate nei riferimenti conservati. Il dettaglio di un account cancellato restituisce 404. |
| `personPublishedAt` | string; date-time | Sì | Sì | Data di iscrizione mostrata nella UI: iscrizione a OpenBook per i locali, data dichiarata dall'origine per i remoti. Null se non disponibile. |
| `personProfile` | object | Sì | No | Gruppo dei dati di presentazione, con le fonti locali o remote appropriate. |
| `personProfile.personName` | string | Sì | No | Nome visualizzato, con fallback allo username come nella UI. |
| `personProfile.personSummary` | string | No | Sì | Testo sorgente della biografia o descrizione, senza rendering HTML; il client ne cura la visualizzazione. È il testo disponibile nel Core, non necessariamente il documento originale remoto. Può contenere Markdown o essere una stringa vuota. |
| `personProfile.personAvatar` | string; uri | No | Sì | URL dell'avatar, quando disponibile; proprietà opzionale, con null ammesso. |
| `personProfile.personCoverImage` | string; uri | No | Sì | URL della copertina, quando disponibile; proprietà opzionale, con null ammesso. |
| `personProfile.personFields` | array di object | No | No | Campi aggiuntivi, in ordine; proprietà opzionale, con `[]` ammesso se presente e vuota. I valori possono essere testo oppure URL. |
| `personProfile.personFields[].label` | string | Sì | No | Etichetta del campo aggiuntivo, per esempio Lavoro o Website. La coppia usa i nomi label/value già presenti negli esempi. |
| `personProfile.personFields[].value` | string | Sì | No | Valore del campo, per esempio Operaio o un URL; non vincolato al formato URI. |
| `personAttributes` | object | Sì | No | Gruppo degli attributi pubblici e dello stato di migrazione e sospensione. |
| `personAttributes.personDiscoverable` | boolean | Sì | No | Preferenza di reperibilità nei suggerimenti, secondo i valori effettivi del Core. |
| `personAttributes.personIndexable` | boolean | Sì | No | Preferenza di indicizzazione. |
| `personAttributes.personFollowApproval` | boolean | Sì | No | Indica se il follow richiede approvazione; true significa richiesta da approvare. |
| `personAttributes.personCustomEmojis` | object | No | No | shortcode come `:nome:` associato all'URL dell'immagine; `{}` se non ci sono emoji. |
| `personAttributes.personAlsoKnownAs` | array di string | No | No | Alias dichiarati; `[]` se assenti. |
| `personAttributes.personMovedTo` | object | No | Sì | Destinazione di migrazione come riferimento minimo personId/personUri, senza incorporare ricorsivamente la persona completa. Il campo viene omesso se non è presente una destinazione; lo schema ammette null. |
| `personAttributes.personMovedTo.personId` | string; uuid | Sì | No | Identificatore della persona di destinazione nota all'istanza, quando il riferimento è presente. |
| `personAttributes.personMovedTo.personUri` | string; uri | Sì | No | Identificatore ActivityPub canonico della destinazione. |
| `personAttributes.personMemorial` | boolean | Sì | No | Indicazione di account commemorativo. |
| `personAttributes.personSuspended` | boolean | Sì | No | Sospensione effettiva, locale oppure dichiarata dall'origine, senza distinguerle per il client. |
| `personFollowersCount` | integer | No | Sì | Conteggio follower mostrato dalla UI, con le stesse regole. Null se non disponibile, mai zero per rappresentare un dato mancante. |
| `personFollowingCount` | integer | No | Sì | Conteggio seguiti mostrato dalla UI, con le stesse regole. Null se non disponibile. |
| `personRoles` | array di string; enum admin, moderator | No | No | Ruoli descrittivi dell'account, distinti dal tipo. Può contenere entrambi; [] per nessuno dei due, omesso se non disponibile. Non attribuisce funzioni staff alle API. |

### PersonReference

Forma compatta per autori, partecipanti, follower, seguiti e richiedenti.
Per gli account cancellati si mantengono ID e nome di cortesia localizzato,
con username e dominio vuoti e senza avatar.

| Nome campo | Tipo campo | Obbligatorio | Nullable | Descrizione |
| --- | --- | --- | --- | --- |
| `personId` | string; uuid | Sì | No | Identificativo della Person nell'istanza. |
| `personStatus` | string; enum active, inactive, deleted | Sì | No | Stato della persona, come in Person. |
| `personUsername` | string | Sì | No | Username senza dominio. |
| `personDomain` | string | Sì | No | Dominio dell'account. |
| `personName` | string | Sì | No | Nome visualizzato; in assenza, username. |
| `personAvatar` | string; uri | No | No | URL dell'avatar; omesso se assente. |

### Me

Contesto del Bearer, inizialmente con il solo myPerson. Nessun myId duplicato e nessuna preferenza/sessione incorporata.

| Nome campo | Tipo campo | Obbligatorio | Nullable | Descrizione |
| --- | --- | --- | --- | --- |
| `myPerson` | Person | Sì | No | Account autenticato, con la stessa rappresentazione Person già definita. I campi interni mantengono il prefisso person. |

### Follow

Relazione diretta dall’utente autenticato verso la Person nel percorso. none include richiesta mai inviata, rifiutata, ritirata o relazione rimossa. Non espone lo stato inverso né cronologia delle decisioni.

| Nome campo | Tipo campo | Obbligatorio | Nullable | Descrizione |
| --- | --- | --- | --- | --- |
| `followStatus` | string; enum none, pending, accepted | Sì | No | Stato del follow dell'utente autenticato verso la Person o l’hashtag richiesto. Per gli hashtag sono ammessi solo none e accepted. none: non seguita e nessuna richiesta pendente; pending: richiesta in attesa; accepted: la segue. |

### Post

Rappresentazione di lettura comune a feed, dettaglio e ownership. postAnnounce è il contesto selezionato dal feed, non la relazione personale; postDirectAnnounced identifica il rilancio manuale. Messaggi di conversazioni private sempre esclusi. Contenuto testuale senza nuovo rendering HTML. Campi opzionali vuoti omessi secondo lo schema e la risorsa.

| Nome campo | Tipo campo | Obbligatorio | Nullable | Descrizione |
| --- | --- | --- | --- | --- |
| `postId` | string; uuid | Sì | No | Identificativo nell'istanza; id è non null nel DB. |
| `postUri` | string; uri | Sì | No | Identificativo canonico. Anche se uri è nullable nel DB, per i locali il Core lo calcola. |
| `postQuotedPost` | Post | No | No | Originale ancora citabile, senza ulteriori citazioni o contesto del feed. Omesso se non disponibile. |
| `postAuthor` | PersonReference | Sì | No | Autore, con personType person/application/feed/group nel dettaglio Person. actor_id è non null. Il riferimento compatto conserva i campi già definiti. |
| `postName` | string; max 255 | No | No | Titolo. Campo omesso se non valorizzato; non si restituisce null. |
| `postContent` | string | Sì | No | Testo non vuoto, con gli stessi vincoli di NewPost. |
| `postCW` | boolean | Sì | No | Vero per avvisi espliciti, regole locali o flag ActivityPub sensitive anche senza summary. Se manca postCWText, il client mostra un avviso generico localizzato. |
| `postCWText` | string | No | Sì | Eventuale testo del Content Warning. content_warning è nullable; eventuali avvisi applicati dal Core vanno rispettati. La risorsa omette il campo se il testo non è valorizzato. |
| `postLanguage` | string; max 255 | No | Sì | Lingua fornita dal Core; nessuna normalizzazione aggiuntiva nello sprint. |
| `postVisibility` | string; enum public, unlisted, followers, direct | Sì | No | Nuova visibilità; se omessa resta quella corrente. |
| `postPublishedAt` | string; date-time | Sì | No | Data di pubblicazione; published_at è non null. |
| `postEditedAt` | string; date-time | No | Sì | edited_at è nullable; assente o null se non modificato. |
| `postSourceUri` | string; max 768 | No | No | Fonte originale, soprattutto per RSS/Atom. Campo omesso se non valorizzato; non si restituisce null.  |
| `postCustomEmojis` | object | No | No | Mappa delle emoji. Campo omesso se non valorizzato o privo di elementi; non si restituisce null.  |
| `postAttachments` | array di Media | No | No | Relazione ordinata: [] è una raccolta vuota, non null. Struttura Media definita nella relativa sottosezione. |
| `postAttributes` | object | Sì | No | Contenitore degli attributi aggiuntivi; oggetto della rappresentazione, non colonna DB. |
| `postAttributes.postLocation` |  | Sì | No | Relazione opzionale. Null se manca la località associata. |
| `postCounters` | object | Sì | No | Raggruppamento dei contatori esistenti. |
| `postCounters.postLikesCount` | integer | Sì | No | likes_count: intero unsigned non null, default 0. |
| `postCounters.postCommentsCount` | integer | Sì | No | comments_count: intero unsigned non null, default 0. |
| `postCounters.postAnnouncesCount` | integer | Sì | No | announces_count: intero unsigned non null, default 0. |
| `postMyInteractions` | object | Sì | No | Nome concordato per le interazioni già compiute dall'utente autenticato. |
| `postMyInteractions.postLiked` | boolean | Sì | No | Mi piace dell'utente corrente. Calcolato con il flusso Web esistente; false se non presente. |
| `postMyInteractions.postAnnounced` | boolean | Sì | No | Presenza di una condivisione attribuita all'utente corrente, anche automatica. |
| `postMyInteractions.postDirectAnnounced` | boolean | Sì | No | Condivisione manuale tramite Condividi, distinta da quelle automatiche collegate per esempio alle citazioni. Non indica una condivisione privata. |
| `postMyInteractions.postBookmarked` | boolean | Sì | No | Il post è salvato in almeno una collezione dell’utente autenticato. Riusa lo stato del segnalibro calcolato per il sito. |
| `postTimelineAt` | string; date-time | No | No | Data di ordinamento: rilancio selezionato oppure pubblicazione originale; nei Group sempre pubblicazione. Assente in Mondo e nei dettagli. |
| `postAnnounce` | object | No | No | Contesto del rilancio selezionato dal feed, facoltativo per entrambi gli engine; omesso se il contesto non esiste. Nella timeline è l’ultimo rilancio pertinente. |
| `postAnnounce.announceAuthor` | PersonReference | Sì | No | Autore del rilancio, anche gruppo o autore originale del post. |
| `postAnnounce.announcePublishedAt` | string; date-time | Sì | No | Data del rilancio selezionato. |

### NewPost

Descrive i campi accettati in creazione, senza ereditare gli obbligatori della
risposta. I campi sconosciuti, anche annidati, vengono ignorati. Il mapping
esplicito legge solo i campi riconosciuti, senza passare dati interni del client
al dominio. `postContent` e `postVisibility` sono obbligatori; future estensioni
di creazione dovranno essere opzionali.

| Nome campo | Tipo campo | Obbligatorio | Nullable | Descrizione |
| --- | --- | --- | --- | --- |
| `postContent` | string | Sì | No | Testo non vuoto, con gli stessi vincoli di NewPost. |
| `postVisibility` | string; enum public, unlisted, followers | Sì | No | Visibilità esplicita del nuovo post. |
| `postCW` | boolean | No | No | Attiva l’avviso anche senza motivo. False con motivo non vuoto restituisce 422. |
| `postCWText` | string | No | Sì | Motivo fino a 255 caratteri, anche in multipart. Un motivo non vuoto attiva l’avviso. |
| `postQuotedPostId` | string; uuid | No | No | ID locale del post da citare in JSON o multipart. Solo post pubblici o non elencati fuori dalle community private. Gli altri casi restituiscono 422. |
| `postAttributes` | object | No | No | Legge `postLocation`, facoltativo e non nullable; ignora altri campi. |

`postAttributes.postLocation` legge `locationLatitude` e
`locationLongitude`, entrambi numeri JSON obbligatori quando la posizione è
presente, rispettivamente negli intervalli [-90, 90] e [-180, 180]. Vale sia
per JSON sia per il JSON del multipart. Un oggetto `postAttributes` vuoto non
aggiunge una posizione.

Il request adapter usa `NearestCityFinder` per risolvere la città e passa il suo
`location_id` al normale flusso di pubblicazione. `PostComposer` salva il nome,
la regione, il paese e le coordinate della città, senza conservare il punto GPS
ricevuto. Lo staging dei video conserva lo stesso riferimento alla città.
Se non esiste una città entro la distanza configurata, il post viene pubblicato
senza posizione. Coordinate malformate o fuori intervallo restano errori 422.
La ricerca riusa la query geografica esistente. Su MySQL, EXPLAIN conferma
`geo_cities_coordinate_bucket_index` con accesso `range` per tutti e quattro
i raggi di ricerca (1, 2, 4 e 8 gradi).

### Estensione proposta: allegati e PostPublication

Estensione del 9 novembre 2026, **implementata e revisionata**. Il contratto operativo
e il piano sono in [Allegati REST](REST_POST_ATTACHMENTS.md). Questa sezione resta
il riferimento per le nuove entità; l'inventario precedente descrive le API già
implementate.

`NewPost` mantiene obbligatori solo `postContent` e `postVisibility`. Nella nuova
modalità multipart aggiunge `postAttachments`, array facoltativo e non nullable
di `NewPostAttachment`, in ordine di presentazione. La modalità JSON resta
riservata ai post testuali. Nel multipart `postContent` può essere `""` solo con
almeno un allegato valido; senza allegati resta necessario testo significativo.

#### NewPostAttachment

| Nome campo | Tipo campo | Obbligatorio | Nullable | Descrizione |
| --- | --- | --- | --- | --- |
| `filePart` | string | Sì | No | Nome della parte multipart contenente il file associato. |
| `mediaAltText` | string | No | Sì | Descrizione alternativa; massimo 1.000 caratteri, coerentemente con la validazione web esistente in `StorePostRequest::rules()`. |

Non accetta URL o identificativi di media già caricati. Immagini, audio e video
usano la stessa struttura; i limiti dipendono dalla configurazione esistente.

#### PostPublication

Rappresentazione minima della pubblicazione differita esistente nel core.
Non aggiunge un nuovo stato a `Post` né una seconda coda.

| Nome campo | Tipo campo | Obbligatorio | Nullable | Descrizione |
| --- | --- | --- | --- | --- |
| `postPublicationId` | string; uuid | Sì | No | Identificativo della richiesta di pubblicazione. |
| `postPublicationStatus` | string; enum pending, processing, failed, published | Sì | No | Stato corrente del lavoro nel backend. |
| `postId` | string; uuid | Sì | Sì | Identificativo del post dopo la pubblicazione; null prima o se non più disponibile. |

Il client ricava il dettaglio finale con `GET /rest/v1/posts/{postId}`.
Non esporre date, testo, visibilità, URL ridondanti, tentativi o diagnostica interna.
`failed` comunica il fallimento; ulteriori dettagli pubblici non sono necessari
per questa prima versione.

| Endpoint proposto | Funzione |
| --- | --- |
| `POST /rest/v1/posts` | Accetta anche multipart; restituisce `201` e `Post` oppure `202` e `PostPublication`. |
| `GET /rest/v1/postPublication/{postPublicationId}` | Legge lo stato della propria pubblicazione differita. |
| `DELETE /rest/v1/postPublication/{postPublicationId}` | Annulla la propria pubblicazione in attesa o fallita; `409` durante l'elaborazione. |

Si conserva il prefisso reale `/rest/v1`; il nuovo segmento usa `postPublication`
in lowerCamelCase. Non è prevista una migrazione al prefisso `/api/v1`.

### PatchPost

Stessi nomi degli input NewPost, tutti opzionali ma il payload non può essere vuoto. I campi sconosciuti sono ignorati; una PATCH con soli campi sconosciuti restituisce il post invariato senza passare dal composer. Solo `postCWText` accetta null. Solo propri post locali semplici.

| Nome campo | Tipo campo | Obbligatorio | Nullable | Descrizione |
| --- | --- | --- | --- | --- |
| `postContent` | string | No | No | Testo non vuoto, con gli stessi vincoli di NewPost. |
| `postCW` | boolean | No | No | False disattiva l’avviso e cancella il motivo. Le regole automatiche restano attive. |
| `postCWText` | string | No | Sì | Null o testo vuoto rimuovono solo il motivo. Un motivo non vuoto attiva l’avviso ed è incompatibile con postCW false. |
| `postVisibility` | string; enum public, unlisted, followers | No | No | Nuova visibilità; se omessa resta quella corrente. |

### PatchFollowRequest

Documento di accettazione di una richiesta ricevuta: esclusivamente followStatus=accepted. Il rifiuto usa DELETE. Non introduce una nuova entità di risposta: l’elenco restituisce PersonReference.

| Nome campo | Tipo campo | Obbligatorio | Nullable | Descrizione |
| --- | --- | --- | --- | --- |
| `followStatus` | string; enum accepted | Sì | No | Stato del follow dell'utente autenticato verso la Person richiesta. none: non seguita e nessuna richiesta pendente; pending: richiesta in attesa; accepted: la segue. |

### Location

Oggetto geografico riutilizzabile nei post e in futuro negli eventi. I campi sono presenti con null per valori mancanti. Estensioni di indirizzo e identificativo autonomo restano rinviate.

| Nome campo | Tipo campo | Obbligatorio | Nullable | Descrizione |
| --- | --- | --- | --- | --- |
| `locationName` | string; max 500 | Sì | Sì | Nome del luogo. post_locations lo richiede non null e massimo 200; event_locations ammette null e massimo 500. Il tipo generico proposto copre entrambi. |
| `locationRegion` | string; max 200 | Sì | Sì | Area amministrativa: admin1_name nei post e region negli eventi; entrambe nullable. |
| `locationCountryCode` | string; max 8 | Sì | Sì | Codice del paese. Nei post è char(2), negli eventi string(8);  |
| `locationCountryName` | string; max 200 | Sì | Sì | Nome del paese; nullable in entrambe le tabelle. |
| `locationLatitude` | number | Sì | Sì | Coordinata; decimal(10,7) nullable nel DB, esposta come numero JSON. Nessun vincolo numerico aggiuntivo introdotto nello sprint. |
| `locationLongitude` | number | Sì | Sì | Coordinata; decimal(10,7) nullable nel DB, esposta come numero JSON. Nessun vincolo numerico aggiuntivo introdotto nello sprint. |

### Media

Rappresentazione incorporata degli allegati già leggibili. Non costituisce ancora un contratto di upload o elaborazione asincrona.

| Nome campo | Tipo campo | Obbligatorio | Nullable | Descrizione |
| --- | --- | --- | --- | --- |
| `mediaId` | string; uuid | Sì | No | Identificativo del media. |
| `mediaUrl` | string; uri | Sì | No | URL del contenuto, tramite il metodo esistente. |
| `mediaPreviewUrl` | string; uri | Sì | No | URL di anteprima fornito dal Core; può coincidere con mediaUrl. |
| `mediaMimeType` | string | Sì | No | Tipo MIME. |
| `mediaWidth` | integer | Sì | Sì | Larghezza in pixel, se nota. |
| `mediaHeight` | integer | Sì | Sì | Altezza in pixel, se nota. |
| `mediaAltText` | string | Sì | Sì | Testo alternativo, se disponibile. |

## 4. Letture, selezione e paginazione

| Vista | Riuso | Navigazione e contesto |
| --- | --- | --- |
| Person, Me | PersonQuery, resolver/refresh conteggi esistenti per il dettaglio remoto | Per Me nessun nuovo fetch; Person non importa i post. |
| Follower/seguiti | PersonFollowQuery sopra FollowListQuery | Solo relazioni accettate, inclusa cache di membri remoti noti; filtri di disponibilità e membership privata. after/personId, limit 20/100, asc/desc. |
| World | FeedQuery::world | Engine predefinito, after/postId, limit 20/100, pubblicazione discendente. |
| Timeline | FeedQuery::forActor | after + afterAt, limit 20/100, postTimelineAt. Include rilanci pertinenti. |
| Post del profilo | FeedQuery::forProfile, RemoteOutboxFetcher e FeedImporter | Propri post più rilanci, TTL del Web, pagina del Web senza parametro limit. after + afterAt. Nei Group la data di ordine è la pubblicazione. |
| Me/posts | Actor::posts, scope Post, paginatePublishedQuery | Solo ownership, no rilanci altrui. after/postId, limit 20/100. |
| Post di un hashtag | Hashtag::posts, scope Post, paginatePublishedQuery | Post pubblicati e visibili associati al tag. after/postId, limit 20/100, postPublishedAt. |
| Richieste ricevute | Modello Follow pending verso il Bearer e PersonQuery::available | PersonReference dei richiedenti disponibili; after/personId, limit 20/100, asc/desc. Nessun fetch. |

Link next standard completo, senza cursori server e senza page/cursor opachi.
Per World, Me/posts e i post di un hashtag un’ancora non più disponibile nella raccolta dà 422;
per timeline/profilo la coppia data/ID resta un confine anche se il post sparisce.
I limiti per ID sono deterministici, con spareggio per ID a parità di data;
la navigazione non è uno snapshot. Il filtro ownership è applicato anche alle
ancore di Me/posts. Dati federati potenzialmente parziali, mai una vista globale.

Il dettaglio Post usa RemoteRepliesFetcher con TTL e fallisce verso i dati
disponibili in cache; il profilo usa i resolver esistenti. La disponibilità
viene riletta dopo il refresh prima di esporre dati o 304. I fetch riusano
SafeHttpClient, controlli SSRF e limitazioni del Core. Non si introducono query
o resolver federati paralleli.

## 5. Scritture e confini di autorizzazione

PostComposer crea i post testuali e modifica quelli semplici; validazione
REST limita gli input ai campi supportati. Modifica/rimozione usano ownership
prima di PostPolicy: anche un admin non può agire su post di altri o su copie
remote. Esclusi conversazioni, stato non pubblicato e, per PATCH, media,
posizione, sondaggi, community, citazioni e direct. I campi omessi di titolo,
CW e lingua sono conservati dal mapping al servizio. LocalContentDeleter
gestisce eliminazione e federazione. DELETE di un post già cancellato dà 404.

ReactionManager e AnnounceManager gestiscono interazioni, notifiche, contatori
e Like/Announce/Undo. PUT Mi piace/rilancio restituisce 201 alla prima attivazione
e 204 se già attivo; DELETE 204 anche se assente su una risorsa disponibile.
PUT rilancio richiede public/unlisted fuori da community private: il serializer
del Core produce attività pubbliche e non basta poter leggere l’originale.
DELETE può rimuovere un rilancio preesistente diventato invisibile; dopo la
rimozione un originale ancora invisibile dà 404. Citazioni e condivisioni
implicite rimangono intatte, con postAnnounced eventualmente ancora true.

FollowManager::statusMapFor/follow/unfollow fornisce none/pending/accepted.
Locali aperti/Feed accettati subito, locali protetti e remoti non Feed pending
finché confermati. PUT crea con 201 o aggiorna/riusa con 200 e restituisce Follow;
può ritentare la consegna pending o sanare un locale diventato aperto.
DELETE 204 ritira anche una richiesta. Self-follow e vincoli di dominio sono
422; nuove interazioni verso remoti sospesi sono 403. Le rimozioni non applicano
il blocco delle nuove interazioni. Identità escluse da PersonQuery danno 404
per tutti i metodi, anche con vecchie relazioni. I Group locali usano le policy
join/leave e CommunityMembershipService, evitando bypass della membership.

Richieste ricevute: solo following_id del Bearer, status pending e richiedente
disponibile. PATCH accetta PatchFollowRequest e invoca FollowManager::accept;
DELETE invoca reject. Successo 204, richiesta non pendente/assente/altrui 404.
Non rimuove relazioni accepted, non gestisce richieste di Group e non aggiunge
delega staff. Le decisioni restano possibili se nel frattempo il profilo è aperto.

Le mutazioni REST che richiedono precondizioni acquisiscono lock locali su
Post, Actor o richiesta prima dei servizi. Sono protezioni fra quelle richieste
REST, non una nuova garanzia per scritture Web o federate che non acquisiscono
gli stessi lock. Successo locale non significa consegna remota completata.

## 6. OAuth e gestione accessi

Passport, OAuth 2 Authorization Code/PKCE S256, scope api. Registrazione pubblica
RFC 7591, metadata RFC 8414; niente OIDC, grant password, credenziali utente al
client o polling. Client pubblici senza secret, registrati una volta per istanza;
registrazione non deduplicata per nome. Callback HTTPS, HTTP loopback o schema
privato con dominio invertito, senza frammenti/credenziali e con confronto del
redirect gestito dal protocollo. State/PKCE affidati alle librerie client.

Login e consenso riusano la sessione Web e CSRF. Bearer JWT validato e revocabile
lato server; account/Actor attivi in autorizzazione, emissione, refresh e REST.
Solo grant authorization_code/refresh_token esposti. OPENBOOK_OAUTH_TOKEN_DURATION
in giorni, default implicito 365 se assente/non valido; accesso e refresh con
la stessa durata, token già emessi invariati.

Coppia RSA OAuth generata una volta al primo utilizzo e conservata in
system_settings come singolo valore cifrato con APP_KEY. OAuthSigningKeys usa
il generatore RSA esistente e putIfAbsent; dopo un inserimento concorrente
rilegge la coppia vincente. Valori presenti ma non decifrabili, malformati o
non corrispondenti producono un errore senza rigenerazione. La coppia viene
caricata in memoria soltanto prima della risoluzione dei server Passport: niente
accesso DB al boot generale o durante config:cache. Nessun file OAuth o variabile
PEM richiesto, nessun percorso di importazione delle vecchie chiavi nel prodotto.

ConnectedApplications elenca accessi dell’utente e revoca accesso/refresh senza
chiudere altri accessi o sessione Web. Lookup sempre per proprietario, revoca
e rinnovo con ordine coerente dei lock. Se la rotazione è già avvenuta,
l’accesso precedente non chiude il sostituto: messaggio di elenco cambiato e
ricaricamento, senza affermare una chiusura avvenuta. Nessuna promessa di
lineage persistente delle sessioni, IP/GeoIP, revoca su logout Web o nuova API
di gestione delle app in questo sprint.

## 7. HTTP, errori e sicurezza

Per le REST autenticate, `Accept-Language` seleziona la lingua dei testi
generati dal server per la singola richiesta, incluse le notifiche e la
dicitura degli account cancellati. In assenza di una corrispondenza si usa
la preferenza dell’account, poi la lingua dell’istanza. Le risposte 2xx
indicano la lingua selezionata in `Content-Language`.

Cache privata/no-cache con ETag su lingua, corpo e Link, `Vary: Authorization, Accept-Language`,
If-None-Match/304 dopo autenticazione e autorizzazione. Non elimina il costo
di interrogazione/refresh server. Scritture/errori no-store. Last-Modified e
If-Modified-Since rinviati. Problem Details condivisi per REST e validazione;
OAuth conserva i propri errori. Stati HTTP autorevoli, nessun header custom.
CORS per client Bearer senza cookie, esposizione dei soli header standard
ETag/Link/Location/Retry-After/WWW-Authenticate. Throttle distinti per indirizzo:
60 REST, 30 token, 10 registrazioni al minuto.

Review di sicurezza dell’intero ramo:
- isolamento Bearer da sessione, scopi e account attivi prima dei dati/304;
- IDOR su post, follow, richieste e chiusura accessi; nessuna delega admin;
- selezione whitelist delle risorse, nessun token, email o chiave esposta;
- visibilità followers/direct e membership privata nei feed/dettagli, esclusione
  delle conversazioni e ricontrollo dopo refresh;
- consenso CSRF, redirect e PKCE, revoca/refresh, fallback dati federati;
- escaping dei nomi app nella UI e JSON come dato, senza HTML eseguito;
- assenza di credenziali, token di prova, screenshot o dump DB nei file versionati.

## 8. Integrazioni e impatto sul progetto

Nuovi controller/risorse REST e adapter di protocollo, senza nuove regole nel
dominio o nei serializer federati. Riuso dei servizi e scope elencati sopra.
Le sole integrazioni condivise già introdotte dal ramo sono: trait/contratto
Passport su User; estrazione dei selettori equivalenti di FollowListQuery
per evitare duplicazione Web/REST; registrazione route/provider e guard,
impostazioni e UI per gli accessi. Non vengono cambiate le regole Web del
grafo o dei post. Le nuove tabelle sono quelle OAuth di Passport, con UUID
compatibili con gli account; nessuna migrazione del modello sociale.

Restano shared hosting e i normali flussi di consegna, senza nuovi obblighi di
Redis, worker permanenti o servizi esterni. Le normali migrazioni installano le
tabelle OAuth; la coppia di firma viene inizializzata automaticamente. Backup
del database e APP_KEY devono essere conservati insieme, come per gli altri
segreti cifrati dell’istanza.

## 9. Verifiche e riproducibilità

La suite PHPUnit copre risorse, filtri e ancore, riservatezza, proprietà dei post,
richieste ricevute, interazioni/federazione, OAuth/PKCE, chiusura accessi e UI.
Esecuzione con configurazione di test isolata, per non usare il MySQL locale:

```sh
APP_CONFIG_CACHE=/tmp/openbook-rest-tests-config.php php vendor/bin/phpunit
php vendor/bin/pint --dirty
```

OpenAPI validato con esempi e confronto route/README; schemi errore condivisi
senza cambiamento del contratto. Il test SDK reale descritto in
[clients.md](../docs/api/clients.md) usa SQLite e loopback, PKCE/state, login
con CSRF, scambio, REST 200/304/401 e chiusura/revoca di entrambi i token.
Non è un test grafico o su device iOS/Android e va eseguito separatamente dai
test che rimuovono il marker installato.

Verifiche MySQL eseguite sul ramo con dati temporanei in rollback: lookup e
paginazione dei post, tutti i rami delle query condivise di liste/feed,
interazioni e richieste, token/client e accessi. I piani effettivi usano PK
e indici del grafo; nelle richieste ricevute l’indice following/status limita
la coda prima dell’ordinamento temporaneo per personId. Nessuna pretesa che
gli esiti SQLite provino da soli migrazioni o prestazioni MySQL. Il test finale
e gli eventuali limiti rimasti sono registrati nell’esito seguente.

### Esito della review dello sprint

Review rispetto a upstream/main aggiornato, base comune 2ca1788: nessun problema
critico o bloccante individuato. Consolidate le risposte 422 nei soli controller
REST; estratti tre schemi Problem Details identici nell'OpenAPI senza variazione
del contratto. La lista personale di richieste non rappresenta un elenco di membri di
community; le risposte 404 dovute solo al precedente filtro di ambiente sono
state rimosse dalla specifica di questa lista e del dettaglio Instance. Confronto semantico degli
schemi e delle operazioni precedenti superato. Nessuna nuova logica del Core.

| Verifica | Esito finale |
| --- | --- |
| Suite completa PHPUnit, codice finale | 2254 test, 17135 asserzioni, 130 skipped, nessun errore/fallimento. |
| REST, accessi collegati e notifiche push | 171 test, 2033 asserzioni, inclusi i flussi con ambiente production e i controlli sulle chiavi di firma. |
| Autorizzazioni | Coperti admin senza delega, richieste di community escluse, payload rigorosi, richieste già gestite, credenziali assenti, PKCE obbligatorio e CSRF sulla revoca in produzione. |
| OpenAPI e inventario | Specifica valida, 402 esempi validi, tutte le 22 operazioni REST presenti nelle guide italiana e inglese. |
| SDK OAuth reale | Registrazione, PKCE/state, login/consenso con CSRF, callback, scambio, REST 200/304/401, revoca accesso/refresh, sessione Web conservata e generazione automatica delle chiavi cifrate nel DB: superati anche con APP_ENV=production e SQLite/loopback isolati. |
| MySQL richieste ricevute | 32 fixture in rollback, GET 200 e PATCH/DELETE 204; indice following/status per la coda, unico follower/following e PK per decisioni/identità. Consegne simulate, nessun fetch remoto. |
| Chiavi OAuth | Inizializzazione atomica concorrente, cifratura, riuso e rifiuto di valori invalidi o cifrati con un altro APP_KEY senza rotazione; config:cache production non contiene PEM. Coppia locale preesistente importata una tantum fuori dal prodotto: identica e verificata su due record di accesso esistenti, senza modificarli. |
| Controlli statici | Composer validate, Pint, diff --check, link relativi delle guide e ricerca di segreti nei file modificati: superati. |

Il bootstrap con APP_ENV=production e cache route separata registra tutte le
22 operazioni REST, gli endpoint OAuth e la revoca accessi. I vecchi test di
inaccessibilità sono sostituiti da test dei flussi autenticati; nessun guard
su installazione, Bearer, scope, account o CSRF è stato rimosso. La fixture SDK
verifica che il bootstrap produzione forzi HTTPS, poi adatta soltanto URL e
cookie al trasporto HTTP del proprio server loopback. Non è una prova di TLS
del deploy e non modifica il comportamento HTTPS dell'applicazione.

Le 130 esclusioni restano visibili nel risultato PHPUnit: non si dichiara che
ogni test condizionale sia stato eseguito. Nessuna istanza MariaDB dedicata o
prova su dispositivo iOS/Android in questa sessione. Le verifiche SDK via HTTP
non sono un test grafico del browser. Questi limiti non introducono restrizioni
di ambiente per il supporto autenticato.

## 10. Roadmap successiva e questioni aperte

| Area | Percorsi/decisioni successive |
| --- | --- |
| Comment | Commenti ai post: estensione su `comments`, con raccolta e dettaglio sotto `/posts/{postId}/comments`, Comment/NewComment/PatchComment e ownership. Analisi e verifiche in [COMMENTS](COMMENTS.md). `/events/{eventId}/comments` rimane futuro. |
| Community | Catalogo/dettaglio, posts/followers, follow e /me/communities (ownership, non moderazione). |
| Event | Catalogo/dettaglio, /me/events; follow «mi interessa» separato da participation «parteciperò», followers e participants. Definire Event e Location estesa. |
| Hashtag | Raccolta dei post sotto `/hashtags/{tag}/posts`. Follow locale disponibile. Dettaglio, seguiti, ricerca e tendenze. Catalogo escluso per dimensioni. |
| Media e post complessi | Allegati multipart e monitoraggio/annullamento tramite PostPublication proposti in [Allegati REST](REST_POST_ATTACHMENTS.md); niente upload indipendente /media. La modifica di allegati e citazioni e il supporto ai sondaggi restano successivi. |
| Ricerca | `GET /search` supporta la ricerca di profili, hashtag e post. Restano da aggiungere le altre entità ricercabili. |
| Impostazioni | Contratti ancora da discutere. |

Le liste generali future useranno relationship con valori multipli in OR e
filtri diversi in AND; sort e direction separati. /me raccoglie ownership e
contesto esclusivo del Bearer, non tutto ciò che segue. Cataloghi includeranno
anche risorse proprie. Community/Event non diventano sottotipi di Post, e non
si introducono alias /me/following o /me/followers. La gestione delle richieste
di partecipazione dell’organizzatore dovrà essere delimitata rispetto allo staff.

Restano da definire la politica di versionamento e compatibilità, oltre alle
verifiche operative delle prossime estensioni.

## 11. Ricerca REST per Mobile

La ricerca ha un endpoint trasversale, `GET /rest/v1/search`, con `q`
obbligatorio. Il parametro facoltativo `type` seleziona un tipo di entità.
Quando è omesso, la ricerca copre tutti i tipi di entità supportati. La risposta
contiene un array per ogni tipo di entità cercato, ordinato secondo le regole
del Web e vuoto quando non ci sono corrispondenze.

Il primo tipo supportato è `profile`. Il campo `profiles` contiene i risultati
come `PersonReference`, già usato per aprire il profilo a partire dal suo UUID.

La prima integrazione riusa `PeopleSearchQuery`, condivisa dalla ricerca per
parole chiave e dai suggerimenti Web. Include persone, bot remoti, feed e
community secondo gli stessi controlli di visibilità, pertinenza e stato.
Sono ricercabili sia i profili locali sia quelli remoti già noti all'istanza,
anche tramite handle. La soglia minima è condivisa con il web. La ricerca REST
usa il limite predefinito delle collezioni (20 per categoria), indipendente da
`OPENBOOK_SEARCH_PER_SECTION`. Ogni array ha un flag in `hasMore`, calcolato
leggendo una riga in più. Con `type` valgono i limiti delle collezioni (20/100)
e `Link` indica la pagina successiva. Il cursore `after` identifica un profilo
o un post per UUID e un hashtag per nome canonico. La query verifica che il
riferimento sia ancora visibile e corrisponda alla ricerca. Per profili e
hashtag la paginazione usa priorità e chiave univoca (username e dominio
per i profili, nome per gli hashtag).

Per i post, `LocalSearchQuery::postsQuery` condivide con il web i criteri di
ricerca e i controlli di accesso. Esclude anche gli autori sospesi dal server
di origine. Per il testo alternativo usa `EXISTS` sulla relazione media, così
più allegati corrispondenti non duplicano il post. `CollectionPagination`
riprende dalla data di pubblicazione e dall’UUID in ordine decrescente.
La risposta usa la stessa risorsa `Post` delle altre collezioni REST,
incluse le citazioni visibili.

La ricerca è locale durante la digitazione. Su conferma esplicita, `resolve=true`
con un indirizzo completo usa lo stesso `ActorHandleResolver` del web.
La ricerca controlla prima gli indirizzi già noti e i feed pubblicati sul
dominio locale. Solo gli indirizzi remoti sconosciuti richiedono WebFinger.
Solo per il profilo risolto si omette il filtro di reperibilità. Restano i
controlli di stato e visibilità. La sezione profili non ha pagine successive.
L’importazione da URL resta sul web.

La rotta eredita autenticazione Bearer, scope `api` e limiti REST. Usa Problem
Details per input invalidi ed ETag privato calcolato dopo aver rieseguito la
ricerca, così una modifica di visibilità può invalidare i risultati salvati.

Gli avatar delle community locali vengono caricati in blocco. Su MySQL locale
la query e la serializzazione di sei community hanno richiesto 2 query, contro
le 13 precedenti a parità di risposta. Su un campione di circa 8.000 actor la
ricerca per handle ha usato `actors_preferred_username_domain_unique`, mentre
la ricerca per sottostringa ha scandito gli actor per mantenere il match su
username, nome e bio del Web.

## 12. Hashtag

Obiettivo: aprire il dettaglio, ritrovare i propri tag e scoprire altri tag
senza enumerare il catalogo. Nessuna nuova tabella o dipendenza.

1. Hashtag espone hashtagName canonico e followStatus (none o accepted).
   GET /hashtags/{tag} richiede un tag noto, altrimenti 404 come per i post.
2. GET /me/hashtags include anche i tag senza post. Ordine alfabetico crescente,
   after sul nome canonico, limit 20/100 e Link. Ancora non più seguita: 422.
3. GET /search aggiunge hashtags, con la ricerca locale del web. type=hashtag
   o type=profile limita la risposta alla sezione richiesta.
4. GET /hashtags/trending riusa la classifica web completa, con hashtagUsageCount
   solo in questa risposta. La rotta statica precede il dettaglio, per il tag
   omonimo si usa /hashtags/%23trending. Nessun parametro di classifica.

Stato personale caricato in blocco e rivalidazione privata dopo autenticazione.
MySQL locale (EXPLAIN): dettaglio su hashtags_name_unique, seguiti sulla
PRIMARY di hashtag_follows per attore e lookup dei tag sulla PRIMARY, con
ordinamento dei seguiti. La ricerca per sottostringa su circa 54.000 tag
scansiona hashtags_name_unique con filesort. Selezionare solo id e name
evita la scansione delle righe complete. La classifica web usa range su
posts_visibility_status_published_at_index ed events_trending_idx, PRIMARY
su entrambe le associazioni e sui tag. Aggregazione e ordinamento richiedono
una tabella temporanea e filesort.


La sotto-risorsa `/hashtags/{tag}/follow` riusa Follow e la preferenza locale
del web tramite HashtagFollowService. Non genera attività federate. Per un nome
valido sconosciuto GET restituisce 200 con none e DELETE 204 senza creare il tag.
PUT crea il tag se necessario e restituisce accepted con 201 e Location alla
prima associazione, 200 se già presente. La chiave composta attore/tag impedisce
duplicati. Un nome non valido dà 404 per tutti i metodi.

### Post di un hashtag

`GET /rest/v1/hashtags/{tag}/posts` espone la relazione tra hashtag e post già
usata dalla pagina Web. L'identificatore pubblico è il nome canonico, minuscolo
e senza `#`. Il lookup riusa normalizzazione e validazione di `Hashtag`.
Un tag inesistente o invalido dà `404`. Un tag esistente senza post visibili
restituisce un array vuoto. La lettura usa i contenuti già noti all'istanza.

La query usa `Hashtag::posts`, esclude i messaggi privati e applica lo scope
di visibilità del viewer ai post pubblicati. La risposta riusa `PostResource`.
Il limite, il controllo dell'ancora `after`, l'ordinamento per data di
pubblicazione e ID decrescenti, `Link` e l'ETag privato sono condivisi con
`GET /rest/v1/me/posts`. L'ancora viene cercata nella stessa raccolta visibile;
se non vi appartiene o non è più disponibile, la risposta è `422`.

L'EXPLAIN delle query della prima e della seconda pagina è stato verificato
su MySQL locale isolato con 20.000 post sintetici e due tag, uno con 160
associazioni e uno con 5.000. MySQL usa `hashtags_name_unique` per il lookup,
`post_hashtags_hashtag_id_index` per le pagine e le chiavi primarie dei post e
della relazione per verificare l'ancora. L'ordinamento usa `filesort` nei
piani osservati. Le due pagine dei due tag non hanno restituito duplicati.
Le raccolte REST caricano le relazioni usate da `PostResource`, incluse quelle
necessarie per gli avvisi sui contenuti e le anteprime degli allegati.

## 13. Collezioni

La risorsa `Collection` espone nome, descrizione, visibilità e proprietario.
L'elenco sul profilo include solo le raccolte visibili al viewer, mentre
`/me/collections` serve anche al selettore di salvataggio. Con `postId` o
`personId` ogni riga indica se l'elemento è già presente, mantenendo
nell'elenco anche le collezioni che non lo contengono.

I contenuti hanno due liste indipendenti, `posts` con la rappresentazione
`Post` e `persons` con `PersonReference` e lo stato del follow. Si mantiene
l'ordine Web, alfabetico per le collezioni, di salvataggio per i contenuti
locali e del curatore per quelli remoti. Le liste REST accettano `after`
con l'ID dell'ultima voce e mantengono `Link` per la pagina successiva.
Il server cerca l'ancora nella lista visibile e risponde `422` se manca.
Anche le liste Web paginate delle collezioni generano il link con `after`
e condividono la stessa query.

Per nuove liste e migrazioni di liste esistenti, Web e REST avanzano a
partire dall'ultima voce, con ordinamento deterministico e ID come
spareggio. La prima richiesta omette `after`. Il server costruisce sempre
l'URL successivo, in `Link` via REST e nel link di navigazione sul Web.
Se l'ordinamento richiede valori aggiuntivi, li fornisce il server nel link,
come `afterAt` nelle timeline REST. Le migrazioni delle altre liste
seguono questo criterio mantenendo i contratti dei client già in uso.

L'API riusa `CollectionManager`, gli scope del modello e il refresh remoto.
La creazione può includere un primo elemento nella stessa transazione.
`PUT` e `DELETE` agiscono sulla presenza della singola voce. Il servizio
condiviso applica ownership, visibilità e aggiornamenti federati. Le letture
ricontrollano l'accesso dopo il refresh remoto e prima di rispondere `304`.
Web e REST condividono la validazione dei metadati e la rilettura del
dettaglio remoto. Le pagine REST dei profili salvati applicano i filtri Web
in lotti e si fermano dopo aver trovato le voci necessarie.

L'EXPLAIN della seconda pagina REST su MySQL locale usa l'indice per
proprietario e nome per gli elenchi, la chiave primaria delle relazioni
per le spunte e gli indici di ordinamento esistenti per post e profili.
Questi ultimi partono dalla data di salvataggio per le collezioni locali
e dalla posizione per quelle remote. La lettura dell'ancora usa le chiavi
primarie e applica gli stessi filtri della pagina.

## 14. Notifiche REST

L’elenco e il conteggio riguardano il destinatario identificato dal Bearer.
Le notifiche sono ordinate per data decrescente e, a parità di data, per ID
decrescente. L’elenco segue la paginazione delle collezioni con `after`, `limit`
e `Link`. L’ancora deve appartenere allo stesso destinatario. Entrambi i GET
sono condizionali e privati e non consumano consegne Web Push.
Il conteggio genera l’ETag dalla risposta, così la validazione resta legata
al numero che il client visualizza. Un EXPLAIN delle query effettive su MySQL
con 25.000 notifiche ha confermato l’indice su destinatario, data e ID per
l’elenco, anche con una data di ancoraggio assente, senza filesort. Il conteggio
usa l’indice esistente su destinatario e stato di lettura. La lettura dell’ancora
usa la chiave primaria. Sono state verificate anche rimozione e riapplicazione
dell’indice.

I due PATCH accettano `notificationRead: true`. L’aggiornamento riusa la logica
Web e modifica la revisione del badge solo se cambia almeno una notifica.
La lettura di una notifica di messaggio rimane distinta dalla lettura della
conversazione. Una notifica sconosciuta o di un altro destinatario dà `404`.

L’app riceve il testo localizzato del Web in forma semplice, il profilo che
ha generato la notifica quando disponibile e un riferimento strutturato al
post, al commento o al profilo di destinazione quando consultabile via REST.
Per le [notifiche delle conversazioni](REST_CONVERSATIONS.md#6-notifiche)
la destinazione è la coppia `conversationId` e `messageId`. Il riferimento
`notificationShare` è distinto e dipende dall’accesso attuale al contenuto.
Le altre notifiche rimangono leggibili anche senza una destinazione nativa.

## 15. Invio di messaggi privati

Le due POST accettano `NewMessage` e restituiscono `201 Message`.
[MessageComposer](../app/Application/Services/MessageComposer.php) applica
le regole web anche alle app. Identità, campi, condivisioni e posizione
di lettura sono descritti in [REST_CONVERSATIONS](REST_CONVERSATIONS.md).

## 16. Dettaglio e lettura delle conversazioni

La GET e la PATCH restituiscono la stessa rappresentazione personale
[Conversation](REST_CONVERSATIONS.md#conversation). Il controllo di
partecipazione precede la validazione dell’ETag e del corpo. La PATCH usa
la stessa selezione dei messaggi ricevuti e lo stesso servizio di lettura
della chat web.
