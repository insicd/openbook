> Documentazione: [Italiano](README.it.md) · [English](architecture.md)

# Usare Openbook

Openbook permette di pubblicare, seguire persone, conversare e partecipare a
community ed eventi. Un account può interagire sia con persone della stessa
istanza sia con account di altri servizi compatibili del Fediverso.

## Registrazione e lingua dell’interfaccia

Durante la registrazione puoi scrivere lo username anche con lettere maiuscole:
viene salvato in minuscolo. Il nome visualizzato del profilo è personalizzabile.

L'icona della lingua nella barra superiore apre le lingue disponibili.
Puoi scegliere Italiano, English o Suomi (finlandese).
Prima dell'accesso Openbook usa la lingua del browser; una scelta esplicita
viene ricordata sullo stesso browser per un anno e ha la precedenza.
Il nuovo account eredita la lingua usata durante la registrazione.

Dopo l'accesso viene usata la preferenza dell'account. Cambiarla dalla barra
aggiorna anche **Impostazioni → Account e privacy → Lingua**, e vale per gli accessi
dagli altri dispositivi. Il cambio ricarica la pagina corrente. Su mobile
il selettore degli utenti autenticati si trova nel menu delle altre opzioni.

La pagina pubblica **Crediti** (`/crediti`) raccoglie fonti e licenze dei
componenti e dei dati usati da Openbook. Il link è accanto alla versione
in fondo alla pagina e nel menu laterale.

## Pubblicare e leggere i post

Per post, commenti e risposte puoi selezionare il testo oppure attivare
grassetto, corsivo, barrato o codice in linea prima di scrivere. Il limite
di lunghezza include i caratteri di formattazione Markdown. Se l’editor
non riesce a riprodurre esattamente il Markdown esistente, puoi modificare
direttamente il testo originale.

Scegli la visibilità del post in alto a destra, sopra il testo. Con «Tutti
(fuori da Mondo)» il post è pubblico e può apparire nella Home di chi ti
segue, ma non viene elencato in Mondo. Le emoji sono accanto ai comandi di formattazione.
Per ogni allegato selezionato puoi inserire un testo alternativo o rimuovere
il singolo file. La barra inferiore raccoglie allegati, sondaggio e posizione, seguiti da titolo
e avviso sul contenuto. Quando disponibile, Community si trova all’estrema
destra. Aprire un altro pannello conserva i valori già inseriti.

Per ogni nuovo post inviato dal sito, il server registra OpenBook come
applicazione di origine, la piattaforma Web e la versione in uso all’invio.
Questi dati restano invariati durante l’elaborazione dei video e le modifiche
successive. Eliminando il post si eliminano anche i dati di origine.

Nel dettaglio del post, a destra degli hashtag e sopra le azioni, puoi vedere il nome dell’applicazione
dichiarato dal client e, se presente, la piattaforma. Se manca il nome, la
dicitura viene omessa. La versione non compare nella pagina.

Il testo supporta Markdown, link, hashtag e menzioni. Puoi allegare immagini e
audio; i video locali sono disponibili quando l’amministratore li abilita.
I video richiedono elaborazione: la pubblicazione avviene quando questa termina.
Gli avvisi sui contenuti permettono al lettore di scegliere quando mostrare
il testo e gli allegati. Clicca un’immagine per aprirla a schermo intero;
usa le frecce per scorrere e Esc per chiudere.

OpenBook pubblica i nuovi allegati JPEG, WebP e AVIF di post, commenti e
copertine degli eventi in WebP 91. Con libvips, i JPEG Ultra HDR e gli AVIF
HDR compatibili senza canale alfa generano due file a piena risoluzione e
qualità 90. Web e REST ricevono un AVIF HDR a 10 bit. ActivityPub mantiene
il JPEG Ultra HDR come principale e segnala l’AVIF come alternativa.
I lettori JPEG tradizionali visualizzano la versione SDR. La trasparenza
ha priorità sull’HDR. I PNG restano senza perdita e le GIF invariate.
Oltre 900 pixel sul lato maggiore, le miniature delle immagini statiche
usano AVIF 80 o, in alternativa, WebP 88. Se GD non può generare WebP,
usa JPEG 88 per JPEG e PNG negli altri casi. GD non conserva l’HDR.
Le immagini pubblicate in precedenza restano invariate.

