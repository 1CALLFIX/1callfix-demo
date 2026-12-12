<?php

namespace App\Livewire\Customer\PropertySales\Concerns;

use App\Models\City;
use App\Services\Seo\CityContext;
use App\Services\Slug\SlugManager;
use App\Support\Seo\CityModules;

/**
 * Property for sale (owner 2026-12-12): public pages live under the city. The city must be live and Property for sale
 * on in at least one of its zones; an old city slug redirects with the query string kept.
 */
trait InteractsWithPropertyCity
{
    public City $propertyCity;

    protected function enterPropertyCity(string $citySlug): bool
    {
        $found = SlugManager::resolveCity($citySlug);
        abort_if($found === null, 404);
        $this->propertyCity = $found['model'];

        if ($found['via'] === 'redirect') {
            $path = preg_replace('#^/'.preg_quote($citySlug, '#').'(?=/|$)#', '/'.$this->propertyCity->slug, '/'.ltrim(request()->path(), '/'));
            $query = request()->getQueryString();
            $this->redirect(url($path).($query ? '?'.$query : ''));

            return false;
        }

        abort_unless(app(CityContext::class)->isLive($this->propertyCity), 404);
        abort_unless(CityModules::propertySaleLiveIn($this->propertyCity), 404);
        app(CityContext::class)->enter($this->propertyCity);

        return true;
    }
}
