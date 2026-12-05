/**
 * Keyboard cursor for the customer search suggestion dropdown.
 *
 * The server (App\Livewire\Customer\SearchBar) owns the list: what matches,
 * how it is grouped, when it opens. This file owns only the bit that has to
 * run in the browser — moving a highlight through the rendered options with
 * the arrow keys, opening one with Enter, and telling the component to open
 * on an empty focus so the default list can show.
 *
 * Progressive enhancement, like carousel.js: with this switched off every
 * option is still a plain reachable <a>, and typing still narrows the list
 * over the wire. No dependencies — this codebase ships no Alpine.
 *
 * ── Markup contract (resources/views/livewire/customer/search-bar.blade.php)
 *   [data-search-bar]      the Livewire root <form> (carries wire:id)
 *   [data-search-input]    the role="combobox" input
 *   [data-search-option]   each role="option" <a>, with a unique id
 *
 * The option ids are positional (…-opt-0, …-opt-1) and the elements sit in
 * DOM order, so "next option" is just the next node — no index bookkeeping
 * that could drift from what is on screen.
 */

function initSearchBar(root) {
    if (root.dataset.searchReady === 'true') {
        return;
    }
    root.dataset.searchReady = 'true';

    const input = root.querySelector('[data-search-input]');
    if (!input) {
        return;
    }

    let focusRequested = false;

    const options = () => Array.from(root.querySelectorAll('[data-search-option]'));

    const activeOption = () => root.querySelector('[data-search-option][data-active="true"]');

    const clearActive = () => {
        const current = activeOption();
        if (current) {
            current.removeAttribute('data-active');
            current.setAttribute('aria-selected', 'false');
        }
        input.removeAttribute('aria-activedescendant');
    };

    const setActive = (option) => {
        if (!option) {
            clearActive();
            return;
        }
        clearActive();
        option.dataset.active = 'true';
        option.setAttribute('aria-selected', 'true');
        input.setAttribute('aria-activedescendant', option.id);
        // block:'nearest' keeps the panel from jumping when the option is
        // already fully visible.
        option.scrollIntoView({ block: 'nearest' });
    };

    const move = (delta) => {
        const opts = options();
        if (opts.length === 0) {
            return;
        }
        const current = activeOption();
        let nextIndex;
        if (!current) {
            nextIndex = delta > 0 ? 0 : opts.length - 1;
        } else {
            const at = opts.indexOf(current);
            nextIndex = (at + delta + opts.length) % opts.length;
        }
        setActive(opts[nextIndex]);
    };

    // An empty field should open onto the default list. Ask the component
    // once per focus rather than on every focusin.
    input.addEventListener('focus', () => {
        if (focusRequested || input.value.trim() !== '') {
            return;
        }
        focusRequested = true;
        const id = root.getAttribute('wire:id');
        if (id && window.Livewire) {
            window.Livewire.find(id)?.call('focusField');
        }
    });

    root.addEventListener('focusout', (event) => {
        if (!root.contains(event.relatedTarget)) {
            focusRequested = false;
            clearActive();
        }
    });

    input.addEventListener('keydown', (event) => {
        switch (event.key) {
            case 'ArrowDown':
                event.preventDefault();
                move(1);
                break;
            case 'ArrowUp':
                event.preventDefault();
                move(-1);
                break;
            case 'Home':
                if (options().length) {
                    event.preventDefault();
                    setActive(options()[0]);
                }
                break;
            case 'End':
                if (options().length) {
                    event.preventDefault();
                    setActive(options()[options().length - 1]);
                }
                break;
            case 'Enter': {
                const option = activeOption();
                if (option) {
                    // A real highlighted choice: open it instead of
                    // submitting the form to the full search screen.
                    event.preventDefault();
                    option.click();
                }
                break;
            }
            case 'Escape':
                // wire:keydown.escape on the input already closes the list
                // server-side; just drop the visual cursor here.
                clearActive();
                break;
            default:
                break;
        }
    });

    // The list is about to be replaced by the debounced round trip — a
    // highlight pointing at a row that is changing is worse than none.
    input.addEventListener('input', clearActive);

    initVoice(root, input);

    // Mouse and keyboard share one notion of "active" so they can't fight.
    root.addEventListener('pointerover', (event) => {
        const option = event.target.closest('[data-search-option]');
        if (option && root.contains(option)) {
            setActive(option);
        }
    });
}

/*
 * Voice search (owner 2026-11-07). The browser's own speech recognition (free; Chrome on Android and computers) turns
 * what the customer says into words in the search box, exactly as if typed, so the usual suggestions open. The mic
 * button is drawn by the Blade view (Super Admin switch) and only shown once html.cf-voice is set here, i.e. on a
 * browser that can listen. Indian English (en-IN): service names are English, and Indian English recognises them
 * well even with a Telugu accent.
 */
