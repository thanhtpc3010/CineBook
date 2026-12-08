<?php

namespace App\Services\Users;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UserCommand
{
    public function save(array $data, ?int $id, int $actorId): void
    {
        DB::transaction(function () use ($data, $id, $actorId): void {
            $admins = DB::table('users')->join('roles', 'users.roleid', '=', 'roles.roleid')->where('roles.rolename', 'admin')->where('users.isactive', true)->lockForUpdate()->pluck('users.userid')->all();
            $role = DB::table('roles')->where('roleid', $data['roleid'])->value('rolename');
            if (! in_array($role, ['admin', 'customer'], true)) throw ValidationException::withMessages(['roleid' => ['Vai trò không hợp lệ.']]);
            $current = $id ? DB::table('users')->where('userid', $id)->lockForUpdate()->first() : null;
            if ($id && ! $current) abort(404);
            if ($id === $actorId && ($role !== 'admin' || ! $data['isactive'])) throw ValidationException::withMessages(['roleid' => ['Không thể tự khóa hoặc tự bỏ quyền quản trị.']]);
            if ($id && in_array($id, array_map('intval', $admins), true) && count($admins) <= 1 && ($role !== 'admin' || ! $data['isactive'])) throw ValidationException::withMessages(['roleid' => ['Phải giữ ít nhất một quản trị viên đang hoạt động.']]);
            $values = ['fullname' => trim($data['fullname']), 'email' => strtolower(trim($data['email'])), 'phonenumber' => $data['phonenumber'] ?? null, 'roleid' => $data['roleid'], 'isactive' => $data['isactive']];
            if ($role === 'customer') $values['membership_tier_id'] = $data['membership_tier_id'] ?? $current?->membership_tier_id ?? DB::table('membership_tiers')->where('code', 'STANDARD')->value('id');
            else $values['membership_tier_id'] = null;
            if (! empty($data['password'])) $values['passwordhash'] = Hash::make($data['password']);
            if ($id) DB::table('users')->where('userid', $id)->update($values);
            else DB::table('users')->insert($values);
        });
    }

    public function delete(int $id, int $actorId): void
    {
        if ($id === $actorId) throw ValidationException::withMessages(['user' => ['Không thể xóa tài khoản đang đăng nhập.']]);
        try {
            DB::transaction(function () use ($id): void {
                $admins = DB::table('users')->join('roles', 'users.roleid', '=', 'roles.roleid')->where('roles.rolename', 'admin')->where('users.isactive', true)->lockForUpdate()->pluck('users.userid')->all();
                if (in_array($id, array_map('intval', $admins), true) && count($admins) <= 1) throw ValidationException::withMessages(['user' => ['Phải giữ ít nhất một quản trị viên đang hoạt động.']]);
                abort_unless(DB::table('users')->where('userid', $id)->delete(), 404);
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23503') throw ValidationException::withMessages(['user' => ['Không thể xóa người dùng đã có dữ liệu liên quan; hãy khóa tài khoản.']]);
            throw $exception;
        }
    }
}
