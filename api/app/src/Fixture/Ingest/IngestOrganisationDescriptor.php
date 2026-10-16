<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Fixture\Ingest;

use OPG\Digideps\Backend\Entity\Counter\Counter;

final readonly class IngestOrganisationDescriptor
{
    public const string SHARED_DOMAIN = 'shared.domain';

    public string $name;
    public string $identifier;

    public function __construct(Counter $counter, private bool $sharedDomain = false)
    {
        $discriminator = $counter->nextInt();
        $this->name = "Organisation {$discriminator}";
        $domain = $sharedDomain ? self::SHARED_DOMAIN : "org.{$discriminator}.domain";
        $prefix = $sharedDomain ? "email.{$discriminator}" : '';
        $this->identifier = "{$prefix}@{$domain}";
    }

    public function emailFor(string $firstName, string $lastName): string
    {
        return $this->sharedDomain ? $this->identifier : "{$firstName}.{$lastName}{$this->identifier}";
    }
}
