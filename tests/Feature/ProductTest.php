<?php

use App\Livewire\Products\Index;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
});

it('redirects guests from product pages to the login page', function () {
    $this->get(route('products.index'))->assertRedirect(route('login'));
    $this->get(route('products.create'))->assertRedirect(route('login'));

    $product = Product::factory()->create();

    $this->get(route('products.edit', $product))->assertRedirect(route('login'));
    $this->post(route('products.store'), [
        'sku' => 'GUEST-1',
        'name' => 'Misafir Ürünü',
        'sale_price' => 10,
    ])->assertRedirect(route('login'));
    $this->delete(route('products.destroy', $product))->assertRedirect(route('login'));
});

it('lists products with a card view for narrow screens', function () {
    Product::factory()->create([
        'name' => 'Kablolu Kulaklık',
        'sku' => 'KULAKLIK-001',
        'barcode' => '001234567890',
        'sale_price' => 249.90,
    ]);

    $this->actingAs($this->user)
        ->get(route('products.index'))
        ->assertOk()
        ->assertSee('Ürünler')
        ->assertSee('Kablolu Kulaklık')
        ->assertSee('KULAKLIK-001')
        ->assertSee('001234567890')
        ->assertSee('product-card')
        ->assertSee('products-table');
});

it('searches products by name, sku and barcode', function () {
    Product::factory()->create(['name' => 'Kablolu Kulaklık', 'sku' => 'KUL-001', 'barcode' => '111111111111']);
    Product::factory()->create(['name' => 'USB Kablo', 'sku' => 'USB-002', 'barcode' => '222222222222']);
    Product::factory()->create(['name' => 'Maus Pad', 'sku' => 'MP-003', 'barcode' => '333333333333']);

    $this->actingAs($this->user)
        ->get(route('products.index', ['search' => 'Kablolu']))
        ->assertOk()
        ->assertSee('Kablolu Kulaklık')
        ->assertDontSee('USB Kablo')
        ->assertDontSee('Maus Pad');

    $this->actingAs($this->user)
        ->get(route('products.index', ['search' => 'USB-002']))
        ->assertOk()
        ->assertSee('USB Kablo')
        ->assertDontSee('Kablolu Kulaklık');

    $this->actingAs($this->user)
        ->get(route('products.index', ['search' => '333333333333']))
        ->assertOk()
        ->assertSee('Maus Pad')
        ->assertDontSee('Kablolu Kulaklık');
});

it('searches products case-insensitively', function () {
    Product::factory()->create(['name' => 'Kablolu Kulaklık', 'sku' => 'KUL-100', 'barcode' => '444444444444']);

    $this->actingAs($this->user)
        ->get(route('products.index', ['search' => 'kablolu']))
        ->assertOk()
        ->assertSee('Kablolu Kulaklık');
});

it('shows an empty state when nothing matches', function () {
    $this->actingAs($this->user)
        ->get(route('products.index', ['search' => 'yok-boyle-bir-urun']))
        ->assertOk()
        ->assertSee('için ürün bulunamadı');
});

it('creates a product and preserves leading zeros in the barcode', function () {
    $this->actingAs($this->user)
        ->post(route('products.store'), [
            'name' => 'Kablolu Kulaklık',
            'sku' => 'KUL-900',
            'barcode' => '000123456789',
            'sale_price' => '12.50',
            'image_url' => 'https://example.com/kulaklik.jpg',
        ])
        ->assertRedirect(route('products.index'))
        ->assertSessionHas('success');

    $product = Product::where('sku', 'KUL-900')->first();

    expect($product)->not->toBeNull()
        ->and($product->barcode)->toBe('000123456789')
        ->and($product->sale_price)->toBe('12.50')
        ->and($product->name)->toBe('Kablolu Kulaklık');

    $this->assertDatabaseHas('products', ['sku' => 'KUL-900', 'barcode' => '000123456789']);
});

it('rejects a duplicate sku when creating a product', function () {
    Product::factory()->create(['sku' => 'DUP-001', 'barcode' => '555555555555']);

    $this->actingAs($this->user)
        ->post(route('products.store'), [
            'name' => 'Mükerrer SKU',
            'sku' => 'DUP-001',
            'barcode' => '666666666666',
            'sale_price' => 10,
        ])
        ->assertSessionHasErrors('sku');

    $this->assertDatabaseCount('products', 1);
});

it('rejects a duplicate barcode when creating a product', function () {
    Product::factory()->create(['sku' => 'BAR-001', 'barcode' => '007777777777']);

    $this->actingAs($this->user)
        ->post(route('products.store'), [
            'name' => 'Mükerrer Barkod',
            'sku' => 'BAR-002',
            'barcode' => '007777777777',
            'sale_price' => 10,
        ])
        ->assertSessionHasErrors('barcode');

    $this->assertDatabaseCount('products', 1);
});

it('enforces sku uniqueness at the database level', function () {
    Product::factory()->create(['sku' => 'DB-DUP-1', 'barcode' => '888888888888']);

    expect(fn () => Product::create([
        'sku' => 'DB-DUP-1',
        'barcode' => '999999999999',
        'name' => 'Veritabanı Mükerreri',
        'sale_price' => 10,
    ]))->toThrow(QueryException::class);
});

it('validates required fields and sale price when creating a product', function () {
    $this->actingAs($this->user)
        ->post(route('products.store'), [
            'name' => '',
            'sku' => '',
            'sale_price' => -5,
        ])
        ->assertSessionHasErrors(['name', 'sku', 'sale_price']);

    $this->assertDatabaseCount('products', 0);
});

