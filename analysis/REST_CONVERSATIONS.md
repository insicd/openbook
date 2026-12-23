# Conversazioni private nelle API REST

**Stato** — Implementati gli sprint 1–10, incluso l’elenco delle conversazioni.
Il contratto pubblicato resta [OpenAPI](../docs/api/openapi.json).
Valgono le [convenzioni REST del progetto](REST_SERVICE.md).

## 1. Perimetro

Il primo rilascio copre chat individuali. Un messaggio può contenere testo,
una condivisione o entrambi. Oggi nel backend è un post `direct` associato a una
conversazione. Questa associazione lo distingue dagli altri post diretti
e lo esclude dagli endpoint dei post. Le app usano `Conversation` e `Message`.

- **OpenBook Mobile** gestisce la chat completa. Da una notifica apre gli
  ultimi messaggi ed evidenzia quello indicato se è nella pagina.
- **ImagoBook** può condividere con una persona e aprire i contenuti dalle
  notifiche senza caricare la chat. Il messaggio resta nello storico web.

## 2. Endpoint

Tutti i percorsi sono relativi a `/rest/v1`. Liste e oggetti sono restituiti
direttamente, senza un contenitore `data`.

| Metodo | Percorso | Operazione | Risposta proposta |
| --- | --- | --- | --- |
| GET | `/me/conversations` | Elencare le proprie conversazioni, dalla più recente | `200 Conversation[]` |
| GET | `/conversations/{conversationId}` | Leggere tipo, partecipanti, ultimo messaggio e stato personale | `200 Conversation` |
| GET | `/conversations/{conversationId}/messages` | Caricare lo storico o recuperare i nuovi arrivi | `200 Message[]` |
| POST | `/persons/{personId}/messages` | Inviare nella chat individuale con la persona, anche al primo contatto | `201 Message` |
| POST | `/conversations/{conversationId}/messages` | Scrivere nella conversazione già aperta | `201 Message` |
| PATCH | `/conversations/{conversationId}` | Avanzare la posizione di lettura dell’utente autenticato | `200 Conversation` |

Le due POST accettano `NewMessage` e usano lo stesso servizio. Dal profilo
il server trova o crea la chat individuale della coppia al primo invio.
Dalla chat ricava i destinatari dalla conversazione. Il corpo non può
cambiarli. Il `201` conferma la creazione locale e restituisce anche
`messageConversationId`. La consegna federata può avvenire in seguito.

## 3. Entità

Gli ID sono UUID locali e le date sono stringhe ISO 8601. Si riusa
`PersonReference` di OpenAPI. I campi delle risposte sono obbligatori
e non nulli salvo dove indicato.

### Conversation

| Campo | Tipo | Significato |
| --- | --- | --- |
| `conversationId` | UUID | Identificativo stabile della conversazione |
| `conversationType` | string | `individual` nel primo rilascio, `group` previsto per l’estensione futura |
| `conversationParticipants` | PersonReference[] | Tutti i partecipanti, incluso l’utente autenticato. Esattamente due per `individual` |
| `conversationUnread` | boolean | Esiste almeno un messaggio ricevuto dopo la propria posizione di lettura |
| `conversationLastReadMessageId` | UUID oppure null | Ultimo messaggio fino al quale l’utente autenticato ha confermato la lettura. `null` se non ha mai letto la chat |
| `conversationCanSend` | boolean | L’utente può attualmente scrivere nella conversazione |
| `conversationLastMessage` | Message oppure null | Ultimo messaggio disponibile in ordine di arrivo locale |

La posizione di lettura degli altri partecipanti resta privata. Il client
può mostrare il separatore dei non letti quando ha caricato la posizione
indicata. `conversationUnread` considera solo i messaggi ricevuti, quindi
inviare un messaggio non rende la propria chat da leggere.

`conversationCanSend` verifica sia la conferma email sia la politica del destinatario.
L’app identifica l’interlocutore confrontando i `personId` con il proprio.
Un client che supporta solo chat individuali consente l’invio dalla chat
solo per `individual` con `conversationCanSend` vero. Un tipo sconosciuto
non deve impedire di caricare il resto dell’elenco.

### Message

