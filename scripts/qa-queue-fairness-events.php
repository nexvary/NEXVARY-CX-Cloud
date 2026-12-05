<?php

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment('ci', 'testing')) {
    exit(1);
}

function frame($socket): array
{
    $headers = [];
    while (($line = fgets($socket)) !== false && trim($line) !== '') {
        [$name, $value] = explode(':', $line, 2);
        $headers[strtolower(trim($name))] = trim($value);
    }
    $size = (int) ($headers['content-length'] ?? 0);
    if ($size < 0 || $size > 1048576 || ($line === false && $headers !== [])) {
        throw new RuntimeException('Invalid ESL frame.');
    }
    $body = $size === 0 ? '' : stream_get_contents($socket, $size);
    if (!is_string($body) || strlen($body) !== $size) {
        throw new RuntimeException('Incomplete ESL frame.');
    }
    return [$headers, $body];
}

$password = (string) config('nexvary.freeswitch.esl_password');
if (strlen($password) < 8 || preg_match('/[\r\n\x00]/', $password)) {
    exit(1);
}
$address = sprintf('tcp://%s:%d', config('nexvary.freeswitch.host'), (int) config('nexvary.freeswitch.esl_port'));
$socket = @stream_socket_client($address, $error, $message, 5);
if (!$socket) {
    exit(1);
}
stream_set_timeout($socket, 5);
try {
    [$header] = frame($socket);
    if (($header['content-type'] ?? '') !== 'auth/request') {
        exit(1);
    }
    foreach (["auth $password", 'event json CUSTOM callcenter::info'] as $command) {
        fwrite($socket, "$command\n\n");
        [$header] = frame($socket);
        if (!str_starts_with($header['reply-text'] ?? '', '+OK')) {
            exit(1);
        }
    }
    echo "READY\n";
    flush();
    $deadline = time() + 420;
    while (!feof($socket) && time() < $deadline) {
        [$header, $body] = frame($socket);
        if (($header['content-type'] ?? '') !== 'text/event-json') {
            continue;
        }
        $event = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        $queue = $event['CC-Queue'] ?? '';
        $action = $event['CC-Action'] ?? '';
        $member = $event['CC-Member-Session-UUID'] ?? '';
        if (!in_array($queue, array_slice($argv, 1), true) || !preg_match('/^[a-f0-9-]{36}$/D', $member)
            || !in_array($action, ['member-queue-start', 'member-queue-resume', 'agent-offering', 'bridge-agent-start', 'bridge-agent-fail', 'member-queue-end'], true)) {
            continue;
        }
        $agent = $event['CC-Agent'] ?? '';
        $cause = $event['CC-Hangup-Cause'] ?? $event['CC-Cause'] ?? '';
        if (preg_match('/^[a-zA-Z0-9_-]*$/D', $agent) && preg_match('/^[a-zA-Z0-9_-]*$/D', $cause)) {
            printf("%s\t%s\t%s\t%s\t%s\t%d\n", $member, $queue, $action, $agent, $cause, (int) ($event['Event-Date-Timestamp'] ?? 0));
            flush();
        }
    }
} catch (Throwable) {
    fwrite(STDERR, "Synthetic call center event stream ended with a malformed receipt.\n");
    exit(1);
} finally {
    fclose($socket);
}
