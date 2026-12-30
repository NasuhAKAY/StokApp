<?php

namespace App\Services;

use App\Imports\ProductsImport;
use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Excel'den ürün aktarımı: önce önizleme (satır bazında doğrulama),
 * sonra onay. Açılış stoğu yalnızca StockService üzerinden işlenir.
 * Aynı dosyanın ikinci yüklemesi: ürünler zaten mevcut olduğundan satırlar
 * hata sayılır ve stok hareketi tekrar oluşmaz.
 */
class ProductImportService
{
    public function __construct(private readonly StockService $stockService) {}

    /**
     * Her satırda `warnings` (uyarı listesi) bulunur; uyarı satırı hatalı
     * sayılmaz ve aktarılabilir. `warning_count`, en az bir uyarısı olan
     * <em>geçerli</em> (`valid = errors === []`) satır sayısıdır (hatalı
     * satırlar sayılmaz; toplam uyarı mesajı sayısı değil).
     *
     * @return array{file_hash: string, file_name: string, rows: array<int, array<string, mixed>>, valid_rows: array<int, array<string, mixed>>, error_count: int, valid_count: int, warning_count: int}
     *
     * @throws InvalidArgumentException Dosya okunamazsa veya zorunlu sütunlar yoksa.
     */
    public function parse(UploadedFile $file): array
    {
        $contents = file_get_contents($file->getPathname());

        if ($contents === false) {
            throw new InvalidArgumentException('Dosya okunamadı.');
        }

        $import = new ProductsImport;

        try {
            Excel::import($import, $file);
        } catch (\Throwable $e) {
            throw new InvalidArgumentException('Dosya Excel olarak okunamadı: '.$e->getMessage(), 0, $e);
        }

        $rawRows = $import->rows;

        if ($rawRows === []) {
            throw new InvalidArgumentException('Dosyada veri satırı bulunamadı.');
        }

        $firstRow = reset($rawRows);

        foreach (['sku', 'name', 'sale_price'] as $required) {
            if (! array_key_exists($required, $firstRow)) {
                throw new InvalidArgumentException('Zorunlu sütun eksik: '.$required);
            }
        }

        $existingSkus = Product::query()
            ->whereIn('sku', collect($rawRows)->map(fn (array $row) => $this->toText($row['sku'] ?? null))->filter()->unique()->all())
            ->pluck('sku')
            ->all();

        $existingBarcodes = Product::query()
            ->whereIn('barcode', collect($rawRows)->map(fn (array $row) => $this->toText($row['barcode'] ?? null))->filter()->unique()->all())
            ->pluck('barcode')
            ->all();

        $seenSkus = [];
        $seenBarcodes = [];
        $rows = [];
        $validRows = [];

        foreach ($rawRows as $index => $rawRow) {
            $excelRow = $index + 2; // Başlık satırı 1. satır.
            [$data, $errors, $warnings] = $this->validateRow($rawRow, $seenSkus, $seenBarcodes, $existingSkus, $existingBarcodes);

            $seenSkus[] = $data['sku'] ?? null;
            $seenBarcodes[] = $data['barcode'] ?? null;

            $row = [
                'row' => $excelRow,
                'data' => $data,
                'errors' => $errors,
                'warnings' => $warnings,
                // Uyarılar geçerliliği etkilemez; yalnızca hatalar satırı hatalı yapar.
                'valid' => $errors === [],
            ];

            $rows[] = $row;

            if ($row['valid']) {
                $validRows[] = $data;
            }
        }

        return [
            'file_hash' => hash('sha256', $contents),
            'file_name' => $file->getClientOriginalName(),
            'rows' => $rows,
            'valid_rows' => $validRows,
            'error_count' => count($rows) - count($validRows),
            'valid_count' => count($validRows),
            'warning_count' => count(array_filter($rows, fn (array $row) => $row['valid'] && $row['warnings'] !== [])),
        ];
    }

