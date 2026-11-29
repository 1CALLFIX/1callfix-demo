<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Front door to the /admin panel. Replaces the old EnsureSuperAdmin gate
 * (which is now obsolete now that role_assignments exist — kept as a file
 * only for its history, no longer referenced by any route) now that
 * non-super_admin actors (Country/City/Zone Admin, Franchise Owner,
 * Operator, Support) are real, RBAC-driven roles: anyone holding at least
 * one role_assignment gets into the panel shell. WHICH screens they can
 * see and WHICH actions they can actually perform inside it are the
 * fine-grained AuthorizationService::can() checks already wired into
 * individual Livewire actions (Bookings\Show::cancel(), Franchises\Manage::
 * save(), etc.) — this middleware only answers "are they an admin-type
 * actor at all", not "can they do X".
 */
class EnsureHasAdminAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Enable/Disable Audit, defense in depth — Auth\Login::submit()
        // already refuses a suspended account AT login, but that check
        // only runs once, at the moment of signing in. This middleware
        // re-runs on every /admin request for the lifetime of the session,
        // so an account suspended WHILE its holder is still logged in gets
        // caught on their very next request too, not just their next login.
        // Checked before the admin-actor check below, same ordering
        // reasoning as Login::submit() — "suspended" is a more accurate
        // reason than "no admin access".
        abort_if($user && $user->status === 'suspended', 403, 'This account has been suspended.');

        $isAdminActor = $user && ($user->role === 'super_admin' || $user->roleAssignments()->exists());

        abort_unless($isAdminActor, 403, 'You do not have access to the admin panel.');

        // Two-step sign-in (owner 2026-11-29): signed in but no code entered in this session (e.g. signed in through
        // the customer pages, which share accounts) -> the admin sign-in page sends the code first.
        if (\App\Services\Security\AdminTwoStep::enabled() && ! \App\Services\Security\AdminTwoStep::passed($user)) {
            if ($request->expectsJson()) {
                abort(403, 'Enter the sign-in code first.');
            }
            session()->put('url.intended', $request->fullUrl());

            return redirect()->route('admin.login');
        }

        return $next($request);
    }
}
