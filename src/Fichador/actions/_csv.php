<?php

declare(strict_types=1);

function fichador_csv_safe_text(string $value): string
{
    if ($value !== '' && preg_match('/^[=+\-@\t\r]/u', $value) === 1) {
        return "'" . $value;
    }
    return $value;
}

