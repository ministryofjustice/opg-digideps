<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Frontend\Unit\Service;

use OPG\Digideps\Frontend\Entity\Report\Report;
use OPG\Digideps\Frontend\Service\ReportSectionsMetaService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\RouterInterface;

class ReportSectionMetaServiceTest extends TestCase
{
    protected ReportSectionsMetaService $sut;
    private Report&MockObject $report;

    public function setUp(): void
    {
        $router = self::createMock(RouterInterface::class);
        $router->method('generate')->willReturnCallback(function (string $a, array $b) {
            return $a . http_build_query($b);
        });
        $this->report = self::createMock(Report::class);

        $this->report->method('getId')->willReturn(1);

        $this->sut = new ReportSectionsMetaService($router);
    }

    public function testGetSectionParams(): void
    {
        $this->report->method('getAvailableSections')->willReturn([
            'bankAccounts',
            'deputyExpenses',
            'documents'
        ]);

        $actual = $this->sut->getSectionParams($this->report, 'bankAccounts', 1);
        self::assertEquals('deputyExpenses', $actual['section']);

        $actual = $this->sut->getSectionParams($this->report, 'documents', +1);
        self::assertEquals([], $actual);
    }

    public function testGetSectionParamsReturnsEmptyForNonexistentSection(): void
    {
        $this->report->method('getAvailableSections')->willReturn([
            'expenses',
        ]);

        $actual = $this->sut->getSectionParams($this->report, 'expenses');
        self::assertEquals([], $actual);
    }
}
