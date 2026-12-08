<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Mail;

use Symfony\Component\Uid\Uuid;

enum EmailTemplate: string implements \JsonSerializable
{
    // Maintained in GOVUK Notify
    case Activation = '07e7fdb3-ad81-4105-b6b6-c3854e0c6caa';
    case ClientDetailsChange = '258aaf2d-076b-4b5c-a386-f3551c5f3945';
    case ConfirmPassword = 'b2315b43-e0bf-45cf-876e-f2becea85374';
    case DeputyDetailsChange = '6469b39b-6ace-4f93-9e80-6152627e0d36';
    case InvitationLay = 'b8afb0d0-c8e5-4191-bce7-74ba91c74cad';
    case InvitationOrg = 'd410fce7-ce00-46eb-824d-82f998a437a4';
    case ProcessLayCsv = '1e6fddc4-999d-4c44-8038-1853ea0e8511';
    case ReportSubmittedConfirmation = '2f8fff09-5a71-446a-a220-d8a3dc78fa42';
    case ResetPassword = 'bd7a889a-f539-4a53-beac-d038bf351ee8';
    case ActivateAccount = '48f53dab-dcc7-47d8-8cea-30c99b5eaf94';
    case SetPasswordProOrPa = '211a6290-a7a9-4bc5-978e-c0ad90648ced';
    case SetPasswordOpg = '7180906f-2262-4179-83de-1b9e1d690c04';

    public function asUuid(): Uuid
    {
        return Uuid::fromRfc4122($this->value);
    }

    public static function fromUuid(Uuid $uuid): self
    {
        return EmailTemplate::from($uuid->toRfc4122());
    }

    public function jsonSerialize(): string
    {
        return $this->value;
    }
}
