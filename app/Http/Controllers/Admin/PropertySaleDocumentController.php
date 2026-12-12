<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PropertySaleDocument;
use App\Services\AuthorizationService;
use Illuminate\Support\Facades\Storage;

/**
 * Property for sale (owner 2026-12-12): the only way an ownership paper is ever opened, streamed from the private disk
 * to a holder of `property_sales.check` in the post's own area. 404 (never 403) when it is not theirs, so an id that
 * exists tells nothing. The browser keeps no copy.
 */
class PropertySaleDocumentController extends Controller
{
    public function __invoke(int $document)
    {
        $document = PropertySaleDocument::whereHas('sale', fn ($q) => app(AuthorizationService::class)->scopeQuery($q, auth()->user(), 'property_sales.check', [
            'zone_id' => 'zone_id', 'franchise_id' => 'franchise_id', 'city_id' => 'franchise.city_id', 'country_id' => 'franchise.country_id',
        ]))->find($document);
        abort_if(! $document || ! Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->response($document->path, 'paper-'.$document->id.'.'.pathinfo($document->path, PATHINFO_EXTENSION), [
            'Content-Disposition' => 'inline', 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
