<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Frontend\Unit\Components\OPG\Renderable;

use Dom\Element;
use Dom\HTMLDocument;
use OPG\Digideps\Frontend\Components\OPG\RichText\RichTextParser;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

final class DetailsTemplateTest extends KernelTestCase
{
    public function testRendersContentFromTheCallingTemplate(): void
    {
        $html = $this->renderTemplate(<<<'TWIG'
            {% set message = 'Content <inside> & more' %}
            <twig:GOV:Details summary="{{ heading }}" class="govuk-!-padding-top-5 behat-region-details" open="{{ true }}">
                <twig:GOV:Paragraph class="govuk-heading-s">{{ message }}</twig:GOV:Paragraph>
            </twig:GOV:Details>
            TWIG, ['heading' => 'More <information> & guidance']);

        $document = HTMLDocument::createFromString('<!DOCTYPE html><html lang="en"><body>' . $html . '</body></html>');
        $details = $document->querySelector('details.govuk-details');
        self::assertInstanceOf(Element::class, $details);
        self::assertSame('govuk-details govuk-!-padding-top-5 behat-region-details', $details->getAttribute('class'));
        self::assertSame('govuk-details', $details->getAttribute('data-module'));
        self::assertTrue($details->hasAttribute('open'));

        $summary = $details->querySelector('summary.govuk-details__summary');
        self::assertInstanceOf(Element::class, $summary);
        self::assertIsString($summary->textContent);
        self::assertSame('More <information> & guidance', mb_trim($summary->textContent));

        $content = $details->querySelector('div.govuk-details__text > p.govuk-body');
        self::assertInstanceOf(Element::class, $content);
        self::assertSame('govuk-body govuk-heading-s', $content->getAttribute('class'));
        self::assertIsString($content->textContent);
        self::assertSame('Content <inside> & more', mb_trim($content->textContent));
        self::assertStringContainsString('More &lt;information&gt; &amp; guidance', $html);
        self::assertStringContainsString('Content &lt;inside&gt; &amp; more', $html);
    }

    #[TestWith([true, 'govuk-details govuk-!-margin-bottom-0'])]
    #[TestWith([false, 'govuk-details'])]
    public function testRendersConditionalClasses(bool $collapseMargin, string $expectedClasses): void
    {
        $html = $this->renderTemplate(<<<'TWIG'
            <twig:GOV:Details summary="Summary" class="{{ collapseMargin ? 'govuk-!-margin-bottom-0' : '' }}" role="group">
                Content
            </twig:GOV:Details>
            TWIG, ['collapseMargin' => $collapseMargin]);

        $document = HTMLDocument::createFromString('<!DOCTYPE html><html lang="en"><body>' . $html . '</body></html>');
        $details = $document->querySelector('body > details');
        self::assertInstanceOf(Element::class, $details);
        self::assertSame($expectedClasses, trim($details->getAttribute('class') ?? ''));
        self::assertSame('group', $details->getAttribute('role'));
        self::assertSame('govuk-details', $details->getAttribute('data-module'));
        self::assertFalse($details->hasAttribute('open'));
    }

    public function testDetailsMacroPreservesClassesAndContent(): void
    {
        $html = $this->renderTemplate(<<<'TWIG'
            {% from '@App/Macros/macros.html.twig' import details %}
            {% set text %}
                <twig:GOV:Paragraph>{{ message }}</twig:GOV:Paragraph>
            {% endset %}
            {{ details({
                summaryText: 'Summary',
                classes: 'behat-region-lodging-summary',
                text: text,
            }) }}
            {{ details({summaryText: 'No optional content'}) }}
            TWIG, ['message' => 'Macro <content>']);

        $document = HTMLDocument::createFromString('<!DOCTYPE html><html lang="en"><body>' . $html . '</body></html>');
        $details = $document->querySelector('body > details.behat-region-lodging-summary');
        self::assertInstanceOf(Element::class, $details);
        self::assertSame('govuk-details behat-region-lodging-summary', $details->getAttribute('class'));
        $content = $details->querySelector('div.govuk-details__text > p.govuk-body');
        self::assertInstanceOf(Element::class, $content);
        self::assertIsString($content->textContent);
        self::assertSame('Macro <content>', mb_trim($content->textContent ?? ''));

        $emptyDetails = $document->querySelector('body > details:last-child');
        self::assertInstanceOf(Element::class, $emptyDetails);
        self::assertSame('govuk-details', trim($emptyDetails->getAttribute('class') ?? ''));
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
