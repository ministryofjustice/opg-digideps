<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Utility\Csv;

use OPG\Digideps\Common\Utility\Error;

final readonly class FileError extends Error
{
    public function __construct(public string $operation, public string $path)
    {
    }

    public function __toString(): string
    {
        return "FileError while {$this->operation} file {$this->path}";
    }
}
