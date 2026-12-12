<?php

namespace App\Http\Requests\Booking;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HoldBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['idempotencyKey' => $this->header('Idempotency-Key')]);
    }

    public function rules(): array
    {
        return [
            'showtimeId' => ['required', 'integer', 'min:1'],
            'seatIds' => ['required', 'array', 'min:1', 'max:12'],
            'seatIds.*' => ['required', 'integer', 'min:1', 'distinct'],
            'fnbItems' => ['present', 'array', 'max:30'],
            'fnbItems.*' => ['array:type,itemId,quantity'],
            'fnbItems.*.type' => ['required', Rule::in(['food', 'combo'])],
            'fnbItems.*.itemId' => ['required', 'integer', 'min:1'],
            'fnbItems.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
            'idempotencyKey' => ['required', 'string', 'max:128', 'regex:/^[a-zA-Z0-9_-]+$/'],
        ];
    }
}
