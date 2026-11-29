/**
 * GH customer address location picker — Leaflet/OSM, paste Maps link, browser GPS.
 * Map tiles load only after the user opens the map panel (lazy).
 */
import 'leaflet/dist/leaflet.css';
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png';
import markerIcon from 'leaflet/dist/images/marker-icon.png';
import markerShadow from 'leaflet/dist/images/marker-shadow.png';

const pickers = () => document.querySelectorAll('[data-gh-location-picker]');

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

const parseI18n = (root) => {
    try {
        return JSON.parse(root.dataset.i18n || '{}');
    } catch (e) {
        return {};
    }
};

const formatCoord = (n) => {
    const v = Number(n);
    if (! Number.isFinite(v)) {
        return '';
    }

    return v.toFixed(7);
};

const initPicker = async (root) => {
    if (root.dataset.ghLocReady === '1') {
        return;
    }
    root.dataset.ghLocReady = '1';

    const i18n = parseI18n(root);
    const latInput = root.querySelector('[data-gh-loc-lat]');
    const lngInput = root.querySelector('[data-gh-loc-lng]');
    const statusEl = root.querySelector('[data-gh-loc-status]');
    const errorEl = root.querySelector('[data-gh-loc-error]');
    const badgeEl = root.querySelector('[data-gh-loc-badge]');
    const pasteInput = root.querySelector('[data-gh-loc-paste]');
    const pasteBtn = root.querySelector('[data-gh-loc-paste-btn]');
    const gpsBtn = root.querySelector('[data-gh-loc-gps]');
    const clearBtn = root.querySelector('[data-gh-loc-clear]');
    const toggleBtn = root.querySelector('[data-gh-loc-toggle-map]');
    const toggleLabel = root.querySelector('[data-gh-loc-toggle-label]');
    const mapWrap = root.querySelector('[data-gh-loc-map-wrap]');
    const mapEl = root.querySelector('[data-gh-loc-map]');

    let L = null;
    let map = null;
    let marker = null;
    let mapOpen = false;

    const setError = (msg) => {
        if (! errorEl) {
            return;
        }
        errorEl.textContent = msg || '';
        errorEl.classList.toggle('d-none', ! msg);
    };

    const syncStatus = () => {
        const lat = latInput?.value || '';
        const lng = lngInput?.value || '';
        const has = lat !== '' && lng !== '';
        if (statusEl) {
            statusEl.innerHTML = has
                ? `<span class="hp-value num-ltr">${i18n.coords || ''}: ${lat}, ${lng}</span>`
                : `<span class="text-body-secondary">${i18n.no_selection || ''}</span>`;
        }
        if (badgeEl) {
            badgeEl.textContent = has ? (i18n.saved || '') : (i18n.missing || '');
            badgeEl.classList.toggle('text-bg-success', has);
            badgeEl.classList.toggle('text-bg-secondary', ! has);
        }
        if (clearBtn) {
            clearBtn.disabled = ! has;
        }
    };

    const setCoords = (lat, lng, { pan = true } = {}) => {
        const la = formatCoord(lat);
        const ln = formatCoord(lng);
        if (! la || ! ln) {
            return;
        }
        if (latInput) {
            latInput.value = la;
        }
        if (lngInput) {
            lngInput.value = ln;
        }
        setError('');
        syncStatus();
        if (marker && map) {
            marker.setLatLng([Number(la), Number(ln)]);
            if (pan) {
                map.setView([Number(la), Number(ln)], Number(root.dataset.selectedZoom || 16));
            }
        }
    };

    const clearCoords = () => {
        if (latInput) {
            latInput.value = '';
        }
        if (lngInput) {
            lngInput.value = '';
        }
        if (marker && map) {
            map.removeLayer(marker);
            marker = null;
        }
        syncStatus();
        setError('');
    };

    const ensureMap = async () => {
        if (map || ! mapEl) {
            return;
        }
        try {
            L = (await import('leaflet')).default;
            delete L.Icon.Default.prototype._getIconUrl;
            L.Icon.Default.mergeOptions({
                iconRetinaUrl: markerIcon2x,
                iconUrl: markerIcon,
                shadowUrl: markerShadow,
            });

            const defaultLat = Number(root.dataset.defaultLat || 24.4539);
            const defaultLng = Number(root.dataset.defaultLng || 54.3773);
            const defaultZoom = Number(root.dataset.defaultZoom || 7);
            const startLat = latInput?.value ? Number(latInput.value) : defaultLat;
            const startLng = lngInput?.value ? Number(lngInput.value) : defaultLng;
            const startZoom = latInput?.value ? Number(root.dataset.selectedZoom || 16) : defaultZoom;

            map = L.map(mapEl, { scrollWheelZoom: false }).setView([startLat, startLng], startZoom);
            L.tileLayer(root.dataset.tileUrl || 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: root.dataset.tileAttribution || '',
                maxZoom: Number(root.dataset.tileMaxZoom || 19),
            }).addTo(map);

            if (latInput?.value && lngInput?.value) {
                marker = L.marker([Number(latInput.value), Number(lngInput.value)], { draggable: true }).addTo(map);
                marker.on('dragend', () => {
                    const p = marker.getLatLng();
                    setCoords(p.lat, p.lng, { pan: false });
                });
            }

            map.on('click', (e) => {
                if (! marker) {
                    marker = L.marker(e.latlng, { draggable: true }).addTo(map);
                    marker.on('dragend', () => {
                        const p = marker.getLatLng();
                        setCoords(p.lat, p.lng, { pan: false });
                    });
                } else {
                    marker.setLatLng(e.latlng);
                }
                setCoords(e.latlng.lat, e.latlng.lng, { pan: false });
            });

            // Fix layout when shown inside Bootstrap modals.
            setTimeout(() => map.invalidateSize(), 50);
        } catch (err) {
            setError(i18n.map_unavailable || '');
        }
    };

    toggleBtn?.addEventListener('click', async () => {
        mapOpen = ! mapOpen;
        mapWrap?.classList.toggle('d-none', ! mapOpen);
        if (toggleLabel) {
            toggleLabel.textContent = mapOpen ? (i18n.hide_map || '') : (i18n.show_map || '');
        }
        if (mapOpen) {
            await ensureMap();
            map?.invalidateSize();
        }
    });

    clearBtn?.addEventListener('click', () => clearCoords());

    gpsBtn?.addEventListener('click', () => {
        setError('');
        if (! navigator.geolocation) {
            setError(i18n.gps_unavailable || '');

            return;
        }
        navigator.geolocation.getCurrentPosition(
            async (pos) => {
                await ensureMap();
                if (mapWrap?.classList.contains('d-none')) {
                    mapOpen = true;
                    mapWrap.classList.remove('d-none');
                    if (toggleLabel) {
                        toggleLabel.textContent = i18n.hide_map || '';
                    }
                }
                if (! marker && map && L) {
                    marker = L.marker([pos.coords.latitude, pos.coords.longitude], { draggable: true }).addTo(map);
                    marker.on('dragend', () => {
                        const p = marker.getLatLng();
                        setCoords(p.lat, p.lng, { pan: false });
                    });
                }
                setCoords(pos.coords.latitude, pos.coords.longitude);
                map?.invalidateSize();
            },
            (err) => {
                if (err?.code === 1) {
                    setError(i18n.gps_denied || '');
                } else if (err?.code === 3) {
                    setError(i18n.gps_timeout || '');
                } else {
                    setError(i18n.gps_unavailable || '');
                }
            },
            { enableHighAccuracy: true, timeout: 12000, maximumAge: 0 },
        );
    });

    pasteBtn?.addEventListener('click', async () => {
        const url = (pasteInput?.value || '').trim();
        if (! url) {
            return;
        }
        setError('');
        pasteBtn.disabled = true;
        try {
            const res = await fetch(root.dataset.resolveUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrf(),
                },
                credentials: 'same-origin',
                body: JSON.stringify({ maps_url: url }),
            });
            const payload = await res.json().catch(() => ({}));
            if (! res.ok) {
                const first = payload?.errors
                    ? Object.values(payload.errors).flat()[0]
                    : (payload?.message || i18n.link_failed || '');
                throw new Error(first || i18n.link_failed || '');
            }
            await ensureMap();
            if (mapWrap?.classList.contains('d-none')) {
                mapOpen = true;
                mapWrap.classList.remove('d-none');
                if (toggleLabel) {
                    toggleLabel.textContent = i18n.hide_map || '';
                }
            }
            if (! marker && map && L) {
                marker = L.marker([Number(payload.latitude), Number(payload.longitude)], { draggable: true }).addTo(map);
                marker.on('dragend', () => {
                    const p = marker.getLatLng();
                    setCoords(p.lat, p.lng, { pan: false });
                });
            }
            setCoords(payload.latitude, payload.longitude);
            map?.invalidateSize();
        } catch (err) {
            setError(err?.message || i18n.link_failed || '');
        } finally {
            pasteBtn.disabled = false;
        }
    });

    // Auto-open map when editing an address that already has coords.
    if (latInput?.value && lngInput?.value) {
        // Keep closed by default for density; marker loads when opened.
        syncStatus();
    } else {
        syncStatus();
    }

    // When a Bootstrap modal containing this picker is shown, invalidate size if open.
    root.closest('.modal')?.addEventListener('shown.bs.modal', () => {
        if (mapOpen) {
            map?.invalidateSize();
        }
    });
};

export const initGhLocationPickers = () => {
    pickers().forEach((root) => {
        initPicker(root);
    });
};

document.addEventListener('DOMContentLoaded', initGhLocationPickers);
document.addEventListener('shown.bs.modal', (e) => {
    e.target?.querySelectorAll?.('[data-gh-location-picker]')?.forEach((root) => {
        initPicker(root);
    });
});

export default initGhLocationPickers;
