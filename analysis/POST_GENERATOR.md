# Applicazione di origine dei post

## Scopo e perimetro

OpenBook registra, quando disponibile, il software che ha creato un post.
Il dato permette di mostrare «Pubblicato tramite ImagoBook (iOS)» e di contare
le pubblicazioni per applicazione, piattaforma e versione.

Il client dichiara liberamente questi valori. Chiunque può dichiarare il nome
di un'altra app. Il generatore è quindi informativo e non conferisce privilegi.
Nessuna deduzione da OAuth, User-Agent o dispositivo. Il client può ometterlo
anche per scelta di privacy. Il progetto copre solo il server e il web di
OpenBook. Sono esclusi client mobile, commenti, messaggi privati e rilanci.
Una citazione che crea un nuovo post ha un generatore proprio.

## Contratto REST

Un solo schema opzionale `PostGenerator` per `NewPost.postGenerator` e
`Post.postGenerator`. Il client può inviare questo frammento alla creazione.

```json
{
  "postGenerator": {
    "name": "ImagoBook",
    "version": "0.1.0",
    "platform": "iOS"
  }
}
```

| Proprietà | Limite in caratteri | Colonna | ActivityStreams |
| --- | ---: | --- | --- |
| `name` | 64 | `software` | `name` |
| `platform` | 32 | `platform` | `operatingSystem` |
| `version` | 32 | `version` | `softwareVersion` |

Tutte le proprietà sono facoltative, anche singolarmente. Accettare testo
semplice, senza enum di piattaforme o vincoli SemVer. Ignorare valori nulli
o vuoti dopo il trim. Nessun dato utile equivale a generatore assente.
Validare i limiti in scrittura, sia per JSON sia per multipart. Mantenere
compatibili i client che inviano solo i campi già esistenti.

In OpenAPI `version` è `writeOnly`. Ometterla da ogni risposta REST, inclusa
quella di creazione e le rappresentazioni annidate. Se resta solo la versione,
omettere l'intero oggetto in lettura. Non aggiungere endpoint. Applicare le
stesse autorizzazioni del post e prevenire query per singola riga nelle liste.

## Persistenza e pubblicazione

- Tabella `posts_generator` con `post_id` UUID, chiave primaria e chiave
  esterna verso `posts.id` con cancellazione a cascata. Le tre colonne della
  tabella sopra sono nullable. Nessun catalogo, nessuna modifica a `posts`,
  nessun recupero retroattivo. Inserire al massimo una riga per post.
- Il controller web assegna `OpenBook`, `Web` e `config('openbook.version')`
  alla creazione. Non assegnare questa origine ai client REST privi di dati.
- Passare i valori a `PostSubmission`. Per i video conservarli nello snapshot
  di `PostPublicationStager` al momento dell'invio, anche se la versione del
  server cambia prima della pubblicazione. `PendingPostFinalizer` passa già il
  payload a `PostComposer`. Salvare il generatore nella stessa transazione
  del post. I tentativi successivi non devono duplicarlo.
- Conservare l'origine iniziale anche dopo modifiche da altre app o aggiornamenti
  federati. I post precedenti e le vecchie pubblicazioni in attesa restano validi.
- La cancellazione logica locale elimina esplicitamente il generatore,
  come per la posizione. La cascata copre la rimozione fisica del post.
- Indice `(software, platform, version)`. Su 30.000 post sintetici, con
  `EXPLAIN` MySQL i conteggi globali per software e per tutte e tre le
  dimensioni passano da scansione della tabella con tabella temporanea
  a scansione del solo indice. Per una finestra temporale con distinzione
  locale/remoto il piano parte invece dai post e usa la chiave primaria
  del generatore. I risultati delle query definitive sono riportati in fondo.

## Federazione

Usare [generator di ActivityStreams](https://www.w3.org/TR/activitystreams-vocabulary/#dfn-generator)
sull'oggetto del post, anche quando viene letto direttamente. Il frammento seguente mostra il formato previsto.

```json
{
  "@context": [
    "https://www.w3.org/ns/activitystreams",
    {
      "softwareVersion": "https://schema.org/softwareVersion",
      "operatingSystem": "https://schema.org/operatingSystem"
    }
  ],
  "type": "Note",
  "generator": {
    "type": "Application",
    "name": "ImagoBook",
    "softwareVersion": "0.1.0",
    "operatingSystem": "iOS"
  }
}
```

Integrare le [estensioni JSON-LD](https://www.w3.org/TR/activitystreams-core/#extensibility)
nel contesto esistente. Inviare solo i valori disponibili, **versione inclusa**.
La versione di un post pubblico è quindi consultabile via ActivityPub anche
se omessa dalle REST e dall'interfaccia. Altri server possono ignorare questi
metadati. Rispettare visibilità e destinatari del post.

In ingresso leggere i valori supportati dall'oggetto incorporato. Ignorare
dati malformati senza scartare il post. Nessun fetch di link, creazione di
attori o rendering HTML dei valori ricevuti.

## Sprint e verifiche

1. **Persistenza e web**. Migration reversibile, modello e relazione,
   pubblicazione immediata e differita. Testare dati parziali o assenti,
   transazione, modifica, retry e cancellazione. Verificare SQLite e MySQL.
2. **REST**. Validazione, lettura, OpenAPI e guide. Testare vecchi client,
   multipart, campi opzionali e assenza di versione nelle risposte.
3. **Federazione**. Serializzazione e importazione. Testare andata e ritorno,
   aggiornamenti, metadati incompleti e isolamento dei messaggi privati.
4. **Dettaglio web**. Solo nel dettaglio, testo piccolo, corsivo, secondario
   e allineato a destra. Mostrare il nome e, se presente, la piattaforma.
   Senza nome omettere la dicitura. Nessuna versione, tooltip o voce in timeline.
5. **Statistiche amministrative**. Contare i post per software, piattaforma
   e versione, distinguendo autori locali e remoti. Rendere esplicita la
   natura dichiarativa dei dati. Verificare accesso, conteggi e piani MySQL.

## Statistiche amministrative

- Pagina dedicata in Admin → Applicazioni, riservata agli amministratori.
  Il dettaglio delle versioni resta fuori dai dataset delle statistiche generali.
- Periodo mobile di 7, 30 (predefinito) o 90 giorni, per data di pubblicazione.
  Riutilizzare i filtri di `StatsQuery` sui post pubblici, incluse le esclusioni
  per moderazione e community private. Contare solo i post con un generatore.
- Mostrare il totale per applicazione, per piattaforma oppure per combinazione
  applicazione/piattaforma/versione. Distinguere le stringhe esatte e mostrare
  esplicitamente i campi mancanti. Separare i post per origine locale o remota
  dell’autore in base a `actors.is_local`. Per i remoti la copertura dipende dai post
  presenti sull’istanza. Le quantità misurano post, non utenti o installazioni.
- Una sola aggregazione su richiesta, ordinata per numero di post e poi per
  campi del gruppo. Pagine da 25 righe senza conteggio aggiuntivo dei gruppi.
- Con 30.000 post sintetici, MySQL ha usato la chiave primaria di
  `posts_generator` per il join in tutte le nove combinazioni di periodo e
  raggruppamento. L’indice composito utile per i conteggi globali non è stato
  scelto per queste query filtrate per periodo.
