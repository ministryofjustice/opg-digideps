<?php

declare(strict_types=1);

use JMS\Serializer\DeserializationContext;
use JMS\Serializer\SerializationContext;
use JMS\Serializer\SerializerBuilder;
use OPG\Digideps\Frontend\Entity\Client;
use OPG\Digideps\Frontend\Entity\CourtOrder;
use OPG\Digideps\Frontend\Entity\Deputy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ClientTest extends TestCase
{
    public function testCourtOrdersAccessors(): void
    {
        $client = new Client();
        self::assertSame([], $client->getCourtOrders());

        $courtOrders = [new CourtOrder(), new CourtOrder()];
        self::assertSame($client, $client->setCourtOrders($courtOrders));
        self::assertSame($courtOrders, $client->getCourtOrders());

        $replacement = [new CourtOrder()];
        $client->setCourtOrders($replacement);
        self::assertSame($replacement, $client->getCourtOrders());

        $client->setCourtOrders([]);
        self::assertSame([], $client->getCourtOrders());
    }

    public function testCourtOrdersSerialization(): void
    {
        $serializer = SerializerBuilder::create()->build();
        $client = $serializer->deserialize(
            '{"court_orders":[{"court_order_uid":"PFA-123"}]}',
            Client::class,
            'json'
        );

        self::assertInstanceOf(Client::class, $client);
        $courtOrders = $client->getCourtOrders();
        self::assertCount(1, $courtOrders);
        self::assertInstanceOf(CourtOrder::class, $courtOrders[0]);
        self::assertSame('PFA-123', $courtOrders[0]->getCourtOrderUid());

        /** @var array{court_orders: array<array{court_order_uid: string}>} $data */
        $data = json_decode($serializer->serialize($client, 'json'), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame('PFA-123', $data['court_orders'][0]['court_order_uid']);
    }

    public function testPossibleReportReplacementsSerializationUsesReportIdKeys(): void
    {
        $serializer = SerializerBuilder::create()->build();
        $client = $serializer->deserialize(
            '{"possible_report_replacements":[{"replaceReportId":11,"withReportId":22}]}',
            Client::class,
            'json',
            DeserializationContext::create()->setGroups(['client'])
        );

        self::assertInstanceOf(Client::class, $client);
        $expected = [['replaceReportId' => 11, 'withReportId' => 22]];
        self::assertSame($expected, $client->getPossibleReportReplacements());

        $data = json_decode(
            $serializer->serialize($client, 'json', SerializationContext::create()->setGroups(['client'])),
            true,
            flags: JSON_THROW_ON_ERROR
        );
        self::assertIsArray($data);
        self::assertSame($expected, $data['possible_report_replacements']);
    }

    public function testHasProDeputy(): void
    {
        $deputy = new Deputy();
        $deputy->deputyType = 'PRO';

        $activeCourtOrder = new CourtOrder();
        $activeCourtOrder->setStatus('ACTIVE');

        $inactiveCourtOrder = new CourtOrder();
        $inactiveCourtOrder->setStatus('CLOSED');

        $client = new Client();
        $client->setCourtOrders([$activeCourtOrder, $inactiveCourtOrder]);

        // deputy only active on the inactive court order
        $activeCourtOrder->setActiveDeputies([]);
        $inactiveCourtOrder->setActiveDeputies([$deputy]);
        self::assertFalse($client->hasProDeputy());

        // deputy only active on the active court order
        $activeCourtOrder->setActiveDeputies([$deputy]);
        $inactiveCourtOrder->setActiveDeputies([]);
        self::assertTrue($client->hasProDeputy());

        // deputy active on both court orders
        $activeCourtOrder->setActiveDeputies([$deputy]);
        $inactiveCourtOrder->setActiveDeputies([]);
        self::assertTrue($client->hasProDeputy());
    }

    public function testHasPaDeputy(): void
    {
        $deputy = new Deputy();
        $deputy->deputyType = 'PA';

        $activeCourtOrder = new CourtOrder();
        $activeCourtOrder->setStatus('ACTIVE');

        $inactiveCourtOrder = new CourtOrder();
        $inactiveCourtOrder->setStatus('CLOSED');

        $client = new Client();
        $client->setCourtOrders([$activeCourtOrder, $inactiveCourtOrder]);

        // deputy only active on the inactive court order
        $activeCourtOrder->setActiveDeputies([]);
        $inactiveCourtOrder->setActiveDeputies([$deputy]);
        self::assertFalse($client->hasPaDeputy());

        // deputy only active on the active court order
        $activeCourtOrder->setActiveDeputies([$deputy]);
        $inactiveCourtOrder->setActiveDeputies([]);
        self::assertTrue($client->hasPaDeputy());

        // deputy active on both court orders
        $activeCourtOrder->setActiveDeputies([$deputy]);
        $inactiveCourtOrder->setActiveDeputies([]);
        self::assertTrue($client->hasPaDeputy());
    }

    public static function courtOrderCombos(): array
    {
        return [
            ['hwPresent' => false, 'hwActive' => false, 'pfaPresent' => false, 'pfaActive' => false],
            ['hwPresent' => true,  'hwActive' => false, 'pfaPresent' => false, 'pfaActive' => false],
            ['hwPresent' => false, 'hwActive' => true,  'pfaPresent' => false, 'pfaActive' => false],
            ['hwPresent' => true,  'hwActive' => true,  'pfaPresent' => false, 'pfaActive' => false],
            ['hwPresent' => false, 'hwActive' => false, 'pfaPresent' => true,  'pfaActive' => false],
            ['hwPresent' => true,  'hwActive' => false, 'pfaPresent' => true,  'pfaActive' => false],
            ['hwPresent' => false, 'hwActive' => true,  'pfaPresent' => true,  'pfaActive' => false],
            ['hwPresent' => true,  'hwActive' => true,  'pfaPresent' => true,  'pfaActive' => false],
            ['hwPresent' => false, 'hwActive' => false, 'pfaPresent' => false, 'pfaActive' => true],
            ['hwPresent' => true,  'hwActive' => false, 'pfaPresent' => false, 'pfaActive' => true],
            ['hwPresent' => false, 'hwActive' => true,  'pfaPresent' => false, 'pfaActive' => true],
            ['hwPresent' => true,  'hwActive' => true,  'pfaPresent' => false, 'pfaActive' => true],
            ['hwPresent' => false, 'hwActive' => false, 'pfaPresent' => true,  'pfaActive' => true],
            ['hwPresent' => true,  'hwActive' => false, 'pfaPresent' => true,  'pfaActive' => true],
            ['hwPresent' => false, 'hwActive' => true,  'pfaPresent' => true,  'pfaActive' => true],
            ['hwPresent' => true,  'hwActive' => true,  'pfaPresent' => true,  'pfaActive' => true]
        ];
    }

    #[DataProvider('courtOrderCombos')]
    public function testHasHwCourtOrder(bool $hwPresent, bool $hwActive, bool $pfaPresent, bool $pfaActive): void
    {
        $hwCourtOrder = new CourtOrder();
        $hwCourtOrder->setOrderType('hw');
        $hwCourtOrder->setStatus($hwActive ? 'ACTIVE' : 'CLOSED');

        $pfaCourtOrder = new CourtOrder();
        $pfaCourtOrder->setOrderType('pfa');
        $pfaCourtOrder->setStatus($pfaActive ? 'ACTIVE' : 'CLOSED');

        $client = new Client();

        $courtOrders = [];

        if ($hwPresent) {
            $courtOrders[] = $hwCourtOrder;
        }
        if ($pfaPresent) {
            $courtOrders[] = $pfaCourtOrder;
        }

        $client->setCourtOrders($courtOrders);

        self::assertEquals($hwPresent && $hwActive, $client->hasHwCourtOrder());
    }
}
