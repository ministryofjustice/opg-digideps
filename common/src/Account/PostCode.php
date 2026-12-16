<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Account;

final readonly class PostCode implements \Stringable, \JsonSerializable
{
    public string $value;

    public function __construct(
        string $value
    ) {
        if (!self::isValid($value)) {
            throw new \DomainException('Invalid postcode passed');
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
        $value = strtoupper($value);
        $length = strlen($value);
        if (!str_contains($value, ' ') && $length > 3) {
            return substr($value, 0, $length - 3) . ' ' . substr($value, -3);
        }
        return $value;
    }

    public static function isValid(string $value): bool
    {
        //This is rather permissive
        $length = strlen($value);
        return $length > 1 && $length < 11 && preg_match('~[0-9a-zA-Z]+ ?[0-9a-zA-Z]+~', $value) === 1;
    }
}
