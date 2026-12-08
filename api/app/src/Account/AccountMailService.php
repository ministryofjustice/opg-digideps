<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Account;

use OPG\Digideps\Backend\Entity\User;
use OPG\Digideps\Backend\Mail\MailSender;
use OPG\Digideps\Backend\Utility\Environment;
use OPG\Digideps\Common\Account\Area;
use OPG\Digideps\Common\Account\Email;
use OPG\Digideps\Common\Account\Routes;
use OPG\Digideps\Common\Deputy\DeputyType;
use OPG\Digideps\Common\Mail\EmailTemplate;
use OPG\Digideps\Common\Mail\NotifyMail;

final readonly class AccountMailService
{
    public function __construct(
        private MailSender $mailSender,
        private PasswordService $passwordService,
        private Environment $environment,
    ) {
    }

    public function sendActivateAccountEmail(User $user): bool
    {
        $deputyType = $user->getDeputy()?->getDeputyType();

        if ($deputyType === null) {
            return false;
        }

        $token = $this->passwordService->getTokenFromUser($user);
        $validationKey = $this->passwordService->getValidationKeyFromUser($user);

        $route = Routes::Activate->value;
        $route = str_replace(['{key}', '{token}'], ["{$validationKey}", "{$token}"], $route);
        $tokenLink = "{$this->environment->publicUrl}/{$route}";
        $route = Routes::Request->value;
        $recreateLink = "{$this->environment->publicUrl}/{$route}";

        return $this->mailSender->send(new NotifyMail(
            new Email($user->getEmail()),
            EmailTemplate::ActivateAccount,
            [
                ...$this->supportContacts(Area::Deputy, $deputyType),
                'tokenLink' => $tokenLink,
                'recreateLink' => $recreateLink,
            ]
        ));
    }

    public function sendResetAccountEmail(User $user): bool
    {
        $deputyType = $user->deriveDeputyType() ?? DeputyType::LAY;
        $area = $user->hasAdminRole() ? Area::Admin : Area::Deputy;

        $token = $this->passwordService->getTokenFromUser($user);
        $validationKey = $this->passwordService->getValidationKeyFromUser($user);

        $baseUrl = $area === Area::Deputy ? $this->environment->publicUrl : $this->environment->adminUrl;
        $route = Routes::Password->value;
        $route = str_replace(['{key}', '{token}'], ["{$validationKey}", "{$token}"], $route);
        $tokenLink = "{$baseUrl}/{$route}";
        $route = Routes::Reset->value;
        $recreateLink = "{$baseUrl}/{$route}";

        return $this->mailSender->send(new NotifyMail(
            new Email($user->getEmail()),
            EmailTemplate::ResetPassword,
            [
                ...$this->supportContacts($area, $deputyType),
                'tokenLink' => $tokenLink,
                'recreateLink' => $recreateLink,
            ]
        ));
    }

    public function sendCreateAccountEmail(User $user): bool
    {
        $deputyType = $user->deriveDeputyType();
        if ($deputyType === DeputyType::LAY) {
            return false;
        }
        $area = $user->hasAdminRole() ? Area::Admin : Area::Deputy;
        $template = $deputyType !== null ? EmailTemplate::SetPasswordProOrPa : EmailTemplate::SetPasswordOpg;

        $token = $this->passwordService->getTokenFromUser($user);
        $validationKey = $this->passwordService->getValidationKeyFromUser($user);

        $baseUrl = $area === Area::Deputy ? $this->environment->publicUrl : $this->environment->adminUrl;
        $route = Routes::Password->value;
        $route = str_replace(['{key}', '{token}'], ["{$validationKey}", "{$token}"], $route);
        $tokenLink = "{$baseUrl}/{$route}";
        $route = Routes::Reset->value;
        $recreateLink = "{$baseUrl}/{$route}";

        return $this->mailSender->send(new NotifyMail(
            new Email($user->getEmail()),
            $template,
            [
                ...$this->supportContacts($area, $deputyType ?? DeputyType::LAY),
                'tokenLink' => $tokenLink,
                'recreateLink' => $recreateLink,
            ]
        ));
    }

    /**
     * @return array<string, string>
     */
    private function supportContacts(Area $area, DeputyType $deputyType): array
    {
        return [
            'supportEmail' => match ($area) {
                Area::Deputy => match ($deputyType) {
                    DeputyType::LAY => $this->environment->layDeputySupportEmail,
                    DeputyType::PA => $this->environment->paSupportEmail,
                    DeputyType::PRO => $this->environment->profSupportEmail,
                },
                Area::Admin => $this->environment->generalSupportEmail,
            },
            'supportPhone' => $this->environment->helpline,
        ];
    }

}
