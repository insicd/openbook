# Integrazione client OAuth

> [English](clients.md) · [Panoramica API](README.it.md)

Usare Authorization Code con PKCE S256, client pubblico, callback e scope unico
`api`. La libreria genera verifier, challenge e state. Non serve polling;
l'utente vede soltanto login OpenBook e conferma dell'app.

| Piattaforma | Libreria | Configurazione dell'app |
| --- | --- | --- |
| iOS | [AppAuth-iOS](https://github.com/openid/AppAuth-iOS) | Endpoint e callback gestita da ASWebAuthenticationSession; gestione dello stato di autenticazione restituito. |
| Android | [AppAuth-Android](https://github.com/openid/AppAuth-Android) | Endpoint e callback tramite Custom Tabs/App Links o schema URI privato. |
| React / JavaScript browser | [oidc-client-ts](https://github.com/authts/oidc-client-ts) | Registrazione con fetch, configurazione endpoint OAuth e chiamate alla libreria dal login e dalla rotta callback. |

AppAuth supporta la registrazione RFC 7591: impostare token_endpoint_auth_method
su `none` e usare il registration_endpoint dei metadata OAuth. In alternativa
si può fornire un client_id già registrato sull'istanza. Conservare e riusare
la registrazione; registrazioni indipendenti producono client_id indipendenti.
Per i token nativi usare gli strumenti di archiviazione sicura della piattaforma.

## Esempio browser

Leggere `/.well-known/oauth-authorization-server`, registrarsi una volta tramite
registration_endpoint e conservare client_id. L'esempio usa soltanto OAuth:
non richiede discovery OpenID Connect, ID token o userinfo.

```js
import { OidcClient } from 'oidc-client-ts';

const client = new OidcClient({
  authority: instanceUrl,
  metadata,                 // RFC 8414 document fetched from OpenBook
  client_id: savedClientId,
  redirect_uri: callbackUrl,
  response_type: 'code',
  scope: 'api',
  loadUserInfo: false,
});

// Sign-in button:
const request = await client.createSigninRequest({});
window.location.assign(request.url);

// In the callback route, using the same configuration and browser origin:
const result = await client.processSigninResponse(window.location.href);
// result.access_token is the Bearer credential for subsequent API calls.
```

La conservazione del client_id pubblico è distinta da quella dei token.
L'applicazione sceglie durata/storage del proprio stato client; non inserire
il token negli URL o nei log. Dopo il ritorno rimuovere la query della callback
dalla cronologia del browser. Anche nelle app native lasciare che AppAuth
esegua PKCE e scambio token, senza riscriverli.
