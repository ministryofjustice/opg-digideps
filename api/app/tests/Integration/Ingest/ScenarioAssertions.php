<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Backend\Integration\Ingest;

use Doctrine\ORM\EntityManagerInterface;
use OPG\Digideps\Backend\Entity\Client;
use OPG\Digideps\Backend\Entity\CourtOrder;
use OPG\Digideps\Backend\Entity\Deputy;
use OPG\Digideps\Backend\Fixture\Ingest\IngestCaseNumber;
use OPG\Digideps\Backend\Fixture\Ingest\IngestCourtOrderDescriptor;
use OPG\Digideps\Backend\Fixture\Ingest\IngestDeputyDescriptor;
use OPG\Digideps\Backend\Fixture\Ingest\IngestDeputyUid;
use OPG\Digideps\Backend\Fixture\Ingest\IngestOrderUid;
use OPG\Digideps\Backend\Fixture\Ingest\IngestScenario;
use OPG\Digideps\Common\CourtOrder\CourtOrderKind;
use OPG\Digideps\Common\CourtOrder\CourtOrderType;
use OPG\Digideps\Common\Deputy\DeputyType;
use PHPUnit\Framework\TestCase;

final class ScenarioAssertions
{
    private ?Client $client = null;
    /**
     * @var array<string, ?Deputy>
     */
    private array $deputies = [];

    public function __construct(
        private readonly int $day,
        private readonly IngestScenario $scenario,
        private readonly EntityManagerInterface $entityManager,
        private readonly TestCase $testCase
    ) {
    }

    private function message(string $message): string
    {
        return "{$this->scenario->caseNumber} - {$this->day} - {$message}";
    }

    private function getClient(IngestCaseNumber $caseNumber): ?Client
    {
        return $this->entityManager->getRepository(Client::class)->findOneBy(['caseNumber' => $caseNumber->value]);
    }

    private function getDeputy(IngestDeputyUid $deputyUid): ?Deputy
    {
        return $this->entityManager->getRepository(Deputy::class)->findOneBy(['deputyUid' => $deputyUid->value]);
    }

    private function getCourtOrder(IngestOrderUid $orderUid): ?CourtOrder
    {
        return $this->entityManager->getRepository(CourtOrder::class)->findOneBy(['courtOrderUid' => $orderUid->value]);
    }

    public function assert(): bool
    {
        $this->assertClient();
        foreach ($this->scenario->descriptors as $courtOrderDescriptor) {
            $this->assertCourtOrder($courtOrderDescriptor);
        }
        return true;
    }

    private function assertClient(): void
    {
        $client = $this->getClient($this->scenario->caseNumber);

        if ($this->scenario->clientActive->isPresentOn($this->day)) {
            $this->testCase->assertNotNull($client, $this->message("Client '{$this->scenario->caseNumber}' does not exists"));
            if ($this->client !== null) {
                $this->testCase->assertSame(
                    $this->scenario->detailsChanges->hasChangeOn($this->day),
                    $this->client->getFirstname() !== $client->getFirstname(),
                    $this->message("Client '{$this->scenario->caseNumber}' details did not change")
                );
            }
        } else {
            $this->testCase->assertNull($client, $this->message("Client '{$this->scenario->caseNumber}' should not exists"));
        }

        $this->client = $client;
    }

    private function assertCourtOrder(IngestCourtOrderDescriptor $courtOrderDescriptor): void
    {
        foreach ($courtOrderDescriptor->deputySet->deputies as $deputyDescriptor) {
            $this->assertDeputy($deputyDescriptor);
        }

        $courtOrder = $this->getCourtOrder($courtOrderDescriptor->orderUid);
        if ($courtOrderDescriptor->orderActive->isPresentOn($this->day)) {
            $this->testCase->assertNotNull($courtOrder, $this->message("CourtOrder '{$courtOrderDescriptor->orderUid}' does not exists"));
            $this->testCase->assertSame(
                $courtOrderDescriptor->orderActive->isActiveOn($this->day),
                $courtOrder->getStatus() === 'ACTIVE',
                $this->message("CourtOrder '{$courtOrderDescriptor->orderUid}' has unexpected status {$courtOrder->getStatus()}")
            );
            $this->assertReports($courtOrder, $courtOrderDescriptor);
        } else {
            $this->testCase->assertNull($courtOrder, $this->message("Deputy '{$courtOrderDescriptor->orderUid}' should not exists"));
        }
    }

