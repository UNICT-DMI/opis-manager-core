<?php

namespace App\Console\Commands;

use App\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreaUtente extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'utenti:crea {nome} {cognome} {email}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Crea un utente per un maintainer';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(): int
    {
        $data = [
            'nome' => $this->argument('nome'),
            'cognome' => $this->argument('cognome'),
            'email' => $this->argument('email'),
            'password' => $this->secret('Password'),
            'password_confirmation' => $this->secret('Conferma password'),
        ];

        $validator = Validator::make($data, [
            'nome' => 'required|string',
            'cognome' => 'required|string',
            'email' => 'required|email|unique:users,email',
            'password' => [
                'required',
                'between:8,32',
                'regex:/[a-z]/',
                'regex:/[A-Z]/',
                'regex:/[0-9]/',
                'confirmed',
            ],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return 1;
        }

        User::create($validator->validated());
        $this->info('Utente creato correttamente');

        return 0;
    }
}
