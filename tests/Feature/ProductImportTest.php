<?php

namespace Tests\Feature;

use App\Imports\ProductsImportWithVariants;
use App\Models\BrandList;
use App\Models\ProductBatch;
use App\Models\ProductDetail;
use App\Models\ProductPrice;
use App\Models\ProductStock;
use App\Models\ProductSupplier;
use App\Services\ProductCodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class ProductImportTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test product code generator adheres to: DLB[SUPP3]-[PROD4]-[0001]
     */
    public function test_product_code_generation_format(): void
    {
        $code1 = ProductCodeService::generateCode('RFW', 'CHAIN LOCK', 'DLB');
        $this->assertEquals('DLBRFW-CHAI-0001', $code1);

        $code2 = ProductCodeService::generateCode('RFW', 'CHAIN LOCK', 'DLB', [$code1]);
        $this->assertEquals('DLBRFW-CHAI-0002', $code2);
    }

    /**
     * Test product code prefixes for various suppliers and product types
     */
    public function test_product_code_handles_various_descriptions(): void
    {
        // ROLON supplier (first 3 letters ROL), PULSAR product (first 4 letters PULS)
        $code1 = ProductCodeService::generateCode('ROLON', 'FOR PULSAR 180CC NEW', 'DLB');
        $this->assertEquals('DLBROL-PULS-0001', $code1);

        // LINER supplier (LIN), SIDE MIRROR (SIDE)
        $code2 = ProductCodeService::generateCode('LINER', "SIDE MIRROR\n后视镜", 'DLB');
        $this->assertEquals('DLBLIN-SIDE-0001', $code2);

        // VENDORS supplier (VEN), DISCOVER 110 (DISC)
        $code3 = ProductCodeService::generateCode('VENDORS', 'DISCOVER 110', 'DLB');
        $this->assertEquals('DLBVEN-DISC-0001', $code3);
    }

    /**
     * Test ProductsImportWithVariants imports data and creates all relations and columns
     */
    public function test_import_creates_product_with_all_attributes(): void
    {
        $import = new ProductsImportWithVariants;

        $rows = new Collection([
            [
                'no' => 1,
                'descripcion' => 'TEST CHAIN LOCK',
                'supplier' => 'TEST_SUPP',
                'model' => 'T-MODEL-420',
                'color' => 'GOLDEN',
                'brand' => 'TEST_BRAND',
                'gw' => '15.5',
                't_g_w' => '155.0',
                'meas' => '0.45',
                'ctnno' => '100-110',
                'unit' => 'SET',
                'quantity' => 250,
                'supplier_price' => 120.00,
                'selling_price' => 150.00,
            ],
        ]);

        $import->collection($rows);

        $this->assertEquals(1, $import->getSuccessCount());

        // Verify product details
        $product = ProductDetail::where('model', 'T-MODEL-420')->first();
        $this->assertNotNull($product);
        $this->assertEquals('TEST CHAIN LOCK', $product->name);
        $this->assertStringStartsWith('DLBTES-TEST-', $product->code);
        $this->assertEquals('GOLDEN', $product->color);
        $this->assertEquals('15.5', $product->gw);
        $this->assertEquals('155.0', $product->tgw);
        $this->assertEquals('0.45', $product->meas);
        $this->assertEquals('100-110', $product->ctn_no);
        $this->assertEquals('SET', $product->unit);

        // Verify supplier
        $supplier = ProductSupplier::find($product->supplier_id);
        $this->assertNotNull($supplier);
        $this->assertEquals('TEST_SUPP', $supplier->name);

        // Verify brand
        $brand = BrandList::find($product->brand_id);
        $this->assertNotNull($brand);
        $this->assertEquals('TEST_BRAND', $brand->brand_name);

        // Verify price
        $price = ProductPrice::where('product_id', $product->id)->first();
        $this->assertNotNull($price);
        $this->assertEquals(120.00, (float) $price->supplier_price);
        $this->assertEquals(150.00, (float) $price->selling_price);

        // Verify stock
        $stock = ProductStock::where('product_id', $product->id)->first();
        $this->assertNotNull($stock);
        $this->assertEquals(250, $stock->available_stock);

        // Verify batch
        $batch = ProductBatch::where('product_id', $product->id)->first();
        $this->assertNotNull($batch);
        $this->assertEquals(250, $batch->remaining_quantity);
        $this->assertEquals('active', $batch->status);
    }
}
