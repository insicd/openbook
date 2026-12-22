# AVIF in ingresso, immagini a piena risoluzione e miniature

## Logica di salvataggio

ActivityPub usa sempre il file principale come URL primario. Per i nuovi upload HDR compatibili con libvips, Web e REST preferiscono una seconda codifica a piena risoluzione in AVIF.

Mastodon Uno 5.0.4 non visualizza l’allegato AVIF e ImagoBook su iPhone può mostrare la base SDR del JPEG Ultra HDR. Generare AVIF 90 a 10 bit e JPEG Ultra HDR 90 dalla sorgente, prima della scrittura. Registrare l’AVIF come variante `hdr` in media_variants anche sotto 640 px. Usare URL distinti e stabili anche dopo la disattivazione di libvips. Nessuna negoziazione HTTP. In assenza della variante servire la principale anche sul Web e via REST. Verificare MIME e URL per ciascun canale, rotazione, rollback e cancellazione di tutte le varianti.

| File caricato | Principale con libvips | Principale con GD | Miniatura |
| --- | --- | --- | --- |
| JPEG Ultra HDR o AVIF HDR riconosciuto senza alfa | JPEG Ultra HDR 90 + variante AVIF HDR 90 | WebP 91 SDR | AVIF 80, HDR con libvips se supportato |
| JPEG, WebP o AVIF SDR | WebP 91 | WebP 91 | AVIF 80 |
| WebP o AVIF con alfa | WebP 91 | WebP 91 | AVIF 80 |
| PNG | PNG lossless | PNG lossless | AVIF 80 |
| GIF | Invariata | Invariata | Nessuna |
| Video | Flusso video attuale | Flusso video attuale | Poster JPEG se disponibile |

### Immagine principale

- **Riconoscimento.** Con libvips leggere l’intestazione prima della ricodifica. Usare la Gain Map riconosciuta o le caratteristiche di trasferimento CICP PQ (16) e HLG (18). I 10 bit da soli non indicano HDR. Conservare il profilo ICC e la Gain Map per il JPEG Ultra HDR. Se la foto richiede una trasformazione EXIF, ricostruire prima i pixel HDR in scRGB su un file temporaneo privato e rigenerare la mappa dopo la rotazione. La sola operazione autorot lascia la mappa originale disallineata. Un lettore JPEG tradizionale vede la base SDR. Non possiamo garantire che i server remoti conservino la Gain Map dopo una ricodifica.
- **Trasparenza.** In presenza di alfa privilegiare WebP rispetto al JPEG anche a costo di perdere l’HDR. I PNG restano separati.
- **GD.** Applicare l’orientamento EXIF dei JPEG. Se manca WebP o la scrittura fallisce, usare JPEG 88 per JPEG e PNG per WebP o AVIF decodificabili, per conservare l’alfa. Accettare AVIF se è possibile decodificarlo. Non salvare i byte grezzi dopo una conversione fallita.
- **PNG.** Mantenere la ricodifica PNG lossless dell'immagine principale e preservare la trasparenza. La miniatura può usare compressione con perdita.
- Applicare la politica dell'immagine principale anche alle foto con lato massimo di 640 px, che non richiedono una miniatura. Produrre tutte le versioni con lo stesso orientamento e qualità fisse.
- Calcolare percorso, estensione, MIME, peso e dimensioni dal risultato effettivo della codifica. Conservare il nome di upload in `original_name`. Ad esempio, un JPEG convertito avrà percorso `.webp`, MIME `image/webp` e, in caso di rotazione di 90°, larghezza e altezza scambiate. Limitare la conversione a MediaUploader, evitando di cambiare il comportamento JPEG del trait per gli altri uploader.

## Perimetro

