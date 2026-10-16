<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Utility\Csv;

final readonly class DateCell extends CsvCell
{
    public function __construct(public \DateTimeImmutable $value)
    {
    }

    public function __toString(): string
    {
        return $this->value->format('Y-m-d');
    }
}
