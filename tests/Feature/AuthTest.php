<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('redirects guests from the home page to the login page', function () {
    $this->get(route('home'))
        ->assertRedirect(route('login'));
});

it('shows the home page to authenticated users', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('home'))
        ->assertOk()
        ->assertSee($user->name)
        ->assertSee('Çıkış Yap');
});

it('shows the login form without a registration page', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Giriş Yap')
        ->assertSee('E-posta')
        ->assertSee('Şifre')
        ->assertSee('Beni hatırla')
        ->assertDontSee('Kayıt Ol')
        ->assertDontSee('Kayıt ol');
});

it('does not expose register routes', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', [
        'name' => 'Yeni Kullanıcı',
        'email' => 'yeni@example.com',
        'password' => 'secret-password',
    ])->assertNotFound();
});

it('redirects authenticated users away from the login page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('login'))
        ->assertRedirect(route('home'));
});

it('authenticates a user with correct credentials', function () {
    $user = User::factory()->create(['password' => 'secret-password']);

    $this->from(route('login'))
        ->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'secret-password',
        ])
        ->assertRedirect(route('home'));

    $this->assertAuthenticatedAs($user);
});

it('rejects incorrect credentials', function () {
    $user = User::factory()->create(['password' => 'secret-password']);

    $this->from(route('login'))
        ->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('limits repeated failed login attempts', function () {
    $user = User::factory()->create(['password' => 'secret-password']);

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => $user->email,
                'password' => 'wrong-password',
            ])
            ->assertRedirect(route('login'));
    }

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])
        ->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertSee('Çok fazla hatalı giriş denemesi');
});

it('logs out an authenticated user', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('logout'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

it('redirects guests attempting to log out', function () {
    $this->post(route('logout'))
        ->assertRedirect(route('login'));
});

it('creates a user with the artisan command', function () {
    $this->artisan('user:create', [
        '--name' => 'Depo Personeli',
        '--email' => 'depo@example.com',
        '--password' => 'secret-password',
        '--no-interaction' => true,
    ])->assertSuccessful();

    $user = User::where('email', 'depo@example.com')->first();

    expect($user)->not->toBeNull()
        ->and($user->name)->toBe('Depo Personeli')
        ->and(Hash::check('secret-password', $user->password))->toBeTrue();
});

it('does not create a second user with the same email', function () {
    User::factory()->create(['email' => 'depo@example.com']);

    $this->artisan('user:create', [
        '--name' => 'Depo Personeli',
        '--email' => 'depo@example.com',
        '--password' => 'secret-password',
        '--no-interaction' => true,
    ])->assertExitCode(1);

    $this->assertDatabaseCount('users', 1);
});

it('rejects short passwords in the artisan command', function () {
    $this->artisan('user:create', [
        '--name' => 'Depo Personeli',
        '--email' => 'depo@example.com',
        '--password' => 'kisa',
        '--no-interaction' => true,
    ])->assertExitCode(1);

    $this->assertDatabaseMissing('users', ['email' => 'depo@example.com']);
});
