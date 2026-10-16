<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Fixture\Ingest;

final readonly class IngestActive
{
    /**
     * @var array<bool|null> $active
     */
    private array $active;
    private int $lastIndex;

    public function __construct(?bool ...$active)
    {
        $this->active = $active;
        $this->lastIndex = count($this->active) - 1;
    }

    private function valueOn(int $day): ?bool
    {
        return $day < $this->lastIndex ? $this->active[$day] : $this->active[$this->lastIndex];
    }

    public function isPresentOn(int $day): bool
    {
        return $this->valueOn($day) !== null;
    }

    public function isActiveOn(int $day): bool
    {
        return $this->valueOn($day) === true;
    }
}
