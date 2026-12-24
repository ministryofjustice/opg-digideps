<?php

namespace OPG\Digideps\Frontend\Form\Traits;

use OPG\Digideps\Frontend\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

trait TokenStorageTrait
{
    /**
     * @var TokenStorageInterface
     */
    private $tokenStorage;

    /**
     * @return TokenStorageInterface
     */
    public function getTokenStorage()
    {
        return $this->tokenStorage;
    }

    public function setTokenStorage(TokenStorageInterface $tokenStorage)
    {
        $this->tokenStorage = $tokenStorage;
    }

    /**
     * @return User
     */
    public function getLoggedUser()
    {
        return $this->getTokenStorage()->getToken()->getUser();
    }

    /**
     * @return string
     */
    public function getLoggedUserEmail()
    {
        return ($this->getLoggedUser() instanceof User) ? $this->getLoggedUser()->getEmail() : null;
    }
}