Quando un post remoto include `exifData` (FEP-ee3a), il pulsante informazioni mostra i dati di scatto della singola foto. Le REST espongono gli stessi valori facoltativi in `postAttachments[].mediaExif`. Openbook ignora i campi relativi a posizione, data e numeri di serie e non scarica i file per estrarre metadati.

In **Account e privacy** puoi scegliere di condividere i dati di scatto delle nuove foto.
La casella è disattivata per impostazione predefinita. Vale anche per le foto
aggiunte modificando un post. Le foto già pubblicate restano invariate.
Per i post in coda con un video, la scelta deve essere attiva anche al momento della pubblicazione.

Se attivi la condivisione, Openbook legge i dati disponibili prima della conversione.
Un client REST può inviare `postAttachments[].mediaExif` nella richiesta multipart.
Ogni valore fornito prevale sul campo corrispondente letto dal file.
Chi vede il post può leggere i dati anche sui server compatibili tramite FEP-ee3a.
Sono esclusi i campi GPS, le date, il proprietario e i numeri di serie.
La scelta non cambia l’elaborazione dei file. Le GIF e le immagini conservate
senza conversione possono mantenere i metadati originali.

Nella timeline e nel dettaglio dei post fotografici si vede una foto alla volta. Scorri in orizzontale, usa le frecce o scegli un pallino per sfogliare le foto. Le anteprime molto alte o larghe possono essere ritagliate. Apri la foto per vederla intera a piena risoluzione.
Se il caricamento fallisce, puoi leggere il testo alternativo, se presente, e scegliere **Riprova**.

Le icone sotto il post permettono di mettere Mi piace, commentare e condividere.
Il menu a tre puntini contiene le azioni disponibili sul contenuto, fra cui
modifica ed eliminazione dei propri post. La condivisione mantiene il
collegamento al post originale e compare nella cronologia di chi condivide.

Nelle liste, l’intestazione della card apre il dettaglio locale. Il nome apre
il profilo; la data di un post remoto apre l’originale sul server di provenienza.
Il pulsante Indietro nel dettaglio riporta alla pagina precedente quando il post
è stato aperto dalla stessa istanza.

Una piccola icona grigia di percorso in basso a destra indica, quando nota,
la provenienza del primo arrivo del post: community, relay o feed RSS/Atom.
Clicca o tocca l’icona per leggere la descrizione nello stesso tipo di riquadro
informativo usato dal suggerimento Markdown dell’editor.
Le sorgenti sono identificate da dominio e percorso; credenziali e parametri
degli URL non vengono mostrati. L’icona non compare sui post senza provenienza
registrata o nei post incorporati come citazioni.

## Collezioni di post

Usa l’icona segnalibro sotto un post per salvarlo in una collezione o crearne
una. Premi di nuovo una voce con la spunta per rimuovere il post da quella
collezione. Il segnalibro resta acceso finché il post è in almeno una tua
collezione. Le nuove collezioni sono private. Il tab **Collezioni** sul profilo si
trova tra Foto e video ed Eventi. Il proprietario vede tutte le collezioni;
gli altri visitatori vedono solo quelle pubbliche.

Puoi salvare anche profili dal menu con i tre puntini, scegliendo **Aggiungi a
collezione**. La stessa tendina permette di rimuoverli. Nel dettaglio i profili
sono sopra i post e puoi seguirli direttamente dalla raccolta. Se li segui
già o hai una richiesta in attesa, lo vedi accanto al nome.

Nel menu di salvataggio un occhio barrato indica le collezioni private.
Ogni collezione può avere una descrizione facoltativa fino a 2.000 caratteri.
Compare sotto il nome nell’elenco e nel dettaglio e supporta Markdown, link,
hashtag e menzioni. Il proprietario può modificarla o cancellarla dal dettaglio.

