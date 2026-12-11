<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Backend\Unit\v2\Transformer;

use OPG\Digideps\Backend\v2\DTO\ClientDto;
use OPG\Digideps\Backend\v2\Transformer\ClientTransformer;
use OPG\Digideps\Backend\v2\Transformer\DeputyTransformer;
use OPG\Digideps\Backend\v2\Transformer\ReportTransformer;
use OPG\Digideps\Common\Report\ReportReplacement;
use PHPUnit\Framework\TestCase;

final class ClientTransformerTest extends TestCase
{
    public function testTransformsPossibleReplacementsWithReportIdKeys(): void
    {
        $dto = new ClientDto()->setPossibleReportReplacements([
            new ReportReplacement(11, 22),
            new ReportReplacement(33, 44),
        ]);

        $transformer = new ClientTransformer(new ReportTransformer(), new DeputyTransformer());

        $transformed = $transformer->transform($dto);

        self::assertSame([
            [ReportReplacement::REPLACE_REPORT_ID => 11, ReportReplacement::WITH_REPORT_ID => 22],
            [ReportReplacement::REPLACE_REPORT_ID => 33, ReportReplacement::WITH_REPORT_ID => 44],
        ], $transformed['possible_report_replacements']);
    }
}
