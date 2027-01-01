<?php

namespace App\Console\Commands\PBX;

use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FaxOutbox;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Symfony\Component\Process\Process;

final class ReceiveFaxMail extends Command
{
    protected $signature = 'nexvary:fax:receive-mail';

    protected $description = 'Receive one local MTA submission with server-supplied SASL identity and envelope recipient';

    public function handle(FaxOutbox $outbox): int
    {
        // Only the local submission agent supplies these process variables.
        // Never take an authenticated identity or an extension from MIME headers.
        try {
            [$tenantId,$actorId,$extensionId,$recipient] = explode('|', (string) config('nexvary.freeswitch.fax_mail_binding'));
            $tenant = Tenant::findOrFail($tenantId);
            $user = User::where('tenant_id', $tenantId)->where('active', true)->findOrFail($actorId);
            if (! $user->email_verified_at || ! $user->mfa_enabled || ! $user->hasRole('admin')
                || ! filter_var($user->email, FILTER_VALIDATE_EMAIL) || ! filter_var($recipient, FILTER_VALIDATE_EMAIL)
                || getenv('CX_MTA_SASL_USER') !== $user->email || getenv('CX_MTA_RCPT') !== $recipient) {
                return self::FAILURE;
            }
            $raw = stream_get_contents(STDIN, 8000001);
            $parser = new Process(['python3', '-I', base_path('scripts/fax-local-envelope.py')]);
            $parser->setInput($raw)->setTimeout(10)->mustRun();
            $mail = json_decode($parser->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            if ($mail['sender'] !== $user->email || $mail['target'] !== $recipient) {
                return self::FAILURE;
            }
            $digest = hash('sha256', $tenantId.'|'.$actorId.'|'.$mail['identity']);
            $file = tmpfile();
            $data = base64_decode($mail['document'], true);
            if (! $data || fwrite($file, $data) !== strlen($data) || ! fflush($file)) {
                return self::FAILURE;
            }
            $document = new UploadedFile(stream_get_meta_data($file)['uri'], 'mail.pdf', 'application/pdf', null, true);
            $outbox->queue($tenant, $user, $extensionId, $document, mailDigest: $digest);

            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Local fax mail was not accepted.');

            return self::FAILURE;
        } finally {
            if (isset($file) && is_resource($file)) {
                fclose($file);
            }
        }
    }
}
