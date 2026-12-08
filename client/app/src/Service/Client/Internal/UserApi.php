<?php

declare(strict_types=1);

namespace OPG\Digideps\Frontend\Service\Client\Internal;

use OPG\Digideps\Frontend\Entity\User;
use OPG\Digideps\Frontend\Event\UserDeletedEvent;
use OPG\Digideps\Frontend\Event\UserUpdatedEvent;
use OPG\Digideps\Frontend\EventDispatcher\ObservableEventDispatcher;
use OPG\Digideps\Frontend\Service\Client\RestClientInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

class UserApi
{
    private const string GET_USER_BY_EMAIL_ENDPOINT = 'user/get-one-by/email/%s';
    private const string GET_USER_BY_EMAIL_ORG_ADMINS_ENDPOINT = 'user/get-team-names-by-email/%s';
    private const string USER_BY_ID_ENDPOINT = 'user/%s';

    public function __construct(
        private readonly RestClientInterface $restClient,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly ObservableEventDispatcher $eventDispatcher,
    ) {
    }

    public function get(int $id, array $jmsGroups = []): ?User
    {
        return $this->restClient->get(
            sprintf(self::USER_BY_ID_ENDPOINT, $id),
            User::class,
            $jmsGroups
        );
    }

    public function getByEmail(string $email, array $jmsGroups = []): ?User
    {
        return $this->restClient->get(
            sprintf(self::GET_USER_BY_EMAIL_ENDPOINT, $email),
            User::class,
            $jmsGroups
        );
    }

    public function getByEmailOrgAdmins(string $email, array $jmsGroups = []): ?User
    {
        return $this->restClient->get(
            sprintf(self::GET_USER_BY_EMAIL_ORG_ADMINS_ENDPOINT, $email),
            User::class,
            $jmsGroups
        );
    }

    public function getUserWithData(array $jmsGroups = []): ?User
    {
        $jmsGroups[] = 'user';
        $jmsGroups = array_unique($jmsGroups);
        sort($jmsGroups);

        /** @var User $user */
        $user = $this->tokenStorage->getToken()->getUser();

        return $this->restClient->get(
            sprintf(self::USER_BY_ID_ENDPOINT, $user->getId()),
            User::class,
            $jmsGroups
        );
    }

    public function update(User $preUpdateUser, User $postUpdateUser, string $trigger, array $jmsGroups = []): void
    {
        $userIdArray = $this->restClient->put(
            sprintf(self::USER_BY_ID_ENDPOINT, $preUpdateUser->getId()),
            $postUpdateUser,
            $jmsGroups
        );

        /** @var User $user */
        $user = $this->tokenStorage->getToken()->getUser();

        $userUpdatedEvent = new UserUpdatedEvent(
            $preUpdateUser,
            $postUpdateUser,
            $user,
            $trigger
        );

        $this->eventDispatcher->dispatch($userUpdatedEvent, UserUpdatedEvent::NAME);
    }

    public function delete(User $userToDelete, string $trigger): void
    {
        $this->restClient->delete(sprintf(self::USER_BY_ID_ENDPOINT, $userToDelete->getId()));

        /** @var User $deletedBy */
        $deletedBy = $this->tokenStorage->getToken()->getUser();

        $userDeletedEvent = new UserDeletedEvent($userToDelete, $deletedBy, $trigger);
        $this->eventDispatcher->dispatch($userDeletedEvent, UserDeletedEvent::NAME);
    }
}
