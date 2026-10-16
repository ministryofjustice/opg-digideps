<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\Client;

use OPG\Digideps\Backend\Ingest\Sequence\After;
use OPG\Digideps\Backend\Ingest\SqlStep;

#[After(CreateSiriusClientsStep::class)]
final readonly class LinkSiriusClientsStep extends SqlStep
{
    protected function getSql(): string
    {
        return '
            UPDATE staging.sirius_client ssc
            SET local_id = c.id
            FROM client c
            WHERE c.case_number = ssc.case_number
        ';
    }
}
