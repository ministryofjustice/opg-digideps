<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Fixture\Ingest;

use OPG\Digideps\Backend\Entity\Counter\Counter;

final class IngestCaseNumber implements \Stringable
{
    public string $value;

    public function __construct(Counter $counter)
    {
        $this->value = $counter->nextString(8, '5', 't');
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
