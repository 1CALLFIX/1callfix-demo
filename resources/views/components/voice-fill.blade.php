@props([
    'of',                     // the Livewire component (pass :of="$this")
    'example' => '',          // what to say, e.g. "Titan watch, 2500 rupees, 3 pieces"
    'many' => false,          // a list said at once ("Speak again to add more")
    'title' => 'Speak to fill',
])
{{-- "Speak to fill" (owner 2026-12-05): one big mic on every add-item form. The parent Livewire component uses
     App\Livewire\Concerns\FillsByVoice. voice-fill.js listens (the phone's Google speech in the Android apps, the
     browser's own speech on the web) in the language chosen on the chips, then calls voiceFill(words). Without a mic
     the "type it" box does the same; the keyboard's own mic works there too. --}}
@once
    <style>
        [data-vf-mic]{display:none}html.cf-voice [data-vf-mic]{display:flex}
        html.cf-voice [data-vf-nomic]{display:none}
        [data-vf-mic][data-listening]{animation:vf-pulse 1.1s ease-in-out infinite}
        @keyframes vf-pulse{0%,100%{box-shadow:0 0 0 0 rgba(255,255,255,.7)}50%{box-shadow:0 0 0 14px rgba(255,255,255,0)}}
        [data-vf-lang][aria-pressed=true]{background:#fff;color:#7e22ce}
    </style>
@endonce
<section data-voice-fill {{ $attributes->class('rounded-2xl bg-gradient-to-br from-fuchsia-600 via-purple-600 to-orange-500 p-4 text-white shadow-md') }}>
    <div class="flex items-center gap-4" wire:ignore>
        <button type="button" data-vf-mic
                data-vf-listening="Listening… speak now"
                data-vf-failed="We did not hear that. Tap the mic and speak again."
                data-vf-blocked="The microphone is blocked. Allow the microphone for this app, or type below."
                class="h-20 w-20 shrink-0 items-center justify-center rounded-full bg-white text-purple-700 shadow-lg transition active:scale-95"
                aria-label="{{ $title }}">
            <svg aria-hidden="true" class="h-10 w-10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0 0 14 0M12 17v4M8 21h8"/></svg>
        </button>
        <div class="min-w-0 flex-1">
            <p class="text-lg font-extrabold leading-tight">🎤 {{ $title }}</p>
            <p class="mt-0.5 text-sm text-white/90">Tap the mic and say it, like:</p>
            <p class="mt-0.5 text-sm font-semibold">“{{ $example }}”</p>
            <p class="mt-1 min-h-5 text-sm font-bold text-yellow-200" data-vf-status aria-live="polite"></p>
        </div>
    </div>
    <div class="mt-3 flex flex-wrap items-center gap-2" wire:ignore role="group" aria-label="Language">
        <span class="text-xs font-semibold text-white/80">I speak:</span>
        <button type="button" data-vf-lang="en-IN" aria-pressed="true" class="min-h-11 rounded-full border-2 border-white/80 px-4 text-sm font-bold">English</button>
        <button type="button" data-vf-lang="te-IN" aria-pressed="false" class="min-h-11 rounded-full border-2 border-white/80 px-4 text-sm font-bold">తెలుగు</button>
        <button type="button" data-vf-lang="hi-IN" aria-pressed="false" class="min-h-11 rounded-full border-2 border-white/80 px-4 text-sm font-bold">हिंदी</button>
    </div>

    <div wire:loading.flex wire:target="voiceFill,voiceFillTyped" class="mt-3 items-center gap-2 rounded-xl bg-white/15 px-3 py-2 text-sm font-semibold">
        <span class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" aria-hidden="true"></span> Filling the form…
    </div>
    @if ($of->voiceHeard !== '')
        <p class="mt-3 rounded-xl bg-white/15 px-3 py-2 text-sm" data-testid="voice-heard">You said: “{{ $of->voiceHeard }}”</p>
    @endif
    @if ($of->voiceResult !== '')
        <p role="status" @class(['mt-2 rounded-xl px-3 py-2 text-sm font-bold', 'bg-emerald-50 text-emerald-800' => $of->voiceOk, 'bg-red-50 text-red-800' => ! $of->voiceOk]) data-testid="voice-result">
            {{ $of->voiceOk ? '✅' : '⚠️' }} {{ $of->voiceResult }}
        </p>
    @endif
    @if ($many && $of->voiceOk && $of->voiceResult !== '')
        <p class="mt-1 text-xs text-white/90">Tap the mic again to add more.</p>
    @endif

    <details class="mt-3 rounded-xl bg-white/10 px-3 py-2" data-vf-type>
        <summary class="cursor-pointer text-sm font-semibold"><span data-vf-nomic>No mic here? </span>Type it instead</summary>
        <div class="mt-2 flex flex-col gap-2 sm:flex-row">
            <textarea wire:model="voiceTyped" rows="2" placeholder="{{ $example }}" class="block w-full rounded-lg border-0 px-3 py-2 text-base text-slate-900"></textarea>
            <button type="button" wire:click="voiceFillTyped" class="min-h-11 shrink-0 rounded-lg bg-white px-4 text-sm font-extrabold text-purple-700">Fill the form</button>
        </div>
    </details>
</section>
