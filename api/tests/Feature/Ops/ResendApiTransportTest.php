<?php

use App\Mail\OpsDigestMail;
use App\Mail\StCheckFailedMail;
use App\Ops\OpsDigestMailer;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;

// Production sends mail with Resend's HTTPS API: Railway blocks outbound SMTP.
beforeEach(function () {
    config([
        'mail.default' => 'resend_api',
        'mail.mailers.resend_api.key' => 're_test_key',
        'mail.mailers.resend_api.endpoint' => 'https://api.resend.test/emails',
        'mail.from' => ['address' => 'onboarding@resend.dev', 'name' => 'EVCS Licensees'],
        'app.admin_email' => 'admin@example.test',
    ]);
});

it('posts the email to Resend over HTTPS with the API key', function () {
    Http::fake(['https://api.resend.test/emails' => Http::response(['id' => 'abc'])]);

    Mail::to('admin@example.test')->send(new StCheckFailedMail("The check failed.\nTry again."));

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.resend.test/emails'
        && $request->hasHeader('Authorization', 'Bearer re_test_key')
        && str_contains((string) $request['from'], '<onboarding@resend.dev>')
        && $request['to'] === ['admin@example.test']
        && $request['subject'] !== ''
        && str_contains((string) ($request['text'] ?? $request['html'] ?? ''), 'The check failed.'));
});

it('sends the operations report as HTML', function () {
    Http::fake(['https://api.resend.test/emails' => Http::response(['id' => 'abc'])]);

    expect(OpsDigestMailer::configured())->toBeTrue();
    Mail::to('admin@example.test')->send(new OpsDigestMail(['period' => 'daily', 'status' => 'ok', 'attention' => []], "# Daily operations report\n\nAll good.", null));

    Http::assertSent(fn (Request $request): bool => str_contains((string) $request['html'], 'Daily operations report'));
});

it('fails loudly when Resend refuses the email', function () {
    Http::fake(['https://api.resend.test/emails' => Http::response(['message' => 'Invalid API key'], 401)]);

    expect(fn () => Mail::to('admin@example.test')->send(new StCheckFailedMail('x')))
        ->toThrow(TransportException::class, 'Invalid API key');
});

it('counts as not set up without the API key', function () {
    config(['mail.mailers.resend_api.key' => '']);

    expect(OpsDigestMailer::configured())->toBeFalse();
});
