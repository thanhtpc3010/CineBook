<?php

namespace App\Services\Fnb\Queries;

use Illuminate\Support\Facades\DB;

class FnbMenuQuery
{
    public function get(): array
    {
        $items = DB::table('fooditems')->where('isactive', true)->select('foodid', 'itemname', 'category', 'price', 'imageurl')->orderBy('foodid')->get();
        $combos = DB::table('combos')->where('isactive', true)->select('comboid', 'comboname', 'price', 'imageurl')->orderBy('comboid')->get();
        $ingredients = DB::table('comboitems')->join('fooditems', 'fooditems.foodid', '=', 'comboitems.foodid')->whereIn('comboitems.comboid', $combos->pluck('comboid'))->select('comboitems.comboid', 'fooditems.foodid', 'fooditems.itemname', 'fooditems.isactive', 'comboitems.quantity')->orderBy('comboitems.foodid')->get()->groupBy('comboid');

        return [
            'items' => $items,
            // Do not advertise a combo containing a disabled or missing ingredient.
            'combos' => $combos->filter(function ($combo) use ($ingredients): bool {
                $parts = $ingredients->get($combo->comboid, collect());
                return $parts->isNotEmpty() && $parts->every(fn ($part): bool => in_array($part->isactive, [true, 1, '1', 't', 'true'], true));
            })->map(function ($combo) use ($ingredients) {
                $combo->items = $ingredients->get($combo->comboid)->map(fn ($part): array => ['foodid' => $part->foodid, 'itemname' => $part->itemname, 'quantity' => (int) $part->quantity])->all();
                return $combo;
            })->values(),
        ];
    }
}
