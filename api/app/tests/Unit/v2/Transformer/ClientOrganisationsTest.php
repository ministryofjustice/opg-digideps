<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Backend\Unit\v2\Transformer;

use OPG\Digideps\Backend\Entity\Client;
use OPG\Digideps\Backend\Entity\CourtOrder;
use OPG\Digideps\Backend\Entity\CourtOrderDeputy;
use OPG\Digideps\Backend\Entity\Deputy;
use OPG\Digideps\Backend\Entity\Organisation;
use OPG\Digideps\Backend\v2\Assembler\ClientAssembler;
use OPG\Digideps\Backend\v2\Assembler\DeputyAssembler;
use OPG\Digideps\Backend\v2\Assembler\Report\ReportSummaryAssembler;
use OPG\Digideps\Backend\v2\DTO\ClientDto;
use OPG\Digideps\Backend\v2\Transformer\ClientTransformer;
use OPG\Digideps\Backend\v2\Transformer\DeputyTransformer;
use OPG\Digideps\Backend\v2\Transformer\ReportTransformer;
use OPG\Digideps\Common\CourtOrder\CourtOrderKind;
use OPG\Digideps\Common\CourtOrder\CourtOrderReportType;
use OPG\Digideps\Common\CourtOrder\CourtOrderType;
use OPG\Digideps\Common\Deputy\DeputyType;
use PHPUnit\Framework\TestCase;

final class ClientOrganisationsTest extends TestCase
{
    public function testClientOrganisationsAreDerivedAndDeduplicated(): void
    {
        $client = new Client('74582372');
        $active = new Organisation('Active', 'active.example', true)->setId(1);
        $inactive = new Organisation('Inactive', 'inactive.example', false)->setId(2);
        $past = new Organisation('Past', 'past.example', true)->setId(3);
        $removed = new Organisation('Removed', 'removed.example', true)->setId(4);
        $order = $this->createOrder($client);
        $this->addDeputy($order, $active);
        $this->addDeputy($order, $active);
        $this->addDeputy($order, $inactive);
        $this->addDeputy($order, $removed, false);
        $pastOrder = $this->createOrder($client, 'DISCHARGED');
        $this->addDeputy($pastOrder, $past);

        $assembler = new ClientAssembler(
            $this->createStub(ReportSummaryAssembler::class),
            $this->createStub(DeputyAssembler::class)
        );
        $dto = new ClientDto()->setOrganisations($assembler->assembleOrganisationsFromEntity($client));
        $transformer = new ClientTransformer(
            $this->createStub(ReportTransformer::class),
            $this->createStub(DeputyTransformer::class)
        );

        self::assertSame([$active], $client->getOrganisations());
        self::assertSame([
            ['id' => 1, 'name' => 'Active', 'email_identifier' => 'active.example', 'is_activated' => true],
            ['id' => 2, 'name' => 'Inactive', 'email_identifier' => 'inactive.example', 'is_activated' => false],
        ], $transformer->transform($dto)['organisations']);
        self::assertArrayNotHasKey('organisation', $transformer->transform($dto));
        self::assertArrayNotHasKey('organisations', $transformer->transform($dto, ['organisations']));
    }

    public function testLoadedEmptyOrganisationsAreReturnedAsAnEmptyList(): void
    {
        $transformer = new ClientTransformer(
            $this->createStub(ReportTransformer::class),
            $this->createStub(DeputyTransformer::class)
        );

        self::assertSame([], $transformer->transform(new ClientDto()->setOrganisations([]))['organisations']);
        self::assertArrayNotHasKey('organisations', $transformer->transform(new ClientDto()));
    }

    private function createOrder(Client $client, string $status = 'ACTIVE'): CourtOrder
    {
        $order = new CourtOrder(
            '',
            CourtOrderType::PFA,
            CourtOrderReportType::OPG102,
            CourtOrderKind::Single,
            new \DateTime(),
            $client,
            $status
        );
        $client->addCourtOrder($order);

        return $order;
    }

    private function addDeputy(CourtOrder $order, Organisation $organisation, bool $isActive = true): void
    {
        $deputy = new Deputy('', DeputyType::LAY, '', '')->setOrganisation($organisation);
        $relationship = new CourtOrderDeputy()->setCourtOrder($order)->setDeputy($deputy)->setIsActive($isActive);
        $order->getDeputyRelationships()->add($relationship);
    }
}
