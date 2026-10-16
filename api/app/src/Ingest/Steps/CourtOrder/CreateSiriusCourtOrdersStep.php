<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\CourtOrder;

use OPG\Digideps\Backend\Ingest\Sequence\After;
use OPG\Digideps\Backend\Ingest\SqlStep;
use OPG\Digideps\Backend\Ingest\Steps\Csv\ReadDeputyshipCsv;

#[After(ReadDeputyshipCsv::class)]
final readonly class CreateSiriusCourtOrdersStep extends SqlStep
{
    /**
     * @return array<string>
     */
    protected function getSql(): array
    {
        return [
            'DELETE FROM staging.sirius_court_order WHERE TRUE',
            'INSERT INTO staging.sirius_court_order (
                court_order_uid,
                case_number,
                court_order_type,
                report_type,
                court_order_made_date,
                order_active
            ) SELECT
                di.order_uid,
                (ARRAY_AGG(di.case_number))[1],
                (ARRAY_AGG(di.order_type))[1],
                (ARRAY_AGG(di.report_type))[1],
                (ARRAY_AGG(di.order_made_date))[1],
                (ARRAY_AGG(di.order_active))[1]
            FROM staging.deputyship_ingest di
            GROUP BY di.order_uid'
        ];
    }
}
