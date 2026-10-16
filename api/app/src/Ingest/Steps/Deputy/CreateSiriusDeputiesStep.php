<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\Deputy;

use OPG\Digideps\Backend\Ingest\Sequence\After;
use OPG\Digideps\Backend\Ingest\SqlStep;
use OPG\Digideps\Backend\Ingest\Steps\Csv\ReadLayCsvStep;
use OPG\Digideps\Backend\Ingest\Steps\Csv\ReadPaProCsvStep;

#[After(ReadLayCsvStep::class)]
#[After(ReadPaProCsvStep::class)]
final readonly class CreateSiriusDeputiesStep extends SqlStep
{
    /**
     * @return array<string>
     */
    protected function getSql(): array
    {
        return [
            'DELETE FROM staging.sirius_deputy WHERE TRUE',
            "INSERT INTO staging.sirius_deputy (
                deputy_uid,
                deputy_type,
                deputy_email,
                deputy_organisation,
                deputy_first_name,
                deputy_last_name,
                deputy_address1,
                deputy_address2,
                deputy_address3,
                deputy_address4,
                deputy_address5,
                deputy_post_code
            )
            SELECT
                COALESCE(spi.deputy_uid, sli.deputy_uid),
                UPPER((ARRAY_AGG(COALESCE(spi.deputy_type, 'LAY')))[1]),
                LOWER((ARRAY_AGG(spi.deputy_email))[1]),
                (ARRAY_AGG(spi.deputy_organisation))[1],
                (ARRAY_AGG(COALESCE(spi.deputy_first_name, sli.deputy_first_name)))[1],
                (ARRAY_AGG(COALESCE(spi.deputy_last_name, sli.deputy_last_name)))[1],
                (ARRAY_AGG(COALESCE(spi.deputy_address1, sli.deputy_address1)))[1],
                (ARRAY_AGG(COALESCE(spi.deputy_address2, sli.deputy_address2)))[1],
                (ARRAY_AGG(COALESCE(spi.deputy_address3, sli.deputy_address3)))[1],
                (ARRAY_AGG(COALESCE(spi.deputy_address4, sli.deputy_address4)))[1],
                (ARRAY_AGG(COALESCE(spi.deputy_address5, sli.deputy_address5)))[1],
                (ARRAY_AGG(COALESCE(spi.deputy_post_code, sli.deputy_post_code)))[1]
            FROM staging.lay_ingest sli
            FULL OUTER JOIN staging.pa_pro_ingest spi
                ON sli.deputy_uid = spi.deputy_uid
            GROUP BY spi.deputy_uid, sli.deputy_uid"
        ];
    }
}
