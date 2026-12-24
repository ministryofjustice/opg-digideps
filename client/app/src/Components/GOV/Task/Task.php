<?php

declare(strict_types=1);

namespace OPG\Digideps\Frontend\Components\GOV\Task;

final readonly class Task
{
    public function __construct(
        public string $name,
        public string $status,
        public string $url,
        public string $callToAction,
        public ?string $statusColour = null,
        public ?string $description = null,
        public bool $descriptionHidden = false,
    ) {
    }
}
