<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Backend\Unit\Entity;

use JMS\Serializer\SerializationContext;
use JMS\Serializer\SerializerBuilder;
use OPG\Digideps\Backend\Entity\Client;
use OPG\Digideps\Backend\Entity\CourtOrder;
use OPG\Digideps\Backend\Entity\Report\Report;
use OPG\Digideps\Common\CourtOrder\CourtOrderKind;
use OPG\Digideps\Common\CourtOrder\CourtOrderReportType;
use OPG\Digideps\Common\CourtOrder\CourtOrderType;
use OPG\Digideps\Common\Report\ReportReplacement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    private Client $object;

    protected function setUp(): void
    {
        $this->object = new Client(random_int(1000000, 9999999) . 't');
    }

    public function testGetFullName(): void
    {
        $this->object->setFirstname('first name');
        $this->object->setLastname('last');

        $this->assertEquals('first name&nbsp;last', $this->object->getFullName('&nbsp;'));
    }

    public function testSetterGetters(): void
    {
        $this->assertEquals('123456', $this->object->setAddress('123456')->getAddress());
        $this->assertEquals('123456@mail.com', $this->object->setEmail('123456@mail.com')->getEmail());
        $this->assertEquals('123456', $this->object->setPhone('123456')->getPhone());
        $this->assertEquals('n4', $this->object->setPostcode('n4')->getPostcode());
    }

    /**
     * Data provider, expected reporting start date from a given court date.
     */
    public static function courtDateExpectedStartDateProvider(): array
    {
        return [
            [new \DateTime('2000-01-01'), 2019, new \DateTime('2018-01-01')],
            [new \DateTime('2000-12-31'), 2019, new \DateTime('2018-12-31')],
            [new \DateTime('2003-09-30'), 2019, new \DateTime('2018-09-30')],
            [new \DateTime('2015-03-31'), 2019, new \DateTime('2018-03-31')],
            [new \DateTime('2016-02-29'), 2019, new \DateTime('2018-03-01')],
            [new \DateTime('2012-02-29'), 2017, new \DateTime('2016-02-29')],
            [new \DateTime('2017-03-01'), 2019, new \DateTime('2018-03-01')],
            [new \DateTime('2018-08-15'), 2019, new \DateTime('2018-08-15')],
            [new \DateTime('2018-08-16'), 2019, new \DateTime('2018-08-16')],
            [new \DateTime('2019-08-16'), 2019, new \DateTime('2019-08-16')],
            [new \DateTime('2016-02-29'), 2020, new \DateTime('2019-03-01')],
            [new \DateTime('2020-02-29'), 2020, new \DateTime('2020-02-29')],
            [new \DateTime('2020-02-29'), 2021, new \DateTime('2020-02-29')],
            [new \DateTime('2020-02-29'), 2022, new \DateTime('2021-03-01')],
        ];
    }

    /**
     * Data provider, expected reporting end date from a given court date.
     */
    public static function courtDateExpectedEndDateProvider(): array
    {
        return [
            [new \DateTime('2000-01-01'), 2019, new \DateTime('2018-12-31')],
            [new \DateTime('2000-12-31'), 2019, new \DateTime('2019-12-30')],
            [new \DateTime('2003-09-30'), 2019, new \DateTime('2019-09-29')],
            [new \DateTime('2015-03-31'), 2019, new \DateTime('2019-03-30')],
            [new \DateTime('2016-02-29'), 2019, new \DateTime('2019-02-28')],
            [new \DateTime('2017-03-01'), 2019, new \DateTime('2019-02-28')],
            [new \DateTime('1999-03-01'), 2016, new \DateTime('2016-02-29')],
            [new \DateTime('2018-08-15'), 2019, new \DateTime('2019-08-14')],
            [new \DateTime('2018-08-16'), 2019, new \DateTime('2019-08-15')],
            [new \DateTime('2017-08-17'), 2019, new \DateTime('2019-08-16')],
        ];
    }

    #[DataProvider('courtDateExpectedStartDateProvider')]
    public function testGetExpectedStartDate(\DateTime $courtDate, int $year, \DateTime $expected): void
    {
        $this->object->setCourtDate($courtDate);
        $this->assertEquals(
            $expected->format('d/m/Y'),
            $this->object->getExpectedReportStartDate($year)->format('d/m/Y')
        );
    }

    public function testGetExpectedStartDateNullCourtDate(): void
    {
        $this->object->setCourtDate(null);
        $this->assertEquals(null, $this->object->getExpectedReportStartDate(2020));
    }

    #[DataProvider('courtDateExpectedEndDateProvider')]
    public function testGetExpectedEndDate(\DateTime $courtDate, int $year, \DateTime $expected): void
    {
        $this->object->setCourtDate($courtDate);
        $this->assertEquals(
            $expected->format('d/m/Y'),
            $this->object->getExpectedReportEndDate($year)->format('d/m/Y')
        );
    }

    public function testGetExpectedEndDateNullCourtDate(): void
    {
        $this->object->setCourtDate(null);
        $this->assertEquals(null, $this->object->getExpectedReportEndDate(2020));
    }

    public function testSetCaseNumberEnforcesLowercase(): void
    {
        $sut = new Client('ABC123dF');
        self::assertEquals('abc123df', $sut->getCaseNumber());
        $sut->setCaseNumber('XYZ123dF');
        self::assertEquals('xyz123df', $sut->getCaseNumber());
    }

    public function testFindPossibleReplacementsDuals(): void
    {
        $client = new Client('20493845');

        // two closed hw court orders for client (doesn't matter if oldest has a report or not)
        $hw1 = $this->createOrder(id: 10, uid: '12345678', madeDate: '2025-02-02', client: $client, type: CourtOrderType::HW, courtOrderReportType: CourtOrderReportType::OPG104, status: 'CLOSED');

        $hw2 = $this->createOrder(id: 11, uid: '22345678', madeDate: '2026-02-02', client: $client, type: CourtOrderType::HW, courtOrderReportType: CourtOrderReportType::OPG104, status: 'CLOSED');
        $hw2Report = $this->createReport(id: 110, courtOrder: $hw2, type: '104');

        // active hw court order compatible with latest closed hw court order
        $activeHw = $this->createOrder(id: 12, uid: '32345678', madeDate: '2026-11-12', client: $client, type: CourtOrderType::HW, courtOrderReportType: CourtOrderReportType::OPG104);
        $activeHwReport = $this->createReport(id: 120, courtOrder: $activeHw, type: '104');

        // two closed pfa court orders for client (doesn't matter if oldest has a report or not)
        $pfa1 = $this->createOrder(id: 20, uid: '42345678', madeDate: '2025-02-02', client: $client, status: 'CLOSED');

        $pfa2 = $this->createOrder(id: 21, uid: '52345678', madeDate: '2026-02-02', client: $client, status: 'CLOSED');
        $pfa2Report = $this->createReport(id: 210, courtOrder: $pfa2);

        // active pfa court order compatible with latest closed pfa court order
        $activePfa = $this->createOrder(id: 22, uid: '62345678', madeDate: '2026-11-11', client: $client);
        $activePfaReport = $this->createReport(id: 220, courtOrder: $activePfa);

        $client->addCourtOrder($hw1);
        $client->addCourtOrder($hw2);
        $client->addCourtOrder($activeHw);
        $client->addCourtOrder($pfa1);
        $client->addCourtOrder($pfa2);
        $client->addCourtOrder($activePfa);

        $expected = [
            new ReportReplacement($activeHwReport->getId(), $hw2Report->getId()),
            new ReportReplacement($activePfaReport->getId(), $pfa2Report->getId())
        ];

        self::assertEquals($expected, $client->findPossibleReportReplacements());
    }

    public function testFindPossibleReplacementsHybridsDoesNotDuplicateReports(): void
    {
        $client = new Client('3134412');

        // a hybrid report is linked to both its pfa and hw court orders
        $closedPfa = $this->createOrder(id: 10, uid: '12345678', madeDate: '2025-02-02', client: $client, kind: CourtOrderKind::Hybrid, status: 'CLOSED');
        $closedHw = $this->createOrder(id: 11, uid: '22345678', madeDate: '2025-02-02', client: $client, type: CourtOrderType::HW, courtOrderReportType: CourtOrderReportType::OPG104, kind: CourtOrderKind::Hybrid, status: 'CLOSED');
        $closedPfa->setSibling($closedHw);
        $closedHw->setSibling($closedPfa);
        $closedReport = $this->createReport(id: 100, courtOrder: $closedPfa, type: '102-4');

        $activePfa = $this->createOrder(id: 20, uid: '32345678', madeDate: '2026-02-02', client: $client, kind: CourtOrderKind::Hybrid);
        $activeHw = $this->createOrder(id: 21, uid: '42345678', madeDate: '2026-02-02', client: $client, type: CourtOrderType::HW, courtOrderReportType: CourtOrderReportType::OPG104, kind: CourtOrderKind::Hybrid);
        $activePfa->setSibling($activeHw);
        $activeHw->setSibling($activePfa);
        $activeReport = $this->createReport(id: 200, courtOrder: $activePfa, type: '102-4');

        $client->addCourtOrder($closedPfa);
        $client->addCourtOrder($closedHw);
        $client->addCourtOrder($activePfa);
        $client->addCourtOrder($activeHw);

        self::assertEquals(
            [new ReportReplacement($activeReport->getId(), $closedReport->getId())],
            $client->findPossibleReportReplacements()
        );
    }

    public function testSerializesPossibleReplacementsWithReportIdKeys(): void
    {
        $client = new Client('12049384');
        $closed = $this->createOrder(id: 10, uid: '12345678', madeDate: '2025-02-02', client: $client, status: 'CLOSED');
        $active = $this->createOrder(id: 20, uid: '22345678', madeDate: '2026-02-02', client: $client);
        $this->createReport(id: 100, courtOrder: $closed);
        $this->createReport(id: 200, courtOrder: $active);
        $client->addCourtOrder($closed);
        $client->addCourtOrder($active);

        $serializer = SerializerBuilder::create()->build();
        $context = SerializationContext::create()->setGroups(['client-report-replacements']);
        $data = json_decode($serializer->serialize($client, 'json', $context), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame([
            'possible_report_replacements' => [
                ['replaceReportId' => 200, 'withReportId' => 100],
            ],
        ], $data);
    }

    private function createOrder(
        int $id,
        string $uid,
        string $madeDate,
        Client $client,
        CourtOrderType $type = CourtOrderType::PFA,
        CourtOrderReportType $courtOrderReportType = CourtOrderReportType::OPG102,
        CourtOrderKind $kind = CourtOrderKind::Single,
        string $status = 'ACTIVE'
    ): CourtOrder {
        $courtOrder = new CourtOrder(
            $uid,
            $type,
            $courtOrderReportType,
            $kind,
            new \DateTime($madeDate),
            $client,
            $status
        );
        $courtOrder->setId($id);
        return $courtOrder;
    }

    /**
     * @param string $type e.g. '102', '103', '102-4'
     */
    private function createReport(
        int $id,
        CourtOrder $courtOrder,
        \DateTime $startDate = new \DateTime(),
        \DateTime $endDate = new \DateTime(),
        string $type = '102'
    ): Report {
        $report = new Report($courtOrder, $type, $startDate, $endDate);
        $report->setId($id);
        $report->setSubmitted(false);
        $report->setUnSubmitDate(null);
        return $report;
    }
}
