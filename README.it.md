<p align="center">
  <a href="https://www.php.net/"><img src="https://img.shields.io/badge/PHP-8.4.1%2B-brightgreen?logo=php&logoColor=white" alt="PHP 8.4.1+"></a>
  <a href="https://www.mysql.com/"><img src="https://img.shields.io/badge/MySQL-passed-brightgreen?logo=mysql&logoColor=white" alt="MySQL"></a>
  <a href="CHANGELOG.md"><img src="https://img.shields.io/badge/Openbook-26.48.rc1-0F766E" alt="Openbook 26.48.rc1"></a>
  <a href="https://www.w3.org/TR/activitypub/"><img src="https://img.shields.io/badge/ActivityPub-federated-5B21B6" alt="ActivityPub"></a>
</p>

<h1 align="center">Openbook</h1>

<p align="center">
  English: <a href="README.md">README.md</a>
  ·
  <a href="https://about.openb.app">Sito</a>
  ·
  <a href="https://openb.app">Istanza</a>
  ·
  <a href="docs/README.it.md">Documentazione</a>
  ·
  <a href="CHANGELOG.md">Changelog</a>
</p>

Openbook e' un social network generalista **federato**, ispirato alla
semplicita' dei primi anni di Facebook ma costruito nativamente su
**ActivityPub**. Non e' un microblog, non e' un clone di Mastodon e non e'
un aggregatore di link: e' pensato per comunita' personali, territoriali,
associative e tematiche.

Versione corrente: **26.48.rc1**. Il dettaglio delle modifiche e' in
[`CHANGELOG.md`](CHANGELOG.md). La prima stable e' stata
**26.34 - Lovable Pancake**.

## Installazione

L’installazione guidata descritta qui sotto resta la **modalità consigliata**.
Non richiede Composer né SSH e usa il bootstrap `setup-openbook.php` e le
release zip su [about.openb.app](https://about.openb.app).

1. Scarica [`setup-openbook.php`](https://about.openb.app/dist/setup-openbook.php)
   e caricalo nella cartella in cui vuoi installare Openbook.
2. Aprilo nel browser (`https://tuo-dominio.example.org/setup-openbook.php`).
3. Completa `/install` (database, nome istanza, amministratore).
4. Configura il cron come descritto in [Manutenzione](docs/maintenance.it.md#cron-e-attività-periodiche).
5. [Verifica la posta](docs/install.it.md#prima-di-aprire-le-registrazioni) prima di aprire le iscrizioni.

PHP deve avere l’estensione Sodium abilitata. Requisiti completi, installazione
git/Composer e configurazione del server web:
**[Guida all'installazione](docs/install.it.md)**.

## Deploy con Docker Compose o Kubernetes

Il repository include anche configurazioni di deploy che usano l’immagine già
pronta [`skeyby/openbook`](https://hub.docker.com/r/skeyby/openbook). Forniscono
PHP, Apache, dipendenze applicative e processi in background, senza doverli
installare manualmente sull’host:

- **Docker Compose**: [`compose.yaml`](compose.yaml), con una
  [guida all’installazione e agli aggiornamenti](docs/docker.it.md).
- **Kubernetes Helm**: il chart in [`helm/openbook`](helm/openbook), con una
  [guida alla configurazione e al deploy](docs/kubernetes.it.md).

Restano da configurare il database MySQL/MariaDB esterno, il dominio e HTTPS,
e da creare il primo amministratore seguendo le istruzioni. Il chart Helm ha
superato lint, rendering e verifica degli schemi locali; non è ancora stato
provato su un cluster Kubernetes reale.

## Documentazione

- [Installazione](docs/install.it.md) · [Aggiornamenti](docs/updates.it.md)
- [Configurazione](docs/configuration.it.md) · [Manutenzione](docs/maintenance.it.md)
- [Uso, profili e sondaggi](docs/usage.it.md)
- [Backup e ripristino](docs/backup.it.md) · [Risoluzione dei problemi](docs/troubleshooting.it.md)
- [Federazione](docs/federation.it.md)
- [Sicurezza](docs/security.it.md)
- [API REST sperimentale e OAuth](docs/api/README.it.md)
- [Limitazioni](docs/roadmap.it.md)
- Indice completo: [`docs/README.it.md`](docs/README.it.md)

Per contribuire al codice: [guide di sviluppo](development/README.it.md).

## Licenza

Openbook e' distribuito sotto licenza **GNU Affero General Public License v3.0 o
successiva** (AGPL-3.0-or-later). Vedi [`LICENSE`](LICENSE) per il testo completo.
