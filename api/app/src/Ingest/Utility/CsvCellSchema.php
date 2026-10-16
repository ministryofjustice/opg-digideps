<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Utility;

use OPG\Digideps\Common\Utility\Csv\StringCell;

final readonly class CsvCellSchema
{
    /**
     * @template T of \BackedEnum
     * @param class-string<T>|null $enum
     */
    public function __construct(
        public string $key,
        private int $maxLength,
        private int $minLength = 0,
        private ?string $default = null,
        private ?string $static = null,
        private bool $email = false,
        private bool $date = false,
        private ?string $enum = null,
        private bool $uppercase = false,
        private bool $lowercase = false,
        public ?string $is = null,
        private bool $anonymise = false,
    ) {
    }

    /**
     * @param array<string, StringCell> $row
     */
    public function extract(array $row): mixed
    {
        $cell = $row[$this->key] ?? ($this->default ? new StringCell($this->default) : null);
        if ($cell === null) {
            return new SchemaError($this->key, 'Required value missing from row');
        }

        $length = strlen($cell->value);
        if ($length < $this->minLength) {
            return new SchemaError($this->key, "Value shorter than minimum length of {$this->minLength}");
        }
        if ($length > $this->maxLength) {
            return new SchemaError($this->key, "Value greater than maximum length of {$this->maxLength}");
        }

        if ($this->date) {
            $date = $cell->asDateCell()?->value;
            if ($date === null) {
                if ($cell->value === $this->default) {
                    return null;
                }
                return new SchemaError($this->key, 'Value is not a valid date');
            }
            if ($this->anonymise && $this->static !== null) {
                return new \DateTimeImmutable($this->static);
            }
            return $date;
        }

        if ($this->lowercase) {
            $cell = mb_strtolower($cell->value);
        } elseif ($this->uppercase) {
            $cell = mb_strtoupper($cell->value);
        } else {
            $cell = $cell->value;
        }

        if ($this->is !== null) {
            return $cell === $this->is;
        } elseif ($this->enum !== null) {
            return $this->enum::tryFrom($cell) ?? new SchemaError($this->key, "Value is not a valid member of enum {$this->enum}");
        }

        $cell = trim($cell);

        return $this->anonymise ? $this->hash($cell, $this->email) : $cell;
    }

    private function hash(string $value, bool $email = false): string
    {
        if ($value === '') {
            return '';
        } elseif ($this->static !== null) {
            return $this->static;
        } elseif ($email && str_contains($value, '@')) {
            [$user, $domain] = explode('@', $value, 2);
            $user = $this->hash($user);
            return "{$user}@{$domain}";
        } else {
            $hash = str_replace(
                ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
                ['g', 'h', 'k', 'l', 'm', 'p', 'q', 'r', 's', 't'],
                hash('md5', hash('sha512', $value))
            );
            $anonymised = [];
            foreach (mb_str_split($value) as $i => $character) {
                $anonymised[] = match (true) {
                    $character === ' ' => ' ',
                    mb_strtoupper($character) === $character => mb_strtoupper($hash[$i]),
                    default => $hash[$i]
                };
            }
            return implode('', $anonymised);
        }
    }
}
