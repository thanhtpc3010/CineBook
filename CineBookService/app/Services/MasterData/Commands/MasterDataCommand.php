<?php

namespace App\Services\MasterData\Commands;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MasterDataCommand
{
    /** @var array<string, array{table: string, id: string, fields: array<int, string>}> */
    private const CATALOGS = [
        'cities' => ['table' => 'cities', 'id' => 'cityid', 'fields' => ['cityname', 'isactive']],
        'theaters' => ['table' => 'theaters', 'id' => 'theaterid', 'fields' => ['theatername', 'cityid', 'address', 'isactive']],
        'screens' => ['table' => 'screens', 'id' => 'screenid', 'fields' => ['screenname', 'theaterid', 'totalseats', 'experience']],
        'seatcategories' => ['table' => 'seatcategories', 'id' => 'categoryid', 'fields' => ['categoryname', 'basepricemultiplier', 'fixedprice']],
        'seats' => ['table' => 'seats', 'id' => 'seatid', 'fields' => ['screenid', 'categoryid', 'rowname', 'seatnumber']],
        'genres' => ['table' => 'genres', 'id' => 'genreid', 'fields' => ['genrename', 'description']],
        'movies' => ['table' => 'movies', 'id' => 'movieid', 'fields' => ['title', 'synopsis', 'durationminutes', 'releasedate', 'language', 'director', 'castcrew', 'posterurl', 'trailerurl', 'status']],
    ];

    public function create(string $catalog, array $attributes): void
    {
        DB::transaction(function () use ($catalog, $attributes): void {
            $definition = $this->definition($catalog);
            $this->guardScheduledScreen($catalog, null, $attributes);
            $values = $this->attributes($catalog, $attributes);
            if ($catalog === 'screens' && ! array_key_exists('totalseats', $values)) {
                $values['totalseats'] = 0;
            }
            $id = DB::table($definition['table'])->insertGetId($values, $definition['id']);
            if ($catalog === 'movies') {
                $this->syncMovieGenres($id, $attributes['genreids'] ?? []);
            }
            $this->refreshCounts($catalog, $attributes);
        });
    }

    public function update(string $catalog, int $id, array $attributes): void
    {
        DB::transaction(function () use ($catalog, $id, $attributes): void {
            $definition = $this->definition($catalog);
            $this->guardScheduledScreen($catalog, $id, $attributes);
            $current = DB::table($definition['table'])->where($definition['id'], $id)->first();
            abort_unless($current, 404);
            DB::table($definition['table'])->where($definition['id'], $id)->update($this->attributes($catalog, $attributes));
            if ($catalog === 'movies') {
                $this->syncMovieGenres($id, $attributes['genreids'] ?? []);
            }
            $this->refreshCounts($catalog, $attributes, (array) $current);
        });
    }

    public function delete(string $catalog, int $id): void
    {
        DB::transaction(function () use ($catalog, $id): void {
            $definition = $this->definition($catalog);
            $this->guardScheduledScreen($catalog, $id, []);
            $current = DB::table($definition['table'])->where($definition['id'], $id)->first();
            abort_unless($current, 404);
            $this->ensureNotReferenced($catalog, $id);
            if ($catalog === 'movies') {
                DB::table('moviegenres')->where('movieid', $id)->delete();
            }
            DB::table($definition['table'])->where($definition['id'], $id)->delete();
            $this->refreshCounts($catalog, [], (array) $current);
        });
    }

    /** @return array{table: string, id: string, fields: array<int, string>} */
    private function definition(string $catalog): array
    {
        abort_unless(array_key_exists($catalog, self::CATALOGS), 404);

        return self::CATALOGS[$catalog];
    }

    /** @return array<string, mixed> */
    private function attributes(string $catalog, array $attributes): array
    {
        $values = collect($this->definition($catalog)['fields'])
            ->filter(fn (string $field): bool => array_key_exists($field, $attributes))
            ->mapWithKeys(fn (string $field): array => [$field => $attributes[$field]])
            ->all();

        return $values;
    }

    /** @param array<int, int> $genreIds */
    private function syncMovieGenres(int $movieId, array $genreIds): void
    {
        DB::table('moviegenres')->where('movieid', $movieId)->delete();
        foreach (array_unique($genreIds) as $genreId) {
            DB::table('moviegenres')->insert(['movieid' => $movieId, 'genreid' => $genreId]);
        }
    }

    /** @param array<string, mixed> $attributes @param array<string, mixed> $previous */
    private function refreshCounts(string $catalog, array $attributes, array $previous = []): void
    {
        if ($catalog === 'screens') {
            foreach (array_unique(array_filter([$previous['theaterid'] ?? null, $attributes['theaterid'] ?? null])) as $theaterId) {
                DB::table('theaters')->where('theaterid', $theaterId)->update(['totalscreens' => DB::table('screens')->where('theaterid', $theaterId)->count()]);
            }
        }
        if ($catalog === 'seats') {
            foreach (array_unique(array_filter([$previous['screenid'] ?? null, $attributes['screenid'] ?? null])) as $screenId) {
                DB::table('screens')->where('screenid', $screenId)->update(['totalseats' => DB::table('seats')->where('screenid', $screenId)->count()]);
            }
        }
    }

    private function guardScheduledScreen(string $catalog, ?int $id, array $attributes): void
    {
        if (! in_array($catalog, ['screens', 'seats'], true)) {
            return;
        }
        $currentScreen = $catalog === 'screens' ? $id
            : ($id ? DB::table('seats')->where('seatid', $id)->value('screenid') : null);
        $screenIds = array_values(array_unique(array_filter([$currentScreen, $attributes['screenid'] ?? null])));
        sort($screenIds);
        foreach ($screenIds as $screenId) {
            DB::table('screens')->where('screenid', $screenId)->lockForUpdate()->first();
            if (DB::table('showtimes')->where('screenid', $screenId)->exists()) {
                throw ValidationException::withMessages(['record' => 'Không thể thay đổi phòng hoặc sơ đồ ghế đã có lịch chiếu.']);
            }
        }
    }

    private function ensureNotReferenced(string $catalog, int $id): void
    {
        $references = match ($catalog) {
            'cities' => [['theaters', 'cityid']],
            'theaters' => [['screens', 'theaterid']],
            'screens' => [['seats', 'screenid'], ['showtimes', 'screenid']],
            'seatcategories' => [['seats', 'categoryid']],
            'seats' => [['showtimeseats', 'seatid'], ['bookingdetails', 'seatid']],
            'genres' => [['moviegenres', 'genreid']],
            'movies' => [['showtimes', 'movieid']],
            default => [],
        };
        foreach ($references as [$table, $column]) {
            if (DB::getSchemaBuilder()->hasTable($table) && DB::table($table)->where($column, $id)->exists()) {
                throw ValidationException::withMessages(['record' => ['Không thể xóa vì bản ghi đang được dữ liệu khác sử dụng.']]);
            }
        }
    }
}