| Campo | Tipo | Significato |
| --- | --- | --- |
| `messageId` | UUID | Identificativo locale del messaggio |
| `messageConversationId` | UUID | Conversazione di appartenenza |
| `messageAuthor` | PersonReference | Mittente. L’app può confrontarne il `personId` con il proprio |
| `messageContent` | string | Testo semplice, anche vuoto in caso di sola condivisione |
| `messageShare` | Share, facoltativo | Riferimento condiviso, se disponibile per chi legge |
| `messagePublishedAt` | data e ora | Pubblicazione originale, da mostrare accanto al messaggio |
| `messageReceivedAt` | data e ora | Registrazione sull’istanza locale, anche per i messaggi inviati dall’utente |

### NewMessage

| Campo | Tipo | Vincoli |
| --- | --- | --- |
| `messageContent` | string | Facoltativo con una condivisione, massimo 5.000 caratteri come sul web |
| `messageShare` | Share | Facoltativo con testo, al massimo un riferimento valido |

Almeno uno dei due campi deve essere valorizzato. Il testo composto solo da
spazi equivale a testo assente. Se manca il testo, in lettura si restituisce
`messageContent` uguale a `""`. Rifiutare con `422` messaggi vuoti, valori
nulli espliciti e riferimenti malformati, anche in presenza di testo.

### Share

Lo stesso schema descrive `NewMessage.messageShare`, `Message.messageShare`
e `Notification.notificationShare`. Ogni variante richiede `shareType` e
soltanto il campo corrispondente. Non si accettano URL o anteprime forniti
dal client. Il server risolve il riferimento per chi sta leggendo.

| `shareType` | Campo richiesto | Apertura nell’app |
| --- | --- | --- |
| `post` | `postId` (UUID) | `GET /posts/{postId}` |
| `person` | `personId` (UUID) | `GET /persons/{personId}` |
| `event` | `eventId` (UUID) | `GET /events/{eventId}` (previsto, ancora da implementare) |
| `hashtag` | `hashtagName` (string) | `GET /hashtags/{tag}` |

La variante `person` identifica il profilo condiviso, inclusi bot remoti,
gruppi e feed. Restano esclusi i profili non attivi o sospesi, le comunità
locali private e gli attori tecnici locali. La stessa regola vale per
l’invio e per le anteprime in chat e nelle notifiche. Le regole sui
destinatari dei messaggi rimangono indipendenti.

Per esempio, per condividere un hashtag senza testo da una delle due POST
basta questo corpo.

```json
{
  "messageShare": {
    "shareType": "hashtag",
    "hashtagName": "fotografia"
  }
}
```

### Hashtag

In invio REST il tag deve già esistere sull’istanza, altrimenti restituire
`422`. Usare `hashtagName` minuscolo senza `#`, da 1 a 100 lettere, cifre
o trattini bassi. In ingresso federato **creare il tag valido se manca**,
dopo averne normalizzato il nome con [Hashtag](../app/Domain/Posts/Hashtag.php).
Il destinatario può così aprirne il dettaglio anche se non ci sono post locali.

Salvare il riferimento in `quoted_hashtag_id` nullable, separato da
`post_hashtags`. La condivisione non attiva il follow, non pubblica il
messaggio nel feed del tag e non incrementa i conteggi pubblici.
Mostrare il riferimento anche sul web e nell’ultimo messaggio.

## 4. Paginazione e lettura

Usare `limit` da 1 a 100, predefinito 20, e `Link` con `rel="next"`.
Per l’elenco usare `after` e ordinare per ultima attività decrescente,
poi per `conversationId` decrescente. Riconciliare per ID le chat che
tornano in testa dopo un nuovo messaggio. Come sul web, la chat entra
nell’elenco al primo arrivo. Se tutti i messaggi sono stati eliminati,
la chat resta in elenco con anteprima nulla.

Se un partecipante viene cancellato, il suo riferimento espone
`personStatus: deleted`. Il client mostra «Utente cancellato» nella propria
lingua e nasconde indirizzo e accesso al profilo. Lo storico disponibile
resta consultabile e `conversationCanSend` è falso.

