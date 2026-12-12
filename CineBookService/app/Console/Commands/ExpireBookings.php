<?php

namespace App\Console\Commands;

use App\Services\Booking\Commands\BookingCommand;
use Illuminate\Console\Command;

class ExpireBookings extends Command
{
    protected $signature = 'bookings:expire';

    protected $description = 'Giải phóng ghế của các đơn giữ chỗ đã hết hạn';

    public function handle(BookingCommand $command): int
    {
        $this->info('Đã hết hạn '.$command->expire().' đơn giữ ghế.');

        return self::SUCCESS;
    }
}
