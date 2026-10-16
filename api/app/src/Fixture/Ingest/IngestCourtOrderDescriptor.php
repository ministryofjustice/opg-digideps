<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Fixture\Ingest;

use OPG\Digideps\Common\CourtOrder\CourtOrderReportType;
use OPG\Digideps\Common\CourtOrder\CourtOrderType;

final readonly class IngestCourtOrderDescriptor
{
    public function __construct(
        public IngestDeputySet $deputySet,
        public IngestOrderUid $orderUid,
        public CourtOrderType $orderType,
        public CourtOrderReportType $reportType,
        public IngestActive $orderActive,
        public int $madeDate,
    ) {
    }
}
