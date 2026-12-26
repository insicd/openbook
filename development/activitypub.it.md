> [Sviluppo](README.it.md) · [English](activitypub.md)

# Interoperabilità ActivityPub

## Hashtag federati

Openbook invia gli hashtag come link nel contenuto e come elementi strutturati
in `tag`. Il contesto JSON-LD di post, sondaggi ed eventi dichiara il tipo
`Hashtag` quando è presente. Così Mastodon può associare i post alle timeline
dei tag dopo aver elaborato un'attività firmata.

## Segnalazioni federate e rollback

Applicare `php artisan migrate` prima di usare la funzionalità. Le quattro
migration `2026_10_23_000000`–`000003` estendono dati e motivazione, aggiungono
riferimenti/ricevute e indici di elenco e conservazione. Non servono worker
permanenti o nuovi servizi. Il rollback della prima migration elimina casi
federati e ricevute, perché lo schema precedente richiede un segnalante locale;
il rollback della motivazione da LONGTEXT a TEXT richiede testi compatibili
con la capacità di TEXT, altrimenti MySQL/MariaDB in modalità strict lo rifiuta.
Il solo rollback dell’indice di conservazione non elimina casi né ricevute.

## Contenuti e aggiornamenti

L’istanza riceve contenuti pertinenti: account seguiti, risposte a contenuti
conosciuti, menzioni locali e attività delle community. La visita di un profilo
o di un post può recuperare ulteriori contenuti. **Mondo** mostra i post
pubblici remoti già conosciuti, non tutti quelli esistenti nel Fediverso.

Modifiche ed eliminazioni vengono comunicate fra i server. I tempi di
aggiornamento dipendono dal cron e dalla disponibilità delle istanze coinvolte.
Un server remoto può applicare regole differenti sulla conservazione delle copie.
Gli avvisi sui contenuti e i permessi di lettura valgono anche per i post importati.

Quando una modifica arriva tramite un altro server, OpenBook può recuperare
dall’origine la versione più recente di un post pubblico o non elencato già noto.

OpenBook inoltra una risposta pubblica o non elencata ai
follower remoti dell’autore locale del post originale, comprese le risposte
annidate. Include anche i follower dell’autore del commento a cui si risponde,
quando è locale. L’attività originale deve contenere una Linked Data Signature
verificabile. Autore e destinatari
originali vengono conservati. Le modifiche e le cancellazioni firmate dei
commenti già inoltrati seguono lo stesso percorso. I thread e le community
private sono esclusi.

Le risposte indirizzano l’autore del post originale, l’autore del commento
a cui si risponde e le persone menzionate. Gli stessi destinatari compaiono
nell’audience ActivityPub e ricevono le consegne. Una modifica raggiunge anche
le menzioni rimosse dalla versione precedente. Il modulo web propone l’autore
e le menzioni del messaggio precedente, lasciando modificare il testo.
Le community private usano l’audience del gruppo e il destinatario diretto.

Il permalink ActivityPub di un post locale pubblico o non elencato espone i
totali correnti di Mi piace (`likes.totalItems`), commenti
(`replies.totalItems`) e condivisioni (`shares.totalItems`) noti all’istanza.
Il totale delle condivisioni include le citazioni, come nella pagina web.
La collezione `replies` rimanda alle pagine con gli URL dei commenti pubblicati,
incluse le risposte annidate, a partire dai più recenti. Le istanze che non
hanno ricevuto i commenti nell’inbox possono scaricarli dai rispettivi server
di origine e ricostruire il thread tramite `inReplyTo`.
Il totale dei commenti include le risposte annidate. L’aggiornamento dell’istanza
ricalcola i totali salvati dei post esistenti.

I video PeerTube importati possono mostrare la copertina e il pulsante Riproduci.
La riproduzione usa il server originale. Se quel server disabilita il player
incorporato, la copertina rimanda alla pagina del video.

Oltre ai normali post sono riconosciuti articoli, immagini, video, sondaggi ed
eventi compatibili. Il testo remoto viene reso in forma sicura, conservando link
e allegati supportati. La lingua dichiarata dall’autore compare vicino alla
data quando è disponibile; Openbook non deduce la lingua analizzando il testo.

