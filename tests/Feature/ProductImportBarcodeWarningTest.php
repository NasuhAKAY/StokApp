<?php

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\ProductImportService;
use App\Services\StockService;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

beforeEach(function () {
    $this->user = User::factory()->create();
});

// ProductImportTest.php'deki yardımcıların kopyası; aynı dosya içinde
// tanımlı oldukları için import edilemez. İsimler öneksiz bırakılsaydı iki
// dosya aynı süreçte çalıştırıldığında fonksiyon yeniden tanımlama hatası
// verirdi; bu yüzden bu dosyaya özgü adlar kullanıldı.
function makeWarningProductSpreadsheet(array $rows, array $headings = ['sku', 'barcode', 'name', 'sale_price', 'opening_stock', 'image_url']): string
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

    $path = sys_get_temp_dir().'/stokapp_warning_import_'.uniqid().'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return $path;
}

function uploadWarningProductSpreadsheet(array $rows, array $headings = ['sku', 'barcode', 'name', 'sale_price', 'opening_stock', 'image_url']): UploadedFile
{
    $path = makeWarningProductSpreadsheet($rows, $headings);

    return new UploadedFile($path, 'urunler.xlsx', null, null, true);
}

// Bilimsel gösterim ve ".0" sonekli barkodlar için: fromArray, FORMAT_TEXT
// işaretine rağmen sayısal görünümlü metni float'a çevirdiğinden, bu
// yardımcı metin hücrelerini açıkça TYPE_STRING yazar. Böylece servis
// gerçek Excel metin hücreleriyle aynı girdiyi görür.
function makeScientificWarningProductSpreadsheet(array $rows, array $headings = ['sku', 'barcode', 'name', 'sale_price', 'opening_stock', 'image_url']): string
{
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();

    $sheet->getStyle('A:A')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
    $sheet->getStyle('B:B')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);

    foreach (array_values($headings) as $columnIndex => $heading) {
        $sheet->setCellValueExplicit(
            \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($columnIndex + 1).'1',
            $heading,
            DataType::TYPE_STRING
        );
    }

    $rowNumber = 2;
    foreach ($rows as $row) {
        foreach (array_values($row) as $columnIndex => $value) {
            $cell = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($columnIndex + 1).$rowNumber;

            if (is_string($value)) {
                $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
            } elseif ($value !== null) {
                $sheet->setCellValue($cell, $value);
            }
        }
        $rowNumber++;
    }

    $path = sys_get_temp_dir().'/stokapp_scientific_warning_import_'.uniqid().'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return $path;
}

function uploadScientificWarningProductSpreadsheet(array $rows, array $headings = ['sku', 'barcode', 'name', 'sale_price', 'opening_stock', 'image_url']): UploadedFile
{
    return new UploadedFile(makeScientificWarningProductSpreadsheet($rows, $headings), 'urunler.xlsx', null, null, true);
}

function warningPreviewTokenFromRedirect($response): string
{
    $location = $response->headers->get('Location');

    expect($location)->not->toBeNull();

    return basename((string) parse_url((string) $location, PHP_URL_PATH));
}

