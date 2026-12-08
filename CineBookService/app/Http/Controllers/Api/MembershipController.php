<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class MembershipController extends Controller
{
    public function index() { return response()->json(['data'=>DB::table('membership_tiers')->select('id','code','name','benefits')->orderBy('sort_order')->get()]); }
    public function update(Request $request, int $id) { $data=$request->validate(['benefits'=>['nullable','string','max:3000']]); abort_unless(DB::table('membership_tiers')->where('id',$id)->exists(),404); DB::table('membership_tiers')->where('id',$id)->update(['benefits'=>$data['benefits'] ?? null]); return $this->index(); }
}
