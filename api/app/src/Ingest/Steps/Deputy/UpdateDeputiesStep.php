<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\Deputy;

use OPG\Digideps\Backend\Ingest\Sequence\After;
use OPG\Digideps\Backend\Ingest\SqlStep;
use OPG\Digideps\Backend\Ingest\Steps\Organisation\UpdateOrganisationsStep;

#[After(UpdateOrganisationsStep::class)]
#[After(LinkSiriusDeputiesStep::class)]
final readonly class UpdateDeputiesStep extends SqlStep
{
    protected function getSql(): string
    {
        return "
            UPDATE deputy d
            SET
                firstname = COALESCE(CASE
                    WHEN ssd.deputy_first_name = '' THEN ssd.deputy_organisation
                    ELSE ssd.deputy_first_name
                END, d.firstname),
                lastname = ssd.deputy_last_name,
                email1 = LOWER(COALESCE(ssd.deputy_email, d.email1)),
                address1 = ssd.deputy_address1,
                address2 = ssd.deputy_address2,
                address3 = ssd.deputy_address3,
                address4 = ssd.deputy_address4,
                address5 = ssd.deputy_address5,
                address_postcode = ssd.deputy_post_code,
                deputy_type = ssd.deputy_type,
                organisation_id = CASE
                    WHEN ssd.deputy_type = 'LAY' THEN NULL
                    ELSE o.id
                END,
                user_id = u.id
            FROM staging.sirius_deputy ssd
            LEFT JOIN organisation o
                ON ssd.deputy_email LIKE CONCAT('%@', o.email_identifier)
                OR ssd.deputy_email = o.email_identifier
            LEFT JOIN dd_user u
                ON u.deputy_uid = ssd.deputy_uid::BIGINT
            WHERE d.id = ssd.local_id
        ";
    }
}