Apri una collezione per leggerne i post nella pagina del profilo, sotto
l’intestazione e i tab. La bio e i campi aggiuntivi del profilo compaiono solo
nel tab Post. Il proprietario può cambiare la visibilità della collezione
con la tendina in alto a destra. La scelta viene salvata al cambio. Per lui
restano validi i normali filtri di visibilità dei post. Gli altri vedono solo post pubblici i cui
autori consentono la raccolta; una preferenza assente la permette in mancanza
di divieti. Il salvataggio non copia né ripubblica il post. Questa prima
versione è disponibile sul sito.

Nel tab **Collezioni** di un profilo remoto possono comparire le raccolte di
profili pubbliche ed elencate su Mastodon. OpenBook tiene per 24 ore l’indice e
il dettaglio delle raccolte. Aprendo una raccolta, i profili già noti compaiono
nell’ordine del curatore. I nuovi profili diventano visibili man mano che la
coda di federazione li risolve.

## Modificare i commenti

Su un commento che hai pubblicato, apri il menu con i tre puntini e scegli
**Modifica**, sopra **Elimina**. Modifica il testo e salva, oppure scegli
**Annulla** per tornare al commento. Gli allegati esistenti e il collegamento
alla risposta restano invariati. Solo l'autore può modificare un commento locale
pubblicato, anche se appartiene a un post remoto. I commenti modificati mostrano
un'indicazione di modifica. I commenti agli eventi restano invariati.

## Visibilità

Per post, commenti e risposte puoi selezionare il testo oppure attivare
grassetto, corsivo, barrato o codice in linea prima di scrivere. Il limite
di lunghezza include i caratteri di formattazione Markdown. Se l’editor
non riesce a riprodurre esattamente il Markdown esistente, puoi modificare
direttamente il testo originale.

Scegli la visibilità prima della pubblicazione:

| Visibilità | Chi può leggere |
| --- | --- |
| Pubblica | Chiunque; il post può comparire negli elenchi pubblici. |
| Non elencata | Chi possiede il link; il post resta fuori dagli elenchi pubblici. |
| Solo follower | L’autore e i follower autorizzati, secondo i permessi correnti. |
| Diretta | L’autore e i destinatari menzionati; per conversare usa la sezione Messaggi. |

Le community private applicano i propri permessi di accesso. Condividere un link
o citare un contenuto riservato mantiene tali permessi. Una copia già consegnata
a un altro server dipende anche dalle regole e dalla gestione di quel server.

## Sondaggi

L’icona del sondaggio apre due campi iniziali. Aggiungi le opzioni una alla volta
fino a sei, con massimo 50 caratteri per risposta. Il testo del post è la domanda.
Puoi consentire una o più risposte e scegliere una durata da cinque minuti a
sette giorni; il valore iniziale è un giorno.

Dopo la pubblicazione opzioni, modalità, scadenza e visibilità restano fisse.
Il testo del post può essere corretto. La durata parte dalla pubblicazione
effettiva, anche quando il post contiene un video da elaborare.

**Vota** conferma la scelta definitiva. **Anteprima risultati** permette di
consultare gli aggregati prima del voto; **Torna alle opzioni** ripristina la
selezione. Dopo il voto trovi la tua risposta e «Hai votato il …», con data e
ora, accanto al totale dei partecipanti. Alla scadenza il sondaggio si chiude.
Nella scelta multipla una persona può contribuire a più risposte: la somma delle
percentuali può superare il 100%, mentre i partecipanti sono contati una volta.

L’autore può aprire **Dettaglio risposte** e consultare i votanti per opzione,
locali e remoti, con paginazione. Gli altri utenti vedono gli aggregati e le
proprie scelte. L’icona informazioni accanto alle azioni spiega questi aspetti.
I sondaggi non sono anonimi verso l’autore. Le risposte degli account cancellati
rimangono nei conteggi, con l’identità scollegata.

