<?php

declare(strict_types=1);

namespace OPG\Digideps\Frontend\Components\OPG\RichText;

use OPG\Digideps\Frontend\Components\GOV\List\ListBuilder;
use OPG\Digideps\Frontend\Components\GOV\List\UnorderedList;
use OPG\Digideps\Frontend\Components\GOV\Renderable\Heading;
use OPG\Digideps\Frontend\Components\GOV\Renderable\Link;
use OPG\Digideps\Frontend\Components\GOV\Renderable\Paragraph;
use OPG\Digideps\Frontend\Components\OPG\Renderable\Details;
use OPG\Digideps\Frontend\Components\OPG\Renderable\RenderableArray;
use OPG\Digideps\Frontend\Components\RenderableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * This class allows to interpret text in the translation files as a limited subset of Markdown.
 * The limitation that the source Markdown comes from a translation file is to preempt any XSS vulnerability,
 * that said all outputs are still escaped by twig. (But this has known limitations, particularly with URLs.)
 *
 * Every line is considered a block by itself, this differs from standard Markdown.
 *
 * The exception is an unordered list where each consecutive line starting with `- ` is an entry in that list.
 * Note that neither ordered nor nested lists are supported.
 *
 * Only one header level (a line starting with `# `) is supported. The tag to use is controlled with the `$h` parameter.
 * Inline links are supported inside plain paragraphs. Pass `$linkResolver` to handle them in a special way.
 *
 * Details blocks use `/// details | Summary` as an opening line and `///` as a closing line; they may be nested.
 */
final readonly class RichTextParser
{
    /**
     * @var callable(string): array{string, string} $linkResolver
     */
    private mixed $linkResolver;

    /**
     * @param array<string, string> $parameters
     * @param null|callable(string): array{string, string} $linkResolver
     */
    public function __construct(
        private TranslatorInterface $translator,
        private array $parameters = [],
        ?callable $linkResolver = null,
    ) {
        $this->linkResolver = $linkResolver ?? [$this, 'defaultLinkResolver'];
    }

    public function parse(string $key, string $domain, int $h = 1, string $size = 'm'): RenderableInterface
    {
        $raw = $this->translator->trans($key, [], $domain);
        $lines = array_values(array_filter(explode("\n", $raw), static fn (string $line): bool => $line !== ''));

        return new RenderableArray(...$this->parseLines($lines, $h, $size));
    }

    /**
     * @param array<string> $lines
     * @return array<RenderableInterface>
     */
    private function parseLines(array $lines, int $h, string $size): array
    {
        $renderBuffer = [];
        $listBuffer = [];

        for ($index = 0, $count = count($lines); $index < $count; $index++) {
            $summary = $this->detailsSummary($lines[$index]);
            if ($summary !== null && ($endIndex = $this->findDetailsEnd($lines, $index)) !== null) {
                if (!empty($listBuffer)) {
                    $renderBuffer[] = $this->handleList(...$listBuffer);
                    $listBuffer = [];
                }

                $content = array_slice($lines, $index + 1, $endIndex - $index - 1);
                $renderBuffer[] = $this->handleDetails($summary, $content, $h, $size);
                $index = $endIndex;
            } else {
                $this->parseLine($lines[$index], $listBuffer, $renderBuffer, $h, $size);
            }
        }
        $this->parseLine(null, $listBuffer, $renderBuffer, $h, $size);

        return $renderBuffer;
    }

    /**
     * @param array<string> $lines
     */
    private function findDetailsEnd(array $lines, int $startIndex): ?int
    {
        $depth = 1;

        for ($index = $startIndex + 1, $count = count($lines); $index < $count; $index++) {
            if ($this->detailsSummary($lines[$index]) !== null) {
                $depth++;
            } elseif (mb_trim($lines[$index]) === '///') {
                $depth--;
                if ($depth === 0) {
                    return $index;
                }
            }
        }

        return null;
    }

    private function detailsSummary(string $line): ?string
    {
        $matches = [];
        return preg_match('~^\s*///\s+details\s+\|\s*(.+?)\s*$~u', $line, $matches) === 1
            ? $matches[1]
            : null;
    }

    /**
     * @param array<string> $content
     */
    private function handleDetails(string $summary, array $content, int $h, string $size): Details
    {
        return new Details(
            new RenderableArray(...$this->handleLine($summary)),
            new RenderableArray(...$this->parseLines($content, $h, $size)),
        );
    }

    /**
     * @param array<string> $listBuffer
     * @param array<RenderableInterface> $renderBuffer
     */
    private function parseLine(?string $line, array &$listBuffer, array &$renderBuffer, int $h, string $size): void
    {
        if ($line === null) {
            if (!empty($listBuffer)) {
                $renderBuffer[] = $this->handleList(...$listBuffer);
            }
        } elseif (!empty($listBuffer) && $line[0] !== '-') {
            $renderBuffer[] = $this->handleList(...$listBuffer);
            $listBuffer = [];
            $this->parseLine($line, $listBuffer, $renderBuffer, $h, $size);
        } elseif ($line[0] === '-') {
            $listBuffer[] = mb_trim(mb_substr($line, 1));
        } elseif ($line[0] === '#') {
            $renderBuffer[] = $this->handleHeader($line, $h, $size);
        } else {
            $renderBuffer[] = $this->handleParagraph($line);
        }
    }

    private function handleList(string ...$lines): UnorderedList
    {
        $builder = new ListBuilder();
        foreach ($lines as $line) {
            $parts = $this->handleLine($line);
            $builder->addItem(new RenderableArray(...$parts));
        }
        return $builder->makeUnorderedList();
    }

    private function handleHeader(string $line, int $h, string $size): Heading
    {
        $line = mb_trim(mb_substr($line, 1));
        return new Heading($this->handleText($line), $h, $size);
    }

    private function handleParagraph(string $line): Paragraph
    {
        $parts = $this->handleLine($line);
        return new Paragraph(...$parts);
    }

    private function handleLink(string $hint, string $url): Link
    {
        [$text, $href] = ($this->linkResolver)($url);
        $text = match ($hint) {
            '_' => $this->lowercase($text),
            '^' => $this->uppercase($text),
            '' => $text,
            default => $hint
        };
        return new Link($this->handleText($text), $href, true);
    }

    private function uppercase(string $text): string
    {
        if (!empty($text)) {
            $text[0] = mb_strtoupper($text[0]);
        }
        return $text;
    }

    private function lowercase(string $text): string
    {
        if (!empty($text)) {
            $text[0] = mb_strtolower($text[0]);
        }
        return $text;
    }

    private function handleText(string $raw): string
    {
        return str_replace(array_keys($this->parameters), array_values($this->parameters), $raw);
    }

    /**
     * @return array{string, string}
     */
    private function defaultLinkResolver(string $uri): array
    {
        return [$uri, $uri];
    }

    /**
     * @return array<Link|string>
     */
    private function handleLine(string $line): array
    {
        $parts = [];
        $matches = [];
        foreach (preg_split('~(\[[^]]*]\([^)]+\))~', $line, flags: PREG_SPLIT_DELIM_CAPTURE) ?: [] as $part) {
            $parts[] = match (preg_match('~\[([^]]*)]\(([^)]+)\)~', $part, $matches, flags: PREG_UNMATCHED_AS_NULL)) {
                1 => $this->handleLink(
                    $this->handleText($matches[1] ?? ''),
                    $this->handleText($matches[2] ?? '')
                ),
                default => $this->handleText($part)
            };
        }
        return $parts;
    }
}
