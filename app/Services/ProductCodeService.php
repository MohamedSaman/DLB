<?php

namespace App\Services;

use App\Models\CategoryList;
use App\Models\ProductDetail;
use App\Models\ProductSupplier;

class ProductCodeService
{
    /**
     * Generate unique product code (SKU)
     * Format: [CompanyCode][SupplierPrefix]-[ProductPrefix]-[0001]
     * Example: DLBRFW-CHAI-0001
     *
     * @param  mixed  $supplier  Supplier ID, ProductSupplier model, or supplier name string
     * @param  mixed  $productOrCategory  Product name string, category ID, or CategoryList model
     * @param  string  $companyCode  Default shop name (DLB)
     * @param  array  $extraReservedCodes  Optional array of codes reserved in current batch
     * @return string
     */
    public static function generateCode($supplier = null, $productOrCategory = null, $companyCode = 'DLB', array $extraReservedCodes = [])
    {
        $compPrefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $companyCode ?: 'DLB'));
        if (empty($compPrefix)) {
            $compPrefix = 'DLB';
        }

        // Supplier Prefix (First 3 letters)
        $supplierPrefix = 'GEN';
        $supplierName = '';
        if ($supplier instanceof ProductSupplier) {
            $supplierName = $supplier->name;
        } elseif (is_numeric($supplier)) {
            $s = ProductSupplier::find($supplier);
            $supplierName = $s ? $s->name : '';
        } elseif (is_string($supplier)) {
            $supplierName = $supplier;
        }

        if (! empty($supplierName)) {
            $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $supplierName));
            if (strlen($clean) >= 3) {
                $supplierPrefix = substr($clean, 0, 3);
            } elseif (strlen($clean) > 0) {
                $supplierPrefix = str_pad($clean, 3, 'X');
            }
        }

        // Product Name Prefix (First 4 letters)
        $productPrefix = 'GENX';
        $productString = '';

        if (is_string($productOrCategory) && ! is_numeric($productOrCategory)) {
            $productString = $productOrCategory;
        } elseif (is_numeric($productOrCategory)) {
            $category = CategoryList::find($productOrCategory);
            $productString = $category ? $category->category_name : '';
        } elseif ($productOrCategory instanceof CategoryList) {
            $productString = $productOrCategory->category_name;
        }

        if (! empty($productString)) {
            // Use first line before newline (removes secondary line notes / non-latin text)
            $firstLine = explode("\n", (string) $productString)[0];
            // Remove non-ASCII characters
            $ascii = preg_replace('/[^\x20-\x7E]/', ' ', $firstLine);
            // Remove leading "FOR " / "for "
            $cleaned = preg_replace('/^(?:FOR|FOr|for)\s+/i', '', trim($ascii));
            // Keep alphanumeric only
            $cleanProd = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $cleaned));

            if (strlen($cleanProd) >= 4) {
                $productPrefix = substr($cleanProd, 0, 4);
            } elseif (strlen($cleanProd) > 0) {
                $productPrefix = str_pad($cleanProd, 4, 'X');
            }
        }

        $basePrefix = $compPrefix.$supplierPrefix.'-'.$productPrefix;

        // Find highest existing increment number for this prefix pattern
        $existingCodes = ProductDetail::where('code', 'LIKE', $basePrefix.'-%')
            ->pluck('code')
            ->toArray();

        $allCodes = array_merge($existingCodes, $extraReservedCodes);
        $maxNumber = 0;
        foreach ($allCodes as $code) {
            if (str_starts_with($code, $basePrefix.'-')) {
                $parts = explode('-', $code);
                $lastPart = end($parts);
                if (is_numeric($lastPart)) {
                    $num = (int) $lastPart;
                    if ($num > $maxNumber) {
                        $maxNumber = $num;
                    }
                }
            }
        }

        $nextNumber = str_pad($maxNumber + 1, 4, '0', STR_PAD_LEFT);

        return $basePrefix.'-'.$nextNumber;
    }
}
