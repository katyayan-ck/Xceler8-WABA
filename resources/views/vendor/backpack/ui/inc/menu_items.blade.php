{{--
    Lite edition main menu (DEC-120): Dashboard; Foundation (branch, location, department, division, designation, user)
    and Vehicles Info as lists;
    Sales → Enquiry = WhatsApp Campaign Enquiries + the Enquiry Filter (owner 10-10: no enquiry add / edit / view, campaign,
    lead or lead-source screens; enquiries change only through WhatsappEnquiryService).
    No utilities, people / employee, pricing, stock / spares, accounts, imports, quotations, bookings, settings, RBAC or
    audit-log screens.
--}}
@php $u = backpack_user(); @endphp
<x-backpack::menu-dropdown title="Admin" icon="la la-th">

    <a class="dropdown-item d-flex align-items-center justify-content-between" href="{{ backpack_url('dashboard') }}">
        <span><i class="la la-home me-2"></i>Dashboard</span>
    </a>

    <x-backpack::menu-separator title="Configuration" />

    {{-- owner 08-10: Foundation also holds Designation and User; no Utilities or Users Info menus --}}
    @if ($u && ($u->can('org.entity.mg') || $u->can('org.user.vw')))
        <x-backpack::menu-dropdown title="Foundation" icon="la la-building" nested="true">
            @if ($u->can('org.entity.mg'))
                <a class="dropdown-item d-flex align-items-center justify-content-between" href="{{ backpack_url('org/branch') }}">
                    <span><i class="la la-code-branch me-2"></i>Branch</span>
                </a>
                <a class="dropdown-item d-flex align-items-center justify-content-between" href="{{ backpack_url('org/location') }}">
                    <span><i class="la la-map-marker me-2"></i>Location</span>
                </a>
                <a class="dropdown-item d-flex align-items-center justify-content-between" href="{{ backpack_url('org/department') }}">
                    <span><i class="la la-layer-group me-2"></i>Department</span>
                </a>
                <a class="dropdown-item d-flex align-items-center justify-content-between" href="{{ backpack_url('org/division') }}">
                    <span><i class="la la-layer-group me-2"></i>Division</span>
                </a>
                <a class="dropdown-item d-flex align-items-center justify-content-between" href="{{ backpack_url('org/designation') }}">
                    <span><i class="la la-id-badge me-2"></i>Designation</span>
                </a>
            @endif
            @if ($u->can('org.user.vw'))
                <a class="dropdown-item d-flex align-items-center justify-content-between" href="{{ backpack_url('org/user') }}">
                    <span><i class="la la-user me-2"></i>User</span>
                </a>
            @endif
        </x-backpack::menu-dropdown>
    @endif

    @if ($u && ($u->can('veh.seg.vw') || $u->can('veh.mdl.vw') || $u->can('veh.var.vw')))
        <x-backpack::menu-dropdown title="Vehicles Info" icon="la la-car" nested="true">
            @if ($u->can('veh.seg.vw'))
                <a class="dropdown-item d-flex align-items-center justify-content-between" href="{{ backpack_url('vehicle/segment') }}">
                    <span><i class="la la-th-large me-2"></i>Segment</span>
                </a>
                <a class="dropdown-item d-flex align-items-center justify-content-between" href="{{ backpack_url('vehicle/sub-segment') }}">
                    <span><i class="la la-list me-2"></i>Sub Segment</span>
                </a>
            @endif
            @if ($u->can('veh.mdl.vw'))
                <a class="dropdown-item d-flex align-items-center justify-content-between" href="{{ backpack_url('vehicle/model') }}">
                    <span><i class="la la-cube me-2"></i>Vehicle Model</span>
                </a>
            @endif
            @if ($u->can('veh.var.vw'))
                <a class="dropdown-item d-flex align-items-center justify-content-between" href="{{ backpack_url('vehicle/variant') }}">
                    <span><i class="la la-clone me-2"></i>Variant</span>
                </a>
            @endif
        </x-backpack::menu-dropdown>
    @endif

</x-backpack::menu-dropdown>

@if ($u && ($u->can('sls.enqr.vw') || $u->can('sls.wcmp.mg') || $u->can('sls.wcmp.broadcast')))
    {{-- owner 10-10 / 16-11: Sales → Enquiry = the main app's WhatsApp Campaign, Unassigned Quick and Unassigned Long
         lists (demo data, DemoEnquiryListService), then the Enquiry Filter; no enquiry add / edit screens --}}
    @php($enqCounts = app(\App\Services\Sales\Enquiry\Demo\DemoEnquiryListService::class)->counts())
    <x-backpack::menu-dropdown title="Sales" icon="la la-chart-line">
        <x-backpack::menu-dropdown title="Enquiries" icon="la la-question-circle" nested="true">
            @foreach ([
                ['whatsapp', 'sales.enquiry.whatsapp-campaign', 'la-whatsapp', 'WhatsApp Campaign Enquiries'],
                ['unassigned_quick', 'sales.enquiry.unassigned-quick', 'la-user-times', 'Unassigned Quick Enquiries'],
                ['unassigned_long', 'sales.enquiry.unassigned-long', 'la-user-times', 'Unassigned Long Enquiries'],
            ] as [$enqList, $enqRoute, $enqIcon, $enqLabel])
                <a class="dropdown-item d-flex align-items-center justify-content-between" href="{{ route($enqRoute) }}">
                    <span><i class="la {{ $enqIcon }} me-2"></i>{{ $enqLabel }}</span>
                    <span class="badge bg-primary-lt ms-2">{{ number_format($enqCounts[$enqList] ?? 0) }}</span>
                </a>
            @endforeach
            <a class="dropdown-item d-flex align-items-center justify-content-between" href="{{ route('sales.enquiry-filter.index') }}">
                <span><i class="la la-filter me-2"></i>Enquiry Filter</span>
            </a>
        </x-backpack::menu-dropdown>
    </x-backpack::menu-dropdown>
@endif
