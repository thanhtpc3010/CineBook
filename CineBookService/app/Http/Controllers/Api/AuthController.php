<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function csrf(Request $request)
    {
        return response()->json(['csrfToken' => $request->session()->token()]);
    }

    public function register(Request $request)
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'fullName' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')],
            'phoneNumber' => ['required', 'regex:/^\+?[0-9]{9,15}$/', Rule::unique('users', 'phonenumber')],
            'password' => ['required', 'string', 'min:8', 'max:128', 'same:passwordConfirmation'],
        ], [
            'email.unique' => 'Email này đã được đăng ký. Vui lòng dùng email khác hoặc đăng nhập.',
            'phoneNumber.unique' => 'Số điện thoại này đã được đăng ký. Vui lòng dùng số khác hoặc đăng nhập.',
        ]);
        $roleId = DB::table('roles')->where('rolename', 'customer')->value('roleid');
        abort_if(! $roleId, 503, 'Tài khoản khách hàng chưa được cấu hình.');
        $tierId = DB::table('membership_tiers')->where('code', 'STANDARD')->value('id');
        abort_if(! $tierId, 503, 'Hạng hội viên chưa được cấu hình.');
        DB::table('users')->insert(['roleid' => $roleId, 'membership_tier_id' => $tierId, 'fullname' => trim($data['fullName']), 'email' => strtolower(trim($data['email'])), 'phonenumber' => $data['phoneNumber'], 'passwordhash' => Hash::make($data['password']), 'isactive' => true]);

        return response()->json(['message' => 'Đăng ký thành công.'], 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $user = User::where('email', strtolower(trim($data['email'])))->first();
        if (! $user || ! $user->isactive || ! Hash::check($data['password'], $user->passwordhash)) {
            throw ValidationException::withMessages(['email' => ['Email hoặc mật khẩu không đúng.']]);
        }
        auth()->login($user);
        $request->session()->regenerate();

        return response()->json(['message' => 'Đăng nhập thành công.']);
    }

    public function me(Request $request)
    {
        $user = $request->user();
        if (! $user || ! $user->isactive) {
            return response()->json(['message' => 'Chưa đăng nhập.'], 401);
        }
        $tier = $user->membership_tier_id ? DB::table('membership_tiers')->where('id', $user->membership_tier_id)->select('id', 'code', 'name', 'benefits')->first() : null;

        return response()->json(['data' => ['id' => $user->userid, 'fullName' => $user->fullname, 'email' => $user->email, 'isAdmin' => $user->isAdmin(), 'membership' => $tier]]);
    }

    public function logout(Request $request)
    {
        auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Đã đăng xuất.']);
    }
}