Le immagini remote sono caricate dal server di origine. Se il file viene
rimosso o l’origine ne impedisce l’accesso, l’immagine può diventare indisponibile.
I contenuti di alcuni servizi dipendono dalle loro modalità di federazione:
per esempio Threads rende disponibili i post ricevuti dopo il follow quando
l’account ha abilitato la condivisione sul Fediverso.

## Citare da altre piattaforme un post di OpenBook

OpenBook dichiara in `interactionPolicy.canQuote` che approva automaticamente
le citazioni dei post locali pubblici, inclusi quelli delle community pubbliche.
Sono esclusi i post non elencati, quelli per i soli follower, i messaggi
diretti e i post delle community private.

Quando Mastodon invia una `QuoteRequest`, OpenBook verifica la richiesta e
risponde tramite le normali code di federazione. La conferma può richiedere
più cicli del cron. L'autorizzazione [FEP-044f](https://fep.swf.pub/fep/044f/fep-044f.html)
è verificabile su `GET /quote-authorizations/{id}` e riguarda una sola
citazione. Se il post viene eliminato o reso non pubblico, OpenBook ritira
l'autorizzazione e invia un `Delete` al server che ha richiesto la citazione.

I post già in cache su altri server possono richiedere un aggiornamento.

Quando importa una citazione, OpenBook mostra una sola scheda per l’originale
locale o remoto e rimuove la riga automatica `RE:` con il link corrispondente.
Se l’originale è riservato o non disponibile, il link resta nel testo.
Per rielaborare una citazione già importata, usare «Recupera aggiornamenti» sul post remoto.

## Citazioni da OpenBook

Dal web e dalle REST si possono citare i post pubblici e non elencati
al di fuori delle community private. Se l’originale diventa riservato o
non disponibile, OpenBook nasconde il post incorporato e omette il link
automatico e `quoteUrl` quando genera di nuovo la citazione per la federazione.
Le copie già consegnate possono conservare il link. Le condivisioni nei
messaggi privati mantengono i propri controlli di accesso.

## Formato degli allegati

OpenBook importa fino a 20 allegati supportati per ciascun post, commento,
evento o commento a un evento ricevuto dalla federazione. Il limite del
pannello si applica solo alle pubblicazioni locali. Ogni server destinatario
può applicare il proprio limite.

