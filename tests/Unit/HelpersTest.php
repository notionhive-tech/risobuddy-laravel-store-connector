<?php

namespace RisoBuddy\Connector\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RisoBuddy\Connector\Helpers;

class HelpersTest extends TestCase
{
    private function variant(string $color, string $size, string $amount, bool $inStock = true): array
    {
        return [
            'attributes' => ['color' => $color, 'size' => $size],
            'price' => ['amount' => $amount, 'currency' => 'BDT'],
            'inStock' => $inStock,
        ];
    }

    public function test_filters_must_match_the_same_variant(): void
    {
        $shirt = ['variants' => [$this->variant('black', 'L', '450'), $this->variant('red', 'XL', '520')]];

        $this->assertFalse(Helpers::productMatches($shirt, ['attributes' => ['color' => 'black', 'size' => 'XL']]));
        $this->assertTrue(Helpers::productMatches($shirt, ['attributes' => ['color' => 'Black', 'size' => 'l']]));
        $this->assertFalse(Helpers::productMatches($shirt, ['attributes' => ['color' => 'red'], 'price' => ['max' => '500', 'currency' => 'BDT']]));
        $this->assertTrue(Helpers::productMatches($shirt, ['price' => ['min' => '500', 'max' => '520.00', 'currency' => 'BDT']]));
        $this->assertFalse(Helpers::productMatches($shirt, ['price' => ['max' => '1000', 'currency' => 'USD']]));
        $this->assertFalse(Helpers::productMatches(
            ['variants' => [$this->variant('black', 'L', '450', inStock: false)]],
            ['attributes' => ['color' => 'black'], 'inStockOnly' => true],
        ));
    }

    public function test_lists_a_category_with_its_subcategories(): void
    {
        $categories = [
            ['code' => 'clothing'],
            ['code' => 'shirts', 'parentCode' => 'clothing'],
            ['code' => 'polo', 'parentCode' => 'shirts'],
            ['code' => 'home'],
        ];

        $this->assertSame(['clothing', 'shirts', 'polo'], Helpers::categoryAndChildren($categories, 'clothing'));
        $this->assertSame(['home'], Helpers::categoryAndChildren($categories, 'home'));
    }

    public function test_pages_a_list(): void
    {
        $this->assertSame(['items' => [1, 2], 'nextPage' => '2'], Helpers::pageOf([1, 2, 3], ['limit' => 2]));
        $this->assertSame(['items' => [3], 'nextPage' => null], Helpers::pageOf([1, 2, 3], ['limit' => 2, 'page' => '2']));
        $this->assertSame(0, Helpers::offset(['page' => 'nonsense']));
    }

    public function test_summarizes_variants_with_the_lowest_price(): void
    {
        $summary = Helpers::summarizeVariants([
            $this->variant('red', 'XL', '520', inStock: false),
            $this->variant('black', 'L', '450', inStock: false),
        ]);

        $this->assertSame('450', $summary['price']['amount']);
        $this->assertFalse($summary['inStock']);
    }

    public function test_compares_phone_numbers_written_differently(): void
    {
        $this->assertTrue(Helpers::samePhone('+880 1712-345678', '01712345678'));
        $this->assertTrue(Helpers::samePhone('+8801712345678', '8801712345678'));
        $this->assertFalse(Helpers::samePhone('+8801712345678', '01712345679'));
        $this->assertFalse(Helpers::samePhone('+8801712345678', '5678'));
        $this->assertFalse(Helpers::samePhone('', ''));
    }

    public function test_turns_html_into_plain_text(): void
    {
        $this->assertSame(
            "100% cotton & soft.\nMachine wash < 30°C.",
            Helpers::plainText('<p>100% cotton &amp; soft.</p><script>alert(1)</script><p>Machine&nbsp;wash &lt; 30°C.</p>'),
        );
        $this->assertSame('abc', Helpers::plainText('<b>abcdef</b>', 3));
    }
}