- Includere gli allegati locali di post e commenti, le copertine degli eventi e i commenti agli eventi. Usano tutti [MediaUploader](../app/Infrastructure/Media/MediaUploader.php). Includere creazione, modifica e pubblicazione differita dove previste.
- Generare una sola miniatura sulle nuove immagini con lato maggiore di 640 px. Mantenere proporzioni e arrotondamento attuali, senza ingrandimenti. Lasciare inalterati GIF, poster JPEG dei video e allegati remoti.
- Nessuna rigenerazione dello storico, dipendenza obbligatoria o negoziazione per client. Il fallback dipende dal server. Per le foto HDR con variante, anche mediaUrl richiede un lettore AVIF.
- Avatar, copertine di profili e comunità, icone di istanza e sfondi usano flussi distinti. Restano fuori da questo intervento. Per estenderli vanno rivisti anche i validatori, i campi HTML, gli uploader dedicati e la mappa in [AssetStorage](../app/Infrastructure/Media/AssetStorage.php). La regola Laravel `image` attualmente installata esclude AVIF.

## 1. Formati disponibili e ingresso

Rifiutare i caricamenti non supportati nella validazione ordinaria, con errore sul file (422 REST). Non affidarsi al nome del file o al MIME dichiarato dal client.

- All’avvio dell’applicazione aggiungere `image/avif` tra i tipi consentiti. Riunire le mappe MIME/estensione delle immagini di [PostPublicationStager](../app/Application/Services/PostPublicationStager.php) e MediaUploader. Usare un unico elenco effettivo che filtri la configurazione secondo le capacità GD del processo corrente e l’attivazione di libvips. Non congelare l'esito del controllo nella cache di configurazione creata dalla CLI. Verificare [imagetypes()](https://www.php.net/manual/en/function.imagetypes.php) e le funzioni GD disponibili. Separare le capacità di lettura e scrittura dalla mappa usata per servire file già presenti.
- Usare lo stesso elenco in [AttachmentRules](../app/Http/Requests/Posts/AttachmentRules.php), già condiviso tra web e REST, in UpdatePostRequest, StoreCommentRequest, StoreEventRequest e StoreEventCommentRequest. Allineare il [composer](../resources/views/composer/form.blade.php), il campo [copertina evento](../resources/views/events/create.blade.php) e `supported_mime_types` di [InstanceInfoController](../app/Http/Controllers/Federation/InstanceInfoController.php). Preservare i tipi audio e le condizioni sui video.
- Verificare anche la pubblicazione mista con video. Lo stager classifica il file e ne assegna l'estensione. Alla finalizzazione `storePrepared()` riapre il file e delega a `store()`. CLI e web possono avere codec differenti. Se mancano al secondo passaggio, gestire l'errore nel flusso della coda senza pubblicare allegati parziali.
- Aggiungere lettura e scrittura AVIF in [ManipulatesImagesWithGd](../app/Infrastructure/Media/Concerns/ManipulatesImagesWithGd.php). Validare la decodifica reale. Se GD fallisce, rifiutare la pubblicazione anziché salvare i byte grezzi con eventuali metadati privati. Verificare orientamento, trasparenza e assenza di metadati sulla copia pubblicata. Non promettere il mantenimento delle animazioni AVIF con GD.

Per gli AVIF a griglia generati da Apple ImageIO, `getimagesize()` può fallire anche su file validi. Nel caricamento immediato usare le dimensioni della bitmap decodificata. Durante la preparazione dei post con video, tentare la decodifica AVIF se la lettura delle dimensioni fallisce. Il campione sintetico [apple-grid.avif](../tests/Fixtures/Media/apple-grid.avif) riproduce il caso a 1536 × 1152.

## 2. Creazione e consegna della miniatura

In [MediaUploader](../app/Infrastructure/Media/MediaUploader.php) scegliere il suffisso e il formato della miniatura indipendentemente dal formato principale. Ridimensionare una volta dai pixel decodificati, preservando il canale alfa anche per WebP e AVIF. Provare gli encoder in ordine, fermandosi al primo risultato valido.

1. AVIF 80 con velocità GD predefinita, come nel benchmark.
2. WebP 88 se AVIF manca o la codifica fallisce.
3. JPEG 88 per JPEG, PNG negli altri casi. Se la variante è impossibile da codificare, conservare il comportamento di [Media::thumbnailUrl()](../app/Infrastructure/Media/Media.php), che usa il media principale in sua assenza.

