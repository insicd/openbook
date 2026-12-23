> Documentazione: [Italiano](README.it.md) · [English](federation.md)

# Federazione

La federazione permette a un account Openbook di seguire e interagire con
account di altri server compatibili con ActivityPub. Ogni server conserva le
proprie regole, tempi di elaborazione e funzioni disponibili.

## Aprire un post remoto dal suo URL

Incolla l'URL di un post remoto nel campo di ricerca di Openbook e invia la
ricerca per aprirlo sulla tua istanza. Se non sono già noti, Openbook recupera
l'autore e il post. Sono supportati post pubblici e non elencati. L'operazione
non segue automaticamente l'autore e non importa tutta la sua timeline.

I link a copie su altre istanze vengono verificati sul post originale.
Le risposte a thread pubblici o non elencati si aprono come commenti,
recuperando quando serve una catena limitata di genitori. La ricerca non importa contenuti riservati.
Contenuti mancanti o bloccati producono un errore di ricerca. I contenuti già
noti mantengono identità e permessi di lettura. La ricerca non ripristina
contenuti cancellati e non invia notifiche di menzione o attività federate. La normale pagina del post può recuperare
le risposte e i contatori disponibili.

## Hashtag federati

Openbook invia gli hashtag come link nel contenuto e come elementi strutturati
in `tag`. Il contesto JSON-LD di post, sondaggi ed eventi dichiara il tipo
`Hashtag` quando è presente. Così Mastodon può associare i post alle timeline
dei tag dopo aver elaborato un'attività firmata.

## Segnalazioni federate in ingresso (#119)

Openbook riceve le segnalazioni `Flag` tramite le inbox ActivityPub ordinarie,
con le stesse verifiche di autenticità delle altre attività. Possono riguardare
persone locali e i loro post, commenti, eventi e commenti degli eventi.
Il mittente registrato è l'Actor autenticato del server remoto, non necessariamente
la persona che ha presentato il reclamo.

Un Flag genera un caso riservato alla moderazione; una riconsegna non lo duplica.
I contenuti locali non più disponibili vengono registrati come già gestiti
positivamente. La ricezione non notifica il segnalato, non applica sanzioni e
non cambia la visibilità dei contenuti. L'invio di segnalazioni ad altri server
e la sincronizzazione degli esiti sono esclusi.

In **Admin → Segnalazioni**, i casi locali e federati hanno un'etichetta
distinta. Il dettaglio mostra Actor e istanza mittente, motivazione e ogni
riferimento, indicando quelli non più disponibili o ad accesso limitato.
Le anteprime seguono i normali permessi di lettura anche per lo staff;
una segnalazione non apre l'accesso a conversazioni private. Admin e moderatori
possono revisionare e archiviare il caso, anche dopo averlo segnato come revisionato.

Dal dettaglio è possibile aprire **Gestione utente**, che usa i consueti
permessi e strumenti, oppure selezionare i singoli contenuti locali da eliminare
prima di premere **Elimina selezionati e chiudi**. Nessuna casella è preselezionata. Il
comando chiude il caso anche senza selezioni, ad esempio dopo un provvedimento
sull’utente. Eliminare un evento rimuove anche i relativi commenti e allegati,
come nel normale flusso. Le cancellazioni producono i normali Delete federati,
senza motivazione o provenienza della segnalazione.

Il dettaglio separa motivazione e soggetti dai comandi di **Gestione del caso**.
**Segna come esaminata** registra la lettura e lascia il caso aperto;
**Chiudi senza interventi** archivia senza provvedimenti. Il comando finale
mostra **Chiudi come gestita** quando non ci sono selezioni e **Elimina
selezionati e chiudi** quando ce ne sono, con il numero di contenuti da rimuovere.
Le spiegazioni sono visibili anche su dispositivi senza hover. Gli indirizzi
originali e le precisazioni sul mittente sono espandibili. Senza JavaScript
restano disponibili form e selezioni, con un’etichetta esplicita sulle operazioni.

