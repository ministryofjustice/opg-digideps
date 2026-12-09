<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Controller;

use OPG\Digideps\Backend\Entity\Client;
use OPG\Digideps\Backend\Entity\CourtOrder;
use OPG\Digideps\Backend\Entity\Deputy;
use OPG\Digideps\Backend\Entity\Report\Report;
use OPG\Digideps\Backend\Entity\User;
use OPG\Digideps\Backend\Fixture\CourtOrderDescriptor;
use OPG\Digideps\Backend\Fixture\DeputyDescriptor;
use OPG\Digideps\Backend\Fixture\DeputySet;
use OPG\Digideps\Backend\Fixture\FixtureService;
use OPG\Digideps\Backend\Fixture\ReportDescriptor;
use OPG\Digideps\Backend\Fixture\ReportList;
use OPG\Digideps\Backend\Fixture\Scenario;
use OPG\Digideps\Backend\Fixture\UserType;
use OPG\Digideps\Common\CourtOrder\CourtOrderReportType;
use OPG\Digideps\Common\Deputy\DeputyType;
use OPG\Digideps\Common\Validating\ValidatingArray;
use OPG\Digideps\Common\Validating\ValidationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * @phpstan-type FixtureReport array{id: int, submitDate: ?string, unSubmitDate: ?string, startDate: string, documents: array<FixtureDocument>}
 * @phpstan-type FixtureDocument array{id: int}
 * @phpstan-type FixtureOrder array{courtOrderUid: string, caseNumber: ?string, clientId: int, reports: array<FixtureReport>}
 * @phpstan-type FixtureUser array{email: string}
 * @phpstan-type FixtureDeputy array{firstName: string, lastName: string, email: string, postCode: string}
 * @phpstan-type FixtureClient array{id: int, lastName: ?string, caseNumber: ?string}
 * @phpstan-type Order array{order: CourtOrder, reports: array<Report>}
 * @phpstan-type OrderPair array<'pfa'|'hw', Order>
 * @phpstan-type FixtureJson array{users: array<string, FixtureUser>, orders: array<FixtureOrder>, client: FixtureClient}
 * @phpstan-type UserCreateSpec array{deputyType: string, userType: string}
 * @phpstan-type UserCreatePayload array<UserCreateSpec>
 */
class FixtureController extends AbstractController
{
    public function __construct(
        private readonly FixtureService $fixtureService,
        private readonly string $workspace
    ) {
    }

    /**
     * @return FixtureUser[]
     * @throws ValidationException
     */
    #[Route('/fixtures/users', name: 'fixtures_users', methods: ['POST'])]
    #[IsGranted(attribute: 'ROLE_SUPER_ADMIN')]
    public function users(Request $request): array
    {
        $this->checkIfAccessible();

        /** @var UserCreatePayload $payload */
        $payload = $request->getPayload()->all();

        $users = [];

        /** @var UserCreateSpec $userSpec */
        foreach ($payload as $userSpec) {
            $validatingSpec = new ValidatingArray($userSpec);

            $userType = $validatingSpec->getStringOrThrow('userType');
            $deputyType = $validatingSpec->getStringOrThrow('deputyType');

            $user = $this->fixtureService->instantiateOnlyUser(
                userType: UserType::from($userType),
                deputyType: DeputyType::from($deputyType)
            );

            $users[] = [
                'email' => $user->getEmail()
            ];
        }

        return $users;
    }

    /**
     * Creates a lay deputy with user account, a single submitted report, and an incomplete
     * current report
     *
     *  Expects body to contain:
     *  - deputyReference (string used in email etc.)
     *  - reportType ("OPG102", "OPG103", "OPG104"; defaults to "OPG103")
     *
     * @return FixtureJson
     * @throws ValidationException
     */
    #[Route('/fixtures/scenarios/laysimple', name: 'fixtures_scenarios_laysimple', methods: ['POST'])]
    #[IsGranted(attribute: 'ROLE_SUPER_ADMIN')]
    public function scenarioLaySimple(Request $request): array
    {
        $this->checkIfAccessible();

        $payload = new ValidatingArray($request->getPayload()->all());

        $deputyReference = $payload->getStringOrThrow('deputyReference');
        $reportTypeStr = $payload->getStringOrNull('reportType') ?? '';
        $reportType = CourtOrderReportType::tryFrom($reportTypeStr) ?? CourtOrderReportType::OPG103;

        $details = $this->fixtureService->instantiateScenario(
            new Scenario(
                new CourtOrderDescriptor(
                    new DeputySet(
                        new DeputyDescriptor($deputyReference)
                    ),
                    $reportType,
                    reportList: ReportList::manyReports()
                )
            )
        );

        return $this->jsonifyScenario($details);
    }

