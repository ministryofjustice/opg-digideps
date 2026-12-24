<?php

namespace OPG\Digideps\Backend\Repository;

use OPG\Digideps\Backend\Entity\Organisation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class OrganisationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Organisation::class);
    }

    public function getAllArray(): array
    {
        $filter = $this->getEntityManager()->getFilters()->getFilter('softdeleteable');
        $filter->disableForEntity(Organisation::class);

        $query = $this
            ->getEntityManager()
            ->createQuery('SELECT o FROM OPG\Digideps\Backend\Entity\Organisation o');

        return $query->getArrayResult();
    }

    public function getNonDeletedArray(): array
    {
        $query = $this
            ->getEntityManager()
            ->createQuery('SELECT o FROM OPG\Digideps\Backend\Entity\Organisation o WHERE o.deletedAt IS NULL');

        return $query->getArrayResult();
    }

    public function getOrgIdAndNames(): array
    {
        $filter = $this->getEntityManager()->getFilters()->getFilter('softdeleteable');
        $filter->disableForEntity(Organisation::class);

        $query = $this
            ->getEntityManager()
            ->createQuery('SELECT o.id, o.name FROM OPG\Digideps\Backend\Entity\Organisation o');

        return $query->getArrayResult();
    }

    public function findArrayById(int $id): ?array
    {
        $query = $this
            ->getEntityManager()
            ->createQuery('SELECT o, u FROM OPG\Digideps\Backend\Entity\Organisation o LEFT JOIN o.users u WHERE o.id = ?1')
            ->setParameter(1, $id);

        $result = $query->getArrayResult();

        return count($result) === 0 ? null : $result[0];
    }

    /**
     * @return array{organisation: Organisation, totalClientCount: int, totalUserCount: int}|null
     */
    public function findWithCounts(int $id): ?array
    {
        /** @var ?array $result */
        $result = $this->getEntityManager()->createQuery(
            "SELECT o,
                (SELECT COUNT(DISTINCT c.id)
                    FROM OPG\Digideps\Backend\Entity\Deputy d
                    JOIN d.courtOrderDeputyRelationships cod
                    JOIN cod.courtOrder co
                    JOIN co.client c
                    WHERE d.organisation = o AND cod.isActive = true AND co.status = 'ACTIVE'
                ) AS totalClientCount,
                (SELECT COUNT(u.id)
                    FROM OPG\Digideps\Backend\Entity\Organisation userOrganisation
                    JOIN userOrganisation.users u
                    WHERE userOrganisation = o
                ) AS totalUserCount
                FROM OPG\Digideps\Backend\Entity\Organisation o
                WHERE o.id = :id"
        )->setParameter('id', $id)->getOneOrNullResult();

        if ($result === null) {
            return null;
        }

        /** @var Organisation $org */
        $org = $result[0];

        /** @var int $totalClientCount */
        $totalClientCount = $result['totalClientCount'];

        /** @var int $totalUserCount */
        $totalUserCount = $result['totalUserCount'];

        return [
            'organisation' => $org,
            'totalClientCount' => $totalClientCount,
            'totalUserCount' => $totalUserCount,
        ];
    }

    public function hasActiveEntities(int $id): bool
    {
        $query = $this
            ->getEntityManager()
            ->createQuery(
                'SELECT o, u FROM OPG\Digideps\Backend\Entity\Organisation o
                INNER JOIN o.users u
                WHERE o.id = ?1'
            )
            ->setParameter(1, $id);

        $result = $query->getArrayResult();

        if (count($result) > 0) {
            return true;
        }

        $query = $this->getEntityManager()
            ->createQuery(
                "SELECT DISTINCT c.id
                FROM OPG\Digideps\Backend\Entity\Organisation o
                INNER JOIN o.deputies d
                INNER JOIN d.courtOrderDeputyRelationships cod
                INNER JOIN cod.courtOrder co
                INNER JOIN co.client c
                WHERE o.id = ?1
                AND cod.isActive = true
                AND co.status = 'ACTIVE'
                AND c.archivedAt IS NULL"
            )
            ->setParameter(1, $id)
            ->setMaxResults(1);

        return !empty($query->getArrayResult());
    }

    public function findByEmailIdentifier(string $email): ?Organisation
    {
        $filter = $this->getEntityManager()->getFilters()->getFilter('softdeleteable');
        $filter->disableForEntity(Organisation::class);

        $email = strtolower($email);
        $queryString = 'SELECT o FROM OPG\Digideps\Backend\Entity\Organisation o WHERE o.emailIdentifier = ?1';
        $queryParams = [1 => $email];

        if (false !== ($atSymbolPosition = strpos($email, '@'))) {
            $domain = substr($email, $atSymbolPosition + 1);
            $queryString .= ' OR o.emailIdentifier = ?2';
            $queryParams[2] = $domain;
        }

        $query = $this
            ->getEntityManager()
            ->createQuery($queryString)
            ->setParameters($queryParams);

        $result = $query->getResult();

        return count($result) === 0 ? null : $result[0];
    }
}
