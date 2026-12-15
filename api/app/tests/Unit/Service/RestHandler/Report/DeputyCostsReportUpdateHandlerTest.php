<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Backend\Unit\Service\RestHandler\Report;

use Doctrine\ORM\EntityManager;
use OPG\Digideps\Backend\Entity\Client;
use OPG\Digideps\Backend\Entity\CourtOrder;
use OPG\Digideps\Backend\Entity\Report\Report;
use OPG\Digideps\Backend\Service\RestHandler\Report\DeputyCostsReportUpdateHandler;
use OPG\Digideps\Common\CourtOrder\CourtOrderKind;
use OPG\Digideps\Common\CourtOrder\CourtOrderReportType;
use OPG\Digideps\Common\CourtOrder\CourtOrderType;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
final class DeputyCostsReportUpdateHandlerTest extends TestCase
{
    private EntityManager&Stub $em;
    private Report&MockObject $report;
    private DeputyCostsReportUpdateHandler $sut;

    public function setUp(): void
    {
        $date = new \DateTime('now', new \DateTimeZone('Europe/London'));
        $this->report = $this->getMockBuilder(Report::class)
            ->setConstructorArgs([new CourtOrder(
                '',
                CourtOrderType::PFA,
                CourtOrderReportType::OPG102,
                CourtOrderKind::Single,
                new \DateTime(),
                new Client('12345678')
            ), Report::LAY_PFA_HIGH_ASSETS_TYPE, $date, $date])
            ->onlyMethods(['updateSectionsStatusCache'])
            ->getMock();

        $this->em = $this->createStub(EntityManager::class);

        $this->sut = new DeputyCostsReportUpdateHandler($this->em);
    }

    #[DataProvider('costDataProvider')]
    public function testUpdatesSingularFields(string $field, array $data, string $expected): void
    {
        $this->ensureSectionStatusCacheWillBeUpdated();
        $this->invokeHandler($data);
        $this->assertReportFieldValueIsEqualTo($field, $expected);
    }

    public static function costDataProvider(): array
    {
        return [
            ['profDeputyCostsHowCharged', ['prof_deputy_costs_how_charged' => 'new-value'], 'new-value'],
        ];
    }

    public function testResetsInterimCostsWhenFixedCostIsSet(): void
    {
        $data['prof_deputy_costs_how_charged'] = 'fixed';

        $this->ensureSectionStatusCacheWillBeUpdated();
        $this->invokeHandler($data);
        $this->assertReportFieldValueIsEqualTo('profDeputyCostsHowCharged', 'fixed');
        $this->assertTrue($this->report->getProfDeputyInterimCosts()->isEmpty());
    }

    public function testSetFixedCostIsNullWhenHasInterimIsSet(): void
    {
        $data['prof_deputy_costs_how_charged'] = 'both';

        $this->report
            ->setProfDeputyCostsHasInterim('yes');

        $this->ensureSectionStatusCacheWillBeUpdated();
        $this->invokeHandler($data);
        $this->assertNull($this->report->getProfDeputyFixedCost());
    }

    public function testInterimCostsAreRemovedWhenNoInterimAnswered(): void
    {
        $data['prof_deputy_costs_has_interim'] = 'no';

        $this->invokeHandler($data);

        $this->assertTrue($this->report->getProfDeputyInterimCosts()->isEmpty());
    }

    public function testInterimCostsAdded(): void
    {
        $data['prof_deputy_costs_has_interim'] = 'yes';
        $data['prof_deputy_interim_costs'] = $this->generateValidInterimCosts();

        $this->invokeHandler($data);

        $this->assertNull($this->report->getProfDeputyFixedCost());
        $this->assertReportFieldValueIsEqualTo('profDeputyCostsHasInterim', 'yes');
        $this->assertCount(3, $this->report->getProfDeputyInterimCosts());
    }

    public function testUpdateFixedCostAmount(): void
    {
        $data['prof_deputy_fixed_cost'] = '234.56';

        $this->invokeHandler($data);

        $this->assertReportFieldValueIsEqualTo('profDeputyFixedCost', '234.56');
    }

    public function testUpdateCostAmountToScco(): void
    {
        $data['prof_deputy_costs_reason_beyond_estimate'] = '234.56';

        $this->invokeHandler($data);

        $this->assertReportFieldValueIsEqualTo('profDeputyCostsReasonBeyondEstimate', '234.56');
    }

    private function generateValidInterimCosts(): array
    {
        return [
            ['amount' => '21', 'date' => '2012-01-05'],
            ['amount' => '22', 'date' => '2012-03-11'],
            ['amount' => '23', 'date' => '2012-09-25'],
        ];
    }

    public function testUpdatesExistingOrCreatesNewProfDeputyInterimCost(): void
    {
        $data['prof_deputy_interim_costs'] = [
            ['amount' => '30.32', 'date' => '01/01/2012'],
            ['amount' => '33.98', 'date' => '02/02/2013'],
        ];

        $this->ensureSectionStatusCacheWillBeUpdated();

        $this->invokeHandler($data);

        $this->assertCount(2, $this->report->getProfDeputyInterimCosts());
        $this->assertNewProfDeputyInterimCostIsCreated();
    }

    private function ensureSectionStatusCacheWillBeUpdated(): void
    {
        $this
            ->report
            ->expects($this->once())
            ->method('updateSectionsStatusCache')
            ->with([Report::SECTION_PROF_DEPUTY_COSTS]);
    }

    private function invokeHandler(array $data): void
    {
        $this->sut->handle($this->report, $data);
    }

    private function assertReportFieldValueIsEqualTo(string $field, string $expected): void
    {
        $getter = sprintf('get%s', ucfirst($field));
        $this->assertEquals($expected, $this->report->$getter());
    }

    private function assertNewProfDeputyInterimCostIsCreated(): void
    {
        $profDeputyCost = $this->report->getProfDeputyInterimCosts()->first() ?: null;
        $this->assertSame($this->report, $profDeputyCost?->getReport());
        $this->assertEquals('30.32', $profDeputyCost->getAmount());
    }
}
