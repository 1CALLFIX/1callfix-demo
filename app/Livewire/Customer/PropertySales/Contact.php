<?php

namespace App\Livewire\Customer\PropertySales;

use App\Models\PropertySale;
use App\Models\PropertySaleContactView;
use App\Models\PropertySaleReport;
use App\Services\PropertySales\PropertySaleService;
use App\Support\PhoneNumber;
use App\Support\SiteText;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Property for sale — the property page's contact panel, loaded on its own request (the page itself is cached): the
 * price, one big "Show number" button, then Call and WhatsApp to the person who posted (an agent's post never gives the
 * owner's number). Below it, "Report this property" with tap-to-pick reasons. No sale money runs here.
 */
#[Lazy]
class Contact extends Component
{
    #[Locked]
    public int $saleId = 0;

    public ?string $phone = null;

    public string $error = '';

    public bool $reporting = false;

    public string $reason = '';

    public string $note = '';

    public string $reported = '';

    public function mount(int $saleId): void
    {
        $this->saleId = $saleId;
        if (($user = auth()->user()) && PropertySaleContactView::where('customer_id', $user->id)->where('property_sale_id', $saleId)->exists()) {
            $sale = PropertySale::with(['user', 'franchise.city'])->find($saleId);
            if ($sale && PropertySaleService::visible($sale)) {
                $this->phone = (string) $sale->user?->phone ?: null;
            }
        }
    }

    private function sale(): PropertySale
    {
        $sale = PropertySale::with(['franchise.city', 'user'])->find($this->saleId);
        abort_unless($sale && PropertySaleService::visible($sale), 404);

        return $sale;
    }

    public function placeholder()
    {
        return '<div class="h-48 animate-pulse rounded-2xl bg-slate-100" aria-hidden="true"></div>';
    }

    public function showPhone(PropertySaleService $service): void
    {
        $this->reset('error');
        abort_unless(auth()->check(), 403);
        try {
            $this->phone = $service->revealPhone(auth()->user(), $this->sale());
        } catch (\RuntimeException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function sendReport(PropertySaleService $service): void
    {
        $this->reset('error');
        abort_unless(auth()->check(), 403);
        $this->validate(['reason' => ['required', 'in:'.implode(',', array_keys(PropertySaleReport::REASONS))], 'note' => ['nullable', 'string', 'max:500']],
            ['reason.required' => 'Tap what is wrong.', 'reason.in' => 'Tap what is wrong.']);
        try {
            $service->report(auth()->user(), $this->sale(), $this->reason, $this->note);
            $this->reported = SiteText::get('propsale.report.thanks');
            $this->reset('reporting', 'reason', 'note');
        } catch (\RuntimeException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function render()
    {
        // The report that hides a post answers "Thank you" instead of an error page.
        $sale = $this->reported !== '' ? PropertySale::with(['franchise.city', 'user'])->findOrFail($this->saleId) : $this->sale();
        $user = auth()->user();
        $digits = $this->phone ? preg_replace('/\D/', '', PhoneNumber::e164($this->phone)) : null;
        $path = '/'.ltrim((string) parse_url(route('customer.propsale.show', [(string) $sale->franchise?->city?->slug, $sale->slug]), PHP_URL_PATH), '/');

        return view('livewire.customer.property-sales.contact', [
            'sale' => $sale,
            'price' => PropertySale::money($sale->price),
            'own' => $user && $sale->user_id === $user->id,
            'whatsapp' => $digits ? 'https://wa.me/'.$digits.'?text='.rawurlencode(SiteText::get('propsale.contact.whatsapp_text', ['title' => $sale->title])) : null,
            'signInUrl' => route('customer.login', ['intended' => $path]),
            'reasons' => PropertySaleReport::REASONS,
            'alreadyReported' => $user && $sale->reports()->where('user_id', $user->id)->exists(),
        ]);
    }
}
