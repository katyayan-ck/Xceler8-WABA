@extends(backpack_view('blank'))

@section('title', $title)

@section('content')
<div class="container-fluid">
    <x-ui.page-header :title="$title" pretitle="Utilities · Approvals" :pretitle-url="route('utils.approvals.index')" />
    <div class="row g-3">
        <div class="col-lg-8">
            <x-approval.panel :request="$approval" />
        </div>
        <div class="col-lg-4">
            <x-chat.thread :model="$approval" title="Timeline" />
        </div>
    </div>
</div>
@endsection
