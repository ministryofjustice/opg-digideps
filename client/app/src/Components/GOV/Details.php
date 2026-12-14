<?php

declare(strict_types=1);

namespace OPG\Digideps\Frontend\Components\GOV;

use OPG\Digideps\Frontend\Components\RenderableInterface;

final class Details implements RenderableInterface
{
    public function __construct(
        private readonly RenderableInterface $summary,
        private readonly ?RenderableInterface $content,
        private readonly bool $open = false,
    ) {
    }

    public string $componentName {
        get => 'GOV:Details';
    }

    public array $props {
        get => [
            'summary' => $this->summary,
            'content' => $this->content,
            'open' => $this->open
        ];
    }
}
