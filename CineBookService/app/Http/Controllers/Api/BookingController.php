<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Booking\HoldBookingRequest;
use App\Services\Booking\Commands\BookingCommand;
use App\Services\Booking\Commands\ShowtimeCommand;
use App\Services\Booking\Queries\BookingQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    public function catalog(BookingQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->catalog()]);
    }

    public function seats(Request $request, int $id, BookingQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->seats($id, $request->user() ? (int) $request->user()->userid : null)]);
    }

    public function active(Request $request, BookingQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->active((int) $request->user()->userid)]);
    }

    public function index(Request $request, BookingQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->userBookings((int) $request->user()->userid)]);
    }

    public function confirm(Request $request, string $code, BookingCommand $command): JsonResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 403, 'Xác nhận thử nghiệm chỉ khả dụng trên môi trường local hoặc testing.');

        return response()->json(['data' => $command->confirm($code, (int) $request->user()->userid)]);
    }

    public function show(Request $request, string $code, BookingQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->booking($code, (int) $request->user()->userid)]);
    }

    public function store(HoldBookingRequest $request, BookingCommand $command): JsonResponse
    {
        return response()->json(['data' => $command->hold((int) $request->user()->userid, $request->validated())], 201);
    }

    public function update(HoldBookingRequest $request, string $code, BookingCommand $command): JsonResponse
    {
        return response()->json(['data' => $command->hold((int) $request->user()->userid, $request->validated(), $code)]);
    }

    public function cancel(Request $request, string $code, BookingCommand $command): JsonResponse
    {
        return response()->json(['data' => $command->cancel($code, (int) $request->user()->userid)]);
    }

    public function createShowtime(Request $request, ShowtimeCommand $command, BookingQuery $query): JsonResponse
    {
        $data = $request->validate([
            'movieId' => ['required', 'integer', 'min:1'], 'screenId' => ['required', 'integer', 'min:1'],
            'startsAt' => ['required', 'date_format:Y-m-d\\TH:i:sP'],
            'ticketPrice' => ['nullable', 'numeric', 'decimal:0,2', 'min:1000', 'max:10000000'],
        ]);

        return response()->json(['data' => $query->showtime($command->create($data))], 201);
    }
}