// Inside the 1CallFix Android apps (Capacitor) the page gets no browser microphone ("Microphone is blocked", owner
// 2026-11-07), so the app listens with the phone's own Google speech through @capacitor-community/speech-recognition
// (owner 2026-11-08, apps built from then on). An older app without that add-on simply shows no mic.
const inNativeApp = Boolean(window.Capacitor?.isNativePlatform?.());
const NativeSpeech = inNativeApp && window.Capacitor?.isPluginAvailable?.('SpeechRecognition')
    ? window.Capacitor.Plugins?.SpeechRecognition
    : null;
const SpeechRecognition = inNativeApp ? null : (window.SpeechRecognition || window.webkitSpeechRecognition);
// A Livewire page change (wire:navigate, e.g. the partner bottom bar) copies the new page's <html> attributes over
// ours, which dropped cf-voice and hid every mic until a full reload (found 2026-12-05 filming speak-to-fill), so
// it is set again after each one.
function markVoice() {
    if (SpeechRecognition || NativeSpeech) {
        document.documentElement.classList.add('cf-voice');
    }
}
markVoice();
document.addEventListener('livewire:navigated', markVoice);

// One go of listening in the app: ask for the microphone the first time, then Google's own "Speak now" box
// listens and closes by itself. Resolves with the words, '' when nothing was heard, or throws 'blocked'.
async function listenInApp() {
    let perm = await NativeSpeech.checkPermissions();
    if (perm.speechRecognition !== 'granted') {
        perm = await NativeSpeech.requestPermissions();
    }
    if (perm.speechRecognition !== 'granted') {
        throw new Error('blocked');
    }
    try {
        const res = await NativeSpeech.start({ language: 'en-IN', maxResults: 1, partialResults: false, popup: true });
        return (res?.matches?.[0] || '').trim();
    } catch (err) {
        return ''; // closed the box or said nothing
    }
}

function initVoice(root, input) {
    if (!SpeechRecognition && !NativeSpeech) {
        return;
    }
    let listening = null;
    let clearTimer = null;

    const say = (text, ms = 0) => {
        const status = root.querySelector('[data-voice-status]');
        if (!status) {
            return;
        }
        clearTimeout(clearTimer);
        status.textContent = text;
        if (ms) {
            clearTimer = setTimeout(() => { status.textContent = ''; }, ms);
        }
    };

    // Delegated: Livewire re-draws the button when the box is cleared.
    root.addEventListener('click', (event) => {
        const btn = event.target.closest('[data-voice-btn]');
        if (!btn || !root.contains(btn)) {
            return;
        }
        event.preventDefault();
        if (listening) {
            listening.stop();
            return;
        }

        const useWords = (text) => {
            say('');
            input.value = text;
            input.focus();
            // wire:model.live listens to `input`: the term goes to the server and the suggestions open.
            input.dispatchEvent(new Event('input', { bubbles: true }));
        };

        if (NativeSpeech) {
            listening = { stop: () => {} }; // Google's box has its own cancel
            btn.setAttribute('data-listening', '');
            listenInApp()
                .then((text) => (text ? useWords(text) : say(btn.dataset.voiceFailed, 5000)))
                .catch(() => say(btn.dataset.voiceBlocked, 5000))
                .finally(() => {
                    listening = null;
                    btn.removeAttribute('data-listening');
                });
            return;
        }

        const rec = new SpeechRecognition();
        rec.lang = 'en-IN';
        rec.interimResults = false;
        rec.maxAlternatives = 1;
        let heard = false;

        rec.onresult = (e) => {
            const text = (e.results?.[0]?.[0]?.transcript || '').trim();
            if (!text) {
                return;
            }
            heard = true;
            useWords(text);
        };
        rec.onerror = (e) => {
            heard = true; // the error message below replaces the "didn't catch that" one
            const blocked = e.error === 'not-allowed' || e.error === 'service-not-allowed';
            say(blocked ? btn.dataset.voiceBlocked : btn.dataset.voiceFailed, 5000);
        };
        rec.onend = () => {
            listening = null;
            btn.removeAttribute('data-listening');
            if (!heard) {
                say(btn.dataset.voiceFailed, 5000);
            }
        };

        try {
            rec.start();
            listening = rec;
            btn.setAttribute('data-listening', '');
            say(btn.dataset.voiceListening);
        } catch (err) {
            say(btn.dataset.voiceFailed, 5000);
        }
    });
}

function initAll(scope = document) {
    scope.querySelectorAll('[data-search-bar]').forEach(initSearchBar);
}

document.addEventListener('DOMContentLoaded', () => initAll());
document.addEventListener('livewire:navigated', () => initAll());
document.addEventListener('livewire:init', () => {
    // A full component swap drops data-search-ready with the old DOM; rebind
    // whatever came back. Existing nodes keep their listeners and are skipped
    // by the guard.
    window.Livewire?.hook?.('morphed', ({ el }) => initAll(el));
});
