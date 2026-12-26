<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\BookingController;
use App\Models\User;
use App\Services\Booking\Commands\BookingCommand;
use App\Services\Booking\Queries\BookingQuery;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class BookingHoldTest extends TestCase
{
    private ?string $testSchema = null;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('CINEBOOK_TEST_PG') !== '1') {
            $this->markTestSkipped('Run with CINEBOOK_TEST_PG=1 against the isolated local PostgreSQL fixture.');
        }
        $this->testSchema = 'booking_test_'.bin2hex(random_bytes(8));
        config(['database.default' => 'pgsql', 'database.connections.pgsql' => [
            'driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => 55432, 'database' => 'cinebook_test',
            'username' => 'cinebook_test', 'password' => '', 'charset' => 'utf8', 'prefix' => '',
            'search_path' => $this->testSchema, 'sslmode' => 'disable',
        ]]);
        DB::purge('pgsql');
        DB::statement('CREATE SCHEMA '.$this->testSchema);
        DB::unprepared(file_get_contents(base_path('tests/Support/schema.sql')));
        DB::transaction(function (): void {
            (require database_path('migrations/2026_12_08_010000_add_booking_seat_reservations.php'))->up();
        });
        DB::statement("ALTER TABLE screens ADD COLUMN experience varchar(20) DEFAULT 'standard'");
        DB::statement('ALTER TABLE users ADD COLUMN membership_tier_id bigint NULL');
        DB::table('cities')->insert(['cityid' => 1, 'cityname' => 'Test city']);
        DB::table('theaters')->insert(['theaterid' => 1, 'cityid' => 1, 'theatername' => 'Test theater', 'address' => 'Test']);
        DB::table('screens')->insert([
            ['screenid' => 1, 'theaterid' => 1, 'screenname' => 'Screen 1', 'totalseats' => 3],
            ['screenid' => 2, 'theaterid' => 1, 'screenname' => 'Screen 2', 'totalseats' => 1],
        ]);
        DB::table('seatcategories')->insert([
            ['categoryid' => 1, 'categoryname' => 'VIP', 'basepricemultiplier' => '1.25', 'fixedprice' => '100000'],
            ['categoryid' => 2, 'categoryname' => 'Standard', 'basepricemultiplier' => '1.00', 'fixedprice' => '85000'],
            ['categoryid' => 3, 'categoryname' => 'Ghế đôi', 'basepricemultiplier' => '2.00', 'fixedprice' => '180000'],
        ]);
        DB::table('seats')->insert([
            ['seatid' => 1, 'screenid' => 1, 'categoryid' => 1, 'rowname' => 'A', 'seatnumber' => 1],
            ['seatid' => 2, 'screenid' => 1, 'categoryid' => 1, 'rowname' => 'A', 'seatnumber' => 2],
            ['seatid' => 3, 'screenid' => 1, 'categoryid' => 3, 'rowname' => 'B', 'seatnumber' => 1],
            ['seatid' => 4, 'screenid' => 2, 'categoryid' => 1, 'rowname' => 'A', 'seatnumber' => 1],
            ['seatid' => 5, 'screenid' => 1, 'categoryid' => 2, 'rowname' => 'C', 'seatnumber' => 1],
            ['seatid' => 6, 'screenid' => 1, 'categoryid' => 3, 'rowname' => 'B', 'seatnumber' => 2],
        ]);
        DB::table('movies')->insert(['movieid' => 1, 'title' => 'Test movie', 'durationminutes' => 90,
            'releasedate' => '2020-01-01', 'language' => 'VI']);
        foreach ([1, 2] as $id) {
            $start = now(BookingQuery::TIMEZONE)->addDays($id);
            DB::table('showtimes')->insert(['showtimeid' => $id, 'movieid' => 1, 'screenid' => 1,
                'starttime' => $start->toDateTimeString(), 'endtime' => $start->copy()->addMinutes(90)->toDateTimeString(), 'ticketprice' => '95000']);
        }
        DB::statement("SELECT setval(pg_get_serial_sequence('showtimes', 'showtimeid'), 2)");
        DB::table('roles')->insert([['roleid' => 1, 'rolename' => 'customer'], ['roleid' => 2, 'rolename' => 'admin']]);
        foreach ([1, 2, 3] as $id) {
            DB::table('users')->insert(['userid' => $id, 'roleid' => $id === 3 ? 2 : 1,
                'fullname' => 'User '.$id, 'email' => 'user'.$id.'@test.local', 'passwordhash' => Hash::make('test-password')]);
        }
        DB::table('fooditems')->insert(['foodid' => 1, 'itemname' => 'Popcorn', 'category' => 'Food', 'price' => '35000']);
        $this->customer = User::findOrFail(1);
    }

    protected function tearDown(): void
    {
        try {
            $this->travelBack();
            if ($this->testSchema !== null) {
                DB::statement('DROP SCHEMA '.$this->testSchema.' CASCADE');
            }
        } finally {
            parent::tearDown();
        }
    }

    private function hold(int $userId = 1, array $seats = [1], int $showtime = 1, string $key = 'first', ?string $code = null, array $food = []): array
    {
        return app(BookingCommand::class)->hold($userId, [
            'showtimeId' => $showtime, 'seatIds' => $seats, 'fnbItems' => $food, 'idempotencyKey' => $key,
        ], $code);
    }

    private function assertHttpError(int $status, callable $action): void
    {
        try {
            $action();
            $this->fail('Expected HTTP '.$status);
        } catch (HttpExceptionInterface $exception) {
            $this->assertSame($status, $exception->getStatusCode());
        }
    }

    public function test_selection_holds_immediately_for_ten_minutes_and_is_scoped_to_showtime(): void
    {
        $this->travelTo(now()->startOfSecond());
        $held = $this->hold();
        $this->assertSame('Held', $held['bookingStatus']);
        $this->assertSame('100000.00', $held['totalAmount']);
        $this->assertSame(600, (int) CarbonImmutable::parse($held['serverTime'])->diffInSeconds(CarbonImmutable::parse($held['expiresAt'])));
        $this->assertDatabaseHas('showtimeseats', ['showtimeid' => 1, 'seatid' => 1, 'status' => 'Held']);
        $other = $this->hold(2, [1], 2, 'other-showtime');
        $this->assertNotSame($held['bookingCode'], $other['bookingCode']);
        $this->assertCount(2, DB::table('showtimeseats')->where('seatid', 1)->where('status', 'Held')->get());
    }

    public function test_map_and_hold_use_fixed_category_prices_not_showtime_price(): void
    {
        DB::table('showtimes')->where('showtimeid', 1)->update(['ticketprice' => '999999']);
        $map = app(BookingQuery::class)->seats(1, 1);
        $prices = collect($map['seats'])->pluck('price', 'id');
        $this->assertSame('100000.00', $prices[1]);
        $this->assertSame('180000.00', $prices[3]);
        $this->assertSame('85000.00', $prices[5]);
        $this->assertSame('85000.00', $map['showtime']['ticketPrice']);
        $held = $this->hold(1, [1, 3, 5, 6], 1, 'fixed-prices');
        $this->assertSame('365000.00', $held['totalAmount']);
    }

    public function test_double_seat_requires_both_and_locks_the_pair_at_one_price(): void
    {
        $this->assertHttpError(422, fn () => $this->hold(1, [3], 1, 'partial'));
        $held = $this->hold(1, [3, 6], 1, 'pair');
        $this->assertSame('180000.00', $held['totalAmount']);
        $this->assertSame(['90000.00', '90000.00'], array_column($held['seats'], 'price'));
        $this->assertHttpError(409, fn () => $this->hold(2, [3, 6], 1, 'other-pair'));
    }

    public function test_seat_layout_migration_preserves_ids_and_sets_categories(): void
    {
        DB::statement("SELECT setval(pg_get_serial_sequence('seats', 'seatid'), 6)");
        DB::transaction(fn () => (require database_path('migrations/2026_12_12_010000_expand_screen_seat_layouts.php'))->up());
        $this->assertSame(64, DB::table('seats')->where('screenid', 1)->count());
        $this->assertSame(64, (int) DB::table('screens')->where('screenid', 1)->value('totalseats'));
        $this->assertDatabaseHas('seats', ['seatid' => 1, 'screenid' => 1, 'rowname' => 'A', 'seatnumber' => 1, 'categoryid' => 2]);
        foreach (['A' => 2, 'C' => 2, 'D' => 1, 'G' => 1, 'H' => 3] as $row => $category) {
            $this->assertSame(8, DB::table('seats')->where('screenid', 1)->where('rowname', $row)->where('categoryid', $category)->count());
        }
    }

    public function test_conflicting_multi_seat_request_rolls_back_every_seat(): void
    {
        $this->hold();
        $this->assertHttpError(409, fn () => $this->hold(2, [2, 1], 1, 'competitor'));
        $this->assertDatabaseHas('showtimeseats', ['showtimeid' => 1, 'seatid' => 2, 'status' => 'Available']);
        $this->assertSame(1, DB::table('bookings')->count());
        $this->assertSame(1, DB::table('bookingrequests')->count());
    }

    public function test_confirm_locks_seats_and_lists_only_the_owners_tickets(): void
    {
        $held = $this->hold(1, [1, 2]);
        $url = '/api/v1/bookings/'.$held['bookingCode'].'/confirm';
        $this->actingAs(User::findOrFail(2))->postJson($url)->assertNotFound();
        $this->getJson('/api/v1/bookings')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->customer)->postJson($url)->assertOk()->assertJsonPath('data.bookingStatus', 'Confirmed')->assertJsonPath('data.paymentStatus', 'Paid');
        $this->postJson($url)->assertOk()->assertJsonPath('data.bookingStatus', 'Confirmed');
        $this->assertSame(2, DB::table('showtimeseats')->where('showtimeid', 1)->where('status', 'Sold')->count());
        $this->assertHttpError(409, fn () => $this->hold(2, [1], 1, 'sold'));
        $this->getJson('/api/v1/bookings')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.bookingCode', $held['bookingCode']);
        $this->travel(11)->minutes();
        app(BookingCommand::class)->expire();
        $this->assertSame(2, DB::table('showtimeseats')->where('status', 'Sold')->count());
    }

    public function test_expired_hold_cannot_be_confirmed(): void
    {
        $held = $this->hold();
        $this->travel(11)->minutes();
        $this->actingAs($this->customer)->postJson('/api/v1/bookings/'.$held['bookingCode'].'/confirm')->assertStatus(409);
        $this->assertSame(0, DB::table('showtimeseats')->where('status', 'Sold')->count());
    }

    public function test_previously_confirmed_unpaid_booking_can_be_marked_paid(): void
    {
        $held = $this->hold();
        $id = DB::table('bookings')->where('bookingcode', $held['bookingCode'])->value('bookingid');
        DB::table('bookings')->where('bookingid', $id)->update(['bookingstatus' => 'Confirmed']);
        DB::table('showtimeseats')->where('bookingid', $id)->update(['status' => 'Sold', 'holdexpiresat' => null]);
        $this->actingAs($this->customer)->postJson('/api/v1/bookings/'.$held['bookingCode'].'/confirm')
            ->assertOk()->assertJsonPath('data.paymentStatus', 'Paid');
        $this->assertNotNull(DB::table('bookings')->where('bookingid', $id)->value('paidat'));
    }

    public function test_ticket_list_shows_only_owners_active_holds_and_hides_expired(): void
    {
        $held = $this->hold();
        $this->actingAs(User::findOrFail(2))->getJson('/api/v1/bookings')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->customer)->getJson('/api/v1/bookings')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.bookingCode', $held['bookingCode'])
            ->assertJsonPath('data.0.bookingStatus', 'Held')->assertJsonPath('data.0.seats.0', 'A1');
        $this->travel(11)->minutes();
        $this->getJson('/api/v1/bookings')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_demo_confirmation_is_disabled_outside_local_and_testing(): void
    {
        $held = $this->hold();
        $original = app()->environment();
        app()['env'] = 'production';
        try {
            $this->assertHttpError(403, fn () => app(BookingController::class)->confirm(
                Request::create('/'), $held['bookingCode'], app(BookingCommand::class)
            ));
            $this->assertSame(0, DB::table('showtimeseats')->where('status', 'Sold')->count());
        } finally {
            app()['env'] = $original;
        }
    }

    public function test_foreign_screen_seats_and_duplicate_seats_are_rejected(): void
    {
        $this->actingAs($this->customer)->postJson('/api/v1/bookings', ['showtimeId' => 1, 'seatIds' => [1, 1], 'fnbItems' => []],
            ['Idempotency-Key' => 'duplicate'])->assertUnprocessable();
        $this->assertHttpError(422, fn () => $this->hold(1, [4]));
        $this->assertSame(0, DB::table('bookings')->count());
    }

    public function test_expired_hold_is_available_without_waiting_for_scheduler_and_history_survives(): void
    {
        $held = $this->hold();
        $this->travel(11)->minutes();
        $map = app(BookingQuery::class)->seats(1, 2);
        $this->assertSame('Available', $map['seats'][0]['status']);
        $this->hold(2, [1], 1, 'take-expired');
        $this->assertDatabaseHas('bookings', ['bookingcode' => $held['bookingCode'], 'bookingstatus' => 'Expired']);
        $this->assertSame(2, DB::table('bookingdetails')->where('seatid', 1)->count());
        $this->assertHttpError(409, fn () => $this->hold(1, [1], 1, 'late-update', $held['bookingCode']));
    }

    public function test_editing_does_not_extend_expiry_and_releases_deselected_seats(): void
    {
        $held = $this->hold();
        $this->travel(3)->minutes();
        $changed = $this->hold(1, [2], 1, 'change', $held['bookingCode']);
        $this->assertSame($held['expiresAt'], $changed['expiresAt']);
        $this->assertSame([2], array_column($changed['seats'], 'id'));
        $this->assertDatabaseHas('showtimeseats', ['showtimeid' => 1, 'seatid' => 1, 'status' => 'Available', 'bookingid' => null]);
        $this->assertSame($held['bookingCode'], app(BookingQuery::class)->active(1)['bookingCode']);
    }

    public function test_held_prices_survive_catalog_price_changes(): void
    {
        $items = [['type' => 'food', 'itemId' => 1, 'quantity' => 1]];
        $held = $this->hold(1, [1], 1, 'snapshot', null, $items);
        DB::table('fooditems')->where('foodid', 1)->update(['price' => '99000']);
        DB::table('seatcategories')->where('categoryid', 1)->update(['fixedprice' => '180000']);
        $changed = $this->hold(1, [1, 2], 1, 'snapshot-change', $held['bookingCode'], $items);
        $this->assertSame('100000.00', $changed['seats'][0]['price']);
        $this->assertSame('180000.00', $changed['seats'][1]['price']);
        $this->assertSame('35000.00', $changed['fnbItems'][0]['unitPrice']);
        $this->assertSame('315000.00', $changed['totalAmount']);
        $this->assertSame($held['expiresAt'], $changed['expiresAt']);
    }

    public function test_food_only_changes_preserve_held_pair_prices_and_expiry(): void
    {
        $held = $this->hold(1, [3, 6], 1, 'pair-before-food');
        $slots = DB::table('showtimeseats')->where('showtimeid', 1)->whereIn('seatid', [3, 6])->orderBy('seatid')->get()->all();
        $this->travel(2)->minutes();
        DB::table('seatcategories')->where('categoryid', 3)->update(['fixedprice' => '220000']);
        $changed = $this->hold(1, [3, 6], 1, 'pair-add-food', $held['bookingCode'], [['type' => 'food', 'itemId' => 1, 'quantity' => 2]]);
        $this->assertSame('250000.00', $changed['totalAmount']);
        $this->assertSame($held['seats'], $changed['seats']);
        $this->assertSame($held['expiresAt'], $changed['expiresAt']);
        $this->assertEquals($slots, DB::table('showtimeseats')->where('showtimeid', 1)->whereIn('seatid', [3, 6])->orderBy('seatid')->get()->all());
        $removed = $this->hold(1, [3, 6], 1, 'pair-remove-food', $held['bookingCode']);
        $this->assertSame('180000.00', $removed['totalAmount']);
        $this->assertSame([], $removed['fnbItems']);
        $this->assertSame($held['expiresAt'], $removed['expiresAt']);
        $this->assertHttpError(409, fn () => $this->hold(2, [3, 6], 1, 'pair-competitor'));
    }

    public function test_idempotent_replay_returns_one_booking_without_extending_expiry(): void
    {
        $held = $this->hold();
        $this->travel(2)->minutes();
        $replay = $this->hold();
        $this->assertSame($held['bookingCode'], $replay['bookingCode']);
        $this->assertSame($held['expiresAt'], $replay['expiresAt']);
        $this->assertSame(1, DB::table('bookings')->count());
        $this->assertHttpError(409, fn () => $this->hold(1, [2]));
        $this->assertHttpError(409, fn () => $this->hold(1, [2], 2, 'new-live-hold'));
    }

    public function test_cancel_is_idempotent_and_only_owner_can_read_or_cancel(): void
    {
        $held = $this->hold();
        $this->actingAs(User::findOrFail(2))->getJson('/api/v1/bookings/'.$held['bookingCode'])->assertNotFound();
        $this->postJson('/api/v1/bookings/'.$held['bookingCode'].'/cancel')->assertNotFound();
        $command = app(BookingCommand::class);
        $this->assertSame('Cancelled', $command->cancel($held['bookingCode'], 1)['bookingStatus']);
        $this->assertSame('Cancelled', $command->cancel($held['bookingCode'], 1)['bookingStatus']);
        $this->assertDatabaseHas('showtimeseats', ['showtimeid' => 1, 'seatid' => 1, 'status' => 'Available']);
        $this->assertSame(1, DB::table('bookingdetails')->count());
    }

    public function test_guest_and_inactive_user_cannot_hold_and_prices_come_from_server(): void
    {
        $body = ['showtimeId' => 1, 'seatIds' => [1], 'fnbItems' => [['type' => 'food', 'itemId' => 1, 'quantity' => 2]], 'totalAmount' => '1'];
        $this->postJson('/api/v1/bookings', $body, ['Idempotency-Key' => 'guest'])->assertUnauthorized();
        $this->actingAs($this->customer)->postJson('/api/v1/bookings', $body, ['Idempotency-Key' => 'real-price'])
            ->assertCreated()->assertJsonPath('data.totalAmount', '170000.00');
        DB::table('users')->where('userid', 1)->update(['isactive' => false]);
        $this->assertHttpError(403, fn () => $this->hold(1, [2], 1, 'inactive'));
    }

    public function test_showtime_deadline_caps_hold_and_started_showtime_cannot_be_booked(): void
    {
        $this->travelTo(now()->startOfSecond());
        DB::table('showtimes')->where('showtimeid', 1)->update(['starttime' => now(BookingQuery::TIMEZONE)->addMinutes(2)->toDateTimeString()]);
        $held = $this->hold();
        $this->assertSame(120, (int) CarbonImmutable::parse($held['serverTime'])->diffInSeconds(CarbonImmutable::parse($held['expiresAt'])));
        $this->travel(3)->minutes();
        $this->assertHttpError(409, fn () => $this->hold(2, [2], 1, 'started'));
        $this->artisan('bookings:expire')->assertSuccessful();
        $this->assertDatabaseHas('bookings', ['bookingcode' => $held['bookingCode'], 'bookingstatus' => 'Expired']);
    }

    public function test_scheduler_does_not_release_sold_seats_and_public_map_hides_owners(): void
    {
        $held = $this->hold();
        $bookingId = DB::table('bookings')->where('bookingcode', $held['bookingCode'])->value('bookingid');
        DB::table('bookings')->where('bookingid', $bookingId)->update(['paymentstatus' => 'Paid', 'bookingstatus' => 'Confirmed']);
        DB::table('showtimeseats')->where('bookingid', $bookingId)->update(['status' => 'Sold', 'holdexpiresat' => null]);
        $this->travel(11)->minutes();
        $this->artisan('bookings:expire')->assertSuccessful();
        $this->assertDatabaseHas('showtimeseats', ['showtimeid' => 1, 'seatid' => 1, 'status' => 'Sold']);
        $map = $this->getJson('/api/v1/showtimes/1/seats')->assertOk()->json('data.seats.0');
        $this->assertSame('Sold', $map['status']);
        $this->assertArrayNotHasKey('userid', $map);
        $this->assertArrayNotHasKey('bookingCode', $map);
        $this->assertHttpError(409, fn () => $this->hold(2, [1], 1, 'sold'));
    }

    public function test_showtime_creation_is_admin_only_and_rejects_overlap(): void
    {
        $body = ['movieId' => 1, 'screenId' => 1, 'startsAt' => now(BookingQuery::TIMEZONE)->addDays(3)->toIso8601String(), 'ticketPrice' => '100000'];
        $this->actingAs($this->customer)->postJson('/api/v1/showtimes', $body)->assertForbidden();
        $this->actingAs(User::findOrFail(3))->postJson('/api/v1/showtimes', $body)->assertCreated();
        $this->postJson('/api/v1/showtimes', $body)->assertConflict();
        $this->putJson('/api/v1/master-data/seats/1', ['screenid' => 1, 'categoryid' => 1, 'rowname' => 'Z', 'seatnumber' => 1])->assertUnprocessable();
    }

    public function test_showtimes_require_fifteen_minutes_between_screenings(): void
    {
        $start = now(BookingQuery::TIMEZONE)->addDays(5)->startOfMinute();
        $this->actingAs(User::findOrFail(3));
        $body = ['movieId' => 1, 'screenId' => 1, 'startsAt' => $start->toIso8601String()];
        $this->postJson('/api/v1/showtimes', $body)->assertCreated();
        $body['startsAt'] = $start->copy()->addMinutes(104)->toIso8601String();
        $this->postJson('/api/v1/showtimes', $body)->assertConflict();
        $body['startsAt'] = $start->copy()->addMinutes(105)->toIso8601String();
        $this->postJson('/api/v1/showtimes', $body)->assertCreated();
    }

    public function test_two_processes_competing_for_a_seat_have_exactly_one_winner(): void
    {
        $processes = [];
        foreach ([1, 2] as $userId) {
            $process = proc_open([PHP_BINARY, base_path('tests/Support/hold-worker.php'), $this->testSchema, (string) $userId],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
            $this->assertIsResource($process);
            $processes[] = [$process, $pipes];
        }
        foreach ($processes as [$process, $pipes]) {
            $this->assertSame("ready\n", fgets($pipes[1]));
        }
        foreach ($processes as [$process, $pipes]) {
            fwrite($pipes[0], "go\n");
            fclose($pipes[0]);
        }
        $statuses = [];
        foreach ($processes as [$process, $pipes]) {
            $output = stream_get_contents($pipes[1]);
            $errors = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $this->assertSame(0, proc_close($process), $errors);
            $statuses[] = json_decode($output, true, flags: JSON_THROW_ON_ERROR)['status'];
        }
        sort($statuses);
        $this->assertSame([201, 409], $statuses);
        $this->assertSame(1, DB::table('bookings')->count());
        $this->assertSame(1, DB::table('showtimeseats')->where('seatid', 1)->where('status', 'Held')->count());
    }
}
