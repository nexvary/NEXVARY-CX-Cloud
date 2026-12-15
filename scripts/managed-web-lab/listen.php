<?php

if (PHP_SAPI !== 'cli' || getenv('CX_MANAGED_WEB_LAB') !== 'ephemeral' || !is_file('/.dockerenv')) {
    exit(1);
}

// One request per process, as with the managed socket unit.
$listener = stream_socket_server('unix:///run/nexvary-cx-fusionpbx/gateway.sock');
while ($connection = stream_socket_accept($listener, -1)) {
    $process = proc_open(['php', '/work/installer/fusionpbx/gateway-broker.php'],
        [$connection, $connection, STDERR], $pipes);
    proc_close($process);
    fclose($connection);
}
