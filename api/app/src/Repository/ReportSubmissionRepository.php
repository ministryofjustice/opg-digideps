<?php

namespace OPG\Digideps\Backend\Repository;

use OPG\Digideps\Backend\Entity\Client;
use OPG\Digideps\Backend\Entity\Report\Document;
use OPG\Digideps\Backend\Entity\Report\ReportSubmission;
use OPG\Digideps\Backend\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Gedmo\SoftDeleteable\Filter\SoftDeleteableFilter;

class ReportSubmissionRepository extends ServiceEntityRepository
{
    public function __construct(private ManagerRegistry $registry)
    {
        parent::__construct($this->registry, ReportSubmission::class);
    }

    public function clear(): void
    {
        $this->registry->getManager()->clear();
    }

    /**
     * @param string $status        string new|archived
     * @param string $q             serach string
     * @param string $createdByRole see values in USER::ROLE_*
     * @param int    $offset
     * @param int    $limit
     * @param string $orderBy       default createdOn
     * @param string $order         default ASC
     *
     * @return array [  counts=>[new=>integer, archived=>integer],    records => [array<ReportSubmission>]    ]
     */
    public function findByFiltersWithCounts(
        $status,
        $q,
        $createdByRole,
        int $offset,
        int $limit,
        string $orderBy = 'createdOn',
        $order = 'ASC'
    ): array {
        $statusFilters = [
            'new' => 'rs.archived = false AND NOT EXISTS (SELECT 1 FROM OPG\Digideps\Backend\Entity\Report\Document d WHERE d.reportSubmission = rs AND d.synchronisationStatus IS NOT NULL)',
            'pending' => 'rs.archived = false AND EXISTS (SELECT 1 FROM OPG\Digideps\Backend\Entity\Report\Document d WHERE d.reportSubmission = rs AND d.synchronisationStatus IS NOT NULL)',
            'archived' => 'rs.archived = true',
        ];

        // BASE QUERY BUILDER with filters (for both count and results)
        $qb = $this->createQueryBuilder('rs');
        $qb->leftJoin('rs.report', 'r')
            ->leftJoin('rs.archivedBy', 'ab')
            ->leftJoin('rs.createdBy', 'cb')
            ->leftJoin('r.client', 'c');

        // search filter
        $q = is_string($q) ? strtolower(trim($q)) : '';
        if ($q !== '') {
            $qb->andWhere(implode(' OR ', [
                // user names
                'LOWER(cb.firstname) LIKE :qLike',
                'LOWER(cb.lastname) LIKE :qLike',
                "LOWER(CONCAT(cb.firstname, ' ', cb.lastname)) LIKE :qLike",
                // client names
                'LOWER(c.firstname) LIKE :qLike',
                'LOWER(c.lastname) LIKE :qLike',
                "LOWER(CONCAT(c.firstname, ' ', c.lastname)) LIKE :qLike",
                // case number (exact match)
                'LOWER(c.caseNumber) = :q',
            ]));

            $qb->setParameter('qLike', "%{$q}%");
            $qb->setParameter('q', $q);
        }

        // role filter
        if ($createdByRole) {
            $qb->andWhere('cb.roleName LIKE :roleNameLikePrefix');
            $qb->setParameter('roleNameLikePrefix', strtoupper($createdByRole) . '%');
        }

        // get results (base query + ordered + pagination + status filter)
        $qbSelect = clone $qb;
        $qbSelect->select('rs');
        if (isset($statusFilters[$status])) {
            $qbSelect->andWhere($statusFilters[$status]);
        }
        $qbSelect
            ->orderBy('rs.' . $orderBy, $order)
            ->setFirstResult($offset)
            ->setMaxResults($limit);
        $this->getEntityManager()->getFilters()->getFilter('softdeleteable')->disableForEntity(User::class); // disable softdelete for createdBy, needed from admin area
        $this->getEntityManager()->getFilters()->getFilter('softdeleteable')->disableForEntity(Client::class); // disable softdelete for createdBy, needed from admin area
        $records = $qbSelect->getQuery()->getResult(); /* @var $records ReportSubmission[] */
        $this->getEntityManager()->getFilters()->enable('softdeleteable');

        // run counts on the base query for each status (new/archived)
        $counts = [];
        foreach ($statusFilters as $k => $v) {
            $qbCount = clone $qb;
            $queryCount = $qbCount->select('count(DISTINCT rs.id)')->andWhere($v)->getQuery();
            $counts[$k] = $queryCount->getSingleScalarResult();
        }

        return [
            'records' => $records,
            'counts' => $counts,
        ];
    }

    /**
     * @return ReportSubmission[]
     */
    public function findDownloadableOlderThan(\DateTime $olderThan, int $limit): array
    {
        $qb = $this->createQueryBuilder('rs');
        $qb
            ->leftJoin('rs.report', 'r')
            ->where('rs.createdOn <= :olderThan')
            ->andWhere('rs.downloadable = true')
            ->setParameter(':olderThan', $olderThan);

        $qb->setMaxResults($limit);

        return $qb->getQuery()->getResult(); /* @var $records ReportSubmission[] */
    }

