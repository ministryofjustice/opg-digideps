<?php

declare(strict_types=1);

namespace OPG\Digideps\Frontend\Components\OPG\Decisions;

use OPG\Digideps\Frontend\Components\OPG\RichText\RichTextParser;
use OPG\Digideps\Frontend\Components\RenderableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

#[AsTwigComponent]
class MentalCapacity
{
    public ?RenderableInterface $content = null;

    public function __construct(
        private readonly TranslatorInterface $translator
    ) {
    }

    public function mount(): void
    {
        $this->content = new RichTextParser($this->translator)->parse(
            'opg.decisions.mentalCapacity.content',
            'twig-components'
        );
    }
}
