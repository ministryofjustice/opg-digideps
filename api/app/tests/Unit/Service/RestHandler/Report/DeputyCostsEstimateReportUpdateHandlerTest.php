<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Backend\Unit\Service\RestHandler\Report;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManager;
use OPG\Digideps\Backend\Entity\Client;
use OPG\Digideps\Backend\Entity\CourtOrder;
use OPG\Digideps\Backend\Entity\Report\ProfDeputyEstimateCost;
use OPG\Digideps\Backend\Entity\Report\Report;
use OPG\Digideps\Backend\Service\RestHandler\Report\DeputyCostsEstimateReportUpdateHandler;
use OPG\Digideps\Common\CourtOrder\CourtOrderKind;
use OPG\Digideps\Common\CourtOrder\CourtOrderReportType;
use OPG\Digideps\Common\CourtOrder\CourtOrderType;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
final class DeputyCostsEstimateReportUpdateHandlerTest extends TestCase
{
    private EntityManager&MockObject $em;
    private Report&MockObject $report;
    private DeputyCostsEstimateReportUpdateHandler $sut;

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

        $this->em = $this->getMockBuilder(EntityManager::class)
            ->disableOriginalConstructor()
            ->getMock();

        $this->sut = new DeputyCostsEstimateReportUpdateHandler($this->em);
    }

    #[DataProvider('costEstimateDataProvider')]
    public function testUpdatesSingularFields(string $field, array $data, string|float $expected): void
    {
        $this->ensureSectionStatusCacheWillBeUpdated();
        $this->invokeHandler($data);
        $this->assertReportFieldValueIsEqualTo($field, $expected);
    }

    public static function costEstimateDataProvider(): array
    {
        return [
            ['profDeputyCostsEstimateHowCharged', ['prof_deputy_costs_estimate_how_charged' => 'new-value'], 'new-value'],
            ['profDeputyCostsEstimateManagementCostAmount', ['prof_deputy_management_cost_amount' => 100.00], 100.00],
        ];
    }

    public function testResetsAssessedAnswersWhenFixedCostIsSet(): void
    {
        $data['prof_deputy_costs_estimate_how_charged'] = 'fixed';

        $this->report
            ->setProfDeputyCostsEstimateHasMoreInfo('yes')
            ->setProfDeputyCostsEstimateMoreInfoDetails('more info')
            ->setProfDeputyEstimateCosts(new ArrayCollection([new ProfDeputyEstimateCost($this->report, '')]))
            ->setProfDeputyCostsEstimateManagementCostAmount(100.00);

        $this->ensureSectionStatusCacheWillBeUpdated();
        $this->invokeHandler($data);
        $this->assertReportFieldValueIsEqualTo('profDeputyCostsEstimateHowCharged', 'fixed');
        $this->assertReportFieldValueIsEqualTo('profDeputyCostsEstimateHasMoreInfo', null);
        $this->assertReportFieldValueIsEqualTo('profDeputyCostsEstimateMoreInfoDetails', null);
        $this->assertReportFieldValueIsEqualTo('profDeputyCostsEstimateManagementCostAmount', null);
        $this->assertTrue($this->report->getProfDeputyEstimateCosts()->isEmpty());
    }

    public function testPreservesAssessedAnswersWhenAssessedCostIsSet(): void
    {
        $data['prof_deputy_costs_estimate_how_charged'] = 'assessed';

        $this->report
            ->setProfDeputyCostsEstimateHasMoreInfo('yes')
            ->setProfDeputyCostsEstimateMoreInfoDetails('more info')
            ->setProfDeputyEstimateCosts(new ArrayCollection([new ProfDeputyEstimateCost($this->report, '')]))
            ->setProfDeputyCostsEstimateManagementCostAmount(100.00);

        $this->ensureSectionStatusCacheWillBeUpdated();
        $this->invokeHandler($data);
        $this->assertReportFieldValueIsEqualTo('profDeputyCostsEstimateHowCharged', 'assessed');
        $this->assertReportFieldValueIsEqualTo('profDeputyCostsEstimateHasMoreInfo', 'yes');
        $this->assertReportFieldValueIsEqualTo('profDeputyCostsEstimateMoreInfoDetails', 'more info');
        $this->assertReportFieldValueIsEqualTo('profDeputyCostsEstimateManagementCostAmount', 100.00);
        $this->assertFalse($this->report->getProfDeputyEstimateCosts()->isEmpty());
    }

    #[DataProvider('getInvalidCostEstimateInputs')]
    public function testThrowsExceptionUpdatingCostEstimatesWithInsufficientData(array $data): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->invokeHandler($data);
    }

    public static function getInvalidCostEstimateInputs(): array
    {
        return [
            [['prof_deputy_estimate_costs' => [['amount' => '21', 'has_more_details' => false, 'more_details' => null]]]],
            [['prof_deputy_estimate_costs' => [['prof_deputy_estimate_cost_type_id' => 'foo', 'has_more_details' => false, 'more_details' => null]]]],
            [['prof_deputy_estimate_costs' => [['prof_deputy_estimate_cost_type_id' => 'foo', 'amount' => '21', 'has_more_details' => true]]]],
            [['prof_deputy_estimate_costs' => [['prof_deputy_estimate_cost_type_id' => 'foo', 'amount' => '21', 'more_details' => 'info']]]],
        ];
    }

    public function testUpdatesExistingOrCreatesNewProfDeputyEstimateCost(): void
    {
        $existing = new ProfDeputyEstimateCost(
            $this->report,
            'forms-documents',
            true
        )
            ->setAmount('22.99');

        $this->report->addProfDeputyEstimateCost($existing);

        $data['prof_deputy_estimate_costs'] = [
            ['prof_deputy_estimate_cost_type_id' => 'contact-client', 'amount' => '30.32', 'has_more_details' => false, 'more_details' => null],
            ['prof_deputy_estimate_cost_type_id' => 'forms-documents', 'amount' => '33.98', 'has_more_details' => true, 'more_details' => 'updated-details'],
        ];

        $this->ensureSectionStatusCacheWillBeUpdated();
        $this->ensureEachProfDeputyEstimateCostWillBePersisted(count($data['prof_deputy_estimate_costs']));
        $this->invokeHandler($data);

        $this->assertCount(2, $this->report->getProfDeputyEstimateCosts());
        $this->assertExistingProfDeputyEstimateCostIsUpdated();
        $this->assertNewProfDeputyEstimateCostIsCreated();
    }

    public function testUpdatesMoreInformation(): void
    {
        $data['prof_deputy_costs_estimate_has_more_info'] = 'yes';
        $data['prof_deputy_costs_estimate_more_info_details'] = 'more info';

        $this->ensureSectionStatusCacheWillBeUpdated();
        $this->invokeHandler($data);
        $this->assertReportFieldValueIsEqualTo('profDeputyCostsEstimateHasMoreInfo', 'yes');
        $this->assertReportFieldValueIsEqualTo('profDeputyCostsEstimateMoreInfoDetails', 'more info');
    }

    public function testRemovesMoreInfoDetailsWhenNoLongerHasMoreInfo(): void
    {
        $data['prof_deputy_costs_estimate_has_more_info'] = 'no';

        $this->report
            ->setProfDeputyCostsEstimateHasMoreInfo('yes')
            ->setProfDeputyCostsEstimateMoreInfoDetails('more info');

        $this->ensureSectionStatusCacheWillBeUpdated();
        $this->invokeHandler($data);
        $this->assertReportFieldValueIsEqualTo('profDeputyCostsEstimateHasMoreInfo', 'no');
        $this->assertReportFieldValueIsEqualTo('profDeputyCostsEstimateMoreInfoDetails', null);
    }

    public function testPreservesMoreInfoDetailsWhenHasMoreInfo(): void
    {
        $data['prof_deputy_costs_estimate_has_more_info'] = 'yes';
        $data['prof_deputy_costs_estimate_more_info_details'] = 'more info updated';

        $this->report
            ->setProfDeputyCostsEstimateHasMoreInfo('yes')
            ->setProfDeputyCostsEstimateMoreInfoDetails('more info');

        $this->ensureSectionStatusCacheWillBeUpdated();
        $this->invokeHandler($data);
        $this->assertReportFieldValueIsEqualTo('profDeputyCostsEstimateHasMoreInfo', 'yes');
        $this->assertReportFieldValueIsEqualTo('profDeputyCostsEstimateMoreInfoDetails', 'more info updated');
    }

    private function ensureSectionStatusCacheWillBeUpdated(): void
    {
        $this->report->expects(self::once())
            ->method('updateSectionsStatusCache')
            ->with([Report::SECTION_PROF_DEPUTY_COSTS_ESTIMATE]);
    }

    private function ensureEachProfDeputyEstimateCostWillBePersisted(int $count): void
    {
        $this->em->expects($this->exactly($count))->method('persist');
    }

    private function invokeHandler(array $data): void
    {
        $this->sut->handle($this->report, $data);
    }

    private function assertReportFieldValueIsEqualTo(string $field, string|float|null $expected): void
    {
        $getter = sprintf('get%s', ucfirst($field));
        $this->assertEquals($expected, $this->report->$getter());
    }

    private function assertExistingProfDeputyEstimateCostIsUpdated(): void
    {
        $profDeputyEstimateCost = $this->report->getProfDeputyEstimateCostByTypeId('forms-documents');
        $this->assertNotNull($profDeputyEstimateCost);
        $this->assertSame($this->report, $profDeputyEstimateCost->getReport());
        $this->assertEquals('33.98', $profDeputyEstimateCost->getAmount());
        $this->assertEquals(true, $profDeputyEstimateCost->getHasMoreDetails());
        $this->assertEquals('updated-details', $profDeputyEstimateCost->getMoreDetails());
    }

    private function assertNewProfDeputyEstimateCostIsCreated(): void
    {
        $profDeputyEstimateCost = $this->report->getProfDeputyEstimateCostByTypeId('contact-client');
        $this->assertNotNull($profDeputyEstimateCost);
        $this->assertSame($this->report, $profDeputyEstimateCost->getReport());
        $this->assertEquals('30.32', $profDeputyEstimateCost->getAmount());
        $this->assertEquals(false, $profDeputyEstimateCost->getHasMoreDetails());
        $this->assertEquals(null, $profDeputyEstimateCost->getMoreDetails());
    }
}
