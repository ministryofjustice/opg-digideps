<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\Organisation;

use OPG\Digideps\Backend\Ingest\Sequence\After;
use OPG\Digideps\Backend\Ingest\SqlStep;

#[After(CreateSiriusOrganisationsStep::class)]
final readonly class LinkSiriusOrganisationsStep extends SqlStep
{
    protected function getSql(): string
    {
        return '
            UPDATE staging.sirius_organisation sso
            SET local_id = o.id
            FROM organisation o
            WHERE o.email_identifier = sso.domain
        ';
    }
}
