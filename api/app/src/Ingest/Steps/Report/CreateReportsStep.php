<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\Report;

use OPG\Digideps\Backend\Entity\CourtOrder;
use OPG\Digideps\Backend\Entity\Report\Report;
use OPG\Digideps\Backend\Factory\RequiredReport\RequiredReportFinder;
use OPG\Digideps\Backend\Ingest\AbstractStep;
use OPG\Digideps\Backend\Ingest\Sequence\After;
use OPG\Digideps\Backend\Service\ReportService;
use OPG\Digideps\Common\CourtOrder\CourtOrderKind;

#[After(TransitionIntoHybridStep::class)]
final readonly class CreateReportsStep extends AbstractStep
{
    public function run(): void
    {
        $requiredReportFinder = new RequiredReportFinder($this->entityManager);
        $reportService = new ReportService($this->entityManager, $this->logger);

        foreach ($requiredReportFinder->findCourtOrdersWithoutRequiredReports() as $courtOrder) {
            try {
                if (!$this->linkHybridReportIfItExists($courtOrder)) {
                    $this->createRequiredReport($courtOrder, $reportService);
                }
            } catch (\Throwable $throwable) {
                $class = $throwable::class;
                $this->log("Could not generate required report for court order: {$courtOrder->getCourtOrderUid()}: {$class} {$throwable->getMessage()} in {$throwable->getFile()}({$throwable->getLine()})");
            }
            $this->entityManager->clear();
        }
    }

    private function log(string $message): void
    {
        $this->logger->notice("{$this->getName()}: {$message}");
    }

    private function createRequiredReport(CourtOrder $courtOrder, ReportService $reportService): void
    {
        $latest = $this->getLatestReport($courtOrder);
        $this->log('Creating report ' . ($latest === null ? '' : "from report {$latest->getType()} ") . "for court order {$courtOrder->getId()}.");
        $newReport = $latest === null ? $this->createReportFromOrder($courtOrder, $reportService) : $this->createReportFromReport($latest, $reportService);
        $this->entityManager->persist($newReport);
        $this->entityManager->persist($courtOrder);
        $this->entityManager->flush();
    }

    private function linkHybridReportIfItExists(CourtOrder $courtOrder): bool
    {
        if ($courtOrder->getOrderKind() === CourtOrderKind::Hybrid) {
            $siblingReport = $courtOrder->getSibling()?->getLatestReport();
            if ($siblingReport !== null && empty($siblingReport->getSubmitted())) {
                $this->log("Linking report {$siblingReport->getId()} to hybrid court order {$courtOrder->getId()}.");
                $courtOrder->addReport($siblingReport);
                $this->entityManager->persist($courtOrder);
                $this->entityManager->flush();
                return true;
            }
        }
        return false;
    }

    private function getLatestReport(CourtOrder $courtOrder): ?Report
    {
        $latest = $courtOrder->getLatestReport();
        if ($latest === null && $courtOrder->getOrderKind() === CourtOrderKind::Hybrid) {
            $latest = $courtOrder->getSibling()?->getLatestReport();

            if ($latest !== null && empty($latest->getSubmitted())) {
                throw new \LogicException('We already checked for a missing link in linkHybridReportIfItExists() so this should never happen.');
            }
        }
        return $latest;
    }

    private function createReportFromOrder(CourtOrder $courtOrder, ReportService $reportService): Report
    {
        return $reportService->createReportFromOrder($courtOrder) ?? throw new \RuntimeException("Can't create a report based on court_order with uid {$courtOrder->getCourtOrderUid()} which already has a report with id {$courtOrder->getLatestReport()?->getId()}.");
    }

    private function createReportFromReport(Report $latest, ReportService $reportService): Report
    {
        return $reportService->createNextYearReport($latest, false);
    }
}
