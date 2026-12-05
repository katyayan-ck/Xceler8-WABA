<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Utils\Platform;

use App\Http\Controllers\Controller;
use App\Models\Vehicle\Pricing\SheetHeader;
use App\Services\Vehicle\Pricing\SheetHeaderRecordService;
use App\Support\Workbook\SheetAliases;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Utilities → Workbook headers (DEC-212): the import / export column registry of the registry sheets (price lists,
 * Vehicle Info, RTO, insurance, add-ons / discounts, permit map …, FRS 05). Each field's column title, other accepted
 * titles, data type, required flag, order and active flag are editable; the sheet and field code are the importer's
 * keys and stay fixed. The workbooks with code-defined columns (DEC-215, `SheetAliases`) are listed too; only their
 * other accepted titles are edited. Open: `utl.settings.vw`; change: `utl.settings.mg`. Writes go through `SheetHeaderRecordService`.
 */
final class WorkbookHeaderController extends Controller
{
    /** The columns of one sheet (the first sheet when none is chosen). */
    public function index(Request $request): View
    {
        if (! backpack_user()->can('utl.settings.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view workbook headers.');
        }
        if (backpack_user()->can('utl.settings.mg')) {
            SheetAliases::registerQuietly();   // DEC-215: the code-defined sheets appear here the first time it is opened
        }
        $sheets = SheetHeader::query()->distinct()->orderBy('sheet_code')->pluck('sheet_code')->all();
        $sheet = in_array($request->query('sheet'), $sheets, true) ? (string) $request->query('sheet') : ($sheets[0] ?? null);

        return view('admin.utils.platform.workbook-headers.index', [
            'title' => __('utils.workbook_headers.title'),
            'sheets' => $sheets,
            'sheet' => $sheet,
            'rows' => $sheet ? SheetHeader::query()->forSheet($sheet)->ordered()->get() : collect(),
            'dataTypes' => SheetHeaderRecordService::DATA_TYPES,
            'canManage' => backpack_user()->can('utl.settings.mg'),
            'codeSheet' => $sheet !== null && SheetAliases::isCodeSheet($sheet),
        ]);
    }

    /** Save one column (the service validates: titles unique within the sheet, a required column stays on). */
    public function update(Request $request, SheetHeaderRecordService $service, int $id): RedirectResponse
    {
        if (! backpack_user()->can('utl.settings.mg')) {
            abort(403, 'Unauthorized. You do not have permission to change workbook headers.');
        }
        $header = SheetHeader::query()->findOrFail($id);
        $aliases = preg_split('/\s*[\r\n,]+\s*/', (string) $request->input('aliases', '')) ?: [];
        $service->update($header, [
            'label' => $request->input('label'),
            'aliases' => array_values(array_filter($aliases, fn ($a) => trim((string) $a) !== '')),
            'data_type' => $request->input('data_type') ?: null,
            'is_required' => $request->boolean('is_required'),
            'sort_order' => (int) $request->input('sort_order', $header->sort_order),
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->route('utils.workbook-headers.index', ['sheet' => $header->sheet_code])
            ->with('success', __('utils.flash.header_saved', ['field' => $header->field_code, 'sheet' => $header->sheet_code]));
    }
}
