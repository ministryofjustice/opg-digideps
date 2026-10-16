<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Utility\Csv;

final readonly class CsvRow implements \Stringable
{
    /**
     * @var array<CsvCell>
     */
    public array $cells;
    public int $length;

    public function __construct(CsvCell ...$cells)
    {
        $this->cells = $cells;
        $this->length = count($this->cells);
    }

    /**
     * @return array<StringCell>
     */
    public function asStringCells(): array
    {
        return array_map(fn (CsvCell $cell): StringCell => $cell->asStringCell(), $this->cells);
    }

    public function __toString(): string
    {
        return implode(',', $this->cells) . "\r\n";
    }
}
