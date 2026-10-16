<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\CourtOrder;

use OPG\Digideps\Backend\Ingest\Sequence\After;
use OPG\Digideps\Backend\Ingest\SqlStep;

#[After(CreateSiriusCourtOrdersStep::class)]
final readonly class LinkSiriusCourtOrdersStep extends SqlStep
{
    protected function getSql(): string
    {
        return '
            UPDATE staging.sirius_court_order sco
            SET local_id = co.id
            FROM court_order co
            WHERE co.court_order_uid = sco.court_order_uid
        ';
    }
}
