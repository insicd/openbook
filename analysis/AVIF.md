# AVIF in ingresso, immagini a piena risoluzione e miniature

## Logica di salvataggio

Per ogni nuovo allegato locale si salva una sola immagine principale a piena risoluzione e, quando prevista, una sola miniatura. Il formato di ciascuna dipende dai codec disponibili sul server al momento della pubblicazione.

| File caricato | Principale con AVIF | Principale senza AVIF | Miniatura con AVIF | Miniatura senza AVIF, con WebP |
| --- | --- | --- | --- | --- |
| JPEG | AVIF 90 | JPEG 88 come oggi | AVIF 80 | WebP 88 |
| PNG | PNG lossless | PNG lossless | AVIF 80 | WebP 88 |
| WebP | AVIF 90 | WebP 88 come oggi | AVIF 80 | WebP 88 |
| AVIF statico | AVIF 90 | Upload rifiutato | AVIF 80 | Nessuna, upload rifiutato |
| GIF | GIF invariata | GIF invariata | Nessuna | Nessuna |
| Video | Flusso video attuale | Flusso video attuale | Poster JPEG se disponibile | Poster JPEG se disponibile |

La tabella presuppone che GD decodifichi la sorgente. Per produrre AVIF da JPEG o WebP basta poter scrivere AVIF. Per accettare un file AVIF servono sia lettura sia scrittura. La colonna senza AVIF indica un server privo dell'encoder. Il fallback WebP riguarda soltanto le miniature. Se manca anche WebP si usa il formato sorgente quando codificabile, altrimenti l'anteprima punta al file principale.

### Immagine principale

- **JPEG, WebP e AVIF.** Ricodificare direttamente in AVIF 90 a piena risoluzione. Per JPEG, [MediaUploader](../app/Infrastructure/Media/MediaUploader.php) applica prima rotazioni e riflessioni EXIF ai pixel. Se manca la scrittura AVIF o la codifica fallisce, conservare JPEG 88 per JPEG e WebP 88 per WebP. Rifiutare i nuovi upload AVIF senza supporto completo o se fallisce la ricodifica. Non salvare i byte grezzi dopo una codifica fallita. La conversione è con perdita anche per gli input WebP e AVIF lossless.
- **PNG.** Mantenere la ricodifica PNG lossless dell'immagine principale e preservare la trasparenza. La miniatura può usare compressione con perdita.
- Applicare la politica dell'immagine principale anche alle foto con lato massimo di 640 px, che non richiedono una miniatura. Creare entrambe le versioni dagli stessi pixel decodificati e orientati. La qualità è fissa, senza confronto del peso fra codec o conservazione di un secondo originale.
- Calcolare percorso, estensione, MIME, peso e dimensioni dal risultato effettivo della codifica. Conservare il nome di upload in `original_name`. Ad esempio, un JPEG convertito avrà percorso `.avif`, MIME `image/avif` e, in caso di rotazione di 90°, larghezza e altezza scambiate. Limitare la conversione a MediaUploader, evitando di cambiare il comportamento JPEG del trait per gli altri uploader.

## Perimetro

- Includere gli allegati locali di post e commenti, le copertine degli eventi e i commenti agli eventi. Usano tutti [MediaUploader](../app/Infrastructure/Media/MediaUploader.php). Includere creazione, modifica e pubblicazione differita dove previste.
- Generare una sola miniatura sulle nuove immagini con lato maggiore di 640 px. Mantenere proporzioni e arrotondamento attuali, senza ingrandimenti. Lasciare inalterati GIF, poster JPEG dei video e allegati remoti.
- Nessuna rigenerazione dello storico, nuova impostazione amministrativa, dipendenza obbligatoria o negoziazione per client. Il fallback dipende dal server. Un dispositivo incapace di leggere AVIF riceverebbe comunque AVIF da un server che lo genera.
- Avatar, copertine di profili e comunità, icone di istanza e sfondi usano flussi distinti. Restano fuori da questo intervento. Per estenderli vanno rivisti anche i validatori, i campi HTML, gli uploader dedicati e la mappa in [AssetStorage](../app/Infrastructure/Media/AssetStorage.php). La regola Laravel `image` attualmente installata esclude AVIF.

## 1. Formati disponibili e ingresso

Rifiutare i caricamenti non supportati nella validazione ordinaria, con errore sul file (422 REST). Non affidarsi al nome del file o al MIME dichiarato dal client.

