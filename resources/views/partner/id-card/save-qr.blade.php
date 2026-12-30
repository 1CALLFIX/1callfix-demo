{{-- Owner 2026-12-30: the partner opens this page from the approval message (?mine=1) and saves their QR picture. A customer
     who scans the QR does not see this. --}}
@if ($picture && request()->boolean('mine'))
    <div class="mt-5 rounded-2xl border-2 border-blue-200 bg-blue-50 p-4 text-center" data-testid="save-qr">
        <p class="text-base font-bold text-blue-900">🪪 This is your QR</p>
        <p class="mt-1 text-sm text-blue-900">Save it on your phone. Customers scan it to see you are a real 1CallFix partner.</p>
        <img src="{{ $picture }}" alt="Your 1CallFix QR code" class="mt-3 w-full rounded-xl">
        <a href="{{ $picture }}" download="1CallFix-QR.jpg" class="mt-3 flex min-h-11 w-full items-center justify-center rounded-xl bg-blue-600 px-4 text-base font-semibold text-white">⬇️ Save my QR picture</a>
    </div>
@endif