    /**
     * Creates a lay deputy with user account and a complete but unsubmitted report
     *
     * @return FixtureJson
     * @throws ValidationException|\DateInvalidOperationException
     */
    #[Route('/fixtures/scenarios/layreadytosubmit', name: 'fixtures_scenarios_layreadytosubmit', methods: ['POST'])]
    #[IsGranted(attribute: 'ROLE_SUPER_ADMIN')]
    public function scenarioLayReadyToSubmit(Request $request): array
    {
        $this->checkIfAccessible();

        $payload = new ValidatingArray($request->getPayload()->all());

        $deputyReference = $payload->getStringOrThrow('deputyReference');
        $reportTypeStr = $payload->getStringOrNull('reportType') ?? '';
        $reportType = CourtOrderReportType::tryFrom($reportTypeStr) ?? CourtOrderReportType::OPG102;

        // we set the madeDate to one year ago, so that submission of the report is permitted
        // (otherwise the report submission is blocked because it's not close enough to the due date)
        $madeDate = new \DateTimeImmutable()->sub(new \DateInterval('P1Y'));
        $details = $this->fixtureService->instantiateScenario(
            new Scenario(
                new CourtOrderDescriptor(
                    new DeputySet(
                        new DeputyDescriptor($deputyReference)
                    ),
                    $reportType,
                    $madeDate,
                    reportList: ReportList::oneUnsubmittedReport($madeDate, true)
                )
            )
        );

        return $this->jsonifyScenario($details);
    }

    /**
     * Creates a lay deputy with user account and a complete but unsubmitted report;
     * the report has documents attached but those documents have no objects in S3.
     *
     * @return FixtureJson
     * @throws ValidationException|\DateInvalidOperationException
     */
    #[Route('/fixtures/scenarios/layreadytosubmit/expireds3objects', name: 'fixtures_scenarios_layreadytosubmit_expireds3objects', methods: ['POST'])]
    #[IsGranted(attribute: 'ROLE_SUPER_ADMIN')]
    public function scenarioLayReadyToSubmitExpiredS3Objects(Request $request): array
    {
        $this->checkIfAccessible();

        $payload = new ValidatingArray($request->getPayload()->all());

        $deputyReference = $payload->getStringOrThrow('deputyReference');
        $reportTypeStr = $payload->getStringOrNull('reportType') ?? '';

        /** @var string[] $supportingDocumentNames */
        $supportingDocumentNames = $payload->getArrayOrDefault('supportingDocumentNames', ['receipt1.pdf', 'receipt2.pdf']);

        $reportType = CourtOrderReportType::tryFrom($reportTypeStr) ?? CourtOrderReportType::OPG102;
        $madeDate = new \DateTimeImmutable()->sub(new \DateInterval('P1Y'));

        $details = $this->fixtureService->instantiateScenario(
            new Scenario(
                new CourtOrderDescriptor(
                    new DeputySet(
                        new DeputyDescriptor($deputyReference)
                    ),
                    $reportType,
                    $madeDate,
                    reportList: new ReportList(true, new ReportDescriptor($madeDate, supportingDocumentsWithoutS3Objects: $supportingDocumentNames)),
                )
            )
        );

        return $this->jsonifyScenario($details);
    }

    /**
     * Create one or more court orders with associated deputies and reports, all associated with the same
     * client.
     * Set `single` to false with OPG102 or OPG103 to create a hybrid pair that shares its reports.
     * Set `dual` to true with OPG102 or OPG103 to create a dual pair (PFA and HW orders with separate reports).
     */
    #[Route('/fixtures/scenarios/generic', name: 'fixtures_scenarios_generic', methods: ['POST'])]
    #[IsGranted(attribute: 'ROLE_SUPER_ADMIN')]
    public function scenarioGeneric(Request $request): array
    {
        $this->checkIfAccessible();

        $courtOrderPayloads = $request->getPayload()->all();

        if (empty($courtOrderPayloads)) {
            throw new \DomainException('No court order payloads provided');
        }

        $startDate = new \DateTimeImmutable();

        $persons = ['users' => [], 'deputies' => [], 'organisations' => []];
        $previous = null;
        $current = null;

        /** @var array $courtOrderPayload */
        foreach ($courtOrderPayloads as $courtOrderPayload) {
            $startDate = $startDate->sub(new \DateInterval('P1Y'));

            $courtOrder = $this->convertPayload(new ValidatingArray($courtOrderPayload), $startDate);

            $current = new Scenario($courtOrder, $previous);

            $previous = $current;
        }

        $scenario = $this->fixtureService->instantiateScenario($current, $persons);

        return $this->jsonifyScenario($scenario);
    }