Per lo storico restituire ogni pagina dal messaggio più vecchio al più
recente, ordinando per `messageReceivedAt` e poi `messageId`. In questo
modo un messaggio federato consegnato in ritardo figura tra i nuovi arrivi.

| Parametro | Pagina restituita |
| --- | --- |
| Nessun cursore | Ultimi messaggi |
| `before` | Messaggi immediatamente precedenti all’ID indicato |
| `after` | Messaggi immediatamente successivi all’ID indicato |

Escludere il messaggio di riferimento. Proseguire verso il passato con
`before` dal primo elemento o verso i nuovi arrivi con `after` dall’ultimo.
Restituire `422` se si specificano entrambi i cursori o se l’ID è assente
dallo storico accessibile della conversazione.

### Conferma esplicita sul web e nelle app

**Solo la schermata che mostra i messaggi avanza la lettura.** Le GET e
le due POST REST lasciano invariata la posizione. Dopo la visualizzazione
il client conferma fino a quale messaggio ha letto.

```http
PATCH /rest/v1/conversations/019c0010-0000-7000-8000-000000000003
Content-Type: application/json

{
  "conversationLastReadMessageId": "019c0010-0000-7000-8000-000000000004"
}
```

Il corpo della PATCH accetta soltanto l’ID dell’ultimo messaggio ricevuto
e visualizzato, come sul web. Per un messaggio proprio, eliminato o
estraneo alla chat risponde `422`. Per una chat estranea risponde `404`
prima di validare il corpo. La posizione può solo avanzare.
Ripetere la richiesta o ricevere una conferma arretrata da un secondo
dispositivo non deve far ricomparire messaggi già letti. Un messaggio
arrivato dopo quello indicato rimane da leggere.

Sul web la [schermata della chat](../public/assets/js/messages-live.js)
conferma la lettura quando mostra i messaggi nella scheda visibile.
L’invio e il caricamento da soli non avanzano la posizione di lettura.

La migration corregge i cursori storici sui messaggi propri cercando il
precedente messaggio ricevuto disponibile in ordine di arrivo locale
(`created_at`, `id`). In sua assenza azzera entrambi i campi. Non modifica
le notifiche, i cursori già validi o quelli senza un autore verificabile.
Il rollback conserva la correzione, compatibile con le versioni precedenti.

## 5. Autorizzazione e visibilità

- Richiedere Bearer con scope `api`, utente e Actor attivi. Per l’invio
  applicare anche i requisiti di creazione dei contenuti e la politica
  del destinatario. Rivalutare `conversationCanSend` a ogni invio.
- Limitare elenco, dettaglio, storico e modifiche ai partecipanti. Restituire
  `404` per conversazioni inesistenti o estranee. Verificare anche i cursori
  e la posizione di lettura prima di accettarli. La GET autorizza
  prima di un eventuale `304`.
- Restituire `403` per un invio vietato e `422` per dati non validi.
  Evitare che la risposta riveli il contenuto di conversazioni altrui.

Per i destinatari riusare [DirectMessagePolicy](../app/Application/Services/DirectMessagePolicy.php),
incluse le `Application` remote ammesse dal web. [PersonQuery](../app/Application/Queries/PersonQuery.php)
le supporta già. Questo riguarda il destinatario del messaggio. Per un
profilo condiviso valgono i controlli web sui profili di tipo `Person`.

All’invio verificare che il mittente possa accedere al contenuto e applicare
le regole web, compresa la verifica dell’evento per il destinatario.
Escludere i messaggi privati dai post condivisibili. Se il riferimento è
invalido, respingere l’invio senza recapitare il solo testo.

Alla lettura applicare gli stessi controlli per storico, ultimo messaggio e
notifica. Per esempio, se un evento diventa privato o un post è riservato ai
follower, chi non ha accesso riceve soltanto il testo del mittente e i dati
della chat a cui partecipa. Omettere il riferimento, anche dalla notifica,
senza esporre ID, titolo, URL o anteprima del contenuto. Per un messaggio
senza testo mostrare «Contenuto non disponibile». Verificare nuovamente
l’accesso all’apertura della risorsa.

Il server può omettere il riferimento nelle risposte successive. Non può
ritirare un link già consegnato a un’istanza remota nel corpo del messaggio.

## 6. Notifiche