    private function assertDeputy(IngestDeputyDescriptor $deputyDescriptor): void
    {
        $deputy = $this->getDeputy($deputyDescriptor->deputyUid);
        $cached = $this->deputies[$deputyDescriptor->deputyUid->value] ?? null;

        if ($deputyDescriptor->deputyActive->isPresentOn($this->day)) {
            $this->testCase->assertNotNull($deputy, $this->message("Deputy '{$deputyDescriptor->deputyUid}' does not exists"));
            if ($cached !== null) {
                $this->testCase->assertSame(
                    $this->scenario->detailsChanges->hasChangeOn($this->day),
                    $cached->getFirstname() !== $deputy->getFirstname(),
                    $this->message("Deputy '{$deputyDescriptor->deputyUid}' details did not change")
                );
            }
        } else {
            $this->testCase->assertNull($deputy, $this->message("Deputy '{$deputyDescriptor->deputyUid}' should not exists"));
        }

        $this->deputies[$deputyDescriptor->deputyUid->value] = $deputy;
    }

    private function assertReports(CourtOrder $courtOrder, IngestCourtOrderDescriptor $courtOrderDescriptor): void
    {
        $sibling = $courtOrder->getSibling();
        $reports = $courtOrder->getReports()->toArray();

        $this->testCase->assertSame($courtOrderDescriptor->reportType, $courtOrder->getOrderReportType());
        $this->testCase->assertSame($courtOrderDescriptor->orderType, $courtOrder->getOrderType());

        $deputyUids = array_map(fn (Deputy $deputy) => $deputy->getDeputyUid(), $courtOrder->getActiveDeputies());
        foreach ($courtOrderDescriptor->deputySet->deputies as $deputyDescriptor) {
            $this->testCase->assertContains($deputyDescriptor->deputyUid->value, $deputyUids);
        }
        $calculatedDeputyType = array_reduce($courtOrder->getActiveDeputies(), fn (DeputyType $deputyType, Deputy $deputy) => $deputy->getDeputyType() !== DeputyType::LAY ? $deputy->getDeputyType() : $deputyType, DeputyType::LAY);
        $this->testCase->assertSame($calculatedDeputyType, $courtOrder->getDeputyType());

        if ($courtOrder->getOrderKind() === CourtOrderKind::Single) {
            $this->testCase->assertNull($sibling);
            $this->testCase->assertCount(1, $reports);
            $report = $reports[0];
            $orders = $report->getCourtOrders();
            $this->testCase->assertCount(1, $orders);
            $this->testCase->assertSame($courtOrder, $orders[0]);
            $this->testCase->assertSame("{$courtOrder->getDesiredReportType()}", "{$report->getReportType()}");
        } elseif ($courtOrder->getOrderKind() === CourtOrderKind::Dual) {
            if ($courtOrder->getStatus() === 'ACTIVE') {
                $this->testCase->assertNotNull($sibling, "Sibling missing from {$courtOrder->getCourtOrderUid()}");
            } else {
                $this->testCase->assertNull($sibling, $this->message("Sibling was not set to null on {$courtOrder->getCourtOrderUid()}"));
            }
            $this->testCase->assertCount(1, $reports);
            $report = $reports[0];
            $orders = $report->getCourtOrders();
            $this->testCase->assertCount(1, $orders);
            $this->testCase->assertSame($courtOrder, $orders[0]);
            $this->testCase->assertSame("{$courtOrder->getDesiredReportType()}", "{$report->getReportType()}");
        } elseif ($courtOrder->getOrderKind() === CourtOrderKind::Hybrid) {
            if ($courtOrder->getStatus() === 'ACTIVE') {
                $this->testCase->assertNotNull($sibling);
            } else {
                $this->testCase->assertNull($sibling);
            }
            $this->testCase->assertCount(1, $reports);
            $report = $reports[0];
            $orders = $report->getCourtOrders();
            $this->testCase->assertCount(2, $orders);
            if ($courtOrder->getStatus() === 'ACTIVE') {
                $pfaOrder = $courtOrder->getOrderType() === CourtOrderType::PFA ? $courtOrder : $sibling;
                $hwOrder = $courtOrder->getOrderType() === CourtOrderType::HW ? $courtOrder : $sibling;
                $checkPfa = $orders[0]->getOrderType() === CourtOrderType::PFA ? $orders[0] : $orders[1];
                $checkHw = $orders[0]->getOrderType() === CourtOrderType::HW ? $orders[0] : $orders[1];
                $this->testCase->assertSame($pfaOrder, $checkPfa);
                $this->testCase->assertSame($hwOrder, $checkHw);
            }
            $this->testCase->assertSame("{$courtOrder->getDesiredReportType()}", "{$report->getReportType()}");
        }
    }
}
