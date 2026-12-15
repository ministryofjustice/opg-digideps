<?php

namespace OPG\Digideps\Backend\v2\Assembler;

use OPG\Digideps\Backend\Entity\Client;
use OPG\Digideps\Backend\v2\Assembler\Report\ReportSummaryAssembler;
use OPG\Digideps\Backend\v2\DTO\ClientDto;
use OPG\Digideps\Backend\v2\DTO\DtoPropertySetterTrait;
use OPG\Digideps\Backend\v2\DTO\OrganisationDto;
use OPG\Digideps\Backend\v2\DTO\UserDto;
use OPG\Digideps\Backend\v2\Registration\DTO\LayDeputyshipDto;
use OPG\Digideps\Backend\v2\Registration\DTO\OrgDeputyshipDto;

class ClientAssembler
{
    use DtoPropertySetterTrait;

    public function __construct(
        private readonly ReportSummaryAssembler $reportDtoAssembler,
        private readonly DeputyAssembler $deputyAssembler
    ) {
    }

    public function assembleFromArray(array $data): ClientDto
    {
        $dto = new ClientDto();

        // exclude reports, organisations, and deputies as these will be assembled separately
        $this->setPropertiesFromData($dto, $data, ['reports', 'deputy', 'organisations']);

        if (isset($data['reports']) && is_array($data['reports'])) {
            $dtos = [];
            /** @var array $report */
            foreach ($data['reports'] as $report) {
                $dtos[] = $this->reportDtoAssembler->assembleFromArray($report);
            }
            $dto->setReports($dtos);
            $dto->setReportCount(count($dtos));
        }

        if (isset($data['deputy']) && is_array($data['deputy'])) {
            $dto->setDeputy($this->deputyAssembler->assembleFromArray($data['deputy']));
        }

        if (isset($data['users']) && is_array($data['users'])) {
            $dto->setDeputies($this->assembleClientDeputies($data['users']));
        }

        return $dto;
    }

    /** @return array<OrganisationDto> */
    public function assembleOrganisationsFromEntity(Client $client): array
    {
        return array_map(
            static fn ($organisation) => new OrganisationDto()
                ->setId($organisation->getId())
                ->setName($organisation->getName())
                ->setEmailIdentifier($organisation->getEmailIdentifier())
                ->setIsActivated($organisation->isActivated()),
            $client->getOrganisations(activatedOnly: false)
        );
    }

    public function assembleFromEntity(Client $client): ClientDto
    {
        $dto = new ClientDto();

        $dto->setId($client->getId());
        $dto->setCaseNumber($client->getCaseNumber());
        $dto->setFirstName($client->getFirstname());
        $dto->setLastName($client->getLastname());
        $dto->setReportCount($client->getTotalReportCount());

        return $dto;
    }

    public function assembleFromOrgDeputyshipDto(OrgDeputyshipDto $dto): Client
    {
        $client = new Client()
            ->setCaseNumber($dto->getCaseNumber())
            ->setFirstname($dto->getClientFirstname())
            ->setLastname($dto->getClientLastname())
            ->setAddress($dto->getClientAddress1() ?: null)
            ->setAddress2($dto->getClientAddress2() ?: null)
            ->setAddress3($dto->getClientAddress3() ?: null)
            ->setAddress4($dto->getClientAddress4() ?: null)
            ->setAddress5($dto->getClientAddress5() ?: null)
            ->setDateOfBirth($dto->getClientDateOfBirth() ?: null)
            ->setCourtDate($dto->getCourtDate() ?: null);

        if (!empty($dto->getClientPostCode())) {
            $client->setPostcode($dto->getClientPostCode());
            $client->setCountry('GB'); // postcode given means a UK address is given
        }

        return $client;
    }

    public function assembleFromLayDeputyshipDto(LayDeputyshipDto $dto): Client
    {
        $client = new Client()
            ->setCaseNumber($dto->getCaseNumber())
            ->setFirstname($dto->getClientFirstname() ?: null)
            ->setLastname($dto->getClientSurname())
            ->setAddress($dto->getClientAddress1() ?: null)
            ->setAddress2($dto->getClientAddress2() ?: null)
            ->setAddress3($dto->getClientAddress3() ?: null)
            ->setAddress4($dto->getClientAddress4() ?: null)
            ->setAddress5($dto->getClientAddress5() ?: null)
            ->setPostcode($dto->getClientPostcode() ?: null)
            ->setCourtDate($dto->getOrderDate());

        if (!empty($dto->getClientPostCode())) {
            $client->setPostcode($dto->getClientPostCode());
            $client->setCountry('GB'); // postcode given means a UK address is given
        }

        return $client;
    }

    /**
     * @return array<UserDto>
     */
    private function assembleClientDeputies(array $deputies): array
    {
        $dtos = [];

        foreach ($deputies as $deputy) {
            $dto = new UserDto();
            $this->setPropertiesFromData($dto, $deputy, ['clients']);
            $dtos[] = $dto;
        }

        return $dtos;
    }
}
