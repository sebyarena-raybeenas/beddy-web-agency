<?php

use App\Models\User;
use App\Notifications\UserInvitation;
use Illuminate\Support\Facades\Notification;

it('creates the user and sends the invitation', function () {
    Notification::fake();

    $this->artisan('beddy:invite', ['name' => 'Mario Rossi', 'email' => 'mario@example.test'])
        ->expectsOutputToContain('Invito inviato a mario@example.test')
        ->assertSuccessful();

    $user = User::where('email', 'mario@example.test')->firstOrFail();
    expect($user->name)->toBe('Mario Rossi');
    Notification::assertSentTo($user, UserInvitation::class);
});

it('fails with an Italian message when the email already exists', function () {
    Notification::fake();
    User::factory()->create(['email' => 'mario@example.test']);

    $this->artisan('beddy:invite', ['name' => 'Mario Rossi', 'email' => 'mario@example.test'])
        ->expectsOutputToContain('Invito non inviato')
        ->assertFailed();

    Notification::assertNothingSent();
});

it('fails on an invalid email', function () {
    Notification::fake();

    $this->artisan('beddy:invite', ['name' => 'Mario Rossi', 'email' => 'non-valida'])
        ->assertFailed();

    expect(User::where('name', 'Mario Rossi')->exists())->toBeFalse();
});

it('sends a test email with beddy:test-mail', function () {
    $this->artisan('beddy:test-mail', ['email' => 'prova@esempio.test'])
        ->expectsOutputToContain('Email di prova inviata')
        ->assertSuccessful();

    $messages = app('mailer')->getSymfonyTransport()->messages();
    expect($messages)->toHaveCount(1)
        ->and($messages[0]->getOriginalMessage()->getSubject())->toBe('Beddy Web Agency: email di prova');

    $this->artisan('beddy:test-mail', ['email' => 'non-valida'])->assertFailed();
});
