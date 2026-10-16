<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest;

abstract readonly class SqlStep extends AbstractStep
{
    final protected function run(): void
    {
        $sql = $this->getSql();
        if (is_string($sql)) {
            $rowCount = $this->connection->executeQuery($sql, $this->getParameters())->rowCount();
            $this->logger->notice("{$this->getName()}: Affected {$rowCount} rows.");
        } else {
            foreach ($sql as $i => $query) {
                $rowCount = $this->connection->executeQuery($query)->rowCount();
                $this->logger->notice("{$this->getName()} ({$i}): Affected {$rowCount} rows.");
            }
        }
    }

    /**
     * @return string|array<string>
     */
    abstract protected function getSql(): string|array;

    /**
     * Ignored if there is more than one query.
     *
     * @return list<mixed>|array<string, mixed>
     */
    protected function getParameters(): array
    {
        return [];
    }
}
