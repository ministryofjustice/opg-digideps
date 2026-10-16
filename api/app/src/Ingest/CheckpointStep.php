<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest;

abstract readonly class CheckpointStep extends AbstractStep
{
    final protected function run(): void
    {
        $this->logger->notice("Checkpoint reached: {$this->getName()}");
    }
}