I casi chiusi sono conservati per **12 mesi dalla chiusura**, configurabili;
quelli aperti o soltanto esaminati restano conservati. La pulizia avviene tramite
la manutenzione esistente e mantiene una ricevuta minima per evitare duplicati
anche dopo la rimozione del caso. Vedi [Conservazione delle segnalazioni](configuration.it.md#conservazione-delle-segnalazioni).

### Aggiornamento e rollback (#119)

Applicare `php artisan migrate` prima di usare la funzionalità. Le quattro
migration `2026_10_23_000000`–`000003` estendono dati e motivazione, aggiungono
riferimenti/ricevute e indici di elenco e conservazione. Non servono worker
permanenti o nuovi servizi. Il rollback della prima migration elimina casi
federati e ricevute, perché lo schema precedente richiede un segnalante locale;
il rollback della motivazione da LONGTEXT a TEXT richiede testi compatibili
con la capacità di TEXT, altrimenti MySQL/MariaDB in modalità strict lo rifiuta.
Il solo rollback dell’indice di conservazione non elimina casi né ricevute.

## Trovare e seguire un account remoto

Cerca l’indirizzo completo, per esempio `nome@dominio.example`. Dal profilo
remoto puoi seguire l’account e leggere i contenuti disponibili. Un account
protetto può richiedere l’approvazione del follow; fino alla risposta la
richiesta resta in attesa.

Openbook recupera i profili e una parte dei contenuti remoti quando servono,
e ne conserva una copia locale. Il recupero può richiedere tempo o fallire se
il server di origine è temporaneamente irraggiungibile. Il cron gestisce gli
aggiornamenti e i tentativi di consegna pendenti.

Una conferma nell’interfaccia indica che l’azione è stata registrata localmente
e il lavoro federato è stato accodato. La ricezione da parte dell’altro server
può avvenire più tardi. Seguire, mettere Mi piace, commentare, condividere e
votare mantengono questo comportamento.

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
più cicli del cron. L'autorizzazione [FEP-044f](https://fediverse.codeberg.page/fep/fep/044f/)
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
array di Link della [bozza FEP-1311](https://fediverse.codeberg.page/fep/fep/1311/#multiple-media-versions)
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
`attachment` o [FEP-e232](https://fediverse.codeberg.page/fep/fep/e232/) in `tag`.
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

## Profili remoti

I campi del profilo, la biografia e le immagini sono aggiornati dalle informazioni
pubblicate dall’origine. I link e i testi restano soggetti alle protezioni di
visualizzazione di Openbook. Le emoji personalizzate dichiarate dall’origine
sono mostrate nel nome, nella biografia e nelle etichette e nei valori dei campi
aggiuntivi del profilo. I codici emoji sconosciuti restano visibili come testo.
La scheda **Post fissati** compare quando esistono
contenuti fissati visibili; i fissati restano distinti dalla timeline ordinaria.
Errori di recupero conservano l’ultimo elenco valido.

Un account sospeso dal proprio server mantiene i contenuti già importati,
ma le nuove interazioni vengono fermate. Una successiva riattivazione può
ripristinarle dopo l’aggiornamento del profilo. La moderazione locale rimane
separata dalle decisioni del server di origine.

Quando un account remoto comunica uno spostamento verificabile, Openbook
notifica i follower locali. La notifica apre la destinazione, dove ogni utente
può scegliere Segui; i follow esistenti restano invariati. Il vecchio
profilo indica la destinazione; i contenuti precedenti restano associati al
loro autore originale. I profili dichiarati commemorativi dall’origine vengono
segnalati come tali. La gestione locale di profili commemorativi e post fissati
resta fuori dalle funzioni attuali.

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

Per gli account Openbook, **Includi il mio account nei suggerimenti e nelle
ricerche** controlla anche l’approvazione automatica delle richieste di
inclusione. L’account riceve una notifica in entrambi i casi. Disattivare
l’impostazione revoca le autorizzazioni già rilasciate.

## Arrivare su Openbook da un altro server

In **Impostazioni → Trasferimento account → Arrivo da un’altra istanza**, aggiungi il
vecchio account tramite indirizzo completo (`nome@example.org`) o URL Actor ActivityPub.
Openbook salva l’URL canonico dell’Actor come alias pubblico `alsoKnownAs`.
Puoi gestire fino a dieci alias; rimuoverne uno può impedire un trasferimento
che non è ancora stato verificato.

Aggiungere un alias prepara soltanto la destinazione. Avvia il trasferimento
dal vecchio account sul server di origine. I follower sui server compatibili
possono quindi inviare normali richieste di follow a Openbook. Se il tuo account
Openbook è protetto, devi comunque approvarle. Post, allegati e messaggi privati
non vengono importati.

Se qualcuno su questa istanza Openbook segue il vecchio account, un Move
verificato verso il tuo nuovo account locale lo avvisa e rimanda al nuovo profilo.
Sceglie autonomamente se seguirlo; il vecchio follow resta invariato. Un normale
aggiornamento del profilo da solo non invia questa notifica.

## Trasferirsi da Openbook a un altro server

Sul nuovo server aggiungi il vecchio account Openbook tra gli alias. Poi apri
**Impostazioni → Trasferimento account → Trasferisci il tuo account** su Openbook,
inserisci l’indirizzo del nuovo account e premi **Verifica destinazione**. Openbook controlla l’alias
sul nuovo profilo. Per annunciare il trasferimento conferma la destinazione
con la tua password Openbook attuale e la casella di conferma.

Openbook indica il nuovo indirizzo sul profilo e invia un Move firmato ai
follower remoti tramite la normale coda di consegna. I follower locali ricevono
una notifica e scelgono se seguire il nuovo account. Il vecchio account resta
utilizzabile: puoi pubblicare, interagire e ricevere nuovi follower. Post,
allegati e messaggi rimangono associati al vecchio account.

Nelle impostazioni, **Rimuovi l’indicazione di trasferimento** elimina l’avviso
e invia un aggiornamento del profilo. I follower già trasferiti restano dove
sono. Puoi poi avviare un altro trasferimento con le stesse verifiche e conferme.

## Importare ed esportare i seguiti

In **Impostazioni → Importa ed esporta** puoi scaricare un CSV compatibile con
Mastodon dei follow accettati, comprese le community federate. Richieste in attesa
e feed RSS non sono inclusi. Sul nuovo account carica il CSV e premi
**Importa i seguiti**. Vengono create normali richieste di follow conservando
seguiti e richieste esistenti; gli account protetti richiedono l’approvazione.

L’importazione legge la colonna `Account address` dei CSV Mastodon e accetta
anche i vecchi file con un indirizzo per riga. Le colonne aggiuntive sono ignorate.
Il risultato riporta nuovi seguiti, richieste in attesa, relazioni già presenti,
duplicati e indirizzi non importati. Il file viene elaborato subito; le attività
Follow in uscita usano la normale coda di consegna. Gli account sconosciuti devono
prima essere risolti sul loro server remoto.

Sono accettati CSV UTF-8 fino a 1 MiB e 10.000 righe. Il file caricato non viene
conservato. Solo il proprietario autenticato può esportare i propri seguiti o
importarne di nuovi. La funzione è utilizzabile anche senza trasferire l’account.

## Community

Le community locali si trovano nella sezione **Community**. Puoi crearle,
iscriverti e pubblicare secondo i permessi assegnati. Quelle private richiedono
approvazione e limitano l’accesso ai membri autorizzati. La gestione può essere
condivisa con moderatori della community.

Per una community remota cerca `nome@dominio`, iscriviti e apri il suo profilo.
Il composer è disponibile ai membri secondo il supporto del server remoto.
La campanella permette di ricevere notifiche in-app per i post ritrasmessi
dalla community. Il comportamento delle notifiche sul client di un altro
servizio dipende anche dalle sue preferenze.

L’elenco distingue **Le tue community**, **Community locali** e **Community
remote**. Puoi annullare una richiesta di iscrizione ancora in attesa.
I sondaggi locali sono supportati nelle community locali; la loro pubblicazione
verso community remote è intenzionalmente esclusa.

## Sondaggi locali

Per creare e votare segui la [guida ai sondaggi](architecture.it.md#sondaggi).
Il formato federato segue quello dei sondaggi ActivityPub utilizzato da Mastodon;
il supporto effettivo delle altre piattaforme può variare.

Openbook calcola i risultati dei propri sondaggi. Le risposte singole sono
definitive; per la scelta multipla un client remoto può inviare ogni opzione
separatamente. Ogni coppia partecipante/opzione viene contata una sola volta e
una persona conta come un partecipante, anche quando sceglie più risposte.

I voti remoti incorporati ricevuti entro la scadenza possono essere elaborati
in seguito. Per le risposte fornite soltanto tramite un indirizzo remoto,
anche il recupero deve avvenire entro la scadenza. Per questo i conteggi di un
sondaggio già chiuso possono ancora aggiornarsi quando viene elaborata l’inbox.
I permessi e i blocchi correnti continuano a essere verificati.

Il cron pubblica il sondaggio e distribuisce correzioni, risultati e chiusura
ai destinatari autorizzati. I votanti remoti possono ricevere gli aggiornamenti
anche senza seguire l’autore. I sondaggi riservati restano nel proprio pubblico;
i relay ricevono soltanto contenuti pubblici ammessi alla distribuzione.
Le Note di voto non compaiono come commenti o messaggi.

Il dettaglio delle identità per opzione è riservato all’autore. I risultati
condivisi contengono soltanto gli aggregati. Le risposte degli account cancellati
restano nei conteggi con l’identità scollegata.

## Sondaggi remoti

I sondaggi ricevuti da altri server compaiono nelle card e nel dettaglio dei post.
Puoi votare quando il sondaggio è aperto e hai i permessi necessari. La scelta
viene confermata dopo il salvataggio locale e l’accodamento della consegna
all’autore remoto; l’interfaccia conserva la tua risposta e la data del voto.

Conteggi e percentuali provengono dal server di origine. Openbook evidenzia
la tua scelta senza sommarla autonomamente ai risultati remoti. Un aggiornamento
può quindi arrivare più tardi. Aprire il dettaglio del post può recuperare lo
stato corrente; non viene eseguito un aggiornamento continuo dei risultati.

Quando la scadenza è nota appare accanto a **Sondaggio**. **Sondaggio aperto**
indica una scadenza sconosciuta; **Sondaggio concluso** segnala la chiusura.
Conteggi mancanti appaiono come **Risultati in aggiornamento**. I dati incoerenti
restano visibili, con le percentuali omesse. Se l’origine modifica o elimina
un’opzione scelta, la tua risposta originale resta consultabile.

Le citazioni mostrano il sondaggio in sola lettura. Restano validi gli avvisi
sui contenuti, i permessi del post e i blocchi applicati dall’amministratore.

## Eventi

Gli orari principali sono quelli dell'evento, con il relativo fuso. Se il tuo
orario è diverso, una nota più piccola mostra «… nel tuo fuso», anche con il
giorno quando necessario. Creando un evento viene proposto il tuo fuso personale:
puoi cambiarlo se l'evento si svolge altrove. Modificando un evento si conserva
il fuso già assegnato.

La sezione **Eventi** contiene appuntamenti in arrivo e passati. Gli utenti
autenticati possono creare eventi pubblici o non elencati, con descrizione,
copertina, fuso orario, luogo fisico/online/ibrido e partecipazione aperta,
moderata o esterna. Gli organizzatori possono modificare, annullare o eliminare
i propri eventi e gestire le richieste di partecipazione moderate.

Per gli eventi remoti sono disponibili interesse, commenti e partecipazione
quando supportati dall’origine. I conteggi e gli aggiornamenti dipendono dal
server organizzatore. Condividere un evento in una conversazione privata
mantiene i permessi di accesso già previsti per il destinatario. Gli avvisi
sui contenuti proteggono anche descrizione e media degli eventi.

## Relay e amministrazione

Da **Amministrazione → Relay** puoi gestire la ricezione e la pubblicazione
attraverso relay compatibili Mastodon, ActivityPub o LitePub. Il pannello mostra
lo stato della sottoscrizione, compresa l’attesa di un follow reciproco.
Abilita le direzioni necessarie secondo il protocollo e la policy dell’istanza.

Ogni relay mostra anche i contenuti ricevuti oggi e negli ultimi sette giorni
di calendario, oggi incluso. I totali usano i giorni UTC, come la pagina delle
statistiche, e mostrano zero quando non ci sono consegne registrate nel periodo.
Misurano le consegne registrate, non necessariamente contenuti distinti.

Disabilitare la pubblicazione o rimuovere un relay ferma anche le consegne
pendenti verso quel relay. Contenuti riservati, non elencati, remoti o di
community private sono esclusi dalla pubblicazione pubblica verso i relay.
I blocchi di dominio restano applicati.

La federazione usa richieste firmate e controlli sugli indirizzi contattati.
L’istanza deve essere raggiungibile in HTTPS e avere l’orologio corretto.
Controlla stato delle code, errori e domini bloccati nel pannello amministrativo
quando un’interazione resta in attesa. Per parametri di rete, cron e manutenzione,
vedi la [configurazione](configuration.it.md).

Dopo un aggiornamento segui la [procedura di aggiornamento](install.it.md#aggiornamento-di-unistanza-esistente).
Il cron generale comprende già sondaggi ed eventi: non serve aggiungere cron o
worker permanenti per queste funzioni. Per una preparazione manuale dei sondaggi:

```bash
php artisan openbook:process-polls --max-time=5
php artisan openbook:deliver --max-time=5
```

Il primo comando registra le chiusure e prepara le consegne; il secondo tenta
gli invii. Anche le istanze con un backend di coda separato devono consumare
la coda interna `local_delivery`, oppure usare `openbook:deliver`.

### Recuperare attività ignorate dopo un aggiornamento

Se una versione introduce il supporto a contenuti precedentemente ignorati,
un amministratore può riprocessare le attività ancora conservate:

```bash
php artisan openbook:reprocess-inbox
```

Il comando accoda gli elementi `ignored` e `pending`, senza includere quelli
`processed` o `failed`. Con la coda database, esegui poi
`php artisan openbook:process-inbox`; con `QUEUE_CONNECTION=sync` l’elaborazione
avviene subito. Il comando modifica la coda e non offre un’anteprima: usarlo
come recupero manuale. Può accodare job già presenti; quelli già elaborati
vengono riconosciuti e saltati.

### Modifiche dei commenti

La modifica di un commento locale a un post genera un Update ActivityPub con
lo stesso URI della Note, autore, data originale e inReplyTo. Include il nuovo
testo e la data updated; gli allegati restano invariati. La consegna segue
l'audience del post e l'autore del post o commento a cui si risponde, rispettando
le restrizioni delle community private. L'arrivo dipende dal cron e dalla
disponibilità dell'istanza remota.
