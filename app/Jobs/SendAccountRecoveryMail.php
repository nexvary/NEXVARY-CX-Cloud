<?php

namespace App\Jobs;

use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

final class SendAccountRecoveryMail implements ShouldQueue, ShouldBeEncrypted
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public function __construct(
        public readonly string $userId,
        #[\SensitiveParameter] private readonly string $token,
    ) {}

    public static function transportConfigured(): bool
    {
        $transport = config('mail.mailers.'.config('mail.default').'.transport');

        return in_array($transport, ['smtp', 'ses', 'ses-v2', 'postmark', 'resend', 'sendmail'], true);
    }

    public function handle(): void
    {
        $user = User::query()->whereKey($this->userId)->where('active', true)
            ->whereNull('deleted_at')->first();
        if (!$user || !Password::broker()->tokenExists($user, $this->token)) {
            $this->record('discarded');
            return;
        }
        if (!self::transportConfigured()) {
            $this->record('transport_unavailable');
            return;
        }

        try {
            $user->sendPasswordResetNotification($this->token);
        } catch (TransportExceptionInterface) {
            // Provider error messages can contain the recipient or an SMTP transcript.
            throw new RuntimeException('The account recovery mail transport failed.');
        }

        $this->record('transport_completed');
    }

    public function failed(Throwable $failure): void
    {
        $this->record('failed');
    }

    private function record(string $outcome): void
    {
        $user = User::query()->find($this->userId, ['id', 'tenant_id']);
        if (!$user) {
            return;
        }

        DB::table('audit_logs')->insert([
            'id' => Str::uuid(),
            'tenant_id' => $user->tenant_id,
            'model_type' => User::class,
            'model_id' => $user->id,
            'action' => 'email.account_recovery.'.$outcome,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
