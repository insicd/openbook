# Collezioni di post in OpenBook

Analisi di prodotto e interoperabilità · 28 novembre 2026 · OpenBook `main` (`1b7466d`)

## 1. Sprint 1 — requisiti concordati

- Sotto ogni post leggibile da un utente autenticato compare un'icona
  Salva. Il menu elenca le sue collezioni e permette di crearne una e
  salvarvi subito il post.
- Una collezione ha nome, proprietario e visibilità pubblica o privata.
  La creazione parte da privata. Lo stesso post può stare in più
  collezioni e il salvataggio ripetuto è idempotente.
- Il tab Collezioni del profilo si trova dopo Foto e video e prima
  di Eventi. Il proprietario vede tutte le proprie collezioni, gli
  altri solo le pubbliche. Aprire direttamente una privata richiede
  di esserne il proprietario.
- Il dettaglio contiene il nome, la tendina Pubblica/Privata in alto
  a destra per il proprietario e le card dei post salvati. La lista
  riusa la paginazione e le card esistenti.
- Il proprietario legge tutti i post salvati con i normali filtri
  OpenBook di visibilità, indipendentemente da canCollect.
- Gli altri leggono solo i post pubblici consentiti dall'autore.
  La decisione concordata per canCollect assente è consentire la
  visualizzazione se il post è pubblico e manca un divieto.
  Si rispettano anche i blocchi e la visibilità delle community.
- Si possono salvare post propri e altrui, locali e federati.
  Si riusano gli oggetti Post già presenti e i permessi esistenti.
- Il primo sprint riguarda la funzionalità Web. La pubblicazione
  ActivityPub delle collezioni, REST e il supporto agli starter pack
  restano evoluzioni successive.

La preferenza remota canCollect viene conservata sul profilo autore,
usando il resolver Actor esistente. Pubblico consente la raccolta,
followers richiede che il curatore segua l'autore con follow accettato,
un divieto la esclude dalle viste degli altri. La preferenza assente
permette la visualizzazione pubblica. Un cambio di preferenza si
applica ai post già salvati alla successiva lettura.

Il dettaglio si ordina per ultimo salvataggio. Nome e cambio visibilità
sono le sole configurazioni dello sprint. Il menu permette di
riconoscere i post già salvati. Non servono nuovi percorsi di fetch
durante la lettura delle collezioni.

## 2. Cosa contengono le collezioni degli altri software

| Funzione | Cosa c'è dentro | Conseguenza per OpenBook |
| --- | --- | --- |
| **Mastodon 4.6 · Collections** | Raccolte curate di **account consigliati**. Nel codice gli elementi puntano ad actor, con `FeatureAuthorization` rilasciata dal profilo raccomandato. Il limite locale è 25 elementi per raccolta. L'Actor pubblica `featuredCollections`. [Guida Mastodon][masto-guide], [modello][masto-model], [serializer degli elementi][masto-item]. | È il formato degli starter pack di profili. Il resolver della v4.6.0 riconosce `FeaturedCollection` con la semantica degli account consigliati. Una raccolta di post dichiarata con quel tipo verrebbe offerta a un consumer che si aspetta altri oggetti. |
| **Mastodon · Post fissati** | La vecchia proprietà `featured` dell'Actor elenca i **post fissati dall'autore**. Il validatore richiede che il post appartenga a chi lo fissa ed esclude boost e post diretti. [Specifica Mastodon][masto-pins], [validatore][masto-pin-validator]. | È il flusso già supportato da OpenBook. Serve a mettere in evidenza i propri contenuti sul profilo. |
| **Mastodon · Segnalibri** | Post salvati dall'utente, anche altrui, consultabili con il suo token. L'API espone i segnalibri dell'account autenticato. [API segnalibri][masto-bookmarks]. | È il parallelo più vicino al gesto «Salva», con accesso personale. |
| **Pixelfed · Album di post** | Foto e video. Nei tag v0.14.3 e v0.15.2 il flusso d'inserimento accetta i post propri pubblici o non elencati. Nel ramo `dev` verificato (`731df7a`), la nuova API ammette anche foto e video **pubblici di altri**, locali o remoti, soggetti alla policy `interactionPolicy.canCollect`, ai blocchi e all'eventuale rimozione da parte dell'autore. [Controller v0.15.2][pix-legacy], [API aggiornata][pix-api], [policy e controlli][pix-collect]. | I post altrui hanno già un precedente nel caso più simile a quello OpenBook. La policy `canCollect` viaggia nel documento Actor. Nel codice esaminato gli album sono risorse Web/API Pixelfed, anche quando contengono post federati. [Serializer Pixelfed][pix-actor], [API delle collezioni][pix-api]. |
| **Pixelfed · Consenso alle raccolte di profili** | Pixelfed accetta `FeatureRequest` per i propri utenti, pubblica `canFeature` e può emettere o revocare una `FeatureAuthorization`. [Supporto Pixelfed][pix-feature]. | È il lato del profilo inserito in una raccolta di account, per esempio su Mastodon. È una policy distinta da `canCollect`. |

