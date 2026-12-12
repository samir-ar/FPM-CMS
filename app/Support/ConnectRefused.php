<?php

namespace App\Support;

use RuntimeException;

// FPM Connect refused a write with a known answer (2026-12-07): carries its HTTP status and short error code so the app can
// tell the member what to do. Never carries addresses or keys. $note is FPM Connect's own Arabic refusal, shown as is.
class ConnectRefused extends RuntimeException
{
    public function __construct(public int $status, public string $error, public array $fields = [], public ?string $note = null, public array $extra = [])
    {
        parent::__construct('FPM Connect refused: ' . $error);
    }
}
