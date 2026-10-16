<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\CourtOrder;

use OPG\Digideps\Backend\Ingest\Sequence\After;
use OPG\Digideps\Backend\Ingest\SqlStep;

#[After(UpdateCourtOrderDeputiesStep::class)]
#[After(TransitionCourtOrderSiblingsStep::class)]
final readonly class TransitionCourtOrderKindsStep extends SqlStep
{
    protected function getSql(): array
    {
        return [
            '
                DELETE FROM staging.court_order_kind_transition WHERE TRUE
            ', "
                WITH data AS (
                    SELECT
                        cod.court_order_id,
                        ARRAY_AGG(cod.deputy_id ORDER BY cod.deputy_id) AS deputy_ids
                    FROM court_order_deputy cod
                    GROUP BY cod.court_order_id
                )
                INSERT INTO staging.court_order_kind_transition (order_id, old_kind, new_kind)
                SELECT
                    co.id,
                    co.order_kind,
                    CASE
                        WHEN ds2.deputy_ids IS NULL THEN 'single'
                        ELSE CASE
                            WHEN ds1.deputy_ids = ds2.deputy_ids THEN 'hybrid'
                            ELSE 'dual'
                        END
                    END AS new_kind
                FROM court_order co
                JOIN data ds1
                    ON co.id = ds1.court_order_id
                LEFT JOIN court_order s
                    ON s.id = co.sibling_id
                    AND s.status = 'ACTIVE'
                LEFT JOIN data ds2
                    ON s.id = ds2.court_order_id
                WHERE
                    co.status = 'ACTIVE'
                    AND co.order_kind <> CASE
                        WHEN ds2.deputy_ids IS NULL THEN 'single'
                        ELSE CASE
                            WHEN ds1.deputy_ids = ds2.deputy_ids THEN 'hybrid'
                            ELSE 'dual'
                        END
                    END
            ", "
                UPDATE court_order co
                SET order_kind = t.new_kind
                FROM staging.court_order_kind_transition t
                WHERE co.id = t.order_id
            ",
        ];
    }
}
