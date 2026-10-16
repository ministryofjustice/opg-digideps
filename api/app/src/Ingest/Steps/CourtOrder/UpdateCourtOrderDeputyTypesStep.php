<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\CourtOrder;

use OPG\Digideps\Backend\Ingest\Sequence\After;
use OPG\Digideps\Backend\Ingest\SqlStep;

#[After(UpdateCourtOrderDeputiesStep::class)]
final readonly class UpdateCourtOrderDeputyTypesStep extends SqlStep
{
    protected function getSql(): string
    {
        return "
            UPDATE court_order co
            SET deputy_type = dt.deputy_type
            FROM (
                SELECT
                    cod.court_order_id,
                    CASE
                        WHEN 'PRO' = ANY (ARRAY_AGG(d.deputy_type)) THEN 'PRO'
                        WHEN 'PA' = ANY (ARRAY_AGG(d.deputy_type)) THEN 'PA'
                        ELSE 'LAY'
                    END AS deputy_type
                FROM court_order_deputy cod
                JOIN deputy d
                    ON d.id = cod.deputy_id
                GROUP BY cod.court_order_id
            ) dt
            WHERE
                co.status = 'ACTIVE'
                AND dt.court_order_id = co.id
        ";
    }
}
