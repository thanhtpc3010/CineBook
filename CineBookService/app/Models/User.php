<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable
{
    protected $table = 'users';
    protected $primaryKey = 'userid';
    public $timestamps = false;
    protected $hidden = ['passwordhash'];
    protected $guarded = ['userid', 'roleid'];

    public function getAuthPasswordName(): string { return 'passwordhash'; }
    public function isAdmin(): bool
    {
        return $this->isactive && DB::table('roles')->where('roleid', $this->roleid)->where('rolename', 'admin')->exists();
    }
}
