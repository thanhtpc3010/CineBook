<?php

namespace App\Services\Fnb\Commands;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FnbCommand
{
    public function save(string $type, array $values, ?int $id = null): void
    {
        DB::transaction(function () use ($type, $values, $id): void {
            $table = $type === 'items' ? 'fooditems' : 'combos';
            $key = $type === 'items' ? 'foodid' : 'comboid';
            $name = $type === 'items' ? 'itemname' : 'comboname';
            $current = $id === null ? null : DB::table($table)->where($key, $id)->lockForUpdate()->first();
            if ($id !== null && ! $current) {
                abort(404);
            }
            if ($current && $values[$name] !== $current->$name && $this->used($type, $id)) {
                throw ValidationException::withMessages([$name => 'Kh?ng th? ??i t?n s?n ph?m ?? c? trong ??n ??t v?.']);
            }
            $parts = $values['items'] ?? [];
            unset($values['items']);
            if ($type === 'combos') {
                $ids = collect($parts)->pluck('foodid')->map(fn ($v) => (int) $v)->sort()->values();
                $foods = DB::table('fooditems')->whereIn('foodid', $ids)->orderBy('foodid')->lockForUpdate()->get();
                if ($foods->count() !== $ids->count()) {
                    throw ValidationException::withMessages(['items' => 'C? m?n kh?ng c?n t?n t?i.']);
                }
                if ($values['isactive'] && $foods->contains(fn ($food) => ! $food->isactive)) {
                    throw ValidationException::withMessages(['items' => 'Combo ho?t ??ng ch? ???c ch?a m?n ?ang ho?t ??ng.']);
                }
                if ($current && $this->used('combos', $id)) {
                    $old = DB::table('comboitems')->where('comboid', $id)->orderBy('foodid')->get(['foodid', 'quantity'])->map(fn ($p) => [(int) $p->foodid, (int) $p->quantity])->all();
                    $new = collect($parts)->sortBy('foodid')->values()->map(fn ($p) => [(int) $p['foodid'], (int) $p['quantity']])->all();
                    if ($old !== $new) {
                        throw ValidationException::withMessages(['items' => 'Kh?ng th? thay ??i th?nh ph?n combo ?? c? trong ??n ??t v?.']);
                    }
                }
            }
            if ($current) {
                DB::table($table)->where($key, $id)->update($values);
            } else {
                $id = DB::table($table)->insertGetId($values, $key);
            }
            if ($type === 'combos') {
                DB::table('comboitems')->where('comboid', $id)->delete();
                foreach ($parts as $part) {
                    DB::table('comboitems')->insert(['comboid' => $id, 'foodid' => $part['foodid'], 'quantity' => $part['quantity']]);
                }
            }
        });
    }

    public function delete(string $type, int $id): void
    {
        DB::transaction(function () use ($type, $id): void {
            $table = $type === 'items' ? 'fooditems' : 'combos';
            $key = $type === 'items' ? 'foodid' : 'comboid';
            if (! DB::table($table)->where($key, $id)->lockForUpdate()->first()) {
                abort(404);
            }
            if ($this->used($type, $id) || ($type === 'items' && DB::table('comboitems')->where('foodid', $id)->exists())) {
                throw ValidationException::withMessages(['item' => 'Kh?ng th? x?a v? ?? ???c s? d?ng trong combo ho?c ??n ??t v?. H?y ng?ng ho?t ??ng s?n ph?m.']);
            }
            DB::table($table)->where($key, $id)->delete();
        });
    }

    private function used(string $type, int $id): bool
    {
        if ($type === 'combos') {
            return DB::table('bookingfnb')->where('comboid', $id)->exists();
        }

        return DB::table('bookingfnb')->where('foodid', $id)->exists()
            || DB::table('bookingfnb')->join('comboitems', 'comboitems.comboid', '=', 'bookingfnb.comboid')->where('comboitems.foodid', $id)->exists();
    }
}
