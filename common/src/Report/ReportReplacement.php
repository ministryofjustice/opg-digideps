<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Report;

use OPG\Digideps\Common\Validating\ValidatingArray;
use OPG\Digideps\Common\Validating\ValidationException;

/**
 * A pair of reports, where $replaceReportId is the report which could be replaced,
 * and $withReportId is the report which could replace it, for a client.
 *
 * This has to be calculated by looking at reports and court orders associated
 * with the client.
 */
class ReportReplacement implements \JsonSerializable
{
    public const string REPLACE_REPORT_ID = 'replaceReportId';
    public const string WITH_REPORT_ID = 'withReportId';

    public function __construct(
        public int $replaceReportId,
        public int $withReportId
    ) {
        if ($replaceReportId < 1 || $withReportId < 1 || $replaceReportId === $withReportId) {
            throw new \InvalidArgumentException('Report numbers must be positive integers and not equal');
        }
    }

    /**
     * @return array{replaceReportId: int, withReportId: int}
     */
    public function jsonSerialize(): array
    {
        return [
            self::REPLACE_REPORT_ID => $this->replaceReportId,
            self::WITH_REPORT_ID => $this->withReportId
        ];
    }

    /**
     * @throws ValidationException
     */
    public static function jsonDeserialize(string $json): ReportReplacement
    {
        $data = new ValidatingArray((array)json_decode($json, true));
        return new ReportReplacement(
            $data->getIntegerOrThrow(self::REPLACE_REPORT_ID),
            $data->getIntegerOrThrow(self::WITH_REPORT_ID)
        );
    }
}
