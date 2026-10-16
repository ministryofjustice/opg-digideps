<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Utility;

use OPG\Digideps\Common\Utility\Csv\CsvRow;
use OPG\Digideps\Common\Utility\Csv\StringCell;
use OPG\Digideps\Common\Utility\Error;

final readonly class CsvSchema
{
    /**
     * @template T of object
     * @var class-string<T> $class
     * @var array<CsvCellSchema>
     */
    private array $csvCellSchemas;

    public function __construct(private string $class, CsvCellSchema ...$csvCellSchemas)
    {
        $this->csvCellSchemas = $csvCellSchemas;
    }

    /**
     * @param array<string, StringCell> $row
     * @return object|array<Error>
     */
    public function extract(array $row): object|array
    {
        $values = array_map(fn (CsvCellSchema $csvCellSchema) => $csvCellSchema->extract($row), $this->csvCellSchemas);
        $errors = array_filter($values, fn (mixed $value): bool => $value instanceof Error);
        return empty($errors) ? new $this->class(...$values) : $errors;
    }

    public function getCsvHeader(): CsvRow
    {
        return new CsvRow(...array_map(fn (CsvCellSchema $schema) => new StringCell($this->toTitleCase($schema->key)), $this->csvCellSchemas));
    }

    private function toTitleCase(string $value): string
    {
        if ($value !== '') {
            $value[0] = strtoupper($value[0]);
        }
        return $value;
    }
}