it('shows a warning, not an error, for rows without a barcode in the preview', function () {
    $rows = [
        ['UYARILI-001', null, 'Barkodsuz Ürün A', 10, 0, null],
        ['UYARILI-002', '', 'Barkodsuz Ürün B', 12, 1, null],
        ['UYARILI-003', '123456', 'Barkodlu Ürün', 15, 0, null],
    ];

    $preview = app(ProductImportService::class)->parse(uploadWarningProductSpreadsheet($rows));

    expect($preview['warning_count'])->toBe(2)
        ->and($preview['valid_count'])->toBe(3)
        ->and($preview['error_count'])->toBe(0)
        ->and($preview['rows'][0]['valid'])->toBeTrue()
        ->and($preview['rows'][0]['errors'])->toBe([])
        ->and($preview['rows'][0]['warnings'])->toBe(['Barkod boş: bu ürün barkodla okutulamaz.'])
        ->and($preview['rows'][0]['data']['barcode'])->toBeNull()
        ->and($preview['rows'][1]['valid'])->toBeTrue()
        ->and($preview['rows'][1]['errors'])->toBe([])
        ->and($preview['rows'][1]['warnings'])->toBe(['Barkod boş: bu ürün barkodla okutulamaz.'])
        ->and($preview['rows'][1]['data']['barcode'])->toBeNull()
        ->and($preview['rows'][2]['valid'])->toBeTrue()
        ->and($preview['rows'][2]['warnings'])->toBe([])
        ->and($preview['rows'][2]['data']['barcode'])->toBe('123456');

    $response = $this->actingAs($this->user)
        ->post(route('products.import.preview'), [
            'file' => uploadWarningProductSpreadsheet($rows),
        ]);

    $response->assertRedirect();
    $token = warningPreviewTokenFromRedirect($response);

    $this->actingAs($this->user)
        ->get(route('products.import.preview.show', $token))
        ->assertOk()
        ->assertSee('Uyarılar (2)')
        ->assertSee('Barkod boş: bu ürün barkodla okutulamaz.')
        ->assertSee('Geçerli satırlar (3)')
        ->assertSee('Barkodsuz Ürün A')
        ->assertSee('Barkodsuz Ürün B')
        ->assertSee('2 uyarılı satır')
        ->assertSee('3 Ürünü Aktar')
        ->assertDontSee('Hatalı satırlar')
        ->assertDontSee('Barkod dosyada mükerrer.');

    $this->assertDatabaseCount('products', 0);
});

it('imports a row without a barcode on confirm and stores a null barcode', function () {
    $response = $this->actingAs($this->user)
        ->post(route('products.import.preview'), [
            'file' => uploadWarningProductSpreadsheet([
                ['BARKODSIZ-001', null, 'Barkodsuz Aktarılan Ürün', 20, 4, null],
                ['BARKODLU-001', '987654', 'Barkodlu Aktarılan Ürün', 25, 0, null],
            ]),
        ]);

    $response->assertRedirect();
    $token = warningPreviewTokenFromRedirect($response);

    $this->actingAs($this->user)
        ->post(route('products.import.preview.confirm', $token))
        ->assertRedirect(route('products.index'))
        ->assertSessionHas('success');

    $withoutBarcode = Product::where('sku', 'BARKODSIZ-001')->first();
    $withBarcode = Product::where('sku', 'BARKODLU-001')->first();

    expect($withoutBarcode)->not->toBeNull()
        ->and($withoutBarcode->barcode)->toBeNull()
        ->and((float) $withoutBarcode->sale_price)->toBe(20.0)
        ->and(app(StockService::class)->stockFor($withoutBarcode))->toBe(4)
        ->and($withBarcode)->not->toBeNull()
        ->and($withBarcode->barcode)->toBe('987654');

    $this->assertDatabaseCount('products', 2);
});

it('does not warn for rows with a barcode and reports warning_count zero', function () {
    $rows = [
        ['BARKODLU-A', '111222', 'İlk Barkodlu Ürün', 10, 0, null],
        ['BARKODLU-B', '333444', 'İkinci Barkodlu Ürün', 12, 2, null],
    ];

    $preview = app(ProductImportService::class)->parse(uploadWarningProductSpreadsheet($rows));

    expect($preview['warning_count'])->toBe(0)
        ->and($preview['valid_count'])->toBe(2)
        ->and($preview['error_count'])->toBe(0)
        ->and($preview['rows'][0]['warnings'])->toBe([])
        ->and($preview['rows'][0]['valid'])->toBeTrue()
        ->and($preview['rows'][1]['warnings'])->toBe([])
        ->and($preview['rows'][1]['valid'])->toBeTrue();

    $response = $this->actingAs($this->user)
        ->post(route('products.import.preview'), [
            'file' => uploadWarningProductSpreadsheet($rows),
        ]);

    $response->assertRedirect();
    $token = warningPreviewTokenFromRedirect($response);

    $this->actingAs($this->user)
        ->get(route('products.import.preview.show', $token))
        ->assertOk()
        ->assertDontSee('Uyarılar (')
        ->assertDontSee('Barkod boş: bu ürün barkodla okutulamaz.')
        ->assertSee('0 uyarılı satır')
        ->assertSee('Geçerli satırlar (2)');
});

