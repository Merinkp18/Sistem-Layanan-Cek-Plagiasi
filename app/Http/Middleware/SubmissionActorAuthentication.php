<?php

namespace App\Http\Middleware;

use App\Support\RememberedActorSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SubmissionActorAuthentication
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

        if ($request->session()->get('actor_role') === 'admin') {
            return redirect()->route('dashboard');
        }

        abort_unless(
            in_array($request->session()->get('actor_role'), ['staff', 'mahasiswa', 'dosen'], true),
            403
        );

        return $next($request);
    }
}
