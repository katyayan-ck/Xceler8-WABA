<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Utils\Platform;

use App\Http\Controllers\Controller;
use App\Services\Utils\SynonymService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Utilities → Synonyms (DEC-212): the alternate spellings every typed, imported or API value is resolved through before
 * it is matched to a master code (FRS 04). Open: `utl.settings.vw`; change: `utl.settings.mg`. Writes go through
 * `SynonymService` (its only writer); each change is audited and clears the type's cached map.
 */
final class SynonymAdminController extends Controller
{
    /** Inject `SynonymService`. */
    public function __construct(private readonly SynonymService $synonyms) {}

    /** Every active synonym, filterable by type, with the add / move form. */
    public function index(Request $request): View
    {
        if (! backpack_user()->can('utl.settings.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view synonyms.');
        }
        $rows = $this->synonyms->rows();

        return view('admin.utils.platform.synonyms.index', [
            'title' => __('utils.synonyms.title'),
            'rows' => $rows,
            'types' => $this->synonyms->types(),
            'canonicals' => $rows->groupBy('entity_type')->map(fn ($g) => $g->pluck('canonical')->unique()->sort()->values()->all())->all(),
            'canManage' => backpack_user()->can('utl.settings.mg'),
        ]);
    }

    /** Add synonyms to a canonical value (ADD moves a synonym already under another value; REPLACE swaps the whole list). */
    public function save(Request $request): RedirectResponse
    {
        if (! backpack_user()->can('utl.settings.mg')) {
            abort(403, 'Unauthorized. You do not have permission to change synonyms.');
        }
        $data = $request->validate([
            'entity_type' => ['required', 'string', 'max:50', Rule::in($this->synonyms->types())],
            'canonical' => ['required', 'string', 'max:191'],
            'synonyms' => ['required', 'string', 'max:2000'],
            'action' => ['required', Rule::in(['ADD', 'REPLACE'])],
        ], [], ['entity_type' => 'type', 'canonical' => 'canonical value', 'synonyms' => 'synonyms']);

        $count = $this->synonyms->setSynonym($data['entity_type'], $data['canonical'], $data['synonyms'], $data['action'], backpack_user()->id);

        return redirect()->route('utils.synonyms.index')->with('success', __('utils.flash.synonyms_saved', [
            'count' => $count, 'canonical' => trim($data['canonical']), 'type' => $data['entity_type'],
        ]));
    }

    /** Remove one synonym (soft — adding it again restores it). */
    public function remove(Request $request): RedirectResponse
    {
        if (! backpack_user()->can('utl.settings.mg')) {
            abort(403, 'Unauthorized. You do not have permission to change synonyms.');
        }
        $data = $request->validate([
            'entity_type' => ['required', 'string', 'max:50'],
            'synonym' => ['required', 'string', 'max:191'],
        ]);
        $this->synonyms->setSynonym($data['entity_type'], '-', $data['synonym'], 'REMOVE', backpack_user()->id);

        return redirect()->route('utils.synonyms.index')->with('success', __('utils.flash.synonym_removed', [
            'synonym' => $data['synonym'], 'type' => $data['entity_type'],
        ]));
    }
}
