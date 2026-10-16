<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\CourtOrder;

use OPG\Digideps\Backend\Ingest\Sequence\After;
use OPG\Digideps\Backend\Ingest\SqlStep;

#[After(CreateCourtOrdersStep::class)]
final readonly class TransitionCourtOrderSiblingsStep extends SqlStep
{
    protected function getSql(): array
    {
        return [
            '
                DELETE FROM staging.court_order_sibling_transition WHERE TRUE
            ', "
                INSERT INTO staging.court_order_sibling_transition (order_id, old_sibling_id, new_sibling_id)
                SELECT co.id, co.sibling_id, s.id
                FROM court_order co
                LEFT JOIN court_order s
                    ON co.client_id = s.client_id
                    AND co.order_type <> s.order_type
                    AND co.id <> s.id
                    AND s.status = 'ACTIVE'
                WHERE
                    co.status = 'ACTIVE'
                    AND COALESCE(co.sibling_id, 0) <> COALESCE(s.id, 0)
            ", "
                INSERT INTO staging.court_order_sibling_transition (order_id, old_sibling_id, new_sibling_id)
                SELECT co.id, co.sibling_id, NULL
                FROM court_order co
                WHERE
                    co.status <> 'ACTIVE'
                    AND co.sibling_id IS NOT NULL
            ", "
                UPDATE court_order co
                SET sibling_id = t.new_sibling_id
                FROM staging.court_order_sibling_transition t
                WHERE co.id = t.order_id
            ",
        ];
    }
}
