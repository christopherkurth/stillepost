<?php
/**
 * Erzeugt einen Passwort-Hash für config/users.php.
 *
 * Aufruf:
 *   php bin/hash-password.php            (Passwort wird verdeckt abgefragt)
 *   echo 'geheim' | php bin/hash-password.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function readPassword(string $prompt): string
{
    $interactive = function_exists('posix_isatty') ? posix_isatty(STDIN) : true;
    if ($interactive) {
        fwrite(STDOUT, $prompt);
        $sttyOk = DIRECTORY_SEPARATOR === '/' && @shell_exec('stty -echo 2>/dev/null') !== null;
        $line = fgets(STDIN);
        if ($sttyOk) {
            @shell_exec('stty echo 2>/dev/null');
        }
        fwrite(STDOUT, PHP_EOL);
    } else {
        $line = fgets(STDIN);
    }
    return rtrim((string) $line, "\r\n");
}

$password = readPassword('Passwort: ');
if (strlen($password) < 12) {
    fwrite(STDERR, "Fehler: Das Passwort muss mindestens 12 Zeichen lang sein." . PHP_EOL);
    exit(1);
}

if (function_exists('posix_isatty') && posix_isatty(STDIN)) {
    if (readPassword('Wiederholen: ') !== $password) {
        fwrite(STDERR, "Fehler: Die Passwörter stimmen nicht überein." . PHP_EOL);
        exit(1);
    }
}

$algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
if ($algo === PASSWORD_BCRYPT) {
    fwrite(STDERR, "Hinweis: Argon2id ist auf diesem System nicht verfügbar, verwende bcrypt." . PHP_EOL);
}

$hash = password_hash($password, $algo);

fwrite(STDOUT, PHP_EOL . "In config/users.php als 'password_hash' eintragen:" . PHP_EOL . PHP_EOL);
fwrite(STDOUT, "'" . $hash . "'" . PHP_EOL);
