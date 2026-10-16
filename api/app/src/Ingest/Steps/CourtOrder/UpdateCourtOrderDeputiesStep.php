<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\CourtOrder;

use OPG\Digideps\Backend\Ingest\Sequence\After;
use OPG\Digideps\Backend\Ingest\SqlStep;
use OPG\Digideps\Backend\Ingest\Steps\Deputy\CreateDeputiesStep;

#[After(CreateDeputiesStep::class)]
#[After(CreateCourtOrdersStep::class)]
final readonly class UpdateCourtOrderDeputiesStep extends SqlStep
{
    protected function getSql(): array
    {
        return [
            '
                DELETE FROM court_order_deputy WHERE TRUE
            ', '
                INSERT INTO court_order_deputy (court_order_id, deputy_id, is_active)
                SELECT DISTINCT co.id, d.id, TRUE
                FROM staging.deputyship_ingest sdi
                JOIN court_order co ON co.court_order_uid = sdi.order_uid
                JOIN deputy d ON d.deputy_uid = sdi.deputy_uid
                WHERE sdi.deputy_active
            ',
        ];
    }
}
