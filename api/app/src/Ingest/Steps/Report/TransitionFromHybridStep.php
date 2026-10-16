<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\Report;

use OPG\Digideps\Backend\Ingest\Sequence\After;
use OPG\Digideps\Backend\Ingest\SqlStep;

#[After(UpdateSubTypeStep::class)]
final readonly class TransitionFromHybridStep extends SqlStep
{
    protected function getSql(): array
    {
        return [
            "
                UPDATE report r
                SET hw_court_order_id = NULL
                FROM court_order co
                JOIN staging.court_order_sibling_transition cst
                    ON cst.order_id = co.id
                LEFT JOIN staging.court_order_kind_transition ckt
                    ON ckt.order_id = co.id
                WHERE
                    co.status = 'ACTIVE'
                    AND COALESCE(ckt.new_kind, co.order_kind) = 'hybrid'
                    AND co.order_type = 'pfa'
                    AND r.pfa_court_order_id = co.id
                    AND cst.old_sibling_id = r.hw_court_order_id
            ", "
                UPDATE report r
                SET pfa_court_order_id = NULL
                FROM court_order co
                JOIN staging.court_order_sibling_transition cst
                    ON cst.order_id = co.id
                LEFT JOIN staging.court_order_kind_transition ckt
                    ON ckt.order_id = co.id
                WHERE
                    co.status = 'ACTIVE'
                    AND COALESCE(ckt.new_kind, co.order_kind) = 'hybrid'
                    AND co.order_type = 'hw'
                    AND r.hw_court_order_id = co.id
                    AND cst.old_sibling_id = r.pfa_court_order_id
            "
        ];
    }
}
