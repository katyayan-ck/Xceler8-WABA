<?php

namespace App\Support\Ui;

use InvalidArgumentException;

/**
 * Row actions in grids and tables (DEC-118, project UI rule): every action is an icon button with a
 * tooltip that explains what it does, and the same action always has the same icon and colour. This class is the one
 * registry; Blade uses `<x-ui.row-action>`, JS-built cells use `XL.rowAction()` (fed from registry()).
 *   RowAction::group(RowAction::link('view', $url), RowAction::link('edit', $editUrl));
 *   RowAction::button('suspend', ['class' => 'user-action', 'data-action' => 'suspend', 'data-id' => $id]);
 *   RowAction::link('edit', $url, [], 'Edit the branch: name, code, address');   // a more specific tooltip
 * Wording: `resources/lang/en/ui.php` → `actions.{action}.label` / `.tip`.
 */
final class RowAction
{
    /** action => [Line Awesome icon, Tabler ghost-button tone] */
    private const ACTIONS = [
        'view' => ['la-eye', 'primary'],
        'edit' => ['la-pen', 'primary'],
        'delete' => ['la-trash-alt', 'danger'],
        'suspend' => ['la-pause-circle', 'warning'],
        'activate' => ['la-play-circle', 'success'],
        'revoke' => ['la-user-slash', 'danger'],
        'unlock' => ['la-unlock', 'success'],
        'download' => ['la-download', 'secondary'],
        'print' => ['la-print', 'secondary'],
        'history' => ['la-history', 'secondary'],
        'approve' => ['la-check-circle', 'success'],
        'reject' => ['la-times-circle', 'danger'],
        'copy' => ['la-copy', 'secondary'],
        'send' => ['la-paper-plane', 'primary'],
        'open' => ['la-external-link-alt', 'primary'],
        'restore' => ['la-undo', 'success'],
        'assign' => ['la-user-tag', 'primary'],
        'comment' => ['la-comment', 'secondary'],
        'attach' => ['la-paperclip', 'secondary'],
        'close' => ['la-check-double', 'success'],
        'reopen' => ['la-redo', 'warning'],
        'retry' => ['la-sync', 'warning'],
        'preview' => ['la-search', 'secondary'],
        'save' => ['la-save', 'primary'],
        'sign_out' => ['la-sign-out-alt', 'danger'],
        'make_primary' => ['la-star', 'success'],
        'quote' => ['la-file-signature', 'indigo'],   // workflow step: make a quotation from an enquiry
        'book' => ['la-book-medical', 'indigo'],   // workflow step: convert to a booking
    ];

    /**
     * Every action with its icon, tone, label and tooltip (for `XL.rowAction()` and docs).
     *
     * @return array<string, array{icon: string, tone: string, label: string, tip: string}>
     */
    public static function registry(): array
    {
        $out = [];
        foreach (self::ACTIONS as $action => [$icon, $tone]) {
            $out[$action] = ['icon' => $icon, 'tone' => $tone, 'label' => self::label($action), 'tip' => self::tip($action)];
        }

        return $out;
    }

    /** Whether the action is registered. */
    public static function exists(string $action): bool
    {
        return isset(self::ACTIONS[$action]);
    }

    /** The action's short label (screen readers, `aria-label`). */
    public static function label(string $action): string
    {
        return __('ui.actions.'.self::known($action).'.label');
    }

    /** The action's tooltip, explaining what it does. */
    public static function tip(string $action): string
    {
        return __('ui.actions.'.self::known($action).'.tip');
    }

    /**
     * An icon link (`<a>`). Extra attributes are kept as given (a `class` is added to the button classes).
     *
     * @param  array<string, scalar|null>  $attrs
     */
    public static function link(string $action, string $href, array $attrs = [], ?string $tip = null): string
    {
        return self::render('a', $action, ['href' => $href] + $attrs, $tip);
    }

    /**
     * An icon button (`<button type="button">`) for actions handled by the page's script.
     *
     * @param  array<string, scalar|null>  $attrs
     */
    public static function button(string $action, array $attrs = [], ?string $tip = null): string
    {
        return self::render('button', $action, $attrs + ['type' => 'button'], $tip);   // a form's button may pass type=submit
    }

    /** Several actions side by side, in the standard row-action strip. */
    public static function group(string ...$actions): string
    {
        return '<div class="xl-row-actions">'.implode('', array_filter($actions)).'</div>';
    }

    /** @param array<string, scalar|null> $attrs */
    private static function render(string $tag, string $action, array $attrs, ?string $tip): string
    {
        [$icon, $tone] = self::ACTIONS[self::known($action)];
        $label = self::label($action);
        $attrs['class'] = trim('btn btn-sm btn-icon btn-ghost-'.$tone.' xl-row-action '.($attrs['class'] ?? ''));
        $attrs['aria-label'] = $attrs['aria-label'] ?? $label;
        // the standard tooltip comes from the registry in the page (meta xl-row-actions) by data-xl-action — not
        // repeated in every row; only a screen-specific tooltip travels with the button
        $attrs['data-xl-tip'] = $tip;
        $attrs['data-xl-action'] = $action;
        unset($attrs['title']);   // the tooltip replaces the native title (no double tooltip)

        $html = '';
        foreach ($attrs as $name => $value) {
            if ($value === null || $value === false) {
                continue;
            }
            $html .= ' '.$name.($value === true ? '' : '="'.e((string) $value).'"');
        }

        return "<{$tag}{$html}><i class=\"la {$icon}\" aria-hidden=\"true\"></i></{$tag}>";
    }

    private static function known(string $action): string
    {
        if (! isset(self::ACTIONS[$action])) {
            throw new InvalidArgumentException("Unknown row action [{$action}] — add it to RowAction::ACTIONS and lang ui.actions (DEC-118).");
        }

        return $action;
    }
}
