<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\Csv;

use OPG\Digideps\Backend\Entity\Staging\StagingPaProIngest;
use OPG\Digideps\Backend\Ingest\CsvStep;
use OPG\Digideps\Backend\Ingest\IngestParameters;
use OPG\Digideps\Backend\Ingest\Utility\CsvSchema;

final readonly class ReadPaProCsvStep extends CsvStep
{
    protected function getCsvSchema(bool $anonymise): CsvSchema
    {
        return StagingPaProIngest::getCsvSchema($anonymise);
    }

    protected function getCsvPath(IngestParameters $ingestParameters): string
    {
        return $ingestParameters->paProCsvPath;
    }

    protected function purgeYesterdaysData(): void
    {
        $this->connection->executeStatement('DELETE FROM staging.pa_pro_ingest WHERE TRUE');
    }
}
