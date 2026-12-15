<?php

declare(strict_types=1);

namespace App\Tests\Integration\Entity;

use JMS\Serializer\SerializerInterface;
use OPG\Digideps\Frontend\Entity\Client;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class ClientIntegrationTest extends KernelTestCase
{
    public function testDeserializesMultipleOrganisationsFromApiResponse(): void
    {
        /** @var SerializerInterface $serializer */
        $serializer = self::bootKernel(['debug' => false])->getContainer()->get('jms_serializer');

        /** @var Client $client */
        $client = $serializer->deserialize(
            '{"id":42,"organisations":[{"id":1,"name":"First","email_identifier":"first.example","is_activated":true},{"id":2,"name":"Second","email_identifier":"second.example","is_activated":false}]}',
            Client::class,
            'json'
        );

        $orgs = $client->getOrganisations();

        self::assertCount(2, $orgs);

        self::assertSame([1, 2], array_map(
            fn ($organisation) => $organisation->getId(),
            $orgs
        ));

        self::assertSame(['First', 'Second'], array_map(
            fn ($organisation) => $organisation->getName(),
            $orgs
        ));
    }
}
