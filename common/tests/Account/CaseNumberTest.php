<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Common\Account;

use OPG\Digideps\Common\Account\CaseNumber;
use PHPUnit\Framework\TestCase;

class CaseNumberTest extends TestCase
{
    public function testCanonicalise(): void
    {
        $this->assertSame('12345678', CaseNumber::canonicalise('12345678'));
        $this->assertSame('1234567t', CaseNumber::canonicalise('1234567T'));
        $this->assertSame('1234567t', CaseNumber::canonicalise('1234567T90'));
        $this->assertSame('12345678', CaseNumber::canonicalise('1234567890'));
    }

    public function testIsValid(): void
    {
        $this->assertFalse(CaseNumber::isValid('1234567'));
        $this->assertTrue(CaseNumber::isValid('12345678'));
        $this->assertTrue(CaseNumber::isValid('1234567T'));
        $this->assertFalse(CaseNumber::isValid('123456789'));
        $this->assertFalse(CaseNumber::isValid('1234567T90'));
        $this->assertTrue(CaseNumber::isValid('1234567890'));
        $this->assertFalse(CaseNumber::isValid('12345678900'));
    }
}
