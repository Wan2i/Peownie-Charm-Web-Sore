<?php
namespace App\Http\Controllers\Api\Concerns;

use App\Models\Cart;
use Illuminate\Http\Request;

trait ResolvesCart
{
    private function cart(Request $request): Cart
    {
        if ($user = $request->user()) {
            return Cart::firstOrCreate(['user_id' => $user->user_id, 'status' => 0]);
        }

        $token = $request->header('X-Cart-Token');
        abort_unless($token && strlen($token) >= 16, 422, 'Missing cart token');

        return Cart::firstOrCreate(['session_token' => $token, 'user_id' => null, 'status' => 0]);
    }
}