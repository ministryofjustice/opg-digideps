<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Factory;

use Doctrine\ORM\EntityManagerInterface;

final readonly class UpdateDeputyTypeDataFactory implements DataFactoryInterface
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function getName(): string
    {
        return 'UpdateDeputyType';
    }

    public function run(bool $dryRun): DataFactoryResult
    {
        $messages = [];
        $errorMessages = [];

        try {
            if (!$dryRun) {
                $this->entityManager->flush();
                $this->entityManager->clear();

                $count = $this->entityManager->getConnection()->executeQuery('
                    UPDATE deputy d
                    SET deputy_type = ds.deputy_type
                    FROM staging.deputyship ds
                    WHERE
                        d.deputy_uid = ds.deputy_uid
                        AND ds.deputy_type IS NOT NULL
                ')->rowCount();
                $messages[] = "Updated {$count} deputy entities.";
                $this->entityManager->getConnection()->executeQuery("
                    UPDATE court_order co
                    SET deputy_type = dt.deputy_type
                    FROM (
                        SELECT
                            cod.court_order_id,
                            CASE
                                WHEN 'PRO' = ANY (ARRAY_AGG(d.deputy_type)) THEN 'PRO'
                                WHEN 'PA' = ANY (ARRAY_AGG(d.deputy_type)) THEN 'PA'
                                ELSE 'LAY'
                            END AS deputy_type
                        FROM court_order_deputy cod
                        JOIN deputy d
                            ON d.id = cod.deputy_id
                        GROUP BY cod.court_order_id
                    ) dt
                    WHERE
                        co.status = 'ACTIVE'
                        AND dt.court_order_id = co.id
                ");
            }
        } catch (\Throwable $throwable) {
            $errorMessages[] = $throwable->getMessage();
        }
        return new DataFactoryResult(['success' => $messages], ['error' => $errorMessages]);
    }
}
