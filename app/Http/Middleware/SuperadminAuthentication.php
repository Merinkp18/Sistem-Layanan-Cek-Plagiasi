<?php

namespace App\Http\Middleware;

use App\Support\RememberedActorSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SuperadminAuthentication
{
    public function __construct(private RememberedActorSession $rememberedActorSession)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $this->rememberedActorSession->restore($request);

        if (! $this->rememberedActorSession->isAuthenticated($request)) {
            return redirect()->route('login');
        }

        abort_unless($request->session()->get('actor_role') === 'superadmin', 403);

        return $next($request);
    }
}
