<?php

declare(strict_types=1);

namespace OPG\Digideps\Frontend\Service\Mailer;

use OPG\Digideps\Frontend\Entity\Client;
use OPG\Digideps\Frontend\Entity\Report\Report;
use OPG\Digideps\Frontend\Entity\User;

readonly class Mailer
{
    public function __construct(
        private MailFactory $mailFactory,
        private MailApi $mailApi,
    ) {
    }

    public function sendActivationEmail(User $activatedUser): bool
    {
        return $this->mailApi->send($this->mailFactory->createActivationEmail($activatedUser));
    }

    public function sendInvitationEmail(User $invitedUser, ?string $deputyName = null): bool
    {
        return $this->mailApi->send($this->mailFactory->createInvitationEmail($invitedUser, $deputyName));
    }

    public function sendUpdateClientDetailsEmail(Client $updatedClient): bool
    {
        return $this->mailApi->send($this->mailFactory->createUpdateClientDetailsEmail($updatedClient));
    }

    public function sendUpdateDeputyDetailsEmail(User $updatedDeputy): bool
    {
        return $this->mailApi->send($this->mailFactory->createUpdateDeputyDetailsEmail($updatedDeputy));
    }

    public function sendReportSubmissionConfirmationEmail(
        User $submittedByDeputy,
        Report $submittedReport,
        Report $newReport,
    ): bool {
        return $this->mailApi->send(
            $this->mailFactory->createReportSubmissionConfirmationEmail($submittedByDeputy, $submittedReport, $newReport)
        );
    }

    public function sendProcessLayCSVEmail(string $adminUser, array $output): bool
    {
        return $this->mailApi->send(
            $this->mailFactory->createProcessLayCSVEmail($adminUser, $output)
        );
    }
}
