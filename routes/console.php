<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;

// Cria (ou atualiza a senha de) o usuário que acessa o painel.
Artisan::command('app:create-admin {email} {--name=Administrador}', function (string $email) {
    $password = $this->secret('Senha (mínimo 10 caracteres)');
    $validator = Validator::make(['email' => $email, 'password' => $password], [
        'email' => ['required', 'email'],
        'password' => ['required', 'string', 'min:10'],
    ]);
    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }

    User::updateOrCreate(['email' => $email], [
        'name' => $this->option('name'),
        'password' => Hash::make($password),
    ]);
    $this->info("Usuário {$email} pronto.");

    return 0;
})->purpose('Cria o usuário administrador do painel');

// Para quem usa crontab: roda as tarefas periódicas (cada módulo registra as suas no CronRunner).
Schedule::command('app:cron')->everyMinute();
