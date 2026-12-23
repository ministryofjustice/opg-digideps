<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\Query\ResultSetMappingBuilder;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use OPG\Digideps\Backend\Domain\Report\ReportAccessService;
use OPG\Digideps\Backend\Entity\Report\Fee;
use OPG\Digideps\Backend\Entity\Report\MoneyShortCategory as ReportMoneyShortCategory;
use OPG\Digideps\Backend\Entity\Report\Report;
use OPG\Digideps\Backend\Entity\SynchronisableInterface;
use OPG\Digideps\Backend\Service\Search\ClientSearchFilter;
use OPG\Digideps\Common\Report\ReportReplacement;
use Symfony\Component\HttpFoundation\ParameterBag;

/**
 * @extends ServiceEntityRepository<Report>
 */
class ReportRepository extends ServiceEntityRepository
{
    public function __construct(
        private readonly ManagerRegistry $registry,
        private readonly ClientSearchFilter $filter,
        private readonly ReportAccessService $reportAccessService,
    ) {
        parent::__construct($this->registry, Report::class);
    }

    public function clear(): void
    {
        $this->registry->getManager()->clear();
    }

    public function restoreReport(ReportReplacement $replacement): bool
    {
        return $this->getEntityManager()->wrapInTransaction(function () use ($replacement): bool {
            /** @var array<int, Report> $reports */
            $reports = $this->createQueryBuilder('r', 'r.id')
                ->where('r.id IN (:ids)')
                ->setParameter('ids', [$replacement->replaceReportId, $replacement->withReportId])
                ->orderBy('r.id', 'ASC')
                ->getQuery()
                ->setLockMode(LockMode::PESSIMISTIC_WRITE)
                ->getResult();

            if (count($reports) !== 2) {
                return false;
            }

            $active = $reports[$replacement->replaceReportId];
            $archived = $reports[$replacement->withReportId];
            if ($active->getClient() !== $archived->getClient()) {
                return false;
            }

            // confirm that this is a valid replacement pair
            foreach ($active->getClient()->findPossibleReportReplacements() as $possible) {
                if ($possible->replaceReportId === $replacement->replaceReportId && $possible->withReportId === $replacement->withReportId) {
                    $active->swapCourtOrdersWith($archived);

                    // the restored report takes on the type of the report it replaces on the active court order(s)
                    $archived->setType($active->getType());
                    $archived->updateSectionsStatusCache();

                    return true;
                }
            }

            return false;
        });
    }

    public function addFeesToReportIfMissing(Report $report): ?int
    {
        if (!$report->isPAreport()) {
            return null;
        }

        $ret = 0;

        // skips if already added
        if (count($report->getFees()) > 0) {
            return $ret;
        }

        foreach (Fee::$feeTypeIds as $id => $row) {
            new Fee($report, $id, null);
            ++$ret;
        }

        return $ret;
    }

    /**
     * Called from doctrine listener.
     *
     * @return Collection<int, ReportMoneyShortCategory>
     */
    public function getMissingMoneyShortCategories(Report $report): Collection
    {
        $missingCategories = new ArrayCollection();

        if (count($report->getMoneyShortCategories()) > 0) {
            return $missingCategories;
        }


        $cats = ReportMoneyShortCategory::getCategories('in') + ReportMoneyShortCategory::getCategories('out');
        foreach ($cats as $typeId => $options) {
            $missingCategories->add(new ReportMoneyShortCategory($report, $typeId, false));
        }

        return $missingCategories;
    }

    /**
     * @return array<Report>
     */
    public function findAllActiveReportsByCaseNumbersAndRole(array $caseNumbers, string $role): array
    {
        $caseNumbers = array_map('strtolower', $caseNumbers);

        $qb = $this->createQueryBuilder('r');
        $qb->leftJoin('r.client', 'c')
            ->leftJoin('c.users', 'u')
            ->where('(r.submitted = false OR r.submitted is null) AND r.unSubmitDate IS NULL AND LOWER(c.caseNumber) IN (:caseNumbers) AND u.roleName = :roleName')
            ->setParameter('caseNumbers', $caseNumbers, Connection::PARAM_STR_ARRAY)
            ->setParameter('roleName', $role);

        /**
         * @var array<Report>|never $result
         */
        $result = $qb->getQuery()->getResult();
        return is_array($result) ? $result : [];
    }

