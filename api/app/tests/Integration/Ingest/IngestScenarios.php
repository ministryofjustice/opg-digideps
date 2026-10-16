<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Backend\Integration\Ingest;

use Doctrine\ORM\EntityManagerInterface;
use OPG\Digideps\Backend\Entity\Counter\Counter;
use OPG\Digideps\Backend\Fixture\Ingest\IngestActive;
use OPG\Digideps\Backend\Fixture\Ingest\IngestCaseNumber;
use OPG\Digideps\Backend\Fixture\Ingest\IngestCourtOrderDescriptor;
use OPG\Digideps\Backend\Fixture\Ingest\IngestDeputyDescriptor;
use OPG\Digideps\Backend\Fixture\Ingest\IngestDeputySet;
use OPG\Digideps\Backend\Fixture\Ingest\IngestDeputyUid;
use OPG\Digideps\Backend\Fixture\Ingest\IngestDetailChange;
use OPG\Digideps\Backend\Fixture\Ingest\IngestOrderUid;
use OPG\Digideps\Backend\Fixture\Ingest\IngestOrganisationDescriptor;
use OPG\Digideps\Backend\Fixture\Ingest\IngestOrganisations;
use OPG\Digideps\Backend\Fixture\Ingest\IngestScenario;
use OPG\Digideps\Common\CourtOrder\CourtOrderReportType;
use OPG\Digideps\Common\CourtOrder\CourtOrderType;
use OPG\Digideps\Common\Deputy\DeputyType;

final class IngestScenarios
{
    private Counter $counter;

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
        $this->refreshCounter();
    }

    public function flushCounter(): void
    {
        $this->entityManager->persist($this->counter);
        $this->entityManager->flush();
    }

    private function refreshCounter(): void
    {
        $id = Counter::INGEST_FIXTURE_ID;
        $counter = $this->entityManager->getRepository(Counter::class)->find($id);
        if ($counter === null) {
            $this->entityManager->getConnection()->executeQuery("
                INSERT INTO counter (id, counter)
                VALUES ({$id}, 0)
                ON CONFLICT DO NOTHING
            ");
            $this->entityManager->flush();
            $counter = $this->entityManager->getRepository(Counter::class)->find($id);
            if ($counter === null) {
                throw new \LogicException("We just inserted it!");
            }
        }
        $this->counter = $counter;
        $this->flushCounter();
    }

    private function caseNumber(): IngestCaseNumber
    {
        return new IngestCaseNumber($this->counter);
    }

    private function deputyUid(): IngestDeputyUid
    {
        return new IngestDeputyUid($this->counter);
    }

    private function orderUid(): IngestOrderUid
    {
        return new IngestOrderUid($this->counter);
    }

    private function active(bool $first = true, bool ...$active): IngestActive
    {
        return new IngestActive($first, ...$active);
    }

    private function change(int ...$days): IngestDetailChange
    {
        return new IngestDetailChange(...$days);
    }

    public function detailChange(): IngestScenario
    {
        return new IngestScenario(
            $this->caseNumber(),
            $this->active(),
            new IngestDetailChange(3),
            new IngestCourtOrderDescriptor(
                new IngestDeputySet(new IngestDeputyDescriptor(
                    $this->deputyUid(),
                    DeputyType::LAY,
                    $this->active(),
                    $this->change(),
                    new IngestOrganisations()
                )),
                $this->orderUid(),
                CourtOrderType::PFA,
                CourtOrderReportType::OPG102,
                $this->active(),
                0
            )
        );
    }

    /**
     * @return array<IngestScenario>
     */
    public function staticSingles(): array
    {
        $scenarios = [];
        for ($deputies = 1; $deputies < 4; ++$deputies) {
            foreach (DeputyType::cases() as $deputyType) {
                foreach (CourtOrderReportType::cases() as $courtOrderReportType) {
                    $scenarios[] = $this->staticSingle($courtOrderReportType, $deputyType, $deputies);
                }
            }
        }
        return $scenarios;
    }

    public function staticSingle(CourtOrderReportType $courtOrderReportType, DeputyType $deputyType, int $deputies): IngestScenario
    {
        $deputyDescriptors = [];
        for ($i = 0; $i < $deputies; ++$i) {
            $deputyDescriptors[] = new IngestDeputyDescriptor(
                $this->deputyUid(),
                $deputyType,
                $this->active(),
                $this->change(),
                new IngestOrganisations($deputyType !== DeputyType::LAY ? new IngestOrganisationDescriptor($this->counter) : null)
            );
        }

        return new IngestScenario(
            $this->caseNumber(),
            $this->active(),
            $this->change(),
            new IngestCourtOrderDescriptor(
                new IngestDeputySet(...$deputyDescriptors),
                $this->orderUid(),
                $courtOrderReportType === CourtOrderReportType::OPG104 ? CourtOrderType::HW : CourtOrderType::PFA,
                $courtOrderReportType,
                $this->active(),
                0
            )
        );
    }

    public function kindsRoundTrip(): IngestScenario
    {
        $a = new IngestDeputyDescriptor(
            $this->deputyUid(),
            DeputyType::LAY,
            $this->active(),
            $this->change(),
            new IngestOrganisations(null)
        );
        $b = new IngestDeputyDescriptor(
            $this->deputyUid(),
            DeputyType::LAY,
            $this->active(),
            $this->change(),
            new IngestOrganisations(null)
        );
        $c = new IngestDeputyDescriptor(
            $this->deputyUid(),
            DeputyType::LAY,
            $this->active(),
            $this->change(),
            new IngestOrganisations(null)
        );

        $pfa = new IngestDeputySet($a, $c);
        $hw = new IngestDeputySet($a, $b);
        $hybrid = new IngestDeputySet($a, $b, $c);

        return new IngestScenario(
            $this->caseNumber(),
            $this->active(),
            $this->change(),
            new IngestCourtOrderDescriptor(
                $pfa,
                $this->orderUid(),
                CourtOrderType::PFA,
                CourtOrderReportType::OPG102,
                new IngestActive(true, false),
                0
            ),
            new IngestCourtOrderDescriptor(
                $hw,
                $this->orderUid(),
                CourtOrderType::HW,
                CourtOrderReportType::OPG104,
                new IngestActive(true, false),
                0
            ),
            new IngestCourtOrderDescriptor(
                $hybrid,
                $this->orderUid(),
                CourtOrderType::PFA,
                CourtOrderReportType::OPG102,
                new IngestActive(null, true, false),
                0
            ),
            new IngestCourtOrderDescriptor(
                $hybrid,
                $this->orderUid(),
                CourtOrderType::HW,
                CourtOrderReportType::OPG102,
                new IngestActive(null, true, false),
                0
            ),
            new IngestCourtOrderDescriptor(
                $pfa,
                $this->orderUid(),
                CourtOrderType::PFA,
                CourtOrderReportType::OPG102,
                new IngestActive(null, null, true),
                0
            ),
            new IngestCourtOrderDescriptor(
                $hw,
                $this->orderUid(),
                CourtOrderType::HW,
                CourtOrderReportType::OPG104,
                new IngestActive(null, null, true),
                0
            ),
        );
    }
}