Per una foto HDR locale, OpenBook mantiene un solo allegato con `url`
stringa e `mediaType` pari a `image/jpeg`. Se è disponibile anche l’AVIF HDR
a piena risoluzione, lo indica in [schema:encoding](https://schema.org/encoding)
con il prefisso `schema` definito sull’allegato. La miniatura resta locale.
Il server destinatario può scegliere il JPEG Ultra HDR e perdere l’HDR se
lo ricodifica.

In ingresso OpenBook preferisce la codifica AVIF valida del JPEG. Per gli
array di Link della [bozza FEP-1311](https://fep.swf.pub/fep/1311/fep-1311.html#multiple-media-versions)
seleziona la risoluzione maggiore e, a parità di area, preferisce AVIF
per le foto. Se mancano tutte le dimensioni, preferisce comunque AVIF.
Il formato da solo non garantisce l’HDR. OpenBook salva solo l’URL e il
tipo del file scelto, senza scaricarlo. Web e REST usano quel file sia
in anteprima sia nel dettaglio. Se l’URL selezionato smette di funzionare,
OpenBook non ha una seconda copia da usare.

## Applicazione di origine

Quando disponibile, OpenBook include l’applicazione di origine nella proprietà
ActivityStreams `generator` del post (`Note` o `Question`). L’oggetto
`Application` può contenere `name`, `operatingSystem` e `softwareVersion`.
Nel contesto JSON-LD OpenBook associa gli ultimi due campi a
[operatingSystem](https://schema.org/operatingSystem) e
[softwareVersion](https://schema.org/softwareVersion).

L’applicazione dichiara i propri dati. **La versione è consultabile sui post
pubblici via ActivityPub**, anche se viene omessa nelle risposte REST.
I post per soli follower mantengono gli stessi destinatari. Commenti
e messaggi privati non includono il generatore.

OpenBook legge l’applicazione incorporata alla prima importazione del post.
Ignora i campi non validi senza scaricare i link alle applicazioni. Le
modifiche conservano i metadati originali. Altri server possono ignorarli.

## Condivisioni nei messaggi privati

OpenBook verifica le preferenze del destinatario locale prima di salvare
un messaggio privato o una sua modifica e prima di recuperare il contenuto
condiviso. Con «Solo i tuoi follower» la richiesta di follow deve essere
accettata. I messaggi ignorati non generano notifiche.

Se una modifica sostituisce il post condiviso con un `quoteUrl` che non
si riesce a risolvere, la vecchia anteprima scompare e il link presente
nel testo rimane leggibile.

Una risposta privata indirizzata a un’altra persona va nella chat con
il nuovo destinatario. Il destinatario esplicito ha la precedenza sulle
menzioni nel testo e sul messaggio padre. Un aggiornamento non può
spostare un messaggio esistente in un’altra conversazione o renderlo pubblico.

Quando condividi un post, un profilo, un evento o un hashtag in chat,
Openbook invia un riferimento in `attachment` insieme agli eventuali media.
Il messaggio include un link leggibile anche se non aggiungi testo.
Il link a un profilo remoto punta al server di origine. Puoi condividere
anche bot remoti, gruppi e feed senza aggiungerli alla conversazione.
Il link a un feed può mostrare la scheda su un’istanza che già lo conosce.
Per gli hashtag il link punta alla pagina del tag sul server del mittente.

In ricezione, Openbook riconosce post, profili ed eventi condivisi tramite
`attachment` o [FEP-e232](https://fep.swf.pub/fep/e232/fep-e232.html) in `tag`.
Un allegato esplicito di tipo `Hashtag`
apre la pagina locale del tag. Openbook usa il nome senza interrogare il
link remoto né seguire il tag. Un hashtag nel testo o nel solo campo `tag`
non genera una scheda. Se il database locale trova un nome diverso,
ad esempio `#café` per `#cafe`, Openbook conserva testo e link originali
senza allegare l’altro hashtag.

Openbook mostra al massimo una scheda per messaggio. Riferimenti coincidenti
producono una sola scheda. Se sono discordanti, il testo e i link restano
intatti. Per un post, profilo o evento sconosciuto, Openbook prova a
recuperarlo dall’origine. La condivisione non modifica i permessi di lettura.
Altri software possono mostrare soltanto il link.

## Collezioni pubbliche

Un actor Openbook annuncia le proprie collezioni pubbliche tramite
`featuredCollections`. Il link apre la pagina Web nel browser e restituisce
una `FeaturedCollection` quando il client richiede ActivityPub. Le raccolte
possono includere riferimenti a profili e a post pubblici che
l’autore originale consente al curatore di raccogliere. Quando apri una
raccolta remota da aggiornare, Openbook recupera durante la richiesta
anche i profili e i post ancora sconosciuti. Se il recupero richiede più
tempo, la pagina mostra le voci disponibili e una visita successiva può
completare la raccolta. Rendere privata una raccolta chiude il suo endpoint
ActivityPub.

I peer scoprono le raccolte leggendo l’indice sull’actor. Quando un profilo
remoto dichiara `canFeature`, Openbook gli invia una `FeatureRequest` e lo
include dopo l’approvazione, con la sua autorizzazione. Le attività `Add` e
`Remove` comunicano queste modifiche ai follower e al profilo coinvolto.
Se il profilo recuperato non dichiara `canFeature`, Openbook può includerlo
come riferimento pubblico. È un’estensione Openbook del FEP-7aa9.
Le altre istanze Openbook possono visualizzarlo.
Mastodon richiede un’autorizzazione per mostrare il profilo. Un rifiuto o una
revoca prevalgono su questa regola per la stessa raccolta.
Le modifiche ai riferimenti pubblici, ai post salvati o alla descrizione
possono inviare un `Update`. Le modifiche ricevute invalidano la copia in
cache, così aprire la raccolta la rilegge subito.
La rilettura alla scadenza della cache recupera anche gli aggiornamenti
persi durante la consegna.

Per gli account Openbook, **Mostra il mio profilo nelle ricerche, nei suggerimenti e nelle collezioni** controlla anche l’approvazione automatica delle richieste di
inclusione. L’account riceve una notifica in entrambi i casi. Disattivare
l’impostazione revoca le autorizzazioni già rilasciate.
