<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Frontend\Unit\Twig\Components;

use JMS\Serializer\DeserializationContext;
use JMS\Serializer\SerializerBuilder;
use OPG\Digideps\Common\Report\ReportReplacement;
use OPG\Digideps\Frontend\Components\GOV\Link;
use OPG\Digideps\Frontend\Components\GOV\Table\Cell;
use OPG\Digideps\Frontend\Components\OPG\Admin\ClientDetails;
use OPG\Digideps\Frontend\Components\OPG\Renderable\ActionsList;
use OPG\Digideps\Frontend\Entity\Client;
use OPG\Digideps\Frontend\Entity\Report\Report;
use OPG\Digideps\Frontend\Form\Admin\ReportRestoreType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ClientDetailsTest extends TestCase
{
    /**
     * @return iterable<string, array{array<array{replaceReportId: int, withReportId: int}>, ?int}>
     */
    public static function possibleReplacements(): iterable
    {
        yield 'one match' => [[[ReportReplacement::REPLACE_REPORT_ID => 101, ReportReplacement::WITH_REPORT_ID => 202]], 101];
        yield 'one match among other reports' => [[
            [ReportReplacement::REPLACE_REPORT_ID => 303, ReportReplacement::WITH_REPORT_ID => 404],
            [ReportReplacement::REPLACE_REPORT_ID => 101, ReportReplacement::WITH_REPORT_ID => 202],
        ], 101];
        yield 'no replacements' => [[], null];
        yield 'no match' => [[[ReportReplacement::REPLACE_REPORT_ID => 101, ReportReplacement::WITH_REPORT_ID => 404]], null];
        yield 'ambiguous match' => [[
            [ReportReplacement::REPLACE_REPORT_ID => 101, ReportReplacement::WITH_REPORT_ID => 202],
            [ReportReplacement::REPLACE_REPORT_ID => 303, ReportReplacement::WITH_REPORT_ID => 202],
        ], null];
    }

    /**
     * @param array<array{replaceReportId: int, withReportId: int}> $replacements
     */
    #[DataProvider('possibleReplacements')]
    public function testRestoreLinkUsesDeserializedReportIds(array $replacements, ?int $targetId): void
    {
        $client = SerializerBuilder::create()->build()->deserialize(
            json_encode(['id' => 77, 'possible_report_replacements' => $replacements], JSON_THROW_ON_ERROR),
            Client::class,
            'json',
            DeserializationContext::create()->setGroups(['client', 'client-id'])
        );

        self::assertInstanceOf(Client::class, $client);

        $report = self::createStub(Report::class);
        $report->method('getId')->willReturn(202);
        $report->method('getSubmitted')->willReturn(false);
        $report->method('getUnSubmitDate')->willReturn(null);
        $report->method('hasActiveCourtOrder')->willReturn(false);
        $report->method('getPeriod')->willReturn('2022 to 2023');
        $report->method('getType')->willReturn('102');
        $report->method('getDueDate')->willReturn(null);
        $report->method('isCheckable')->willReturn(false);
        $report->method('isDownloadable')->willReturn(false);

        $client->setReports([$report]);

        $translator = self::createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $key): string => $key);

        $security = self::createStub(Security::class);
        $security->method('getUser')->willReturn(null);

        $urlGenerator = self::createMock(UrlGeneratorInterface::class);
        if ($targetId === null) {
            $urlGenerator->expects(self::never())->method('generate');
        } else {
            $urlGenerator->expects(self::once())->method('generate')
                ->with('admin_report_restore', [
                    'id' => $targetId,
                    ReportRestoreType::RESTORE_FROM_REPORT_ID => 202,
                    ReportRestoreType::CLIENT_ID => 77,
                ])
                ->willReturn('/restore');
        }

        $component = new ClientDetails($translator, $urlGenerator, $security);
        $component->mount($client);

        self::assertNotNull($component->closedReportsTable);

        $actionCell = $component->closedReportsTable->rows[0]->cells[3];
        self::assertInstanceOf(Cell::class, $actionCell);

        $actions = $actionCell->content;
        self::assertInstanceOf(ActionsList::class, $actions);

        $links = $actions->props['links'];
        self::assertIsArray($links);

        if ($targetId === null) {
            self::assertSame([], $links);
        } else {
            self::assertCount(1, $links);
            self::assertInstanceOf(Link::class, $links[0]);
            self::assertSame('/restore', $links[0]->props['href']);
        }
    }
}
