<?php

use App\Models\User;

it('returns a successful response on the home page for authenticated users', function () {
    $this->actingAs(User::factory()->create())
        ->get('/')
        ->assertOk()
        ->assertSee('StokApp')
        ->assertSee('Tek mağazalık stok');
});

it('uses Turkish as the default locale', function () {
    expect(app()->getLocale())->toBe('tr');
});

it('defaults to dry-run sync and 90-day video retention', function () {
    expect(config('app.sync_dry_run'))->toBeTrue()
        ->and(config('app.video_retention_days'))->toBe(90);
});

it('defines the database queue driver used outside tests', function () {
    // phpunit.xml testler için QUEUE_CONNECTION=sync zorlar; varsayılan sürücü
    // config/queue.php'de env('QUEUE_CONNECTION', 'database') olarak tanımlı.
    expect(config('queue.connections.database.driver'))->toBe('database');
});

it('uses the Istanbul timezone', function () {
    expect(config('app.timezone'))->toBe('Europe/Istanbul');
});
