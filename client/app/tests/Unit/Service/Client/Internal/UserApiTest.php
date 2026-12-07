<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Frontend\Unit\Service\Client\Internal;

use OPG\Digideps\Frontend\Entity\User;
use OPG\Digideps\Frontend\Event\UserDeletedEvent;
use OPG\Digideps\Frontend\Event\UserUpdatedEvent;
use OPG\Digideps\Frontend\EventDispatcher\ObservableEventDispatcher;
use OPG\Digideps\Frontend\Service\Client\Internal\UserApi;
use OPG\Digideps\Frontend\Service\Client\RestClient;
use OPG\Digideps\Frontend\TestHelpers\UserHelpers;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

class UserApiTest extends TestCase
{
    private RestClient&MockObject $restClient;
    private TokenStorageInterface&MockObject $tokenStorage;
    private ObservableEventDispatcher&MockObject $eventDispatcher;
    private UserApi $sut;

    public function setUp(): void
    {
        $this->restClient = self::createMock(RestClient::class);
        $this->tokenStorage = self::createMock(TokenStorageInterface::class);
        $this->eventDispatcher = self::createMock(ObservableEventDispatcher::class);

        $this->sut = new UserApi(
            $this->restClient,
            $this->tokenStorage,
            $this->eventDispatcher
        );
    }

    public function testUpdate(): void
    {
        $preUpdateUser = UserHelpers::createUser();
        $postUpdateUser = UserHelpers::createUser();
        $currentUser = UserHelpers::createUser();
        $trigger = 'SOME_TRIGGER';
        $jmsGroups = ['group1'];

        $this->restClient->expects(self::once())
            ->method('put')
            ->with(sprintf('user/%d', $preUpdateUser->getId()), $postUpdateUser, $jmsGroups);

        $usernamePasswordToken = new UsernamePasswordToken($currentUser, 'firewall', $currentUser->getRoles());
        $this->tokenStorage->expects(self::once())->method('getToken')->willReturn($usernamePasswordToken);

        $userUpdatedEvent = new UserUpdatedEvent($preUpdateUser, $postUpdateUser, $currentUser, $trigger);
        $this->eventDispatcher->expects(self::once())->method('dispatch')->with($userUpdatedEvent, 'user.updated');

        $this->sut->update($preUpdateUser, $postUpdateUser, $trigger, $jmsGroups);
    }

    public function testDelete(): void
    {
        $userToDelete = UserHelpers::createUser();
        $deletedBy = UserHelpers::createUser();
        $trigger = 'SOME_TRIGGER';

        $this->restClient->delete(sprintf('user/%s', $userToDelete->getId()));

        $usernamePasswordToken = new UsernamePasswordToken($deletedBy, 'firewall', $deletedBy->getRoles());
        $this->tokenStorage->expects(self::once())->method('getToken')->willReturn($usernamePasswordToken);

        $userUpdatedEvent = new UserDeletedEvent($userToDelete, $deletedBy, $trigger);
        $this->eventDispatcher->expects(self::once())->method('dispatch')->with($userUpdatedEvent, 'user.deleted');

        $this->sut->delete($userToDelete, $trigger);
    }

    public function testGetByEmail(): void
    {
        $existingUser = UserHelpers::createUser();

        $this->restClient->expects(self::once())
            ->method('get')
            ->with(sprintf('user/get-one-by/email/%s', $existingUser->getEmail()), User::class, [])
            ->willReturn($existingUser);

        $returnedUser = $this->sut->getByEmail($existingUser->getEmail());

        self::assertEquals($existingUser, $returnedUser);
    }
}
