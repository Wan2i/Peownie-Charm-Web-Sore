<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Models\User;
use App\Models\ApiSession;
use Illuminate\Support\Facades\Auth;

class AuthToken
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, ?String $mode=null): Response
    {
        $plain = $request->bearerToken();

        if($plain){
            $session = ApiSession::where('token', hash('sha256', $plain))
            ->where('expires_at', '>', now())
            ->first();
        } else{
            $session = null;
        }

        if($session){
            $user = User::with('role')->find($session->user_id);
        } else{
            $user = null;
        }

        if(! $user){
            if($mode === 'optional'){
                return $next($request);
            } else{
                return response()->json(['message'=>'Unauthenticated'], 401);
            }
        //return response()->json(['message'=>'Unauthorized'], 401);
        }

        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}
