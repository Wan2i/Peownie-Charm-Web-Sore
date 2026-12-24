<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiSession;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8',
        ]);

        $user = User::create([
            'name'          => $data['name'],
            'email'         => $data['email'],
            'password_hash' => Hash::make($data['password']),
            'role_id'       => 1,          // always customer; never take this from the request
        ]);

        return $this->issueToken($user, 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password_hash)) {
            return response()->json(['message' => 'Invalid email or password'], 401);
        }

        return $this->issueToken($user);
    }

    public function logout(Request $request)
    {
        ApiSession::where('token', hash('sha256', $request->bearerToken()))->delete();
        return response()->json(['message' => 'Logged out']);
    }

    public function me(Request $request)
    {
        return response()->json(['data' => $this->userData($request->user())]);
    }

    private function issueToken(User $user, int $status = 200)
    {
        $plain = Str::random(64);

        ApiSession::create([
            'user_id'    => $user->user_id,
            'token'      => hash('sha256', $plain),   // DB never holds the usable token
            'expires_at' => now()->addDays(7),
        ]);

        return response()->json(['data' => [
            'token' => $plain,
            'user'  => $this->userData($user),
        ]], $status);
    }

    private function userData(User $user): array
    {
        $user->loadMissing('role');
        return [
            'id'    => $user->user_id,
            'name'  => $user->name,
            'email' => $user->email,
            'role'  => $user->role?->description,   // 'user' or 'admin'
        ];
    }
}