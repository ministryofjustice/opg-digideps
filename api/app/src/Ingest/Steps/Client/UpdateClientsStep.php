<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\Client;

use OPG\Digideps\Backend\Ingest\Sequence\After;
use OPG\Digideps\Backend\Ingest\SqlStep;

#[After(LinkSiriusClientsStep::class)]
final readonly class UpdateClientsStep extends SqlStep
{
    protected function getSql(): string
    {
        return '
            UPDATE client c
            SET
                firstname = ssc.client_first_name,
                lastname = ssc.client_last_name,
                address = ssc.client_address1,
                address2 = ssc.client_address2,
                address3 = ssc.client_address3,
                address4 = ssc.client_address4,
                address5 = ssc.client_address5,
                postcode = ssc.client_post_code,
                date_of_birth = COALESCE(ssc.client_date_of_birth, c.date_of_birth)
            FROM staging.sirius_client ssc
            WHERE c.id = ssc.local_id
        ';
    }
}
