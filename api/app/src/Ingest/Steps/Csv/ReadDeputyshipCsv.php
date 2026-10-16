<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\Csv;

use OPG\Digideps\Backend\Entity\Staging\StagingDeputyshipIngest;
use OPG\Digideps\Backend\Ingest\CsvStep;
use OPG\Digideps\Backend\Ingest\IngestParameters;
use OPG\Digideps\Backend\Ingest\Utility\CsvSchema;

final readonly class ReadDeputyshipCsv extends CsvStep
{
    protected function getCsvSchema(bool $anonymise): CsvSchema
    {
        return StagingDeputyshipIngest::getCsvSchema($anonymise);
    }

    protected function getCsvPath(IngestParameters $ingestParameters): string
    {
        return $ingestParameters->orderCsvPath;
    }

    protected function purgeYesterdaysData(): void
    {
        $this->connection->executeStatement('DELETE FROM staging.deputyship_ingest WHERE TRUE');
    }
}
