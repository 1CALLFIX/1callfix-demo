<?php

namespace App\Http\Controllers;

use App\Support\HelpVideos;
use App\Support\Partners\MyDocuments;
use App\Support\Partners\PortalLayout;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** How-to videos (owner 2026-12-02): the public page and the same list inside the partner and rider apps. */
class HelpVideoController extends Controller
{
    public function index(Request $request): View
    {
        $audience = in_array($request->query('for'), HelpVideos::AUDIENCES, true) ? $request->query('for') : 'customer';

        return view('customer.videos', ['audience' => $audience]);
    }

    /** Partner apps: their own tab first (rider app → rider), the other one too when they are both. */
    public function partner(Request $request): View|\Illuminate\Http\RedirectResponse
    {
        $user = $request->user();
        if (! $user->providerProfile()->exists() && ! MyDocuments::rider($user)) {
            return redirect()->route('customer.videos');
        }
        $layout = PortalLayout::for($user);
        $mine = array_values(array_filter([
            $user->providerProfile()->exists() ? 'partner' : null,
            MyDocuments::rider($user) ? 'rider' : null,
        ]));
        if ($layout === 'components.layouts.rider') {
            $mine = array_values(array_unique(array_merge(['rider'], $mine)));
        }
        $audience = in_array($request->query('for'), $mine, true) ? $request->query('for') : $mine[0];

        return view('partner.videos', [
            'layout' => str_replace('components.', '', $layout),
            'audience' => $audience,
            'tabs' => collect($mine)->mapWithKeys(fn ($a) => [$a => route('partner.videos', ['for' => $a])])->all(),
        ]);
    }
}
