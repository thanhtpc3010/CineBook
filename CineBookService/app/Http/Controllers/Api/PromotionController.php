<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PromotionController extends Controller
{
    public function index() { return response()->json(['data' => DB::table('promotions')->orderByDesc('id')->get()]); }

    public function store(Request $request)
    {
        $values = $this->validatePromotion($request);
        DB::table('promotions')->insert($values + ['created_at' => now(), 'updated_at' => now()]);
        return $this->index();
    }

    public function update(Request $request, int $id)
    {
        abort_unless(DB::table('promotions')->where('id', $id)->exists(), 404);
        DB::table('promotions')->where('id', $id)->update($this->validatePromotion($request, $id) + ['updated_at' => now()]);
        return $this->index();
    }

    public function destroy(int $id)
    {
        abort_unless(DB::table('promotions')->where('id', $id)->delete(), 404);
        return $this->index();
    }

    private function validatePromotion(Request $request, ?int $id = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        return $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('promotions', 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'discount_type' => ['required', Rule::in(['percent', 'fixed'])],
            'discount_value' => ['required', 'numeric', 'gt:0', $request->input('discount_type') === 'percent' ? 'max:100' : 'max:9999999999.99'],
            'minimum_order' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'maximum_discount' => ['nullable', 'numeric', 'gt:0', 'max:9999999999.99'],
            'usage_limit' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'per_user_limit' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'is_active' => ['required', 'boolean'],
        ]);
    }
}
