# Collezioni in OpenBook

Analisi di prodotto e interoperabilità · 28 novembre 2026 · OpenBook `main` (`1b7466d`)

## 1. Sprint 1 — requisiti concordati

- Sotto ogni post leggibile da un utente autenticato compare un'icona
  Salva. Il menu elenca le sue collezioni e permette di crearne una e
  salvarvi subito il post. Una voce con spunta è cliccabile per rimuoverlo
  dalla singola collezione; il segnalibro si spegne quando non è più salvato
  in nessuna collezione propria.
- Una collezione ha nome, proprietario, descrizione facoltativa con supporto
  Markdown (massimo 2.000 caratteri) e visibilità pubblica o privata.
  La creazione parte da privata. Lo stesso post può stare in più
  collezioni e il salvataggio ripetuto è idempotente.
- Il tab Collezioni del profilo si trova dopo Foto e video e prima
  di Eventi. Il proprietario vede tutte le proprie collezioni, gli
  altri solo le pubbliche. Aprire direttamente una privata richiede
  di esserne il proprietario.
- Il dettaglio resta dentro la pagina del profilo, con intestazione e
  tab Collezioni attivo; la bio e i campi aggiuntivi compaiono solo nel
  tab Post. Contiene il nome, la descrizione facoltativa, la tendina
  Pubblica/Privata in alto a destra per il proprietario, con salvataggio
  al cambio, e le card dei post salvati. La lista riusa la paginazione
  e le card esistenti.
- Il proprietario legge tutti i post salvati con i normali filtri
  OpenBook di visibilità, indipendentemente da canCollect.
- Gli altri leggono solo i post pubblici consentiti dall'autore.
  La decisione concordata per canCollect assente è consentire la
  visualizzazione se il post è pubblico e manca un divieto.
  Si riusano i filtri esistenti, inclusa la visibilità delle community.
- Si possono salvare post propri e altrui, locali e federati.
  Si riusano gli oggetti Post già presenti e i permessi esistenti. I messaggi
  delle conversazioni restano fuori dalle collezioni, come dalle timeline.
- Il primo sprint riguarda la creazione e la gestione sul sito. La pubblicazione
  ActivityPub, la gestione delle collezioni via REST e il supporto agli starter pack
  restano evoluzioni successive.

La preferenza remota canCollect viene conservata sul profilo autore,
usando il resolver Actor esistente. Pubblico consente la raccolta,
followers richiede che il curatore segua l'autore con follow accettato,
un divieto la esclude dalle viste degli altri. La preferenza assente
permette la visualizzazione pubblica. Un cambio di preferenza si
applica ai post già salvati alla successiva lettura.

Il dettaglio delle raccolte locali si ordina per ultimo salvataggio. Nome,
descrizione e visibilità compaiono nell’elenco. La descrizione si mostra
sotto il nome anche nel dettaglio. Solo il proprietario può sostituire il testo
con il campo di modifica nella stessa posizione, poi salvare o annullare.
Usa lo stesso renderer della bio per Markdown, citazioni a blocco, hashtag e
menzioni. Il renderer rimuove l’HTML grezzo. La descrizione si può svuotare e
segue la visibilità della raccolta. Una futura rappresentazione
ActivityStreams potrà esporla come `summary` (proprietà standard di Object,
ereditata da Collection e OrderedCollection). Il menu permette di
riconoscere i post già salvati. Il segnalibro si accende se il post compare
in almeno una propria collezione. Il calcolo in batch è condiviso con gli
altri stati del post e alimenta anche `postMyInteractions.postBookmarked`
nella rappresentazione REST.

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

L'esposizione ActivityPub delle collezioni pubbliche è un'evoluzione delle
due visibilità già implementate sul sito. La consegna di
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
e una relazione verso ciascun post salvato, univoca
all'interno della collezione. Lo stesso post può stare in più collezioni.
Il comando di salvataggio verifica che l'utente possa leggere l'originale;
la modifica della collezione verifica l'ownership del curatore. I file
multimediali e i contenuti del post si riusano tramite la relazione
esistente. L'ordinamento iniziale può seguire l'ultimo salvataggio.

