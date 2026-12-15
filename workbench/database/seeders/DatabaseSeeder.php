<?php

namespace Workbench\Database\Seeders;

use Illuminate\Database\Seeder;
use Workbench\App\Models\Category;
use Workbench\App\Models\Product;

/**
 * The example shop's catalogue: the same products as the Node connector's example shop, with a
 * sale price, sold-out variants and an unpublished product.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['code' => 'clothing', 'label' => 'Clothing', 'parent_code' => null],
            ['code' => 't-shirt', 'label' => 'T-Shirts', 'parent_code' => 'clothing'],
            ['code' => 'polo', 'label' => 'Polo Shirts', 'parent_code' => 'clothing'],
            ['code' => 'hoodie', 'label' => 'Hoodies', 'parent_code' => 'clothing'],
            ['code' => 'home', 'label' => 'Home', 'parent_code' => null],
        ] as $category) {
            Category::create($category);
        }

        $products = [
            [
                'id' => 101, 'slug' => 'classic-cotton-t-shirt', 'name' => 'Classic Cotton T-Shirt',
                'description_html' => '<p>100% cotton, regular fit.</p><p>Machine wash cold.</p>',
                'category_code' => 't-shirt', 'material' => 'cotton', 'published' => true,
                'variants' => [
                    ['id' => '101-BLK-M', 'sku' => 'CT-BLK-M', 'color' => 'black', 'size' => 'M', 'price_cents' => 52000, 'sale_price_cents' => 45000, 'stock' => 12],
                    ['id' => '101-BLK-L', 'sku' => 'CT-BLK-L', 'color' => 'black', 'size' => 'L', 'price_cents' => 52000, 'sale_price_cents' => 45000, 'stock' => 4],
                    ['id' => '101-RED-XL', 'sku' => 'CT-RED-XL', 'color' => 'red', 'size' => 'XL', 'price_cents' => 52000, 'stock' => 7],
                    ['id' => '101-WHT-L', 'sku' => 'CT-WHT-L', 'color' => 'white', 'size' => 'L', 'price_cents' => 52000, 'stock' => 0],
                ],
            ],
            [
                'id' => 102, 'slug' => 'pique-polo-shirt', 'name' => 'Piqué Polo Shirt',
                'description_html' => '<p>Breathable piqué cotton with a ribbed collar.</p>',
                'category_code' => 'polo', 'material' => 'cotton', 'published' => true,
                'variants' => [
                    ['id' => '102-NVY-L', 'sku' => 'PP-NVY-L', 'color' => 'navy', 'size' => 'L', 'price_cents' => 89000, 'stock' => 9],
                    ['id' => '102-NVY-XL', 'sku' => 'PP-NVY-XL', 'color' => 'navy', 'size' => 'XL', 'price_cents' => 89000, 'stock' => 3],
                    ['id' => '102-BLK-XL', 'sku' => 'PP-BLK-XL', 'color' => 'black', 'size' => 'XL', 'price_cents' => 95000, 'stock' => 5],
                ],
            ],
            [
                'id' => 103, 'slug' => 'zip-hoodie', 'name' => 'Zip Hoodie',
                'description_html' => '<p>Warm fleece hoodie for winter evenings.</p>',
                'category_code' => 'hoodie', 'material' => null, 'published' => true,
                'variants' => [
                    ['id' => '103-BLK-L', 'sku' => 'ZH-BLK-L', 'color' => 'black', 'size' => 'L', 'price_cents' => 145000, 'stock' => 0],
                    ['id' => '103-BLK-XL', 'sku' => 'ZH-BLK-XL', 'color' => 'black', 'size' => 'XL', 'price_cents' => 145000, 'stock' => 0],
                ],
            ],
            [
                'id' => 104, 'slug' => 'ceramic-tea-mug', 'name' => 'Ceramic Tea Mug',
                'description_html' => '<p>350 ml mug, dishwasher safe.</p>',
                'category_code' => 'home', 'material' => null, 'published' => true,
                'variants' => [
                    ['id' => '104', 'sku' => 'MUG-350', 'price_cents' => 25000, 'stock' => 40],
                ],
            ],
            [
                'id' => 105, 'slug' => 'graphic-t-shirt-draft', 'name' => 'Graphic T-Shirt (draft)',
                'description_html' => '<p>Not published yet.</p>',
                'category_code' => 't-shirt', 'material' => null, 'published' => false,
                'variants' => [
                    ['id' => '105-BLK-M', 'sku' => 'GT-BLK-M', 'color' => 'black', 'size' => 'M', 'price_cents' => 60000, 'stock' => 10],
                ],
            ],
        ];

        foreach ($products as $data) {
            $variants = $data['variants'];
            unset($data['variants']);
            Product::create($data)->variants()->createMany($variants);
        }
    }
}
