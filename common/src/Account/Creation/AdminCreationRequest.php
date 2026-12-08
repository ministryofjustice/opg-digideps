<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Account\Creation;

use OPG\Digideps\Common\Account\Email;
use OPG\Digideps\Common\Account\NonEmptyString;
use OPG\Digideps\Common\Account\Role\AdminRole;
use OPG\Digideps\Common\Validating\ValidatingArray;

final readonly class AdminCreationRequest implements \JsonSerializable
{
    public function __construct(
        public AdminRole $role,
        #[\SensitiveParameter] public NonEmptyString $firstName,
        #[\SensitiveParameter] public NonEmptyString $lastName,
        #[\SensitiveParameter] public Email $email,
    ) {
    }

    public function jsonSerialize(): array
    {
        return [
            'role' => $this->role->value,
            'firstName' => $this->firstName,
            'lastName' => $this->lastName,
            'email' => $this->email,
        ];
    }

    public static function jsonDeserialize(string $json): AdminCreationRequest
    {
        $data = new ValidatingArray((array)json_decode($json, true));
        return new AdminCreationRequest(
            AdminRole::from($data->getStringOrThrow('role')),
            new NonEmptyString($data->getStringOrThrow('firstName')),
            new NonEmptyString($data->getStringOrThrow('lastName')),
            new Email($data->getStringOrThrow('email')),
        );
    }
}
