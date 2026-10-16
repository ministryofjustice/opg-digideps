<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps;

use OPG\Digideps\Backend\Ingest\Sequence\After;
use OPG\Digideps\Backend\Ingest\CheckpointStep;
use OPG\Digideps\Backend\Ingest\Steps\Report\CreateReportsStep;

#[After(CreateReportsStep::class)]
final readonly class MainStep extends CheckpointStep
{
}