| Messaggio ricevuto | `notificationType` | Regola |
| --- | --- | --- |
| Solo testo | `directMessage` | Accorpare per conversazione come oggi |
| Condivisione, anche con testo | `contentShared` | Una notifica per messaggio e destinatario, senza una seconda `directMessage` |

Due invii dello stesso contenuto generano due notifiche distinte.
Una riconsegna dello stesso messaggio federato non deve duplicarle.

Per entrambi i tipi `notificationTarget` contiene `conversationId` e
`messageId` al posto di `postId`. La modifica incompatibile è approvata.
Il dettaglio REST dei post esclude i messaggi privati. Il server carica
le destinazioni di chat in blocco verificando la partecipazione e lo
stato del messaggio. Se la destinazione non è disponibile omette anche
`notificationShare`.

Il campo `notificationShare` identifica il contenuto solo
quando è accessibile. `notificationActor` identifica chi condivide, anche
quando il profilo condiviso appartiene a un’altra persona.

Ecco un estratto della notifica per l’hashtag.

```json
{
  "notificationType": "contentShared",
  "notificationRead": false,
  "notificationTarget": {
    "conversationId": "019c0010-0000-7000-8000-000000000003",
    "messageId": "019c0010-0000-7000-8000-000000000005"
  },
  "notificationShare": {
    "shareType": "hashtag",
    "hashtagName": "fotografia"
  }
}
```

Usare `GET /me/notifications` per recuperare le condivisioni anche senza push.
Il client leggero può selezionare `contentShared` e confermare la singola
notifica con `PATCH /me/notifications/{notificationId}` e
`{"notificationRead": true}`. Evitare la conferma in blocco quando l’app
mostra solo un sottoinsieme delle notifiche.

- Leggere la notifica lascia invariata la posizione di lettura della chat.
- Avanzare la lettura nella chat chiude le notifiche dei due tipi associate
  ai messaggi coperti dalla conferma. Quelle successive rimangono da leggere.
- `forDirectConversation` accorpa solo le notifiche di testo.
  `forMessages` seleziona per la lettura entrambi i tipi limitandosi
  ai messaggi coperti dalla conferma del destinatario.

La Web Push può segnalare l’arrivo senza includere il contenuto privato.
Recuperare i dettagli via REST autenticata. Le push native restano fuori ambito.

## 7. Federazione

