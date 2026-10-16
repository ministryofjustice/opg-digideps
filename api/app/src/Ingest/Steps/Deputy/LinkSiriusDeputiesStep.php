<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\Deputy;

use OPG\Digideps\Backend\Ingest\Sequence\After;
use OPG\Digideps\Backend\Ingest\SqlStep;

#[After(CreateSiriusDeputiesStep::class)]
final readonly class LinkSiriusDeputiesStep extends SqlStep
{
    protected function getSql(): string
    {
        return '
            UPDATE staging.sirius_deputy ssd
            SET local_id = d.id
            FROM deputy d
            WHERE d.deputy_uid = ssd.deputy_uid
        ';
    }
}
