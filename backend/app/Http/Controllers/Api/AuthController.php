<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use App\Models\User;
class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required','email'], 'password' => ['required','string']]);
        $user = User::where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Email atau kata sandi salah.'], 401);
        }
        $token = $user->createToken('admin')->plainTextToken;
        return response()->json(['token' => $token, 'user' => ['id'=>$user->id,'name'=>$user->name,'email'=>$user->email]]);
    }
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['message' => 'Berhasil keluar.']);
    }
    public function me(Request $request): JsonResponse
    {
        $u = $request->user();
        return response()->json(['user' => ['id'=>$u->id,'name'=>$u->name,'email'=>$u->email]]);
    }
}
