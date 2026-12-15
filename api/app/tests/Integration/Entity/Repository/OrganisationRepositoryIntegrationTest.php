<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Backend\Integration\Entity\Repository;

use Doctrine\DBAL\Logging\DebugStack;
use Doctrine\ORM\PersistentCollection;
use OPG\Digideps\Backend\Entity\CourtOrderDeputy;
use OPG\Digideps\Backend\Entity\Organisation;
use OPG\Digideps\Backend\Entity\User;
use OPG\Digideps\Backend\Repository\OrganisationRepository;
use OPG\Digideps\Common\CourtOrder\CourtOrderKind;
use OPG\Digideps\Common\CourtOrder\CourtOrderType;
use Tests\OPG\Digideps\Backend\Integration\ApiIntegrationTestCase;
use Tests\OPG\Digideps\Backend\Integration\Fixtures;

class OrganisationRepositoryIntegrationTest extends ApiIntegrationTestCase
{
    private static Fixtures $fixtures;
    private static OrganisationRepository $sut;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        self::$fixtures = new Fixtures(self::$entityManager);

        /** @var OrganisationRepository $sut */
        $sut = self::$entityManager->getRepository(Organisation::class);
        self::$sut = $sut;
    }

    public function tearDown(): void
    {
        self::purgeDatabase();
        parent::tearDown();
    }

    public function testGetAllArray(): void
    {
        self::$fixtures->createOrganisations(5);
        self::$entityManager->flush();

        self::assertCount(5, self::$sut->getAllArray());
    }

    public function testGetNonDeletedArray(): void
    {
        $orgs = self::$fixtures->createOrganisations(5);
        self::$entityManager->flush();

        $orgIds = array_map(fn (Organisation $org) => $org->getId(), $orgs);

        $nonDeletedOrgs = self::$sut->getNonDeletedArray();
        $nonDeletedOrgIds = array_map(fn (array $org) => $org['id'], $nonDeletedOrgs);

        foreach ($orgIds as $orgId) {
            self::assertContains($orgId, $nonDeletedOrgIds);
        }

        // check removing an org
        self::$fixtures->deleteOrganisation($orgs[0]->getId());
        self::$entityManager->flush();

        $orgIdsExceptDeleted = array_diff($orgIds, [$orgs[0]->getId()]);

        $nonDeletedOrgs = self::$sut->getNonDeletedArray();
        $nonDeletedOrgIds = array_map(fn (array $org) => $org['id'], $nonDeletedOrgs);

        foreach ($orgIdsExceptDeleted as $orgId) {
            self::assertContains($orgId, $nonDeletedOrgIds);
        }
    }

    public function testHasActiveEntitiesNoEntitiesInOrgReturnsFalse(): void
    {
        $orgs = self::$fixtures->createOrganisations(1);
        self::$entityManager->flush();

        $result = self::$sut->hasActiveEntities($orgs[0]->getId());
        self::assertFalse($result);
    }

    public function testHasActiveEntitiesSoftDeletedClientInOrgReturnsFalse(): void
    {
        $organisation = self::$fixtures->createOrganisations(1)[0];
        $this->linkClientToOrganisation($organisation, '1212121212', ['setDeletedAt' => new \DateTime('-1 day')]);
        self::$entityManager->flush();

        self::assertFalse(self::$sut->hasActiveEntities($organisation->getId()));
    }

    public function testHasActiveEntitiesArchivedClientInOrgReturnsFalse(): void
    {
        $organisation = self::$fixtures->createOrganisations(1)[0];
        $this->linkClientToOrganisation($organisation, '2323232323', ['setArchivedAt' => new \DateTime()]);
        self::$entityManager->flush();

        self::assertFalse(self::$sut->hasActiveEntities($organisation->getId()));
    }

    public function testHasActiveEntitiesArchivedAndSoftDeletedClientsInOrgReturnsFalse(): void
    {
        $organisation = self::$fixtures->createOrganisations(1)[0];
        $this->linkClientToOrganisation($organisation, '3434343434', ['setArchivedAt' => new \DateTime()]);
        $this->linkClientToOrganisation($organisation, '5656565656', ['setDeletedAt' => new \DateTime('-1 day')]);
        self::$entityManager->flush();

        self::assertFalse(self::$sut->hasActiveEntities($organisation->getId()));
    }

    public function testHasActiveEntitiesClientWithInactiveOrderReturnsFalse(): void
    {
        $organisation = self::$fixtures->createOrganisations(1)[0];
        $this->linkClientToOrganisation($organisation, '78787878', orderStatus: 'INACTIVE');
        self::$entityManager->flush();

        self::assertFalse(self::$sut->hasActiveEntities($organisation->getId()));
    }

    public function testHasActiveEntitiesClientWithInactiveDeputyLinkReturnsFalse(): void
    {
        $organisation = self::$fixtures->createOrganisations(1)[0];
        $this->linkClientToOrganisation($organisation, '89898989', isLinkActive: false);
        self::$entityManager->flush();

        self::assertFalse(self::$sut->hasActiveEntities($organisation->getId()));
    }

    public function testHasActiveEntitiesActiveClientWithoutOrgUsersReturnsTrue(): void
    {
        $organisation = self::$fixtures->createOrganisations(1)[0];
        $this->linkClientToOrganisation($organisation, '9293918239');
        self::$entityManager->flush();

        self::assertCount(0, $organisation->getUsers());
        self::assertTrue(self::$sut->hasActiveEntities($organisation->getId()));
    }

    public function testHasActiveEntitiesActiveClientInAnotherOrgReturnsFalse(): void
    {
        [$organisation, $otherOrganisation] = self::$fixtures->createOrganisations(2);
        $this->linkClientToOrganisation($otherOrganisation, '9999999999');
        self::$entityManager->flush();

        self::assertFalse(self::$sut->hasActiveEntities($organisation->getId()));
    }

    public function testHasActiveEntitiesArchivedAndSoftDeletedClientsAndUserInOrgReturnsTrue(): void
    {
        $organisation = self::$fixtures->createOrganisations(1)[0];
        $organisation->addUser(self::$fixtures->createUser(roleName: User::ROLE_PA));
        $this->linkClientToOrganisation($organisation, '1919191919', ['setArchivedAt' => new \DateTime()]);
        $this->linkClientToOrganisation($organisation, '2828282828', ['setDeletedAt' => new \DateTime('-1 day')]);
        self::$entityManager->flush();

        self::assertTrue(self::$sut->hasActiveEntities($organisation->getId()));
    }

    public function testHasActiveEntitiesUserInOrgReturnsTrue(): void
    {
        $organisation = self::$fixtures->createOrganisations(1)[0];
        $organisation->addUser(self::$fixtures->createUser(roleName: User::ROLE_PA));
        self::$entityManager->flush();

        self::assertTrue(self::$sut->hasActiveEntities($organisation->getId()));
    }

    public function testFindByEmailIdentifier(): void
    {
        $orgs = self::$fixtures->createOrganisations(1);
        self::$entityManager->flush();

        $result = self::$sut->findByEmailIdentifier($orgs[0]->getEmailIdentifier());
        self::assertEquals($orgs[0]->getId(), $result->getId());
    }

    public function testFindWithCountsDoesNotLoadRelationships(): void
    {
        $orgs = self::$fixtures->createOrganisations(2);
        $organisation = $orgs[0];
        $organisation->addUser(self::$fixtures->createUser());
        $organisation->addUser(self::$fixtures->createUser());
        $deputy = self::$fixtures->createDeputy(['setOrganisation' => $organisation]);
        $otherDeputy = self::$fixtures->createDeputy(['setOrganisation' => $organisation]);
        $outsideDeputy = self::$fixtures->createDeputy(['setOrganisation' => $orgs[1]]);
        $client = self::$fixtures->createClient();

        $order = self::$fixtures->createCourtOrder(
            'count-shared',
            CourtOrderType::PFA,
            CourtOrderKind::Single,
            'ACTIVE',
            deputy: $deputy,
            client: $client
        );
        self::$entityManager->persist(new CourtOrderDeputy()
            ->setDeputy($otherDeputy)->setCourtOrder($order)->setIsActive(true));
        self::$fixtures->createCourtOrder(
            'count-duplicate',
            CourtOrderType::HW,
            CourtOrderKind::Single,
            'ACTIVE',
            deputy: $deputy,
            client: $client
        );
        $archivedClient = self::$fixtures->createClient(settersMap: ['setArchivedAt' => new \DateTime()]);
        self::$fixtures->createCourtOrder(
            'count-archived',
            CourtOrderType::PFA,
            CourtOrderKind::Single,
            'ACTIVE',
            deputy: $deputy,
            client: $archivedClient
        );
        self::$fixtures->createCourtOrder(
            'count-inactive-order',
            CourtOrderType::PFA,
            CourtOrderKind::Single,
            'INACTIVE',
            deputy: $deputy
        );
        $inactiveLinkOrder = self::$fixtures->createCourtOrder(
            'count-inactive-link',
            CourtOrderType::PFA,
            CourtOrderKind::Single,
            'ACTIVE'
        );
        self::$entityManager->persist(new CourtOrderDeputy()
            ->setDeputy($deputy)->setCourtOrder($inactiveLinkOrder)->setIsActive(false));
        $deletedClient = self::$fixtures->createClient(settersMap: ['setDeletedAt' => new \DateTime('-1 day')]);
        self::$fixtures->createCourtOrder(
            'count-deleted',
            CourtOrderType::PFA,
            CourtOrderKind::Single,
            'ACTIVE',
            deputy: $deputy,
            client: $deletedClient
        );
        self::$fixtures->createCourtOrder(
            'count-outside',
            CourtOrderType::PFA,
            CourtOrderKind::Single,
            'ACTIVE',
            deputy: $outsideDeputy
        );
        self::$entityManager->flush();
        $id = $organisation->getId();
        self::$entityManager->clear();

        $configuration = self::$entityManager->getConnection()->getConfiguration();
        $previousLogger = $configuration->getSQLLogger();
        $logger = new DebugStack();
        $configuration->setSQLLogger($logger);
        try {
            $result = self::$sut->findWithCounts($id);
        } finally {
            $configuration->setSQLLogger($previousLogger);
        }

        self::assertCount(1, $logger->queries);
        self::assertNotNull($result);
        self::assertSame(2, $result['totalClientCount']);
        self::assertSame(2, $result['totalUserCount']);
        $users = $result['organisation']->getUsers();
        self::assertInstanceOf(PersistentCollection::class, $users);
        self::assertFalse($users->isInitialized());
        $deputies = new \ReflectionProperty(Organisation::class, 'deputies')->getValue($result['organisation']);
        self::assertInstanceOf(PersistentCollection::class, $deputies);
        self::assertFalse($deputies->isInitialized());
    }

    public function testFindWithCountsReturnsZeroForEmptyOrganisation(): void
    {
        $organisation = self::$fixtures->createOrganisations(1)[0];
        self::$entityManager->flush();

        $result = self::$sut->findWithCounts($organisation->getId());

        self::assertNotNull($result);
        self::assertSame(0, $result['totalClientCount']);
        self::assertSame(0, $result['totalUserCount']);
    }

    public function testFindWithCountsReturnsNullForMissingOrganisation(): void
    {
        self::assertNull(self::$sut->findWithCounts(0));
    }

    public function testFindWithCountsReturnsNullForDeletedOrganisation(): void
    {
        $organisation = self::$fixtures->createOrganisations(1)[0];
        $organisation->setDeletedAt(new \DateTime('-1 day'));
        $orgId = $organisation->getId();
        self::$entityManager->persist($organisation);
        self::$entityManager->flush();
        self::$entityManager->clear();

        self::assertNull(self::$sut->findWithCounts($orgId));
    }

    private function linkClientToOrganisation(
        Organisation $organisation,
        string $orderUid,
        array $clientSetters = [],
        string $orderStatus = 'ACTIVE',
        bool $isLinkActive = true,
    ): void {
        $deputy = self::$fixtures->createDeputy(['setOrganisation' => $organisation]);
        $client = self::$fixtures->createClient(settersMap: $clientSetters);
        $order = self::$fixtures->createCourtOrder(
            $orderUid,
            CourtOrderType::PFA,
            CourtOrderKind::Single,
            $orderStatus,
            client: $client,
        );
        self::$entityManager->persist(new CourtOrderDeputy()
            ->setDeputy($deputy)
            ->setCourtOrder($order)
            ->setIsActive($isLinkActive));
    }
}
