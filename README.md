<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/christopherkurth/stillepost/main/.github/banner-dark.png">
  <img src="https://raw.githubusercontent.com/christopherkurth/stillepost/main/.github/banner-light.png" alt="StillePost – Self-hosted encrypted sharing for secrets, large files & client drop links. No DB." width="100%">
</picture>

# StillePost

**Deutsch** · [English](#english)

StillePost ist eine selbst gehostete Web-App, mit der du vertrauliche Texte und Dateien per Link teilst
und von anderen empfängst. Alles wird **im Browser verschlüsselt**, bevor es den Server erreicht. Die App
läuft auf gewöhnlichem Shared Hosting und braucht nur PHP: keine Datenbank, kein Node.js, kein Composer.

## Funktionen

- **Texte und Dateien teilen**, standardmäßig bis 500 MB. Uploads laufen in kleinen Stücken, die
  PHP-Upload-Limits des Hosters stören deshalb nicht.
- **Ende-zu-Ende-Verschlüsselung** mit AES-256-GCM. Der Schlüssel steht im Link hinter dem `#` und wird
  nie an den Server gesendet.
- **Optionales Passwort**, Ablaufzeit von 1 Stunde bis 30 Tagen und Löschen nach dem Lesen.
- **Drop-Links:** Kunden senden dir über einen Einmal-Link einen Text oder eine Datei bis 100 MB, ohne
  Konto und verschlüsselt.
- **Gemeinsames Dashboard** mit aktiven Freigaben, Öffnungsstatus, Eingängen, Statistik und 14 Tagen Verlauf.
- **Updates per Klick** aus den GitHub Releases, mit automatischem Backup und Wiederherstellung.
- **Mehrere Domains** auf einer Installation, jeweils mit eigenem Design, Titel und Untertitel.
- **Drei Designs**, hell und dunkel, Oberfläche auf Deutsch und Englisch.

### Was der Server sieht

Inhalt, Schlüssel und Passwort eines geteilten Links sieht der Server nie. Für das Dashboard speichert er
Metadaten im Klartext: Dateiname, Größe, Ersteller, Zeitpunkte und interne Notiz.

**Drop-Links ohne Passwort sind eine Ausnahme:** Ihr privater Schlüssel liegt auf dem Server. Wer Zugriff
auf die Serverdaten hat, kann solche Eingänge lesen. Mit einem Entschlüsselungspasswort ist das nicht möglich.

## Voraussetzungen

- PHP 8.2 oder neuer mit `curl`, `zip`, `json` und `openssl`
- Apache oder LiteSpeed mit `mod_rewrite` und `.htaccess`
- HTTPS (die Verschlüsselung im Browser funktioniert nur darüber)

## Installation in 4 Schritten

**1. Dateien hochladen.** `stillepost-<version>.zip` aus dem
[neuesten Release](https://github.com/christopherkurth/stillepost/releases/latest) laden, entpacken und den
Ordner `stillepost/` **neben** den Webordner legen, nicht hinein.

**2. Domain einrichten.** Eine (Sub-)Domain anlegen, als Document Root `stillepost/public` wählen und ein
SSL-Zertifikat aktivieren.

**3. Konfiguration und Benutzer anlegen.**

```bash
cd stillepost
cp config/config.example.php config/config.php
cp config/users.example.php config/users.php
php bin/hash-password.php
```

Den ausgegebenen Hash zusammen mit dem Login-Namen in `config/users.php` eintragen und den zweiten
Beispielbenutzer entfernen oder anpassen. PHP braucht Schreibrechte in `storage/` und `backups/`, für
Updates per Klick im ganzen Projektordner.

**4. Cronjob einrichten.** Stündlich ausführen, damit abgelaufene Inhalte gelöscht werden:

```bash
php /pfad/zu/stillepost/cron/cleanup.php
```

Danach die Domain öffnen und anmelden. Ob der Cronjob läuft, steht unter **System → System & Updates**.

## Updates

Administratoren prüfen und installieren neue Versionen unter **System → System & Updates**. `config/`,
`storage/` und `backups/` bleiben dabei unverändert, angepasste `.htaccess`-Dateien werden ersetzt.

Für einen Fork lässt sich die Quelle in `storage/settings.json` (`github_owner`, `github_repo`,
`github_token`) oder in `config/config.php` (`github`) ändern. Ein Token ist nur für private Repositories nötig.

## Lokal ausprobieren

Nach Schritt 3 im Projektordner `php -S localhost:8000 -t public` starten und `http://localhost:8000` öffnen.

---

# English

[Deutsch](#stillepost) · **English**

StillePost is a self-hosted web app for sharing confidential text and files by link and receiving them from
others. Everything is **encrypted in the browser** before it reaches the server. The app runs on ordinary
shared hosting and only needs PHP: no database, no Node.js, no Composer.

## Features

- **Share text and files**, up to 500 MB by default. Uploads are split into small chunks, so your host's
  PHP upload limits do not get in the way.
- **End-to-end encryption** with AES-256-GCM. The key is in the link after the `#` and is never sent to the
  server.
- **Optional password**, expiry from 1 hour to 30 days, and burn after reading.
- **Drop links:** clients use a one-time link to send you a text or a file up to 100 MB, encrypted and
  without an account.
- **Shared dashboard** with active shares, open status, received content, statistics and a 14-day history.
- **One-click updates** from GitHub Releases, with automatic backup and restore.
- **Multiple domains** on one installation, each with its own design, title and tagline.
- **Three designs**, light and dark, with an interface in German and English.

### What the server can see

The server never sees the content, key or password of a shared link. For the dashboard, it stores metadata in
plain text: file name, size, creator, timestamps and internal note.

**Drop links without a password are an exception:** their private key is stored on the server. Anyone with
access to the server data can read those submissions. A decryption password prevents this.

## Requirements

- PHP 8.2 or newer with `curl`, `zip`, `json` and `openssl`
- Apache or LiteSpeed with `mod_rewrite` and `.htaccess`
- HTTPS (encryption in the browser only works over HTTPS)

## Installation in 4 steps

**1. Upload the files.** Download `stillepost-<version>.zip` from the
[latest release](https://github.com/christopherkurth/stillepost/releases/latest), unpack it and place the
`stillepost/` folder **next to** your web folder, not inside it.

**2. Set up the domain.** Create a (sub)domain, set its document root to `stillepost/public` and enable an SSL
certificate.

**3. Create the configuration and users.**

```bash
cd stillepost
cp config/config.example.php config/config.php
cp config/users.example.php config/users.php
php bin/hash-password.php
```

Enter the generated hash and your login name in `config/users.php`, and remove or adapt the second example
user. PHP needs write access to `storage/` and `backups/`, and to the whole project folder for one-click
updates.

**4. Set up the cron job.** Run it hourly so that expired content is deleted:

```bash
php /path/to/stillepost/cron/cleanup.php
```

Then open the domain and log in. **System → System & updates** shows whether the cron job is running.

## Updates

Administrators check for and install new versions under **System → System & updates**. `config/`, `storage/`
and `backups/` are left unchanged, while customized `.htaccess` files are replaced.

For a fork, change the source in `storage/settings.json` (`github_owner`, `github_repo`, `github_token`) or in
`config/config.php` (`github`). A token is only needed for private repositories.

## Try it locally

After step 3, run `php -S localhost:8000 -t public` in the project folder and open `http://localhost:8000`.
