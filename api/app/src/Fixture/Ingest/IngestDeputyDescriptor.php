<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Fixture\Ingest;

use OPG\Digideps\Common\Deputy\DeputyType;

final readonly class IngestDeputyDescriptor
{
    public function __construct(
        public IngestDeputyUid $deputyUid,
        public DeputyType $deputyType,
        public IngestActive $deputyActive,
        public IngestDetailChange $detailsChanges,
        public IngestOrganisations $organisations,
    ) {
    }
}
