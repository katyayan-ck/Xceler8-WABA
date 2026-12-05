@extends(backpack_view('blank'))

@section('title', $title)

@push('after_styles')
    <link rel="stylesheet" href="{{ asset('css/pages/admin-utils-docs.css') }}?v={{ @filemtime(public_path('css/pages/admin-utils-docs.css')) }}">
@endpush

{{--
    My Docs — the file manager (DEC-223 / DEC-224, FRS 23 Open plan phase 1). Three panels: views + folder tree + packs,
    the folder / view contents (grid or list), and the details drawer. Everything below the shell is drawn by
    public/js/xl-docs.js from DocsManagerController's JSON; uploads use the shared drop-zone (<x-ui.upload>).
--}}
@section('content')
@php
    $views = ['all' => 'la-layer-group', 'recent' => 'la-clock', 'mine' => 'la-user', 'shared' => 'la-share-alt', 'sharedby' => 'la-paper-plane',
        'unfiled' => 'la-inbox', 'expiring' => 'la-hourglass-half', 'expired' => 'la-exclamation-circle'];
    $colours = ['blue', 'azure', 'indigo', 'purple', 'pink', 'red', 'orange', 'yellow', 'lime', 'green', 'teal', 'cyan'];
@endphp
<div class="container-fluid xl-docs" id="xl-docs">
    <x-ui.page-header :title="$title" :pretitle="__('utils.docs.pretitle')">
        <button type="button" class="btn btn-sm btn-outline-secondary d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#xl-docs-nav" aria-controls="xl-docs-nav">
            <i class="la la-folder me-1" aria-hidden="true"></i>{{ __('utils.docs.show_folders') }}
        </button>
        <button type="button" class="btn btn-sm btn-outline-primary" data-docs-act="new-folder">
            <i class="la la-folder-plus me-1" aria-hidden="true"></i>{{ __('utils.docs.new_folder') }}
        </button>
        @if ($canUpload)
            <button type="button" class="btn btn-sm btn-primary" data-docs-act="upload">
                <i class="la la-upload me-1" aria-hidden="true"></i>{{ __('utils.docs.upload') }}
            </button>
        @endif
    </x-ui.page-header>

    <div class="xl-docs-layout">
        {{-- left: smart views, folder tree, packs (a drawer below lg) --}}
        <aside class="offcanvas-lg offcanvas-start xl-docs-nav" id="xl-docs-nav" tabindex="-1" aria-labelledby="xl-docs-nav-title">
            <div class="offcanvas-header d-lg-none">
                <h3 class="offcanvas-title" id="xl-docs-nav-title">{{ __('utils.docs.folders') }}</h3>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#xl-docs-nav" aria-label="Close"></button>
            </div>
            <div class="offcanvas-body d-block p-0">
                <nav class="xl-docs-views" aria-label="{{ __('utils.docs.title') }}">
                    @foreach ($views as $view => $icon)
                        <button type="button" class="xl-docs-view" data-view="{{ $view }}">
                            <i class="la {{ $icon }}" aria-hidden="true"></i>
                            <span class="flex-fill text-truncate">{{ __('utils.docs.views.'.$view) }}</span>
                            <span class="badge bg-secondary-lt" data-count="{{ $view }}" hidden></span>
                        </button>
                    @endforeach
                </nav>
                <div class="xl-docs-section">{{ __('utils.docs.folders') }}</div>
                <div class="xl-docs-tree" id="xl-docs-tree" role="tree" aria-label="{{ __('utils.docs.folders') }}"></div>
                <div class="xl-docs-section">{{ __('utils.docs.packs') }}</div>
                <div class="xl-docs-packs" id="xl-docs-packs"></div>
            </div>
        </aside>

        {{-- centre: crumbs, filters, folders and files --}}
        <section class="card xl-docs-main">
            <div class="card-header xl-docs-toolbar">
                <nav aria-label="Breadcrumb" class="xl-docs-crumbs-wrap"><ol class="breadcrumb mb-0" id="xl-docs-crumbs"></ol></nav>
                <div class="xl-docs-context" id="xl-docs-context"></div>
                <div class="xl-docs-filters">
                    <label class="visually-hidden" for="xl-docs-q">{{ __('utils.docs.search') }}</label>
                    <input type="search" id="xl-docs-q" class="form-control form-control-sm" placeholder="{{ __('utils.docs.search') }}" autocomplete="off">
                    <label class="visually-hidden" for="xl-docs-type">{{ __('utils.fields.doc_type') }}</label>
                    <select id="xl-docs-type" class="form-select form-select-sm">
                        <option value="">{{ __('utils.docs.any_type') }}</option>
                        @foreach ($docTypes as $docType)
                            <option value="{{ $docType }}">{{ $docType }}</option>
                        @endforeach
                    </select>
                    <label class="visually-hidden" for="xl-docs-sort">{{ __('utils.docs.sort.newest') }}</label>
                    <select id="xl-docs-sort" class="form-select form-select-sm">
                        @foreach (__('utils.docs.sort') as $sort => $sortLabel)
                            <option value="{{ $sort }}">{{ $sortLabel }}</option>
                        @endforeach
                    </select>
                    <div class="btn-group btn-group-sm" role="group">
                        <button type="button" class="btn btn-outline-secondary" data-layout="grid" aria-label="{{ __('utils.docs.grid') }}"><i class="la la-th-large" aria-hidden="true"></i></button>
                        <button type="button" class="btn btn-outline-secondary" data-layout="list" aria-label="{{ __('utils.docs.list') }}"><i class="la la-list" aria-hidden="true"></i></button>
                    </div>
                </div>
            </div>
            <div class="card-body xl-docs-body" id="xl-docs-body">
                <div class="xl-docs-grid" id="xl-docs-folders"></div>
                <div class="xl-docs-grid" id="xl-docs-packcards"></div>
                <div id="xl-docs-sharedby" hidden></div>
                <div class="xl-docs-grid" id="xl-docs-items" aria-live="polite"></div>
                <div class="xl-docs-empty" id="xl-docs-empty" hidden>
                    <i class="la la-folder-open" aria-hidden="true"></i>
                    <div>{{ __('utils.docs.empty') }}</div>
                </div>
                <div class="text-center mt-3"><button type="button" class="btn btn-sm btn-outline-secondary" id="xl-docs-more" hidden>{{ __('utils.docs.load_more') }}</button></div>
                @if ($canUpload)
                    <div class="xl-docs-dropmask" id="xl-docs-dropmask" hidden><i class="la la-cloud-upload-alt" aria-hidden="true"></i>{{ __('utils.docs.drop_here') }}</div>
                @endif
            </div>
        </section>
    </div>

    {{-- selection bar --}}
    <div class="xl-docs-selbar" id="xl-docs-selbar" hidden role="region" aria-label="{{ __('utils.docs.selected', ['count' => '']) }}">
        <span class="fw-medium" id="xl-docs-selcount"></span>
        <div class="xl-docs-selbar-actions">
            <button type="button" class="btn btn-sm btn-outline-secondary" data-docs-act="select-all">{{ __('utils.docs.select_all') }}</button>
            <button type="button" class="btn btn-sm btn-outline-primary" data-docs-act="move"><i class="la la-folder-open me-1" aria-hidden="true"></i>{{ __('utils.docs.move_to') }}</button>
            <button type="button" class="btn btn-sm btn-outline-primary" data-docs-act="pack"><i class="la la-box me-1" aria-hidden="true"></i>{{ __('utils.docs.add_to_pack') }}</button>
            <button type="button" class="btn btn-sm btn-outline-purple" data-docs-act="share"><i class="la la-share-alt me-1" aria-hidden="true"></i>{{ __('utils.docs.share') }}</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-docs-act="zip"><i class="la la-file-archive me-1" aria-hidden="true"></i>{{ __('utils.docs.zip') }}</button>
            <button type="button" class="btn btn-sm btn-outline-danger" data-docs-act="delete"><i class="la la-trash-alt me-1" aria-hidden="true"></i>{{ __('utils.docs.delete') }}</button>
            <button type="button" class="btn btn-sm btn-ghost-secondary" data-docs-act="clear" aria-label="{{ __('utils.docs.clear') }}"><i class="la la-times" aria-hidden="true"></i></button>
        </div>
    </div>

    {{-- details drawer --}}
    <div class="offcanvas offcanvas-end xl-docs-details" tabindex="-1" id="xl-docs-details" aria-labelledby="xl-docs-details-title">
        <div class="offcanvas-header">
            <h3 class="offcanvas-title text-truncate" id="xl-docs-details-title">{{ __('utils.docs.details') }}</h3>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <div class="offcanvas-body">
            <div class="xl-docs-preview" id="xl-docs-preview"></div>
            <div class="d-flex flex-wrap gap-2 my-3" id="xl-docs-detail-actions">
                <a class="btn btn-sm btn-outline-secondary" id="xl-docs-open" target="_blank" rel="noopener"><i class="la la-external-link-alt me-1" aria-hidden="true"></i>{{ __('utils.docs.open') }}</a>
                <a class="btn btn-sm btn-outline-secondary" id="xl-docs-download"><i class="la la-download me-1" aria-hidden="true"></i>{{ __('utils.docs.download') }}</a>
                <button type="button" class="btn btn-sm btn-outline-purple" id="xl-docs-share-doc"><i class="la la-share-alt me-1" aria-hidden="true"></i>{{ __('utils.docs.share') }}</button>
                <span class="badge bg-secondary-lt align-self-center" id="xl-docs-d-level"></span>
            </div>
            <form id="xl-docs-detail-form" class="row g-2" novalidate>
                <input type="hidden" name="id">
                <div class="col-12">
                    <label class="form-label" for="xl-docs-d-title">{{ __('utils.fields.title') }}</label>
                    <input type="text" class="form-control form-control-sm" id="xl-docs-d-title" name="title" maxlength="250" required>
                </div>
                <div class="col-12">
                    <label class="form-label" for="xl-docs-d-type">{{ __('utils.fields.doc_type') }}</label>
                    <input type="text" class="form-control form-control-sm" id="xl-docs-d-type" name="doc_type" maxlength="100" list="xl-docs-types">
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="xl-docs-d-ref">{{ __('utils.fields.reference_no') }}</label>
                    <input type="text" class="form-control form-control-sm" id="xl-docs-d-ref" name="reference_no" maxlength="100">
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="xl-docs-d-issuer">{{ __('utils.fields.issuer') }}</label>
                    <input type="text" class="form-control form-control-sm" id="xl-docs-d-issuer" name="issuer" maxlength="150">
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="xl-docs-d-issue">{{ __('utils.fields.issue_date') }}</label>
                    <x-ui.date name="issue_date" id="xl-docs-d-issue" class="form-control form-control-sm" />
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="xl-docs-d-expiry">{{ __('utils.fields.expiry_date') }}</label>
                    <x-ui.date name="expiry_date" id="xl-docs-d-expiry" class="form-control form-control-sm" />
                </div>
                <div class="col-12">
                    <label class="form-label" for="xl-docs-d-notes">{{ __('utils.fields.description') }}</label>
                    <textarea class="form-control form-control-sm" id="xl-docs-d-notes" name="description" rows="2" maxlength="2000"></textarea>
                </div>
                <div class="col-12 small text-body-secondary" id="xl-docs-d-meta"></div>
                <div class="col-12 d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-primary" id="xl-docs-d-save">{{ __('utils.docs.save') }}</button>
                    <button type="button" class="btn btn-sm btn-outline-danger ms-auto" id="xl-docs-d-delete">{{ __('utils.docs.delete') }}</button>
                </div>
            </form>
        </div>
    </div>

    <datalist id="xl-docs-types">
        @foreach ($docTypes as $docType)
            <option value="{{ $docType }}"></option>
        @endforeach
    </datalist>

    {{-- upload dialog: folder, type and expiry entered at creation (DEC-224 #8), then the shared drop-zone --}}
    @if ($canUpload)
        <div class="modal fade" id="xl-docs-upload" tabindex="-1" aria-labelledby="xl-docs-upload-title" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h3 class="modal-title" id="xl-docs-upload-title">{{ __('utils.docs.upload') }}</h3>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label" for="xl-docs-u-folder">{{ __('utils.docs.upload_into') }}</label>
                                <select class="form-select form-select-sm" id="xl-docs-u-folder" data-folder-picker="file"></select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="xl-docs-u-type">{{ __('utils.fields.doc_type') }}</label>
                                <input type="text" class="form-control form-control-sm" id="xl-docs-u-type" maxlength="100" list="xl-docs-types">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="xl-docs-u-expiry">{{ __('utils.fields.expiry_date') }}</label>
                                <x-ui.date name="u_expiry_date" id="xl-docs-u-expiry" class="form-control form-control-sm" />
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="xl-docs-u-ref">{{ __('utils.fields.reference_no') }}</label>
                                <input type="text" class="form-control form-control-sm" id="xl-docs-u-ref" maxlength="100">
                            </div>
                            <div class="col-12 small text-body-secondary">{{ __('utils.docs.upload_hint') }}</div>
                        </div>
                        <x-ui.upload name="file" id="xl-docs-u-file" multiple :url="route('utils.docs.store')" :fields="['collection' => 'docs']" />
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- folder dialog: new / rename --}}
    <div class="modal fade" id="xl-docs-folder" tabindex="-1" aria-labelledby="xl-docs-folder-title" aria-hidden="true">
        <div class="modal-dialog modal-sm">
            <form class="modal-content" id="xl-docs-folder-form">
                <div class="modal-header">
                    <h3 class="modal-title" id="xl-docs-folder-title">{{ __('utils.docs.new_folder') }}</h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id">
                    <input type="hidden" name="parent_id">
                    <div class="mb-2">
                        <label class="form-label" for="xl-docs-f-name">{{ __('utils.fields.folder_name') }}</label>
                        <input type="text" class="form-control form-control-sm" id="xl-docs-f-name" name="name" maxlength="120" required>
                    </div>
                    <div class="mb-2" id="xl-docs-f-kind-wrap">
                        <label class="form-label" for="xl-docs-f-kind">{{ __('utils.fields.kind') }}</label>
                        <select class="form-select form-select-sm" id="xl-docs-f-kind" name="kind">
                            <option value="PERSONAL">{{ __('utils.docs.personal') }}</option>
                            @if ($canCompany)
                                <option value="COMPANY">{{ __('utils.docs.company') }}</option>
                            @endif
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="xl-docs-f-colour">{{ __('utils.fields.colour') }}</label>
                        <select class="form-select form-select-sm" id="xl-docs-f-colour" name="colour">
                            <option value="">—</option>
                            @foreach ($colours as $colour)
                                <option value="{{ $colour }}">{{ ucfirst($colour) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-sm btn-primary">{{ __('utils.docs.save') }}</button>
                </div>
            </form>
        </div>
    </div>

    {{-- move dialog: files or a folder --}}
    <div class="modal fade" id="xl-docs-move" tabindex="-1" aria-labelledby="xl-docs-move-title" aria-hidden="true">
        <div class="modal-dialog modal-sm">
            <form class="modal-content" id="xl-docs-move-form">
                <div class="modal-header">
                    <h3 class="modal-title" id="xl-docs-move-title">{{ __('utils.docs.move_to') }}</h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label" for="xl-docs-m-target">{{ __('utils.fields.folder') }}</label>
                    <select class="form-select form-select-sm" id="xl-docs-m-target" name="target"></select>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-sm btn-primary">{{ __('utils.docs.js.move') }}</button>
                </div>
            </form>
        </div>
    </div>

    {{-- pack dialog --}}
    <div class="modal fade" id="xl-docs-pack" tabindex="-1" aria-labelledby="xl-docs-pack-title" aria-hidden="true">
        <div class="modal-dialog modal-sm">
            <form class="modal-content" id="xl-docs-pack-form">
                <div class="modal-header">
                    <h3 class="modal-title" id="xl-docs-pack-title">{{ __('utils.docs.add_to_pack') }}</h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label" for="xl-docs-p-group">{{ __('utils.fields.pack') }}</label>
                        <select class="form-select form-select-sm" id="xl-docs-p-group" name="group_id"></select>
                    </div>
                    <div id="xl-docs-p-name-wrap">
                        <label class="form-label" for="xl-docs-p-name">{{ __('utils.fields.pack_name') }}</label>
                        <input type="text" class="form-control form-control-sm" id="xl-docs-p-name" name="name" maxlength="100">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-sm btn-primary">{{ __('utils.docs.add_to_pack') }}</button>
                </div>
            </form>
        </div>
    </div>

    {{-- share dialog (DEC-225): who has it, then share with people / a designation / a department / an org unit --}}
    <div class="modal fade" id="xl-docs-share" tabindex="-1" aria-labelledby="xl-docs-share-title" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <form class="modal-content" id="xl-docs-share-form">
                <div class="modal-header">
                    <h3 class="modal-title text-truncate" id="xl-docs-share-title">{{ __('utils.docs.share') }}</h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="xl-docs-s-current-wrap">
                        <div class="fw-medium mb-1">{{ __('utils.docs.current_shares') }}</div>
                        <div id="xl-docs-s-current" class="mb-3"></div>
                    </div>
                    <div class="row g-2">
                        <div class="col-md-5">
                            <label class="form-label" for="xl-docs-s-type">{{ __('utils.fields.grantee_type') }}</label>
                            <select class="form-select form-select-sm" id="xl-docs-s-type" name="grantee_type">
                                @foreach (__('utils.docs.grantees') as $granteeType => $granteeLabel)
                                    <option value="{{ $granteeType }}">{{ $granteeLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-7" data-grantee="USER">
                            <label class="form-label" for="xl-docs-s-people">{{ __('utils.fields.people') }}</label>
                            <x-ui.select name="user_ids[]" id="xl-docs-s-people" multiple :source="route('utils.docs.people')" class="form-select-sm" />
                        </div>
                        <div class="col-md-7" data-grantee="DESIGNATION" hidden>
                            <label class="form-label" for="xl-docs-s-desig">{{ __('utils.fields.designation') }}</label>
                            <select class="form-select form-select-sm" id="xl-docs-s-desig" name="designation"></select>
                        </div>
                        <div class="col-md-7" data-grantee="DEPARTMENT" hidden>
                            <label class="form-label" for="xl-docs-s-dept">{{ __('utils.fields.department') }}</label>
                            <select class="form-select form-select-sm" id="xl-docs-s-dept" name="department"></select>
                        </div>
                        <div class="col-md-3" data-grantee="SCOPE" hidden>
                            <label class="form-label" for="xl-docs-s-scope-type">{{ __('utils.fields.scope_type') }}</label>
                            <select class="form-select form-select-sm" id="xl-docs-s-scope-type" name="scope_type">
                                @foreach (__('utils.docs.scope_types') as $scopeType => $scopeLabel)
                                    <option value="{{ $scopeType }}">{{ $scopeLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4" data-grantee="SCOPE" hidden>
                            <label class="form-label" for="xl-docs-s-scope-code">{{ __('utils.fields.scope_code') }}</label>
                            <select class="form-select form-select-sm" id="xl-docs-s-scope-code" name="scope_code"></select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="xl-docs-s-level">{{ __('utils.fields.level') }}</label>
                            <select class="form-select form-select-sm" id="xl-docs-s-level" name="level">
                                @foreach (__('utils.docs.levels') as $level => $levelLabel)
                                    <option value="{{ $level }}" @selected($level === 'DOWNLOAD')>{{ $levelLabel }} — {{ __('utils.docs.level_hints.'.$level) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label" for="xl-docs-s-until">{{ __('utils.fields.until') }}</label>
                            <x-ui.date name="until" id="xl-docs-s-until" class="form-control form-control-sm" :placeholder="__('utils.docs.until_hint')" />
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="xl-docs-s-message">{{ __('utils.fields.message') }}</label>
                            <textarea class="form-control form-control-sm" id="xl-docs-s-message" name="message" rows="2" maxlength="500"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-sm btn-primary"><i class="la la-share-alt me-1" aria-hidden="true"></i>{{ __('utils.docs.add_share') }}</button>
                </div>
            </form>
        </div>
    </div>

    {{-- zip of a selection: a real form POST so the browser downloads the file --}}
    <form method="POST" action="{{ route('utils.docs.zip') }}" id="xl-docs-zip-form" class="d-none" data-xl="off">@csrf</form>
</div>
@endsection

@push('after_scripts')
<script>
    window.XL_DOCS = {
        urls: {
            tree: @json(route('utils.docs.tree')),
            items: @json(route('utils.docs.items')),
            folders: @json(route('utils.docs.folders.store')),
            move: @json(route('utils.docs.move')),
            pack: @json(route('utils.docs.pack')),
            doc: @json(url(config('backpack.base.route_prefix', 'admin').'/utils/docs')),
            shares: @json(route('utils.docs.shares.index')),
            sharesMine: @json(route('utils.docs.shares.mine')),
            packZip: @json(url(config('backpack.base.route_prefix', 'admin').'/utils/docs/packs')),
        },
        canCompany: @json($canCompany),
        canUpload: @json($canUpload),
        text: @json(__('utils.docs')),
        fields: @json(__('utils.fields')),
    };
</script>
<script src="{{ asset('js/xl-docs.js') }}?v={{ @filemtime(public_path('js/xl-docs.js')) }}"></script>
@endpush
