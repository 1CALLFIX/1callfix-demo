<?php

namespace App\Console\Commands;

use App\Services\Homes\HouseListingService;
use Illuminate\Console\Command;

/** Property for rent — daily: visit requests the owner did not answer by the visit day close as "No reply in time". */
class HomesTidy extends Command
{
    protected $signature = 'homes:tidy';

    protected $description = 'Closes home visit requests not answered by the visit day';

    public function handle(HouseListingService $homes): int
    {
        $this->info('Closed '.$homes->tidy()['expired_requests'].' unanswered visit request(s).');
        $this->info('Ended '.\App\Services\Homes\ListingFeeService::endLapsedFeatures().' paid feature(s) that ran out.');

        $this->info('Took down '.app(\App\Services\PropertySales\PropertySaleService::class)->tidy().' property post(s) whose papers check is over a year old.');

        return self::SUCCESS;
    }
}