## 6. Implementazione del primo sprint

`collections` contiene proprietario, nome, descrizione e visibilità.
`collection_posts` collega i post esistenti e `collection_actors` collega
profili esistenti. Il modello `Collection` resta indipendente dal tipo di
contenuto. Una futura relazione `collection_events` potrà collegare gli eventi.

Il menu dei tre puntini dei profili apre lo stesso selettore usato per i
post. La spunta indica presenza nella singola raccolta e consente di annullare
il salvataggio. Il segnalibro evidenzia la presenza in almeno una raccolta.
Nel dettaglio i profili appaiono sopra i post, con le schede di Mondo e lo
stato del follow del visitatore. “Segui” avvia il follow abituale. “Segui già”
e “Richiesta inviata” mostrano lo stato esistente.

Sono ammessi profili attivi locali e remoti, compresi feed e community
pubbliche. Le community private e i profili sospesi sono esclusi anche se
un collegamento rimane salvato. La visibilità dell’istanza continua ad
applicarsi ai visitatori anonimi. L’elenco carica in gruppo i dati dei
profili e i follow del visitatore, ordinando per data di salvataggio.

`CollectionManager` centralizza creazione, salvataggio e rimozione. I
controller dei profili condividono l’ordinamento e le regole di visibilità. Le card e lo
scorrimento sono quelli già presenti. Il menu viene caricato all’apertura,
così il feed non esegue query aggiuntive per ogni icona Salva.

I test mirati coprono creazione, salvataggio ripetuto, ownership, accesso
anonimo, collezioni private e pubbliche, post non pubblici, community private,
messaggi delle conversazioni, cambi di audience, cancellazione, paginazione
e aggiornamento di canCollect.
La descrizione ha test per autorizzazione, cancellazione del testo, limite
di lunghezza, rendering Markdown, filtraggio HTML e aggiornamenti indipendenti
della visibilità.
Le preferenze follower sono riferite al curatore, con follow accettato.

Le migrazioni definiscono `collections` e le due relazioni. I timestamp sono
in fondo alle tabelle. EXPLAIN, con 500 post salvati e
collezioni di più proprietari, usa l’indice `collections_actor_id_name_id_index`
per elenco e menu e `collection_posts_order` per i post del proprietario e
del visitatore connesso. Per il visitatore anonimo MySQL legge gli elementi tramite la
chiave della collezione e ordina dopo i filtri di visibilità e consenso.
Il segnalibro usa l’indice per post sugli elementi e la chiave primaria
per verificare il proprietario. I dati di EXPLAIN vengono creati in
transazione e annullati. Per i profili la timeline usa l’indice
`collection_actors_order`, mentre menu e indicatore usano la chiave primaria
della relazione e l’indice delle raccolte per proprietario.

## 7. Importazione delle raccolte di profili Mastodon

Il tab Collezioni dei profili remoti legge l’indice `featuredCollections`
dichiarato dall’actor. È distinto da `featured`, l’elenco dei post fissati.
`OrderedCollection` è il contenitore ordinato generico di ActivityStreams.
`FeaturedCollection` è il tipo specializzato del FEP-7aa9 che Mastodon usa
per le raccomandazioni. I profili sono gli URI `featuredObject` delle voci
`FeaturedItem`. Per esempio, l’indice di Filippo su mastodon.uno espone
«Voci di Donne» con 25 voci e la descrizione in `summaryMap.it`.
[Indice di Filippo][masto-live-collections], [FEP-7aa9][fep-7aa9].

Decisione di perimetro deliberata. OpenBook riproduce le raccolte elencate
pubblicamente dal curatore. La responsabilità di decidere chi pubblicare
resta a chi pubblica la raccolta. L’importatore legge i profili dichiarati,
senza inviare richieste di consenso né interrogare `featureAuthorization`
o `canFeature`. Il FEP-7aa9 prescrive invece di verificare le autorizzazioni
anche in lettura, quindi questo import non ne implementa integralmente la
semantica. Restano le regole di visibilità e moderazione di OpenBook.

