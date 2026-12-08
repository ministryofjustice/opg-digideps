<?php

declare(strict_types=1);

namespace OPG\Digideps\Frontend\Controller;

use OPG\Digideps\Frontend\Entity\Client;
use OPG\Digideps\Frontend\Service\Client\Internal\ClientApi;
use OPG\Digideps\Frontend\Service\Client\Internal\DeputyApi;
use OPG\Digideps\Frontend\Service\CourtOrderService;
use Symfony\Bridge\Twig\Attribute\Template;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

#[Route(path: '/courtorder')]
class CourtOrderController extends AbstractController
{
    public function __construct(
        private readonly CourtOrderService $courtOrderService,
        private readonly ClientApi $clientApi,
        private readonly DeputyApi $deputyApi,
    ) {
    }

    /**
     * Show the waiting message.
     */
    #[Route(path: '/waiting', name: 'courtorders_waiting', methods: ['GET'])]
    #[Template('@App/Index/account-setup-in-progress.html.twig')]
    public function wait(): array
    {
        return [];
    }

    /**
     * Get a court order by its UID.
     */
    #[Route(path: '/{courtOrderUid}', name: 'courtorder_by_uid', requirements: ['courtOrderUid' => '\d+'], methods: ['GET'])]
    #[Template('@App/CourtOrder/index.html.twig')]
    public function getOrderByUid(string $courtOrderUid): array
    {
        $courtOrder = $this->courtOrderService->getByUid($courtOrderUid);
        /** @var Client $client */
        $client = $this->clientApi->getById($courtOrder->getClient()->getId());

        $templateValues = [
            'coDeputies' => $courtOrder->getCoDeputies(),
            'courtOrder' => $courtOrder,
            'reportType' => $courtOrder->getActiveReportType(),
            'client' => $client,
        ];

        return $templateValues;
    }

    /**
     * Show court orders and reports for the currently-logged in deputy.
     * Redirects if no court orders or a single court order.
     */
    #[Route(path: '/choose-a-court-order', name: 'courtorders_for_deputy', methods: ['GET'])]
    #[Template('@App/Index/choose-a-court-order.html.twig')]
    public function getAllDeputyCourtOrders(): Response|array
    {
        // structure of returned data can be found in api/app/src/Service/DeputyService.php, findReportsInfoByUid()
        $results = $this->deputyApi->findAllDeputyCourtOrdersForCurrentDeputy();

        if (is_null($results) || count($results) === 0) {
            return $this->redirectToRoute('courtorders_waiting');
        }

        if (count($results) === 1) {
            return $this->redirectToRoute('courtorder_by_uid', ['courtOrderUid' => $results[0]['courtOrderLink']]);
        }

        return ['deputyships' => $results];
    }
}
