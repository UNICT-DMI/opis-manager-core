<?php

namespace Tests\Feature\Commands;

use App\User;
use Tests\TestCase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Foundation\Testing\RefreshDatabase;

class CreateUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_a_user_that_can_log_in(): void
    {
        $this->createUser('Password33', 'Password33')->assertExitCode(0)->run();

        $this->assertTrue(Hash::check('Password33', User::first()->password));

        $this->json('POST', '/api/auth/login', [
            'email' => 'mario.rossi@example.com',
            'password' => 'Password33',
        ])->assertOk();
    }

    public function test_rejects_weak_or_unconfirmed_passwords(): void
    {
        $this->createUser('weakpassword', 'weakpassword')->assertExitCode(1)->run();
        $this->createUser('Password33', 'Password34')->assertExitCode(1)->run();

        $this->assertSame(0, User::count());
    }

    public function test_rejects_an_email_already_in_use(): void
    {
        $this->createUser('Password33', 'Password33')->assertExitCode(0)->run();
        $this->createUser('Password33', 'Password33')->assertExitCode(1)->run();

        $this->assertSame(1, User::count());
    }

    private function createUser(string $password, string $confirmation)
    {
        return $this->artisan('utenti:crea', [
            'nome' => 'Mario',
            'cognome' => 'Rossi',
            'email' => 'mario.rossi@example.com',
        ])
            ->expectsQuestion('Password', $password)
            ->expectsQuestion('Conferma password', $confirmation);
    }
}
