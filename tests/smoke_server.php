<?php

require __DIR__ . '/bootstrap.php';

$listener = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
if ($listener === false) {
    throw new RuntimeException("Could not reserve a test port: $errorMessage");
}

$address = stream_socket_get_name($listener, false);
fclose($listener);
if ($address === false) {
    throw new RuntimeException('Could not determine the test server address.');
}

$serverLog = tmpfile();
if ($serverLog === false) {
    throw new RuntimeException('Could not create the test server log.');
}

$server = proc_open(
    [
        PHP_BINARY,
        '-S', $address,
        '-t', __DIR__ . '/../public',
        __DIR__ . '/../public/index.php',
    ],
    [0 => ['pipe', 'r'], 1 => $serverLog, 2 => $serverLog],
    $pipes
);
if ($server === false) {
    fclose($serverLog);
    throw new RuntimeException('Could not start the test server.');
}
fclose($pipes[0]);

register_shutdown_function(static function () use ($server, $serverLog): void {
    proc_terminate($server);
    proc_close($server);
    fclose($serverLog);
});

$baseUrl = 'http://' . $address;
$ready = false;
for ($attempt = 0; $attempt < 50; $attempt++) {
    $connection = @stream_socket_client('tcp://' . $address, $errorCode, $errorMessage, 0.1);
    if ($connection !== false) {
        fclose($connection);
        $ready = true;
        break;
    }

    if (!proc_get_status($server)['running']) {
        break;
    }
    usleep(100000);
}

if (!$ready) {
    rewind($serverLog);
    throw new RuntimeException('Test server did not start: ' . stream_get_contents($serverLog));
}
