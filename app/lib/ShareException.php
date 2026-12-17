<?php

declare(strict_types=1);

namespace StillePost;

/** Fehler bei Shares/Uploads mit übersetzter Meldung; der Code ist der HTTP-Status. */
final class ShareException extends \RuntimeException
{
    public static function make(string $key, int $status = 400, array $params = []): self
    {
        return new self(I18n::t($key, $params), $status);
    }
}
