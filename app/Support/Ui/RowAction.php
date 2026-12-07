<?php

namespace App\Support\Ui;

use InvalidArgumentException;

/**
 * Row actions in grids and tables (DEC-118, project rule the project UI rules): every action is an icon button with a
 * tooltip that explains what it does, and the same action always has the same icon and colour. This class is the one
 * registry; Blade uses `<x-ui.row-action>`, JS-built cells use `XL.rowAction()` (fed from registry()).
 *   RowAction::group(RowAction::link('view', $url), RowAction::link('edit', $editUrl));
 *   RowAction::button('suspend', ['class' => 'user-action', 'data-action' => 'suspend', 'data-id' => $id]);
 *   RowAction::link('edit', $url, [], 'Edit the branch: name, code, address');   // a more specific tooltip
 * Wording: `resources/lang/en/ui.php` → `actions.{action}.label` / `.tip`.
 */
final class RowAction
{
    /**
     * action => [Line Awesome icon, Tabler ghost-button tone]. Owner 13-10: one colour per kind of action —
     * azure look (view / open / preview) · blue change (edit / save / assign / make primary) · red remove or refuse
     * (delete / revoke / reject / sign out) · orange pause or redo (suspend / hold / reopen / retry) · green start,
     * approve or finish (activate / resume / unlock / restore / approve / close) · indigo workflow step (process /
     * VOTF / book / quote) · teal money (receipt) · purple communication (send / comment / feedback) · grey files and
     * records (download / print / copy / attach / history) · pink elevated access (login as).
     */
    /**
     * DEC-282 (owner 21-11): every download shows the same round, filled download icon; its colour tells the kind of
     * file (blue a result / ready file, azure a blank format, green the stored data).
     */
    private const DOWNLOADS = ['download', 'blank_format', 'current_data'];

    private const ACTIONS = [
        'view' => ['la-eye', 'azure'],
        'edit' => ['la-pen', 'primary'],
        'delete' => ['la-trash-alt', 'danger'],
        'suspend' => ['la-pause-circle', 'orange'],
        'activate' => ['la-play-circle', 'success'],
        'revoke' => ['la-user-slash', 'danger'],
        'unlock' => ['la-unlock', 'success'],
        'login_as' => ['la-user-secret', 'pink'],
        'download' => ['la-download', 'blue'],   // DEC-282: results / a ready file — the round download icon, blue
        'print' => ['la-print', 'secondary'],
        'history' => ['la-history', 'secondary'],
        'approve' => ['la-check-circle', 'success'],
        'reject' => ['la-times-circle', 'danger'],
        'copy' => ['la-copy', 'secondary'],
        'send' => ['la-paper-plane', 'purple'],
        'open' => ['la-external-link-alt', 'azure'],
        'restore' => ['la-undo', 'success'],
        'assign' => ['la-user-tag', 'primary'],
        'comment' => ['la-comment', 'purple'],
        'attach' => ['la-paperclip', 'secondary'],
        'close' => ['la-check-double', 'success'],
        'reopen' => ['la-redo', 'orange'],
        'retry' => ['la-sync', 'orange'],
        'preview' => ['la-search', 'azure'],
        'save' => ['la-save', 'primary'],
        'sign_out' => ['la-sign-out-alt', 'danger'],
        'make_primary' => ['la-star', 'primary'],
        'receipt' => ['la-file-invoice-dollar', 'teal'],   // DEC-131
        'feedback' => ['la-headset', 'purple'],   // DEC-148: take a CRM feedback survey
        'call' => ['la-phone', 'purple'],   // DEC-361: call the customer (opens the phone's dialer)
        'process' => ['la-tasks', 'indigo'],   // to-do 1.17: work the pending step of a row (sales / booking lists)
        'quote' => ['la-file-signature', 'indigo'],   // to-do 1.17: make a quotation from an enquiry
        'book' => ['la-book-medical', 'indigo'],   // to-do 1.17: convert to a booking
        'votf' => ['la-file-contract', 'indigo'],   // to-do 1.17: open the transaction sheet (VOTF)
        'hold' => ['la-hand-paper', 'orange'],   // to-do 1.17: put a booking on hold
        'resume' => ['la-play', 'success'],   // to-do 1.17: release a booking from hold
        'upload' => ['la-upload', 'secondary'],   // DEC-234: send the chosen workbook of an import row
        'run_import' => ['la-sync-alt', 'success'],   // DEC-234: start an import (pull its Google sheet now); DEC-290 / DEC-301: sync arrows
        'import_file' => ['la-cloud-upload-alt', 'success'],   // DEC-301: import the chosen workbook (Excel import rows)
        'export_workbook' => ['la-file-excel', 'secondary'],   // DEC-301: download the blank workbook with its cut-off dates
        'discard' => ['la-backspace', 'orange'],   // DEC-257: undo a change that waits for the Recalculate (old values back)
        // DEC-258: the Run Price List steps table (DEC-282: shown with their label, `text` attribute)
        'blank_format' => ['la-download', 'azure'],   // Download Format: a workbook with its headers and no data (DEC-282)
        'current_data' => ['la-download', 'green'],   // Download Data: a workbook with the stored data (queued, DEC-282)
        'apply_step' => ['la-check-square', 'indigo'],     // Process and go to next step
        'revert_step' => ['la-step-backward', 'orange'],   // Revert this step (and the later ones)
        'skip_step' => ['la-step-forward', 'orange'],      // Ignore this step and move to next
    ];

    /**
     * Every action with its icon, tone, label and tooltip (for `XL.rowAction()` and docs).
     *
     * @return array<string, array{icon: string, tone: string, label: string, tip: string, round: bool}>
     */
    public static function registry(): array
    {
        $out = [];
        foreach (self::ACTIONS as $action => [$icon, $tone]) {
            $out[$action] = ['icon' => $icon, 'tone' => $tone, 'label' => self::label($action), 'tip' => self::tip($action), 'round' => in_array($action, self::DOWNLOADS, true)];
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
        // DEC-290 (owner 24-11): icon + label, outlined in the action's colour — the registry label unless `text` gives
        // another; `text` = '0' / false keeps an icon-only button where a cell has no room
        $text = array_key_exists('text', $attrs) ? $attrs['text'] : true;
        unset($attrs['text'], $attrs['labelled']);   // `labelled` (DEC-301): every row action is labelled since DEC-290
        $text = match (true) {
            $text === false || $text === '0' || $text === 'false' || $text === '' => null,
            $text === null || $text === true || $text === '1' || $text === 'true' => $label,
            default => (string) $text,
        };
        $attrs['class'] = trim('btn btn-sm xl-btn xl-tone-'.$tone.($text ? '' : ' btn-icon').' xl-row-action '.($attrs['class'] ?? ''));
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
            // no double encoding: Blade component attributes arrive escaped already ("RTO &amp; HSRP" stays that)
            $html .= ' '.$name.($value === true ? '' : '="'.e((string) $value, false).'"');
        }

        $glyph = in_array($action, self::DOWNLOADS, true)
            ? '<span class="xl-dl bg-'.$tone.' text-white" aria-hidden="true"><i class="la '.$icon.'"></i></span>'
            : '<i class="la '.$icon.'" aria-hidden="true"></i>';
        $body = $glyph.($text ? '<span>'.e($text).'</span>' : '');

        return "<{$tag}{$html}>{$body}</{$tag}>";
    }

    private static function known(string $action): string
    {
        if (! isset(self::ACTIONS[$action])) {
            throw new InvalidArgumentException("Unknown row action [{$action}] — add it to RowAction::ACTIONS and lang ui.actions (DEC-118).");
        }

        return $action;
    }
}