- All’avvio dell’applicazione aggiungere `image/avif` tra i tipi consentiti. Riunire le mappe MIME/estensione delle immagini di [PostPublicationStager](../app/Application/Services/PostPublicationStager.php) e MediaUploader. Usare un unico elenco effettivo che filtri la configurazione secondo le capacità GD del processo corrente. Non congelare l'esito del controllo nella cache di configurazione creata dalla CLI. Verificare [imagetypes()](https://www.php.net/manual/en/function.imagetypes.php) e le funzioni GD disponibili. Separare le capacità di lettura e scrittura dalla mappa usata per servire file già presenti.
- Usare lo stesso elenco in [AttachmentRules](../app/Http/Requests/Posts/AttachmentRules.php), già condiviso tra web e REST, in UpdatePostRequest, StoreCommentRequest, StoreEventRequest e StoreEventCommentRequest. Allineare il [composer](../resources/views/composer/form.blade.php), il campo [copertina evento](../resources/views/events/create.blade.php) e `supported_mime_types` di [InstanceInfoController](../app/Http/Controllers/Federation/InstanceInfoController.php). Preservare i tipi audio e le condizioni sui video.
- Verificare anche la pubblicazione mista con video. Lo stager classifica il file e ne assegna l'estensione. Alla finalizzazione `storePrepared()` riapre il file e delega a `store()`. CLI e web possono avere codec differenti. Se mancano al secondo passaggio, gestire l'errore nel flusso della coda senza pubblicare allegati parziali.
- Aggiungere lettura e scrittura AVIF in [ManipulatesImagesWithGd](../app/Infrastructure/Media/Concerns/ManipulatesImagesWithGd.php). Validare la decodifica reale. Se GD fallisce, rifiutare la pubblicazione anziché salvare i byte grezzi con eventuali metadati privati. Verificare orientamento, trasparenza e assenza di metadati sulla copia pubblicata. Non promettere il mantenimento delle animazioni AVIF con GD.

Per gli AVIF a griglia generati da Apple ImageIO, `getimagesize()` può fallire anche su file validi. Nel caricamento immediato usare le dimensioni della bitmap decodificata. Durante la preparazione dei post con video, tentare la decodifica AVIF se la lettura delle dimensioni fallisce. Il campione sintetico [apple-grid.avif](../tests/Fixtures/Media/apple-grid.avif) riproduce il caso a 1536 × 1152.

## 2. Creazione e consegna della miniatura

In [MediaUploader](../app/Infrastructure/Media/MediaUploader.php) scegliere il suffisso e il formato della miniatura indipendentemente dal formato principale. Ridimensionare una volta dai pixel decodificati, preservando il canale alfa anche per WebP e AVIF. Provare gli encoder in ordine, fermandosi al primo risultato valido.

1. AVIF 80 con velocità GD predefinita, come nel benchmark.
2. WebP 88 se AVIF manca o la codifica fallisce.
3. Formato sorgente se disponibile e non già provato. Se la variante è impossibile da codificare, conservare il comportamento di [Media::thumbnailUrl()](../app/Infrastructure/Media/Media.php), che usa il media principale in sua assenza.

