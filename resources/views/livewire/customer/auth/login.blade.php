@php $platformName = \App\Models\Setting::get('branding.platform_name', '1CallFix'); @endphp

<div class="mx-auto flex max-w-md flex-col justify-center px-4 py-12 sm:px-6 sm:py-20">

    <div class="text-center">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">{{ \App\Support\SiteText::get('ui.login.title', ['brand' => $platformName]) }}</h1>
        <p class="mt-2 text-sm text-slate-600">{{ \App\Support\SiteText::get('ui.login.intro') }}</p>
    </div>

    @if ($forPropertyOwner)
        <div role="status" class="mt-6 rounded-2xl border-2 border-blue-300 bg-blue-50 p-4 text-blue-950" data-testid="login-property-owner">
            <p class="font-bold">🤝 {{ \App\Support\SiteText::get('ui.login.property_title') }}</p>
            <p class="mt-1 text-sm">{{ \App\Support\SiteText::get('ui.login.property_text') }}</p>
        </div>
    @endif

    <x-ui.card class="mt-8 !p-6 sm:!p-8">
        @if (session('status'))
            <div role="status" class="mb-5 rounded-lg bg-emerald-50 px-3 py-2.5 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif

        @include('livewire.customer.auth._alerts')

        @if ($googleError)
            <div role="alert" class="mb-5 rounded-lg bg-red-50 px-3 py-2.5 text-sm text-red-800">{{ $googleError }}</div>
        @endif

        <form wire:submit="login" class="space-y-5">
            <div>
                <label for="identifier" class="block text-sm font-medium text-slate-900">{{ \App\Support\SiteText::get('ui.login.identifier') }}</label>
                <input id="identifier" type="text" autocomplete="username" autofocus wire:model="identifier"
                       @class(['mt-1.5 block min-h-11 w-full rounded-lg border px-3 py-2.5 text-base shadow-sm focus:outline focus:outline-2 focus:outline-offset-0 focus:outline-blue-600',
                               'border-red-400' => $errors->has('identifier'), 'border-slate-300' => ! $errors->has('identifier')])>
                @error('identifier') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <div>
                <div class="flex items-center justify-between">
                    <label for="password" class="block text-sm font-medium text-slate-900">{{ \App\Support\SiteText::get('ui.login.password') }}</label>
                    <a href="{{ route('customer.password.forgot') }}" wire:navigate class="text-sm font-medium text-slate-600 underline underline-offset-2 hover:text-slate-900">{{ \App\Support\SiteText::get('ui.login.forgot') }}</a>
                </div>
                <x-ui.password-input id="password" name="password" autocomplete="current-password" wire:model="password" />
                @error('password') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <x-ui.button type="submit" size="lg" class="w-full !min-h-11" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="login">{{ \App\Support\SiteText::get('ui.login.button') }}</span>
                <span wire:loading wire:target="login">{{ \App\Support\SiteText::get('ui.login.busy') }}</span>
            </x-ui.button>
        </form>

        <div class="my-6 flex items-center gap-3 text-xs text-slate-400">
            <span class="h-px flex-1 bg-slate-200"></span> {{ \App\Support\SiteText::get('ui.or') }} <span class="h-px flex-1 bg-slate-200"></span>
        </div>

        <div id="firebase-recaptcha"></div>
        <button type="button" data-google-signin
                class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-lg border border-slate-300 px-4 text-sm font-semibold text-slate-800 transition hover:bg-slate-50">
            {{ \App\Support\SiteText::get('ui.login.google') }}
        </button>

        <p class="mt-6 text-center text-sm text-slate-600">
            {{ \App\Support\SiteText::get('ui.login.new', ['brand' => $platformName]) }}
            <a href="{{ route('customer.signup') }}" wire:navigate class="font-medium text-slate-900 underline underline-offset-2">{{ \App\Support\SiteText::get('ui.login.create') }}</a>
        </p>
        <x-ui.app-version class="mt-4 text-center" />
    </x-ui.card>

    <p class="mt-6 text-center text-xs leading-relaxed text-slate-500">
        {{ \App\Support\SiteText::get('ui.agree') }}
        <a href="{{ route('customer.terms') }}" class="font-medium text-slate-700 underline underline-offset-2">{{ \App\Support\SiteText::get('ui.terms') }}</a>
        {{ \App\Support\SiteText::get('ui.and') }}
        <a href="{{ route('customer.privacy') }}" class="font-medium text-slate-700 underline underline-offset-2">{{ \App\Support\SiteText::get('ui.privacy') }}</a>.
    </p>
</div>

@push('scripts')
    @vite('resources/js/customer-auth.js')
@endpush

@script
<script>
    (function () {
        const bind = () => {
            const btn = document.querySelector('[data-google-signin]');
            if (!btn || btn.dataset.bound) return;
            btn.dataset.bound = '1';
            btn.addEventListener('click', () => window.customerAuth && window.customerAuth.google());
        };
        bind();
        Livewire.hook('morphed', bind);
    })();
</script>
@endscript
