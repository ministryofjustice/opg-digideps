<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Backend\Unit\v2\Assembler;

use OPG\Digideps\Backend\Entity\Organisation;
use OPG\Digideps\Backend\v2\Assembler\ClientAssembler;
use OPG\Digideps\Backend\v2\Assembler\OrganisationAssembler;
use OPG\Digideps\Backend\v2\Assembler\UserAssembler;
use PHPUnit\Framework\TestCase;

class OrganisationAssemblerTest extends TestCase
{
    public function testUsesSuppliedCountsWithoutLoadingRelationships(): void
    {
        $organisation = self::createMock(Organisation::class);
        $organisation->method('getId')->willReturn(12);
        $organisation->method('getName')->willReturn('Organisation');
        $organisation->method('getEmailIdentifier')->willReturn('example.org');
        $organisation->method('isActivated')->willReturn(true);
        $organisation->expects(self::never())->method('getClients');
        $organisation->expects(self::never())->method('getUsers');
        $organisation->expects(self::never())->method('getTotalClientCount');
        $organisation->expects(self::never())->method('getTotalUserCount');

        $assembler = new OrganisationAssembler(
            self::createStub(UserAssembler::class),
            self::createStub(ClientAssembler::class)
        );

        $dto = $assembler->assembleFromEntity($organisation, 300, 20);

        self::assertSame(12, $dto->getId());
        self::assertSame('Organisation', $dto->getName());
        self::assertSame('example.org', $dto->getEmailIdentifier());
        self::assertTrue($dto->isActivated());
        self::assertSame(300, $dto->getTotalClientCount());
        self::assertSame(20, $dto->getTotalUserCount());
    }
}