    /**
     * Onaylanan önizlemedeki yalnızca geçerli satırları aktarır.
     * Her satır kendi transaction'ında işlenir; var olan SKU/barkod atlanır.
     *
     * @param  array{file_hash: string, valid_rows: array<int, array<string, mixed>>}  $preview
     * @return array{imported: int, skipped: int, movements: int}
     */
    public function confirm(array $preview): array
    {
        $imported = 0;
        $skipped = 0;
        $movements = 0;

        foreach ($preview['valid_rows'] as $data) {
            try {
                $created = DB::transaction(function () use ($preview, $data): bool {
                    if (Product::query()->where('sku', $data['sku'])->exists()
                        || ($data['barcode'] !== null && Product::query()->where('barcode', $data['barcode'])->exists())) {
                        return false;
                    }

                    $product = Product::create([
                        'sku' => $data['sku'],
                        'barcode' => $data['barcode'],
                        'name' => $data['name'],
                        'sale_price' => $data['sale_price'],
                        'image_url' => $data['image_url'],
                    ]);

                    if ((int) $data['opening_stock'] > 0) {
                        // Aynı dosya/aynı SKU için sabit ref_id: tekrar yüklemede
                        // StockService mükerrer kaydı engeller.
                        $this->stockService->record(
                            $product,
                            (int) $data['opening_stock'],
                            'opening_stock',
                            'excel_import',
                            'excel:'.substr($preview['file_hash'], 0, 20).':'.$data['sku'],
                        );
                    }

                    return true;
                });
            } catch (\Illuminate\Database\QueryException) {
                $created = false;
            }

            if ($created) {
                $imported++;
                if ((int) $data['opening_stock'] > 0) {
                    $movements++;
                }
            } else {
                $skipped++;
            }
        }

        return ['imported' => $imported, 'skipped' => $skipped, 'movements' => $movements];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<int, string|null>  $seenSkus
     * @param  array<int, string|null>  $seenBarcodes
     * @param  array<int, string>  $existingSkus
     * @param  array<int, string>  $existingBarcodes
     * @return array{0: array<string, mixed>, 1: array<int, string>, 2: array<int, string>}
     */
    private function validateRow(array $row, array $seenSkus, array $seenBarcodes, array $existingSkus, array $existingBarcodes): array
    {
        $errors = [];
        $warnings = [];

        $sku = $this->toText($row['sku'] ?? null);
        if ($sku === '') {
            $errors[] = 'SKU zorunludur.';
        } elseif (mb_strlen($sku) > 100) {
            $errors[] = 'SKU en fazla 100 karakter olabilir.';
        } elseif (in_array($sku, $seenSkus, true)) {
            $errors[] = 'SKU dosyada mükerrer.';
        } elseif (in_array($sku, $existingSkus, true)) {
            $errors[] = 'SKU zaten mevcut.';
        }

        $barcode = $this->toText($row['barcode'] ?? null);
        if ($barcode === '') {
            // Boş barkod hata değildir: satır aktarılabilir, ancak ürün
            // barkodla okutulamaz. Uzunluk/mükerrerlik aşağıda hâlâ hatadır.
            $barcode = null;
            $warnings[] = 'Barkod boş: bu ürün barkodla okutulamaz.';
        } elseif (preg_match('/^\s*\d+(?:[.,]\d+)?[eE][+-]?\d+\s*$/', $barcode) === 1) {
            $errors[] = 'Barkod bilimsel gösterim biçiminde: barkod metin olarak girilmeli.';
        } elseif (mb_strlen($barcode) > 100) {
            $errors[] = 'Barkod en fazla 100 karakter olabilir.';
        } elseif (in_array($barcode, $seenBarcodes, true)) {
            $errors[] = 'Barkod dosyada mükerrer.';
        } elseif (in_array($barcode, $existingBarcodes, true)) {
            $errors[] = 'Barkod zaten mevcut.';
        }

        $name = trim($this->toText($row['name'] ?? null));
        if ($name === '') {
            $errors[] = 'Ürün adı zorunludur.';
        } elseif (mb_strlen($name) > 255) {
            $errors[] = 'Ürün adı en fazla 255 karakter olabilir.';
        }

        $salePrice = $this->toPrice($row['sale_price'] ?? null);
        if ($salePrice === null) {
            $errors[] = 'Satış fiyatı geçerli bir sayı olmalıdır.';
        } elseif ($salePrice < 0) {
            $errors[] = 'Satış fiyatı negatif olamaz.';
        }

        [$openingStock, $stockError] = $this->toOpeningStock($row['opening_stock'] ?? null);
        if ($stockError !== null) {
            $errors[] = $stockError;
        }

        $imageUrl = trim($this->toText($row['image_url'] ?? null));
        if ($imageUrl === '') {
            $imageUrl = null;
        } elseif (! filter_var($imageUrl, FILTER_VALIDATE_URL)) {
            $errors[] = 'Görsel adresi geçerli bir URL olmalıdır.';
            $imageUrl = null;
        }

        return [
            [
                'sku' => $sku,
                'barcode' => $barcode,
                'name' => $name,
                'sale_price' => $salePrice,
                'opening_stock' => $openingStock,
                'image_url' => $imageUrl,
            ],
            $errors,
            $warnings,
        ];
    }

    /**
     * Hücre değerini metne çevir: SKU ve barkod asla sayıya çevrilmez,
     * baştaki sıfırlar korunur.
     */
    private function toText(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value;
        }

        return trim((string) $value);
    }

    private function toPrice(mixed $value): ?float
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        if (is_string($value)) {
            $value = str_replace(',', '.', trim($value));
        }

        if (! is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }

    /**
     * @return array{0: int, 1: string|null}
     */
    private function toOpeningStock(mixed $value): array
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return [0, null];
        }

        if (is_string($value)) {
            $value = trim(str_replace(',', '.', $value));
        }

        if (! is_numeric($value)) {
            return [0, 'Açılış stoğu tam sayı olmalıdır.'];
        }

        $float = (float) $value;

        if (floor($float) !== $float) {
            return [0, 'Açılış stoğu tam sayı olmalıdır.'];
        }

        $int = (int) $float;

        if ($int < 0) {
            return [0, 'Açılış stoğu negatif olamaz.'];
        }

        return [$int, null];
    }
}
