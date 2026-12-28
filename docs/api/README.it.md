# API REST per le applicazioni

> [English](README.md) · [Guide per amministratori](../README.it.md)

Il contratto è sperimentale ed è disponibile anche in produzione.
Per configurare un’istanza leggi [Sicurezza](../security.it.md).

## Da dove iniziare

1. [Collega un’app](clients.it.md) con OAuth e PKCE.
2. Leggi `GET /rest/v1/me` per identificare l’utente e `GET /rest/v1/instance`
   per conoscere i formati accettati, i limiti di caricamento, i contatti pubblici e le regole dell’istanza.
3. Consulta [OpenAPI](openapi.json) per percorsi, campi, vincoli e codici
   di risposta. Nelle guide, i percorsi REST abbreviati partono da `/rest/v1`.

`GET /instance` può restituire un indirizzo email pubblico (`instanceContactEmail`),
il profilo del referente (`instanceContactPerson`) e i link assoluti all’informativa
sulla privacy (`instancePrivacyPolicyUrl`) e al regolamento (`instanceRulesUrl`).
Ogni campo è facoltativo. Mostra solo le azioni per cui è disponibile un valore.

| Operazione | Guida |
|---|---|
| Sfogliare timeline, cercare profili e hashtag, gestire collezioni e richieste di follow | [Lettura e ricerca](discovery.it.md) |
| Creare o modificare post, allegare file, citare, commentare e interagire | [Pubblicazione](publishing.it.md) |
| Segnalare contenuti o bloccare una persona | [Segnalazioni](publishing.it.md#segnalare-un-post-o-un-commento) · [Blocchi](discovery.it.md#blocchi-personali) |
| Mostrare notifiche, condividere contenuti e sincronizzare lo stato di lettura | [Messaggi](messages.it.md) |

Tutte le chiamate REST richiedono Bearer OAuth, account e attore attivi e scope
`api`. Il cookie della sessione Web non basta, neppure per contenuti pubblici.
Ruoli admin/moderatore non conferiscono privilegi aggiuntivi nelle route REST.

## Rappresentazioni e contenuti

- Oggetto o array diretto, senza wrapper `data`. L’OpenAPI definisce campi,
  obbligatorietà, nullabilità ed esempi; proprietà opzionali e null sono distinti.
- Nomi e enum case-sensitive in lowerCamelCase; i nomi del protocollo OAuth
  mantengono il formato standard.
- `Person` rappresenta persone, applicazioni, feed e gruppi. Nei riferimenti
  compatti (`PersonReference`) controlla `personStatus` prima di mostrare azioni.
- `myPerson` identifica l’utente autenticato. `/me/posts` restituisce i suoi
  post, mentre `/persons/{personId}/posts` include anche i rilanci.
- `personSummary` e `postContent` sono testo disponibile in OpenBook, senza nuovo
  rendering HTML: Markdown o testo semplice secondo la fonte. Non si promette
  il documento originale remoto. Il client gestisce rendering e sanitizzazione.
  `personFields` contiene coppie label/value, anche quando il valore non è un URL.
- Instance espone nome, dominio, URL canonico, descrizione, icona opzionale,
  funzioni di pubblicazione e limiti di caricamento. `instanceSoftware` identifica
  il software del server e `instanceVersion` ne indica la versione senza nome in codice.
  Una descrizione non configurata è una stringa vuota. Non sono incluse statistiche.
- I dati federati rappresentano ciò che l’istanza conosce: elenchi e cronologie
  remote possono essere parziali, non sono inventari globali.

## Lingua della risposta

Con `Accept-Language: fi-FI, en;q=0.8` il client preferisce il finlandese e
come seconda scelta l’inglese. OpenBook supporta inglese (`en`), finlandese
(`fi`) e italiano (`it`). Per le varianti regionali usa la lingua di base.
In assenza di una preferenza supportata usa la lingua dell’account, poi
quella dell’istanza. Un peso pari a zero esclude la lingua quando è
disponibile un’alternativa.

Le risposte REST con esito positivo indicano in `Content-Language` la lingua
dei testi generati dal server, come le notifiche, gli avvisi automatici sui
contenuti sensibili e la dicitura per gli utenti cancellati. Contenuti degli utenti,
identificativi delle API e impostazioni dell’account restano invariati. In cache occorre distinguere
le risposte per autorizzazione e preferenza linguistica.

## Autenticazione e accessi collegati

OAuth 2 Authorization Code con PKCE S256, scope unico `api` e consenso tramite
login Web esistente. Non è OpenID Connect: niente ID token/userinfo, grant
password, credenziali utente affidate al client o polling. Endpoint di protocollo
alla root, senza il prefisso /rest/v1:

- `GET /.well-known/oauth-authorization-server`: metadata OAuth.
- `POST /oauth/register`: registrazione pubblica RFC 7591, senza client secret.
- `GET/POST/DELETE /oauth/authorize`: avvio, consenso/rifiuto con sessione e CSRF.
- `POST /oauth/token`: scambio codice e rinnovo con refresh token.

Registrare il client una volta per istanza e conservarne client_id; le chiamate
di registrazione non sono deduplicate per nome. Una registrazione non è una
sessione utente. Sono supportati callback HTTPS, HTTP loopback per test/app
native e schemi privati con nome di dominio invertito; nessun frammento o
credenziale nell’URI. Il redirect deve corrispondere a quello registrato.
Token request form-urlencoded con i nomi standard grant_type, client_id,
code, redirect_uri, code_verifier. Le librerie client gestiscono PKCE e state:
vedi [integrazione](clients.it.md).

Access token JWT con verifica e revoca server-side. Durata implicita 365 giorni
per accesso e refresh; `OPENBOOK_OAUTH_TOKEN_DURATION` controlla i nuovi token
in giorni, non modifica quelli emessi. Rinnovo senza nuovo login.
Disponibilità dell’account verificata in autorizzazione, emissione, rinnovo
e chiamate REST.

Nelle impostazioni, Applicazioni collegate elenca i singoli accessi e permette
di chiuderli con i relativi refresh token. Altri accessi e sessione Web restano
aperti. I token non sono mostrati. Se il client ha già ruotato un accesso,
l’elenco segnala il cambiamento: ricaricare e chiudere quello corrente.
Il logout Web non revoca automaticamente gli accessi OAuth. Password, email e
amministrazione si gestiscono dal sito.

## Eliminare il proprio account

L’ultimo amministratore attivo deve prima nominarne un altro. Spiega che
l’eliminazione è definitiva e chiedi conferma senza richiedere la password.

1. Chiama `POST /me/delete/code` senza corpo. L’utente riceve via email un
   codice di otto cifre, valido dieci minuti o fino a un cambio di email o password.
2. Invia `{"confirmationCode":"12345678"}` a `POST /me/delete` in JSON
   con lo stesso token Bearer.
3. Alla risposta `204`, cancella i token e i dati dell’account sul dispositivo.

OpenBook avvisa poi i server dei contatti remoti, dove possono restare copie.

## HTTP, cache e sicurezza

Le letture usano `Cache-Control: private, no-cache`, ETag e `Vary: Authorization, Accept-Language`.
Inviare If-None-Match per ottenere 304 solo dopo autenticazione e controlli
attuali di accessibilità. Separare la cache del client per utente, URL e lingua;
invalidare/rivalidare i dati interessati dopo le scritture.
Le scritture e gli errori usano no-store. Last-Modified/If-Modified-Since non
sono ancora implementati: usare ETag. Gli stati HTTP sono autorevoli;
gli errori REST sono Problem Details, con errors per la validazione.
Gli errori OAuth mantengono il formato del protocollo. 401 per credenziali
mancanti/non valide; 403 per account non attivo o permessi insufficienti.
404 tutela le risorse non accessibili, come descritto per ogni operazione.

CORS espone ETag, Link, Location, Retry-After e WWW-Authenticate ai client
Bearer senza cookie Web. Limiti per indirizzo: 60 chiamate REST, 30 scambi token
e 10 registrazioni al minuto. Servizi di federazione e protezioni degli URL
restano quelli di OpenBook; successo locale non garantisce consegna remota.
I client devono trattare contenuti, nomi e URL come dati non fidati.

## Verifica email

Gli account non verificati possono autorizzare applicazioni, ottenere e rinnovare
token, leggere risorse, seguire utenti, mettere mi piace e ricondividere post.
Creare un post richiede la verifica email: altrimenti `POST /rest/v1/posts`
restituisce HTTP 403, `application/problem+json` e
`code: "emailVerificationRequired"`. Dopo la conferma tramite il sito, lo stesso
Bearer permette di creare post senza una nuova autorizzazione. I permessi di
modifica e cancellazione dei post esistenti restano invariati.
