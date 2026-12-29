<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateUserCommand extends Command
{
    protected $signature = 'user:create
        {--name= : Kullanıcı adı}
        {--email= : E-posta adresi}
        {--password= : Şifre}';

    protected $description = 'Artisan üzerinden yeni bir kullanıcı oluşturur.';

    public function handle(): int
    {
        $name = $this->option('name') ?: $this->ask('Kullanıcı adı');
        $email = $this->option('email') ?: $this->ask('E-posta adresi');
        $password = $this->option('password') ?: $this->secret('Şifre');

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        if (User::where('email', $email)->exists()) {
            $this->error('Bu e-posta adresiyle zaten bir kullanıcı var.');

            return self::FAILURE;
        }

        User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ]);

        $this->info("Kullanıcı oluşturuldu: {$email}");

        return self::SUCCESS;
    }
}
