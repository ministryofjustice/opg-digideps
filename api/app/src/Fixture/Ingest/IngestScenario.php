<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Fixture\Ingest;

final readonly class IngestScenario
{
    /**
     * @var array<IngestCourtOrderDescriptor> $descriptors
     */
    public array $descriptors;

    public function __construct(
        public IngestCaseNumber $caseNumber,
        public IngestActive $clientActive,
        public IngestDetailChange $detailsChanges,
        IngestCourtOrderDescriptor ...$descriptors
    ) {
        $this->descriptors = $descriptors;
    }
}
