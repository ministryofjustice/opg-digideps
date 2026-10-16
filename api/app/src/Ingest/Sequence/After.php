<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Sequence;

use OPG\Digideps\Backend\Ingest\AbstractStep;

#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final readonly class After
{
    /**
     * @template T of AbstractStep
     * @param class-string<T> $step
     */
    public function __construct(public string $step, public bool $required = true)
    {
    }
}
