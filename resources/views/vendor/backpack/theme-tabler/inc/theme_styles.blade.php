{{--
    DEC-067 / lite edition (DEC-120): render-blocking theme bootstrap. Always the light colour mode (no switch, no
    Appearance panel) and the site density from Settings (to-do U3, App\Support\UiDensity).
--}}
<script>
(function () {
    var root = document.documentElement;
    var XL = window.XL = window.XL || {};
    XL.densityDefaults = @json(\App\Support\UiDensity::defaults());
    root.setAttribute('data-bs-theme', 'light');
    ['text', 'space'].forEach(function (key) { root.setAttribute('data-xl-' + key, XL.densityDefaults[key]); });
})();
</script>

@basset('https://cdn.jsdelivr.net/npm/@tabler/core@1.4.0/dist/css/tabler.min.css', true, ['integrity' => 'sha256-fvdQvRBUamldCxJ2etgEi9jz7F3n2u+xBn+dDao9HJo=', 'crossorigin' => 'anonymous'])
@basset('https://cdn.jsdelivr.net/npm/@tabler/core@1.4.0/dist/css/tabler-themes.min.css', true, ['integrity' => 'sha256-ynp4dAgQ+boRy4UONOoEXmBVQw8LZJ1vxhbqyru4dEU=', 'crossorigin' => 'anonymous'])
@basset(base_path('vendor/backpack/theme-tabler/resources/assets/css/style.css'))
@basset(base_path('vendor/backpack/theme-tabler/resources/assets/css/color-adjustments.css'))
<link rel="stylesheet" href="{{ asset('css/xl-theme.css') }}?v={{ @filemtime(public_path('css/xl-theme.css')) }}">
