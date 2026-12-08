<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('Migration booking yêu cầu PostgreSQL.');
        }

        // Existing history needs a deliberate data migration; never invent its state.
        DB::statement('LOCK TABLE bookings, bookingdetails IN ACCESS EXCLUSIVE MODE');
        if (DB::table('bookings')->exists() || DB::table('bookingdetails')->exists()) {
            throw new RuntimeException('Đã có booking hoặc vé: cần kế hoạch chuyển đổi dữ liệu trước khi chạy migration.');
        }

        DB::statement('CREATE UNIQUE INDEX showtimes_id_screen_unique ON showtimes (showtimeid, screenid)');
        DB::statement('CREATE UNIQUE INDEX seats_id_screen_unique ON seats (seatid, screenid)');
        DB::statement('CREATE UNIQUE INDEX bookings_id_showtime_unique ON bookings (bookingid, showtimeid)');
        DB::statement('CREATE UNIQUE INDEX bookings_id_user_unique ON bookings (bookingid, userid)');
        DB::statement('CREATE UNIQUE INDEX bookingdetails_booking_seat_unique ON bookingdetails (bookingid, seatid)');

        DB::statement("ALTER TABLE bookings ADD COLUMN bookingstatus varchar(20) NOT NULL DEFAULT 'Held', ADD COLUMN expiresat timestamptz NULL, ADD COLUMN paidat timestamptz NULL, ADD COLUMN cancelledat timestamptz NULL, ADD CONSTRAINT bookings_bookingstatus_check CHECK (bookingstatus IN ('Held', 'Confirmed', 'Expired', 'Cancelled')), ADD CONSTRAINT bookings_hold_expiry_check CHECK (bookingstatus <> 'Held' OR expiresat IS NOT NULL), ADD CONSTRAINT bookings_total_nonnegative_check CHECK (totalamount >= 0), ADD CONSTRAINT bookings_user_showtime_required_check CHECK (userid IS NOT NULL AND showtimeid IS NOT NULL)");
        DB::statement('ALTER TABLE bookingdetails ADD CONSTRAINT bookingdetails_booking_seat_required_check CHECK (bookingid IS NOT NULL AND seatid IS NOT NULL), ADD CONSTRAINT bookingdetails_price_nonnegative_check CHECK (price >= 0)');

        DB::statement("CREATE TABLE showtimeseats (
            showtimeid integer NOT NULL,
            screenid integer NOT NULL,
            seatid integer NOT NULL,
            status varchar(16) NOT NULL DEFAULT 'Available',
            bookingid integer NULL,
            holdexpiresat timestamptz NULL,
            PRIMARY KEY (showtimeid, seatid),
            CONSTRAINT showtimeseats_showtime_screen_fk FOREIGN KEY (showtimeid, screenid) REFERENCES showtimes (showtimeid, screenid),
            CONSTRAINT showtimeseats_seat_screen_fk FOREIGN KEY (seatid, screenid) REFERENCES seats (seatid, screenid),
            CONSTRAINT showtimeseats_booking_showtime_fk FOREIGN KEY (bookingid, showtimeid) REFERENCES bookings (bookingid, showtimeid),
            CONSTRAINT showtimeseats_state_check CHECK (
                (status = 'Available' AND bookingid IS NULL AND holdexpiresat IS NULL) OR
                (status = 'Held' AND bookingid IS NOT NULL AND holdexpiresat IS NOT NULL) OR
                (status = 'Sold' AND bookingid IS NOT NULL AND holdexpiresat IS NULL)
            )
        )");
        DB::statement('CREATE INDEX showtimeseats_booking_idx ON showtimeseats (bookingid) WHERE bookingid IS NOT NULL');
        DB::statement("CREATE INDEX bookings_held_expiry_idx ON bookings (expiresat) WHERE bookingstatus = 'Held'");
        DB::statement('CREATE INDEX showtimes_movie_start_idx ON showtimes (movieid, starttime)');
        DB::statement('CREATE INDEX showtimes_screen_start_idx ON showtimes (screenid, starttime)');
        DB::statement('CREATE INDEX bookings_user_created_idx ON bookings (userid, createdat)');
        DB::statement("CREATE TABLE bookingrequests (
            userid integer NOT NULL REFERENCES users (userid),
            idempotencykey varchar(128) NOT NULL,
            requesthash char(64) NOT NULL,
            bookingid integer NOT NULL,
            createdat timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (userid, idempotencykey),
            CONSTRAINT bookingrequests_booking_user_fk FOREIGN KEY (bookingid, userid) REFERENCES bookings (bookingid, userid)
        )");
    }

    public function down(): void
    {
        throw new RuntimeException('Không tự rollback schema booking: cần kế hoạch bảo toàn dữ liệu giao dịch.');
    }
};
