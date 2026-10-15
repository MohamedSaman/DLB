<?php

namespace App\Imports;

use App\Models\BrandList;
use App\Models\CategoryList;
use App\Models\ProductBatch;
use App\Models\ProductDetail;
use App\Models\ProductPrice;
use App\Models\ProductStock;
use App\Models\ProductSupplier;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Services\ProductCodeService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class ProductsImportWithVariants implements ToCollection, WithHeadingRow
{
    private $successCount = 0;

    private $skipCount = 0;

    private $errors = [];

    private $reservedCodes = [];

    // Default IDs for related records
    private $defaultBrandId;

    private $defaultCategoryId;

    private $defaultSupplierId;

    private $companyCode = 'DLB';

    public function __construct()
    {
        $this->companyCode = Setting::getVal('company_code', 'DLB');
        $this->initializeDefaults();
    }

    /**
     * Initialize default brand, category, and supplier
     */
    private function initializeDefaults()
    {
        // Get or create default brand
        $this->defaultBrandId = BrandList::firstOrCreate(
            ['brand_name' => 'Default Brand']
        )->id;

        // Get or create default category
        $this->defaultCategoryId = CategoryList::firstOrCreate(
            ['category_name' => 'General']
        )->id;

        // Get or create default supplier
        $this->defaultSupplierId = ProductSupplier::firstOrCreate(
            ['name' => 'Default Supplier'],
            [
                'phone' => '0000000000',
                'email' => 'default@supplier.com',
                'address' => 'Default Address',
                'status' => 'active',
            ]
        )->id;
    }

    /**
     * Process the imported collection
     */
    public function collection(Collection $rows)
    {
        foreach ($rows as $index => $row) {
            $rowNum = $index + 2;

            try {
                // Extract common field aliases
                $name = trim((string) ($row['descripcion'] ?? $row['description'] ?? $row['name'] ?? $row['product_name'] ?? ''));
                $supplierRaw = trim((string) ($row['supplier'] ?? $row['supplier_name'] ?? ''));
                $model = trim((string) ($row['model'] ?? ''));

                // Skip trailing/empty rows
                if (empty($name) && empty($supplierRaw) && empty($model)) {
                    continue;
                }

                if (empty($name)) {
                    $name = ! empty($model) ? $model : 'Product '.$rowNum;
                }

                DB::beginTransaction();

                // Resolve Supplier
                $supplierId = ! empty($supplierRaw) ? $this->resolveSupplier($supplierRaw) : $this->defaultSupplierId;

                // Resolve Brand (if brand column is empty, fallback to supplier or default)
                $brandRaw = trim((string) ($row['brand'] ?? $row['brand_name'] ?? ''));
                if (empty($brandRaw)) {
                    $brandRaw = ! empty($supplierRaw) ? $supplierRaw : 'Default Brand';
                }
                $brandId = $this->resolveBrand($brandRaw);

                // Resolve Category
                $categoryRaw = trim((string) ($row['category'] ?? $row['category_name'] ?? ''));
                if (empty($categoryRaw)) {
                    $categoryRaw = 'General';
                }
                $categoryId = $this->resolveCategory($categoryRaw);

                // Product Code generation / resolution
                $code = trim((string) ($row['code'] ?? ''));
                if (empty($code)) {
                    $code = ProductCodeService::generateCode($supplierRaw ?: $supplierId, $name, $this->companyCode, $this->reservedCodes);
                }
                $this->reservedCodes[] = $code;

                // Additional details
                $color = ! empty($row['color']) ? trim((string) $row['color']) : null;
                $gw = isset($row['gw']) ? trim((string) $row['gw']) : (isset($row['g_w']) ? trim((string) $row['g_w']) : null);
                $tgw = isset($row['t_g_w']) ? trim((string) $row['t_g_w']) : (isset($row['tgw']) ? trim((string) $row['tgw']) : null);
                $meas = isset($row['meas']) ? trim((string) $row['meas']) : null;
                $ctnNo = isset($row['ctnno']) ? trim((string) $row['ctnno']) : (isset($row['ctn_no']) ? trim((string) $row['ctn_no']) : null);
                $unit = ! empty($row['unit']) ? trim((string) $row['unit']) : 'PCS';
                $description = ! empty($row['description']) ? trim((string) $row['description']) : (! empty($row['descripcion']) ? trim((string) $row['descripcion']) : $name);

                // Check if product already exists with this code
                $product = ProductDetail::where('code', $code)->first();

                if ($product) {
                    // Update existing product
                    $product->update([
                        'name' => $name,
                        'model' => $model ?: $product->model,
                        'color' => $color ?: $product->color,
                        'description' => $description,
                        'gw' => $gw ?: $product->gw,
                        'tgw' => $tgw ?: $product->tgw,
                        'meas' => $meas ?: $product->meas,
                        'ctn_no' => $ctnNo ?: $product->ctn_no,
                        'unit' => $unit ?: $product->unit,
                        'brand_id' => $brandId,
                        'category_id' => $categoryId,
                        'supplier_id' => $supplierId,
                    ]);
                } else {
                    // Create new product
                    $product = ProductDetail::create([
                        'code' => $code,
                        'name' => $name,
                        'model' => ! empty($model) ? $model : null,
                        'color' => $color,
                        'image' => $row['image'] ?? null,
                        'description' => $description,
                        'barcode' => ! empty($row['barcode']) ? trim((string) $row['barcode']) : null,
                        'gw' => $gw,
                        'tgw' => $tgw,
                        'meas' => $meas,
                        'ctn_no' => $ctnNo,
                        'unit' => $unit,
                        'status' => $row['status'] ?? 'active',
                        'sale_bonus' => 0.00,
                        'brand_id' => $brandId,
                        'category_id' => $categoryId,
                        'supplier_id' => $supplierId,
                        'variant_id' => null,
                    ]);
                }

                // Check variant pricing vs single pricing
                $hasVariants = ! empty($row['variant_name']);
                if ($hasVariants) {
                    $variantId = $this->resolveOrCreateVariant($row['variant_name'], $row['variant_values'] ?? null);
                    $product->update(['variant_id' => $variantId]);
                    $this->createVariantPricing($product, $variantId, $row);
                } else {
                    $this->createOrUpdateSinglePricing($product, $row);
                }

                DB::commit();
                $this->successCount++;

                Log::info('Product imported/updated successfully', [
                    'code' => $code,
                    'name' => $name,
                ]);

            } catch (\Exception $e) {
                DB::rollBack();
                $this->skipCount++;
                $this->errors[] = "Row {$rowNum}: ".$e->getMessage();

                Log::error('Product import failed', [
                    'row' => $rowNum,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Create or update single pricing, stock, and batch records
     */
    private function createOrUpdateSinglePricing($product, $row)
    {
        $supplierPrice = (float) ($row['supplier_price'] ?? $row['cost_price'] ?? $row['cost'] ?? 0);
        $sellingPrice = (float) ($row['selling_price'] ?? $row['retail_price'] ?? $row['sale_price'] ?? $supplierPrice);
        $retailPrice = (float) ($row['retail_price'] ?? $sellingPrice);
        $wholesalePrice = (float) ($row['wholesale_price'] ?? $sellingPrice);
        $distributorPrice = (float) ($row['distributor_price'] ?? $sellingPrice);
        $discountPrice = (float) ($row['discount_price'] ?? 0);
        $quantity = (int) ($row['quantity'] ?? $row['available_stock'] ?? $row['qty'] ?? 0);
        $damageStock = (int) ($row['damage_stock'] ?? 0);

        // Update or create Price
        ProductPrice::updateOrCreate(
            [
                'product_id' => $product->id,
                'pricing_mode' => 'single',
            ],
            [
                'variant_id' => null,
                'variant_value' => null,
                'supplier_price' => $supplierPrice,
                'selling_price' => $sellingPrice,
                'retail_price' => $retailPrice,
                'wholesale_price' => $wholesalePrice,
                'distributor_price' => $distributorPrice,
                'discount_price' => $discountPrice,
            ]
        );

        // Update or create Stock
        ProductStock::updateOrCreate(
            [
                'product_id' => $product->id,
            ],
            [
                'variant_id' => null,
                'variant_value' => null,
                'available_stock' => $quantity,
                'damage_stock' => $damageStock,
                'total_stock' => $quantity + $damageStock,
                'restocked_quantity' => $quantity,
            ]
        );

        // Create initial batch if quantity > 0 and no active batch exists
        if ($quantity > 0) {
            $existingBatch = ProductBatch::where('product_id', $product->id)
                ->where('status', 'active')
                ->first();

            if (! $existingBatch) {
                ProductBatch::create([
                    'product_id' => $product->id,
                    'batch_number' => ProductBatch::generateBatchNumber($product->id),
                    'purchase_order_id' => null,
                    'variant_id' => null,
                    'variant_value' => null,
                    'supplier_price' => $supplierPrice,
                    'selling_price' => $sellingPrice,
                    'wholesale_price' => $wholesalePrice,
                    'retail_price' => $retailPrice,
                    'distributor_price' => $distributorPrice,
                    'quantity' => $quantity,
                    'remaining_quantity' => $quantity,
                    'received_date' => now(),
                    'status' => 'active',
                ]);
            }
        }
    }

    /**
     * Create variant-based pricing and stock
     */
    private function createVariantPricing($product, $variantId, $row)
    {
        $variant = ProductVariant::find($variantId);
        if (! $variant || empty($variant->variant_values)) {
            throw new \Exception('Variant not found or has no values');
        }

        $variantValues = $variant->variant_values;

        foreach ($variantValues as $value) {
            $sanitizedKey = $this->sanitizeVariantKey($value);

            $priceKey = strtolower($sanitizedKey).'_price';
            $stockKey = strtolower($sanitizedKey).'_stock';

            $supplierPrice = (float) ($row[$priceKey.'_supplier'] ?? $row['supplier_price'] ?? 0);
            $retailPrice = (float) ($row[$priceKey.'_retail'] ?? $row['retail_price'] ?? $row['selling_price'] ?? 0);
            $wholesalePrice = (float) ($row[$priceKey.'_wholesale'] ?? $row['wholesale_price'] ?? $retailPrice);
            $distributorPrice = (float) ($row[$priceKey.'_distributor'] ?? $row['distributor_price'] ?? $retailPrice);
            $stock = (int) ($row[$stockKey] ?? $row['quantity'] ?? 0);

            ProductPrice::updateOrCreate(
                [
                    'product_id' => $product->id,
                    'variant_id' => $variantId,
                    'variant_value' => (string) $value,
                ],
                [
                    'pricing_mode' => 'variant',
                    'supplier_price' => $supplierPrice,
                    'selling_price' => $retailPrice,
                    'retail_price' => $retailPrice,
                    'wholesale_price' => $wholesalePrice,
                    'distributor_price' => $distributorPrice,
                    'discount_price' => 0,
                ]
            );

            ProductStock::updateOrCreate(
                [
                    'product_id' => $product->id,
                    'variant_id' => $variantId,
                    'variant_value' => (string) $value,
                ],
                [
                    'available_stock' => $stock,
                    'damage_stock' => 0,
                    'total_stock' => $stock,
                    'sold_count' => 0,
                    'restocked_quantity' => $stock,
                ]
            );
        }
    }

    /**
     * Resolve or create brand
     */
    private function resolveBrand($brandName): int
    {
        if (empty($brandName)) {
            return $this->defaultBrandId;
        }

        $brand = BrandList::firstOrCreate(
            ['brand_name' => trim($brandName)]
        );

        return $brand->id;
    }

    /**
     * Resolve or create category
     */
    private function resolveCategory($categoryName): int
    {
        if (empty($categoryName)) {
            return $this->defaultCategoryId;
        }

        $category = CategoryList::firstOrCreate(
            ['category_name' => trim($categoryName)]
        );

        return $category->id;
    }

    /**
     * Resolve or create supplier
     */
    private function resolveSupplier($supplierName): int
    {
        if (empty($supplierName)) {
            return $this->defaultSupplierId;
        }

        $supplier = ProductSupplier::firstOrCreate(
            ['name' => trim($supplierName)],
            [
                'businessname' => trim($supplierName),
                'phone' => '0000000000',
                'email' => strtolower(preg_replace('/[^A-Za-z0-9]/', '', $supplierName)).'@supplier.com',
                'address' => 'Auto-created during import',
                'status' => 'active',
            ]
        );

        return $supplier->id;
    }

    /**
     * Resolve or create variant
     */
    private function resolveOrCreateVariant($variantName, $variantValues): int
    {
        if (empty($variantName)) {
            throw new \Exception('Variant name is required for variant-based pricing');
        }

        if (is_string($variantValues)) {
            $values = array_map('trim', explode(',', $variantValues));
        } elseif (is_array($variantValues)) {
            $values = $variantValues;
        } else {
            throw new \Exception('Invalid variant values format');
        }

        $variant = ProductVariant::where('variant_name', $variantName)
            ->get()
            ->first(function ($v) use ($values) {
                $existingValues = $v->variant_values;
                sort($existingValues);
                sort($values);

                return $existingValues === $values;
            });

        if (! $variant) {
            $variant = ProductVariant::create([
                'variant_name' => $variantName,
                'variant_values' => $values,
                'status' => 'active',
            ]);
        }

        return $variant->id;
    }

    private function sanitizeVariantKey($value): string
    {
        $str = (string) $value;
        $sanitized = preg_replace('/[^A-Za-z0-9]+/', '_', $str);

        return 'v_'.trim($sanitized, '_');
    }

    public function getSuccessCount(): int
    {
        return $this->successCount;
    }

    public function getSkipCount(): int
    {
        return $this->skipCount;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }
}
