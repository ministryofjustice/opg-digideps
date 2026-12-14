<?php

namespace OPG\Digideps\Backend\v2\Transformer;

use OPG\Digideps\Backend\v2\DTO\ClientDto;
use OPG\Digideps\Backend\v2\DTO\OrganisationDto;
use OPG\Digideps\Backend\v2\DTO\UserDto;

class OrganisationTransformer
{
    public function __construct(
        private readonly UserTransformer $userTransformer,
        private readonly ClientTransformer $clientTransformer
    ) {
    }

    public function transform(OrganisationDto $dto, array $exclude = []): array
    {
        $data = [
            'id' => $dto->getId(),
            'name' => $dto->getName(),
            'email_identifier' => $dto->getEmailIdentifier(),
            'is_activated' => $dto->isActivated(),
        ];

        if (!in_array('total_user_count', $exclude) && $dto->getTotalUserCount()) {
            $data['total_user_count'] = $dto->getTotalUserCount();
        }

        if (!in_array('total_client_count', $exclude) && $dto->getTotalClientCount()) {
            $data['total_client_count'] = $dto->getTotalClientCount();
        }

        if (!in_array('users', $exclude) && $dto->getUsers()) {
            $data['users'] = $this->transformUsers($dto->getUsers());
        }

        if (!in_array('clients', $exclude) && $dto->getClients()) {
            $data['clients'] = $this->transformClients($dto->getClients());
        }

        return $data;
    }

    private function transformUsers(array $users): array
    {
        if (empty($users)) {
            return [];
        }

        $transformed = [];

        foreach ($users as $user) {
            if ($user instanceof UserDto) {
                $transformed[] = $this->userTransformer->transform($user, ['clients']);
            }
        }

        return $transformed;
    }

    private function transformClients(array $clients, ?array $transformedOrg = null): array
    {
        if (empty($clients)) {
            return [];
        }

        $transformed = [];

        foreach ($clients as $client) {
            if ($client instanceof ClientDto) {
                $transformed[] = $this->clientTransformer->transform($client, ['reports', 'organisations']);
            }
        }

        return $transformed;
    }
}