it('still treats duplicate barcodes as errors and does not import the duplicate rows', function () {
    Product::factory()->create(['sku' => 'MEVCUT-001', 'barcode' => '999999']);

    $response = $this->actingAs($this->user)
        ->post(route('products.import.preview'), [
            'file' => uploadWarningProductSpreadsheet([
                ['TEK-001', '111111', 'İlk Ürün', 10, 0, null],
                ['TEK-002', '111111', 'Dosyada Mükerrer Barkod', 10, 0, null],
                ['TEK-003', '999999', 'Veritabanında Mükerrer Barkod', 10, 0, null],
            ]),
        ]);

    $response->assertRedirect();
    $token = warningPreviewTokenFromRedirect($response);

    $this->actingAs($this->user)
        ->get(route('products.import.preview.show', $token))
        ->assertOk()
        ->assertSee('Hatalı satırlar (2)')
        ->assertSee('Geçerli satırlar (1)')
        ->assertSee('0 uyarılı satır')
        ->assertSee('Barkod dosyada mükerrer.')
        ->assertSee('Barkod zaten mevcut.')
        ->assertDontSee('Barkod boş: bu ürün barkodla okutulamaz.');

    $this->actingAs($this->user)
        ->post(route('products.import.preview.confirm', $token))
        ->assertRedirect(route('products.index'));

    expect(Product::where('sku', 'TEK-001')->exists())->toBeTrue()
        ->and(Product::where('sku', 'TEK-002')->exists())->toBeFalse()
        ->and(Product::where('sku', 'TEK-003')->exists())->toBeFalse();

    $this->assertDatabaseCount('products', 2);
});

it('still treats an overlong barcode as an error, not a warning', function () {
    $preview = app(ProductImportService::class)->parse(uploadWarningProductSpreadsheet([
        ['UZUN-BARKOD', str_repeat('1', 101), 'Uzun Barkodlu Ürün', 10, 0, null],
    ]));

    expect($preview['warning_count'])->toBe(0)
        ->and($preview['valid_count'])->toBe(0)
        ->and($preview['error_count'])->toBe(1)
        ->and($preview['rows'][0]['valid'])->toBeFalse()
        ->and($preview['rows'][0]['warnings'])->toBe([])
        ->and($preview['rows'][0]['errors'])->toBe(['Barkod en fazla 100 karakter olabilir.'])
        ->and($preview['valid_rows'])->toBe([]);
});

