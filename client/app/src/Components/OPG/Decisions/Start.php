<?php

declare(strict_types=1);

namespace OPG\Digideps\Frontend\Components\OPG\Decisions;

use OPG\Digideps\Frontend\Components\OPG\RichText\RichTextParser;
use OPG\Digideps\Frontend\Components\RenderableInterface;
use OPG\Digideps\Frontend\Entity\Client;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

#[AsTwigComponent]
class Start
{
    public ?RenderableInterface $content = null;

    public function __construct(
        private readonly TranslatorInterface $translator
    ) {
    }

    public function mount(Client $client): void
    {
        $this->content = new RichTextParser($this->translator, ['%client%' => $client->getFullname()])->parse(
            'opg.decisions.start.content',
            'twig-components',
            h: 2
        );
    }
}
