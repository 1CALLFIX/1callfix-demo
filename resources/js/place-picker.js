/**
 * "Where is it?" on the partner and property forms (owner 2026-12-30: the person is not always at the place, so they
 * must be able to point at it on a map). Markup: resources/views/components/place-picker.blade.php.
 *
 * Two ways, both ending in the form's own `lat` / `lng`: the phone's location, or a full-screen map where the red pin
 * stays in the middle and the map moves under it (a tap on the map brings that spot to the pin). Nothing is saved from
 * the map until the person has pointed at a place, so the area's centre is never taken for the property.
 */
import { loadMaps } from './address-map';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('cfPlacePicker', () => {
        // Kept out of Alpine's reactive data: Google's map objects break inside its proxies.
        let map = null;
        let geocoder = null;
        let run = 0; // a newer action makes a late GPS answer stale
        let asked = 0;
        let filled = null;

        return {
            busy: false,
            err: '',
            ready: false,
            chosen: false,
            place: '',
            notFound: false,

            /** Into the form: its own method when it has one (sign-up finds the area from the pin), else lat / lng. */
            async keep(lat, lng) {
                const { method, fill } = this.$root.dataset;
                if (fill) {
                    // On a slow network the pin is never held up for the address: it may still arrive after the pin.
                    await Promise.race([this.fillAddress(fill, lat, lng), new Promise((go) => { setTimeout(go, 5000); })]);
                }
                if (method) {
                    this.$wire[method](Number(lat), Number(lng));
                    return;
                }
                this.$wire.set('lat', String(Number(lat).toFixed(7)), false);
                this.$wire.set('lng', String(Number(lng).toFixed(7)));
            },

            /** Google's address into an EMPTY address box (or one this filled before); never over what was typed. */
            async fillAddress(field, lat, lng) {
                const free = () => ['', filled, (this.$root.dataset.replace || '').trim()].includes(String(this.$wire[field] || '').trim());
                if (!free()) {
                    return;
                }
                try {
                    await loadMaps(this.$root.dataset.key);
                    const { results } = await new google.maps.Geocoder().geocode({ location: { lat, lng } });
                    const text = this.clean(results?.[0]?.formatted_address);
                    if (text && free()) {
                        this.$wire.set(field, text, false);
                        filled = text;
                    }
                } catch (e) { /* the person types it */ }
            },

            /** Without the "CWXQ+2V" code and the country. */
            clean(address) {
                return String(address || '').replace(/^[A-Z0-9]{4,}\+[A-Z0-9]{2,},?\s*/, '').replace(/,\s*India$/, '');
            },

            find(done) {
                const mine = ++run;
                this.busy = true;
                this.err = '';
                window.cfLocate(
                    (lat, lng) => {
                        if (mine === run) {
                            this.busy = false;
                            done(lat, lng);
                        }
                    },
                    (kind) => {
                        if (mine === run) {
                            this.busy = false;
                            this.err = kind === 'denied'
                                ? 'Location is off for this app. Choose the place on the map instead.'
                                : 'We could not find your location. Choose the place on the map instead.';
                        }
                    },
                    { highAccuracy: true, timeout: 15000, maximumAge: 0 },
                );
            },

            hereNow() {
                this.find((lat, lng) => this.keep(lat, lng));
            },

            openMap() {
                run++;
                this.busy = false;
                this.err = '';
                this.notFound = false;
                this.$refs.sheet.showModal();
                const failed = () => {
                    this.ready = false;
                    this.$refs.sheet.close();
                    // After the dialog's own close event, which clears the message.
                    setTimeout(() => { this.err = 'The map did not open. Try again, or use your current location.'; }, 50);
                };
                window.gm_authFailure = failed; // Google calls this when it refuses the key
                loadMaps(this.$root.dataset.key).then(() => this.draw()).catch(failed);
            },

            draw() {
                const saved = String(this.$wire.lat ?? '') !== '' && String(this.$wire.lng ?? '') !== '';
                const at = saved
                    ? { lat: parseFloat(this.$wire.lat), lng: parseFloat(this.$wire.lng) }
                    : { lat: parseFloat(this.$root.dataset.lat), lng: parseFloat(this.$root.dataset.lng) };
                this.chosen = saved;
                this.place = '';
                if (!map) {
                    geocoder = new google.maps.Geocoder();
                    map = new google.maps.Map(this.$refs.canvas, {
                        center: at,
                        zoom: saved ? 18 : 14,
                        disableDefaultUI: true,
                        zoomControl: true,
                        gestureHandling: 'greedy',
                        clickableIcons: false,
                    });
                    map.addListener('dragstart', () => { this.chosen = true; });
                    map.addListener('click', (e) => { this.chosen = true; map.panTo(e.latLng); });
                    map.addListener('idle', () => this.name());
                } else {
                    map.setZoom(saved ? 18 : 14);
                    map.setCenter(at);
                }
                this.ready = true;
            },

            /** The street under the pin, so the person can see they are at the right place. */
            name() {
                if (!this.chosen) {
                    return;
                }
                const mine = ++asked;
                geocoder.geocode({ location: map.getCenter() })
                    .then(({ results }) => { if (mine === asked) this.place = this.clean(results?.[0]?.formatted_address); })
                    .catch(() => { if (mine === asked) this.place = ''; });
            },

            goTo(lat, lng) {
                this.chosen = true;
                map.setZoom(18);
                map.panTo({ lat, lng });
            },

            goToMe() {
                this.find((lat, lng) => this.goTo(lat, lng));
            },

            search() {
                const q = this.$refs.search.value.trim();
                if (q.length < 3 || !map) {
                    return;
                }
                this.notFound = false;
                geocoder.geocode({ address: q, bounds: map.getBounds(), componentRestrictions: { country: this.$root.dataset.region } })
                    .then(({ results }) => {
                        const spot = results?.[0]?.geometry?.location;
                        spot ? this.goTo(spot.lat(), spot.lng()) : (this.notFound = true);
                    })
                    .catch(() => { this.notFound = true; });
            },

            useThis() {
                const c = map.getCenter();
                this.keep(c.lat(), c.lng());
                this.$refs.sheet.close();
            },

            closed() {
                run++;
                this.busy = false;
                this.err = '';
            },
        };
    });
});
