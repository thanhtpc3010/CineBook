<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Users\UserCommand;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index()
    {
        return response()->json(['data' => [
            'users' => DB::table('users')->leftJoin('roles', 'users.roleid', '=', 'roles.roleid')->leftJoin('membership_tiers', 'users.membership_tier_id', '=', 'membership_tiers.id')->select('users.userid', 'users.fullname', 'users.email', 'users.phonenumber', 'users.roleid', 'users.isactive', 'users.createdat', 'users.membership_tier_id', 'membership_tiers.name as membership_name', 'roles.rolename')->orderBy('users.userid')->get(),
            'roles' => DB::table('roles')->whereIn('rolename', ['admin', 'customer'])->select('roleid', 'rolename', 'description')->orderBy('roleid')->get(),
            'membership_tiers' => DB::table('membership_tiers')->select('id', 'name')->orderBy('sort_order')->get(),
        ]]);
    }

    public function store(Request $request, UserCommand $command)
    {
        $command->save($this->validated($request), null, (int) $request->user()->userid);
        return $this->index();
    }

    public function update(Request $request, int $id, UserCommand $command)
    {
        $command->save($this->validated($request, $id), $id, (int) $request->user()->userid);
        return $this->index();
    }

    public function destroy(Request $request, int $id, UserCommand $command)
    {
        $command->delete($id, (int) $request->user()->userid);
        return $this->index();
    }

    private function validated(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'fullname' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($id, 'userid')],
            'phonenumber' => ['nullable', 'regex:/^\+?[0-9]{9,15}$/'],
            'roleid' => ['required', 'integer', Rule::exists('roles', 'roleid')],
            'membership_tier_id' => ['nullable', 'integer', Rule::exists('membership_tiers', 'id')],
            'isactive' => ['required', 'boolean'],
            'password' => [$id ? 'nullable' : 'required', 'string', 'min:8', 'max:72'],
        ]);
    }
}
