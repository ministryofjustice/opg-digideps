<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Fixture\Ingest;

final readonly class IngestDetailChange
{
    /**
     * @var array<int, true>
     */
    private array $lookup;

    public function __construct(int ...$days)
    {
        $lookup = [];
        foreach ($days as $day) {
            $lookup[$day] = true;
        }
        $this->lookup = $lookup;
    }

    public function hasChangeOn(int $day): bool
    {
        return $this->lookup[$day] ?? false;
    }
}
