<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Factory;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * To be deleted once it has successfully run once and client.case_number has been made unique
 */
final readonly class ClientPurgeDataFactory implements DataFactoryInterface
{
    private Connection $connection;

    public function __construct(
        private EntityManagerInterface $em,
    ) {
        $this->connection = $this->em->getConnection();
    }

    public function getName(): string
    {
        return 'ClientPurge';
    }

    public function run(bool $dryRun): DataFactoryResult
    {
        $errors = $this->verifyAssumptions();
        if ($errors !== null) {
            return $errors;
        }

        $purged = $this->purge();

        $deleted = implode(', ', $this->fixDeletedWherePossible());
        $capital = implode(', ', $this->fixCapitalTeeWherePossible());

        $purged += $this->purge();

        $errors = $this->verifyOutcome();
        return new DataFactoryResult(messages: ['Success' => ["{$purged} client entities purged; Fixed the following pairs with deleted client: {$deleted}; Fixed the following pairs with capital T: {$capital}"]], errorMessages: $errors);
    }

    private function verifyAssumptions(): ?DataFactoryResult
    {
        $sameCaseBothActive = $this->connection->executeQuery("
            SELECT c1.case_number, c1.id, c2.id
            FROM client c1
            JOIN client c2
                ON c1.id < c2.id
                AND c1.case_number = c2.case_number
            WHERE
                c1.deleted_at IS NULL
                AND c2.deleted_at IS NULL
        ")->fetchAllAssociative();

        $reportCourtOrderDisagree = $this->connection->executeQuery("
            SELECT
                r.id AS report_id,
                r.client_id AS report_client_id,
                c1.case_number AS report_case_number,
                co.id AS court_order_id,
                co.client_id AS court_order_client_id,
                c2.case_number AS court_order_case_number
            FROM report r
            JOIN court_order co
                ON r.pfa_court_order_id = co.id
                OR r.hw_court_order_id = co.id
            JOIN client c1
                ON r.client_id = c1.id
            JOIN client c2
                ON co.client_id = c2.id
            WHERE
                r.client_id <> co.client_id
                AND co.status <> 'BOGUS'
        ")->fetchAllAssociative();

        if (empty($sameCaseBothActive) && empty($reportCourtOrderDisagree)) {
            return null;
        }

        return new DataFactoryResult(errorMessages: ['Error' => [json_encode($sameCaseBothActive) ?: '', json_encode($reportCourtOrderDisagree) ?: '']]);
    }

    private function purge(): int
    {
        /**
         * @var array<string|int> $clientIds
         */
        $clientIds = $this->connection->executeQuery("
            SELECT DISTINCT
                c.id
            FROM client c
            LEFT JOIN court_order co
                ON c.id = co.client_id
            LEFT JOIN report r
                ON c.id = r.client_id
            WHERE
                (c.deleted_at IS NOT NULL
                OR c.case_number LIKE '%T')
                AND co.id IS NULL
                AND r.id IS NULL
        ")->fetchFirstColumn();

        if (empty($clientIds)) {
            return 0;
        }
        $clientIds = implode(',', $clientIds);
        return (int)$this->connection->executeStatement("
            DELETE FROM client
            WHERE id IN ({$clientIds})
        ");
    }

    private function fixPair(int $deletedId, int $activeId): void
    {
        if ($deletedId === $activeId || $deletedId === 0 || $activeId === 0) {
            return;
        }

        $this->connection->executeStatement("
            DELETE FROM deputy_case
            WHERE client_id = {$deletedId}
        ");
        $this->connection->executeStatement("
            UPDATE report
            SET client_id = {$activeId}
            WHERE client_id = {$deletedId}
        ");
        $this->connection->executeStatement("
            UPDATE court_order
            SET client_id = {$activeId}
            WHERE client_id = {$deletedId}
        ");
        $this->connection->executeStatement("
            DELETE FROM client
            WHERE id = {$deletedId}
        ");
    }

    /**
     * @return array<string>
     */
    private function fixDeletedWherePossible(): array
    {
        /**
         * @var array<array{active_id: string|int, deleted_id: string|int}> $fixablePairs
         */
        $fixablePairs = $this->connection->executeQuery("
            SELECT DISTINCT
                (ARRAY_AGG(DISTINCT c1.id))[1] AS active_id,
                (ARRAY_AGG(DISTINCT c2.id))[1] AS deleted_id
            FROM client c1
            JOIN client c2
                ON c1.id <> c2.id
                AND c1.case_number = c2.case_number
            WHERE
                c1.deleted_at IS NULL
                AND c2.deleted_at IS NOT NULL
            GROUP BY c1.case_number
            HAVING
                COUNT(DISTINCT c1.id) = 1
                AND COUNT(DISTINCT c2.id) = 1
       ")->fetchAllAssociative();

        $outcome = [];

        foreach ($fixablePairs as ['active_id' => $activeId, 'deleted_id' => $deletedId]) {
            $this->fixPair((int)$deletedId, (int)$activeId);
            $outcome[] = "{$deletedId} -> {$activeId}";
        }
        return $outcome;
    }

    /**
     * @return array<string>
     */
    private function fixCapitalTeeWherePossible(): array
    {
        /**
         * @var array<array{active_id: string|int, deleted_id: string|int}> $fixablePairs
         */
        $fixablePairs = $this->connection->executeQuery("
            SELECT DISTINCT
                (ARRAY_AGG(DISTINCT c1.id))[1] AS active_id,
                (ARRAY_AGG(DISTINCT c2.id))[1] AS deleted_id
            FROM client c1
            JOIN client c2
                ON c1.id <> c2.id
                AND c1.case_number <> c2.case_number
                AND c1.case_number = LOWER(c2.case_number)
            WHERE
                c1.deleted_at IS NULL
            GROUP BY c1.case_number
            HAVING
                COUNT(DISTINCT c1.id) = 1
                AND COUNT(DISTINCT c2.id) = 1
       ")->fetchAllAssociative();

        $outcome = [];

        foreach ($fixablePairs as ['active_id' => $activeId, 'deleted_id' => $deletedId]) {
            $this->fixPair((int)$deletedId, (int)$activeId);
            $outcome[] = "{$deletedId} -> {$activeId}";
        }
        return $outcome;
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function verifyOutcome(): array
    {
        /**
         * @var array<string> $remaining
         */
        $remaining = $this->connection->executeQuery('
            SELECT DISTINCT LOWER(c1.case_number)
            FROM client c1
            JOIN client c2
                ON c1.id <> c2.id
                AND LOWER(c1.case_number) = LOWER(c2.case_number)
        ')->fetchFirstColumn();

        if (empty($remaining)) {
            return [];
        }
        $remaining = implode(', ', $remaining);
        return ['Errors' => ["Remaining bad client case numbers: {$remaining}"]];
    }
}
