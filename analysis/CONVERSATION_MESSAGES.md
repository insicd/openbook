# Separare i messaggi delle conversazioni dai post

**Proposta per una migrazione futura.** Negli [sprint REST in corso](REST_CONVERSATIONS.md)
manteniamo la persistenza attuale. Da subito trattiamo il messaggio come
entità autonoma nelle API e circoscriviamo le dipendenze da `Post` nei servizi
che già gestiscono le conversazioni. La migrazione potrà così avvenire senza
richiedere un aggiornamento delle app.

## Perché separare i due percorsi

Oggi [Conversation::messages()](../app/Domain/Messaging/Conversation.php)
seleziona da `posts` i messaggi pubblicati con visibilità `direct` e la
conversazione indicata. Nel percorso inverso, gli endpoint dei post devono
ricordarsi di escludere le conversazioni con `excludingPrivateMessages()`.
Un utente può infatti avere il diritto di leggere un messaggio nella chat
senza che sia opportuno mostrarlo nel dettaglio di un post o consentirne il rilancio.

Il costo cresce ogni volta che una regola specifica della chat entra nel
percorso dei post. Per esempio, la posizione di lettura segue l’ordine di
arrivo locale anche se la data di pubblicazione remota è precedente.
Sondaggi, community e rilanci seguono invece regole proprie dei post.
Una tabella dedicata escluderebbe i messaggi dalle normali query sui post
per costruzione. L’accesso alla conversazione andrebbe comunque autorizzato.

Il numero di colonne da solo non giustifica una migrazione. Separare i dati
richiede di mantenere la continuità dello storico, degli allegati e degli
oggetti già federati. Non assumiamo un guadagno di prestazioni senza misure.

## Modello proposto

- `Conversation` identifica la chat. Partecipanti e posizione di lettura
  restano associati alla conversazione. Il messaggio identifica l’autore,
  senza introdurre un destinatario fisso che vincoli le chat ai soli due utenti.
- `Message` in `messages` conserva UUID, conversazione, autore, testo, stato,
  URI federato, data di pubblicazione e ordine di arrivo. Prima di fissare
  lo schema vanno censiti anche i dati usati per modifiche, cancellazioni,
  risposte e allegati remoti.
- `Post` conserva le regole di pubblicazione, incluse le citazioni di altri post.
  Un post `direct` privo di conversazione richiede ancora le proprie regole
  di accesso. Non va riclassificato automaticamente come messaggio.

**Esempio.** Alice invia a Bob la scheda di Carlo. Alice è l’autrice, Bob
partecipa alla chat e Carlo è il profilo condiviso. Carlo non riceve il
messaggio. Analogamente, condividere la scheda di `#fotografia` può avvenire
anche a testo vuoto. Le eventuali menzioni e gli hashtag del testo restano
relazioni multiple, indipendenti dall’unica condivisione esplicita facoltativa.

Per i quattro tipi attuali, la soluzione più semplice da valutare alla
migrazione è spostare i riferimenti sulla riga del messaggio mantenendo le
foreign key. Una tabella `message_shares` con tipo e ID permetterebbe di
aggiungere tipi senza nuove colonne, ma una foreign key ordinaria non
potrebbe più verificare tutte le destinazioni. Rivalutare questa alternativa
se aumentano i tipi o serve condividere più oggetti nello stesso messaggio.
Nessuna delle due scelte cambia il contratto `Share` proposto.

## Criteri di review per gli sprint in corso

