<?php

namespace App\Http\Requests\MasterData;

use App\Domain\Movie\Enums\MovieStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMasterDataRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return match ($this->route('catalog')) {
            'cities' => ['cityname' => ['required', 'string', 'max:100'], 'isactive' => ['required', 'boolean']],
            'theaters' => ['theatername' => ['required', 'string', 'max:150'], 'cityid' => ['required', 'integer', Rule::exists('cities', 'cityid')], 'address' => ['required', 'string'], 'isactive' => ['required', 'boolean']],
            'screens' => ['screenname' => ['required', 'string', 'max:50'], 'theaterid' => ['required', 'integer', Rule::exists('theaters', 'theaterid')], 'totalseats' => ['nullable', 'integer', 'min:0'], 'experience' => ['required', Rule::in(['standard', 'gold', 'bed'])]],
            'seatcategories' => ['categoryname' => ['required', 'string', 'max:50'], 'basepricemultiplier' => ['sometimes', 'numeric', 'min:0.01', 'max:9.99'], 'fixedprice' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999.99']],
            'seats' => ['screenid' => ['required', 'integer', Rule::exists('screens', 'screenid')], 'categoryid' => ['required', 'integer', Rule::exists('seatcategories', 'categoryid')], 'rowname' => ['required', 'string', 'max:5'], 'seatnumber' => ['required', 'integer', 'min:1']],
            'genres' => ['genrename' => ['required', 'string', 'max:100'], 'description' => ['nullable', 'string']],
            'movies' => ['title' => ['required', 'string', 'max:200'], 'synopsis' => ['nullable', 'string'], 'durationminutes' => ['required', 'integer', 'min:1'], 'releasedate' => ['required', 'date'], 'language' => ['required', 'string', 'max:50'], 'director' => ['nullable', 'string', 'max:150'], 'castcrew' => ['nullable', 'string'], 'posterurl' => ['nullable', 'url'], 'trailerurl' => ['nullable', 'url'], 'genreids' => ['array'], 'genreids.*' => ['integer', Rule::exists('genres', 'genreid')], 'status' => ['required', 'integer', Rule::enum(MovieStatus::class)]],
            default => [],
        };
    }
}
