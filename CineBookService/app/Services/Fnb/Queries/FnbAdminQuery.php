<?php

namespace App\Services\Fnb\Queries;

use Illuminate\Support\Facades\DB;

class FnbAdminQuery
{
    public function get(): array
    {
        $items = DB::table('fooditems')->orderBy('foodid')->get();
        $combos = DB::table('combos')->orderBy('comboid')->get();
        $parts = DB::table('comboitems')->join('fooditems', 'fooditems.foodid', '=', 'comboitems.foodid')
            ->select('comboitems.comboid', 'comboitems.foodid', 'comboitems.quantity', 'fooditems.itemname')->orderBy('comboitems.foodid')->get()->groupBy('comboid');
        foreach ($combos as $combo) {
            $combo->items = $parts->get($combo->comboid, collect())->values();
        }

        return ['items' => $items, 'combos' => $combos];
    }
}
