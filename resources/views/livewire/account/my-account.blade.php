<div class="max-w-2xl">
    <h1 class="text-2xl font-bold mb-1">My account</h1>
    <p class="text-sm text-gray-500 mb-4">
        Change your own sign-in details. You sign in with your <strong>email and password</strong>.
        Every change asks for your current password.
    </p>

    @if ($flashMessage)
        <div @class(['rounded p-3 mb-4 text-sm', 'bg-green-50 text-green-700' => $flashType === 'success', 'bg-red-50 text-red-700' => $flashType === 'error'])>
            {{ $flashMessage }}
        </div>
    @endif

    @if ($pinAllowed)
        {{-- Owner 2026-12-29: sign in on the field with a secret PIN, no emailed code. --}}
        <x-ui.card id="secret-pin" @class(['mb-6 border-2', 'border-emerald-300' => $pinOn, 'border-amber-400' => ! $pinOn])>
            <div class="mb-1 flex items-center justify-between gap-2">
                <h2 class="text-base font-semibold">🔢 Secret PIN</h2>
                <span @class(['rounded-full px-3 py-1 text-sm font-bold', 'bg-emerald-100 text-emerald-800' => $pinOn, 'bg-amber-100 text-amber-900' => ! $pinOn])>{{ $pinOn ? 'ON' : 'NOT SET' }}</span>
            </div>
            <p class="mb-3 text-sm text-gray-600">{{ $pinOn ? 'You sign in with your password and your PIN. Forgot it, or want a new one? Choose it here.' : 'Choose 4 digits only you know. Then you sign in with your password and this PIN, with no code to wait for.' }}</p>
            <form wire:submit="savePin" class="space-y-3">
                <div>
                    <label class="mb-1 block text-sm font-medium" for="acc-pin">New PIN (4 digits)</label>
                    <input id="acc-pin" type="password" wire:model="newPin" inputmode="numeric" maxlength="4" autocomplete="off" placeholder="••••" class="w-full rounded-lg border border-gray-300 py-3 text-center text-2xl font-bold tracking-[0.5em]">
                    @error('newPin') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium" for="acc-pin2">Type the PIN again</label>
                    <input id="acc-pin2" type="password" wire:model="newPinConfirmation" inputmode="numeric" maxlength="4" autocomplete="off" placeholder="••••" class="w-full rounded-lg border border-gray-300 py-3 text-center text-2xl font-bold tracking-[0.5em]">
                    @error('newPinConfirmation') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium" for="acc-pin-pw">Your password</label>
                    <input id="acc-pin-pw" type="password" wire:model="pinPassword" autocomplete="current-password" class="min-h-11 w-full rounded border border-gray-300 px-3 text-sm">
                    @error('pinPassword') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <button type="submit" class="min-h-11 w-full rounded-lg bg-emerald-600 px-4 text-sm font-semibold text-white">{{ $pinOn ? 'Change my PIN' : 'Save my PIN' }}</button>
                @if ($pinOn)
                    <button type="button" wire:click="removePin" wire:confirm="Remove your PIN? Codes will come by email again." class="min-h-11 w-full rounded-lg border-2 border-red-300 bg-white px-4 text-sm font-semibold text-red-700">Remove my PIN</button>
                @endif
            </form>
        </x-ui.card>
    @endif

    <x-ui.card class="mb-6">
        <h2 class="text-sm font-semibold mb-3">Details</h2>
        <form wire:submit="saveProfile" class="space-y-3">
            <div>
                <label class="block text-xs font-medium mb-1" for="acc-name">Name</label>
                <input id="acc-name" type="text" wire:model="name" class="w-full rounded border-gray-300 text-sm">
                @error('name') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs font-medium mb-1" for="acc-email">Email (your login)</label>
                <input id="acc-email" type="email" wire:model="email" class="w-full rounded border-gray-300 text-sm">
                @error('email') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs font-medium mb-1" for="acc-email2">Confirm new email (only when you change it)</label>
                <input id="acc-email2" type="email" wire:model="emailConfirmation" autocomplete="off" class="w-full rounded border-gray-300 text-sm">
                @error('emailConfirmation') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs font-medium mb-1" for="acc-phone">Phone (10 digits)</label>
                <input id="acc-phone" type="text" wire:model="phone" class="w-full rounded border-gray-300 text-sm">
                @error('phone') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs font-medium mb-1" for="acc-pw1">Current password</label>
                <input id="acc-pw1" type="password" wire:model="profileCurrentPassword" autocomplete="current-password" class="w-full rounded border-gray-300 text-sm">
                @error('profileCurrentPassword') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="rounded bg-slate-800 px-4 py-2 text-sm font-semibold text-white">Save details</button>
        </form>
    </x-ui.card>

    <x-ui.card>
        <h2 class="text-sm font-semibold mb-3">Change password</h2>
        <form wire:submit="changePassword" class="space-y-3">
            <div>
                <label class="block text-xs font-medium mb-1" for="acc-pw2">Current password</label>
                <input id="acc-pw2" type="password" wire:model="currentPassword" autocomplete="current-password" class="w-full rounded border-gray-300 text-sm">
                @error('currentPassword') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs font-medium mb-1" for="acc-new">New password (at least 10 characters)</label>
                <input id="acc-new" type="password" wire:model="newPassword" autocomplete="new-password" class="w-full rounded border-gray-300 text-sm">
                @error('newPassword') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs font-medium mb-1" for="acc-conf">Confirm new password</label>
                <input id="acc-conf" type="password" wire:model="newPasswordConfirmation" autocomplete="new-password" class="w-full rounded border-gray-300 text-sm">
                @error('newPasswordConfirmation') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="rounded bg-slate-800 px-4 py-2 text-sm font-semibold text-white">Change password</button>
        </form>
    </x-ui.card>

    @if ($isSuperAdmin)
        <x-ui.card id="sign-in-code" @class(['mt-6 border-2', 'border-emerald-300' => $codeOn, 'border-red-400' => ! $codeOn])>
            <div class="mb-1 flex items-center justify-between gap-2">
                <h2 class="text-base font-semibold">🔐 Sign-in code (all admins)</h2>
                <span @class(['rounded-full px-3 py-1 text-sm font-bold', 'bg-emerald-100 text-emerald-800' => $codeOn, 'bg-red-100 text-red-800' => ! $codeOn])>{{ $codeOn ? 'ON' : 'OFF' }}</span>
            </div>
            <p class="mb-3 text-sm text-gray-600">On: after the password, the admin types their secret PIN, or a code sent by email. Off: <strong>anyone who knows an admin's password can open the admin panel.</strong> Keep it on; switch it off only while email is not working.</p>
            @if ($codeLockedOff)
                <p class="text-sm text-red-700">Switched off on the server (ADMIN_TWO_STEP). Change it there.</p>
            @else
                <label class="mb-1 block text-xs font-medium" for="acc-code-pw">Your password</label>
                <input id="acc-code-pw" type="password" wire:model="codePassword" autocomplete="current-password" class="w-full rounded border-gray-300 text-sm">
                @error('codePassword') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                @if ($codeOn)
                    <button type="button" wire:click="switchSignInCode(false)" wire:confirm="Switch the sign-in code off for every admin? A password alone will open the admin panel." class="mt-3 min-h-11 rounded-lg border-2 border-red-400 bg-white px-4 text-sm font-semibold text-red-700">Switch off</button>
                @else
                    <button type="button" wire:click="switchSignInCode(true)" class="mt-3 min-h-11 rounded-lg bg-emerald-600 px-4 text-sm font-semibold text-white">Switch on</button>
                @endif
            @endif
            <p class="mt-3 text-xs text-gray-500">Code not arriving? On the server: <code class="select-all">php artisan admin:sign-in-code {{ auth()->user()->email }}</code></p>
        </x-ui.card>

        <x-ui.card class="mt-6">
            <h2 class="text-sm font-semibold mb-1">Login-change notice (Super Admin)</h2>
            <p class="text-xs text-gray-500 mb-3">
                Emailed to an admin's <strong>old</strong> email address whenever their email or password changes.
                Leave blank to use the default wording. Changes are audit-logged.
            </p>
            <form wire:submit="saveNotice" class="space-y-2">
                <textarea wire:model="noticeText" rows="3" class="w-full rounded border-gray-300 text-sm"></textarea>
                @error('noticeText') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                <button type="submit" class="rounded bg-slate-800 px-4 py-2 text-sm font-semibold text-white">Save notice text</button>
            </form>
        </x-ui.card>
    @endif
</div>
