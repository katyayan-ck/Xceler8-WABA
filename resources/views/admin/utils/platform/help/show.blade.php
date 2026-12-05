@extends(backpack_view('blank'))

@section('title', $title)

{{-- One help article as a page (DEC-094, W16b); `$html` is CommonMark output with raw HTML escaped (HelpService). --}}
@section('content')
<div class="container-xl">
    <x-ui.page-header class="d-print-none" :title="$article['title']" :pretitle="__('utils.help.centre')" :pretitle-url="route('utils.help.index')" />
    @if ($article['updated'])
        <p class="text-body-secondary small mb-3">{{ __('utils.help.updated', ['date' => site_date($article['updated'])]) }}</p>
    @endif
    <div class="card">
        <div class="card-body xl-help-article">{!! $html !!}</div>
    </div>
</div>
@endsection
