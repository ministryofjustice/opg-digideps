<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest;

use OPG\Digideps\Backend\Ingest\Utility\CsvSchema;
use OPG\Digideps\Common\Utility\Csv\CsvError;
use OPG\Digideps\Common\Utility\Csv\CsvRow;
use OPG\Digideps\Common\Utility\Csv\CsvStreamer;
use OPG\Digideps\Common\Utility\Error;

abstract readonly class CsvStep extends AbstractStep
{
    private const int PERSIST_EACH = 1024;

    abstract protected function getCsvPath(IngestParameters $ingestParameters): string;
    abstract protected function getCsvSchema(bool $anonymise): CsvSchema;
    abstract protected function purgeYesterdaysData(): void;

    final public function run(): void
    {
        $this->fileSystem->withFileDo($this->getCsvPath($this->ingestParameters), fn (string $url) => $this->process($url));
    }

    private function process(string $url): void
    {
        $this->purgeYesterdaysData();
        $this->processCsv(new CsvStreamer($url));
    }

    private function processCsv(CsvStreamer $csvStreamer): void
    {
        $count = 0;
        foreach ($this->readEntities($csvStreamer) as $result) {
            if ($result instanceof Error) {
                $this->logger->error("{$result}");
            } else {
                $count++;
                $this->entityManager->persist($result);
                if ($count >= self::PERSIST_EACH) {
                    $this->entityManager->flush();
                    $this->entityManager->clear();
                    $count = 0;
                }
            }
        }
        $this->entityManager->flush();
        $this->entityManager->clear();
    }

    /**
     * @return \Generator<int, object|Error, void, void>
     */
    private function readEntities(CsvStreamer $csvStreamer): \Generator
    {
        $schema = $this->getCsvSchema($this->ingestParameters->doAnonymise);
        $header = null;
        $count = 0;

        foreach ($csvStreamer->rows() as $line => $row) {
            if ($header === null) {
                if ($row instanceof Error) {
                    yield $row;
                    break;
                }
                $header = $this->readHeader($row);
                $count = count($header);
            } else {
                if ($row instanceof Error) {
                    yield $row;
                } else {
                    if ($row->length !== count($header)) {
                        yield new CsvError("Expected {$count} cells: row contains {$row->length}", $csvStreamer->path, $line);
                    } else {
                        $object = $schema->extract(array_combine($header, $row->asStringCells()));
                        if (is_array($object)) {
                            $errors = implode(", ", $object);
                            yield new CsvError("Could not hydrate entity: {$errors}", $csvStreamer->path, $line);
                        } else {
                            yield $object;
                        }
                    }
                }
            }
        }
    }

    /**
     * @return array<string>
     */
    private function readHeader(CsvRow $csvRow): array
    {
        $headers = [];
        foreach ($csvRow->cells as $cell) {
            $value = $cell->asStringCell()->value;
            if (!empty($value)) {
                $value[0] = mb_strtolower($value[0]);
            }
            $headers[] = $value;
        }
        return $headers;
    }
}
