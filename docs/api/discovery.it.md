> [API REST](README.it.md) · [English](discovery.md) · [OpenAPI](openapi.json)

# Timeline, ricerca e collezioni

## Letture e paginazione

| Raccolta | Confine e dimensione | Ordine |
| --- | --- | --- |
| Follower, seguiti e richieste ricevute | `after` = ultimo personId; `limit` 20 predefinito, massimo 100 | `sort=personId`; `direction=asc` predefinita o `desc` |
| `/search` con `type` | `after` = ultimo personId, hashtagName o postId, `limit` 20/100 | Post dal più recente, profili per rilevanza, hashtag come descritto sotto |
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

## Ricerca

`GET /rest/v1/search?q=alex` restituisce un array per ogni tipo di entità
cercato. Il parametro facoltativo `type` limita la ricerca a un tipo di entità.
Senza filtro la risposta include `profiles`, `hashtags` e `posts`. Ogni sezione
senza corrispondenze contiene un array vuoto. Il server restituisce fino a 20 risultati
per categoria. Ogni voce di `hasMore` corrisponde
a un elenco restituito. Ad esempio, `hasMore.profiles: true` indica che ci
sono altri profili. Per esplorarli, ripeti la ricerca con `type=profile`
partendo dalla prima pagina.

- `type=profile` restituisce solo `profiles` come elenco di `PersonReference`.
  La ricerca per nome, username o handle include persone, bot, feed e community
  già noti all’istanza, anche remoti.
- `type=hashtag` restituisce solo `hashtags` come elenco di `Hashtag`. Ad esempio
  `/rest/v1/search?q=%23foto&type=hashtag` trova i nomi che contengono foto.
  La corrispondenza esatta precede gli altri risultati in ordine alfabetico.
- `type=post` restituisce solo `posts` in formato `Post`, dal più recente.
  La ricerca considera testo, titolo, avviso sui contenuti e testo alternativo
  degli allegati. Ogni post compare una sola volta, anche se più allegati
  corrispondono alla ricerca. Valgono le stesse regole del web per visibilità,
  blocchi e indicizzazione.
  I messaggi delle conversazioni private sono esclusi.

Per i suggerimenti durante la digitazione ometti `resolve`. Quando l’utente
conferma un indirizzo completo, usa
`GET /rest/v1/search?q=%40alex%40social.example&resolve=true`, anche con
`type=profile`. Il server cerca prima tra i profili già noti, anche quelli non
elencati, e i feed RSS e Atom. Per un indirizzo remoto sconosciuto contatta
l’istanza di origine. La sezione dei profili contiene al massimo
la corrispondenza esatta. Ometti `after` per questa richiesta. Parole chiave,
URL, hashtag e post continuano a usare la ricerca locale.

Solo con `type` puoi usare `limit` (da 1 a 100, predefinito 20) e `after`.
Se il flag della categoria è vero, segui il collegamento `Link` con
`rel="next"`. Il cursore è il `personId`, il nome canonico `hashtagName` o il `postId`
dell’ultimo risultato. Se il riferimento non è più disponibile per la stessa
ricerca, il server restituisce 422. Riparti dalla prima pagina.

Il termine è obbligatorio. L’istanza decide la lunghezza minima.
La ricerca supporta la rivalidazione privata via ETag.

## Blocchi personali

Nei thread, se `commentHidden` è vero, mostra il testo localizzato dal server
senza azioni o link al profilo. Mantieni la posizione del commento e le risposte.

Usa `GET /persons/{personId}/block` per leggere `blocking` e `blockedBy`.
`PUT` e `DELETE` impostano e rimuovono solo il tuo blocco e restituiscono
entrambi i valori. Basta un blocco per impedire nuove interazioni. Aggiorna
timeline, notifiche e permessi delle conversazioni dopo una modifica.
`GET /me/blocks` elenca solo i blocchi impostati da te in pagine di `PersonReference`.

## Richieste ricevute

GET /me/follow-requests restituisce le PersonReference dei richiedenti pendenti
verso l’account autenticato. Non mostra richieste altrui o di community.
PATCH sul dettaglio richiede `{"followStatus":"accepted"}` come PatchFollowRequest
e restituisce 204; DELETE rifiuta e restituisce 204. Richieste assenti, già gestite,
ritirate, altrui o non disponibili danno 404. DELETE non rimuove follower già
accettati. Le richieste rimangono gestibili anche se il profilo è stato aperto
nel frattempo. Solo lo stato in attesa determina la presenza nella raccolta.
