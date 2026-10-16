<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Utility;

use OPG\Digideps\Common\Utility\Error;

final readonly class SchemaError extends Error
{
    public function __construct(
        private string $key,
        private string $error
    ) {
    }

    public function __toString(): string
    {
        return "Key: {$this->key} - Error: {$this->error}";
    }
}
