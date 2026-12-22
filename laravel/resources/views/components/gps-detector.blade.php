@props([
    'latId' => 'lat',
    'lngId' => 'lng',
    'statusId' => 'gps-status',
    'locationId' => null,
    'allowManual' => false,
    'defaultOfficeLat' => -8.583333,
    'defaultOfficeLng' => 116.116667,
    'defaultOfficeName' => 'Kantor Yayasan Harpa'
])

<div class="bg-slate-50 border border-slate-200 rounded-2xl p-3.5 space-y-2 text-left">
    <div class="flex items-center justify-between gap-2 flex-wrap">
        <div id="{{ $statusId }}" class="text-xs font-bold text-slate-600 uppercase tracking-wider flex items-center gap-1.5">
            <i class="fa-solid fa-location-crosshairs text-amber-700" aria-hidden="true"></i>
            <span>Mencari titik lokasi &amp; koordinat GPS...</span>
        </div>
        <div class="flex items-center gap-1.5 shrink-0">
            <button type="button" onclick="window.runGpsDetection_{{ str_replace('-', '_', $statusId) }}()" 
                    class="min-h-[36px] px-3 py-1.5 bg-white hover:bg-slate-100 text-slate-700 rounded-lg text-[11px] font-black uppercase tracking-wider border border-slate-300 shadow-xs transition-colors flex items-center gap-1.5 cursor-pointer">
                <i class="fa-solid fa-arrows-rotate text-[10px]" aria-hidden="true"></i> Deteksi Ulang
            </button>
            @if($allowManual)
            <button type="button" onclick="window.setOfficeLocation_{{ str_replace('-', '_', $statusId) }}()" 
                    class="min-h-[36px] px-3 py-1.5 bg-primary-50 hover:bg-primary-100 text-primary-700 rounded-lg text-[11px] font-black uppercase tracking-wider border border-primary-200 shadow-xs transition-colors flex items-center gap-1.5 cursor-pointer">
                <i class="fa-solid fa-building text-[10px]" aria-hidden="true"></i> Lokasi Kantor
            </button>
            @else
            <span class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-slate-100 border border-slate-200 text-[10px] font-bold text-slate-600 uppercase tracking-wider">
                <i class="fa-solid fa-lock text-[10px] text-[#063f5c]" aria-hidden="true"></i> GPS Terkunci
            </span>
            @endif
        </div>
    </div>

    @if($allowManual)
    <!-- Manual coordinate toggle -->
    <details class="text-xs text-slate-600 group">
        <summary class="cursor-pointer hover:text-slate-900 transition-colors uppercase font-bold tracking-wider select-none flex items-center gap-1.5 py-1">
            <i class="fa-solid fa-sliders text-[10px]" aria-hidden="true"></i> Input / Edit Koordinat Manual
        </summary>
        <div class="mt-2 grid grid-cols-2 gap-2 pt-2 border-t border-slate-200">
            <div>
                <label for="manual_lat_{{ str_replace('-', '_', $statusId) }}" class="block text-[11px] font-bold text-slate-600 uppercase tracking-widest mb-1">Latitude</label>
                <input type="text" id="manual_lat_{{ str_replace('-', '_', $statusId) }}" placeholder="-8.583333"
                       onchange="window.syncManualCoords_{{ str_replace('-', '_', $statusId) }}()"
                       class="w-full min-h-[38px] bg-white border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs font-mono font-bold text-slate-700 outline-none focus:border-primary-600">
            </div>
            <div>
                <label for="manual_lng_{{ str_replace('-', '_', $statusId) }}" class="block text-[11px] font-bold text-slate-600 uppercase tracking-widest mb-1">Longitude</label>
                <input type="text" id="manual_lng_{{ str_replace('-', '_', $statusId) }}" placeholder="116.116667"
                       onchange="window.syncManualCoords_{{ str_replace('-', '_', $statusId) }}()"
                       class="w-full min-h-[38px] bg-white border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs font-mono font-bold text-slate-700 outline-none focus:border-primary-600">
            </div>
        </div>
    </details>
    @endif
</div>