**Riferire i post altrui è compatibile con ActivityStreams.** Una
`OrderedCollection` può contenere riferimenti a oggetti e link, anche
di altre origini. Il curatore possiede la raccolta e le sue voci; l'autore
conserva paternità, visibilità e controllo del post. L'eventuale
`Add` ha come `target` la collezione del curatore e come `object`
l'URI del post. [ActivityStreams, Collection][as-collection],
[ActivityPub, Add][ap-add].

Il vincolo pratico è l'interoperabilità del **tipo di raccolta**. I
consumer sono costruiti per le proprie funzioni. In Mastodon v4.6.0 la
risoluzione dei link riconosce `FeaturedCollection` come raccolta di
account. Una generica `OrderedCollection` di post può essere letta da
un software che la supporta esplicitamente, mentre la pagina Web della
collezione resta consultabile dal browser. Dichiarare la collezione come
`featured` farebbe scattare le assunzioni sui pin. Dichiararla come
`featuredCollections` farebbe scattare quelle sulle raccomandazioni di
profili. [Resolver Mastodon][masto-resolver], [serializzazione dei profili consigliati][masto-item],
[comportamento OpenBook sui pin][ob-pins].

## 3. Visibilità dei post salvati

**Collezione privata.** Il proprietario può salvare qualsiasi contenuto
che può vedere, proprio o altrui. `canCollect` non condiziona il
salvataggio personale. Il riferimento conserva l'identità dell'originale
e la lettura continua ad applicare i permessi del proprietario. Se perde
l'accesso, il salvataggio può restare come elemento non disponibile.
Il riferimento ai messaggi delle conversazioni va raccordato alle
rispettive entità e autorizzazioni quando si definirà il modello.

**Collezione pubblica.** Può elencare gli URI dei post salvati anche
quando alcuni lettori non possono aprirli. L'accesso al contenuto
segue le autorizzazioni del post originale. `canCollect`, quando
dichiarato, si applica alla raccolta pubblica secondo le volontà
dell'autore. Per gli actor che non dichiarano
la proprietà si permette la visualizzazione pubblica. Anche il passaggio da privata a
pubblica deve applicare questa policy agli elementi già salvati.

### URL nell'OrderedCollection

ActivityStreams consente sia oggetti incorporati sia riferimenti URI.
Per OpenBook scegliamo **soli URI canonici in `orderedItems`**, con
nome e autore della collezione nei metadati. Il contenuto del post e i
suoi allegati si recuperano separatamente.
[ActivityStreams, Collection][as-collection].

Il server dell'originale decide se rispondere al recupero di quell'URI.
La lista può mostrare il riferimento anche a chi non può aprire il post.
Questo comportamento è ammesso nel progetto.

Quando OpenBook mostra la pagina della collezione, applica i permessi
del lettore prima di rendere una card dalla copia locale. Per un post
inaccessibile mostra soltanto il riferimento, senza testo, foto o
anteprime dell'originale. Anche la copertina usa contenuti accessibili
al lettore. Conteggio e paginazione possono includere i riferimenti
presenti nell'elenco.

Le autorizzazioni si rivalutano in lettura e quando OpenBook riceve
modifiche, cancellazioni o blocchi. Per i post remoti il risultato
dipende anche dagli aggiornamenti ricevuti dall'origine. Il ritiro
della pubblicazione di una collezione ferma l'accesso locale pubblico;
le copie già lette da altri server dipendono dal loro aggiornamento.
[Visibilità post OpenBook][ob-visibility], [ActivityPub, Delete][ap-delete].

## 4. Evoluzione ActivityPub successiva allo sprint 1

**Pubblica.** Esporre un URI stabile con risposta HTML per il browser e
`application/activity+json` per ActivityPub, come facciamo per i post.
La rappresentazione proposta è una `OrderedCollection`, con curatore
in `attributedTo`, nome e `orderedItems` di URI canonici dei post.
Ordine e paginazione sono del curatore; contenuto e autore restano nel
post originale. Il profilo Web elenca le collezioni disponibili. Per
la scoperta ActivityPub, `streams` permette di indicare raccolte
supplementari dell'Actor; è un candidato per l'indice delle raccolte
pubbliche, con supporto dei consumer da verificare. Un normale post
con il link alla pagina permette la condivisione anche su client che
ignorano quell'indice. [ActivityStreams][as-collection],
[ActivityPub, Actor e streams][ap-streams], [negoziazione dei post OpenBook][ob-post-controller].

**Privata.** L'accesso passa dalla sessione OpenBook del proprietario,
o in futuro dalla sua API autenticata. Indici federati, attività
inviate ai peer, anteprime e ricerche pubbliche restano fuori dalla
superficie di lettura. La stessa decisione vale per nomi e contatori
delle collezioni.

La prima versione comprende le due visibilità sul profilo OpenBook e
la lettura ActivityPub delle collezioni pubbliche. La consegna di
`Add` e `Remove` ai peer è una scelta successiva, utile se c'è un
consumer che li usa e con destinatari coerenti con la visibilità.
La verifica di importazione, scoperta e rendering dentro Mastodon e
Pixelfed resta parte della prova di interoperabilità.

