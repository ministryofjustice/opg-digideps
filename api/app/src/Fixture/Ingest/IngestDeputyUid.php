<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Fixture\Ingest;

use OPG\Digideps\Backend\Entity\Counter\Counter;

final class IngestDeputyUid implements \Stringable
{
    public string $value;

    public function __construct(Counter $counter)
    {
        $this->value = $counter->nextString(8, '9');
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
