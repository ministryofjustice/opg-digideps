<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Backend\Integration\Security;

use OPG\Digideps\Backend\Entity\Client;
use OPG\Digideps\Backend\Entity\User;
use OPG\Digideps\Backend\Fixture\Scenario;
use OPG\Digideps\Backend\Security\ClientVoter;
use OPG\Digideps\Backend\TestHelpers\ClientTestHelper;
use OPG\Digideps\Backend\TestHelpers\UserTestHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Tests\OPG\Digideps\Backend\Integration\ApiIntegrationTestCase;

class ClientVoterTest extends ApiIntegrationTestCase
{
    public function testDeniesAccessToUnauthenticatedUsers(): void
    {
        $client = new Client(random_int(1000000, 9999999) . 't');
        $security = $this->createStub(Security::class);
        $voter = new ClientVoter($security);
        $token = $this->createMock(TokenInterface::class);
        $token->expects($this->atLeastOnce())->method('getUser')->willReturn(null);

        $vote = $voter->vote($token, $client, [ClientVoter::VIEW, ClientVoter::EDIT]);
        $this->assertSame(ClientVoter::ACCESS_DENIED, $vote);
    }

    public function testGrantsAccessToAdminUsers(): void
    {
        $user = new User('', '', '');
        $user->setRoleName(User::ROLE_ADMIN);
        $client = new Client(random_int(1000000, 9999999) . 't');
        $token = $this->createMock(TokenInterface::class);
        $token->expects($this->atLeastOnce())->method('getUser')->willReturn($user);
        $security = $this->getMockBuilder(Security::class)->disableOriginalConstructor()->getMock();
        $security->expects($this->once())->method('isGranted')->with(User::ROLE_ADMIN)->willReturn(true);
        $voter = new ClientVoter($security);

        $vote = $voter->vote($token, $client, [ClientVoter::VIEW, ClientVoter::EDIT]);
        $this->assertSame(ClientVoter::ACCESS_GRANTED, $vote);
    }

    public function testGrantsAccessToLayUsersIfClientBelongsToThem(): void
    {
        ['client' => $client, 'persons' => ['users' => ['lay1' => $user]]] = self::$fixtureService->instantiateScenario(Scenario::newSimpleLayScenario());

        $token = $this->createMock(TokenInterface::class);
        $token->expects($this->atLeastOnce())->method('getUser')->willReturn($user);
        $security = $this->createStub(Security::class);
        $voter = new ClientVoter($security);
        $vote = $voter->vote($token, $client, [ClientVoter::VIEW, ClientVoter::EDIT]);
        $this->assertSame(ClientVoter::ACCESS_GRANTED, $vote);
    }

    public function testDeniesAccessToLayUsersIfClientDoesNotBelongToThem(): void
    {
        ['client' => $client] = self::$fixtureService->instantiateScenario(Scenario::newSimpleLayScenario());
        ['persons' => ['users' => ['lay1' => $user]]] = self::$fixtureService->instantiateScenario(Scenario::newSimpleLayScenario());

        $token = $this->createMock(TokenInterface::class);
        $token->expects($this->atLeastOnce())->method('getUser')->willReturn($user);
        $security = $this->createStub(Security::class);
        $voter = new ClientVoter($security);
        $vote = $voter->vote($token, $client, [ClientVoter::VIEW, ClientVoter::EDIT]);
        $this->assertSame(ClientVoter::ACCESS_DENIED, $vote);
    }

    public function testGrantsAccessToNonLayUsersIfClientBelongsToUsersActivatedOrganisation(): void
    {
        ['client' => $client, 'persons' => ['users' => ['admin1' => $user]]] = self::$fixtureService->instantiateScenario(Scenario::newSimpleAdminProScenario());

        $token = $this->createMock(TokenInterface::class);
        $token->expects($this->atLeastOnce())->method('getUser')->willReturn($user);
        $security = $this->createStub(Security::class);
        $voter = new ClientVoter($security);
        $vote = $voter->vote($token, $client, [ClientVoter::VIEW, ClientVoter::EDIT]);
        $this->assertSame(ClientVoter::ACCESS_GRANTED, $vote);
    }

