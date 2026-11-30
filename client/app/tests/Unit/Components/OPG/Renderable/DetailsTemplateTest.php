<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Frontend\Unit\Components\OPG\Renderable;

use Dom\Element;
use Dom\HTMLDocument;
use OPG\Digideps\Frontend\Components\OPG\RichText\RichTextParser;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

final class DetailsTemplateTest extends KernelTestCase
{
    public function testRendersContentFromTheCallingTemplate(): void
    {
        $html = $this->renderTemplate(<<<'TWIG'
            {% set message = 'Content <inside> & more' %}
            <twig:GOV:Details summary="{{ heading }}">
                <p class="govuk-body">{{ message }}</p>
            </twig:GOV:Details>
            TWIG, ['heading' => 'More <information> & guidance']);

        $document = HTMLDocument::createFromString('<!DOCTYPE html><html lang="en"><body>' . $html . '</body></html>');
        $details = $document->querySelector('details.govuk-details');
        self::assertInstanceOf(Element::class, $details);
        self::assertSame('govuk-details', $details->getAttribute('data-module'));

        $summary = $details->querySelector('summary.govuk-details__summary');
        self::assertInstanceOf(Element::class, $summary);
        self::assertIsString($summary->textContent);
        self::assertSame('More <information> & guidance', mb_trim($summary->textContent));

        $content = $details->querySelector('div.govuk-details__text > p.govuk-body');
        self::assertInstanceOf(Element::class, $content);
        self::assertSame('Content <inside> & more', $content->textContent);
        self::assertStringContainsString('More &lt;information&gt; &amp; guidance', $html);
        self::assertStringContainsString('Content &lt;inside&gt; &amp; more', $html);
    }

    public function testExplicitContentTakesPrecedenceOverTheContentBlock(): void
    {
        $html = $this->renderTemplate(<<<'TWIG'
            <twig:GOV:Details summary="Summary" content="{{ value }}">
                <p>Block content</p>
            </twig:GOV:Details>
            TWIG, ['value' => '0']);

        $document = HTMLDocument::createFromString('<!DOCTYPE html><html lang="en"><body>' . $html . '</body></html>');
        $content = $document->querySelector('details.govuk-details > div.govuk-details__text');
        self::assertInstanceOf(Element::class, $content);
        self::assertNotNull($content->textContent);
        self::assertSame('0', trim($content->textContent));
        self::assertNull($content->querySelector('p'));
    }

    public function testRendersDetailsFromMarkdown(): void
    {
        $translator = self::createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturn("/// details | Markdown summary\nRead [guidance](https://example.test).\n///");
        $parser = new RichTextParser($translator);

        $html = $this->renderTemplate(
            '<twig:Render self="{{ text }}"/>',
            ['text' => $parser->parse('key', 'domain')],
        );

        $document = HTMLDocument::createFromString('<!DOCTYPE html><html lang="en"><body>' . $html . '</body></html>');
        $summary = $document->querySelector('details.govuk-details > summary');
        self::assertInstanceOf(Element::class, $summary);
        self::assertIsString($summary->textContent);
        self::assertSame('Markdown summary', mb_trim($summary->textContent));

        $link = $document->querySelector('details.govuk-details div.govuk-details__text p.govuk-body a');
        self::assertInstanceOf(Element::class, $link);
        self::assertSame('guidance', $link->textContent);
        self::assertSame('https://example.test', $link->getAttribute('href'));
    }

    /**
     * @param array<string, mixed> $context
     */
    private function renderTemplate(string $source, array $context): string
    {
        self::bootKernel(['debug' => true]);
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return $twig->createTemplate($source)->render($context);
    }
}
