<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Utility\Csv;

use OPG\Digideps\Common\Utility\Error;

final readonly class CsvStreamer
{
    public function __construct(public string $path)
    {
    }

    /**
     * @return \Generator<int, CsvRow|Error, void, void>
     */
    public function rows(): \Generator
    {
        $rest = '';
        $cells = [];
        $index = 0;
        foreach ($this->lines() as $index => $line) {
            if ($line instanceof FileError) {
                yield $line;
            } else {
                $rest = $this->parse("{$rest}{$line}", $cells, $index);
                if ($rest instanceof CsvError) {
                    yield $rest;
                    $rest = '';
                } elseif ($rest === '') {
                    yield new CsvRow(...$cells);
                    $cells = [];
                }
            }
        }
        if ($rest !== '') {
            yield new CsvError('Truncated final row', $this->path, $index);
        }
    }

    /**
     * @return \Generator<int, string|FileError, void, void>
     */
    private function lines(): \Generator
    {
        $file = fopen($this->path, 'r');
        if ($file === false) {
            yield new FileError('opening', $this->path);
        } else {
            while ($line = fgets($file)) {
                yield $line;
            }
            if (!feof($file)) {
                yield new FileError('reading', $this->path);
            }
            if (fclose($file) === false) {
                yield new FileError('closing', $this->path);
            }
        }
    }

    /**
     * @param array<CsvCell> $cells
     */
    private function parse(string $line, array &$cells, int $index): string|CsvError
    {
        $rest = null;
        foreach (explode(',', rtrim($line, "\n\r")) as $part) {
            if ($rest !== null) {
                $part = "{$rest},{$part}";
                $rest = null;
            }
            $quotes = substr_count($part, '"');
            if ($quotes === 0) {
                $cells[] = new StringCell($part);
            } elseif (($quotes & 1) === 0) {
                if (preg_match('/^"(?:[^"]|"")*"$/', $part) !== 1) {
                    return new CsvError('Improperly escaped quotes', $this->path, $index);
                }
                $part = substr($part, 1, -1);
                $cells[] = new StringCell(str_replace('""', '"', $part));
            } else {
                $rest = $part;
            }
        }
        return $rest ?? '';
    }
}
