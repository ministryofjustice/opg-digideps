<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Account;

use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\EntityManagerInterface;
use OPG\Digideps\Backend\Entity\Deputy;
use OPG\Digideps\Backend\Entity\Organisation;
use OPG\Digideps\Backend\Entity\User;
use OPG\Digideps\Common\Account\AcceptRequest;
use OPG\Digideps\Common\Account\AcceptResponse;
use OPG\Digideps\Common\Account\AccountError;
use OPG\Digideps\Common\Account\AccountRequest;
use OPG\Digideps\Common\Account\AccountResponse;
use OPG\Digideps\Common\Account\Creation\AdminCreationRequest;
use OPG\Digideps\Common\Account\Creation\DeputyCreationRequest;
use OPG\Digideps\Common\Account\Creation\PaCreationRequest;
use OPG\Digideps\Common\Account\Creation\ProCreationRequest;
use OPG\Digideps\Common\Account\Email;
use OPG\Digideps\Common\Account\ResetRequest;
use OPG\Digideps\Common\Account\Role\DeputyRole;
use OPG\Digideps\Common\Deputy\DeputyType;

final readonly class AccountService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private AccountMailService $mailService,
    ) {
    }

    public function requestAccount(AccountRequest $request): AccountResponse|AccountError
    {
        $deputy = $this->findDeputyByRequest($request);
        if ($deputy instanceof AccountError) {
            return $deputy;
        }

        $user = $this->getUserFromDeputy($deputy);
        if ($user->getPassword() !== null) {
            return AccountError::AccountTaken;
        }
        $existingUser = $this->getUserFromEmail($request->deputyEmail);
        if ($existingUser !== null && $existingUser->getId() !== $user->getId()) {
            return AccountError::AccountTaken;
        }

        $user->setEmail($request->deputyEmail->value);
        $this->entityManager->persist($user);
        $this->entityManager->flush();
        if ($deputy->getOrganisation() !== null) {
            $organisation = $deputy->getOrganisation();
            $organisation->addUser($user);
            $user->addOrganisation($organisation);
            $this->entityManager->persist($user);
            $this->entityManager->persist($organisation);
            $this->entityManager->flush();
        }

        return $this->mailService->sendActivateAccountEmail($user) ? new AccountResponse($request->deputyEmail) : AccountError::EmailError;
    }

    public function requestPasswordReset(ResetRequest $request): AccountResponse|AccountError
    {
        $user = $this->getUserFromEmail($request->userEmail);
        if ($user === null) {
            return AccountError::UnknownEmail;
        }
        return $this->mailService->sendResetAccountEmail($user) ? new AccountResponse($request->userEmail) : AccountError::EmailError;
    }

    public function acceptTerms(AcceptRequest $request): AcceptResponse|AccountError
    {
        $user = $this->entityManager->find(User::class, $request->userId);
        if ($user === null) {
            return AccountError::UnknownUser;
        }
        $user->setAgreeTermsUse(true);
        $this->entityManager->persist($user);
        $this->entityManager->flush();
        return new AcceptResponse();
    }

    public function createAdminAccount(AdminCreationRequest $request): AccountResponse|AccountError
    {
        $existingUser = $this->getUserFromEmail($request->email);
        if ($existingUser !== null) {
            return AccountError::AccountTaken;
        }

        $user = new User(
            $request->firstName->value,
            $request->lastName->value,
            $request->email->value
        )
            ->setRoleName($request->role->value);

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $this->mailService->sendCreateAccountEmail($user) ? new AccountResponse($request->email) : AccountError::EmailError;
    }

    public function createDeputyAccount(DeputyCreationRequest $request): AccountResponse|AccountError
    {
        if ($request->role === DeputyRole::LayDeputy) {
            return AccountError::NetworkError; //Should not be called currently
        }
        $existingUser = $this->getUserFromEmail($request->email);
        if ($existingUser !== null) {
            return AccountError::AccountTaken;
        }

        $user = new User(
            $request->firstName->value,
            $request->lastName->value,
            $request->email->value
        )
            ->setRoleName($request->role->value);

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $this->mailService->sendCreateAccountEmail($user) ? new AccountResponse($request->email) : AccountError::EmailError;
    }

    public function createTeamAccount(PaCreationRequest|ProCreationRequest $request): AccountResponse|AccountError
    {
        $existingUser = $this->getUserFromEmail($request->email);
        if ($existingUser !== null) {
            return AccountError::AccountTaken;
        }

        $user = new User(
            $request->firstName->value,
            $request->lastName->value,
            $request->email->value
        )
            ->setRoleName($request->role->value)
            ->setPhoneMain($request->phoneNumber?->value)
            ->setJobTitle($request->jobTitle?->value);

        if ($request->organisationId !== null) {
            $organisation = $this->entityManager->find(Organisation::class, $request->organisationId);
            if ($organisation !== null) {
                $user->addOrganisation($organisation);
                $organisation->addUser($user);
                $this->entityManager->persist($organisation);
            }
        }

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $this->mailService->sendCreateAccountEmail($user) ? new AccountResponse($request->email) : AccountError::EmailError;
    }

    private function getUserFromDeputy(Deputy $deputy): User
    {
        $user = $deputy->getUser();
        if ($user !== null) {
            return $user;
        }

        $user = new User(
            $deputy->getFirstname(),
            $deputy->getLastname(),
            $deputy->getEmail1(),
        );
        $user->setRegistrationRoute(User::ACCOUNT_REQUEST);
        $user->setRoleName(match ($deputy->getDeputyType()) {
            DeputyType::LAY => User::ROLE_LAY_DEPUTY,
            DeputyType::PRO => User::ROLE_PROF_NAMED,
            DeputyType::PA => User::ROLE_PA_NAMED,
        });
        $user->setDeputyUid($deputy->getDeputyUid());
        $deputy->setUser($user);
        $user->setDeputy($deputy);

        if ($deputy->getOrganisation() !== null) {
            $user->getOrganisations()->add($deputy->getOrganisation());
            $deputy->getOrganisation()->addUser($user);
        }
        $user->setAddress1($deputy->getAddress1());
        $user->setAddress2($deputy->getAddress2());
        $user->setAddress3($deputy->getAddress3());
        $user->setAddress4($deputy->getAddress4());
        $user->setAddress5($deputy->getAddress5());
        $user->setAddressPostcode($deputy->getAddressPostcode());
        $user->setPhoneMain($deputy->getPhoneMain());
        $user->setPhoneAlternative($deputy->getPhoneAlternative());

        //Todo Remove asap
        foreach ($deputy->getClients() as $client) {
            $user->addClient($client);
        }

        return $user;
    }

    public function findDeputyByRequest(AccountRequest $request): Deputy|AccountError
    {
        $string = Type::getType('string');
        $deputyIds = $this->entityManager->getConnection()->executeQuery("
            SELECT DISTINCT d.id
            FROM deputy d
            JOIN court_order_deputy cod
                ON cod.deputy_id = d.id
                AND cod.is_active
            JOIN court_order co
                ON cod.court_order_id = co.id
                AND co.status = 'ACTIVE'
            JOIN client c
                ON co.client_id = c.id
            WHERE
                c.case_number = ?
                AND c.lastname = ?
                AND d.firstname = ?
                AND d.lastname = ?
                AND d.address_postcode = ?
        ", [
            strlen($request->caseNumber->value) === 10 ? substr($request->caseNumber->value, 0, 8) : $request->caseNumber->value,
            $request->clientLastName,
            $request->deputyFirstName,
            $request->deputyLastName,
            $request->deputyPostCode,
        ], [
            $string,
            $string,
            $string,
            $string,
            $string
        ])->fetchFirstColumn();

        if (count($deputyIds) === 1) {
            return $this->entityManager->find(Deputy::class, $deputyIds[0]) ?? AccountError::MatchingError;
        } else {
            return AccountError::MatchingError;
        }
    }

    private function getUserFromEmail(Email $email): ?User
    {
        return $this->entityManager->getRepository(User::class)->findOneBy(['email' => strtolower($email->value)]);
    }
}
