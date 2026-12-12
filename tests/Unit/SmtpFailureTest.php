<?php

use App\Services\Mail\SmtpFailure;
use Symfony\Component\Mailer\Exception\TransportException;

it('describes SMTP failures without reflecting server text', function ($message, $code, $english, $arabic) {
    $exception = new TransportException($message.' private-mailbox@example.test', $code);
    expect(SmtpFailure::describe($exception, false))->toContain($english)->not->toContain('private-mailbox');
    expect(SmtpFailure::describe($exception, true))->toContain($arabic)->not->toContain('private-mailbox');
})->with([
    ['Connection could not be established: getaddrinfo failed', 0, 'DNS', 'DNS'],
    ['Connection could not be established: SSL operation failed', 0, 'encryption', 'تشفير'],
    ['TLS required but neither TLS or STARTTLS are in use', 0, 'encryption', 'تشفير'],
    ['Connection refused', 0, 'connect', 'الاتصال'],
    ['Failed to authenticate on SMTP server with username', 0, 'authentication', 'مصادقة'],
    ['Unexpected response', 550, 'rejected', 'رفض'],
    ['Internal transport failure', 0, 'request failed', 'إتمام'],
]);