it('does not count a barcode-less invalid row in warning_count and lists it only under errors', function () {
    $rows = [
        ['', null, 'Hatalı Barkodsuz Ürün', 10, 3, null],
    ];

    $preview = app(ProductImportService::class)->parse(uploadWarningProductSpreadsheet($rows));

    expect($preview['warning_count'])->toBe(0)
        ->and($preview['valid_count'])->toBe(0)
        ->and($preview['error_count'])->toBe(1)
        ->and($preview['valid_rows'])->toBe([])
        ->and($preview['rows'][0]['valid'])->toBeFalse()
        // Satır başına warnings üretimi değişmedi: hatalı satırda da uyarı var,
        // ancak warning_count yalnızca geçerli satırları sayar.
        ->and($preview['rows'][0]['warnings'])->toBe(['Barkod boş: bu ürün barkodla okutulamaz.'])
        ->and($preview['rows'][0]['errors'])->toContain('SKU zorunludur.')
        ->and($preview['rows'][0]['data']['barcode'])->toBeNull();

    $response = $this->actingAs($this->user)
        ->post(route('products.import.preview'), [
            'file' => uploadWarningProductSpreadsheet($rows),
        ]);

    $response->assertRedirect();
    $token = warningPreviewTokenFromRedirect($response);

    $this->actingAs($this->user)
        ->get(route('products.import.preview.show', $token))
        ->assertOk()
        ->assertSee('Hatalı satırlar (1)')
        ->assertSee('SKU zorunludur.')
        ->assertSee('Hatalı Barkodsuz Ürün')
        ->assertSee('0 uyarılı satır')
        ->assertDontSee('Uyarılar (')
        ->assertDontSee('Barkod boş: bu ürün barkodla okutulamaz.');

    $this->actingAs($this->user)
        ->post(route('products.import.preview.confirm', $token))
        ->assertRedirect(route('products.index'));

    $this->assertDatabaseCount('products', 0);
    $this->assertDatabaseCount('stock_movements', 0);
});

it('counts only the valid barcode-less row when a mixed file also has an invalid barcode-less row', function () {
    $rows = [
        ['KARISIK-GECERLI-BARKODSIZ', null, 'Geçerli Barkodsuz Ürün', 10, 2, null],
        ['', '', 'Hatalı Barkodsuz Ürün', 10, 0, null],
        ['KARISIK-BARKODLU', '123456', 'Geçerli Barkodlu Ürün', 15, 0, null],
    ];

    $preview = app(ProductImportService::class)->parse(uploadWarningProductSpreadsheet($rows));

    expect($preview['warning_count'])->toBe(1)
        ->and($preview['valid_count'])->toBe(2)
        ->and($preview['error_count'])->toBe(1)
        ->and($preview['rows'][0]['valid'])->toBeTrue()
        ->and($preview['rows'][0]['warnings'])->toBe(['Barkod boş: bu ürün barkodla okutulamaz.'])
        ->and($preview['rows'][1]['valid'])->toBeFalse()
        ->and($preview['rows'][1]['warnings'])->toBe(['Barkod boş: bu ürün barkodla okutulamaz.'])
        ->and($preview['rows'][1]['errors'])->toContain('SKU zorunludur.')
        ->and($preview['rows'][2]['valid'])->toBeTrue()
        ->and($preview['rows'][2]['warnings'])->toBe([]);

    $response = $this->actingAs($this->user)
        ->post(route('products.import.preview'), [
            'file' => uploadWarningProductSpreadsheet($rows),
        ]);

    $response->assertRedirect();
    $token = warningPreviewTokenFromRedirect($response);

    $showResponse = $this->actingAs($this->user)
        ->get(route('products.import.preview.show', $token))
        ->assertOk()
        ->assertSee('Uyarılar (1)')
        ->assertSee('1 uyarılı satır')
        ->assertSee('Hatalı satırlar (1)')
        ->assertSee('Geçerli satırlar (2)')
        ->assertDontSee('Uyarılar (2)')
        ->assertDontSee('Uyarılar (3)');

    // Üst "Uyarılar" bölümünün kendisi yalnızca geçerli barkodsuz satırı
    // listeler: hatalı satır ve barkodlu satır bu bölümde geçmemeli.
    $html = $showResponse->getContent();
    $start = strpos($html, 'Uyarılar (1)');
    $end = strpos($html, 'Hatalı satırlar (1)');

    expect($start)->not->toBeFalse()
        ->and($end)->not->toBeFalse()
        ->and($start)->toBeLessThan($end);

    $warningsSection = substr($html, $start, $end - $start);

    expect($warningsSection)
        ->toContain('KARISIK-GECERLI-BARKODSIZ')
        ->toContain('Barkod boş: bu ürün barkodla okutulamaz.')
        ->not->toContain('Hatalı Barkodsuz Ürün')
        ->not->toContain('KARISIK-BARKODLU');

    $this->actingAs($this->user)
        ->post(route('products.import.preview.confirm', $token))
        ->assertRedirect(route('products.index'))
        ->assertSessionHas('success');

    $imported = Product::where('sku', 'KARISIK-GECERLI-BARKODSIZ')->first();

    expect($imported)->not->toBeNull()
        ->and($imported->barcode)->toBeNull()
        ->and(app(StockService::class)->stockFor($imported))->toBe(2)
        ->and(Product::where('sku', 'KARISIK-BARKODLU')->exists())->toBeTrue();

    $this->assertDatabaseCount('products', 2);
});

