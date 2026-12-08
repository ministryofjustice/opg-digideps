<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Controller;

use Doctrine\ORM\EntityManagerInterface;
use OPG\Digideps\Backend\Domain\Report\ReportAccessService;
use OPG\Digideps\Backend\Entity\Client;
use OPG\Digideps\Backend\Entity\Deputy;
use OPG\Digideps\Backend\Entity\User;
use OPG\Digideps\Backend\Event\ClientArchivedEvent;
use OPG\Digideps\Backend\EventDispatcher\ObservableEventDispatcher;
use OPG\Digideps\Backend\Exception\UnauthorisedException;
use OPG\Digideps\Backend\Repository\ClientRepository;
use OPG\Digideps\Backend\Service\Audit\AuditEvents;
use OPG\Digideps\Backend\Service\Formatter\RestFormatter;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route(path: '/client')]
class ClientController extends RestController
{
    public function __construct(
        private readonly ClientRepository $repository,
        private readonly EntityManagerInterface $em,
        private readonly RestFormatter $formatter,
        private readonly ObservableEventDispatcher $eventDispatcher,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly ReportAccessService $reportAccessService,
    ) {
        parent::__construct($em);
    }

    /**
     * Add/Edit a client.
     * When added, the current logged used will be added.
     */
    #[Route(path: '/upsert', methods: ['POST', 'PUT'])]
    #[IsGranted(attribute: 'ROLE_DEPUTY')]
    public function upsert(Request $request): array
    {
        $data = $this->formatter->deserializeBodyContent($request);

        /** @var ?User $user */
        $user = $this->getUser();

        // truncate case number if length is 10 digits long before persisting
        if (isset($data['case_number']) && is_string($data['case_number'])) {
            $data['case_number'] = (strlen($data['case_number']) == 10) ? substr($data['case_number'], 0, -2) : $data['case_number'];
        } else {
            $data['case_number'] = ''; // Set a default value if missing
        }

        if (!is_null($user) && $request->getMethod() === 'POST') {
            $client = new Client();
            $client->addUser($user);
        } else {
            $client = $this->findEntityBy(Client::class, $data['id'], 'Client not found');
            if (!$this->isGranted('edit', $client)) {
                if (!$this->checkIfUserHasAccessViaDeputyUid($client->getId())) {
                    throw $this->createAccessDeniedException('Client does not belong to user');
                }
            }
        }

        $this->hydrateEntityWithArrayData($client, $data, [
            'firstname' => 'setFirstname',
            'lastname' => 'setLastname',
            'address' => 'setAddress',
            'address2' => 'setAddress2',
            'address3' => 'setAddress3',
            'address4' => 'setAddress4',
            'address5' => 'setAddress5',
            'postcode' => 'setPostcode',
            'country' => 'setCountry',
            'phone' => 'setPhone',
            'email' => 'setEmail',
        ]);

        if ($user && $user->isLayDeputy()) {
            // We come to this route from either editing or creating a client
            if ($data['court_date'] !== null) {
                $client->setCourtDate(new \DateTime($data['court_date']));
            }
            $this->hydrateEntityWithArrayData($client, $data, [
                'case_number' => 'setCaseNumber',
                'deputy' => 'setDeputy',
            ]);
        }

        if (array_key_exists('date_of_birth', $data)) {
            $dob = $data['date_of_birth'] ? new \DateTime($data['date_of_birth']) : null;
            $client->setDateOfBirth($dob);
        }

        $this->em->persist($client);
        $this->em->flush();

        return ['id' => $client->getId()];
    }

    #[Route(path: '/{id}', name: 'client_find_by_id', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(attribute: new Expression("is_granted('ROLE_DEPUTY') or is_granted('ROLE_ADMIN')"))]
    public function findById(Request $request, int $id): Client
    {
        $serialisedGroups = $request->query->has('groups')
            ? $request->query->all('groups') : ['client'];

        $this->formatter->setJmsSerialiserGroups($serialisedGroups);

        $client = $this->findEntityBy(Client::class, $id);

        if ($client->getArchivedAt()) {
            throw $this->createAccessDeniedException('Cannot access archived reports');
        }

        if (!$this->isGranted('view', $client)) {
            if (!$this->checkIfUserHasAccessViaDeputyUid($client->getId())) {
                throw $this->createAccessDeniedException('Client does not belong to user');
            }
        }

        $this->filterClientReports($client);

        return $client;
    }