    private function getAllByUserIdQuery(int $userId, ParameterBag $query, string $select, string $status): ?QueryBuilder
    {
        $reportIds = $this->reportAccessService->getVisibleReportIdsGivenUserId($userId);
        if (count($reportIds) === 0) {
            return null;
        }

        $qb = $this->createQueryBuilder('r')
            ->select(($select === 'count') ? 'COUNT(DISTINCT r)' : 'r,c,o')
            ->leftJoin('r.client', 'c')
            ->leftJoin('c.organisation', 'o')
            ->andWhere('r.submitted = false OR r.submitted is null');
        $qb->andWhere($qb->expr()->in('r.id', $reportIds));

        if ($searchTerm = $query->get('q')) {
            $this->filter->handleSearchTermFilter($searchTerm, $qb, 'c');
        }

        $endOfToday = new \DateTime('today midnight');

        if ($status === Report::STATUS_READY_TO_SUBMIT) {
            $qb->andWhere('r.reportStatusCached = :status AND r.endDate < :endOfToday')
                ->setParameter('status', $status)
                ->setParameter('endOfToday', $endOfToday);
        } elseif ($status === Report::STATUS_NOT_FINISHED) {
            $qb->andWhere('r.reportStatusCached = :status OR (r.reportStatusCached = :readyToSubmit AND r.endDate >= :endOfToday)')
                ->setParameter('status', $status)
                ->setParameter('readyToSubmit', Report::STATUS_READY_TO_SUBMIT)
                ->setParameter('endOfToday', $endOfToday);
        } elseif ($status === Report::STATUS_NOT_STARTED) {
            $qb->andWhere('r.reportStatusCached = :status')
                ->setParameter('status', $status);
        }

        return $qb;
    }

    public function getAllByUserIdCount(int $userId, ParameterBag $query, string $status): int
    {
        $qb = $this->getAllByUserIdQuery($userId, $query, 'count', $status);
        $count = $qb?->getQuery()->getSingleScalarResult() ?? 0;
        return (int)$count;
    }

    public function getAllByUserId(int $userId, ParameterBag $query, string $status): array
    {
        return $this->getAllByUserIdQuery($userId, $query, 'reports', $status)
            ?->setFirstResult($query->getInt('offset', 0))
            ?->setMaxResults($query->getInt('limit', 15))
            ?->addOrderBy('r.dueDate', 'ASC')
            ?->addOrderBy('c.caseNumber', 'ASC')
            ?->getQuery()
            ?->getArrayResult() ?? [];
    }

    public function getReportsIdsWithQueuedChecklistsAndSetChecklistsToInProgress(int $limit): array
    {
        $em = $this->getEntityManager();

        $dql = <<<'DQL'
SELECT c.id AS checklist_id, r.id AS report_id
FROM OPG\Digideps\Backend\Entity\Report\Report r
JOIN r.checklist c
WHERE c.synchronisationStatus = :status
DQL;

        $query = $em
            ->createQuery($dql)
            ->setParameter('status', SynchronisableInterface::SYNC_STATUS_QUEUED)
            ->setMaxResults($limit);
        /** @var Int[] $result */
        $result = $query->getArrayResult();

        if (count($result)) {
            $ids = array_map(function (array $result) {
                return $result['checklist_id'];
            }, $result);

            $dql = <<<DQL
UPDATE OPG\Digideps\Backend\Entity\Report\Checklist c SET c.synchronisationStatus = 'IN_PROGRESS' WHERE c.id IN (:idsString)
DQL;

            $em
                ->createQuery($dql)
                ->setParameter('idsString', $ids)
                ->getResult();
        }

        return array_column($result, 'report_id');
    }

    /**
     * @return string[]
     */
    public function getClientIdsByAllSubmittedLayReportsWithin12Months(): array
    {
        $oneYearAgo = new \DateTime('-1 year');

        $types = Report::getAllLayTypes();

        $query = $this
            ->getEntityManager()
            ->createQueryBuilder()
            ->select('c.id')
            ->from('OPG\Digideps\Backend\Entity\Report\Report', 'r')
            ->leftJoin('r.client', 'c')
            ->where('r.submitDate > :oneYearAgo')
            ->andWhere('r.type IN (:types)')
            ->setParameter('oneYearAgo', $oneYearAgo)
            ->setParameter('types', $types);

        return $query->getQuery()->getResult(AbstractQuery::HYDRATE_SCALAR_COLUMN);
    }

    public function getBenefitsResponseMetrics(?string $startDate = null, ?string $endDate = null, ?string $deputyType = null): array
    {
        $caseStatement = "CASE
        WHEN r.type IN ('103', '102', '104', '103-4', '102-4') THEN 'Lay'
        WHEN r.type IN ('103-5','102-5','104-5','103-4-5','102-4-5') THEN 'Prof'
        ELSE 'PA'
END deputy_type";

        $query = $this
            ->getEntityManager()
            ->createQueryBuilder()
            ->select('b.whenLastCheckedEntitlement, b.doOthersReceiveMoneyOnClientsBehalf, b.dateLastCheckedEntitlement, b.neverCheckedExplanation, b.dontKnowMoneyExplanation, b.created')
            ->from('OPG\Digideps\Backend\Entity\Report\ClientBenefitsCheck', 'b')
            ->addSelect($caseStatement)
            ->leftJoin('b.report', 'r')
            ->leftJoin('r.client', 'c')
            ->leftJoin('c.deputy', 'd');

        if ($startDate && $endDate) {
            $startDate = new \DateTime($startDate);
            $endDate = new \DateTime($endDate);

            $query->where('b.created BETWEEN :startDate AND :endDate')
                ->setParameter('startDate', $startDate->setTime(0, 0, 0))
                ->setParameter('endDate', $endDate->setTime(23, 59, 59));
        }

        if ($deputyType && $deputyType !== 'all') {
            $types = match (strtoupper($deputyType)) {
                'LAY' => Report::getAllLayTypes(),
                'PROF' => Report::getAllProfTypes(),
                'PA' => Report::getAllPaTypes(),
                default => [],
            };

            if ($startDate === null && $endDate === null) {
                $query->where('r.type IN (:deputyTypes)')
                    ->setParameter('deputyTypes', $types);
            } else {
                $query->andWhere('r.type IN (:deputyTypes)')
                    ->setParameter('deputyTypes', $types);
            }
        }

        return $query->getQuery()->getArrayResult();
    }

