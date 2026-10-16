<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Utility\Csv;

final readonly class StringCell extends CsvCell
{
    public function __construct(public string $value)
    {
    }

    public function asStringCell(): StringCell
    {
        return $this;
    }

    public function asIntegerCell(): ?IntegerCell
    {
        $int = (int)$this->value;
        if ((string)$int === $this->value) {
            return new IntegerCell($int);
        }
        return null;
    }

    public function asNumberCell(): ?NumberCell
    {
        if (is_numeric($this->value)) {
            return new NumberCell((float)$this->value);
        }
        return null;
    }

    public function asBooleanCell(): ?BooleanCell
    {
        if (in_array(strtolower($this->value), ['t', 'true', 'yes', '1'])) {
            return new BooleanCell(true);
        } elseif (in_array(strtolower($this->value), ['f', 'false', 'no', '0', ''])) {
            return new BooleanCell(false);
        }
        return null;
    }

    public function asDateCell(): ?DateCell
    {
        try {
            return new DateCell(new \DateTimeImmutable($this->value)->setTime(0, 0));
        } catch (\DateMalformedStringException $_) {
            return null;
        }
    }

    public function asDateTimeCell(): ?DateTimeCell
    {
        try {
            return new DateTimeCell(new \DateTimeImmutable($this->value));
        } catch (\DateMalformedStringException $_) {
            return null;
        }
    }

    public function __toString(): string
    {
        if (str_contains($this->value, '"') || str_contains($this->value, "\n") || str_contains($this->value, "\r")) {
            return '"' . str_replace('"', '""', $this->value) . '"';
        }
        return $this->value;
    }
}
