<?php

namespace OPG\Digideps\Frontend\Controller;

use OPG\Digideps\Frontend\Entity\User;
use OPG\Digideps\Frontend\Form\ChangeEmailType;
use OPG\Digideps\Frontend\Form\ChangePasswordType;
use OPG\Digideps\Frontend\Form\Settings\ProfileType;
use OPG\Digideps\Frontend\Form\User\UserDetailsBasicType;
use OPG\Digideps\Frontend\Service\Audit\AuditEvents;
use OPG\Digideps\Frontend\Service\Client\Internal\UserApi;
use OPG\Digideps\Frontend\Service\Client\RestClient;
use OPG\Digideps\Frontend\Service\Redirector;
use Symfony\Bridge\Twig\Attribute\Template;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

class SettingsController extends AbstractController
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly UserApi $userApi,
        private readonly RestClient $restClient,
    ) {
    }

    #[Route(path: '/deputyship-details', name: 'account_settings')]
    #[Route(path: '/org/settings', name: 'org_settings')]
    #[Template('@App/Settings/index.html.twig')]
    public function indexAction(Redirector $redirector): array|RedirectResponse
    {
        if ($this->getUser()?->isDeputyOrg()) {
            /**
             * @var User $user
             */
            $user = $this->userApi->getUserWithData(['user-organisations', 'organisation']);

            return [
                'hasOrganisations' => count($user->getOrganisations()),
            ];
        }

        // redirect if user has missing details or is on wrong page
        /**
         * @var User $user
         */
        $user = $this->userApi->getUserWithData();
        if ($route = $redirector->getCorrectRouteIfDifferent($user, 'account_settings')) {
            return $this->redirectToRoute($route);
        }

        return [];
    }

    #[Route(path: '/deputyship-details/your-details/change-password', name: 'user_password_edit')]
    #[Route(path: '/org/settings/your-details/change-password', name: 'org_profile_password_edit')]
    #[Template('@App/Settings/passwordEdit.html.twig')]
    public function passwordEditAction(Request $request): RedirectResponse|array
    {
        /**
         * @var User $user
         */
        $user = $this->userApi->getUserWithData();

        $form = $this->createForm(ChangePasswordType::class, $user, [
            'mapped' => true,
            'error_bubbling' => true,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $plainPassword = $request->request->all('change_password')['password']['first'];
            $this->restClient->put('user/' . $user->getId() . '/set-password', json_encode([
                'password' => $plainPassword,
            ]));
            $request->getSession()->set('login-context', 'password-update');

            $successRoute = $this->getUser()?->isDeputyOrg() ? 'org_settings' : 'account_settings';

            return $this->redirect($this->generateUrl($successRoute));
        }

        return [
            'form' => $form->createView(),
        ];
    }

    #[Route(path: '/org/settings/your-details/change-email', name: 'org_profile_email_edit')]
    #[Template('@App/Settings/emailEdit.html.twig')]
    public function emailEditAction(Request $request): RedirectResponse|array
    {
        /**
         * @var User $user
         */
        $user = $this->userApi->getUserWithData();

        $form = $this->createForm(ChangeEmailType::class, $user, [
            'mapped' => false,
            'error_bubbling' => true,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $updatedEmail = $request->request->get('change_email')['new_email']['first'];

            $this->restClient->put('user/' . $user->getId() . '/update-email', json_encode([
                'updated_email' => $updatedEmail,
            ]));

            $request->getSession()->set('login-context', 'email-update');

            $successRoute = $this->getUser()?->isDeputyOrg() ? 'org_settings' : 'account_settings';

            return $this->redirect($this->generateUrl($successRoute));
        }

        return [
            'form' => $form->createView(),
        ];
    }

    /**
     * Display the Your details page.
     **/
    #[Route(path: '/deputyship-details/your-details', name: 'user_show')]
    #[Route(path: '/org/settings/your-details', name: 'org_profile_show')]
    #[Template('@App/Settings/profile.html.twig')]
    public function profileAction(): array
    {
        return [
            'user' => $this->getUser(),
        ];
    }

    /**
     * Change your own details.
     *
     * @throw AccessDeniedException
     **/
    #[Route(path: '/deputyship-details/your-details/edit', name: 'user_edit')]
    #[Route(path: '/org/settings/your-details/edit', name: 'org_profile_edit')]
    #[Template('@App/Settings/profileEdit.html.twig')]
    public function profileEditAction(Request $request): RedirectResponse|array
    {
        /**
         * @var User $preUpdateDeputy
         */
        $preUpdateDeputy = $this->userApi->getUserWithData(['user-clients', 'client']);

        if ($this->isGranted(User::ROLE_ADMIN)) {
            $form = $this->createForm(UserDetailsBasicType::class, clone $preUpdateDeputy, []);
            $jmsPutGroups = ['user_details_basic'];
        } elseif ($this->isGranted(User::ROLE_LAY_DEPUTY)) {
            $form = $this->createForm(ProfileType::class, clone $preUpdateDeputy, ['validation_groups' => ['user_details_full']]);
            $jmsPutGroups = ['user_details_full'];
        } elseif ($this->isGranted(User::ROLE_ORG)) {
            $form = $this->createForm(ProfileType::class, clone $preUpdateDeputy, ['validation_groups' => ['user_details_org', 'profile_org']]);
            $jmsPutGroups = ['user_details_org', 'profile_org'];
        } else {
            throw $this->createAccessDeniedException('User role not recognised');
        }

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var User $postUpdateDeputy */
            $postUpdateDeputy = $form->getData();

            if ($form->has('removeAdmin') && !empty($form->get('removeAdmin')->getData())) {
                $newRole = $this->determineNoAdminRole();

                if (!is_null($newRole)) {
                    $postUpdateDeputy->setRoleName($newRole);
                }

                $this->addFlash('notice', 'For security reasons you have been logged out because you have changed your admin rights. Please log in again below');

                $redirectRoute = $this->generateUrl('app_logout');
            } else {
                $this->addFlash('notice', 'Your account details have been updated');

                if ($request->get('from') === 'declaration' && $request->get('rid') !== null) {
                    $redirectRoute = $this->generateUrl('report_confirm_details', ['reportId' => $request->get('rid')]);
                } elseif ($postUpdateDeputy->isDeputyPA() || $postUpdateDeputy->isDeputyProf()) {
                    $redirectRoute = $this->generateUrl('org_profile_show');
                } else {
                    $redirectRoute = $this->generateUrl('user_show');
                }
            }

            try {
                $this->userApi->update($preUpdateDeputy, $postUpdateDeputy, AuditEvents::TRIGGER_DEPUTY_USER_EDIT_SELF, $jmsPutGroups);

                return $this->redirect($redirectRoute);
            } catch (\Throwable $e) {
                if ($e->getCode() === 422 && $form->get('email')) {
                    $form->get('email')->addError(new FormError($this->translator->trans('user.email.alreadyUsed', [], 'validators')));
                }
            }
        }

        return [
            'user' => $preUpdateDeputy,
            'form' => $form->createView(),
            'client_validated' => false, // to allow change of name/postcode/email
        ];
    }

    /**
     * If remove admin permission, return the new role for the user. Specifically added to prevent named PA deputies
     * becoming Professional team members.
     */
    private function determineNoAdminRole(): ?string
    {
        if ($this->isGranted(User::ROLE_PA_ADMIN)) {
            return User::ROLE_PA_TEAM_MEMBER;
        } elseif ($this->isGranted(User::ROLE_PROF_ADMIN)) {
            return User::ROLE_PROF_TEAM_MEMBER;
        }

        return null;
    }
}
