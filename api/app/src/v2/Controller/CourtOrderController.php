<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\v2\Controller;

use OPG\Digideps\Backend\Domain\CourtOrder\CourtOrderService;
use OPG\Digideps\Backend\Entity\User;
use JMS\Serializer\SerializationContext;
use JMS\Serializer\SerializerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Show court order data to deputies.
 */
#[Route('/courtorder')]
class CourtOrderController extends AbstractController
{
    use ControllerTrait;

    public function __construct(
        private readonly CourtOrderService $courtOrderService,
        private readonly SerializerInterface $serializer,
    ) {
    }

    /**
     * Get a court order by UID, but only if the logged-in deputy is associated with it.
     *
     * Note that reports are not returned in a guaranteed order, so the "submitted" property, or possibly null
     * submit_date and un_submit_date, should be used to determine whether the report has been submitted.
     *
     * path on API = /v2/courtorder/<UID>
     */
    #[Route('/{uid}', requirements: ['uid' => '\w+'], methods: ['GET'])]
    #[IsGranted(attribute: 'ROLE_DEPUTY')]
    public function getByUid(string $uid): JsonResponse
    {
        /** @var ?User $user */
        $user = $this->getUser();

        $courtOrderData = $this->courtOrderService->getCourtOrderData($uid, $user);
        // NB we are returning a 404 if the user does not have permission to see the court order,
        // rather than returning a 403 or similar, as the latter might reveal information about whether the court order
        // UID exists or not (a 403 would imply the resource exists but the user doesn't have permission to see it)
        if (is_null($courtOrderData)) {
            return $this->buildNotFoundResponse('Could not find court order');
        }

        $ctx = SerializationContext::create()
            ->setSerializeNull(true);

        $data = $this->serializer->serialize([
            'success' => true,
            'data' => $courtOrderData,
            'code' => 200,
        ], 'json', $ctx);

        return new JsonResponse(data: $data, json: true);
    }
}
