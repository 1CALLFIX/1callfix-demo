<?php

namespace App\Http\Middleware;

use App\Support\FillIn;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * On the partner portals, before their own "is this a seller / hotel ..." check: while staff fill in for a partner
 * (App\Support\FillIn), the allowed pages act for that partner. Persistent, so every tap (Livewire update) is checked
 * again. Undone in TouchLastSeen::handle, before the session is saved.
 */
class FillInForPartner
{
    public function handle(Request $request, Closure $next): Response
    {
        $staff = $request->user();
        if (! $staff || FillIn::staff() !== null || ! FillIn::active()) {
            return $next($request);
        }
        $update = request()->hasHeader('X-Livewire');
        $provider = FillIn::partner($staff);
        if ($provider === null) {
            FillIn::stop();
            abort_if($update, 403, 'This has ended. Choose the partner again.');

            return redirect()->route('admin.partner-setup')->with('setup-error', 'That has ended. Choose the partner again.');
        }
        $route = $request->route()?->getName();
        if (! FillIn::opens($route)) {
            abort_if($update, 403, 'Only the owner can open this page.');
            // A save can send people to the partner's home page: that is simply "done here".
            if (! in_array($route, ['seller.dashboard', 'hotel.dashboard', 'organiser.dashboard', 'venue.dashboard'], true)) {
                session()->flash('setup-error', 'Only the owner can open that page.');
            }

            return redirect()->route('admin.partner-setup');
        }
        FillIn::actAs($provider->user, $staff, $request);

        return $next($request);
    }
}
