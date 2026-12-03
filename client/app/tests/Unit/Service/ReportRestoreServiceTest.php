<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Frontend\Unit\Service;

use GuzzleHttp\Psr7\Utils;
use OPG\Digideps\Common\Report\ReportReplacement;
use OPG\Digideps\Frontend\Admin\ReportService;
use OPG\Digideps\Frontend\Service\Client\RestClient;
use PHPUnit\Framework\TestCase;

final class ReportRestoreServiceTest extends TestCase
{
    public function testRestoreRequestUsesReportIdKeys(): void
    {
        $restClient = self::createMock(RestClient::class);
        $restClient->expects(self::once())->method('apiCall')
            ->with('post', 'report/restore', '{"replaceReportId":11,"withReportId":22}', 'raw')
            ->willReturn(Utils::streamFor('{"success":true,"error":null}'));

        $response = new ReportService($restClient)->restoreReport(new ReportReplacement(11, 22));

        self::assertTrue($response->success);
        self::assertNull($response->error);
    }
}
