<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\Csv;

use OPG\Digideps\Backend\Entity\Staging\StagingLayIngest;
use OPG\Digideps\Backend\Ingest\CsvStep;
use OPG\Digideps\Backend\Ingest\IngestParameters;
use OPG\Digideps\Backend\Ingest\Utility\CsvSchema;

final readonly class ReadLayCsvStep extends CsvStep
{
    protected function getCsvSchema(bool $anonymise): CsvSchema
    {
        return StagingLayIngest::getCsvSchema($anonymise);
    }

    protected function getCsvPath(IngestParameters $ingestParameters): string
    {
        return $ingestParameters->layCsvPath;
    }

    protected function purgeYesterdaysData(): void
    {
        $this->connection->executeStatement('DELETE FROM staging.lay_ingest WHERE TRUE');
    }
}
