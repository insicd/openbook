# FEP-044f — Consentire alle altre piattaforme di citare i post pubblici di OpenBook

## Decisione

**Ogni post locale pubblico è citabile automaticamente.** OpenBook agisce solo come server dell'autore citato. Se Bob su Mastodon cita un post di Alice su OpenBook, il server di Alice risponde senza richiedere alcuna azione ad Alice.

Quando Alice cita qualcuno da OpenBook, il web e le REST usano lo stesso flusso di pubblicazione, senza richieste di consenso in uscita. Si possono citare solo post pubblici o non elencati fuori dalle community private. Il controllo si ripete alla pubblicazione e in lettura, anche quando si genera il link federato. Le REST accettano `NewPost.postQuotedPostId` e includono in `Post.postQuotedPost` un solo livello di citazione, verificando la visibilità per chi legge. Restano invariati i rilanci e le condivisioni private. Questa prima implementazione copre solo un ruolo della [FEP-044f](https://fediverse.codeberg.page/fep/fep/044f/).

## Come funziona

Mastodon [legge la regola sul post originale](https://github.com/mastodon/mastodon/blob/main/app/lib/activitypub/parser/status_parser.rb). Se manca, il [controllo dei permessi](https://github.com/mastodon/mastodon/blob/main/app/models/concerns/status/interaction_policy_concern.rb) normalmente disabilita «Cita» per gli altri utenti. Il campo `quoteUrl` che OpenBook già invia indica quale post è stato citato e non esprime il permesso di citarlo.

### 1. Dichiarare citabile il post di Alice

In [NoteSerializer::forPost](../app/Federation/Serialization/NoteSerializer.php) aggiungere al post il seguente frammento, con le corrispondenti definizioni JSON-LD nel namespace `https://gotosocial.org/ns#`.

```json
{
  "interactionPolicy": {
    "canQuote": {
      "automaticApproval": ["https://www.w3.org/ns/activitystreams#Public"]
    }
  }
}
```

Usare la stessa regola nel dettaglio ActivityPub, nell'outbox e negli oggetti di Create e Update. Vale anche per i post storici alla successiva lettura. Nessuna rifederazione massiva. Le copie già memorizzate su Mastodon possono mantenere la vecchia regola finché il server remoto non rilegge il post.

Per pubblico si intende un post pubblicato da un autore locale, con `Post::VISIBILITY_PUBLIC` ed effettivamente accessibile al pubblico. Includere i post delle community pubbliche. Una community privata può avere post marcati `public` internamente, quindi verificare anche la visibilità della community. Escludere `unlisted`, solo follower, messaggi privati e copie di post remoti. Riutilizzare la stessa verifica quando arriva la richiesta e quando viene letta l'autorizzazione.

### 2. Rispondere automaticamente alla richiesta di Bob

La regola abilita il pulsante. Per completare la citazione [Mastodon richiede anche un'autorizzazione specifica](https://docs.joinmastodon.org/user/quote-posts/).

1. Ricevere una `QuoteRequest` firmata da Bob. Il campo `object` identifica il post locale di Alice e `instrument` il post di Bob che lo cita. [Mastodon può inviare quest'ultimo incorporato o per URI](https://github.com/mastodon/mastodon/blob/main/app/serializers/activitypub/quote_request_serializer.rb).
2. Verificare firma, origine degli identificativi, destinatario, autore e riferimento al post di Alice. Per eventuali letture remote usare il client federato protetto. Non pubblicare il contenuto di `instrument` nella timeline per effetto della richiesta.
3. Per una richiesta autentica e coerente, approvare se il post è ancora pubblico e l'interazione è consentita dai controlli esistenti su blocchi e sospensioni. Rispondere con `Reject` per un post non citabile quando il richiedente conosce già l'autore. Ignorare le richieste all'inbox condivisa che rivelerebbero l'autore di un post privato. Scartare richieste non autentiche. Ritentare gli errori transitori con i meccanismi esistenti.
4. Registrare l'autorizzazione e inviare a Bob un `Accept` firmato da Alice con la richiesta originale in `object` e l'URI dell'autorizzazione in `result`. Una riconsegna della stessa richiesta valida deve riutilizzare lo stesso URI. Nessuna notifica o condivisione aggiuntiva per il solo scambio di queste attività.

Integrare il nuovo tipo in [InboxActivityProcessor](../app/Federation/Inbox/InboxActivityProcessor.php). [CollectionFeatureFederation](../app/Federation/Collections/CollectionFeatureFederation.php) offre un precedente per richieste, risposte e revoche. Usare le code e lo scheduler esistenti. L'intervallo del cron può ritardare la conferma su Mastodon, che gestisce l'attesa nella propria interfaccia. Nessuna richiesta web di OpenBook deve restare aperta.

### 3. Rendere verificabile il consenso

Servire con GET ActivityPub un oggetto `QuoteAuthorization` stabile sull'istanza di Alice. Esempio dei campi, con URI illustrativi.

```json
{
  "id": "https://alice.example/quote-authorizations/019b22d1-8101-7919-9d6c-758e751a9ad3",
  "type": "QuoteAuthorization",
  "attributedTo": "https://alice.example/users/alice",
  "interactionTarget": "https://alice.example/posts/42",
  "interactingObject": "https://bob.example/posts/97"
}
```

Usare gli ID ActivityPub canonici. Definire nel contesto JSON-LD `QuoteRequest` e `QuoteAuthorization` sotto `https://w3id.org/fep/044f#`, e i due riferimenti all'interazione sotto `https://gotosocial.org/ns#`. Il documento contiene solo riferimenti. Una terza istanza deve poter [verificare la coppia esatta di post e l'autore originale](https://github.com/mastodon/mastodon/blob/main/app/services/activitypub/verify_quote_service.rb).

Conservare solo le autorizzazioni emesse in `quote_authorizations`. L'inbox usa una chiave di lunghezza fissa per attore e ID di richiesta, mantenendo nel payload il riferimento originale per la risposta. L'indice univoco sul digest SHA-256 della richiesta consente di confrontare URI lunghi senza dipendere dalla collation del database. Verificare anche la corrispondenza esatta dell'URI. Bastano un identificativo stabile, il post locale, l'attore e l'URI del post citante, l'ID della richiesta e l'eventuale revoca. Non richiedere che il post remoto esista già nel database. Garantire unicità anche con consegne concorrenti e impedire il riuso dello stesso ID per un'altra coppia. Nessuno stato di pubblicazione aggiuntivo sui post.

Se l'originale viene cancellato o perde la visibilità pubblica, interrompere subito la lettura del permesso, invalidarlo e inviare a Bob il `Delete` dell'autorizzazione. Conservare i riferimenti necessari prima della cancellazione del post. Una vecchia richiesta o una consegna ritardata non deve riattivare un permesso revocato.

## Visualizzazione delle citazioni ricevute

All’importazione e all’aggiornamento, `ObjectResolver` cerca l’originale per
ID locale o URI remoto. Se manca in cache, si usa il recupero remoto già
previsto. Solo quando l’originale è citabile si salva il riferimento e si
rimuove dal testo la riga automatica `RE:` iniziale o finale che punta
all’originale. Così il web mostra una sola scheda e le REST restituiscono
il testo ripulito. Se l’originale è irraggiungibile o riservato, resta il
testo ricevuto con il link.

## Piano in tre sprint

| Sprint | Consegna | Verifiche |
| --- | --- | --- |
| 1. Regola e autorizzazione | Regola comune di visibilità, persistenza minima, serializzazione e GET di QuoteAuthorization. | Post pubblici e riservati, community private, URI canonici, duplicati concorrenti e permessi non più validi. Verificare migrazione su SQLite e MySQL/MariaDB e piani delle query pertinenti. |
| 2. Inbox e risposte | Gestire QuoteRequest, Accept e Reject in risposta, consegne ripetute e revoche automatiche. | Richieste Mastodon incorporate e per URI, firmatario errato, blocchi, cancellazione prima della consegna e retry. Nessun effetto su follow, collezioni o conteggi. |
| 3. Attivazione e collaudo | Esporre canQuote solo quando il server sa rispondere. Aggiornare documentazione IT/EN e changelog. | Test di dettaglio, outbox, Create e Update. Suite completa e prova reale da Mastodon con un nuovo post pubblico, un post riservato e verifica del permesso da una terza istanza. Controllare che il compositore OpenBook resti invariato. |

Il collaudo è concluso quando Mastodon consente di citare un post pubblico di OpenBook e mostra la citazione approvata dopo lo scambio federato. La sola attivazione del pulsante non basta.