Il tab Collezioni aggiorna l’indice pubblico a richiesta con cache di 24 ore
per actor, anche quando è vuoto. Timeline, follower e post fissati si
aggiornano dalle altre pagine del profilo. Aprire una raccolta aggiorna i membri con una
propria cache di 24 ore. Si riusano `collections`, `collection_actors` e il
resolver degli actor. Quando il documento contiene già l’URI canonico,
si risolve quello direttamente, anche per gli URI numerici che non
contengono uno username. Il dettaglio riusa i profili già noti e risolve
quelli mancanti durante l'apertura della raccolta. Conserva l’ordine del
curatore e riusa le schede profilo e lo stato del follow del visitatore.
L’indice si legge fino a 10 pagine e 50 collezioni. Il documento di
dettaglio segue il limite generale di dimensione delle risposte remote.

## 8. Esposizione ActivityPub delle raccolte OpenBook

Per provare il percorso inverso, gli actor Person locali pubblicano
`featuredCollections`, un indice paginato delle proprie raccolte pubbliche
che contengono profili o post pubblicabili. L’URL del dettaglio serve sia
la pagina Web sia il documento `FeaturedCollection`, tramite l’header
`Accept`. Le voci seguono l’ordine di ciascun gruppo nella pagina Web e
rimandano agli URI ActivityPub originali. I riferimenti ai post sono
`FeaturedItem` con `featuredObject` uguale all’URI canonico del post.
Si riusano le regole del visitatore anonimo per visibilità e `canCollect`.
Una raccolta composta soltanto da post pubblicabili compare nell’indice.

La prima prova in lettura usava le regole OpenBook di visibilità dei profili.
Le voci erano `FeaturedItem` privi di `FeatureAuthorization`. Il sorgente
Mastodon separa l’importazione della raccolta dalla verifica del singolo
membro, quindi la scoperta del titolo e la visibilità dei profili vanno
verificate indipendentemente. [FEP-7aa9][fep-7aa9].

Nella prova isolata con Mastodon 4.7.6, i servizi Actor, indice e raccolta
hanno elaborato risposte HTTP catturate dai controller OpenBook. Mastodon
ha seguito `featuredCollections`, importato il titolo e registrato il
totale dichiarato di due profili. Il suo importatore ha conservato zero
voci. Il documento include esplicitamente `sensitive: false`, richiesto
dal modello delle collezioni in quella versione.

## 9. Richieste di inclusione federate

Per i profili che dichiarano `interactionPolicy.canFeature`, la pubblicazione
o l’aggiunta a una raccolta pubblica accoda una richiesta. Applichiamo lo
stesso flusso quando il supporto è ancora sconosciuto. La raccolta è disponibile
sul suo URI prima della consegna. Ogni risposta viene correlata per URI della
richiesta e actor autenticato, prima del fallback dei follow. Il documento
federato mostra i profili autorizzati con il rispettivo `featureAuthorization`.
Le attività `Add` e `Remove` propagano le modifiche ai follower e al
profilo coinvolto. L’indice sull’actor resta il punto di scoperta.

Se il documento di un actor remoto è stato acquisito e non dichiara
`canFeature`, OpenBook può pubblicare un riferimento al profilo senza
richiesta di consenso. Il normale fetch dell’actor verifica l’assenza della
policy anche per i profili già in cache. Una dichiarazione esplicita prevale
sulle altre rappresentazioni e un valore illeggibile lascia il supporto
sconosciuto. Un `Update` ricevuto in inbox può
contenere solo parte del documento. I rifiuti e le revoche già registrati
per quella raccolta hanno precedenza. Le modifiche a questi riferimenti aggiornano
la raccolta con `Update`. I riferimenti sono un’estensione OpenBook del FEP-7aa9
e l’importatore OpenBook legge già queste voci.
Mastodon richiede un’autorizzazione per mostrare il profilo nella raccolta,
come previsto dal FEP-7aa9.