it('treats a whitespace-only barcode as a warning with a null barcode', function () {
    $preview = app(ProductImportService::class)->parse(uploadWarningProductSpreadsheet([
        ['BOSLUK-BARKOD', '   ', 'Boşluklu Barkodlu Ürün', 10, 0, null],
    ]));

    expect($preview['warning_count'])->toBe(1)
        ->and($preview['valid_count'])->toBe(1)
        ->and($preview['error_count'])->toBe(0)
        ->and($preview['rows'][0]['valid'])->toBeTrue()
        ->and($preview['rows'][0]['errors'])->toBe([])
        ->and($preview['rows'][0]['warnings'])->toBe(['Barkod boş: bu ürün barkodla okutulamaz.'])
        ->and($preview['rows'][0]['data']['barcode'])->toBeNull();
});

it('does not double a barcode-less row when the same file is imported twice', function () {
    $rows = [
        ['TEKRAR-BARKODSIZ-001', null, 'Tekrar Barkodsuz Ürün', 10, 5, null],
    ];

    $importOnce = function () use ($rows) {
        $response = $this->actingAs($this->user)
            ->post(route('products.import.preview'), ['file' => uploadWarningProductSpreadsheet($rows)]);

        $response->assertRedirect();
        $token = warningPreviewTokenFromRedirect($response);

        $this->actingAs($this->user)
            ->post(route('products.import.preview.confirm', $token))
            ->assertRedirect(route('products.index'));
    };

    $importOnce();
    $importOnce();

    $product = Product::where('sku', 'TEKRAR-BARKODSIZ-001')->first();

    expect($product)->not->toBeNull()
        ->and($product->barcode)->toBeNull()
        ->and(app(StockService::class)->stockFor($product))->toBe(5)
        ->and(StockMovement::count())->toBe(1);

    $this->assertDatabaseCount('products', 1);
});

it('redirects guests from preview show and confirm with an invalid token', function () {
    $this->get(route('products.import.preview.show', 'yok-boyle-bir-token'))
        ->assertRedirect(route('login'));

    $this->post(route('products.import.preview.confirm', 'yok-boyle-bir-token'))
        ->assertRedirect(route('login'));

    $this->assertDatabaseCount('products', 0);
});

it('redirects guests from preview show and confirm even with a previously valid token', function () {
    $response = $this->actingAs($this->user)
        ->post(route('products.import.preview'), [
            'file' => uploadWarningProductSpreadsheet([
                ['MISAFIR-TOKEN-001', null, 'Misafir Tokenlı Ürün', 10, 1, null],
            ]),
        ]);

    $response->assertRedirect();
    $token = warningPreviewTokenFromRedirect($response);

    $this->actingAs($this->user)
        ->post(route('logout'))
        ->assertRedirect(route('login'));

    $this->assertGuest();

    $this->get(route('products.import.preview.show', $token))
        ->assertRedirect(route('login'));

    $this->post(route('products.import.preview.confirm', $token))
        ->assertRedirect(route('login'));

    $this->assertDatabaseCount('products', 0);
});

