<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Utility\Csv;

use OPG\Digideps\Common\Utility\Error;

final readonly class CsvError extends Error
{
    public function __construct(public string $message, public string $path, public int $line)
    {
    }

    public function __toString(): string
    {
        return "CsvError in file {$this->path} on line {$this->line}: {$this->message}";
    }
}
