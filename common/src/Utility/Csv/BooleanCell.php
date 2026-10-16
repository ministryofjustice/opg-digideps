<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Utility\Csv;

final readonly class BooleanCell extends CsvCell
{
    public function __construct(public bool $value)
    {
    }

    public function __toString(): string
    {
        return $this->value ? '1' : '0';
    }
}
