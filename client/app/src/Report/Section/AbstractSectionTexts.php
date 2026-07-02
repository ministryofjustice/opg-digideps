<?php

declare(strict_types=1);

namespace OPG\Digideps\Frontend\Report\Section;

use OPG\Digideps\Common\Report\ReportMetadata;
use OPG\Digideps\Common\Report\Section\ReportSection;
use OPG\Digideps\Common\Utility\Ghost;
use OPG\Digideps\Frontend\Components\OPG\RichText\RichTextParser;
use OPG\Digideps\Frontend\Components\RenderableInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @phpstan-sealed SectionTexts
 * This class only exists to separate concerns.
 */
abstract class AbstractSectionTexts
{
    protected readonly ?SectionTexts $previous;
    protected readonly ?SectionTexts $next;

    final public function __construct(
        private readonly ReportSection $section,
        private readonly ReportMetadata $metadata,
        private readonly TranslatorInterface $translator,
        private readonly RouterInterface $router,
        /**
         * @var array<string, string>
         */
        private readonly array $parameters
    ) {
        $previousSection = $this->metadata->getSectionBefore($this->section);
        $this->previous = $previousSection !== null ? Ghost::new(SectionTexts::class, function (SectionTexts $texts) use ($previousSection): void {
            $texts->__construct(
                $previousSection,
                $this->metadata,
                $this->translator,
                $this->router,
                $this->parameters
            );
        }) : null;
        $nextSection = $this->metadata->getSectionAfter($this->section);
        $this->next = $nextSection !== null ? Ghost::new(SectionTexts::class, function (SectionTexts $texts) use ($nextSection): void {
            $texts->__construct(
                $nextSection,
                $this->metadata,
                $this->translator,
                $this->router,
                $this->parameters
            );
        }) : null;
    }

    final public function hasTranslation(string $key, bool $common = false): bool
    {
        $key = $this->getKey($key, $common);
        $text = $this->translator->trans($this->getKey($key, $common));
        return $text !== $key && !empty($text);
    }

    private function getKey(string $key, bool $common = false): string
    {
        return $common ? "common.{$key}" : "{$key}.{$this->section->value}";
    }

    final protected function translate(string $key, bool $common = false): string
    {
        $key = $this->getKey($key, $common);
        return $this->translator->trans($key, $this->parameters, 'report-sections');
    }

    final protected function richText(string $key, bool $common = false): RenderableInterface
    {
        $key = $this->getKey($key, $common);
        $parser = new RichTextParser($this->translator, $this->parameters, fn (string $sectionId) => $this->sectionLinkResolver($sectionId));
        return $parser->parse($this->getKey($key, $common), 'report-sections', 2);
    }

    /**
     * @return array{string, string}
     */
    private function sectionLinkResolver(string $sectionId): array
    {
        $section = ReportSection::tryFrom($sectionId);
        if ($section !== null) {
            $section = $this->metadata->getSectionLike($section);
        }
        $link = $section !== null ? $this->metadata->getSectionLink($section) : $this->metadata->getOverviewLink();
        return [
            $this->translator->trans($link->text->key, domain: $link->text->domain),
            $this->router->generate($link->url->name, $link->url->parameters),
        ];
    }
}
