/*
 * "Speak to fill" (owner 2026-12-05) — the big mic on every add-item form (<x-voice-fill>). Listens once in the
 * language picked on the chips (English / Telugu / Hindi, remembered on this phone), shows "Listening…", then hands the
 * words to the form's Livewire component (voiceFill), which fills the boxes. Same listening as voice search
 * (search-bar.js): in the 1CallFix Android apps the phone's Google speech through @capacitor-community/speech-recognition
 * (the app page gets no browser microphone), on the web the browser's own speech recognition. html.cf-voice (set by
 * search-bar.js) shows the mic only where one of them exists; otherwise the "Type it instead" box is the way in.
 */
const inNativeApp = Boolean(window.Capacitor?.isNativePlatform?.());
const NativeSpeech = inNativeApp && window.Capacitor?.isPluginAvailable?.('SpeechRecognition')
    ? window.Capacitor.Plugins?.SpeechRecognition
    : null;
const BrowserSpeech = inNativeApp ? null : (window.SpeechRecognition || window.webkitSpeechRecognition);
const LANG_KEY = 'cf-voice-fill-lang';
const LANGS = ['en-IN', 'te-IN', 'hi-IN'];

function savedLang() {
    try {
        const lang = window.localStorage.getItem(LANG_KEY);
        return LANGS.includes(lang) ? lang : 'en-IN';
    } catch (e) {
        return 'en-IN';
    }
}

function showLang(root, lang) {
    root.querySelectorAll('[data-vf-lang]').forEach((chip) => {
        chip.setAttribute('aria-pressed', chip.dataset.vfLang === lang ? 'true' : 'false');
    });
}

async function listenInApp(lang) {
    let perm = await NativeSpeech.checkPermissions();
    if (perm.speechRecognition !== 'granted') {
        perm = await NativeSpeech.requestPermissions();
    }
    if (perm.speechRecognition !== 'granted') {
        throw new Error('blocked');
    }
    try {
        const res = await NativeSpeech.start({ language: lang, maxResults: 1, partialResults: false, popup: true });
        return (res?.matches?.[0] || '').trim();
    } catch (err) {
        return '';
    }
}

function listenInBrowser(lang, onStart) {
    return new Promise((resolve, reject) => {
        const rec = new BrowserSpeech();
        rec.lang = lang;
        rec.interimResults = false;
        rec.maxAlternatives = 1;
        let words = '';
        let failed = null;
        rec.onresult = (e) => {
            words = Array.from(e.results).map((r) => r[0]?.transcript || '').join(' ').trim();
        };
        rec.onerror = (e) => {
            failed = e.error === 'not-allowed' || e.error === 'service-not-allowed' ? 'blocked' : 'failed';
        };
        rec.onend = () => (failed === 'blocked' ? reject(new Error('blocked')) : resolve(words));
        try {
            rec.start();
            onStart(rec);
        } catch (err) {
            resolve('');
        }
    });
}

function livewireOf(root) {
    const el = root.closest('[wire\\:id]');
    return el && window.Livewire ? window.Livewire.find(el.getAttribute('wire:id')) : null;
}

let active = null; // the browser recogniser while listening, so a second tap stops it

document.addEventListener('click', (event) => {
    const chip = event.target.closest('[data-voice-fill] [data-vf-lang]');
    if (chip) {
        event.preventDefault();
        try {
            window.localStorage.setItem(LANG_KEY, chip.dataset.vfLang);
        } catch (e) { /* private mode: the choice lasts for this page */ }
        document.querySelectorAll('[data-voice-fill]').forEach((root) => showLang(root, chip.dataset.vfLang));
        return;
    }

    const mic = event.target.closest('[data-voice-fill] [data-vf-mic]');
    if (!mic) {
        return;
    }
    event.preventDefault();
    if (active) {
        active.stop();
        return;
    }
    if (mic.hasAttribute('data-listening')) {
        return;
    }
    const root = mic.closest('[data-voice-fill]');
    const status = root.querySelector('[data-vf-status]');
    const say = (text) => { if (status) status.textContent = text; };
    const lang = root.querySelector('[data-vf-lang][aria-pressed=true]')?.dataset.vfLang || savedLang();

    mic.setAttribute('data-listening', '');
    say(mic.dataset.vfListening);
    const listening = NativeSpeech
        ? listenInApp(lang)
        : listenInBrowser(lang, (rec) => { active = rec; });

    listening
        .then((words) => {
            if (!words) {
                say(mic.dataset.vfFailed);
                return;
            }
            say('');
            const component = livewireOf(root);
            if (component) {
                component.call('voiceFill', words);
            }
        })
        .catch(() => {
            say(mic.dataset.vfBlocked);
            root.querySelector('[data-vf-type]')?.setAttribute('open', '');
        })
        .finally(() => {
            active = null;
            mic.removeAttribute('data-listening');
        });
});

function initAll() {
    const lang = savedLang();
    document.querySelectorAll('[data-voice-fill]').forEach((root) => showLang(root, lang));
}

document.addEventListener('DOMContentLoaded', initAll);
document.addEventListener('livewire:navigated', initAll);
document.addEventListener('livewire:init', () => {
    window.Livewire?.hook?.('morphed', () => initAll());
});
