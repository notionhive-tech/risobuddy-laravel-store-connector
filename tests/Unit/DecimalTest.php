<?php

namespace RisoBuddy\Connector\Tests\Unit;

use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\TestCase;
use RisoBuddy\Connector\Decimal;

class DecimalTest extends TestCase
{
    public function test_adds_and_multiplies_without_rounding_errors(): void
    {
        $this->assertSame('0.30', Decimal::addMoney('BDT', ['amount' => '0.1', 'currency' => 'BDT'], ['amount' => '0.2', 'currency' => 'BDT'])['amount']);
        $this->assertSame('1350.00', Decimal::multiplyMoney(['amount' => '450', 'currency' => 'BDT'], 3)['amount']);
        $this->assertSame('0.125', Decimal::fromUnits(1250));
        $this->assertSame('12.3456', Decimal::fromUnits(123456));
        $this->assertSame('0.00', Decimal::addMoney('BDT')['amount']);
    }

    public function test_compares_amounts_written_differently(): void
    {
        $this->assertSame(0, Decimal::compare('450', '450.0000'));
        $this->assertSame(-1, Decimal::compare('99.99', '100'));
        $this->assertTrue(Decimal::sameMoney(['amount' => '960', 'currency' => 'BDT'], ['amount' => '960.00', 'currency' => 'BDT']));
        $this->assertFalse(Decimal::sameMoney(['amount' => '960', 'currency' => 'BDT'], ['amount' => '960', 'currency' => 'USD']));
    }

    public function test_refuses_what_the_contract_does_not_allow(): void
    {
        $this->assertFalse(Decimal::isDecimal('450.00'."\n"));
        $this->assertFalse(Decimal::isDecimal('-1'));
        $this->assertFalse(Decimal::isDecimal('1.23456'));
        $this->assertFalse(Decimal::isDecimal(450.0));
        $this->assertTrue(Decimal::isDecimal('999999999999.9999'));

        $this->expectException(InvalidArgumentException::class);
        Decimal::addMoney('BDT', ['amount' => '1', 'currency' => 'USD']);
    }

    public function test_refuses_amounts_too_large_for_the_contract(): void
    {
        $this->expectException(OverflowException::class);
        Decimal::multiplyMoney(['amount' => '999999999999.00', 'currency' => 'BDT'], 1000);
    }
}