    #[Route(path: '/{id}/details', name: 'client_details', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(attribute: 'ROLE_ADMIN')]
    public function details(Request $request, int $id): Client
    {
        if ($request->query->has('groups')) {
            $serialisedGroups = $request->query->all('groups');
        } else {
            $serialisedGroups = [
                'client',
                'client-users',
                'user',
                'client-reports',
                'report',
                'status',
                'client-organisations',
                'organisation',
            ];
        }

        $this->formatter->setJmsSerialiserGroups($serialisedGroups);

        $client = $this->findEntityBy(Client::class, $id);
        $this->filterClientReports($client);
        return $client;
    }

    #[Route(path: '/{id}/archive', name: 'client_archive', requirements: ['id' => '\d+'], methods: ['PUT'])]
    #[IsGranted(attribute: 'ROLE_ORG')]
    public function archive(int $id): array
    {
        $client = $this->findEntityBy(Client::class, $id);

        if (!$this->isGranted('edit', $client)) {
            if (!$this->checkIfUserHasAccessViaDeputyUid($client->getId())) {
                throw $this->createAccessDeniedException('Client does not belong to user');
            }
        }

        $client->setArchivedAt(new \DateTime());
        $this->em->flush($client);

        $trigger = AuditEvents::TRIGGER_USER_ARCHIVED_CLIENT;

        /** @var User $currentUser */
        $currentUser = $this->tokenStorage->getToken()->getUser();

        $clientArchivedEvent = new ClientArchivedEvent(
            $client,
            $currentUser,
            $trigger
        );
        $this->eventDispatcher->dispatch($clientArchivedEvent, ClientArchivedEvent::NAME);

        return [
            'id' => $client->getId(),
        ];
    }

    #[Route(path: '/get-all', defaults: ['order_by' => 'lastname', 'sort_order' => 'ASC'], methods: ['GET'])]
    #[IsGranted(attribute: 'ROLE_ADMIN')]
    public function getAll(Request $request): array
    {
        $this->formatter->setJmsSerialiserGroups(['client', 'active-period']);

        return $this->repository->searchClients(
            $request->query->getString('q'),
            $request->query->getString('order_by', 'lastname'),
            $request->query->getString('sort_order', 'ASC'),
            $request->query->getInt('limit', 100),
            $request->query->getInt('offset')
        );
    }

    #[Route(path: '/{id}/delete', name: 'client_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    #[IsGranted(attribute: 'ROLE_ADMIN_MANAGER')]
    public function delete(int $id): array
    {
        /** @var Client $client */
        $client = $this->findEntityBy(Client::class, $id);

        $client->setDeletedAt(new \DateTime());
        $this->em->flush();
        $this->em->clear();

        return [];
    }

    #[Route(path: '/{id}/unarchive', requirements: ['id' => '\d+'], methods: ['PUT'])]
    #[IsGranted(attribute: 'ROLE_ADMIN_MANAGER')]
    public function unarchiveClient(int $id): array
    {
        $client = $this->findEntityBy(Client::class, $id);

        $client->setArchivedAt();
        $this->em->flush($client);

        return [
            'id' => $client->getId(),
        ];
    }

    #[Route(path: '/{id}/update-deputy/{deputyId}', requirements: ['id' => '\d+', 'deputyId' => '\d+'], methods: ['PUT'])]
    #[IsGranted(attribute: new Expression("is_granted('ROLE_DEPUTY') or is_granted('ROLE_ADMIN')"))]
    public function updateDeputy(int $id, int $deputyId): array
    {
        $client = $this->findEntityBy(Client::class, $id);
        $deputy = $this->findEntityBy(Deputy::class, $deputyId);

        $client->setDeputy($deputy);
        $this->em->persist($client);
        $this->em->flush();

        return ['clientId' => $id, 'deputyId' => $deputyId];
    }

    /**
     * Endpoint for getting the clients for a deputy uid.
     *
     * @throws \Exception
     */
    #[Route(path: '/get-all-clients-by-deputy-uid/{deputyUid}', methods: ['GET'])]
    public function getAllClientsByDeputyUid(Request $request, int $deputyUid): mixed
    {
        $serialisedGroups = $request->query->has('groups')
            ? $request->query->all('groups') : ['client'];
        $this->formatter->setJmsSerialiserGroups($serialisedGroups);

        return $this->repository->getAllClientsAndReportsByDeputyUid($deputyUid);
    }

    public function filterClientReports(Client $client): void
    {
        $user = $this->getUser();
        if (!($user instanceof User)) {
            throw new UnauthorisedException("No user where there should be one");
        } elseif (!$user->hasAdminRole()) {
            $reportIds = $this->reportAccessService->getVisibleReportIdsGivenUserId($user->getId());
            $client->filterReports(...$reportIds);
        }
    }
}
