> [OpenBook](README.it.md) · [English](standards.md)

# Quali proposte del Fediverso supporta OpenBook?

Le [Fediverse Enhancement Proposals](https://fep.swf.pub/) (FEP) descrivono
come software diversi possono scambiarsi informazioni. Alcune sono ancora
in bozza. La copertura qui indica cosa puoi aspettarti da OpenBook, senza
certificare la conformità a ogni requisito.

**Bidirezionale** indica che OpenBook invia e riceve i dati descritti.
**Ricezione** e **pubblicazione** indicano un solo verso. **Parziale**
segnala una differenza importante tra i due versi o un limite di applicazione.

## Proposte di riferimento

| Proposta | Argomento | Copertura | Cosa aspettarsi |
|---|---|---|---|
| [FEP-044f](https://fep.swf.pub/fep/044f/fep-044f.html) | Consenso alle citazioni | Parziale | OpenBook approva automaticamente le richieste valide per citare post locali pubblici. Quando un utente locale cita un post remoto, OpenBook invia il riferimento senza chiedere l’autorizzazione al server di origine. |
| [FEP-e232](https://fep.swf.pub/fep/e232/fep-e232.html) | Link a oggetti | Ricezione | Nei messaggi privati riconosce i link strutturati in `tag`. In uscita usa `attachment` e un link leggibile. La condivisione mantiene i permessi di lettura originali. |
| [FEP-1b12](https://fep.swf.pub/fep/1b12/fep-1b12.html) | Community | Bidirezionale | Gli utenti possono seguire community remote e inviare post. Le community locali ridistribuiscono ai follower i contributi accettati. |
| [FEP-7aa9](https://fep.swf.pub/fep/7aa9/fep-7aa9.html) | Collezioni pubbliche | Bidirezionale | Scambia raccolte e gestisce richieste di inclusione e revoche. Per i profili senza `canFeature`, OpenBook ammette riferimenti pubblici che Mastodon può omettere. |
| [FEP-5feb](https://fep.swf.pub/fep/5feb/fep-5feb.html) | Consenso alla ricerca | Parziale | Pubblica e legge la preferenza `indexable`. Nella ricerca per parole chiave la applica ai post pubblici locali. I post pubblici remoti già noti possono comparire anche con `indexable: false`. |
| [FEP-ee3a](https://fep.swf.pub/fep/ee3a/fep-ee3a.html) | Dati di scatto | Bidirezionale | Mostra i dati tecnici ricevuti con le foto. Se l’autore attiva la condivisione, pubblica i dati disponibili per le nuove foto, esclusi GPS, data e numeri di serie. |
| [FEP-1311](https://fep.swf.pub/fep/1311/fep-1311.html) | Varianti di un allegato | Ricezione | Tra i link compatibili sceglie la risoluzione dichiarata più alta e a parità preferisce AVIF. In uscita usa un URL principale e segnala l’eventuale variante HDR AVIF tramite `schema:encoding`. |
| [FEP-8a8e](https://fep.swf.pub/fep/8a8e/fep-8a8e.html) | Eventi | Parziale | Scambia titolo, orari, luogo e stato degli eventi. Le modalità di partecipazione possono variare tra piattaforme. |
| [FEP-ae0c](https://fep.swf.pub/fep/ae0c/fep-ae0c.html) | Relay | Bidirezionale | Come client di relay Mastodon e LitePub può ricevere contenuti e pubblicare post locali pubblici. L’amministratore sceglie le due direzioni separatamente. |

## Altre funzioni compatibili

Per queste proposte la tabella indica solo i comportamenti comuni verificati
in OpenBook.

| Proposta | Argomento | Copertura | Cosa aspettarsi |
|---|---|---|---|
| [FEP-7628](https://fep.swf.pub/fep/7628/fep-7628.html) | Trasferimento di account | Parziale | Invia e riceve `Move` dal vecchio account. Verifica che il nuovo profilo indichi il precedente come alias e avvisa i follower locali, che scelgono se seguire il nuovo account. |
| [FEP-a974](https://fep.swf.pub/fep/a974/fep-a974.html) | Profili che si possono seguire | Parziale | Si possono seguire anche gruppi, organizzazioni, bot e servizi remoti. OpenBook tratta le organizzazioni come persone e i servizi come applicazioni. |
| [FEP-b2b8](https://fep.swf.pub/fep/b2b8/fep-b2b8.html) | Articoli | Ricezione | Importa gli oggetti `Article` come post, conservando titolo, testo, link e allegati supportati. I post locali con titolo restano `Note`. |
| [FEP-7458](https://fep.swf.pub/fep/7458/fep-7458.html) | Raccolta delle risposte | Parziale | Pubblica e consulta la raccolta `replies` per recuperare i commenti. Non sincronizza le singole aggiunte e rimozioni tramite `Add` e `Remove` come previsto dalla proposta. |
| [FEP-fe34](https://fep.swf.pub/fep/fe34/fep-fe34.html) | Verifica dell’origine | Parziale | Quando verifica un’attività inoltrata recuperandola dalla fonte, controlla che l’indirizzo dell’attività e quello dell’autore abbiano lo stesso protocollo, dominio e porta. |
| [FEP-9967](https://fep.swf.pub/fep/9967/fep-9967.html) | Sondaggi | Bidirezionale | Pubblica e riceve sondaggi a scelta singola o multipla, voti e aggiornamenti dei risultati. |
| [FEP-9098](https://fep.swf.pub/fep/9098/fep-9098.html) | Emoji personalizzate | Ricezione | Visualizza le emoji dichiarate dal server remoto nei profili e nei contenuti. |
| [FEP-eb48](https://fep.swf.pub/fep/eb48/fep-eb48.html) | Hashtag | Parziale | Riconosce gli hashtag e li pubblica come link. Accetta anche lettere e cifre Unicode. |
| [FEP-0caa](https://fep.swf.pub/fep/0caa/fep-0caa.html) | Luoghi | Bidirezionale | Legge e pubblica il luogo associato a un post tramite `Place`, con nome e coordinate quando disponibili. |
| [FEP-f1d5](https://fep.swf.pub/fep/f1d5/fep-f1d5.html) / [FEP-0151](https://fep.swf.pub/fep/0151/fep-0151.html) | Informazioni sull’istanza | Pubblicazione | Pubblica NodeInfo 2.1 con software, protocolli, apertura delle registrazioni e statistiche di utilizzo. |

OpenBook usa anche la convenzione della [FEP-888d](https://fep.swf.pub/fep/888d/fep-888d.html) per identificare
i termini delle citazioni e delle collezioni nei documenti ActivityPub.

Per configurare i relay o capire perché un contenuto non arriva, consulta la [guida alla federazione](federation.it.md).
