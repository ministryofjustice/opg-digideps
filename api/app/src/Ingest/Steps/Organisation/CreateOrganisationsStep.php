<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\Organisation;

use OPG\Digideps\Backend\Ingest\Sequence\After;
use OPG\Digideps\Backend\Ingest\Sequence\Trigger;
use OPG\Digideps\Backend\Ingest\SqlStep;

#[After(UpdateOrganisationsStep::class)]
#[Trigger(LinkSiriusOrganisationsStep::class)]
final readonly class CreateOrganisationsStep extends SqlStep
{
    protected function getSql(): string
    {
        return "
            INSERT INTO organisation (name, email_identifier, is_activated)
            SELECT
                CASE
                    WHEN COALESCE(sso.name, '') = '' THEN 'Your Organisation'
                    ELSE sso.name
                END,
                sso.domain,
                TRUE
            FROM staging.sirius_organisation sso
            WHERE sso.local_id IS NULL
        ";
    }
}