Controllare anche il buffer prodotto, perché [imageavif()](https://www.php.net/manual/en/function.imageavif.php) può restituire successo senza produrre l'immagine. Chiudere il buffer anche in caso di eccezione. Limitare il ripiego agli errori di codifica. Errori di scrittura o del database devono continuare ad annullare il salvataggio.

Preparare i byte e i percorsi effettivi della principale e di tutte le varianti **prima** di chiamare [MediaStorage::storeFiles()](../app/Infrastructure/Media/MediaStorage.php). La funzione registra i percorsi da eliminare in caso di rollback. Se un tentativo AVIF passa a WebP, il percorso registrato deve essere quello WebP effettivamente scritto.

**Nessuna migration necessaria.** [MediaVariant](../app/Infrastructure/Media/MediaVariant.php) conserva già il percorso generato dal server. Per le varianti, [MediaFileResponder](../app/Infrastructure/Media/MediaFileResponder.php) può ricavare il MIME dall'estensione del percorso persistito mediante una mappa chiusa, con la regola precedente per eventuali percorsi storici non riconosciuti. Mantenere il MIME corretto anche dopo un cambio delle capacità GD. Evitare richieste allo storage per rilevare il formato.

Verificare separatamente il disco pubblico, gli URL diretti di object storage/CDN e il proxy applicativo. Per i primi due il server statico o lo storage deve fornire il Content-Type corretto. Per il proxy controllare GET e HEAD con `nosniff`. Non cambiano URL logici, autorizzazioni e regole di cancellazione.

## 3. Contratti e federazione

- Web e REST consumano già gli URL delle anteprime. In [OpenAPI](../docs/api/openapi.json) chiarire che `mediaMimeType` descrive `mediaUrl` e che `mediaPreviewUrl` può avere un altro formato o coincidere con l'originale. Il client può usare il Content-Type della risposta. Nessun campo aggiuntivo necessario.
- ActivityPub pubblica un solo allegato con URL e MIME della principale. I poster video restano JPEG. REST espone la variante HDR come `image/avif`.
- In ingresso [RemotePostObject](../app/Federation/Inbox/RemotePostObject.php) deduce il MIME degli URL .avif senza `mediaType` dalla stessa mappa usata in [RemoteAttachmentIngester](../app/Federation/Inbox/RemoteAttachmentIngester.php). Non richiedere GD per registrare un URL remoto.
- All'implementazione aggiornare le guide in italiano e inglese, i requisiti opzionali dell'hosting, OpenAPI e changelog.

## Verifiche e ordine di lavoro

1. **Ingresso AVIF.** Test con file reali per upload web e REST, modifica, commenti, eventi, staging con video, MIME errato, contenuto corrotto, codec assente, pubblicazione delle capacità e metadati ActivityPub. Simulare le capacità mancanti senza disabilitare le estensioni della macchina.
2. **Immagini principali.** Verificare JPEG con tutte le orientazioni EXIF, assenza di GPS, conversione WebP 91, fallback JPEG 88 o PNG, PNG lossless e JPEG Ultra HDR 90. Controllare che MIME e dimensioni corrispondano al file pubblicato anche via REST e ActivityPub. Coprire anche le immagini piccole senza variante.
3. **Miniature e consegna.** Testare la selezione degli encoder e gli errori a runtime, verificare byte decodificabili, dimensioni, alfa, estensione e MIME. Coprire lato 640 e 641, foto verticali, GIF, poster JPEG, anteprime storiche, URL REST, proxy, storage diretto e rollback. Estendere [MediaUploaderTest](../tests/Feature/Media/MediaUploaderTest.php) e [ObjectStorageImagesTest](../tests/Feature/Media/ObjectStorageImagesTest.php).
4. **Verifica finale.** Provare sul server di destinazione un post con quattro foto, controllare tempi e memoria, quindi eseguire la suite completa. Il benchmark locale misura solo la codifica. AVIF 80 ha richiesto circa 20–52 ms per miniatura contro 13–20 ms per WebP 88. Sulle tre foto AVIF 80 resta sotto il peso di JPEG 88. In una prova separata a piena risoluzione su due JPEG, la mediana di tre codifiche AVIF 90 è stata di 603 ms per il lago e 888 ms per Einstein, contro 29 e 53 ms per JPEG 88. Sul ritratto il file AVIF 90 è risultato più pesante del JPEG caricato. Questi tempi escludono decodifica, ridimensionamento e storage.

## Limite noto

La ricodifica GD perde la Gain Map e il profilo ICC originale. Un test sintetico con un AVIF a 10 bit BT.2020 PQ ha prodotto un AVIF a 8 bit BT.709 sRGB. Per mantenere l’HDR delle sorgenti compatibili occorre attivare libvips.

## Backend opzionale libvips

Il percorso GD resta predefinito. Il container Debian Trixie compila GD con
AVIF e non distribuisce libvips. Nella pagina Immagini, riservata agli
amministratori, salvare abilitazione e percorso tramite InstanceSettings
come per FFmpeg. Verificare prima del salvataggio libvips 8.19+, lettori
JPEG, Ultra HDR, PNG, WebP e HEIF, scrittura PNG, WebP e Ultra HDR, vipsheader e conversione reale AVIF
10 bit. Ripetere il controllo nella pagina, senza avviare sonde a ogni richiesta.

Con libvips attivo, usare la CLI senza shell per l’immagine principale e le
varianti, con timeout. Codificare le anteprime AVIF 80 a 10 bit. Mantenere orientamento, trasparenza e regole
di storage. Conservare solo i profili colore necessari, eliminare EXIF e XMP personali, mantenendo i metadati tecnici HDR.
Le GIF seguono il percorso invariato. Sul JPEG Ultra HDR esportato da Foto abbiamo verificato la lettura HDR con libultrahdr, la base SDR con GD e la miniatura AVIF PQ con libvips 8.19.0 su macOS.
La lettura HEIC rimane fuori perimetro. Il risultato HDR dipende dalla sorgente.

Se fallisce solo la variante AVIF a piena risoluzione, registrare un avviso
e mantenere il JPEG Ultra HDR anche per Web e REST. Se fallisce la conversione
della principale o della miniatura, scartare i risultati di libvips e
riprovare con GD, registrando un avviso senza metadati personali. In assenza
di un decoder valido rifiutare il file. Verificare anche la pubblicazione
differita sullo stesso ambiente e il funzionamento senza AVIF in GD.

## 5. Allegati HDR tra istanze

Il JPEG Ultra HDR resta leggibile dai software che accettano solo un URL
per allegato. Alcuni client ne mostrano solo la base SDR. Per questi client
l’istanza ricevente può scegliere l’AVIF HDR già generato dal mittente.

1. Per post, commenti, eventi e risposte agli eventi mantenere un unico
   allegato con URL stringa, MIME e testo alternativo invariati. Solo se
   esiste la variante locale HDR, aggiungere [schema:encoding](https://schema.org/encoding)
   come `schema:ImageObject`, con `schema:encodingFormat` pari a `image/avif`
   e `schema:contentUrl` a piena risoluzione. Dichiarare il prefisso
   `schema` sull’allegato. È una convenzione OpenBook, non una garanzia
   che un qualsiasi AVIF ricevuto sia HDR.
2. In ingresso preferire l’alternativa AVIF valida del JPEG. Per gli array
   di Link descritti dalla [bozza FEP-1311](https://fediverse.codeberg.page/fep/fep/1311/#multiple-media-versions)
   scegliere una sola rappresentazione compatibile con il tipo di allegato.
   Preferire la risoluzione maggiore, poi AVIF per le foto a parità di area
   anche se le misure mancano. A parità di preferenza rispettare l’ordine.
   Ignorare le alternative malformate e mantenere il file principale valido.
3. Salvare solo URL e MIME selezionati nel media remoto. Nessun download,
   migration o variante remota. Il fallback avviene durante la selezione,
   non dopo un eventuale errore HTTP del CDN. Web e REST mantengono il
   comportamento attuale, con lo stesso URL per anteprima e dettaglio remoti.
   Nessuna modifica alle miniature o ai poster video.
4. Verificare ciclo di andata e ritorno, URL non validi, risoluzioni diverse,
   aggiornamenti e compatibilità con allegati tradizionali. Nessuna
   rigenerazione dello storico.
