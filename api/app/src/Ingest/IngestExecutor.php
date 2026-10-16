<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest;

use OPG\Digideps\Backend\Ingest\Sequence\Sequencer;
use OPG\Digideps\Backend\Ingest\Steps\MainStep;
use Psr\Log\LoggerInterface;

final readonly class IngestExecutor
{
    private bool $dryRun;

    public function __construct(
        private Sequencer $sequencer,
        private LoggerInterface $logger,
    ) {
        $this->dryRun = false;
    }

    /**
     * @template T of AbstractStep
     * @param class-string<T> $target
     */
    public function run(string $target = MainStep::class): bool
    {
        return $this->runSequence(...$this->sequencer->getStepsFor($target));
    }

    private function runSequence(AbstractStep ...$steps): bool
    {
        $count = count($steps);
        if ($count === 0) {
            $this->logger->warning("Empty sequence");
            return false;
        }
        $this->logger->info('IngestExecutor: Starting sequence');
        foreach ($steps as $step) {
            if (!$step->runInTransaction($this->dryRun)) {
                $this->logger->error("Aborting sequence after failed step: {$step->getName()}");
                return false;
            }
        }
        $this->logger->info('IngestExecutor: Finished sequence');
        return true;
    }
}
