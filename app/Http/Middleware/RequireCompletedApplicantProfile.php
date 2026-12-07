<?php

namespace App\Http\Middleware;

use App\Services\ApplicantProfileService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireCompletedApplicantProfile
{
    public function __construct(private ApplicantProfileService $applicantProfiles)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->session()->get('actor_role'), ['admin', 'superadmin'], true)) {
            return $next($request);
        }

        if (! $this->applicantProfiles->isComplete($request)) {
            return redirect()->route('applicant-profile.complete');
        }

        return $next($request);
    }
}