<script>
(function() {
    const fnSuffix = "{{ str_replace('-', '_', $statusId) }}";
    const statusEl = document.getElementById("{{ $statusId }}");
    const latInput = document.getElementById("{{ $latId }}");
    const lngInput = document.getElementById("{{ $lngId }}");
    const locationInput = "{{ $locationId }}" ? document.getElementById("{{ $locationId }}") : null;
    const manualLat = document.getElementById("manual_lat_" + fnSuffix);
    const manualLng = document.getElementById("manual_lng_" + fnSuffix);

    const allowManual = {{ $allowManual ? 'true' : 'false' }};
    const defaultLat = {{ $defaultOfficeLat }};
    const defaultLng = {{ $defaultOfficeLng }};
    const defaultName = "{{ $defaultOfficeName }}";

    function showGpsRequiredError() {
        if (latInput) latInput.value = '';
        if (lngInput) lngInput.value = '';
        if (statusEl) {
            statusEl.innerHTML = `<span class="text-rose-700 flex items-center gap-1.5">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <span>GPS perangkat tidak terdeteksi. Aktifkan izin lokasi di browser lalu klik Deteksi Ulang.</span>
            </span>`;
        }
    }

    /**
     * Reverse Geocoding via Nominatim (OpenStreetMap), gratis tanpa API key.
     * Mengembalikan nama lokasi yang ringkas dan mudah dibaca.
     */
    async function reverseGeocode(lat, lng) {
        try {
            const url = `https://nominatim.openstreetmap.org/reverse?lat=${lat}&lon=${lng}&format=json&addressdetails=1&accept-language=id`;
            const res = await fetch(url, {
                headers: { 'Accept': 'application/json' },
                cache: 'no-store'
            });
            if (!res.ok) return null;
            const data = await res.json();
            if (!data || !data.address) return null;

            const a = data.address;
            // Susun nama lokasi yang ringkas: kelurahan/desa, kecamatan, kota/kabupaten
            const parts = [];
            const kelurahan = a.suburb || a.village || a.hamlet || a.neighbourhood || a.quarter || null;
            const kecamatan = a.city_district || a.district || a.subdistrict || null;
            const kota = a.city || a.town || a.county || a.state_district || a.state || null;

            if (kelurahan) parts.push(kelurahan);
            if (kecamatan && kecamatan !== kelurahan) parts.push(kecamatan);
            if (kota && kota !== kecamatan) parts.push(kota);

            return parts.length > 0 ? parts.join(', ') : (data.display_name ? data.display_name.split(',').slice(0, 3).join(',').trim() : null);
        } catch (e) {
            return null;
        }
    }

    /**
     * Update semua field koordinat dan tampilkan nama lokasi jika berhasil di-reverse geocode.
     */
    async function updateFields(lat, lng, sourceLabel, badgeClass = 'text-emerald-700', skipGeocode = false) {
        if (latInput) latInput.value = lat;
        if (lngInput) lngInput.value = lng;
        if (manualLat) manualLat.value = Number(lat).toFixed(6);
        if (manualLng) manualLng.value = Number(lng).toFixed(6);

        // Also update any paired distribution inputs if present
        const distLat = document.getElementById('dist_lat');
        const distLng = document.getElementById('dist_lng');
        if (distLat) distLat.value = lat;
        if (distLng) distLng.value = lng;

        // Tampilkan loading reverse geocode
        if (statusEl && !skipGeocode) {
            statusEl.innerHTML = `<span class="${badgeClass} flex items-center gap-1.5">
                <i class="fa-solid fa-location-dot"></i>
                <span>${sourceLabel}: <b class="font-mono">${Number(lat).toFixed(5)}, ${Number(lng).toFixed(5)}</b>
                <span class="text-slate-600 font-medium ml-1">· mencari nama lokasi...</span></span>
            </span>`;
        } else if (statusEl && skipGeocode) {
            statusEl.innerHTML = `<span class="${badgeClass} flex items-center gap-1.5">
                <i class="fa-solid fa-location-dot"></i>
                <span>${sourceLabel}</span>
            </span>`;
        }

        if (!skipGeocode) {
            // Jalankan reverse geocoding di background
            const locationName = await reverseGeocode(lat, lng);

            if (statusEl) {
                if (locationName) {
                    statusEl.innerHTML = `<span class="${badgeClass} flex items-center gap-1.5">
                        <i class="fa-solid fa-location-dot"></i>
                        <span>${sourceLabel}: <b>${locationName}</b></span>
                    </span>`;
                    // Isi field lokasi jika belum terisi
                    if (locationInput && !locationInput.value) {
                        locationInput.value = locationName;
                    }
                } else {
                    // Fallback ke koordinat jika geocoding gagal
                    statusEl.innerHTML = `<span class="${badgeClass} flex items-center gap-1.5">
                        <i class="fa-solid fa-location-dot"></i>
                        <span>${sourceLabel}: <b class="font-mono">${Number(lat).toFixed(5)}, ${Number(lng).toFixed(5)}</b></span>
                    </span>`;
                }
            }
        }
    }

    window["syncManualCoords_" + fnSuffix] = function() {
        if (!allowManual || !manualLat || !manualLng) return;
        const lat = parseFloat(manualLat.value);
        const lng = parseFloat(manualLng.value);
        if (!isNaN(lat) && !isNaN(lng)) {
            updateFields(lat, lng, 'Manual', 'text-blue-600');
        }
    };

    window["setOfficeLocation_" + fnSuffix] = function() {
        if (!allowManual) return;
        updateFields(defaultLat, defaultLng, defaultName, 'text-primary-700', true);
        if (locationInput && !locationInput.value) {
            locationInput.value = defaultName;
        }
    };

    async function tryIpGeolocation() {
        try {
            if (statusEl) {
                statusEl.innerHTML = `<span class="text-amber-800 flex items-center gap-1.5">
                    <i class="fa-solid fa-network-wired" aria-hidden="true"></i>
                    <span>Mencoba deteksi lokasi via IP Jaringan...</span>
                </span>`;
            }
            // First provider
            const res = await fetch('https://ipapi.co/json/', { cache: 'no-store' });
            if (!res.ok) throw new Error('ipapi failed');
            const data = await res.json();
            if (data.latitude && data.longitude) {
                const city = data.city || data.region || 'Jaringan';
                await updateFields(data.latitude, data.longitude, `Lokasi Jaringan`, 'text-blue-600');
                if (locationInput && !locationInput.value) {
                    locationInput.value = `${city}, ${data.country_name || 'Indonesia'}`;
                }
                return true;
            }
        } catch (e) {
            // Second provider fallback
            try {
                const res2 = await fetch('https://freeipapi.com/api/json', { cache: 'no-store' });
                if (res2.ok) {
                    const data2 = await res2.json();
                    if (data2.latitude && data2.longitude) {
                        await updateFields(data2.latitude, data2.longitude, `Lokasi Jaringan`, 'text-blue-600');
                        if (locationInput && !locationInput.value) {
                            locationInput.value = `${data2.cityName || ''}`;
                        }
                        return true;
                    }
                }
            } catch (err2) {
                // Ignore
            }
        }
        return false;
    }

    window["runGpsDetection_" + fnSuffix] = function() {
        if (statusEl) {
            statusEl.innerHTML = `<span class="text-amber-800 flex items-center gap-1.5">
                <i class="fa-solid fa-location-crosshairs" aria-hidden="true"></i>
                <span>Mendeteksi lokasi GPS perangkat...</span>
            </span>`;
        }

        // Check if browser has geolocation and is secure or localhost
        if (navigator.geolocation) {
            // Try high accuracy with short timeout
            navigator.geolocation.getCurrentPosition(
                async function(pos) {
                    const lat = pos.coords.latitude;
                    const lng = pos.coords.longitude;
                    const acc = pos.coords.accuracy ? ` (±${Math.round(pos.coords.accuracy)}m)` : '';
                    await updateFields(lat, lng, `GPS${acc}`, 'text-emerald-700');
                },
                function(err) {
                    // Try low accuracy fallback
                    navigator.geolocation.getCurrentPosition(
                        async function(posLow) {
                            const lat = posLow.coords.latitude;
                            const lng = posLow.coords.longitude;
                            await updateFields(lat, lng, 'GPS Wi-Fi', 'text-emerald-700');
                        },
                        async function(errLow) {
                            // High & Low failed, fallback to IP Geolocation
                            const ipSuccess = await tryIpGeolocation();
                            if (!ipSuccess) {
                                if (allowManual) {
                                    window["setOfficeLocation_" + fnSuffix]();
                                } else {
                                    showGpsRequiredError();
                                }
                            }
                        },
                        { enableHighAccuracy: false, timeout: 6000, maximumAge: 60000 }
                    );
                },
                { enableHighAccuracy: true, timeout: 5000, maximumAge: 30000 }
            );
        } else {
            // Geolocation unsupported, fallback to IP
            tryIpGeolocation().then(success => {
                if (!success) {
                    if (allowManual) {
                        window["setOfficeLocation_" + fnSuffix]();
                    } else {
                        showGpsRequiredError();
                    }
                }
            });
        }
    };

    // Auto-run on page load
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', window["runGpsDetection_" + fnSuffix]);
    } else {
        window["runGpsDetection_" + fnSuffix]();
    }
})();
</script>
