> [API REST](README.it.md) · [English](messages.md) · [OpenAPI](openapi.json)

# Notifiche e conversazioni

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
