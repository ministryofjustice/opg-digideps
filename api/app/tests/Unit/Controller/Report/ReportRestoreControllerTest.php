<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Backend\Unit\Controller\Report;

use Doctrine\ORM\EntityManagerInterface;
use OPG\Digideps\Backend\Controller\Report\ReportController;
use OPG\Digideps\Backend\Repository\ReportRepository;
use OPG\Digideps\Backend\Service\Auth\AuthService;
use OPG\Digideps\Backend\Service\Formatter\RestFormatter;
use OPG\Digideps\Backend\Service\ReportService;
use OPG\Digideps\Common\Report\ReportReplacement;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class ReportRestoreControllerTest extends TestCase
{
    public function testRestoreDeserializesReportIdKeys(): void
    {
        $repository = self::createMock(ReportRepository::class);
        $repository->expects(self::once())
            ->method('restoreReport')
            ->with(self::callback(static fn (ReportReplacement $replacement): bool =>
                $replacement->replaceReportId === 11 && $replacement->withReportId === 22))
            ->willReturn(true);

        $response = $this->controller($repository)->restore(
            new Request(content: '{"replaceReportId":11,"withReportId":22}')
        );

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame(
            ['success' => true, 'error' => null],
            json_decode((string)$response->getContent(), true, flags: JSON_THROW_ON_ERROR)
        );
    }

    public function testRestoreRejectsOldFieldNames(): void
    {
        $repository = self::createMock(ReportRepository::class);
        $repository->expects(self::never())->method('restoreReport');

        $response = $this->controller($repository)->restore(
            new Request(content: '{"replaceReport":11,"withReport":22}')
        );

        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        self::assertSame(
            ['success' => false, 'error' => 'Expected two report IDs.'],
            json_decode((string)$response->getContent(), true, flags: JSON_THROW_ON_ERROR)
        );
    }

    private function controller(ReportRepository $repository): ReportController
    {
        return new ReportController(
            [],
            $repository,
            self::createStub(ReportService::class),
            self::createStub(EntityManagerInterface::class),
            self::createStub(AuthService::class),
            self::createStub(RestFormatter::class),
        );
    }
}
