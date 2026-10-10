{{-- A reporting tree with a Chart / List switch (CSS only, no script): Chart = top-down org chart, branches side by
     side (scrolls sideways when wide); List = compact outline. $id must be unique on the page. --}}
<div class="xl-people-view">
    <div class="btn-group btn-group-sm mb-2" role="group" aria-label="Tree view">
        <input type="radio" class="btn-check xl-view-chart" name="{{ $id }}-view" id="{{ $id }}-chart" checked>
        <label class="btn btn-outline-secondary" for="{{ $id }}-chart"><i class="la la-sitemap me-1"></i>Chart</label>
        <input type="radio" class="btn-check xl-view-list" name="{{ $id }}-view" id="{{ $id }}-list">
        <label class="btn btn-outline-secondary" for="{{ $id }}-list"><i class="la la-list me-1"></i>List</label>
    </div>
    <div class="xl-people-scroll">
        @include('admin.account.partials.people-tree', ['nodes' => $nodes, 'depth' => 0, 'openDepth' => $openDepth ?? 1])
    </div>
</div>
