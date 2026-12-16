<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Account;

final readonly class CaseNumber implements \Stringable, \JsonSerializable
{
    public string $value;

    public function __construct(
        string $value
    ) {
        if (!self::isValid($value)) {
            throw new \DomainException('Invalid case number passed');
        }
        $this->value = self::canonicalise($value);
    }

    public function __toString(): string
    {
        return $this->value;
    }

    public function jsonSerialize(): string
    {
        return "{$this}";
    }

    public static function canonicalise(string $value): string
    {
        return strtolower(substr($value, 0, 8));
    }

    public static function isValid(string $value): bool
    {
        return preg_match('~^([0-9]{7}[0-9Tt]|[0-9]{10})$~', $value) === 1;
    }
}
