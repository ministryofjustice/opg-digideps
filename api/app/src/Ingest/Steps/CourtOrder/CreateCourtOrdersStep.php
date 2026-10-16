<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\CourtOrder;

use OPG\Digideps\Backend\Ingest\Sequence\After;
use OPG\Digideps\Backend\Ingest\Sequence\Trigger;
use OPG\Digideps\Backend\Ingest\SqlStep;
use OPG\Digideps\Backend\Ingest\Steps\Client\CreateClientsStep;

#[After(CreateClientsStep::class)]
#[After(UpdateCourtOrdersStep::class)]
#[Trigger(LinkSiriusCourtOrdersStep::class)]
final readonly class CreateCourtOrdersStep extends SqlStep
{
    protected function getSql(): string
    {
        return "
            INSERT INTO court_order (
                court_order_uid,
                order_type,
                status,
                created_at,
                client_id,
                order_made_date,
                sibling_id,
                order_kind,
                order_report_type,
                deputy_type
            )
            SELECT
                ssco.court_order_uid,
                ssco.court_order_type,
                CASE WHEN ssco.order_active THEN 'ACTIVE' ELSE 'CLOSED' END,
                NOW(),
                c.id,
                ssco.court_order_made_date,
                NULL,
                'single',
                ssco.report_type,
                'LAY'
            FROM staging.sirius_court_order ssco
            JOIN client c
                ON c.case_number = ssco.case_number
            WHERE ssco.local_id IS NULL
        ";
    }
}
