<?php

use App\Services\Booking\Commands\BookingCommand;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$schema = $argv[1] ?? '';
if (! preg_match('/^booking_test_[a-f0-9]{16}$/', $schema)) {
    exit(2);
}
config(['database.default' => 'pgsql', 'database.connections.pgsql' => [
    'driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => 55432, 'database' => 'cinebook_test',
    'username' => 'cinebook_test', 'password' => '', 'charset' => 'utf8', 'prefix' => '',
    'search_path' => $schema, 'sslmode' => 'disable',
]]);
DB::purge('pgsql');
echo "ready\n";
fflush(STDOUT);
fgets(STDIN);
try {
    app(BookingCommand::class)->hold((int) $argv[2], ['showtimeId' => 1, 'seatIds' => [1],
        'fnbItems' => [], 'idempotencyKey' => 'race-'.$argv[2]]);
    echo json_encode(['status' => 201]);
} catch (HttpExceptionInterface $exception) {
    echo json_encode(['status' => $exception->getStatusCode()]);
}