    /**
     * @throws \Exception
     */
    public function findAllReportSubmissionsRawSql(
        ?\DateTime $fromDate = null,
        ?\DateTime $toDate = null
    ): array {
        $now = new \DateTime();

        $fromDateStrFormatted = ($fromDate ?? $now)->format('Ymd') . ' 000000';
        $toDateStrFormatted = ($toDate ?? $now)->format('Ymd') . ' 235959';

        $submittedReportsQuery = <<<'SQL'
        SELECT
            r0_.id AS report_submission_id,
            c3_.case_number AS case_number,
            r0_.created_on AS created_on,
            now() AS scan_date,
            d1_.id AS user_id,
            CASE
                WHEN d6_.is_report_pdf = true AND d6_.filename LIKE '%.pdf'
                THEN d6_.filename
                ELSE NULL
            END AS filename
        FROM report_submission r0_
        LEFT JOIN dd_user d1_ ON r0_.created_by = d1_.id
        LEFT JOIN report r2_ ON r0_.report_id = r2_.id
        LEFT JOIN client c3_ ON r2_.client_id = c3_.id
        LEFT JOIN document d6_ ON r0_.id = d6_.report_submission_id
        WHERE r0_.created_on >= :fromDate
        AND r0_.created_on <= :toDate
        AND r0_.created_on >= r2_.submit_date
        AND r2_.submitted = true
        AND r2_.submit_date IS NOT NULL
        ORDER BY d6_.is_report_pdf, r0_.id DESC
    SQL;

        $conn = $this->getEntityManager()->getConnection();

        $result = $conn->executeQuery(
            $submittedReportsQuery,
            [
                'fromDate' => $fromDateStrFormatted,
                'toDate' => $toDateStrFormatted,
            ]
        );

        return $this->transformReportSubmissionsRawSql(
            $result->fetchAllAssociative()
        );
    }

    /**
     * @throws \Exception
     */
    private function transformReportSubmissionsRawSql(array $results): array
    {
        $now = new \DateTime();
        $reportSubmissionsDetails = [];
        foreach ($results as $row) {
            $created_on = new \DateTime($row['created_on']);
            $data = [];
            $data['id'] = $row['report_submission_id'];
            $data['case_number'] = $row['case_number'];
            $data['date_received'] = $created_on->format('Y-m-d');
            $data['scan_date'] = $now->format('Y-m-d');
            $data['document_id'] = $row['filename'];
            $data['document_type'] = 'Reports';
            $data['form_type'] = 'Reports General';
            $reportSubmissionsDetails[] = $data;
        }

        return $reportSubmissionsDetails;
    }

    /**
     * @return array<ReportSubmission>
     */
    public function findAllReportSubmissions(
        ?\DateTime $fromDate = null,
        ?\DateTime $toDate = null,
        string $orderBy = 'createdOn',
        string $order = 'ASC'
    ): array {
        /** @var SoftDeleteableFilter $filter */
        $filter = $this->getEntityManager()->getFilters()->getFilter('softdeleteable');
        $filter->disableForEntity(Client::class);

        $qb = $this->createQueryBuilder('rs');
        $qb->leftJoin('rs.createdBy', 'cb')
            ->leftJoin('rs.report', 'r')
            ->leftJoin('r.client', 'c')
            ->leftJoin('rs.documents', 'documents');

        $qbSelect = clone $qb;
        $qbSelect
            ->select('rs,r,cb,c')
            ->andWhere('rs.createdOn >= :fromDate')
            ->andWhere('rs.createdOn <= :toDate')
            ->andWhere('rs.createdOn >= r.submitDate')
            ->andWhere('r.submitted = true')
            ->andWhere('r.submitDate IS NOT NULL')
            ->setParameter(':fromDate', $this->determineCreatedFromDate($fromDate))
            ->setParameter(':toDate', $this->determineCreatedToDate($toDate))
            ->orderBy('rs.' . $orderBy, $order);

        $this->getEntityManager()->getFilters()->enable('softdeleteable');

        /**
         * @var array<ReportSubmission> $result;
         */
        $result =  $qbSelect->getQuery()->getResult();
        return $result;
    }

    /**
     * Calculate FromDate for ReportSubmissions. Used for CSV generation to include weekends reports on Monday.
     */
    private function determineCreatedFromDate(?\DateTime $date = null): \DateTime
    {
        $dateFormat = (date('N') == 1) ? 'last Friday midnight' : 'yesterday midnight';

        return ($date instanceof \DateTime) ? $date : new \DateTime($dateFormat);
    }

    private function determineCreatedToDate(?\DateTime $date = null): \DateTime
    {
        return ($date instanceof \DateTime) ? $date : new \DateTime();
    }

    public function findOneByIdUnfiltered($id): ?ReportSubmission
    {
        $this->getEntityManager()->getFilters()->getFilter('softdeleteable')->disableForEntity(Client::class); // disable softdelete for createdBy, needed from admin area
        /**
         * @var null|ReportSubmission $reportSubmission
         */
        $reportSubmission = $this->find($id);
        $this->getEntityManager()->getFilters()->enable('softdeleteable');
        return $reportSubmission;
    }

    public function updateArchivedStatus(ReportSubmission $reportSubmission): void
    {
        if (!$reportSubmission->getDocuments()->isEmpty() && !$reportSubmission->getArchived()) {
            $allSynced = true;

            foreach ($reportSubmission->getDocuments() as $document) {
                if ($document->getSynchronisationStatus() !== Document::SYNC_STATUS_SUCCESS) {
                    $allSynced = false;
                }
            }

            if ($allSynced) {
                $reportSubmission->setArchived(true);
                $this->getEntityManager()->persist($reportSubmission);
                $this->getEntityManager()->flush();
            }
        }
    }
}
