> [OpenBook](README.it.md) · [English](administration.md)

# Amministrare l’istanza

Apri **Pannello** con un account amministratore. Per il lavoro quotidiano di
moderazione puoi assegnare il ruolo di moderatore, con accesso a utenti e
segnalazioni senza concedere il controllo della configurazione.

## Prima di invitare utenti

1. In **Questa istanza → Generali** verifica nome e identità del sito.
   Per personalizzare lo stile usa **Aspetto**.
2. In **Registrazioni e policy** pubblica regole e informativa sulla privacy.
   Verifica [l’invio delle email](install.it.md#prima-di-aprire-le-registrazioni)
   prima di accettare iscrizioni.
3. In **Contenuti** scegli i limiti di testo e allegati e il periodo delle
   tendenze. I [limiti del server](media.it.md) possono essere inferiori.
4. Salva ogni modulo separatamente. Apri una finestra privata e verifica
   quali pagine sono accessibili senza autenticazione.

## Visibilità pubblica e feed nella home

In **Questa istanza → Visibilità pubblica** si sceglie cosa possono consultare i
visitatori senza accedere:

- **Tutto visibile** conserva l’accesso esistente ai contenuti pubblici locali e
  federati. Un’opzione aggiuntiva consente l’esplorazione di tag e tendenze.
- **Solo contenuti locali** permette di consultare profili e community locali,
  con post ed eventi di autori locali. Restano nascosti i post remoti rilanciati
  da utenti locali o pubblicati in una community locale e le citazioni remote
  incorporate.
- **Tutto chiuso** richiede l’accesso per consultare i contenuti. Restano aperte
  la presentazione dell’istanza in home, l’accesso, la registrazione se abilitata,
  le regole e la privacy.

I commenti seguono il post o l’evento padre: una risposta locale non rende
pubblica una discussione remota, mentre una discussione locale ammessa conserva
le risposte remote. Permessi esistenti, preferenze di scoperta e consenso
all’indicizzazione continuano a valere; questi controlli non rendono pubbliche
pagine già riservate. La regolazione riguarda la consultazione web, senza
modificare ActivityPub, REST autenticata o gli URL degli allegati.

Senza impostazioni salvate restano l’accesso pubblico e l’esplorazione dei tag
attuali. Il controllo esistente **Mostra il feed nella home pubblica** si trova
ora in questo stesso tab ed è disattivo di default. Se attivo, mostra le
informazioni sull’istanza a sinistra (con scorrimento indipendente su desktop)
e al centro i post pubblici già presenti nell’istanza, con scorrimento infinito.
Il feed segue la modalità selezionata: tutti i post pubblici disponibili oppure
solo quelli di autori locali; Tutto chiuso lo nasconde. Non è un feed completo
del fediverso. Sugli schermi piccoli, una freccia verso destra apre la colonna
con le informazioni.

## Operazioni quotidiane

| Se devi… | Apri |
|---|---|
| Esaminare una segnalazione o intervenire su un account | Segnalazioni e Utenti |
| Bloccare un dominio per tutta l’istanza | Moderazione → Domini bloccati |
| Capire perché un post tarda ad arrivare | Code e processi → In attesa, Falliti e Inbox federazione |
| Individuare le operazioni amministrative recenti | Registro azioni |
| Scegliere formati, video o destinazione dei file | [Immagini, Video e Object storage](media.it.md) |
| Liberare spazio e controllare la conservazione | [Database](maintenance.it.md) |
| Gestire la distribuzione tra server | [Federazione e relay](federation.it.md) |
| Installare una nuova versione | [Aggiornamenti](updates.it.md) |

In **Applicazioni** confronta i post pubblici degli ultimi 7, 30 o 90 giorni
per app, piattaforma o versione. I valori sono dichiarati dalle app. Il totale
misura i post conosciuti, distinti per autori locali e remoti, non le installazioni.

## Eliminare un account locale

Solo gli amministratori possono eliminare un account. Prima di procedere,
verifica [quali dati verranno eliminati](usage.it.md#eliminare-il-proprio-account).
Se la persona è amministratrice, rimuovi prima il suo ruolo. Le sue community
passeranno all’amministratore attivo con l’account più vecchio tra quelli rimasti.

In **Utenti**, scegli **Elimina account**, controlla il nome utente e conferma
con la tua password. L’operazione è definitiva e viene registrata.

Dopo la conferma, verifica la [consegna agli altri server](federation.it.md#eliminazione-degli-account)
e controlla nei log eventuali errori di rimozione dei file. Backup e registri
seguono le rispettive politiche di conservazione.

## Assegnare un ruolo da terminale

Usa un solo comando, in base ai permessi necessari per l’account locale.

```sh
php artisan openbook:make-moderator --promote=username
php artisan openbook:make-admin --promote=username
```
