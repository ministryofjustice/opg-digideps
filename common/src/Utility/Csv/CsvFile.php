<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Utility\Csv;

final readonly class CsvFile extends CsvSection
{
    public function __construct(public string $name, public ?CsvRow $header, CsvRow|CsvSection ...$csvRows)
    {
        parent::__construct(...$csvRows);
    }

    public function __toString(): string
    {
        return implode('', [$this->header, ...$this->csvRows]);
    }
}
