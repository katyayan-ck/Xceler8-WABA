@props(['action', 'href' => null, 'tip' => null])
{{--
    One row action (DEC-118): an icon button with a tooltip explaining it; same icon / colour for the same action
    everywhere (registry: App\Support\Ui\RowAction). With href → a link, else a button for the page's script.
    <x-ui.row-action action="edit" :href="route('org.branch.edit', $b->id)" />
    <x-ui.row-action action="delete" class="js-delete" data-id="{{ $b->id }}" tip="Delete this branch" />
    Wrap several in <div class="xl-row-actions">…</div>.
--}}
{!! $href !== null
    ? \App\Support\Ui\RowAction::link($action, $href, $attributes->getAttributes(), $tip)
    : \App\Support\Ui\RowAction::button($action, $attributes->getAttributes(), $tip) !!}
