<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Repository;

use OPG\Digideps\Backend\Entity\Report\Checklist;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;

class ChecklistRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Checklist::class);
    }

    /**
     * @return mixed[]
     */
    public function getResubmittableErrorChecklistsAndSetToQueued(string $limit): array
    {
        $resubmittableErrorChecklistsQuery = "
        SELECT id AS checklist_id
        FROM checklist AS c
        WHERE c.synchronisation_status = 'PERMANENT_ERROR'
        AND c.synchronisation_error LIKE '%500 Internal Server Error%'
        LIMIT :limit
    ";

        $conn = $this->getEntityManager()->getConnection();

        $docStmt = $conn->prepare($resubmittableErrorChecklistsQuery);
        $docStmt->bindValue('limit', (int) $limit, ParameterType::INTEGER);

        $result = $docStmt->executeQuery();

        $checklists = [];

        foreach ($result->fetchAllAssociative() as $row) {
            $checklists[$row['checklist_id']] = [
                'checklist_id' => $row['checklist_id'],
            ];
        }

        if (count($checklists) > 0) {
            $this->setErrorChecklistsToQueued($checklists, $conn);
            return $checklists;
        }

        return [];
    }

    /**
     * @throws Exception
     */
    private function setErrorChecklistsToQueued(array $checklists, Connection $connection): void
    {
        if (count($checklists) > 0) {
            $ids = [];

            foreach ($checklists as $data) {
                $id = $data['checklist_id'];

                if (!is_int($id) && !is_string($id)) {
                    throw new \UnexpectedValueException('Invalid checklist ID');
                }

                $ids[] = (int) $id;
            }

            $updateStatusQuery = "
            UPDATE checklist
            SET synchronisation_status = 'QUEUED',
                synchronisation_error = NULL,
                synchronisation_time = NULL
            WHERE id IN (:ids)
        ";

            $connection->executeStatement(
                $updateStatusQuery,
                ['ids' => $ids],
                ['ids' => ArrayParameterType::INTEGER]
            );
        }
    }
}
