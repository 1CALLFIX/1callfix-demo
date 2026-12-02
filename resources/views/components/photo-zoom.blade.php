{{-- Photo zoom, one way in every module, but only on photos where a closer look helps (owner 2026-12-01: "only implement
     image zooming wherever and whenever needed but not for every image"): the photos of the item being viewed, and
     photos somebody must check (returns, parcel safety, KYC, listing approvals). Never logos, icons, banners, cards.
     In the <head> of the layouts that have such photos. public/js/photo-zoom.js is a plain file (no build) and fetches the viewer only when
     somebody points at or taps a photo. Which photo gets what: tests/Feature/CustomerWeb/PhotoZoomTest.php. --}}
@php
    $zoomWords = [];
    foreach (['close', 'hint', 'hint_mouse', 'previous', 'next'] as $k) {
        $zoomWords[$k] = \App\Support\SiteText::get('zoom.'.$k);
    }
@endphp
<meta name="cf-zoom" content="{{ json_encode($zoomWords, JSON_UNESCAPED_UNICODE) }}">
<style>
    [data-zoom] { cursor: zoom-in; }
    img[data-zoom]:focus-visible { outline: 3px solid #2563eb; outline-offset: -3px; }
    .cf-zoom-chip { position: absolute; left: .75rem; bottom: .75rem; pointer-events: none; display: inline-flex; align-items: center; gap: .375rem; border-radius: 99px; background: rgba(255,255,255,.92); padding: .375rem .75rem; font-size: .75rem; font-weight: 600; color: #334155; box-shadow: 0 1px 4px rgba(15,23,42,.2); }
    .cf-zoom-chip [data-mouse] { display: none; }
    @media (hover: hover) and (pointer: fine) {
        .cf-zoom-chip [data-touch] { display: none; }
        .cf-zoom-chip [data-mouse] { display: inline; }
    }
</style>
{{-- Back closes an open photo. Inline and first on purpose: listeners run in the order they were added, and Livewire's
     must not see this step (it would reload lists whose search or page is kept in the address). --}}
<script data-navigate-once>
    window.cfZoomBack || (window.cfZoomBack = 1, window.addEventListener('popstate', function (e) {
        if (window.cfZoomClose) { e.stopImmediatePropagation(); window.cfZoomClose(); }
        else if (e.state && e.state.cfZoom) { e.stopImmediatePropagation(); }
    }));
</script>
<script type="module" src="{{ asset('js/photo-zoom.js') }}?v={{ config('app.version') }}" data-navigate-once></script>
