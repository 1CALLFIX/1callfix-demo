<div class="min-h-screen flex items-center justify-center -mt-6">
    <x-ui.card class="!p-8 w-full max-w-sm">
        <h1 class="text-xl font-bold mb-6 text-center">{{ \App\Models\Setting::get('branding.platform_name', '1CallFix Admin') }}</h1>

        @if ($error)
            <div class="bg-red-50 text-red-700 text-sm rounded p-3 mb-4">
                {{ $error }}
            </div>
        @endif

        @if ($step === 'code')
            {{-- Two-step sign-in (owner 2026-11-29): one code, sent to the email and the mobile. --}}
            <div class="space-y-4" data-testid="admin-code-step">
                <div class="rounded-xl bg-blue-50 p-4 text-sm text-blue-900">
                    @if ($pin && ! $sentTo)
                        <p class="font-semibold">🔐 Enter your PIN</p>
                        <p class="mt-1">Type your 4-digit secret PIN.</p>
                    @else
                        <p class="font-semibold">🔐 Enter your sign-in code</p>
                    @endif
                    @if ($sentTo)
                        <p class="mt-1">We sent a 6-digit code to <span class="font-semibold">{{ implode(' and ', $sentTo) }}</span>. It is valid for 5 minutes.</p>
                    @endif
                </div>
                <form wire:submit="verifyCode" class="space-y-4">
                    <div>
                        <label for="admin-code" class="block text-sm font-medium mb-1">{{ $pin && ! $sentTo ? 'PIN' : 'Sign-in code' }}</label>
                        <input id="admin-code" type="text" wire:model="code" inputmode="numeric" autocomplete="{{ $pin && ! $sentTo ? 'off' : 'one-time-code' }}" maxlength="8" autofocus
                               @if ($pin && ! $sentTo) style="-webkit-text-security: disc" @endif
                               class="w-full rounded-lg border px-3 py-3 text-center text-2xl font-bold tracking-[0.5em] focus:outline-none focus:ring-2 focus:ring-slate-500"
                               placeholder="{{ $pin && ! $sentTo ? '••••' : '••••••' }}">
                        @error('code') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    <x-ui.button type="submit" class="w-full min-h-11" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="verifyCode">Sign in</span>
                        <span wire:loading wire:target="verifyCode">Checking…</span>
                    </x-ui.button>
                </form>
                <div class="flex items-center justify-between text-sm">
                    <button type="button" wire:click="resendCode" class="min-h-11 font-medium text-blue-600 hover:underline">{{ $pin && ! $sentTo ? 'Email me a code instead' : 'Send a new code' }}</button>
                    <button type="button" wire:click="startOver" class="min-h-11 text-slate-500 hover:underline">Use another account</button>
                </div>
            </div>
        @else
        <form wire:submit="submit" class="space-y-4">
            <div>
                <label class="block text-sm font-medium mb-1">Email</label>
                <input type="email" wire:model="email"
                       class="w-full border rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-slate-500">
                @error('email') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <div class="mb-1 flex items-center justify-between">
                    <label class="block text-sm font-medium">Password</label>
                    <a href="{{ route('customer.password.forgot', ['for' => 'admin']) }}" class="text-sm font-medium text-blue-600 hover:underline">Forgot password?</a>
                </div>
                <input type="password" wire:model="password"
                       class="w-full border rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-slate-500">
                @error('password') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled">
                <span wire:loading.remove>Log in</span>
                <span wire:loading>Logging in...</span>
            </x-ui.button>
        </form>
        @endif
        <x-ui.app-version class="mt-6 text-center" />
    </x-ui.card>
</div>
