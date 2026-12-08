<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Controller;

use OPG\Digideps\Backend\Account\AccountService;
use OPG\Digideps\Backend\Account\PasswordService;
use OPG\Digideps\Common\Account\AcceptRequest;
use OPG\Digideps\Common\Account\AccountRequest;
use OPG\Digideps\Common\Account\Creation\AdminCreationRequest;
use OPG\Digideps\Common\Account\Creation\DeputyCreationRequest;
use OPG\Digideps\Common\Account\Creation\PaCreationRequest;
use OPG\Digideps\Common\Account\Creation\ProCreationRequest;
use OPG\Digideps\Common\Account\PasswordRequest;
use OPG\Digideps\Common\Account\ResetRequest;
use OPG\Digideps\Common\Account\Role\AdminRole;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class AccountController extends AbstractController
{
    public function __construct(
        private readonly AccountService $accountService,
        private readonly PasswordService $passwordService,
    ) {
    }

    #[Route('/account/request', name: 'account_request', methods: 'POST')]
    public function request(Request $request): JsonResponse
    {
        return new JsonResponse($this->accountService->requestAccount(AccountRequest::jsonDeserialize($request->getContent())));
    }

    #[Route('/account/password/reset', name: 'account_password_reset', methods: 'POST')]
    public function reset(Request $request): JsonResponse
    {
        return new JsonResponse($this->accountService->requestPasswordReset(ResetRequest::jsonDeserialize($request->getContent())));
    }

    #[Route('/account/password/set', name: 'account_password_set', methods: 'POST')]
    public function set(Request $request): JsonResponse
    {
        return new JsonResponse($this->passwordService->setPasswordFromRequest(PasswordRequest::jsonDeserialize($request->getContent())));
    }

    #[Route('/account/accept', name: 'account_accept', methods: 'POST')]
    public function accept(Request $request): JsonResponse
    {
        return new JsonResponse($this->accountService->acceptTerms(AcceptRequest::jsonDeserialize($request->getContent())));
    }

    #[Route('/account/create/admin', name: 'account_create_admin', methods: 'POST')]
    #[IsGranted(AdminRole::ROLE_ADMIN_MANAGER)]
    public function createAdmin(Request $request): JsonResponse
    {
        $creationRequest = AdminCreationRequest::jsonDeserialize($request->getContent());
        if ($creationRequest->role !== AdminRole::CaseWorker && !$this->isGranted(AdminRole::ROLE_SUPER_ADMIN)) {
            throw new AccessDeniedHttpException();
        }
        return new JsonResponse($this->accountService->createAdminAccount($creationRequest));
    }

    #[Route('/account/create/deputy', name: 'account_create_deputy', methods: 'POST')]
    #[IsGranted(AdminRole::ROLE_ADMIN)]
    public function createDeputy(Request $request): JsonResponse
    {
        $creationRequest = DeputyCreationRequest::jsonDeserialize($request->getContent());
        return new JsonResponse($this->accountService->createDeputyAccount($creationRequest));
    }

    #[Route('/account/create/pa', name: 'account_create_pa', methods: 'POST')]
    #[IsGranted(new Expression("is_granted('ROLE_ADMIN') or is_granted('ROLE_PA_ADMIN')"))]
    public function createPa(Request $request): JsonResponse
    {
        $creationRequest = PaCreationRequest::jsonDeserialize($request->getContent());
        return new JsonResponse($this->accountService->createTeamAccount($creationRequest));
    }

    #[Route('/account/create/pro', name: 'account_create_pro', methods: 'POST')]
    #[IsGranted(new Expression("is_granted('ROLE_ADMIN') or is_granted('ROLE_PRO_ADMIN')"))]
    public function createPro(Request $request): JsonResponse
    {
        $creationRequest = ProCreationRequest::jsonDeserialize($request->getContent());
        return new JsonResponse($this->accountService->createTeamAccount($creationRequest));
    }
}
