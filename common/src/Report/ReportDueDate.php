<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Report;

use Carbon\Carbon;
use Cmixin\BusinessDay;

final class ReportDueDate
{
    private static bool $businessDaysLoaded = false;

    public static function fromReportEnd(\DateTimeInterface $endDate, bool $isLayReport): \DateTime
    {
        return self::addWorkingDays($endDate, $isLayReport ? 15 : 40);
    }

    public static function addWorkingDays(\DateTimeInterface $date, int $days): \DateTime
    {
        if (!self::$businessDaysLoaded) {
            BusinessDay::enable(Carbon::class, 'gb-engwales');
            self::$businessDaysLoaded = true;
        }

        return Carbon::instance($date)->addBusinessDays($days);
    }
}
