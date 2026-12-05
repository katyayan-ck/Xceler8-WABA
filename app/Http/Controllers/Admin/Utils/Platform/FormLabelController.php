<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Utils\Platform;

use App\Http\Controllers\Controller;
use App\Services\Utils\LabelOverrideService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Utilities → Form labels (DEC-212): the field labels of every area (`resources/lang/en/{area}.php` → `fields.*`) with
 * the text that replaces them on screens, forms and validation messages. A blank text (or the file's own) removes the
 * override. Open: `utl.settings.vw`; change: `utl.settings.mg`. Writes go through `LabelOverrideService`.
 */
final class FormLabelController extends Controller
{
    /** Inject `LabelOverrideService`. */
    public function __construct(private readonly LabelOverrideService $labels) {}

    /** The labels of one area (the first when none is chosen), file text beside the override. */
    public function index(Request $request): View
    {
        if (! backpack_user()->can('utl.settings.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view form labels.');
        }
        $editable = $this->labels->editable();
        $group = array_key_exists((string) $request->query('area'), $editable) ? (string) $request->query('area') : (array_key_first($editable) ?? null);

        return view('admin.utils.platform.form-labels.index', [
            'title' => __('utils.form_labels.title'),
            'areas' => array_map('count', $editable),
            'group' => $group,
            'rows' => $group ? $editable[$group] : [],
            'overrides' => $group ? ($this->labels->overrides()['en'][$group] ?? []) : [],
            'canManage' => backpack_user()->can('utl.settings.mg'),
        ]);
    }

    /** Save the labels of one area (only the changed ones are written). */
    public function save(Request $request, string $group): RedirectResponse
    {
        if (! backpack_user()->can('utl.settings.mg')) {
            abort(403, 'Unauthorized. You do not have permission to change form labels.');
        }
        $labels = [];
        foreach ((array) $request->input('labels', []) as $key => $text) {
            $labels[str_replace('__', '.', (string) $key)] = is_string($text) ? $text : null;   // dots are encoded in field names
        }
        $count = $this->labels->saveGroup($group, $labels);

        return redirect()->route('utils.form-labels.index', ['area' => $group])
            ->with('success', __('utils.flash.labels_saved', ['count' => $count, 'group' => $group]));
    }
}
