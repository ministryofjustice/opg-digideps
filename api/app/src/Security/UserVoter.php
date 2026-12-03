<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Security;

use OPG\Digideps\Backend\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, User>
 */
class UserVoter extends Voter
{
    public const string DELETE_USER = 'delete-user';
    public const string EDIT_USER = 'edit-user';
    public const string ADD_USER = 'add-user';

    /**
     * Does this voter support the attribute?
     */
    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof User && in_array($attribute, [self::DELETE_USER, self::EDIT_USER, self::ADD_USER]);
    }

    /**
     * Vote on whether to grant attribute permission on subject.
     */
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $loggedInUser = $token->getUser();
        if (!$loggedInUser instanceof User) {
            // the loggedUSer must be logged in; if not, deny access
            return false;
        }

        return match ($attribute) {
            self::ADD_USER, self::EDIT_USER => $this->determineAddEditPermission($loggedInUser, $subject),
            self::DELETE_USER => $this->determineDeletePermission($loggedInUser, $subject),
            default => false,
        };

    }

    /**
     * Determine whether logged in user can delete a subject user.
     *
     * Ensure any changes are mirrored in API/Client version of this class.
     */
    private function determineDeletePermission(User $deletor, User $deletee): bool
    {
        if ($deletor->getId() === $deletee->getId()) {
            return false;
        }

        return match ($deletor->getRoleName()) {
            User::ROLE_PA_NAMED, User::ROLE_PA_ADMIN => $this->paNamedAdminDeletePermissions($deletee),
            User::ROLE_PROF_NAMED, User::ROLE_PROF_ADMIN => $this->profNamedAdminDeletePermissions($deletee),
            User::ROLE_ADMIN_MANAGER => $this->adminManagerDeletePermissions($deletee),
            User::ROLE_SUPER_ADMIN => true,
            default => false,
        };
    }

    private function paNamedAdminDeletePermissions(User $deletee): bool
    {
        return match ($deletee->getRoleName()) {
            User::ROLE_PA_TEAM_MEMBER, User::ROLE_PA_ADMIN, User::ROLE_PA_NAMED => true,
            default => false,
        };
    }

    private function profNamedAdminDeletePermissions(User $deletee): bool
    {
        return match ($deletee->getRoleName()) {
            User::ROLE_PROF_TEAM_MEMBER, User::ROLE_PROF_ADMIN, User::ROLE_PROF_NAMED => true,
            default => false,
        };
    }

    private function adminManagerDeletePermissions(User $deletee): bool
    {
        if ($deletee->isAdminManager() || $deletee->isAdmin()) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether logged in user can edit a subject user.
     *
     * Ensure any changes are mirrored in API/Client version of this class.
     */
    private function determineAddEditPermission(User $editor, User $editee): bool
    {
        if ($editor->getId() === $editee->getId()) {
            return true;
        }

        switch ($editor->getRoleName()) {
            case User::ROLE_SUPER_ADMIN:
                return true;
            case User::ROLE_ADMIN:
            case User::ROLE_ADMIN_MANAGER:
                if ($editee->isSuperAdmin() || $editee->isAdminManager()) {
                    return false;
                }

                return true;
            case User::ROLE_PA:
            case User::ROLE_PA_NAMED:
                if (
                    $editee->hasAdminRole()
                    || $editee->isLayDeputy()
                    || $editee->isProfDeputy()
                ) {
                    return false;
                }

                return true;
            case User::ROLE_PROF:
            case User::ROLE_PROF_NAMED:
                if (
                    $editee->hasAdminRole()
                    || $editee->isLayDeputy()
                    || $editee->isPaDeputy()
                ) {
                    return false;
                }

                return true;
            case User::ROLE_PA_ADMIN:
                if (
                    $editee->hasAdminRole()
                    || $editee->isLayDeputy()
                    || $editee->isPaNamedDeputy()
                    || $editee->isPaTopRole()
                    || $editee->isProfDeputy()
                ) {
                    return false;
                }

                return true;
            case User::ROLE_PROF_ADMIN:
                if (
                    $editee->hasAdminRole()
                    || $editee->isLayDeputy()
                    || $editee->isProfNamedDeputy()
                    || $editee->isProfTopRole()
                    || $editee->isPaDeputy()
                ) {
                    return false;
                }

                return true;
            default:
                return false;
        }
    }
}
