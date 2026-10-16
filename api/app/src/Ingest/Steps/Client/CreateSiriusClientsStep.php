<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\Client;

use OPG\Digideps\Backend\Ingest\Sequence\After;
use OPG\Digideps\Backend\Ingest\SqlStep;
use OPG\Digideps\Backend\Ingest\Steps\Csv\ReadLayCsvStep;
use OPG\Digideps\Backend\Ingest\Steps\Csv\ReadPaProCsvStep;

#[After(ReadLayCsvStep::class)]
#[After(ReadPaProCsvStep::class)]
final readonly class CreateSiriusClientsStep extends SqlStep
{
    /**
     * @return array<string>
     */
    protected function getSql(): array
    {
        return [
            'DELETE FROM staging.sirius_client WHERE TRUE',
            'INSERT INTO staging.sirius_client (
                case_number,
                client_first_name,
                client_last_name,
                client_date_of_birth,
                client_address1,
                client_address2,
                client_address3,
                client_address4,
                client_address5,
                client_post_code
            ) SELECT
                COALESCE(spi.case_number, sli.case_number),
                (ARRAY_AGG(COALESCE(spi.client_first_name, sli.client_first_name)))[1],
                (ARRAY_AGG(COALESCE(spi.client_last_name, sli.client_last_name)))[1],
                (ARRAY_AGG(spi.client_date_of_birth))[1],
                (ARRAY_AGG(COALESCE(spi.client_address1, sli.client_address1)))[1],
                (ARRAY_AGG(COALESCE(spi.client_address2, sli.client_address2)))[1],
                (ARRAY_AGG(COALESCE(spi.client_address3, sli.client_address3)))[1],
                (ARRAY_AGG(COALESCE(spi.client_address4, sli.client_address4)))[1],
                (ARRAY_AGG(COALESCE(spi.client_address5, sli.client_address5)))[1],
                (ARRAY_AGG(COALESCE(spi.client_post_code, sli.client_post_code)))[1]
            FROM staging.lay_ingest sli
            FULL OUTER JOIN staging.pa_pro_ingest spi
                ON sli.case_number = spi.case_number
            GROUP BY spi.case_number, sli.case_number'
        ];
    }
}
