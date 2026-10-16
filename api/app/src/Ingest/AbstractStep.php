<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use OPG\Digideps\Backend\Ingest\Utility\FileSystemInterface;
use Psr\Log\LoggerInterface;

abstract readonly class AbstractStep
{
    protected Connection $connection;

    final public function __construct(
        protected LoggerInterface $logger,
        protected EntityManagerInterface $entityManager,
        protected IngestParameters $ingestParameters,
        protected FileSystemInterface $fileSystem
    ) {
        $this->connection = $this->entityManager->getConnection();
    }

    final public function getName(): string
    {
        $parts = explode('\\', static::class);
        return $parts[count($parts) - 1];
    }

    final public function runInTransaction(bool $dryRun): bool
    {
        $this->logger->notice("Step started: {$this->getName()}");
        try {
            $this->entityManager->flush();
            $this->entityManager->clear();
            $this->connection->transactional(function () use ($dryRun) {
                $this->run();
                if ($dryRun) {
                    throw new DryRunException();
                }
            });
            $this->entityManager->flush();
            $this->entityManager->clear();
            $this->logger->notice("Step succeeded: {$this->getName()}");
            return true;
        } catch (\Throwable $throwable) {
            if ($throwable instanceof DryRunException) {
                $this->logger->notice("Dry run step succeeded: {$this->getName()}");
                return true;
            }
            $this->logger->error("Step failed: {$this->getName()} - {$throwable->getMessage()}");
            return false;
        }
    }

    abstract protected function run(): void;
}
