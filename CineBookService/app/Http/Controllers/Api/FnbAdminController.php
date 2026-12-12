<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Fnb\Commands\FnbCommand;
use App\Services\Fnb\Queries\FnbAdminQuery;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FnbAdminController extends Controller
{
    public function index(FnbAdminQuery $query)
    {
        return response()->json(['data' => $query->get()]);
    }

    public function store(Request $request, string $type, FnbCommand $command, FnbAdminQuery $query)
    {
        $command->save($type, $this->validated($request, $type));

        return $this->index($query);
    }

    public function update(Request $request, string $type, int $id, FnbCommand $command, FnbAdminQuery $query)
    {
        $command->save($type, $this->validated($request, $type), $id);

        return $this->index($query);
    }

    public function destroy(string $type, int $id, FnbCommand $command, FnbAdminQuery $query)
    {
        $command->delete($type, $id);

        return $this->index($query);
    }

    private function validated(Request $request, string $type): array
    {
        $rules = [
            'price' => ['required', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'],
            'imageurl' => ['nullable', 'url', 'max:2048'],
            'isactive' => ['required', 'boolean'],
        ];
        if ($type === 'items') {
            $rules += ['itemname' => ['required', 'string', 'max:150'], 'category' => ['required', Rule::in(['Food', 'Drink'])]];
        } else {
            $rules += ['comboname' => ['required', 'string', 'max:150'], 'items' => ['required', 'array', 'min:1'], 'items.*.foodid' => ['required', 'integer', 'distinct'], 'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100']];
        }

        return $request->validate($rules);
    }
}