## 5. Riuso del codice e analisi precedenti

[PROFILE_IMPROVEMENTS](PROFILE_IMPROVEMENTS.md#decisioni-consolidate-per-i-subsprint-23-e-24)
documenta i pin remoti. `RemoteActorResolver` scopre `featured`;
`RemoteFeaturedPostsFetcher` legge fino a 3 documenti e 20 elementi,
con cache e invalidazione; `ActorFeaturedPostsQuery` riusa le card e i
controlli di visibilità. Il filtro sulla paternità è corretto per i pin.
Per le nuove collezioni va riusato il controllo di visibilità del post,
con il curatore autorizzato a gestire i riferimenti a post di altri
autori. [Fetcher dei pin][ob-pins], [query dei pin][ob-pins-query].

[TODO](TODO.md) segnala il costo dei fetch delle collection durante lo
scroll dei profili remoti. Le collezioni dell'utente OpenBook possono
partire da dati locali già a disposizione. Conviene caricare i
riferimenti con paginazione, utilizzare le relazioni delle card
esistenti e risolvere eventuali dati remoti con i servizi e la cache
disponibili. `RemoteOutboxFetcher` e il fallback Atom di Pixelfed
recuperano contenuti recenti; l'ordine e l'appartenenza alle nuove
collezioni sono dati del curatore su OpenBook. Nella ricognizione
di `main` non è emersa una funzione di segnalibri esistente da
estendere. [Outbox][ob-outbox], [fallback Pixelfed][ob-atom].

Il modello minimo ha una collezione con proprietario, nome, visibilità
e URI stabile e una relazione verso ciascun post salvato, univoca
all'interno della collezione. Lo stesso post può stare in più collezioni.
Il comando di salvataggio verifica che l'utente possa leggere l'originale;
la modifica della collezione verifica l'ownership del curatore. I file
multimediali e i contenuti del post si riusano tramite la relazione
esistente. L'ordinamento iniziale può seguire l'ultimo salvataggio.

Da provare quando si passa all'implementazione: proprietario, follower
accettato, follow pendente, estraneo e anonimo sulle due visibilità
e anche sugli URL diretti; post altrui locale e remoto, post riservato,
community privata, cancellazione e cambio di audience; rimozione dalla
raccolta e salvataggio ripetuto; coerenza fra indice, dettaglio, conteggi
e anteprime; risposta ActivityPub pubblica e prova empirica di cosa
Mastodon e Pixelfed fanno quando ricevono il link.

La ricognizione precedente sullo stesso `main` ha ottenuto **39 test
mirati e 162 asserzioni** su collection esistenti, pin, follower e
outbox. Le nuove scelte sono analisi e restano da verificare con test
del comportamento descritto sopra.

[as-collection]: https://www.w3.org/TR/activitystreams-vocabulary/#dfn-collection
[ap-streams]: https://www.w3.org/TR/activitypub/#actor-objects
[ap-add]: https://www.w3.org/TR/activitypub/#add-activity-inbox
[ap-delete]: https://www.w3.org/TR/activitypub/#delete-activity-inbox
[masto-guide]: https://docs.joinmastodon.org/client/collections/
[masto-model]: https://github.com/mastodon/mastodon/blob/v4.6.0/app/models/collection.rb
[masto-item]: https://github.com/mastodon/mastodon/blob/v4.6.0/app/serializers/activitypub/featured_item_serializer.rb
[masto-pins]: https://docs.joinmastodon.org/spec/activitypub/#featured
[masto-pin-validator]: https://github.com/mastodon/mastodon/blob/v4.6.0/app/validators/status_pin_validator.rb
[masto-bookmarks]: https://docs.joinmastodon.org/methods/bookmarks/
[masto-resolver]: https://github.com/mastodon/mastodon/blob/v4.6.0/app/services/resolve_url_service.rb
[pix-legacy]: https://github.com/pixelfed/pixelfed/blob/v0.15.2/app/Http/Controllers/CollectionController.php
[pix-api]: https://developers.pixelfed.org/api/collections
[pix-collect]: https://github.com/pixelfed/pixelfed/blob/731df7a2538972e8121baa1bf8083960cf7d981d/app/Services/CollectionService.php
[pix-actor]: https://github.com/pixelfed/pixelfed/blob/731df7a2538972e8121baa1bf8083960cf7d981d/app/Transformer/ActivityPub/ProfileTransformer.php
[pix-feature]: https://github.com/pixelfed/pixelfed/blob/v0.15.2/app/Services/FeaturedCollectionService.php
[ob-visibility]: ../app/Domain/Posts/Post.php#L320
[ob-post-controller]: ../app/Http/Controllers/PostController.php#L168
[ob-fetch-signer]: ../app/Federation/Fetch/FederationFetchSigner.php
[ob-pins]: ../app/Federation/Outbox/RemoteFeaturedPostsFetcher.php
[ob-pins-query]: ../app/Application/Queries/ActorFeaturedPostsQuery.php
[ob-outbox]: ../app/Federation/Outbox/RemoteOutboxFetcher.php
[ob-atom]: ../app/Federation/Outbox/RemoteAtomFeedBackfill.php