    public function testDeniesAccessToNonLayUsersIfClientBelongsToADifferentActivatedOrganisation()
    {
        ['client' => $client] = self::$fixtureService->instantiateScenario(Scenario::newSimpleAdminProScenario());
        ['persons' => ['users' => ['admin1' => $user]]] = self::$fixtureService->instantiateScenario(Scenario::newSimpleAdminProScenario());

        $token = $this->createMock(TokenInterface::class);
        $token->expects($this->atLeastOnce())->method('getUser')->willReturn($user);
        $security = $this->createStub(Security::class);
        $voter = new ClientVoter($security);
        $vote = $voter->vote($token, $client, [ClientVoter::VIEW, ClientVoter::EDIT]);
        $this->assertSame(ClientVoter::ACCESS_DENIED, $vote);
    }

    public static function deleteClientProvider(): array
    {
        $userTestHelper = UserTestHelper::create();
        $clientTestHelp = ClientTestHelper::create();

        self::bootKernel();
        $em = static::getContainer()->get('em');

        $client = $clientTestHelp->generateClient($em);
        $em->persist($client);
        $em->flush();

        $lay = $userTestHelper->createAndPersistUser($em, $client);

        $admin = $userTestHelper->createAndPersistUser($em, null, User::ROLE_ADMIN);
        $superAdmin = $userTestHelper->createAndPersistUser($em, null, User::ROLE_SUPER_ADMIN);
        $adminManager = $userTestHelper->createAndPersistUser($em, null, User::ROLE_ADMIN_MANAGER);

        $pa = $userTestHelper->createAndPersistUser($em, null, User::ROLE_PA);
        $paNamed = $userTestHelper->createAndPersistUser($em, null, User::ROLE_PA_NAMED);
        $paAdmin = $userTestHelper->createAndPersistUser($em, null, User::ROLE_PA_ADMIN);
        $paTeamMember = $userTestHelper->createAndPersistUser($em, null, User::ROLE_PA_TEAM_MEMBER);

        $prof = $userTestHelper->createAndPersistUser($em, null, User::ROLE_PROF);
        $profNamed = $userTestHelper->createAndPersistUser($em, null, User::ROLE_PROF_NAMED);
        $profAdmin = $userTestHelper->createAndPersistUser($em, null, User::ROLE_PROF_ADMIN);
        $profTeamMember = $userTestHelper->createAndPersistUser($em, null, User::ROLE_PROF_TEAM_MEMBER);

        return [
            'Lay Deputy deletes Client' => [$lay, $client, -1],
            'PA Deputy deletes Client' => [$pa, $client, -1],
            'PA Team Member deletes Client' => [$paTeamMember, $client, -1],
            'PA Named Deputy deletes Client' => [$paNamed, $client, -1],
            'PA Admin Deputy deletes Client' => [$paAdmin, $client, -1],
            'Prof Deputy deletes Client' => [$prof, $client, -1],
            'Prof Team Member deletes Client' => [$profTeamMember, $client, -1],
            'Prof Named Deputy deletes Client' => [$profNamed, $client, -1],
            'Prof Admin Deputy deletes Client' => [$profAdmin, $client, -1],
            'Admin deletes Client' => [$admin, $client, -1],
            'Admin Manager deletes Client' => [$adminManager, $client, 1],
            'Super Admin deletes Client' => [$superAdmin, $client, 1],
        ];
    }

    #[DataProvider('deleteClientProvider')]
    public function testDetermineDeletePermission(User $user, Client $client, int $expectedPermission): void
    {
        $security = self::createStub(Security::class);

        $sut = new ClientVoter($security);

        $token = new UsernamePasswordToken($user, 'private-firewall');

        self::assertEquals($expectedPermission, $sut->vote($token, $client, [ClientVoter::DELETE]));
    }
}
