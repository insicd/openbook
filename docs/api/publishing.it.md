> [API REST](README.it.md) · [English](publishing.md) · [OpenAPI](openapi.json)

# Post, allegati e commenti

## Funzionalità e limiti di caricamento

Prima di preparare gli allegati, leggi questi campi di `GET /instance`.

```json
{
  "instanceCapabilities": {
    "video": false,
    "audio": true,
    "avif": true,
    "hdr": false,
    "geotagging": true,
    "exif": true
  },
  "instanceUploadLimits": {
    "maxAttachmentsPerPost": 4,
    "maxAttachmentBytes": 8388608,
    "maxVideoAttachmentBytes": null,
    "maxRequestBytes": 67108864,
    "maxVideoDurationSeconds": null,
    "acceptedImageMimeTypes": ["image/jpeg", "image/png", "image/webp", "image/gif", "image/avif"],
    "acceptedAudioMimeTypes": ["audio/mpeg", "audio/ogg", "audio/wav", "audio/x-wav", "audio/mp4", "audio/x-m4a", "audio/flac", "audio/webm", "audio/aac"],
    "acceptedVideoMimeTypes": []
  }
}
```

Le liste MIME indicano i formati accettati in ingresso. Una lista vuota indica
che quel tipo di allegato non è disponibile. Se `video` è attivo, verifica anche
`maxVideoDurationSeconds`. Le dimensioni dei file e della richiesta sono in byte.

- `avif` indica che puoi inviare foto AVIF. `hdr` indica che il server può
  preservare l’HDR delle foto compatibili, come JPEG Ultra HDR e AVIF HDR opachi.
- `exif` indica il supporto per `mediaExif`. La pubblicazione dei dati tecnici
  dipende dalla scelta dell’autore in **Account e privacy**.
- `geotagging` indica che il catalogo delle città è pronto. La ricerca di
  una città vicina può comunque non dare risultati.

Sulle versioni precedenti i nuovi campi possono mancare. In quel caso usa i
limiti disponibili e lascia al server la verifica dei formati.

## Limiti di upload

Per il numero e le dimensioni dei file vale il limite più basso tra quello
configurato nell’istanza e quello del server. Controlla prima
`maxAttachmentsPerPost`. Se vale zero, il post non può contenere allegati.
Se l’istanza disabilita i video, `video` vale false e `maxVideoAttachmentBytes`
vale null. Se il server disabilita gli upload HTTP, i limiti per file dei
formati abilitati sono pari a zero.

`maxRequestBytes` è il limite separato per l'intero body multipart, compresi
tutti i file, il JSON e la struttura; null indica assenza di una soglia finita nel
runtime. Non riempire questa soglia con i soli byte dei file. Server web o proxy
possono imporre un limite inferiore che l'endpoint non può conoscere.
L’ETag cambia quando variano le funzionalità o i limiti. Sono limiti dell'installazione,
non quote residue dell'account o garanzie di successo di un particolare upload.

## Scritture e relazioni

POST /posts accetta NewPost con `postContent` e `postVisibility` obbligatori.

Imposta `postCW` a `true` per un avviso senza motivo, in JSON o nell’oggetto
`post` del multipart. Anche un `postCWText` non vuoto (massimo 255 caratteri)
attiva l’avviso. Inviarlo insieme a `postCW: false` restituisce `422`.

In PATCH, ometti entrambi i campi per mantenere l’avviso attuale. Invia
`{"postCWText": null}` per togliere solo il motivo o `{"postCW": false}`
per rimuovere sia l’avviso manuale sia il motivo. Il testo vuoto o di soli
spazi equivale a `null`.

Se `postCW` è vero, nascondi testo e allegati
finché chi legge decide di aprirli. Se manca `postCWText`, mostra «Contenuto
sensibile» nella lingua di chi legge. Dopo la rimozione dell’avviso manuale
può restare attivo un avviso automatico.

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
    {"filePart": "attachment1", "mediaAltText": "The lake surrounded by mountains.",
     "mediaExif": {"fNumber": "f/2.8", "iso": "400"}}
  ]
}
```

`mediaExif` è facoltativo per ogni immagine. Se l’autore ha attivato la
condivisione, ciascun valore fornito prevale sul campo corrispondente letto
dalla foto. Leggi i dati disponibili in `postAttachments[].mediaExif`.
Consulta `NewMediaExif` in OpenAPI per i campi ammessi.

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

`GET /postPublication/{postPublicationId}` restituisce `postPublicationId`,
`postPublicationStatus` e `postId`. Finché lo stato è `pending` o `processing`,
continua a interrogare l’URL indicato in `Location`. Un nuovo tentativo del
server può riportare lo stato da `processing` a `pending`. Non ripetere l’invio.

Se lo stato è `published` e `postId` è valorizzato, recupera il post con
`GET /posts/{postId}`. Negli altri casi `postId` è `null`, anche se il post
è stato eliminato dopo la pubblicazione. Con `failed` interrompi i controlli.
Il servizio non indica una percentuale di avanzamento né un tempo massimo. Dopo la pulizia
dei record conclusi (di norma sette giorni dall’ultimo aggiornamento),
l’URL di stato restituisce `404`. La pulizia conserva il post pubblicato.

DELETE /postPublication/{postPublicationId} annulla lavori pending/failed e pulisce
i temporanei, restituendo 204. Processing dà 409; pubblicazioni published, assenti
o altrui danno 404. GET e DELETE sono riservate all'autore, richiedono account
Bearer attivo e scope api, senza obbligo di email verificata. Record esistenti
restano consultabili/annullabili se la creazione video viene disabilitata.
Risposte con Cache-Control: no-store. Nessuna delega staff o upload media indipendente.

Usa `PATCH /posts/{postId}` con un oggetto `PatchPost` non vuoto. Puoi cambiare
testo, visibilità o avviso separatamente. Se invii il testo, non può essere vuoto.
La risposta `200` contiene il post aggiornato. Puoi modificare solo i tuoi post
locali semplici. I post diretti, quelli delle community e quelli con allegati,
posizione, sondaggi o citazioni restituiscono `409`.

`DELETE /posts/{postId}` elimina solo i tuoi post locali. Restituisce `204`
o `404` se il post era già stato eliminato. Gli stessi limiti valgono per gli amministratori.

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

## Segnalare un post o un commento

- `POST /posts/{postId}/reports`
- `POST /posts/{postId}/comments/{commentId}/reports`

La segnalazione arriva ai moderatori locali anche per i contenuti remoti.
Il post deve essere visibile a chi segnala e fuori dalle conversazioni private.
Puoi segnalare un commento altrui sotto un tuo post. Segnalare un tuo contenuto
restituisce `403`. Se il contenuto è inaccessibile o il commento appartiene
a un altro post, la risposta è `404`.

Invia un oggetto JSON con il campo obbligatorio `reason` (`spam`, `harassment`,
`hate`, `illegal` oppure `other`) e il campo facoltativo `details` (massimo
1.000 caratteri). La risposta è `204` senza corpo anche per gli invii ripetuti,
che lasciano invariata la prima segnalazione. I due endpoint condividono un
limite di 10 richieste al minuto per account. In caso di `429`, rispetta `Retry-After`.
