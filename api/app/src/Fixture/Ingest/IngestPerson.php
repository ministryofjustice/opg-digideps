<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Fixture\Ingest;

final readonly class IngestPerson
{
    public function __construct(
        public string $firstName,
        public string $lastName,
        public string $address1,
        public string $address2,
        public string $address3,
        public string $address4,
        public string $address5,
        public string $postCode,
        public \DateTimeImmutable $birthDay,
        public string $email,
        public string $organisation,
    ) {
    }
}
