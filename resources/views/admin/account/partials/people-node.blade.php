{{-- One person in a reporting tree: name (you = highlighted), designation · branch, direct reports / whole team; code on
     hover. --}}
<span class="xl-people-node {{ $person['me'] ? 'xl-people-me' : '' }}" title="{{ $person['code'] }}{{ $person['children'] !== [] ? ' — '.count($person['children']).' direct, '.($person['team'] ?? 0).' in the team' : '' }}">
    <span class="xl-people-name">{{ $person['name'] }}@if ($person['me'])<span class="badge bg-primary-lt ms-1">You</span>@endif</span>
    <span class="xl-people-role">{{ implode(' · ', array_filter([$person['designation'], $person['branch']])) }}</span>
    @if ($person['children'] !== [])
        <span class="xl-people-count"><span class="badge bg-secondary-lt">{{ count($person['children']) }} direct</span>@if (($person['team'] ?? 0) > count($person['children']))<span class="badge bg-azure-lt ms-1">{{ $person['team'] }} team</span>@endif</span>
    @endif
</span>
