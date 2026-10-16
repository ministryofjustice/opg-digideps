<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\Organisation;

use OPG\Digideps\Backend\Ingest\Sequence\After;
use OPG\Digideps\Backend\Ingest\SqlStep;

#[After(LinkSiriusOrganisationsStep::class)]
final readonly class UpdateOrganisationsStep extends SqlStep
{
    protected function getSql(): string
    {
        return "
            UPDATE organisation o
            SET name = CASE
                WHEN COALESCE(sso.name, '') <> '' THEN sso.name
                WHEN o.name <> '' THEN o.name
                ELSE 'Your Organisation'
            END
            FROM staging.sirius_organisation sso
            WHERE
                o.id = sso.local_id
                AND o.name NOT IN ('Your Organisation', '') -- disable name updates once a proper name is set
        ";
    }
}
