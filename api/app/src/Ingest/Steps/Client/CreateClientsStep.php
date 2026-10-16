<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\Client;

use OPG\Digideps\Backend\Ingest\Sequence\After;
use OPG\Digideps\Backend\Ingest\Sequence\Trigger;
use OPG\Digideps\Backend\Ingest\SqlStep;

#[After(UpdateClientsStep::class)]
#[Trigger(LinkSiriusClientsStep::class)]
final readonly class CreateClientsStep extends SqlStep
{
    protected function getSql(): string
    {
        return '
            INSERT INTO client (
                case_number,
                firstname,
                lastname,
                address,
                address2,
                address3,
                address4,
                address5,
                postcode,
                date_of_birth,
                created_at
            )
            SELECT
                ssc.case_number,
                ssc.client_first_name,
                ssc.client_last_name,
                ssc.client_address1,
                ssc.client_address2,
                ssc.client_address3,
                ssc.client_address4,
                ssc.client_address5,
                ssc.client_post_code,
                ssc.client_date_of_birth,
                now()
            FROM staging.sirius_client ssc
            WHERE ssc.local_id IS NULL
        ';
    }
}