| Sprint | Scelta da applicare ora | Verifica |
| --- | --- | --- |
| 3–4 · Federazione | Tenere riconoscimento e composizione delle condivisioni nel percorso dei messaggi. Riutilizzare la gestione comune di link, testo, media e consegna. | Una `Note` pubblica con lo stesso allegato non diventa un messaggio. Condividere un profilo non cambia i destinatari. |
| 5–6 · Notifiche | Identificare la destinazione con `conversationId` e `messageId`. Tenere separato il riferimento al contenuto condiviso, verificato per chi legge. | Una notifica può aprire il post condiviso tramite il suo `postId`. L’ID del messaggio non viene passato a `GET /posts/{postId}`. Leggere la notifica non avanza la chat. |
| 7 · Invio | Tradurre `NewMessage` e `Share` nel flusso di [MessageComposer](../app/Application/Services/MessageComposer.php). Concentrare la traduzione verso `quoted_*_id` nel servizio di condivisione. | Web e REST applicano le stesse autorizzazioni. Il client non imposta visibilità, autore o colonne interne. |
| 8–10 · Lettura | Usare [ConversationListQuery](../app/Application/Queries/ConversationListQuery.php) e [ConversationReadTracker](../app/Application/Services/ConversationReadTracker.php) per storico, anteprime e letture. | L’accesso è limitato ai partecipanti. Paginazione e lettura usano la coppia `messageReceivedAt`, `messageId`, anche per arrivi tardivi. |

Evitare nuove colonne su `posts` dedicate solo alla chat e nuove query
dirette a `Post` nei controller delle conversazioni. Se emerge un requisito
che le renderebbe necessarie, riesaminare prima il momento della separazione.
Nel frattempo mantenere i filtri di esclusione esistenti. Non occorrono
una seconda implementazione della persistenza o scritture duplicate preventive.

## Continuità ActivityPub

Entrambi i percorsi possono produrre una `Note`. In ingresso,
[InboxActivityProcessor](../app/Federation/Inbox/InboxActivityProcessor.php)
già distingue il percorso delle conversazioni con
`shouldStoreAsConversationMessage()`. Per un nuovo oggetto conservare i
controlli su destinatari, inbox di gruppo e messaggio padre. Per un URI
già noto, riconoscere l’oggetto esistente e verificarne l’autore prima di
applicare modifiche o cancellazioni. Una riconsegna non deve creare una copia
nell’altra tabella né una seconda notifica.

In uscita, [NoteSerializer::postUri()](../app/Federation/Serialization/NoteSerializer.php)
può generare un URI locale nella forma `/posts/{id}` anche quando il campo
`uri` è nullo. Conservare l’identità già pubblicata e i controlli di accesso
anche per questi messaggi. Un URI storico non autorizza la lettura tramite
gli endpoint REST dei post.

## Migrazione futura in blocchi verificabili

1. **Censire i dati e fissare i test di compatibilità.** Partire da
   [Post::isDirectMessage()](../app/Domain/Posts/Post.php), includendo lo
   storico non visibile nelle normali liste. Isolare i record incoerenti.
   Verificare anche notifiche polimorfiche, menzioni, allegati ordinati,
   risposte, attività in attesa, cancellazioni e procedure di pulizia.
2. **Preparare e provare la copia.** Introdurre lo schema dedicato e una
   copia ripetibile a lotti con UUID, URI e date invariati. Confrontare
   per conversazione gli ID, l’ordine, l’ultimo messaggio, le posizioni
   di lettura e i conteggi dei non letti. Verificare gli indici con
   `EXPLAIN` su MySQL/MariaDB e testare anche SQLite.
3. **Passare al nuovo percorso.** Definire prima come gestire gli arrivi
   durante la copia e come tornare indietro senza perdere nuovi messaggi.
   Provare su una copia realistica una finestra di manutenzione compatibile
   con hosting condiviso. Riallineare i riferimenti e attivare insieme web,
   REST, notifiche e federazione. Verificare una risposta, un aggiornamento
   e una cancellazione su URI precedenti alla migrazione.
4. **Rimuovere il vecchio percorso solo dopo la verifica.** Controllare
   vincoli e cancellazioni a cascata prima di eliminare le righe migrate.
   Rimuovere solo colonne, indici e filtri rimasti senza utilizzatori.
   Preservare `posts.quoted_post_id` per le citazioni ordinarie.

Prima di programmare il lavoro restano da decidere la rappresentazione
delle condivisioni, la gestione degli URI tra le due tabelle e la durata
accettabile della sospensione delle scritture.
