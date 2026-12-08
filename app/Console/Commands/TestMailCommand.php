<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Throwable;

#[Signature('beddy:test-mail {email : Indirizzo a cui inviare la prova}')]
#[Description('Invia un\'email di prova per verificare la configurazione SMTP del file .env')]
class TestMailCommand extends Command
{
    public function handle(): int
    {
        $email = $this->argument('email');

        if (Validator::make(['email' => $email], ['email' => 'required|email'])->fails()) {
            $this->error('Indirizzo email non valido.');

            return self::FAILURE;
        }

        $this->line('Invio tramite '.config('mail.default').' ('.config('mail.mailers.smtp.host').':'.config('mail.mailers.smtp.port').')…');

        try {
            Mail::raw('Se leggi questa email, l\'invio da Beddy Web Agency funziona.', function ($message) use ($email) {
                $message->to($email)->subject('Beddy Web Agency: email di prova');
            });
        } catch (Throwable $e) {
            $this->error('Invio non riuscito: '.$e->getMessage());
            $this->line('Controlla MAIL_HOST, MAIL_PORT, MAIL_SCHEME, MAIL_USERNAME e MAIL_PASSWORD nel file .env, poi lancia php artisan optimize:clear.');

            return self::FAILURE;
        }

        $this->info("Email di prova inviata a {$email}. Se non arriva, controlla anche la cartella spam.");

        return self::SUCCESS;
    }
}
