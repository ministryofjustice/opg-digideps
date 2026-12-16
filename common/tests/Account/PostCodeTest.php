<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Common\Account;

use OPG\Digideps\Common\Account\PostCode;
use PHPUnit\Framework\TestCase;

class PostCodeTest extends TestCase
{
    public function testCanonicalise(): void
    {
        $this->assertSame('', PostCode::canonicalise(''));
        $this->assertSame('A', PostCode::canonicalise('a'));
        $this->assertSame('AB', PostCode::canonicalise('ab'));
        $this->assertSame('ABC', PostCode::canonicalise('abc'));
        $this->assertSame('A BCD', PostCode::canonicalise('abcd'));
        $this->assertSame('AB CDE', PostCode::canonicalise('abcde'));
        $this->assertSame('ABC DEF', PostCode::canonicalise('abcdef'));
    }

    public function testIsValid(): void
    {
        $this->assertFalse(PostCode::isValid(''));
        $this->assertFalse(PostCode::isValid('1'));
        $this->assertTrue(PostCode::isValid('12'));
        $this->assertTrue(PostCode::isValid('1234567890'));
        $this->assertFalse(PostCode::isValid('12345678900'));
    }
}
