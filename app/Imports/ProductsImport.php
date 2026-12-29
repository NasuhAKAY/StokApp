<?php

namespace App\Imports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Excel dosyasını satır satır toplar; doğrulama ProductImportService'te yapılır.
 * SKU ve barkod asla sayıya çevrilmez: ham değerler servise aynen iletilir.
 */
class ProductsImport implements ToCollection, WithHeadingRow
{
    /** @var array<int, array<string, mixed>> */
    public array $rows = [];

    public function collection(Collection $collection): void
    {
        foreach ($collection as $row) {
            $normalized = [];

            foreach ($row as $key => $value) {
                $normalized[$this->normalizeKey((string) $key)] = $value;
            }

            // Tamamen boş satırları atla.
            if (collect($normalized)->filter(fn ($value) => $value !== null && trim((string) $value) !== '')->isEmpty()) {
                continue;
            }

            $this->rows[] = $normalized;
        }
    }

    private function normalizeKey(string $key): string
    {
        return strtolower(trim(str_replace([' ', '-'], '_', $key)));
    }
}