Per le richieste in ingresso, la preferenza «Includi il mio account nei
suggerimenti e nelle ricerche» decide l’approvazione automatica. OpenBook
pubblica la stessa regola come `interactionPolicy.canFeature`. Il
destinatario riceve una notifica con curatore, raccolta ed esito in entrambi
i casi. Disattivare la preferenza ritira le autorizzazioni rilasciate.
Mastodon 4.7.6 omette `actor` nelle `FeatureRequest`. Per questa attività
OpenBook risale al mittente dalla firma HTTP diretta e verifica che la
raccolta all’URI dichiarato appartenga all’actor autenticato.
Mastodon 4.7.6 può riusare lo stesso ID per più `Reject` dello stesso
profilo. In quel caso la deduplicazione considera anche la richiesta a cui
si risponde. Nella prova isolata, Mastodon ha prodotto un `Accept` e un
`Reject` per due profili di prova. OpenBook ha elaborato entrambe le
risposte e Mastodon ha registrato il profilo approvato al successivo `Add`.
Nel verso opposto, OpenBook ha ricevuto in inbox una richiesta generata
dal worker Mastodon, ha pubblicato l’autorizzazione e ha notificato il
profilo locale. Mastodon ha registrato la risposta di OpenBook.

Gli `Add` e `Remove` di Mastodon 4.7.6 omettono l’ID dell’attività.
OpenBook accetta questa forma con `target` e `object` identificabili e
firma HTTP diretta del curatore. La ricevuta usa un identificatore interno
derivato da mittente, corpo e data della firma HTTP. La data permette di
elaborare una successiva aggiunta identica dopo una rimozione. Le attività
con ID mantengono la normale deduplicazione per ID. Le modifiche invalidano
indice e membri della raccolta remota già conosciuta, per rileggerli alla
visita successiva. Si mantiene la cache di 24 ore come recupero periodico.
La descrizione di una raccolta pubblica genera un `Update` ai follower e
ai profili salvati. Alla consegna, il documento viene ricostruito dallo
stato corrente e firmato di nuovo se è cambiato. Gli `Update` e `Delete`
di raccolte remote note usano la stessa invalidazione. Nome, descrizione
e membri della copia locale vengono aggiornati solo da una lettura HTTP
del documento canonico. Una rilettura in corso scarta il risultato
se nel frattempo l’inbox ha invalidato la cache.

Il primo post pubblicabile annuncia la raccolta con un `Add` all’indice.
Le modifiche successive alle voci dei post inviano un `Update`. Rimuovere
l'ultima voce pubblicabile toglie la raccolta dall'indice. In lettura, il
destinatario risolve gli URI mancanti durante il refresh del dettaglio e
distingue i profili dai post usando i documenti recuperati all’origine.
Le richieste remote si completano prima della transazione che associa le
voci alla raccolta. Se il tempo per iniziare altri recuperi è esaurito e
il refresh ha aggiunto delle voci, una visita dopo un minuto può proseguire.
La migrazione invalida le copie remote già in cache, così una raccolta
importata parzialmente dal vecchio flusso viene riletta all'apertura.
Si riusano `collection_posts` per mantenere l’ordine dei riferimenti e il
normale renderer dei post.
Per i post riservati alle raccolte dei follower, il destinatario può usare
la decisione del server autore quando quest’ultimo pubblica anche la
raccolta. Negli altri casi verifica il follow nella propria cache.

[as-collection]: https://www.w3.org/TR/activitystreams-vocabulary/#dfn-collection
[ap-streams]: https://www.w3.org/TR/activitypub/#actor-objects
[ap-add]: https://www.w3.org/TR/activitypub/#add-activity-inbox
[ap-delete]: https://www.w3.org/TR/activitypub/#delete-activity-inbox
[masto-guide]: https://docs.joinmastodon.org/client/collections/
[masto-live-collections]: https://mastodon.uno/ap/users/1/featured_collections?page=1
[fep-7aa9]: https://fediverse.codeberg.page/fep/fep/7aa9/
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
