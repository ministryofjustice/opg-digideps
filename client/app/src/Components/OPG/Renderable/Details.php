<?php

declare(strict_types=1);

namespace OPG\Digideps\Frontend\Components\OPG\Renderable;

use OPG\Digideps\Frontend\Components\RenderableInterface;

final class Details implements RenderableInterface
{
    public function __construct(
        private readonly RenderableArray $summary,
        private readonly RenderableArray $content,
    ) {
    }

    public string $componentName {
        get => 'OPG:Renderable:Details';
    }

    public array $props {
        get => [
            'summary' => $this->summary,
            'content' => $this->content,
        ];
    }
}
