<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\AdminAuthentication;
use App\Http\Middleware\ActorAuthentication;
use App\Http\Middleware\RedirectAuthenticatedActor;
use App\Http\Middleware\RequireCompletedApplicantProfile;
use App\Http\Middleware\SubmissionActorAuthentication;
use App\Http\Middleware\SuperadminAuthentication;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'auth.actor' => ActorAuthentication::class,
            'auth.admin' => AdminAuthentication::class,
            'auth.superadmin' => SuperadminAuthentication::class,
            'guest.actor' => RedirectAuthenticatedActor::class,
            'auth.submitter' => SubmissionActorAuthentication::class,
            'profile.completed' => RequireCompletedApplicantProfile::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
