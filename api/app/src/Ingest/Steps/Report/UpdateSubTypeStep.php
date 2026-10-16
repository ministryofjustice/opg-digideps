<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\Report;

use OPG\Digideps\Backend\Ingest\Sequence\After;
use OPG\Digideps\Backend\Ingest\SqlStep;
use OPG\Digideps\Backend\Ingest\Steps\CourtOrder\TransitionCourtOrderKindsStep;
use OPG\Digideps\Backend\Ingest\Steps\CourtOrder\UpdateCourtOrderDeputyTypesStep;

#[After(UpdateCourtOrderDeputyTypesStep::class)]
#[After(TransitionCourtOrderKindsStep::class)]
final readonly class UpdateSubTypeStep extends SqlStep
{
    protected function getSql(): array
    {
        return [
            "
                UPDATE report r
                SET sub_type = 'OPG104'
                FROM court_order co
                WHERE
                    r.hw_court_order_id = co.id
                    AND co.order_type = 'hw'
                    AND r.pfa_court_order_id IS NULL
                    AND r.submit_date IS NULL
                    AND r.un_submit_date IS NULL
                    AND NOT COALESCE(r.submitted, FALSE)
            ",
            "
                UPDATE report r
                SET sub_type = co.order_report_type
                FROM court_order co
                WHERE
                    r.pfa_court_order_id = co.id
                    AND co.order_type = 'pfa'
                    AND r.submit_date IS NULL
                    AND r.un_submit_date IS NULL
                    AND NOT COALESCE(r.submitted, FALSE)
            "
        ];
    }
}