    /**
     * @return FixtureJson
     */
    private function jsonifyScenario(array $scenario): array
    {
        /** @var OrderPair[] $orderPairs */
        $orderPairs = $scenario['orders'] ?? [];

        /** @var array $persons */
        $persons = $scenario['persons'] ?? [];

        /** @var User[] $users */
        $users = $persons['users'] ?? [];

        /** @var Deputy[] $deputies */
        $deputies = $persons['deputies'] ?? [];

        /** @var Client $client */
        $client = $scenario['client'] ?? null;
        if ($client === null) {
            throw new \DomainException('Scenario did not generate a client');
        }

        /** @var FixtureClient $fixtureClient */
        $fixtureClient = [
            'id' => $client->getId(),
            'lastName' => $client->getLastname(),
            'caseNumber' => $client->getCaseNumber()
        ];

        /** @var array<string, FixtureUser> $fixtureUsers */
        $fixtureUsers = array_map(function (User $user) {
            return ['email' => $user->getEmail()];
        }, $users);

        /** @var array<string, FixtureDeputy> $fixtureDeputies */
        $fixtureDeputies = array_map(function (Deputy $deputy) {
            return [
                'firstName' => $deputy->getFirstname(),
                'lastName' => $deputy->getLastname(),
                'postCode' => $deputy->getAddressPostcode(),
                'email' => $deputy->getEmail1()
            ];
        }, $deputies);

        /** @var FixtureOrder[] $fixtureOrders */
        $fixtureOrders = [];

        /** @var OrderPair $orderPair */
        foreach ($orderPairs as $orderPair) {
            foreach (['pfa', 'hw'] as $orderType) {
                /** @var array{order: CourtOrder, reports: Report[]} $order */
                $order = $orderPair[$orderType] ?? null;

                if ($order !== null) {
                    $reports = array_map(fn ($report) => [
                        'id' => $report->getId(),
                        'submitted' => $report->getSubmitted(),
                        'submitDate' => $report->getSubmitDate()?->format('Y-m-d') ?? null,
                        'unSubmitDate' => $report->getUnSubmitDate()?->format('Y-m-d') ?? null,
                        'startDate' => $report->getStartDate()->format('Y-m-d'),
                        'type' => $report->getType(),
                        'documents' => array_map(fn ($document) => ['id' => $document->getId()], $report->getDocuments()->toArray()),
                    ], $order['reports']);

                    /** @var CourtOrder $courtOrder */
                    $courtOrder = $order['order'];

                    $fixtureOrders[] = [
                        'courtOrderUid' => $courtOrder->getCourtOrderUid(),
                        'caseNumber' => $client->getCaseNumber(),
                        'clientId' => $client->getId(),
                        'reports' => $reports,
                    ];
                }
            }
        }

        return [
            'users' => $fixtureUsers,
            'deputies' => $fixtureDeputies,
            'orders' => $fixtureOrders,
            'client' => $fixtureClient
        ];
    }

    private function checkIfAccessible(): void
    {
        if ($this->workspace === 'production') {
            throw new \RuntimeException('User not found', 404);
        }
    }

    // see OrderSpec in playwright fixtures for the $courtOrderPayload structure (usually a POST request body)
    private function convertPayload(ValidatingArray $courtOrderPayload, \DateTimeImmutable $startDate): CourtOrderDescriptor
    {
        $deputyDescriptors = [];

        /** @var array $deputyPayload */
        foreach ($courtOrderPayload->getArrayOrDefault('deputies', []) as $deputyPayload) {
            $deputy = new ValidatingArray($deputyPayload);
            $deputyType = DeputyType::tryFrom($deputy->getStringOrDefault('type', '')) ?? DeputyType::LAY;
            $deputyHasRegistered = $deputy->getBooleanOrDefault('hasRegistered', false);
            $deputyDescriptors[] = new DeputyDescriptor($deputy->getStringOrThrow('ref'), $deputyType, hasRegistered: $deputyHasRegistered);
        }

        $reportType = CourtOrderReportType::tryFrom($courtOrderPayload->getStringOrDefault('reportType', ''))
            ?? CourtOrderReportType::OPG102;

        $reportDescriptors = [];

        /** @var array $reportPayload */
        foreach ($courtOrderPayload->getArrayOrDefault('reports', []) as $reportPayload) {
            $report = new ValidatingArray($reportPayload);

            $startDateStr = $report->getStringOrNull('startDate');
            if ($startDateStr !== null) {
                $startDate = new \DateTimeImmutable($startDateStr);
            }

            $submitDateStr = $report->getStringOrNull('submitDate');
            $submitDate = $submitDateStr === null ? null : new \DateTimeImmutable($submitDateStr);

            $unSubmitDateStr = $report->getStringOrNull('unSubmitDate');
            $unSubmitDate = $unSubmitDateStr === null ? null : new \DateTimeImmutable($unSubmitDateStr);

            $submitted = $report->getBooleanOrDefault('submitted', $submitDate !== null);

            $reportDescriptors[] = new ReportDescriptor(
                startDate: $startDate,
                submitDate: $submitDate,
                unSubmitDate: $unSubmitDate,
                submitted: $submitted
            );
        }

        $deputySet = new DeputySet(...$deputyDescriptors);
        $dual = $courtOrderPayload->getBooleanOrDefault('dual', false);

        return new CourtOrderDescriptor(
            deputySet: $deputySet,
            reportType: $reportType,
            active: $courtOrderPayload->getBooleanOrDefault('active', true),
            single: !$dual && $courtOrderPayload->getBooleanOrDefault('single', true),
            siblingDeputySet: $dual ? $deputySet : null,
            reportList: new ReportList(true, ...$reportDescriptors)
        );
    }
}
