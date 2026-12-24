<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if($user != null){

            //get user's role
            $role = $user->role;

            if($role != null){
                $role = $role->description;
            } else{
                $role = null;
            }
        } else{
            $role = null;
        }

        if(! in_array($role, $roles, true)){
            return response()->json(['message'=>'Forbidden'], 403);
        }

        return $next($request);
    }
}