it('shows the edit form with current values', function () {
    $product = Product::factory()->create([
        'name' => 'Kablolu Kulaklık',
        'sku' => 'KUL-200',
        'barcode' => '000987654321',
        'sale_price' => 99.95,
    ]);

    $this->actingAs($this->user)
        ->get(route('products.edit', $product))
        ->assertOk()
        ->assertSee('value="Kablolu Kulaklık"', false)
        ->assertSee('value="KUL-200"', false)
        ->assertSee('value="000987654321"', false);
});

it('updates a product, keeping its own sku and barcode', function () {
    $product = Product::factory()->create([
        'name' => 'Eski Ad',
        'sku' => 'UPD-001',
        'barcode' => '000111222333',
        'sale_price' => 10,
    ]);

    $this->actingAs($this->user)
        ->put(route('products.update', $product), [
            'name' => 'Yeni Ad',
            'sku' => 'UPD-001',
            'barcode' => '000111222333',
            'sale_price' => '25.75',
        ])
        ->assertRedirect(route('products.index'))
        ->assertSessionHas('success');

    expect($product->fresh()->name)->toBe('Yeni Ad')
        ->and($product->fresh()->sale_price)->toBe('25.75')
        ->and($product->fresh()->barcode)->toBe('000111222333');
});

it('rejects updating to another product sku or barcode', function () {
    $first = Product::factory()->create(['sku' => 'FIRST-1', 'barcode' => '100000000001']);
    $second = Product::factory()->create(['sku' => 'SECOND-1', 'barcode' => '100000000002']);

    $this->actingAs($this->user)
        ->put(route('products.update', $second), [
            'name' => 'İkinci',
            'sku' => $first->sku,
            'barcode' => '100000000002',
            'sale_price' => 10,
        ])
        ->assertSessionHasErrors('sku');

    $this->actingAs($this->user)
        ->put(route('products.update', $second), [
            'name' => 'İkinci',
            'sku' => 'SECOND-1',
            'barcode' => $first->barcode,
            'sale_price' => 10,
        ])
        ->assertSessionHasErrors('barcode');
});

it('deletes a product without stock movements', function () {
    $product = Product::factory()->create();

    $this->actingAs($this->user)
        ->delete(route('products.destroy', $product))
        ->assertRedirect(route('products.index'))
        ->assertSessionHas('success');

    $this->assertDatabaseMissing('products', ['id' => $product->id]);
});

it('does not delete a product that has stock movements', function () {
    $product = Product::factory()->create();

    // stock_movements tablosu stok hareketleri görevinde eklenecek;
    // bu test, tablo geldiğinde silme korumasının devreye girdiğini kanıtlar.
    Schema::create('stock_movements', function ($table) {
        $table->id();
        $table->foreignId('product_id')->constrained()->restrictOnDelete();
        $table->integer('qty');
        $table->string('reason');
        $table->string('ref_type')->nullable();
        $table->string('ref_id')->nullable();
        $table->timestamps();
    });

    try {
        DB::table('stock_movements')->insert([
            'product_id' => $product->id,
            'qty' => 10,
            'reason' => 'opening',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->user)
            ->delete(route('products.destroy', $product))
            ->assertRedirect(route('products.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('products', ['id' => $product->id]);

        expect($product->fresh()->delete())->toBeFalse();
    } finally {
        Schema::dropIfExists('stock_movements');
    }
});

it('stores the barcode as text and has no stock column on products', function () {
    expect(Schema::hasColumn('products', 'stock'))->toBeFalse()
        ->and(Schema::hasColumn('products', 'stock_qty'))->toBeFalse()
        ->and(Schema::hasColumn('products', 'quantity'))->toBeFalse()
        // PostgreSQL'de string sütun varchar olarak raporlanır.
        ->and(Schema::getColumnType('products', 'barcode'))->toBe('varchar')
        ->and(Schema::getColumnType('products', 'sku'))->toBe('varchar');
});

it('filters products through the Livewire search component', function () {
    Product::factory()->create(['name' => 'Kablolu Kulaklık', 'sku' => 'LW-001', 'barcode' => '101010101010']);
    Product::factory()->create(['name' => 'USB Kablo', 'sku' => 'LW-002', 'barcode' => '202020202020']);

    Livewire::test(Index::class)
        ->assertSee('Kablolu Kulaklık')
        ->assertSee('USB Kablo')
        ->set('search', 'Kablolu')
        ->assertSee('Kablolu Kulaklık')
        ->assertDontSee('USB Kablo')
        ->set('search', 'LW-002')
        ->assertSee('USB Kablo')
        ->assertDontSee('Kablolu Kulaklık')
        ->set('search', '202020202020')
        ->assertSee('USB Kablo')
        ->assertDontSee('Kablolu Kulaklık');
});

it('initializes the Livewire search from the query string', function () {
    Product::factory()->create(['name' => 'Kablolu Kulaklık', 'sku' => 'QS-001', 'barcode' => '303030303030']);
    Product::factory()->create(['name' => 'USB Kablo', 'sku' => 'QS-002', 'barcode' => '404040404040']);

    $this->actingAs($this->user)
        ->get(route('products.index', ['search' => 'Kablolu']))
        ->assertOk()
        ->assertSee('Kablolu Kulaklık')
        ->assertDontSee('USB Kablo');
});

it('paginates products through the Livewire component', function () {
    foreach (range(1, 17) as $i) {
        Product::factory()->create(['name' => sprintf('Ürün %02d', $i), 'sku' => "PAGE-{$i}", 'barcode' => str_pad((string) $i, 12, '0', STR_PAD_LEFT)]);
    }

    Livewire::test(Index::class)
        ->assertSee('Ürün 01')
        ->assertDontSee('Ürün 17')
        ->call('gotoPage', 2)
        ->assertSee('Ürün 17')
        ->assertDontSee('Ürün 01');
});
