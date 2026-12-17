<?php

namespace App\Services;

use App\Models\BienThe;
use App\Models\SanPham;
use App\Models\ThuongHieu;
use Illuminate\Support\Str;

class ProductSku
{
    // =========================================
    // TỰ ĐỘNG SINH SKU SẢN PHẨM
    // =========================================
    public function forProduct(int|string $brandId): string
    {
        $brand = ThuongHieu::findOrFail($brandId);

        $brandCode = strtoupper(
            preg_replace(
                '/[^a-zA-Z0-9]/',
                '',
                Str::ascii($brand->MaThuongHieu ?? '')
            )
        );

        $prefix = substr($brandCode, 0, 3);

        if ($prefix === '') {
            $prefix = 'SP';
        }

        // Giữ định dạng SKU hiện tại
        $maxNumber = 0;

        $existingCodes = SanPham::query()
            ->pluck('MaSKU');

        foreach ($existingCodes as $code) {
            if (preg_match('/-SP(\d+)$/', $code, $matches)) {
                $maxNumber = max(
                    $maxNumber,
                    (int) $matches[1]
                );
            }
        }

        $number = $maxNumber + 1;

        do {
            $sku = $prefix . '-SP' .
                str_pad($number, 3, '0', STR_PAD_LEFT);

            $number++;

        } while (
            SanPham::query()
                ->where('MaSKU', $sku)
                ->exists()
        );

        return $sku;
    }

    // =========================================
    // TỰ ĐỘNG SINH SKU BIẾN THỂ
    // =========================================
    public function forVariant(string $productSKU, string $color, string $size): string
    {
        $colorMap = [
            'trắng' => 'T',
            'đen' => 'D',
            'hồng' => 'H',
            'vàng' => 'V',
            'nâu' => 'NA',
            'xanh lá' => 'XL',
            'xanh dương' => 'XD',
            'xám' => 'X',
            'đỏ' => 'DO',
            'tím' => 'TI',
            'cam' => 'C',
            'kem' => 'K',
            'be' => 'BE',
        ];

        $colorKey = mb_strtolower(trim($color));

        $colorCode = $colorMap[$colorKey]
            ?? strtoupper(
                substr(
                    preg_replace(
                        '/[^a-zA-Z0-9]/',
                        '',
                        Str::ascii($color)
                    ),
                    0,
                    3
                )
            );

        $sizeCode = strtoupper(
            preg_replace(
                '/[^a-zA-Z0-9]/',
                '',
                Str::ascii(
                    preg_replace('/\s*cm$/i', '', trim($size))
                )
            )
        );

        $base = substr(
            $productSKU . '-' .
            ($colorCode ?: 'M') .
            ($sizeCode ?: 'S'),
            0,
            45
        );

        $sku = $base;
        $suffix = 2;

        while (
            BienThe::query()
                ->where('MaSKU', $sku)
                ->exists()
        ) {
            $sku = substr(
                $base,
                0,
                50 - strlen('-' . $suffix)
            ) . '-' . $suffix;

            $suffix++;
        }

        return $sku;
    }
}
