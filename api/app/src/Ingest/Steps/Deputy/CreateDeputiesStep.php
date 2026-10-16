<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\Deputy;

use OPG\Digideps\Backend\Ingest\Sequence\After;
use OPG\Digideps\Backend\Ingest\Sequence\Trigger;
use OPG\Digideps\Backend\Ingest\SqlStep;
use OPG\Digideps\Backend\Ingest\Steps\Organisation\CreateOrganisationsStep;

#[After(CreateOrganisationsStep::class)]
#[After(UpdateDeputiesStep::class)]
#[Trigger(LinkSiriusDeputiesStep::class)]
final readonly class CreateDeputiesStep extends SqlStep
{
    protected function getSql(): string
    {
        return "
            INSERT INTO deputy (
                firstname,
                lastname,
                email1,
                address1,
                address2,
                address3,
                address4,
                address5,
                address_postcode,
                deputy_uid,
                deputy_type,
                organisation_id,
                user_id,
                created_at
            )
            SELECT
                CASE
                    WHEN ssd.deputy_first_name = '' THEN ssd.deputy_organisation
                    ELSE ssd.deputy_first_name
                END,
                ssd.deputy_last_name,
                LOWER(ssd.deputy_email),
                ssd.deputy_address1,
                ssd.deputy_address2,
                ssd.deputy_address3,
                ssd.deputy_address4,
                ssd.deputy_address5,
                ssd.deputy_post_code,
                ssd.deputy_uid,
                ssd.deputy_type,
                CASE
                    WHEN ssd.deputy_type = 'LAY' THEN NULL
                    ELSE o.id
                END,
                u.id,
                NOW()
            FROM staging.sirius_deputy ssd
            LEFT JOIN organisation o
                ON ssd.deputy_email LIKE CONCAT('%@', o.email_identifier)
            LEFT JOIN dd_user u
                ON u.deputy_uid = ssd.deputy_uid::BIGINT
            WHERE ssd.local_id IS NULL
        ";
    }
}
