<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Utility\Csv;

readonly class CsvSection implements \Stringable
{
    /**
     * @var array<CsvRow|CsvSection>
     */
    public array $csvRows;

    public function __construct(CsvRow|CsvSection ...$csvRows)
    {
        $this->csvRows = $csvRows;
    }

    public function __toString(): string
    {
        return implode('', $this->csvRows);
    }

    /**
     * @return \Generator<int, CsvRow, void, void>
     */
    public function rows(): \Generator
    {
        foreach ($this->csvRows as $rowOrSection) {
            if ($rowOrSection instanceof CsvRow) {
                yield $rowOrSection;
            } else {
                foreach ($rowOrSection->rows() as $row) {
                    yield $row;
                }
            }
        }
    }
}
