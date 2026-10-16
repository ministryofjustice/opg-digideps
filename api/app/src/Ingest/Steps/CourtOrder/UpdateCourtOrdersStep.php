<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\CourtOrder;

use OPG\Digideps\Backend\Ingest\Sequence\After;
use OPG\Digideps\Backend\Ingest\SqlStep;
use OPG\Digideps\Backend\Ingest\Steps\Client\UpdateClientsStep;

#[After(UpdateClientsStep::class)]
#[After(LinkSiriusCourtOrdersStep::class)]
final readonly class UpdateCourtOrdersStep extends SqlStep
{
    protected function getSql(): string
    {
        return "
            UPDATE court_order co
            SET
                client_id = c.id,
                order_type = ssco.court_order_type,
                status = CASE WHEN ssco.order_active THEN 'ACTIVE' ELSE 'CLOSED' END,
                order_report_type = ssco.report_type,
                order_made_date = ssco.court_order_made_date
            FROM staging.sirius_court_order ssco
            JOIN client c
                ON c.case_number = ssco.case_number
            WHERE co.id = ssco.local_id
        ";
    }
}
