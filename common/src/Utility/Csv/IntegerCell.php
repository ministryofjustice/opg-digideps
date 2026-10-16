<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Utility\Csv;

final readonly class IntegerCell extends CsvCell
{
    public function __construct(public int $value)
    {
    }

    public function __toString(): string
    {
        return "{$this->value}";
    }
}
