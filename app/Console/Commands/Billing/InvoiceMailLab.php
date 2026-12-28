<?php

namespace App\Console\Commands\Billing;

use App\Services\Billing\InvoiceMail;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

final class InvoiceMailLab extends Command
{
    protected $signature = 'nexvary:billing:invoice-lab {tenant} {invoice} {actor} {recipient} {port} {--resend=}';
    protected $description = 'Queue and attempt an internal invoice copy on a dedicated loopback test receiver';

    public function handle(InvoiceMail $mailer): int
    {
        $args = array_map(fn ($key) => $this->argument($key), ['tenant', 'invoice', 'actor', 'recipient']);
        $port = $this->argument('port');
        $parent = $this->option('resend');
        if (!app()->environment('testing', 'local') || !collect($args)->every(fn ($value) => Str::isUuid($value))
            || ($parent !== null && !Str::isUuid($parent)) || !ctype_digit($port) || (int) $port < 1024 || (int) $port > 65535) {
            return self::INVALID;
        }
        $id = $mailer->enqueue(...[...$args, $parent]);
        $state = $mailer->deliver($id, (int) $port);
        $this->line($id.' '.$state);
        return in_array($state, ['sent', 'idle'], true) ? self::SUCCESS : self::FAILURE;
    }
}
