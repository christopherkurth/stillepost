<?php

declare(strict_types=1);

/**
 * Deutsch, per Sie.
 *
 * Enthält nur die Texte, die sich in der Anrede von de.php (per Du) unterscheiden.
 * Alle übrigen Schlüssel werden aus de.php übernommen (siehe I18n::load()).
 * Neue Texte mit Anrede immer in beiden Dateien pflegen.
 */
return [
    'error.generic'               => 'Es ist ein unerwarteter Fehler aufgetreten. Bitte versuchen Sie es erneut.',
    'error.csrf'                  => 'Die Sitzung ist abgelaufen oder die Anfrage ist ungültig. Bitte laden Sie die Seite neu.',
    'error.unauthorized'          => 'Bitte melden Sie sich an.',
    'error.forbidden'             => 'Dafür fehlen Ihnen die Berechtigungen.',
    'error.network'               => 'Netzwerkfehler. Bitte prüfen Sie die Verbindung.',
    'error.rate_limited'          => 'Zu viele Anfragen. Bitte warten Sie {minutes} Min. und versuchen Sie es dann erneut.',
    'login.intro'                 => 'Melden Sie sich an, um Texte und Dateien verschlüsselt zu teilen. Für das Öffnen eines Share-Links ist keine Anmeldung nötig.',
    'login.remember'              => 'Angemeldet bleiben ({days} Tage)',
    'login.error_locked'          => 'Zu viele Fehlversuche. Bitte warten Sie {minutes} Minuten.',
    'dashboard.intro'             => 'Hier sehen Sie alle aktiven Freigaben, den Verlauf der letzten Tage und empfangene Inhalte.',
    'create.intro'                => 'Teilen Sie einen Text oder eine Datei per Link. Der Inhalt wird in Ihrem Browser verschlüsselt, bevor er hochgeladen wird.',
    'dashboard.result_once'       => 'Kopieren Sie den Link jetzt. Er wird nur einmal angezeigt, denn der Server kennt den Schlüssel nicht.',
    'dashboard.result_password'   => 'Diese Freigabe ist zusätzlich mit einem Passwort geschützt. Teilen Sie das Passwort über einen anderen Kanal als den Link.',
    'view.received_text'          => 'Sie haben einen verschlüsselten Text erhalten',
    'view.received_file'          => 'Sie haben eine verschlüsselte Datei erhalten',
    'view.burn_warning'           => 'Dieser Inhalt ist zum einmaligen Öffnen gedacht: Er wird vom Server gelöscht, sobald Ihr Browser die Entschlüsselung bestätigt. Speichern Sie ihn bei Bedarf.',
    'view.password_hint'          => 'Der Absender hat Ihnen das Passwort separat mitgeteilt.',
    'view.footer_hint'            => 'Die Entschlüsselung erfolgt ausschließlich in Ihrem Browser.',
    'js.share.crypto_unavailable' => 'Ihr Browser unterstützt die benötigte Verschlüsselung nicht oder die Seite wird nicht über HTTPS aufgerufen.',
    'js.share.error_no_text'      => 'Bitte geben Sie einen Text ein.',
    'js.share.error_no_file'      => 'Bitte wählen Sie eine Datei aus.',
    'js.view.missing_key'         => 'Der Link ist unvollständig: Der Schlüssel (#key=…) fehlt. Bitte kopieren Sie den vollständigen Link.',
    'js.view.password_required'   => 'Bitte geben Sie das Passwort ein.',
    'updater.not_configured'      => 'Die eigene Update-Quelle ist ungültig. Prüfen Sie github_owner und github_repo in storage/settings.json bzw. github.owner und github.repo in config/config.php, oder entfernen Sie sie, um die Standardquelle zu verwenden.',
    'js.updater.up_to_date'       => 'Sie verwenden die neueste Version ({version}).',
    'cron.never_hint'             => 'Der Cronjob ist noch nie gelaufen. Legen Sie in my.cyon → Cronjobs einen stündlichen Cronjob mit diesem Befehl an:',
    'cron.overdue_hint'           => 'Der Cronjob ist seit über 2 Stunden nicht mehr gelaufen. Prüfen Sie den Cronjob in my.cyon → Cronjobs. Der Befehl lautet:',
    'cron.err.running'            => 'Die Bereinigung läuft bereits. Bitte warten Sie einen Moment.',
    'crypto.kdf.low'              => 'Nur {iterations} Iterationen – empfohlen sind mindestens {min}. Erhöhen Sie pbkdf2_iterations in config/config.php (gilt für neue Shares).',
    'crypto.passwords.weak'       => '{weak} von {total} Benutzern ohne Argon2id- oder Bcrypt-Hash (Kosten ≥ 10). Erzeugen Sie die Hashes neu mit password_hash(…, PASSWORD_ARGON2ID).',
    'design.intro'                => 'Wählen Sie, wie die App aussieht. Das Design gilt für alle Benutzer und auch für Login und Empfängerseite. Hell oder Dunkel stellt weiterhin jede Person selbst ein.',
    'design.error_invalid'        => 'Unbekanntes Design. Bitte wählen Sie eines der angebotenen Designs.',
    'matomo.intro'                => 'Zählt, wie oft die öffentlichen Seiten aufgerufen werden, also Login, Empfängerseite und Kunden-Upload. Die Zahlen gehen nur an Ihren eigenen Matomo-Server.',
    'matomo.url_hint'             => 'Adresse Ihres Matomo-Servers mit https://, z. B. https://stats.example.com.',
    'matomo.note'                   => 'Gezählt wird erst, wenn Server-URL und Seiten-ID eingetragen sind. Bei jedem Seitenaufruf sieht Ihr Matomo-Server wie jeder Webserver die IP-Adresse; in den Datenschutz-Einstellungen von Matomo lässt sie sich kürzen.',
    'matomo.error_url'            => 'Bitte geben Sie eine gültige URL mit https:// ein (http:// wird nicht unterstützt; ohne Zugangsdaten, ? oder #).',
    'domains.error_host'          => 'Bitte geben Sie einen gültigen Hostnamen ein (z. B. share.example.com – nur Buchstaben, Ziffern, Bindestriche und Punkte).',
    'create.domain_hint'          => 'Der Link wird mit dieser Domain erzeugt; die Empfängerseite erscheint in deren Design. Funktioniert unabhängig davon, über welche Domain Sie gerade angemeldet sind.',
    'footer.made_with'            => 'Mit ♥️ von {link}',
    'crypto.transport.not_forced' => 'HTTPS ist aktiv, aber force_https ist ausgeschaltet: Aufrufe über HTTP werden nicht umgeleitet. Setzen Sie force_https in config/config.php auf true.',
    // Kunden-Drop-Links
    'drop.intro'                => 'Senden Sie einen Text oder eine Datei. Ihre Daten werden in Ihrem Browser verschlüsselt, bevor sie übertragen werden.',
    'drop.done_title'           => 'Vielen Dank, Ihre Daten wurden verschlüsselt übermittelt.',
    'drop.done_text'            => 'Dieser Upload-Link ist jetzt geschlossen. Sie können das Fenster schließen.',
    'drop.used_text'            => 'Über diesen Link wurden bereits Daten übermittelt. Jeder Link funktioniert nur einmal. Bitte fragen Sie bei Bedarf nach einem neuen Link.',
    'drop.expired_text'         => 'Der Link ist abgelaufen oder wurde zurückgezogen. Bitte fragen Sie nach einem neuen Link.',
    'drop.missing_text'         => 'Dieser Link ist ungültig oder existiert nicht mehr. Bitte prüfen Sie, ob er vollständig ist.',
    'drop.err.note_required'    => 'Bitte geben Sie eine interne Notiz ein.',
    'dropnew.intro'             => 'Erstellen Sie einen Einmal-Link (Drop-Link), über den Ihnen ein Kunde ohne Login einen Text oder eine Datei bis 100 MB sendet, verschlüsselt im Browser.',
    'dropnew.result_hint'       => 'Der Link funktioniert genau einmal. Solange er nicht benutzt wurde, können Sie ihn im Dashboard erneut kopieren oder löschen.',
    'dropnew.result_password'   => 'Bewahren Sie das Entschlüsselungspasswort sicher auf. Es kann nicht wiederhergestellt werden, ohne es ist der Eingang endgültig unlesbar. Der Kunde braucht es nicht.',
    'js.drop.note_required'     => 'Bitte geben Sie eine interne Notiz ein.',
    'dropopen.password_hint'    => 'Wurde beim Anlegen des Links festgelegt. Wird nur in Ihrem Browser verwendet und nie übertragen.',
];
