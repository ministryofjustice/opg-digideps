<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Common\Unit\Report;

use OPG\Digideps\Common\Report\ReportDueDate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReportDueDateTest extends TestCase
{
    #[DataProvider('workingDayExtensions')]
    public function testWorkingDayExtensionsSkipWeekendsAndBankHolidays(int $days, string $expected): void
    {
        $start = new \DateTime('2026-04-02', new \DateTimeZone('Europe/London'));

        self::assertSame($expected, ReportDueDate::addWorkingDays($start, $days)->format('Y-m-d'));
        self::assertSame('2026-04-02', $start->format('Y-m-d'));
    }

    #[DataProvider('reportEndDueDates')]
    public function testFromReportEndUsesDeputyTypeWorkingDays(bool $isLayReport, string $expected): void
    {
        $endDate = new \DateTime('2026-04-02', new \DateTimeZone('Europe/London'));

        self::assertSame($expected, ReportDueDate::fromReportEnd($endDate, $isLayReport)->format('Y-m-d'));
    }

    public static function reportEndDueDates(): iterable
    {
        yield 'lay: 15 working days' => [true, '2026-04-27'];
        yield 'pa/pro: 40 working days' => [false, '2026-06-03'];
    }

    public static function workingDayExtensions(): iterable
    {
        yield [15, '2026-04-27'];
        yield [20, '2026-05-05'];
        yield [25, '2026-05-12'];
    }
}
