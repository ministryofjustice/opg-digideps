<?php

namespace OPG\Digideps\Backend\Security;

use OPG\Digideps\Backend\Entity\Client;
use OPG\Digideps\Backend\Entity\Deputy;
use OPG\Digideps\Backend\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, Client>
 */
class ClientVoter extends Voter
{
    public const string VIEW = 'view';
    public const string EDIT = 'edit';
    public const string DELETE = 'delete';

    public function __construct(private readonly Security $security)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::EDIT, self::DELETE]) && $subject instanceof Client;
    }

    /**
     * @param Client $subject
     */
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User) {
            // the user must be logged in; if not, deny access
            return false;
        }

        return match ($attribute) {
            self::VIEW, self::EDIT => $this->canManage($subject, $user),
            self::DELETE => $this->canDelete($user),
            default => throw new \LogicException('This code should not be reached!'),
        };
    }

    private function canManage(Client $client, User $user): bool
    {
        if ($this->security->isGranted('ROLE_ADMIN')) {
            return true;
        }

        foreach ($client->getActiveCourtOrders() as $courtOrder) {
            if (array_any($courtOrder->getActiveDeputies(), fn ($deputy) => $this->isDeputy($user, $deputy) || $this->isColleague($user, $deputy))) {
                return true;
            }
        }

        return false;
    }

    private function isDeputy(User $user, Deputy $deputy): bool
    {
        return $deputy->getUser()?->getId() === $user->getId();
    }

    private function isColleague(User $user, Deputy $deputy): bool
    {
        $members = $deputy->getOrganisation()?->getUsers()?->toArray() ?? [];
        return array_any($members, fn (User $member): bool => $member->getId() === $user->getId());
    }

    private function canDelete(User $user): bool
    {
        if ($user->isAdminManager() || $user->isSuperAdmin()) {
            return true;
        }

        return false;
    }
}