    public function getAllReportedImbalanceMetrics(
        ?\DateTime $fromDate = null,
        ?\DateTime $toDate = null,
    ) {
        if (is_null($fromDate) || is_null($toDate)) {
            $fromDate = new \DateTime('first day of last month');
            $fromDate->setTime(0, 0, 0);

            $toDate = new \DateTime('last day of last month');
            $toDate->setTime(23, 59, 59);
        }

        $sql = "WITH report_info AS (
              SELECT
                DISTINCT id,
                balance_mismatch_explanation AS withtext,
                balance_mismatch_explanation AS notext,
                type
              FROM
                report
              WHERE updated_at >= :fromDate
              AND updated_at <= :toDate
              OR
              submit_date >= :fromDate
              AND submit_date <= :toDate

            ),
            lay AS (
              SELECT
                CAST(
                  count(CASE WHEN withtext IS NOT NULL THEN 1 END) AS DECIMAL
                ) AS withtext,
                CAST(
                  count(CASE WHEN notext IS NULL THEN 1 END) AS DECIMAL
                ) AS notext
              FROM
                report_info
              WHERE
                type IN ('103', '102', '104', '103-4', '102-4')
            ),
            pa AS (
              SELECT
                CAST(
                  count(CASE WHEN withtext IS NOT NULL THEN 1 END) AS DECIMAL
                ) AS withtext,
                CAST(
                  count(CASE WHEN notext IS NULL THEN 1 END) AS DECIMAL
                ) AS notext
              FROM
                report_info
              WHERE
                type IN ('103-6', '102-6', '104-6', '103-4-6', '102-4-6')
            ),
            prof AS (
              SELECT
                CAST(
                  count(CASE WHEN withtext IS NOT NULL THEN 1 END) AS DECIMAL
                ) AS withtext,
                CAST(
                  count(CASE WHEN notext IS NULL THEN 1 END) AS DECIMAL
                ) AS notext
              FROM
                report_info
              WHERE
                type IN ('103-5', '102-5', '104-5', '103-4-5', '102-4-5')
            )
            SELECT
              'LAY' AS deputy_type,
              notext AS no_imbalance,
              withtext AS reported_imbalance,
              CASE WHEN withtext = 0 AND notext = 0 THEN 0 ELSE ROUND(withtext / (withtext + notext) * 100) END AS imbalance_percent,
              withtext + notext AS total
            FROM
              lay
            UNION
            SELECT
              'PA' AS deputy_type,
              notext AS no_imbalance,
              withtext AS reported_imbalance,
              CASE WHEN withtext = 0 AND notext = 0 THEN 0 ELSE ROUND(withtext / (withtext + notext) * 100) END AS imbalance_percent,
              withtext + notext AS total
            FROM
              pa
            UNION
            SELECT
              'PROF' AS deputy_type,
              notext AS no_imbalance,
              withtext AS reported_imbalance,
              CASE WHEN withtext = 0 AND notext = 0 THEN 0 ELSE ROUND(withtext / (withtext + notext) * 100) END AS imbalance_percent,
              withtext + notext AS total
            FROM
              prof;
        ";

        $em = $this->getEntityManager();
        $rsm = new ResultSetMappingBuilder($em);
        $rsm->addScalarResult('deputy_type', 'deputy_type');
        $rsm->addScalarResult('no_imbalance', 'no_imbalance');
        $rsm->addScalarResult('reported_imbalance', 'reported_imbalance');
        $rsm->addScalarResult('imbalance_percent', 'imbalance_percent');
        $rsm->addScalarResult('total', 'total');

        $query = $em->createNativeQuery($sql, $rsm)->setParameters(['fromDate' => $fromDate, 'toDate' => $toDate]);

        return $query->getResult();
    }

    public function findReportsByCourtOrderUid(string $uid): array
    {
        $sql = <<<'SQL'
        SELECT DISTINCT r.*
        FROM court_order co
        INNER JOIN court_order_deputy cod ON cod.court_order_id = co.id
        INNER JOIN report r
            ON co.id = r.pfa_court_order_id AND co.order_type = 'pfa'
            OR co.id = r.hw_court_order_id AND co.order_type = 'hw'
        WHERE co.court_order_uid = :courtOrderUid
        AND cod.is_active = TRUE;
        SQL;

        $query = $this
            ->getEntityManager()
            ->getConnection()
            ->executeQuery(
                $sql,
                ['courtOrderUid' => $uid]
            );

        return $query->fetchAllAssociative();
    }
}
