<?php

namespace Tests\Unit\Support;

use App\Support\Ui\RowAction;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * DEC-118: one registry for row actions — every action has an icon, a label and a tooltip; the HTML keeps the
 * caller's attributes (click handlers rely on them), escapes values, and refuses unknown actions.
 */
class RowActionTest extends TestCase
{
    public function test_every_action_has_one_icon_and_its_wording(): void
    {
        $registry = RowAction::registry();
        $this->assertNotEmpty($registry);

        foreach ($registry as $action => $def) {
            $this->assertStringStartsWith('la-', $def['icon'], $action);
            $this->assertNotSame('ui.actions.'.$action.'.label', $def['label'], "{$action}: label missing in lang ui.php");
            $this->assertNotSame('ui.actions.'.$action.'.tip', $def['tip'], "{$action}: tooltip missing in lang ui.php");
        }
        // DEC-282: the downloads share the round download icon and differ by colour; every other action has its own icon
        $looks = array_map(fn (array $d) => $d['icon'].'|'.$d['tone'], $registry);
        $this->assertSame(count($looks), count(array_unique($looks)), 'each action has its own icon and colour');
        $icons = array_column(array_filter($registry, fn (array $d) => ! $d['round']), 'icon');
        $this->assertSame(count($icons), count(array_unique($icons)), 'each non-download action has its own icon');
    }

    public function test_downloads_are_round_coloured_icons_and_may_carry_their_label(): void
    {
        $this->assertStringContainsString('<span class="xl-dl bg-azure text-white" aria-hidden="true"><i class="la la-download"></i></span>', RowAction::link('blank_format', '/f'));
        $labelled = RowAction::button('current_data', ['type' => 'submit']);
        $this->assertStringContainsString('xl-tone-green', $labelled);
        $this->assertStringContainsString('<span>Download Data</span></button>', $labelled);
        $this->assertStringContainsString('<span>Export</span>', RowAction::link('download', '/e', ['text' => 'Export']), 'a screen may give its own label');
        $this->assertStringContainsString('<span>Process Data</span></button>', RowAction::button('apply_step'));
    }

    /** DEC-290: a row action is a small outlined button — icon + label — and keeps the caller's attributes. */
    public function test_a_link_is_a_labelled_button_with_a_tooltip_and_keeps_the_callers_attributes(): void
    {
        $html = RowAction::link('edit', '/admin/org/branch/5/edit', ['class' => 'js-x', 'data-id' => 5, 'title' => 'dropped']);

        $this->assertStringStartsWith('<a ', $html);
        $this->assertStringContainsString('href="/admin/org/branch/5/edit"', $html);
        $this->assertStringContainsString('class="btn btn-sm xl-btn xl-tone-primary xl-row-action js-x"', $html);
        $this->assertStringContainsString('data-id="5"', $html);
        $this->assertStringContainsString('aria-label="Edit"', $html);
        $this->assertStringContainsString('data-xl-action="edit"', $html);
        $this->assertStringNotContainsString('data-xl-tip=', $html, 'the standard tooltip comes from the page registry, not every row');
        $this->assertStringContainsString('<i class="la la-pen" aria-hidden="true"></i>', $html);
        $this->assertStringNotContainsString('title=', $html, 'the tooltip replaces the native title');
        $this->assertStringContainsString('<span>Edit</span>', $html, 'DEC-290: the label shows');
        $iconOnly = RowAction::link('edit', '/x', ['text' => '0']);
        $this->assertStringContainsString('btn-icon', $iconOnly);
        $this->assertStringNotContainsString('<span>', $iconOnly, 'text="0" keeps an icon-only button');
    }

    public function test_a_button_defaults_to_type_button_but_a_form_may_submit(): void
    {
        $this->assertStringContainsString('type="button"', RowAction::button('suspend'));
        $submit = RowAction::button('delete', ['type' => 'submit']);
        $this->assertStringContainsString('type="submit"', $submit);
        $this->assertStringNotContainsString('type="button"', $submit);
    }

    public function test_a_specific_tooltip_and_values_are_escaped(): void
    {
        $html = RowAction::link('open', '/x?a=1&b="2"', [], 'Open the "trim" <now>');

        $this->assertStringContainsString('href="/x?a=1&amp;b=&quot;2&quot;"', $html);
        $this->assertStringContainsString('data-xl-tip="Open the &quot;trim&quot; &lt;now&gt;"', $html);
    }

    public function test_group_wraps_the_actions_and_unknown_actions_fail_loudly(): void
    {
        $this->assertStringStartsWith('<div class="xl-row-actions"><a ', RowAction::group(RowAction::link('view', '/v'), '', RowAction::button('suspend')));

        $this->expectException(InvalidArgumentException::class);
        RowAction::link('frobnicate', '/x');
    }
}
