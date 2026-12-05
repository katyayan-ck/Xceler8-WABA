{{--
    Leaflet, the one pinned map library (DEC-141, owner approved 11-10; versions in config('platform.cdn.leaflet_*')).
    Tiles come from OpenStreetMap. Style markers with theme tokens (XL.theme.token) — no marker images.
    <x-ui.leaflet-assets />
--}}
<link rel="stylesheet" href="{{ config('platform.cdn.leaflet_css', 'https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css') }}">
<script src="{{ config('platform.cdn.leaflet_js', 'https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js') }}"></script>
