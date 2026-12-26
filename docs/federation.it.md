> [OpenBook](README.it.md) · [English](federation.md)

# Gestire la federazione

La timeline **Mondo** mostra i post pubblici remoti che la tua istanza conosce.
Due istanze possono mostrare risultati diversi anche se funzionano entrambe.
Per capire se manca qualcosa, parti da un post specifico e dal suo pubblico.

Per confrontare le funzionalità con quelle di un altro server, consulta la [tabella delle FEP](standards.it.md).

## Cosa arriva alla tua istanza

I follow degli utenti, le community, le menzioni, le risposte e i relay
portano nuovi contenuti. La visita di un profilo può recuperarne altri.
La ricerca di un account per indirizzo completo o di un post per URL permette
di verificare un caso preciso. I blocchi del dominio continuano a valere.

Quando un autore modifica o elimina un contenuto, le copie sugli altri
server possono aggiornarsi in momenti diversi. Le discussioni possono
essere incomplete se un server non inoltra una risposta o se l’origine
non è verificabile. L’apertura del dettaglio può recuperare altre risposte.

## Cosa possono vedere gli altri server

| Contenuto | Cosa aspettarsi |
|---|---|
| Post e commenti | Le risposte coinvolgono l’autore del post, la persona a cui si risponde e le persone menzionate. Gli altri server possono mostrare conteggi diversi. |
| Citazioni | Mastodon e altri server compatibili con FEP-044f ricevono l’approvazione automatica per i post locali pubblici, anche nelle community pubbliche. L’approvazione può richiedere più cicli del cron. |
| Messaggi privati | Valgono le preferenze del destinatario. Condividere un link non concede accesso al contenuto. Alcune app mostrano solo il link. |
| Collezioni | Le istanze OpenBook scambiano raccolte pubbliche di post e profili. Mastodon può mostrare solo una parte dei profili se manca l’autorizzazione. |
| Community | La pubblicazione dipende dall’iscrizione e dal server di origine. I sondaggi locali non si pubblicano nelle community remote. |
| Sondaggi ed eventi | Il server di origine aggiorna i risultati dei voti e determina quali risposte o partecipazioni accetta. |
| Foto | OpenBook importa fino a 20 allegati. Per le immagini remote conserva il riferimento scelto. Se il file sparisce all’origine, la copia locale del post può restare senza foto. |

Il permesso di citazione viene ritirato se il post è eliminato o perde la
visibilità pubblica. Il link può restare nelle copie già consegnate. Dal sito
e dalle app OpenBook si possono citare anche post non elencati, purché fuori
dalle community private.

La [visibilità per i visitatori](administration.it.md#visibilità-pubblica-e-feed-nella-home)
controlla la consultazione anonima sul sito. Chiudere il sito agli ospiti
non interrompe la federazione. Per gestire un dominio usa **Moderazione →
Domini bloccati**.

## Quando usare un relay

Un relay amplia la scelta di contenuti anche su un’istanza con pochi utenti.
Prima di attivarlo considera il volume aggiuntivo da conservare e moderare.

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

## Segnalazioni da altri server

In **Segnalazioni** distingui i casi locali da quelli federati. Il mittente
visualizzato può essere il server che ha inoltrato il caso. Le anteprime
rispettano i permessi di chi legge, anche per lo staff.

- La ricezione non avvisa la persona segnalata e non applica sanzioni.
- Segnare il caso come esaminato lo lascia aperto. Puoi archiviarlo senza
  interventi o chiuderlo dopo aver gestito l’account.
- Verifica la selezione prima di eliminare contenuti. Eliminare un evento
  rimuove anche i suoi commenti e allegati. La motivazione resta riservata.

OpenBook non invia segnalazioni ad altri server né sincronizza gli esiti.
Consulta i [tempi di conservazione](maintenance.it.md#conservazione-delle-segnalazioni).

## Blocchi personali

I blocchi personali valgono localmente anche se il server remoto li ignora.
OpenBook invia `Block` e `Undo` all’inbox personale dell’account remoto, se
disponibile, e riceve entrambe le attività per gli account locali. Se un altro
server non recepisce la modifica, controlla la coda delle consegne. Il blocco
personale non sospende l’account e non blocca il dominio.

## Se un’interazione tarda ad arrivare

1. Controlla se riguarda un solo dominio, verifica pubblico e blocchi.
2. Verifica HTTPS e orologio dell’istanza. Controlla **Code e processi**
   e l’ultima esecuzione del [cron](maintenance.it.md).
3. Per una copia locale incompleta prova **Recupera aggiornamenti** sul post.
   Se il problema è più esteso segui la [diagnosi](troubleshooting.it.md).

Per il trasferimento di un account e l’importazione dei seguiti consulta
la [guida all’uso](usage.it.md#arrivare-su-openbook-da-un-altro-server).

## Eliminazione degli account

Dal sito, dal pannello di amministrazione o da un’app, la cancellazione revoca
subito gli accessi e rimuove i contenuti locali. OpenBook accoda un `Delete`
ActivityPub per le inbox note di follower, account seguiti e interlocutori
dei messaggi privati su altri server. Ogni inbox condivisa riceve un solo
avviso. I domini bloccati sono esclusi. Anche altri server possono avere copie.

Mantieni attivo il cron ordinario. La fase `openbook:deliver` riprova le
consegne fallite ed elimina la chiave di firma cifrata quando tutte le
consegne sono concluse o hanno esaurito i tentativi. Dopo sette giorni
la firma si ferma e il primo ciclo utile elimina la chiave anche se un job
è andato perso. Se mancano avvisi, controlla le consegne fallite. La ricezione
dell’avviso non conferma la rimozione delle copie.
