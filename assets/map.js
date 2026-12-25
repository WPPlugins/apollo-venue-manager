(() => {
    'use strict';
    const selector = 'button.avm-load-map';
    const loaded = new Map();
    const maps = new WeakMap();
    const consent = button => {
        try {
            if (typeof window.avmMapConsent === 'function') return window.avmMapConsent(button.dataset.provider) === true;
            return typeof window.wp_has_consent === 'function' && window.wp_has_consent('marketing') === true;
        } catch (_) { return false; }
    };
    function load(button, manual) {
        if (!button.isConnected || (!manual && !consent(button))) return;
        if (button.dataset.provider === 'leaflet') {
            if (!window.L) return;
            if (!consent(button) && (typeof window.avmMapConsent === 'function' || typeof window.wp_has_consent === 'function')) return;
            let config;
            try { config = JSON.parse(button.dataset.config); } catch (_) { return; }
            const surface = document.createElement('div');
            surface.style.cssText = 'width:100%;height:var(--avm-map-height,400px);border-radius:var(--avm-map-radius,8px);border:var(--avm-map-border-width,0px) solid var(--avm-map-border-color,transparent);box-sizing:border-box';
            surface.tabIndex = 0;
            surface.setAttribute('aria-label', config.title);
            const notice = button.closest('.avm-map')?.querySelector('.avm-map-notice');
            button.replaceWith(surface);
            let map;
            try {
                map = L.map(surface,{scrollWheelZoom:config.scrollZoom === true}).setView([config.lat, config.lng], config.zoom);
                const tiles = L.tileLayer('https://maps.geoapify.com/v1/tile/osm-bright/{z}/{x}/{y}.png?apiKey=' + encodeURIComponent(config.key), {maxZoom:19, attribution:'© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors · <a href="https://www.geoapify.com/">Geoapify</a>'}).addTo(map);
                let failures = 0;
                tiles.on('tileerror', () => { if (++failures === 3 && notice) { notice.textContent = config.failureLabel; notice.hidden = false; } });
                tiles.on('tileload', () => { failures = 0; if (notice) notice.hidden = true; });
                if (config.fullscreen && surface.requestFullscreen && document.fullscreenEnabled) {
                    const control = L.control({position:'topright'});
                    control.onAdd = () => {
                        const button = document.createElement('button');
                        button.type = 'button'; button.textContent = '⛶'; button.title = config.fullscreenLabel; button.setAttribute('aria-label',config.fullscreenLabel);
                        L.DomEvent.disableClickPropagation(button);
                        button.addEventListener('click', () => { const action = document.fullscreenElement === surface ? document.exitFullscreen() : surface.requestFullscreen(); action.catch(() => {}); });
                        return button;
                    };
                    control.addTo(map);
                    surface.addEventListener('fullscreenchange', () => map.invalidateSize());
                }
                const icon = L.divIcon({className:'avm-leaflet-marker',html:config.marker,iconSize:[config.size,config.size],iconAnchor:[config.size/2,config.size/2]});
                const title = document.createElement('div');
                const heading = document.createElement('strong');
                heading.textContent = config.title;
                title.append(heading);
                if (config.address) { const address = document.createElement('p'); address.textContent = config.address; address.style.whiteSpace = 'pre-line'; title.append(address); }
                if (config.url) { const url = new URL(config.url, location.href); if (url.origin === location.origin && /^https?:$/.test(url.protocol)) { const link = document.createElement('a'); link.href = url.href; link.textContent = config.linkLabel; title.append(link); } }
                if (config.directions) { const link = document.createElement('a'); link.href = config.directions; link.textContent = config.directionsLabel; const p = document.createElement('p'); p.append(link); title.append(p); }
                L.marker([config.lat,config.lng],{icon,title:config.title}).addTo(map).bindPopup(title);
                maps.set(surface,map);
                loaded.set(surface,button);
                if (notice) notice.hidden = true;
                if (manual) surface.focus();
            } catch (_) {
                if (map) map.remove();
                surface.replaceWith(button);
            }
            return;
        }
        const frame = document.createElement('iframe');
        frame.title = button.dataset.title;
        frame.width = '600';
        frame.height = '350';
        frame.style.cssText = 'width:100%;max-width:100%;border:0';
        frame.referrerPolicy = 'strict-origin-when-cross-origin';
        frame.loading = button.dataset.mode === 'immediate' ? 'eager' : 'lazy';
        frame.src = button.dataset.src;
        const wrapper = button.closest('.avm-map');
        const notice = wrapper && wrapper.querySelector('.avm-map-notice');
        button.replaceWith(frame);
        if (notice) notice.hidden = true;
        loaded.set(frame, button);
        if (manual) frame.focus();
    }
    const observer = typeof IntersectionObserver === 'function' ? new IntersectionObserver(entries => {
        entries.forEach(entry => {
            if (entry.isIntersecting && consent(entry.target)) {
                observer.unobserve(entry.target);
                load(entry.target, false);
            }
        });
    }, {rootMargin: '200px'}) : null;
    function scan() {
        document.querySelectorAll(selector).forEach(button => {
            if (!consent(button)) return;
            if (button.dataset.mode === 'immediate') load(button, false);
            if (button.dataset.mode === 'lazy' && observer) {
                observer.unobserve(button);
                observer.observe(button);
            }
        });
    }
    document.addEventListener('click', event => {
        const button = event.target.closest(selector);
        if (button) load(button, true);
    });
    function consentChanged() {
        loaded.forEach((button, frame) => {
            if (!frame.isConnected) {
                maps.get(frame)?.remove();
                loaded.delete(frame);
            } else if (!consent(button)) {
                const focused = document.activeElement === frame;
                const wrapper = frame.closest('.avm-map');
                const notice = wrapper && wrapper.querySelector('.avm-map-notice');
                maps.get(frame)?.remove();
                frame.replaceWith(button);
                if (notice) notice.hidden = false;
                loaded.delete(frame);
                if (focused) button.focus();
            }
        });
        scan();
    }
    document.addEventListener('avm:consent-changed', consentChanged);
    document.addEventListener('wp_listen_for_consent_change', consentChanged);
    document.addEventListener('wp_consent_type_defined', consentChanged);
    window.addEventListener('load', scan);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', scan);
    else scan();
})();
