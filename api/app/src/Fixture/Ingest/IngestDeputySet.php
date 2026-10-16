<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Fixture\Ingest;

final readonly class IngestDeputySet
{
    /**
     * @var array<IngestDeputyDescriptor> $deputies
     */
    public array $deputies;

    public function __construct(IngestDeputyDescriptor ...$deputies)
    {
        $this->deputies = $deputies;
    }
}
