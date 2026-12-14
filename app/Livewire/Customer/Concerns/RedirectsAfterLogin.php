<?php

namespace App\Livewire\Customer\Concerns;

/**
 * Send a customer back to where they were when they were asked to sign in
 * (e.g. "Add to cart" on a service page), instead of always the homepage.
 * A private page opened while signed out counts too (Laravel keeps it in `url.intended`; owner walk-through 2026-12-14:
 * a property owner tapped the agent's link, signed in, and landed on the homepage).
 * Only same-site relative paths are honoured — never an open redirect, never a staff or partner page.
 */
trait RedirectsAfterLogin
{
    protected function rememberIntended(?string $target): void
    {
        $path = $this->safeInternalPath($target);

        if ($path !== null) {
            session()->put('customer.intended', $path);
        }
    }

    protected function redirectAfterLogin(): void
    {
        $path = $this->intendedPath();
        session()->forget(['customer.intended', 'url.intended']);

        $path !== null
            ? $this->redirect($path, navigate: true)
            : $this->redirectRoute('customer.home', navigate: true);
    }

    /** The page they were asked to sign in for, or null. */
    protected function intendedPath(): ?string
    {
        $asked = $this->safeInternalPath(session('customer.intended'));
        $opened = $this->safeInternalPath(session('url.intended'));

        return $asked ?? ($opened !== null && ! preg_match('#^/(admin|provider|seller|rider)(/|\?|$)#', $opened) ? $opened : null);
    }

    private function safeInternalPath(?string $target): ?string
    {
        if (! is_string($target) || $target === '') {
            return null;
        }

        // Accept an absolute URL only when it is this app's own host.
        $parts = parse_url($target);
        if ($parts === false) {
            return null;
        }
        if (isset($parts['host']) && strcasecmp($parts['host'], request()->getHost()) !== 0) {
            return null;
        }

        $path = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');

        return str_starts_with($path, '/') && ! str_starts_with($path, '//') ? $path : null;
    }
}
