<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Common\Unit\Report;

use OPG\Digideps\Common\Report\ReportReplacement;
use OPG\Digideps\Common\Validating\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReportReplacementTest extends TestCase
{
    public function testJsonRoundTripUsesReportIdKeys(): void
    {
        $replacement = new ReportReplacement(11, 22);
        $json = json_encode($replacement, JSON_THROW_ON_ERROR);

        self::assertSame('{"replaceReportId":11,"withReportId":22}', $json);

        $decoded = ReportReplacement::jsonDeserialize($json);
        self::assertSame(11, $decoded->replaceReportId);
        self::assertSame(22, $decoded->withReportId);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidReplacementPayloads(): iterable
    {
        yield 'old field names' => ['{"replaceReport":11,"withReport":22}'];
        yield 'missing replaceReportId' => ['{"withReportId":22}'];
        yield 'missing withReportId' => ['{"replaceReportId":11}'];
        yield 'string report ID' => ['{"replaceReportId":"11","withReportId":22}'];
    }

    #[DataProvider('invalidReplacementPayloads')]
    public function testJsonDeserializeRequiresIntegerReportIdKeys(string $json): void
    {
        $this->expectException(ValidationException::class);

        ReportReplacement::jsonDeserialize($json);
    }
}
