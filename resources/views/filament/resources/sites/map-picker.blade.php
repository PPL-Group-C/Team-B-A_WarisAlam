{{-- PBI-08: click the map or drag the pin to fill latitude and longitude. Without internet the two fields still work. --}}
<div wire:ignore>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>

    <p style="margin-bottom: 8px; font-size: 14px;">Klik peta atau geser pin untuk mengisi koordinat.</p>
    <div id="site-map-picker" style="height: 340px; border-radius: 12px; position: relative; z-index: 0;"
         x-data="{
            init() {
                if (! window.L) return;

                const map = L.map(this.$el);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 18,
                    attribution: '&copy; <a href=&quot;https://www.openstreetmap.org/copyright&quot;>OpenStreetMap</a>',
                }).addTo(map);

                let pin = null;
                const pick = ({ lat, lng }) => {
                    this.$wire.data.latitude = lat.toFixed(6);
                    this.$wire.data.longitude = lng.toFixed(6);
                };
                const point = () => {
                    const { latitude, longitude } = this.$wire.data;
                    const lat = parseFloat(latitude), lng = parseFloat(longitude);

                    return Math.abs(lat) <= 90 && Math.abs(lng) <= 180 ? [lat, lng] : null;
                };
                const draw = () => {
                    if (! point()) return;
                    if (pin) return pin.setLatLng(point());
                    pin = L.marker(point(), { draggable: true }).addTo(map).on('dragend', () => pick(pin.getLatLng()));
                };

                map.setView(point() ?? [-2.5, 118], point() ? 13 : 4);
                map.on('click', (event) => pick(event.latlng.wrap()));
                draw();
                this.$watch('$wire.data.latitude', draw);
                this.$watch('$wire.data.longitude', draw);
            },
         }"></div>
</div>
