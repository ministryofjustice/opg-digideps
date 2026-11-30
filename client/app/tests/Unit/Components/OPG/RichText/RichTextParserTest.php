<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Frontend\Unit\Components\OPG\RichText;

use OPG\Digideps\Frontend\Components\GOV\Renderable\Paragraph;
use OPG\Digideps\Frontend\Components\OPG\Renderable\Details;
use OPG\Digideps\Frontend\Components\OPG\Renderable\RenderableArray;
use OPG\Digideps\Frontend\Components\OPG\RichText\RichTextParser;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

class RichTextParserTest extends TestCase
{
    public function testParseDetailsBlock(): void
    {
        $translator = self::createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturn("Before\n/// details | More information\nInside the details block\n0\n///\nAfter");

        $parser = new RichTextParser($translator);
        $result = $parser->parse('key', 'domain');
        $elements = $result->props['self'];

        self::assertIsArray($elements);
        self::assertCount(3, $elements);
        $details = $elements[1];
        self::assertInstanceOf(Details::class, $details);

        $summary = $details->props['summary'];
        self::assertInstanceOf(RenderableArray::class, $summary);
        $summaryParts = $summary->props['self'];
        self::assertIsArray($summaryParts);
        self::assertSame(['More information'], $summaryParts);

        $content = $details->props['content'];
        self::assertInstanceOf(RenderableArray::class, $content);
        $contentElements = $content->props['self'];
        self::assertIsArray($contentElements);
        self::assertCount(2, $contentElements);

        $paragraph = $contentElements[0];
        self::assertInstanceOf(Paragraph::class, $paragraph);

        $paragraphText = $paragraph->props['text'];
        self::assertIsArray($paragraphText);
        self::assertSame('Inside the details block', $paragraphText[0]);

        $zeroParagraph = $contentElements[1];
        self::assertInstanceOf(Paragraph::class, $zeroParagraph);

        $zeroText = $zeroParagraph->props['text'];
        self::assertIsArray($zeroText);
        self::assertSame('0', $zeroText[0]);
    }

    public function testParseNestedDetailsBlocks(): void
    {
        $translator = self::createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturn("/// details | Outer\nOuter content\n/// details | Inner\nInner content\n///\n///");

        $parser = new RichTextParser($translator);
        $result = $parser->parse('key', 'domain');
        $elements = $result->props['self'];
        self::assertIsArray($elements);
        $outerDetails = $elements[0];

        self::assertInstanceOf(Details::class, $outerDetails);
        $outerContentRenderable = $outerDetails->props['content'];
        self::assertInstanceOf(RenderableArray::class, $outerContentRenderable);
        $outerContent = $outerContentRenderable->props['self'];
        self::assertIsArray($outerContent);

        $innerDetails = $outerContent[1];
        self::assertInstanceOf(Details::class, $innerDetails);
        $innerSummary = $innerDetails->props['summary'];
        self::assertInstanceOf(RenderableArray::class, $innerSummary);
        $innerSummaryParts = $innerSummary->props['self'];
        self::assertIsArray($innerSummaryParts);
        self::assertSame(['Inner'], $innerSummaryParts);
    }
}
