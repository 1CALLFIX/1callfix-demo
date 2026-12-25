<div class="mt-2 grid gap-3">
    <label class="block text-sm"><span class="font-medium">Address</span><textarea rows="2" wire:model="address" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-base"></textarea>
        @error('address') <span class="text-sm text-red-700">{{ $message }}</span> @enderror</label>
    <label class="block text-sm"><span class="font-medium">Location from WhatsApp or Google Maps (optional)</span>
        <input type="text" wire:model.live.debounce.500ms="mapLink" placeholder="Paste the link here" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 text-base" autocomplete="off">
        @error('mapLink') <span class="text-sm text-red-700">{{ $message }}</span> @enderror</label>
    @if (is_numeric($lat) && is_numeric($lng)) <p class="text-sm font-semibold text-emerald-800" data-testid="pin-set">📍 Map pin is set. Riders will use it.</p> @endif
    <div><p class="text-sm font-medium">Or tap the place on the map</p>
        <x-address-map :component-id="$this->getId()" lat-model="lat" lng-model="lng" :center-lat="$centre[0]" :center-lng="$centre[1]" /></div>
</div>