it('treats scientific-notation barcodes as errors, not warnings', function () {
    $scientificMessage = 'Barkod bilimsel gösterim biçiminde: barkod metin olarak girilmeli.';

    foreach (['8,69E+12', '8.69E+12', '1.23E+15', '869E+12', '8.69e+12', '8.69E-12'] as $barcode) {
        $preview = app(ProductImportService::class)->parse(uploadScientificWarningProductSpreadsheet([
            ['BILIMSEL-001', $barcode, 'Bilimsel Barkodlu Ürün', 10, 0, null],
        ]));

        expect($preview['warning_count'])->toBe(0)
            ->and($preview['valid_count'])->toBe(0)
            ->and($preview['error_count'])->toBe(1)
            ->and($preview['valid_rows'])->toBe([])
            ->and($preview['rows'][0]['valid'])->toBeFalse()
            ->and($preview['rows'][0]['warnings'])->toBe([])
            ->and($preview['rows'][0]['errors'])->toContain($scientificMessage)
            ->and($preview['rows'][0]['errors'])->toBe([$scientificMessage])
            ->and($preview['rows'][0]['data']['barcode'])->toBe($barcode);
    }
});

it('keeps plain and .0-suffixed barcodes valid', function () {
    $preview = app(ProductImportService::class)->parse(uploadScientificWarningProductSpreadsheet([
        ['SIFIRLI-001', '8690000000012', 'Sade Barkodlu Ürün', 10, 0, null],
        ['SIFIRLI-002', '8690000000012.0', 'Sıfır Sonekli Barkodlu Ürün', 10, 0, null],
    ]));

    expect($preview['warning_count'])->toBe(0)
        ->and($preview['valid_count'])->toBe(2)
        ->and($preview['error_count'])->toBe(0)
        ->and($preview['rows'][0]['valid'])->toBeTrue()
        ->and($preview['rows'][0]['errors'])->toBe([])
        ->and($preview['rows'][0]['warnings'])->toBe([])
        ->and($preview['rows'][0]['data']['barcode'])->toBe('8690000000012')
        ->and($preview['rows'][1]['valid'])->toBeTrue()
        ->and($preview['rows'][1]['errors'])->toBe([])
        ->and($preview['rows'][1]['warnings'])->toBe([])
        ->and($preview['rows'][1]['data']['barcode'])->toBe('8690000000012.0');
});

it('shows scientific-notation barcodes as errors in the preview and does not import them on confirm', function () {
    $response = $this->actingAs($this->user)
        ->post(route('products.import.preview'), [
            'file' => uploadScientificWarningProductSpreadsheet([
                ['BILIMSEL-HTTP', '8.69E+12', 'Bilimsel Barkodlu Ürün', 10, 0, null],
                ['GECCERLI-HTTP', '8690000000012', 'Geçerli Barkodlu Ürün', 10, 0, null],
            ]),
        ]);

    $response->assertRedirect();
    $token = warningPreviewTokenFromRedirect($response);

    $this->actingAs($this->user)
        ->get(route('products.import.preview.show', $token))
        ->assertOk()
        ->assertSee('Hatalı satırlar (1)')
        ->assertSee('Geçerli satırlar (1)')
        ->assertSee('0 uyarılı satır')
        ->assertSee('Barkod bilimsel gösterim biçiminde: barkod metin olarak girilmeli.')
        ->assertSee('Bilimsel Barkodlu Ürün')
        ->assertDontSee('Uyarılar (1)');

    $this->actingAs($this->user)
        ->post(route('products.import.preview.confirm', $token))
        ->assertRedirect(route('products.index'))
        ->assertSessionHas('success');

    expect(Product::where('sku', 'BILIMSEL-HTTP')->exists())->toBeFalse()
        ->and(Product::where('sku', 'GECCERLI-HTTP')->exists())->toBeTrue();

    $this->assertDatabaseCount('products', 1);
    $this->assertDatabaseCount('stock_movements', 0);
});