I sondaggi sono disponibili nei post personali e nelle community locali, anche
private. Sono esclusi conversazioni private, commenti, eventi e pubblicazione
verso community remote. La chiusura è programmata: data e ora restano quelle
scelte alla pubblicazione. Per i sondaggi di altri server, vedi
[sondaggi remoti](federation.it.md#sondaggi-remoti).

## Home, hashtag e ricerca

La Home mostra in ordine cronologico inverso i tuoi post, quelli degli account
seguiti e le loro condivisioni. Mentre una richiesta di follow è in attesa,
vedi già in Home i post e i rilanci di quell’account che puoi leggere.
Per i post riservati ai follower serve l’accettazione della richiesta.
Seguendo un hashtag entrano nella Home anche
post pubblici pertinenti già conosciuti dall’istanza. Gli hashtag seguiti sono
una preferenza privata del tuo account.

Finché segui meno di 10 persone e hashtag complessivamente, un riquadro di
benvenuto sopra i post suggerisce come popolare il feed. Contano le persone
locali e remote con follow accettato e gli hashtag; community e richieste
in attesa sono escluse. A 10 il riquadro scompare; tornando sotto 10 riappare.
Il riquadro compare solo all'inizio del feed. Le azioni per esplorare community e
argomenti in tendenza compaiono dopo lo staff e prima delle persone suggerite;
«Scopri altre persone» si trova in fondo ai suggerimenti.
La lista «Dal fediverso» compare soltanto finché segui zero persone e hashtag;
dopo il primo follow puoi continuare la scoperta dal pulsante in fondo.

La ricerca trova i profili già noti (persone, bot, feed RSS e community
pubbliche), hashtag ed eventi visibili. I suggerimenti mentre si digita restano
su quei profili e sugli hashtag. L’invio di una parola chiave cerca anche nel
testo dei post pubblici già noti all’istanza (locali e remoti in cache), oltre
ai commenti locali. I post pubblici delle persone locali restano subordinati
al consenso all’indicizzazione. Per trovare un account remoto non ancora in
cache usa l’indirizzo completo `utente@dominio`. Le menzioni durante la
scrittura riconoscono account locali e remoti già conosciuti: cerca prima un
indirizzo remoto nuovo.

Il riquadro delle tendenze mostra hashtag usati di recente nei contenuti locali
pubblici o non elencati. La Home e Mondo richiedono JavaScript per caricare i feed.
Profili, community e pagine degli hashtag offrono anche link di paginazione
quando JavaScript è disabilitato.

## Applicazioni di origine dei post

Solo gli amministratori possono accedere alla pagina Applicazioni. La pagina
usa i filtri di `StatsQuery` sui post pubblici e conta quelli con dati di
origine pubblicati negli ultimi 7, 30 (predefinito) o 90 giorni. Si può
raggruppare per applicazione, per piattaforma o per combinazione di applicazione,
piattaforma e versione. I valori mancanti restano visibili. Il dettaglio delle
versioni resta escluso dai dati delle statistiche generali.

I conteggi distinguono i post degli autori locali da quelli degli autori
remoti, limitatamente ai post presenti sull’istanza. Le applicazioni dichiarano
questi dati e il numero di post non consente di stimare le installazioni.

## Stats

Il link **Stats** nei footer apre una pagina riservata agli utenti autenticati,
senza requisiti di ruolo. La pagina mostra i post pubblici conservati
nelle ultime 360 ore complete (UTC) e le lingue di post ed eventi pubblici
conservati negli ultimi due anni, sommati per lingua. I contenuti senza lingua
dichiarata sono esclusi dal grafico delle lingue e dai relativi totali.

Sono disponibili anche gli account per istanza, sommati senza distinzione di tipo,
il volume dei post e gli autori distinti per settimana negli ultimi due anni.
Mostriamo le dieci istanze e le dieci lingue principali; le lingue restanti
sono raggruppate in «Altre».
Volume e autori attivi mostrano ciascuno una sola serie totale settimanale,
senza filtri per istanza né distinzione tra locali e remoti. I conteggi
degli autori non sono sommabili tra settimane. Su MySQL la query condivisa
privilegia l’indice esistente su visibilità, stato e data di pubblicazione;
SQLite e MariaDB mantengono il piano senza hint.

Il grafico hashtag include i top 10 di ciascuno degli ultimi 24 mesi di
calendario (mese corrente incluso, parziale) e i top 10 dell’intero periodo.
Ogni mese mostra al massimo dieci hashtag: fuori dalla top 10 la serie è
interrotta, mantenendo identità e colore quando un hashtag rientra. La legenda contiene solo
i dieci più usati nel periodo: passaggio del mouse o focus evidenziano la
serie; i tooltip identificano anche gli hashtag fuori legenda. I range restano
in UTC; la data di elaborazione usa il fuso del visitatore.

I grafici temporali dei post mostrano anche le durate di retention configurate,
con due linee verticali e una legenda: pertinenti e non pertinenti. Le soglie
sono riferite alla data di generazione del dataset, interpolate fra i bucket
senza modificare i dati o interrogare nuovamente il corpus. Sono riferimenti
alle durate: la pulizia effettiva usa la prima importazione, mentre l'asse dei
grafici usa la pubblicazione. Le soglie disabilitate o fuori periodo sono
nascoste; durate uguali condividono una linea. Calendario eventi, storico hashtag, distribuzioni
non temporali e bucket delle delivery non mostrano questi riferimenti.

La geografia mostra i paesi associati ai luoghi dei contenuti, sommando
post ed eventi senza selettori. Conta solo i contenuti con un luogo, senza
calcolare il totale del corpus o la percentuale di contenuti geotaggati.
Paesi non indicati e gruppi piccoli sono aggregati;
non vengono mostrate coordinate o posizioni degli autori. Il calendario
raggruppa per mese di inizio gli eventi pubblicati negli ultimi due anni,
compresi quelli con inizio futuro. Le community mostrano quante community
pubbliche ammissibili hanno pubblicato o rilanciato post conservati, inclusi
i Group remoti. Le settimane seguono la pubblicazione originale del post; ogni
community e ogni post contano una volta per settimana, anche con più rilanci.

Gli allegati mostrano immagini e video dei post: totali dei file e andamento
settimanale, con un unico dataset condiviso dai due grafici. Un post può avere
più file o entrambi i tipi; audio, documenti ed embed esterni sono esclusi.
Su MySQL il suggerimento `JOIN_PREFIX(att)` privilegia la partenza dagli
allegati; SQLite e MariaDB mantengono la query senza suggerimenti al planner.
I sondaggi mostrano il numero settimanale di sondaggi nei post pubblici,
aperti o chiusi, senza consultare voti o partecipanti. Il join include solo
i post con sondaggio; non viene calcolato un denominatore sull'intero corpus.
Le settimane senza sondaggi hanno valore zero.

La provenienza conta le delivery elaborate di post pubblici, inclusi i post già
noti, dalla migration `2026_10_22_000000_create_post_delivery_metrics`. Non è un
conteggio di post unici né di richieste HTTP: Create, Update e Announce vengono
contati una volta per elaborazione riuscita del post. Le sorgenti distinguono
relay, inbox senza relay identificato (nel grafico «Consegna diretta»), recupero/discovery, RSS e sconosciuto.
La dicitura «Consegna diretta» non implica che il mittente sia l’autore originale.
Anche le voci RSS già note possono contribuire a ogni importazione.

Restano solo metadati di copertura, identità delle sorgenti e bucket giornalieri
per giorno UTC e sorgente. Nessun journal di URI/hash dei post, autore o community.
Cancellazioni, blocchi e sospensioni successive non riscrivono lo storico.
I confini di visibilità escludono post privati e community private al momento
del conteggio; i filtri core di accettazione dei messaggi rimangono invariati.

Gli incrementi avvengono dopo il commit più esterno del post, su una connessione
dedicata con transazione separata. Ogni errore è assorbito senza log, retry o
fallimento dell’importazione. Il rollback del post scarta il callback. La raccolta
è best effort: può perdere incrementi o contare retry interni più volte, senza
promettere esattezza assoluta.

La raccolta include anche le delivery degli eventi pubblici, da inbox/relay,
outbox, risoluzione URL e refresh. La migration
`2026_10_22_000001_unify_content_delivery_metrics` rinomina i bucket dei post in
`stats_content_delivery_buckets`, conservando conteggi e data iniziale
(`content_delivery`). Post ed eventi incrementano lo stesso bucket giornaliero
per sorgente, senza dimensione per tipo di contenuto. Gli eventi contribuiscono
dall’attivazione della loro raccolta; nessuna delivery precedente viene ricostruita.
DeliveryStats applica lo stesso isolamento dopo commit a entrambi i tipi.
Create, Update e Announce ripetuti contano; annullamenti e cancellazioni successivi
non ritirano i conteggi. Il grafico mostra un solo totale, senza selettore.
Le query aggregano i bucket comuni senza leggere contenuti, autori o partecipanti.

I dataset usano lo store cache Laravel configurato (supportati database/file,
nessun worker o Redis necessario). TTL in `config/stats.php`, minimo 300 secondi:
ritmo 5 minuti; account per istanza, geografia e delivery 15 minuti; altri dataset
un’ora. Volume/autori condividono un risultato, come totali/trend degli allegati.
Le chiavi includono versione, metrica e una generazione condivisa cambiata
solo dal comando admin, senza ID utente. Le risposte restano autenticate e HTTP `private, no-store`.

La piccola «i» grigia sotto ogni grafico mostra frequenza effettiva, data di
aggiornamento, usando la data di inserimento reale in cache nel fuso del visitatore, con hover,
focus da tastiera o tocco. Le date non cambiano sulle cache hit. Se lo store non
è disponibile, lettura diretta senza dichiarare un inserimento in cache. Gli
errori delle query non vengono memorizzati. I miss usano un lock con attesa
limitata; un calcolo già in corso non può ripopolare la generazione successiva.
Non si memorizzano snapshot con modifiche non ancora committate.

**Admin → Database → Manutenzione → Svuota cache delle statistiche** cambia
solo il namespace Stats. Le altre cache e i bucket delle delivery rimangono;
i dataset vengono rigenerati alle richieste successive. POST con autorizzazione
admin e CSRF. I risultati si aggiornano solo alla scadenza del TTL o dopo lo
svuotamento esplicito richiesto dall’admin. Edit, cambi di visibilità,
sospensioni, cancellazioni, blocchi di dominio e impostazioni non invalidano i
risultati salvati. Neppure il cambio d’ora/giorno interrompe il TTL. I filtri
attuali e le finestre UTC si applicano al successivo ricalcolo; questa politica
di cache non modifica i filtri delle query.
Aggiornare le cache di configurazione e route al deploy.

Ogni grafico carica i dati quando ti avvicini alla sua posizione nella pagina;
un errore può essere ritentato senza ricaricare gli altri. Le statistiche sul corpus rispettano le esclusioni
di visibilità e moderazione, inclusi account sospesi o eliminati e domini
bloccati. Tutte le statistiche aggregate includono anche gli account con
`discoverable=false` e `indexable=false`. Descrivono il corpus ancora
conservato, non tutto il Fediverso: retention e cancellazioni possono cambiare
le serie e uno zero non prova l'assenza storica di pubblicazioni.

### Conteggi storici degli hashtag

Il grafico hashtag somma post ed eventi pubblici ed è un'eccezione alle
statistiche sul corpus: i conteggi
giornalieri coprono 30 giorni e i mensili 24 mesi. Restano dopo la pulizia locale
e vengono corretti solo entro la più breve retention abilitata. Sono
approssimativi, usano la pubblicazione in UTC e l'ammissibilità al momento della
registrazione, senza ricalcoli retroattivi generali della moderazione. Il
dettaglio del tag usa i giornalieri in un piccolo trend Chart.js nell'intestazione,
senza tabella dati. Tendenze usa gli stessi bucket giornalieri per ticker SVG
a sette giorni: una query per massimo 100 tag e colonne stabili con Segui. Vedere la [configurazione](configuration.it.md#storico-persistente-degli-hashtag)
per popolamento automatico nella migrazione, reset opzionale e pulizia Database.

## Profilo e impostazioni

Nelle pagine dei profili e delle community, clicca o tocca l’avatar per
ingrandirlo nello stesso visualizzatore delle immagini dei post. Puoi aprirlo
anche da tastiera e chiuderlo con Esc. Il segnaposto con l’iniziale non si apre.

Apri **Impostazioni** dal menu utente o **Modifica profilo** sul tuo profilo.
Puoi aggiornare nome, biografia, avatar, copertina e fino a otto campi, condivisi
fra Link e Informazioni aggiuntive. Le immagini vengono mostrate in anteprima
prima del salvataggio. Le modifiche del profilo sono comunicate ai follower remoti.

Le preferenze permettono di scegliere lingua dell’interfaccia, fuso orario e
visibilità iniziale dei nuovi post. Con **Account protetto** approvi le richieste di follow.
Puoi scegliere se comparire nei suggerimenti e se consentire l’indicizzazione
dei tuoi post pubblici. Disattivare i suggerimenti lascia raggiungibile il profilo
tramite il suo indirizzo esatto.

In **Impostazioni → Account e privacy → Fuso orario**, **Automatico — dal dispositivo**
segue il fuso del browser, anche quando viaggi o cambi dispositivo. Puoi
scegliere un fuso specifico per usare sempre quello e tornare ad Automatico
in qualsiasi momento. I nuovi account e quelli aggiornati partono in Automatico.
La lingua dell'interfaccia è indipendente dal fuso scelto.

Messaggi, scadenze dei sondaggi e date dei profili seguono il tuo fuso.
Anche gli ospiti vedono gli orari nel fuso del proprio browser. Il rilevamento
non richiede permessi di geolocalizzazione; in Automatico, senza JavaScript,
cookie o un fuso valido si usa quello dell'istanza. Il cambio del fuso non
modifica le scadenze o gli istanti di pubblicazione.

## Notifiche e messaggi

La campanella apre le notifiche recenti; la pagina Notifiche contiene l’elenco
completo. I badge si aggiornano mentre la scheda è visibile. Le notifiche push
sono disponibili quando abilitate e autorizzate nel browser.

La sezione **Messaggi** raccoglie le conversazioni private. I messaggi di
testo aggiornano una sola notifica per conversazione. Ogni condivisione
riconosciuta ha una notifica distinta, anche se accompagnata da testo o se
lo stesso contenuto viene inviato più volte. La notifica apre la chat.

La chat segna come lette le notifiche fino all’ultimo messaggio ricevuto
apparso nella scheda visibile. Le successive restano da leggere. Inviare,
scaricare messaggi o leggere le notifiche generali lascia invariata la
posizione di lettura. Il thread segue l’ordine di arrivo sull’istanza,
mentre la data mostrata sul messaggio resta quella della pubblicazione originale.

Durante l’aggiornamento, le posizioni di lettura riferite a un messaggio
proprio vengono spostate sull’ultimo messaggio ricevuto disponibile che lo
precede, oppure azzerate se non ce ne sono. Le posizioni già valide e quelle
il cui messaggio è stato rimosso fisicamente restano invariate.

Un messaggio può includere un solo riferimento a un post, un profilo, un
evento o un hashtag. Chat e anteprime verificano la visibilità per chi legge.
Il riferimento a un hashtag esistente è separato dai tag che indicizzano i
post. Aprirlo non attiva il follow e la condivisione resta privata.

## Mondo, community ed eventi

**Mondo** mostra contenuti pubblici remoti già conosciuti dall’istanza. **Scopri**
propone account remoti da seguire. Queste pagine dipendono dai contenuti ricevuti
o recuperati dall’istanza, senza rappresentare un catalogo completo del Fediverso.

La sezione **Community** distingue le tue iscrizioni, le community locali e
quelle remote. **Eventi** mostra appuntamenti in arrivo e passati e permette
agli utenti autenticati di crearne. Per iscrizioni, campanelle, partecipazione
e interazioni con altri server, vedi la [guida alla federazione](federation.it.md).

## Gestire un’istanza

Gli amministratori gestiscono impostazioni, account, moderazione, domini
bloccati, code e manutenzione dal pannello di amministrazione. I moderatori
hanno accesso alle funzioni assegnate al loro ruolo; il ruolo di staff non dà
accesso al dettaglio delle risposte ai sondaggi di altri autori. **Questa istanza
→ Visibilità pubblica** controlla la consultazione web anonima e il feed
opzionale nella home degli ospiti (disattivo di default). Il feed mostra solo
i post ammessi dalla modalità scelta; vedi la
[guida di configurazione](administration.it.md#visibilità-pubblica-e-feed-nella-home).

Per installazione e aggiornamenti segui la [guida dedicata](install.it.md).
Per cron, manutenzione, retention e video consulta la
[configurazione](configuration.it.md); per i limiti correnti la
[roadmap](roadmap.it.md).