**Decisione.** Per le condivisioni nei messaggi privati OpenBook invia
sempre `attachment`. In ricezione accetta sia `attachment` sia i riferimenti
[FEP-e232](https://codeberg.org/fediverse/fep/src/branch/main/fep/e232/fep-e232.md)
in `tag`. La scelta riguarda la federazione. Le app continuano a usare
lo stesso schema REST `Share` indipendentemente dal formato ricevuto.

### Uscita

[NoteSerializer](../app/Federation/Serialization/NoteSerializer.php)
aggiunge alla lista `attachment` della `Note` un solo elemento per la
condivisione, preservando eventuali allegati multimediali. In `tag` restano
menzioni e hashtag del testo. Il link HTML in `content` resta leggibile
anche senza testo per i client che ignorano l’allegato. Per i post
condivisi si conserva anche il campo `quoteUrl` già emesso in precedenza.

| `shareType` REST | `attachment[].type` | `href` | Altri campi |
| --- | --- | --- | --- |
| `post` | `Link` | URI ActivityPub del post | `mediaType` ActivityStreams |
| `person` | `Link` | URI ActivityPub dell’Actor | `mediaType` ActivityStreams |
| `event` | `Link` | URI ActivityPub dell’evento | `mediaType` ActivityStreams |
| `hashtag` | `Hashtag` | URL web dell’hashtag | `name` con il prefisso `#` |

Per i tre `Link` riusare il formato di
[ObjectLink](../app/Federation/Support/ObjectLink.php). Per l’hashtag
usare `as:Hashtag`, sottotipo di `Link` ammesso in
[attachment](https://www.w3.org/TR/activitystreams-vocabulary/#dfn-attachment).
Il suo `href` punta alla pagina web. Non serve un oggetto ActivityPub
autonomo. Esempio del campo con `Hashtag` mappato nel contesto JSON-LD.

```json
{
  "attachment": [
    {
      "type": "Hashtag",
      "name": "#fotografia",
      "href": "https://social.example/tag/fotografia"
    }
  ]
}
```

L’interpretazione dell’allegato come condivisione esplicita è una
convenzione di OpenBook. La FEP-e232 non definisce questa distinzione.
La resa sulle altre piattaforme resta da verificare.

### Ingresso

- Applicare `DirectMessagePolicy` anche alle modifiche federate prima della
  persistenza e della risoluzione delle condivisioni. Ignorare le consegne
  senza destinatario locale identificabile o vietate dalle sue preferenze.
- Applicare a `quoteUrl` senza allegato gli stessi controlli di visibilità
  degli allegati. Se il riferimento non è accessibile, rimuovere la vecchia
  anteprima e lasciare intatto il link nel testo.
- `inReplyTo` preserva la natura privata della risposta. La chat dipende
  dalla coppia mittente e destinatario corrente. Con destinatari espliciti
  in `to` o `cc`, una menzione testuale non conferisce accesso.
- Sincronizzare gli allegati a ogni revisione accettata, anche a parità di
  testo e secondo di arrivo. Ignorare le revisioni precedenti e quelle
  che cambiano il destinatario o rendono pubblico un messaggio privato.
- Cercare in `attachment` i `Link` con tipo multimediale ActivityPub già
  riconosciuto da `ObjectLink`. Riusare
  [DirectMessageShareResolver](../app/Federation/Inbox/DirectMessageShareResolver.php)
  per identificare post, profilo o evento e verificarne l’accessibilità.
  Lasciare gli allegati multimediali al flusso esistente.
- Per un allegato `Hashtag` risolvere o creare il tag locale in base a
  `name`, senza interrogare `href`. Un nome non valido non crea un tag.
  Se la collation restituisce un nome diverso dal tag normalizzato,
  conservare il link senza associare il tag errato.
  Un hashtag nel solo testo o in `tag` non costituisce una condivisione.
- Continuare a leggere i `Link` FEP-e232 in `tag` anche quando il messaggio
  contiene altri allegati. Se i due formati indicano la stessa risorsa,
  generare una sola condivisione. In caso di riferimenti discordanti,
  conservare il testo e i link senza scegliere arbitrariamente
  un contenuto.
- L’istanza del destinatario genera una sola notifica per messaggio nuovo.
  Usare `contentShared` per una condivisione risolta e `directMessage` per
  un messaggio ordinario o un riferimento non risolto. In quest’ultimo
  caso conservare il link leggibile.

In ingresso, [RemoteNoteUpserter](../app/Federation/Inbox/RemoteNoteUpserter.php)
associa il messaggio alla chat tramite `DirectMessageLinker` prima che
[InboxActivityProcessor](../app/Federation/Inbox/InboxActivityProcessor.php)
risolva la condivisione. Solo a quel punto viene creata la notifica.
[NotificationCreator](../app/Application/Services/NotificationCreator.php)
sceglie il tipo una sola volta, con la stessa regola dell’invio locale.
Una condivisione riconosciuta lascia intatta la notifica del testo precedente.

## 8. Piano di implementazione

Ogni sprint ha un obiettivo di review e si chiude con test mirati. Sullo
stesso ramo, confrontare ogni blocco con il commit di chiusura del precedente.
Se il diff cresce, separare in commit la logica di dominio e l’integrazione
con il relativo client. Tenere i test accanto al comportamento verificato.
Aggiornare OpenAPI e le guide insieme a ciascuna modifica del contratto.

Per gli sprint 3–10 applicare i [criteri di review per separare messaggi
e post](CONVERSATION_MESSAGES.md#criteri-di-review-per-gli-sprint-in-corso).
Mantenere gli ID dei messaggi indipendenti dagli endpoint dei post e
circoscrivere l’accesso a `posts` nei servizi della chat. La migrazione
dello storico resta un intervento separato.

| Sprint | Modifica | Prova di accettazione |
| --- | --- | --- |
| 1. Lettura web | Rimuovere la lettura automatica in invio e caricamento. Confermare dalla chat visibile tramite [ConversationReadTracker](../app/Application/Services/ConversationReadTracker.php). | Con tre messaggi non letti, inviare o aggiornare una scheda nascosta lascia intatti posizione e notifiche. Mostrare la chat fa avanzare la lettura. |
| 2. Riferimenti condivisi | Aggiungere `quoted_hashtag_id` e la resa web. Riutilizzare i controlli di visibilità per i quattro tipi. | Una condivisione senza testo è leggibile sul web. Un riferimento revocato scompare. Il tag non alimenta il feed pubblico. |
| 3. Ricezione federata | Accettare `attachment` e FEP-e232. Risolvere prima di notificare, mantenendo per ora `directMessage`. | Ricevere due volte lo stesso messaggio crea un solo tag e una sola notifica. Verificare anche riferimenti discordanti e allegati multimediali. |
| 4. Invio federato | Emettere `attachment` per i quattro tipi e conservare il link HTML. | Andata e ritorno con e senza testo. Nessuna doppia emissione in `tag`. Un lettore che ignora l’allegato conserva il link. |
| 5. Notifiche nel backend | Distinguere `contentShared` da `directMessage` sul web e nel flusso federato. Aggiornare la lettura parziale. | Testo, due condivisioni e altro testo producono tre notifiche. Leggerne una non avanza la chat. |
| 6. Notifiche REST | Definire `Share`, esporre `notificationShare` e cambiare `notificationTarget` per le chat. Documentare la modifica incompatibile. | Il client leggero apre il contenuto senza caricare la chat. Un contenuto divenuto privato non espone più il riferimento. |
| 7. Invio REST | Riusare `Share` e introdurre `Message`, `NewMessage` e le due POST sullo stesso flusso di invio con [ConversationResolver](../app/Application/Services/ConversationResolver.php). | Primo contatto e risposta riusano la coppia. Entrambe le POST rispettano i permessi e lasciano invariata la lettura. Tag locale sconosciuto respinto. |
| 8. Dettaglio e lettura REST | Introdurre `Conversation`, GET di dettaglio e PATCH della posizione personale. | Un terzo riceve 404. La GET non segna nulla. Una conferma arretrata da un secondo dispositivo non annulla la lettura. |
| 9. Storico REST | Aggiungere GET dei messaggi con `before`, `after` e `limit` riusando [ConversationListQuery](../app/Application/Queries/ConversationListQuery.php). | Scorrere nei due versi senza perdere messaggi nello stesso secondo o arrivi federati tardivi. Rifiutare cursori estranei. |
| 10. Elenco REST | Aggiungere GET `/me/conversations` con caricamento in blocco di partecipanti, ultimo messaggio, riferimenti e letture. | Verificare ordine, parità di data, permessi, stato dei non letti e numero di query al crescere della pagina. |

Gli sprint 5 e 6 sono due review dello stesso rilascio. Il nuovo tipo di
notifica deve arrivare ai client insieme alla destinazione corretta.
Con lo sprint 7 si può verificare il flusso completo di ImagoBook. Con il
10 si può verificare la chat completa di OpenBook Mobile. Il dettaglio REST
degli eventi rimane una dipendenza esterna per aprire un evento nell’app.

Verificare migrazioni e query su MySQL e SQLite nello sprint che le introduce,
inclusi i piani MySQL delle query non banali. Prima della PR eseguire la
suite completa, controllare l’allineamento tra rotte e OpenAPI e rivedere
il diff complessivo. I gruppi restano fuori da questi sprint.

## 9. Conversazioni di gruppo future

Conservare i sei endpoint iniziali. Un gruppo resta di tipo `group` anche
quando rimangono due partecipanti. Si potrà aggiungere `conversationName`
facoltativo e verificare la visibilità delle condivisioni per ogni partecipante.

Per la gestione dei gruppi si potranno valutare tre operazioni aggiuntive,
fuori dal primo rilascio.

| Metodo | Percorso | Operazione futura |
| --- | --- | --- |
| POST | `/conversations` | Creare un gruppo |
| POST | `/conversations/{conversationId}/participants` | Aggiungere partecipanti |
| DELETE | `/conversations/{conversationId}/participants/{personId}` | Rimuovere un partecipante o lasciare il gruppo |
