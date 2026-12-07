<?php

namespace OPG\Digideps\Frontend\Controller;

use OPG\Digideps\Frontend\Entity\Client;
use OPG\Digideps\Frontend\Entity\User;
use OPG\Digideps\Frontend\Event\RegistrationSucceededEvent;
use OPG\Digideps\Frontend\EventDispatcher\ObservableEventDispatcher;
use OPG\Digideps\Frontend\Form\User\UserDetailsBasicType;
use OPG\Digideps\Frontend\Form\User\UserDetailsFullType;
use OPG\Digideps\Frontend\Form\User\UserDetailsPaType;
use OPG\Digideps\Frontend\Service\Client\Internal\ClientApi;
use OPG\Digideps\Frontend\Service\Client\Internal\UserApi;
use OPG\Digideps\Frontend\Service\Client\RestClient;
use OPG\Digideps\Frontend\Service\Redirector;
use Symfony\Bridge\Twig\Attribute\Template;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class UserController extends AbstractController
{
    public function __construct(
        private readonly RestClient $restClient,
        private readonly UserApi $userApi,
        private readonly ClientApi $clientApi,
        private readonly ObservableEventDispatcher $eventDispatcher,
    ) {
    }

    #[Route(path: '/user/activate/password/send/{token}', name: 'activation_link_send')]
    #[Template('@App/User/activateLinkSend.html.twig')]
    public function activateLinkSendAction(string $token): Response
    {
        $user = $this->restClient->loadUserByToken($token);
        $this->userApi->activate($user->getEmail());

        return $this->redirect($this->generateUrl('activation_link_sent', ['token' => $token]));
    }

    #[Route(path: '/user/activate/password/sent/{token}', name: 'activation_link_sent')]
    #[Template('@App/User/activateLinkSent.html.twig')]
    public function activateLinkSentAction(string $token): array
    {
        return [
            'token' => $token,
            'tokenExpireHours' => User::ACTIVATE_TOKEN_EXPIRE_HOURS,
        ];
    }

    /**
     * Page to edit user details.
     * For:
     * - admin
     * - AD
     * - Lay
     * - PA.
     */
    #[Route(path: '/user/details', name: 'user_details')]
    #[Template('@App/User/details.html.twig')]
    public function detailsAction(Request $request, Redirector $redirector): RedirectResponse|array
    {
        $user = $this->userApi->getUserWithData();

        $client_validated = $this->clientApi->getFirstClient() instanceof Client
            && !$user->isDeputyOrg();

        [$formType, $jmsPutGroups] = match ($user->getRoleName()) {
            User::ROLE_LAY_DEPUTY => [UserDetailsFullType::class, ['user_details_full']],
            User::ROLE_PA_NAMED,
            User::ROLE_PA_ADMIN,
            User::ROLE_PA_TEAM_MEMBER,
            User::ROLE_PROF_NAMED,
            User::ROLE_PROF_ADMIN,
            User::ROLE_PROF_TEAM_MEMBER => [UserDetailsPaType::class, ['user_details_org']],
            default => [UserDetailsBasicType::class, ['user_details_basic']],
        };

        $form = $this->createForm($formType, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array $data */
            $data = $form->getData();

            $this->restClient->put('user/' . $user->getId(), $data, $jmsPutGroups);

            // lay deputies are redirected to adding a client (Step.3)
            if ($user->isLayDeputy()) {
                return $this->redirectToRoute('client_add');
            }

            // this is the final step for Org users so registration has succeeded
            if ($user->isDeputyOrg()) {
                $user->setPreRegisterValidatedDate(new \DateTime());
                $this->eventDispatcher->dispatch(new RegistrationSucceededEvent($user), RegistrationSucceededEvent::DEPUTY);
            }

            $request->getSession()->remove('login-context');

            // all other users go to their homepage (dashboard for PROF/PA), or /admin for Admins
            return $this->redirect($redirector->getHomepageRedirect());
        }

        return [
            'client_validated' => $client_validated,
            'form' => $form->createView(),
            'user' => $user,
        ];
    }

    #[Route(path: '/password-managing/sent', name: 'password_sent')]
    #[Template('@App/User/passwordSent.html.twig')]
    public function passwordSentAction(): array
    {
        return [];
    }
}
