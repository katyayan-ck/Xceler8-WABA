{{--
    AG Grid community, the one pinned build every grid uses (to-do 1.11; version in config('platform.cdn.ag_grid')).
    The global createGrid hook in header_metas themes and sizes every grid (DEC-067, AG-Grid columns rule).
    <x-ui.ag-grid-script />
--}}
{{-- the fallback keeps grids working while an old cached config (without `platform.cdn`) is still in place --}}
<script src="{{ config('platform.cdn.ag_grid', 'https://cdn.jsdelivr.net/npm/ag-grid-community@36.2.0/dist/ag-grid-community.min.js') }}"></script>
