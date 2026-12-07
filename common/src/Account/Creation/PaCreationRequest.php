<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Account\Creation;

use OPG\Digideps\Common\Account\Email;
use OPG\Digideps\Common\Account\NonEmptyString;
use OPG\Digideps\Common\Account\Role\PaRole;
use OPG\Digideps\Common\Validating\ValidatingArray;

final readonly class PaCreationRequest implements \JsonSerializable
{
    public function __construct(
        public PaRole $role,
        #[\SensitiveParameter] public NonEmptyString $firstName,
        #[\SensitiveParameter] public NonEmptyString $lastName,
        #[\SensitiveParameter] public ?NonEmptyString $phoneNumber,
        #[\SensitiveParameter] public ?NonEmptyString $jobTitle,
        #[\SensitiveParameter] public Email $email,
        public ?int $organisationId, //optional for now
    ) {
    }

    public function jsonSerialize(): array
    {
        return [
            'role' => $this->role->value,
            'firstName' => $this->firstName,
            'lastName' => $this->lastName,
            'phoneNumber' => $this->phoneNumber,
            'jobTitle' => $this->jobTitle,
            'email' => $this->email,
            'organisationId' => $this->organisationId,
        ];
    }

    public static function jsonDeserialize(string $json): PaCreationRequest
    {
        $data = new ValidatingArray((array)json_decode($json, true));

        $phoneNumber = $data->getStringOrNull('phoneNumber');
        $jobTitle = $data->getStringOrNull('jobTitle');

        return new PaCreationRequest(
            PaRole::from($data->getStringOrThrow('role')),
            new NonEmptyString($data->getStringOrThrow('firstName')),
            new NonEmptyString($data->getStringOrThrow('lastName')),
            $phoneNumber ? new NonEmptyString($phoneNumber) : null,
            $jobTitle ? new NonEmptyString($jobTitle) : null,
            new Email($data->getStringOrThrow('email')),
            $data->getIntegerOrNull('organisationId'),
        );
    }
}
