<?php

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

beforeEach(function () {
    $this->user = User::factory()->create();
});

function makeProductSpreadsheet(array $rows, array $headings = ['sku', 'barcode', 'name', 'sale_price', 'opening_stock', 'image_url']): string
{
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();

    // SKU ve barkod sütunlarını ÖNCE metin olarak işaretle; PhpSpreadsheet
    // baştaki sıfırlı değerleri sayıya çevirmesin.
    $sheet->getStyle('A:A')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
    $sheet->getStyle('B:B')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);

    $sheet->fromArray($headings, null, 'A1');

    $rowNumber = 2;
    foreach ($rows as $row) {
        $sheet->fromArray(array_values($row), null, 'A'.$rowNumber);
        $rowNumber++;
    }

    $path = sys_get_temp_dir().'/stokapp_import_'.uniqid().'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return $path;
}

function uploadProductSpreadsheet(array $rows, array $headings = ['sku', 'barcode', 'name', 'sale_price', 'opening_stock', 'image_url']): UploadedFile
{
    $path = makeProductSpreadsheet($rows, $headings);

    return new UploadedFile($path, 'urunler.xlsx', null, null, true);
}

function previewTokenFromRedirect($response): string
{
    $location = $response->headers->get('Location');

    expect($location)->not->toBeNull();

    return basename((string) parse_url((string) $location, PHP_URL_PATH));
}

it('requires authentication for the import screens', function () {
    $this->get(route('products.import.index'))->assertRedirect(route('login'));
    $this->get(route('products.import.template'))->assertRedirect(route('login'));

    $this->post(route('products.import.preview'), [
        'file' => uploadProductSpreadsheet([]),
    ])->assertRedirect(route('login'));
});

it('serves a downloadable template with the expected headers', function () {
    $response = $this->actingAs($this->user)->get(route('products.import.template'));

    $response->assertOk();

    expect($response->headers->get('Content-Disposition'))->toContain('urun-sablonu.xlsx');
});

it('shows row-by-row errors in the preview and creates nothing', function () {
    Product::factory()->create(['sku' => 'MEVCUT-001', 'barcode' => '999999']);

    $response = $this->actingAs($this->user)
        ->post(route('products.import.preview'), [
            'file' => uploadProductSpreadsheet([
                ['YENI-001', '000123', 'Geçerli Ürün', 12.5, 4, null],
                ['', '111', 'SKU Eksik', 5, 0, null],
                ['YENI-001', '222', 'Mükerrer SKU', 5, 0, null],
                ['MEVCUT-001', '333', 'Var Olan SKU', 5, 0, null],
                ['BARKOD-001', '999999', 'Var Olan Barkod', 5, 0, null],
                ['FIYAT-001', '444', 'Negatif Fiyat', -1, 0, null],
                ['STOK-001', '555', 'Negatif Stok', 5, -2, null],
            ]),
        ]);

    $response->assertRedirect();
    $token = previewTokenFromRedirect($response);

    $this->actingAs($this->user)
        ->get(route('products.import.preview.show', $token))
        ->assertOk()
        ->assertSee('Geçerli Ürün')
        ->assertSee('SKU zorunludur.')
        ->assertSee('SKU dosyada mükerrer.')
        ->assertSee('SKU zaten mevcut.')
        ->assertSee('Barkod zaten mevcut.')
        ->assertSee('Satış fiyatı negatif olamaz.')
        ->assertSee('Açılış stoğu negatif olamaz.');

    $this->assertDatabaseCount('products', 1);
    $this->assertDatabaseCount('stock_movements', 0);
});

it('imports only valid rows and records opening stock through StockService', function () {
    $response = $this->actingAs($this->user)
        ->post(route('products.import.preview'), [
            'file' => uploadProductSpreadsheet([
                ['00123', '000123456789', 'Sıfırlı Barkodlu Ürün', '19,90', 10, null],
                ['YENI-002', null, 'Stoğu Olmayan Ürün', 5, 0, null],
                ['', '666', 'Hatalı Satır', 5, 1, null],
            ]),
        ]);

    $response->assertRedirect();
    $token = previewTokenFromRedirect($response);

    $this->actingAs($this->user)
        ->get(route('products.import.preview.show', $token))
        ->assertOk()
        ->assertSee('Sıfırlı Barkodlu Ürün');

    $this->actingAs($this->user)
        ->post(route('products.import.preview.confirm', $token))
        ->assertRedirect(route('products.index'))
        ->assertSessionHas('success');

    $first = Product::where('sku', '00123')->first();

    expect($first)->not->toBeNull()
        ->and($first->barcode)->toBe('000123456789')
        ->and((float) $first->sale_price)->toBe(19.9)
        ->and(app(StockService::class)->stockFor($first))->toBe(10)
        ->and(Product::where('sku', 'YENI-002')->exists())->toBeTrue()
        ->and(StockMovement::count())->toBe(1)
        ->and(StockMovement::first()->reason)->toBe('opening_stock')
        ->and(StockMovement::first()->ref_type)->toBe('excel_import');

    $this->assertDatabaseMissing('products', ['sku' => '']);
});

it('does not double opening stock when the same file is imported twice', function () {
    $rows = [
        ['TEKRAR-001', '000777', 'Tekrar Yüklenen Ürün', 10, 7, null],
    ];

    $importOnce = function () use ($rows) {
        $response = $this->actingAs($this->user)
            ->post(route('products.import.preview'), ['file' => uploadProductSpreadsheet($rows)]);

        $response->assertRedirect();
        $token = previewTokenFromRedirect($response);

        $this->actingAs($this->user)
            ->post(route('products.import.preview.confirm', $token))
            ->assertRedirect(route('products.index'));
    };

    $importOnce();
    $importOnce();

    $product = Product::where('sku', 'TEKRAR-001')->first();

    expect($product)->not->toBeNull()
        ->and(app(StockService::class)->stockFor($product))->toBe(7)
        ->and(StockMovement::count())->toBe(1);
});

it('rejects a file without the required headers', function () {
    $this->actingAs($this->user)
        ->post(route('products.import.preview'), [
            'file' => uploadProductSpreadsheet(
                [['Ürün', 10]],
                ['name', 'sale_price'],
            ),
        ])
        ->assertRedirect()
        ->assertSessionHas('error');

    $this->assertDatabaseCount('products', 0);
});

it('rejects confirming a preview that does not exist', function () {
    $this->actingAs($this->user)
        ->post(route('products.import.preview.confirm', 'yok-boyle-bir-token'))
        ->assertRedirect(route('products.import.index'))
        ->assertSessionHas('error');
});

it('rejects non-spreadsheet uploads', function () {
    $this->actingAs($this->user)
        ->post(route('products.import.preview'), [
            'file' => UploadedFile::fake()->create('notlar.txt', 1, 'text/plain'),
        ])
        ->assertSessionHasErrors('file');

    $this->assertDatabaseCount('products', 0);
});
