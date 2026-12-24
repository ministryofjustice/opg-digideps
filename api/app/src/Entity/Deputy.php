<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use JMS\Serializer\Annotation as JMS;
use OPG\Digideps\Common\Deputy\DeputyType;
use OPG\Digideps\Backend\Entity\Traits\CreateUpdateTimestamps;
use OPG\Digideps\Backend\Repository\DeputyRepository;
use OPG\Digideps\Backend\v2\Registration\DTO\OrgDeputyshipDto;

#[ORM\Table(name: 'deputy')]
#[ORM\Index(columns: ['deputy_uid'], name: 'deputy_uid_idx')]
#[ORM\Entity(repositoryClass: DeputyRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Deputy
{
    use CreateUpdateTimestamps;

    #[JMS\Type('integer')]
    #[JMS\Groups(['report-submitted-by', 'deputy'])]
    #[ORM\Column(name: 'id', type: 'integer', nullable: false)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\SequenceGenerator(sequenceName: 'deputy_id_seq', allocationSize: 1, initialValue: 1)]
    private ?int $id = null;

    /**
     * Holds the deputy the client belongs to
     * Loaded from the CSV upload.
     *
     * @var Collection<int, Client>
     */
    #[JMS\Exclude]
    #[ORM\JoinColumn(name: 'id', referencedColumnName: 'deputy_id', onDelete: 'CASCADE')]
    #[ORM\OneToMany(mappedBy: 'deputy', targetEntity: Client::class)]
    private Collection $clients;

    #[JMS\Type('string')]
    #[JMS\Groups(['report-submitted-by', 'deputy'])]
    #[ORM\Column(name: 'deputy_uid', type: 'string', length: 20, unique: true, nullable: false)]
    private string $deputyUid;

    /**
     * @see DeputyType
     */
    #[JMS\Groups(['deputy'])]
    #[ORM\Column(name: 'deputy_type', type: 'string', length: 3, nullable: false)]
    private string $deputyType;

    #[ORM\ManyToOne(targetEntity: Organisation::class, inversedBy: 'deputies')]
    #[ORM\JoinColumn(onDelete: "SET NULL")]
    private ?Organisation $organisation = null;

    #[JMS\Type('string')]
    #[JMS\Groups(['report-submitted-by', 'deputy'])]
    #[ORM\Column(name: 'firstname', type: 'string', length: 100, nullable: false)]
    private string $firstname;

    #[JMS\Type('string')]
    #[JMS\Groups(['report-submitted-by', 'deputy'])]
    #[ORM\Column(name: 'lastname', type: 'string', length: 100, nullable: false)]
    private string $lastname;

    #[JMS\Type('string')]
    #[JMS\Groups(['report-submitted-by', 'deputy'])]
    #[ORM\Column(name: 'email1', type: 'string', length: 60, unique: false, nullable: true)]
    private ?string $email1 = null;

    #[JMS\Type('string')]
    #[JMS\Groups(['report-submitted-by', 'deputy'])]
    #[ORM\Column(name: 'email2', type: 'string', length: 60, unique: false, nullable: true)]
    private ?string $email2 = null;

    #[JMS\Type('string')]
    #[JMS\Groups(['report-submitted-by', 'deputy'])]
    #[ORM\Column(name: 'email3', type: 'string', length: 60, unique: false, nullable: true)]
    private ?string $email3 = null;

    #[JMS\Type('string')]
    #[JMS\Groups(['report-submitted-by', 'deputy'])]
    #[ORM\Column(name: 'address1', type: 'string', length: 200, nullable: true)]
    private ?string $address1 = null;

    #[JMS\Type('string')]
    #[JMS\Groups(['report-submitted-by', 'deputy'])]
    #[ORM\Column(name: 'address2', type: 'string', length: 200, nullable: true)]
    private ?string $address2 = null;

    #[JMS\Type('string')]
    #[JMS\Groups(['report-submitted-by', 'deputy'])]
    #[ORM\Column(name: 'address3', type: 'string', length: 200, nullable: true)]
    private ?string $address3 = null;

    #[JMS\Type('string')]
    #[JMS\Groups(['report-submitted-by', 'deputy'])]
    #[ORM\Column(name: 'address4', type: 'string', length: 200, nullable: true)]
    private ?string $address4 = null;

    #[JMS\Type('string')]
    #[JMS\Groups(['report-submitted-by', 'deputy'])]
    #[ORM\Column(name: 'address5', type: 'string', length: 200, nullable: true)]
    private ?string $address5 = null;

    #[JMS\Type('string')]
    #[JMS\Groups(['report-submitted-by', 'deputy'])]
    #[ORM\Column(name: 'address_postcode', type: 'string', length: 10, nullable: true)]
    private ?string $addressPostcode = null;

    #[JMS\Type('string')]
    #[JMS\Groups(['user', 'team', 'report-submitted-by', 'deputy'])]
    #[ORM\Column(name: 'address_country', type: 'string', length: 10, nullable: true)]
    private ?string $addressCountry = null;

    #[JMS\Type('string')]
    #[JMS\Groups(['report-submitted-by', 'deputy'])]
    #[ORM\Column(name: 'phone_main', type: 'string', length: 20, nullable: true)]
    private ?string $phoneMain = null;

    #[JMS\Type('string')]
    #[JMS\Groups(['report-submitted-by', 'deputy'])]
    #[ORM\Column(name: 'phone_alternative', type: 'string', length: 20, nullable: true)]
    private ?string $phoneAlternative = null;

    #[JMS\Type('OPG\Digideps\Backend\Entity\User')]
    #[JMS\Groups(['deputy-user'])]
    #[ORM\OneToOne(targetEntity: User::class, inversedBy: 'deputy')]
    #[ORM\JoinColumn(onDelete: "SET NULL")]
    private ?User $user = null;

    /**
     * @var Collection<int, CourtOrderDeputy>
     */
    #[ORM\OneToMany(targetEntity: CourtOrderDeputy::class, mappedBy: 'deputy', cascade: ['persist', 'remove'])]
    private Collection $courtOrderDeputyRelationships;

    public function __construct(
        string $deputyUid,
        DeputyType $deputyType,
        string $firstname,
        string $lastname,
    ) {
        $this->deputyUid = $deputyUid;
        $this->deputyType = $deputyType->value;
        $this->firstname = $firstname;
        $this->lastname = $lastname;
        $this->courtOrderDeputyRelationships = new ArrayCollection();
        $this->clients = new ArrayCollection();
    }

    public function getId(): int
    {
        return $this->id ?? 0;
    }

    public function setId(int $id): static
    {
        if ($this->id === null) {
            $this->id = $id;
        } elseif ($id === 0) {
            throw new \DomainException('You may not set the id of an entity to zero.');
        } else {
            throw new \LogicException('You may not set the id of an entity more than once.');
        }

        return $this;
    }

    public function getDeputyType(): DeputyType
    {
        return DeputyType::tryFrom(strtoupper($this->deputyType))
            ?? $this->getUser()?->deriveDeputyType()
            ?? DeputyType::LAY;
    }

    public function setDeputyType(DeputyType $deputyType): static
    {
        $this->deputyType = $deputyType->value;

        return $this;
    }

    /**
     * @return Collection<int, Client>
     */
    public function getClients(): Collection
    {
        return $this->clients;
    }

    public function getDeputyUid(): string
    {
        return $this->deputyUid;
    }

    public function setDeputyUid(string $deputyUid): static
    {
        $this->deputyUid = $deputyUid;

        return $this;
    }

    public function getFirstname(): string
    {
        return $this->firstname;
    }

    public function setFirstname(string $firstname): static
    {
        $this->firstname = trim($firstname);

        return $this;
    }

    public function getLastname(): string
    {
        return $this->lastname;
    }

    public function setLastname(string $lastname): static
    {
        $this->lastname = trim($lastname);

        return $this;
    }

    public function getEmail1(): string
    {
        return $this->email1 ?? '';
    }

    public function setEmail1(string $email1): static
    {
        $this->email1 = trim($email1);

        return $this;
    }

    public function getEmail2(): ?string
    {
        return $this->email2;
    }

    public function setEmail2(?string $email2): static
    {
        if (!is_null($email2)) {
            $email2 = trim($email2);
        }

        $this->email2 = $email2;

        return $this;
    }

    public function getEmail3(): ?string
    {
        return $this->email3;
    }

    public function setEmail3(?string $email3): static
    {
        if (!is_null($email3)) {
            $email3 = trim($email3);
        }

        $this->email3 = $email3;

        return $this;
    }

    public function getAddress1(): ?string
    {
        return $this->address1;
    }

    public function setAddress1(?string $address1): static
    {
        if (!is_null($address1)) {
            $address1 = trim($address1);
        }

        $this->address1 = $address1;

        return $this;
    }

    public function getAddress2(): ?string
    {
        return $this->address2;
    }

    public function setAddress2(?string $address2): static
    {
        if (!is_null($address2)) {
            $address2 = trim($address2);
        }

        $this->address2 = $address2;

        return $this;
    }

    public function getAddress3(): ?string
    {
        return $this->address3;
    }

    public function setAddress3(?string $address3): static
    {
        if (!is_null($address3)) {
            $address3 = trim($address3);
        }

        $this->address3 = $address3;

        return $this;
    }

    public function getAddress4(): ?string
    {
        return $this->address4;
    }

    public function setAddress4(?string $address4): static
    {
        if (!is_null($address4)) {
            $address4 = trim($address4);
        }

        $this->address4 = $address4;

        return $this;
    }

    public function getAddress5(): ?string
    {
        return $this->address5;
    }

    public function setAddress5(?string $address5): static
    {
        if (!is_null($address5)) {
            $address5 = trim($address5);
        }

        $this->address5 = $address5;

        return $this;
    }

    public function getAddressPostcode(): ?string
    {
        return $this->addressPostcode;
    }

    public function setAddressPostcode(?string $addressPostcode): static
    {
        if (!is_null($addressPostcode)) {
            $addressPostcode = trim($addressPostcode);
        }

        $this->addressPostcode = $addressPostcode;

        return $this;
    }

    public function getAddressCountry(): ?string
    {
        return $this->addressCountry;
    }

    public function setAddressCountry(?string $addressCountry): static
    {
        if (!is_null($addressCountry)) {
            $addressCountry = trim($addressCountry);
        }

        $this->addressCountry = $addressCountry;

        return $this;
    }

    public function getPhoneMain(): ?string
    {
        return $this->phoneMain;
    }

    public function setPhoneMain(?string $phoneMain): static
    {
        if (!is_null($phoneMain)) {
            $phoneMain = trim($phoneMain);
        }

        $this->phoneMain = $phoneMain;

        return $this;
    }

    public function getPhoneAlternative(): ?string
    {
        return $this->phoneAlternative;
    }

    public function setPhoneAlternative(?string $phoneAlternative): static
    {
        if (!is_null($phoneAlternative)) {
            $phoneAlternative = trim($phoneAlternative);
        }

        $this->phoneAlternative = $phoneAlternative;

        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): Deputy
    {
        $this->user = $user;

        return $this;
    }

    public function addressHasChanged(OrgDeputyshipDto $dto): bool
    {
        return $this->getAddress1() !== $dto->getDeputyAddress1()
             || $this->getAddress2() !== $dto->getDeputyAddress2()
             || $this->getAddress3() !== $dto->getDeputyAddress3()
             || $this->getAddress4() !== $dto->getDeputyAddress4()
             || $this->getAddress5() !== $dto->getDeputyAddress5()
             || $this->getAddressPostcode() !== $dto->getDeputyPostcode();
    }

    public function nameHasChanged(OrgDeputyshipDto $dto): bool
    {
        if ($dto->deputyIsAnOrganisation()) {
            return $dto->getOrganisationName() !== $this->getFirstname();
        } else {
            return $dto->getDeputyFirstname() !== $this->getFirstname()
            || $dto->getDeputyLastname() !== $this->getLastname();
        }
    }

    public function emailHasChanged(OrgDeputyshipDto $dto): bool
    {
        return $this->email1 !== $dto->getDeputyEmail()
            && $dto->getDeputyEmail() !== null;
    }

    public function typeHasChanged(OrgDeputyshipDto $dto): bool
    {
        return $this->deputyType !== $dto->getDeputyType();
    }

    /**
     * Associate the deputy with a court order. If an association already exists, update its status.
     */
    public function associateWithCourtOrder(CourtOrder $courtOrder, bool $isActive = true): Deputy
    {
        // find existing association between deputy and court order
        $noExistingAssociation = true;

        /** @var CourtOrderDeputy $rel */
        foreach ($this->courtOrderDeputyRelationships as $rel) {
            if ($rel->getCourtOrder()->getCourtOrderUid() === $courtOrder->getCourtOrderUid()) {
                $rel->setIsActive($isActive);
                $noExistingAssociation = false;
            }
        }

        // no existing association, so create a new one
        if ($noExistingAssociation) {
            $courtOrderDeputy = new CourtOrderDeputy();
            $courtOrderDeputy->setCourtOrder($courtOrder);
            $courtOrderDeputy->setDeputy($this);
            $courtOrderDeputy->setIsActive($isActive);

            $this->courtOrderDeputyRelationships[] = $courtOrderDeputy;
        }

        return $this;
    }

    /**
     * Return the deputy's court orders, along with a marker of whether they are active on the court order.
     *
     * @return array{courtOrder: CourtOrder, isActive: bool}[]
     */
    public function getCourtOrdersWithStatus(): array
    {
        $result = [];

        foreach ($this->courtOrderDeputyRelationships as $element) {
            $result[] = [
                'courtOrder' => $element->getCourtOrder(),
                'isActive' => $element->isActive(),
            ];
        }

        return $result;
    }

    /**
     * @return array<CourtOrder>
     */
    public function getActiveCourtOrders(): array
    {
        $result = [];

        foreach ($this->courtOrderDeputyRelationships as $element) {
            $courtOrder = $element->getCourtOrder();
            if ($element->isActive() && $courtOrder->isActive()) {
                $result[$courtOrder->getId()] = $courtOrder;
            }
        }

        return array_values($result);
    }

    public function getOrganisation(): ?Organisation
    {
        return $this->organisation;
    }

    public function setOrganisation(?Organisation $organisation): static
    {
        $this->organisation = $organisation;

        return $this;
    }
}