Controllare anche il buffer prodotto, perché [imageavif()](https://www.php.net/manual/en/function.imageavif.php) può restituire successo senza produrre l'immagine. Chiudere il buffer anche in caso di eccezione. Limitare il ripiego agli errori di codifica. Errori di scrittura o del database devono continuare ad annullare il salvataggio.

Preparare i byte e i percorsi effettivi della principale e della miniatura **prima** di chiamare [MediaStorage::storeFiles()](../app/Infrastructure/Media/MediaStorage.php). La funzione registra i percorsi da eliminare in caso di rollback. Se un tentativo AVIF passa a WebP, il percorso registrato deve essere quello WebP effettivamente scritto.

**Nessuna migration necessaria.** [MediaVariant](../app/Infrastructure/Media/MediaVariant.php) conserva già il percorso generato dal server. Per le varianti, [MediaFileResponder](../app/Infrastructure/Media/MediaFileResponder.php) può ricavare il MIME dall'estensione del percorso persistito mediante una mappa chiusa, con la regola precedente per eventuali percorsi storici non riconosciuti. Mantenere il MIME corretto anche dopo un cambio delle capacità GD. Evitare richieste allo storage per rilevare il formato.

Verificare separatamente il disco pubblico, gli URL diretti di object storage/CDN e il proxy applicativo. Per i primi due il server statico o lo storage deve fornire il Content-Type corretto. Per il proxy controllare GET e HEAD con `nosniff`. Non cambiano URL logici, autorizzazioni e regole di cancellazione.

## 3. Contratti e federazione

- Web e REST consumano già gli URL delle anteprime. In [OpenAPI](../docs/api/openapi.json) chiarire che `mediaMimeType` descrive `mediaUrl` e che `mediaPreviewUrl` può avere un altro formato o coincidere con l'originale. Il client può usare il Content-Type della risposta. Nessun campo aggiuntivo necessario.
- [NoteSerializer](../app/Federation/Serialization/NoteSerializer.php) pubblica URL e MIME dell'immagine principale. I poster video restano JPEG. Un JPEG o WebP convertito sarà esposto come AVIF sia in REST sia su ActivityPub. In caso di fallback entrambi esporranno il formato effettivo. La miniatura locale non sostituisce l'allegato federato.
- In ingresso [RemotePostObject](../app/Federation/Inbox/RemotePostObject.php) deduce il MIME degli URL .avif senza `mediaType` dalla stessa mappa usata in [RemoteAttachmentIngester](../app/Federation/Inbox/RemoteAttachmentIngester.php). Non richiedere GD per registrare un URL remoto.
- All'implementazione aggiornare le guide in italiano e inglese, i requisiti opzionali dell'hosting, OpenAPI e changelog.

## Verifiche e ordine di lavoro

1. **Ingresso AVIF.** Test con file reali per upload web e REST, modifica, commenti, eventi, staging con video, MIME errato, contenuto corrotto, codec assente, pubblicazione delle capacità e metadati ActivityPub. Simulare le capacità mancanti senza disabilitare le estensioni della macchina.
2. **Immagini principali.** Verificare JPEG con tutte le orientazioni EXIF, assenza di GPS, conversione AVIF 90, fallback JPEG 88 e WebP 88, PNG lossless con trasparenza e WebP convertito in AVIF 90. Controllare che MIME e dimensioni corrispondano al file pubblicato anche via REST e ActivityPub. Coprire anche le immagini piccole senza variante.
3. **Miniature e consegna.** Testare la selezione degli encoder e gli errori a runtime, verificare byte decodificabili, dimensioni, alfa, estensione e MIME. Coprire lato 640 e 641, foto verticali, GIF, poster JPEG, anteprime storiche, URL REST, proxy, storage diretto e rollback. Estendere [MediaUploaderTest](../tests/Feature/Media/MediaUploaderTest.php) e [ObjectStorageImagesTest](../tests/Feature/Media/ObjectStorageImagesTest.php).
4. **Verifica finale.** Provare sul server di destinazione un post con quattro foto, controllare tempi e memoria, quindi eseguire la suite completa. Il benchmark locale misura solo la codifica. AVIF 80 ha richiesto circa 20–52 ms per miniatura contro 13–20 ms per WebP 88. Sulle tre foto AVIF 80 resta sotto il peso di JPEG 88. In una prova separata a piena risoluzione su due JPEG, la mediana di tre codifiche AVIF 90 è stata di 603 ms per il lago e 888 ms per Einstein, contro 29 e 53 ms per JPEG 88. Sul ritratto il file AVIF 90 è risultato più pesante del JPEG caricato. Questi tempi escludono decodifica, ridimensionamento e storage.

## Limite noto

La ricodifica GD perde la Gain Map e il profilo ICC originale. Un test sintetico con un AVIF a 10 bit BT.2020 PQ ha prodotto un AVIF a 8 bit BT.709 sRGB. La qualità 90 riguarda la compressione. Per mantenere l’HDR delle sorgenti compatibili occorre attivare libvips.

## Backend opzionale libvips

Il percorso GD resta predefinito. Il container Debian Trixie compila GD con
AVIF e non distribuisce libvips. Nella pagina Immagini, riservata agli
amministratori, salvare abilitazione e percorso tramite InstanceSettings
come per FFmpeg. Verificare prima del salvataggio libvips 8.19+, lettori
JPEG, Ultra HDR, PNG, WebP e HEIF, scrittura PNG e conversione reale AVIF
10 bit. Ripetere il controllo nella pagina, senza avviare sonde a ogni richiesta.

Con libvips attivo, usare la CLI senza shell per l’immagine principale e la
miniatura, con timeout. Usare AVIF 90 e 80 rispettivamente, come per GD,
con profondità a 10 bit. Mantenere orientamento, trasparenza e regole
di storage. Conservare solo i profili colore necessari, eliminare EXIF e XMP.
Le GIF seguono il percorso invariato. Il JPEG Ultra HDR esportato da Foto e
quello caricato con Safari hanno prodotto AVIF PQ con libvips 8.19.0 su macOS.
La lettura HEIC rimane fuori perimetro. Il risultato HDR dipende dalla sorgente.

Se il processo fallisce durante un upload, scartare entrambi i risultati e
riprovare con GD, registrando un avviso senza metadati personali. In assenza
di un decoder valido rifiutare il file. Verificare anche la pubblicazione
differita sullo stesso ambiente e il funzionamento senza AVIF in GD.
