<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Entity\Report;

use Carbon\Carbon;
use Cmixin\BusinessDay;

final class ReportDueDate
{
    private static bool $businessDaysLoaded = false;

    public static function fromReportEnd(\DateTimeInterface $endDate, bool $isLayReport): \DateTime
    {
        if (!self::$businessDaysLoaded) {
            BusinessDay::enable(Carbon::class, 'gb-engwales');
            self::$businessDaysLoaded = true;
        }

        $endDateCarbon = Carbon::parse($endDate);
        return $endDateCarbon->addBusinessDays($isLayReport ? 15 : 40);
    }
}
