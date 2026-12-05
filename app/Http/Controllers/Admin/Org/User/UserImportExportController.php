<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Org\User;

use App\Http\Controllers\Controller;
use App\Services\Org\UsersWorkbook\UsersWorkbookColumns;
use App\Services\Org\UsersWorkbook\UsersWorkbookService;
use App\Support\ErrorRef;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Bulk user onboarding (create/update person, employee, user, scopes, role) through the
 * users workbook (DEC-089: fixed headers, master dropdowns, `UsersWorkbookService`). The older users & RBAC workbook
 * (DEC-040: Users_Import / User_Scopes sheets, one-sheet legacy files) was retired with its importers and export
 * (DEC-216, D-09): only the users workbook imports; an older file is refused with a hint.
 */
class UserImportExportController extends Controller
{
    /** The users workbook import form (needs `org.user.im`). */
    public function showImportForm(): View
    {
        if (! backpack_user()->can('org.user.im')) {
            abort(403, 'Unauthorized. You do not have permission to import users.');
        }

        return view('admin.org.user.import', ['result' => null]);
    }

    /**
     * Import the users workbook (.xlsx / .xls, ≤ 10 MB) row by row through UserRowService; shows the per-row result (needs `org.user.im`).
     */
    public function import(Request $request, UsersWorkbookService $workbook): View
    {
        if (! backpack_user()->can('org.user.im')) {
            abort(403, 'Unauthorized. You do not have permission to import users.');
        }

        $request->validate(['file' => 'required|file|mimes:xlsx,xls|max:10240'], [], ['file' => 'import file']);

        $path = $request->file('file')->storeAs('imports', 'users_'.Str::random(10).'.xlsx', 'local');
        $fullPath = storage_path('app/private/'.$path);
        if (! is_file($fullPath)) {
            $fullPath = storage_path('app/'.$path);
        }

        $error = null;
        $new = null;
        try {
            $sheets = IOFactory::createReaderForFile($fullPath)->listWorksheetNames($fullPath);
            if (in_array(UsersWorkbookColumns::SHEET, $sheets, true)) {
                $new = $workbook->import($fullPath, (int) backpack_user()->id);
            } else {
                // DEC-216 / D-09: the older Users_Import / User_Scopes formats are no longer imported
                $error = __('org.flash.users_workbook_only', ['sheet' => UsersWorkbookColumns::SHEET, 'found' => implode(', ', $sheets)]);
            }
        } catch (Throwable $e) {
            report($e);
            $error = 'The file could not be imported: '.ErrorRef::userMessage($e);
        } finally {
            @unlink($fullPath);
        }

        return view('admin.org.user.import', ['result' => [
            'summary' => $new['summary'] ?? null, 'scopes' => null, 'issues' => array_slice($new['issues'] ?? [], 0, 300), 'error' => $error,
        ]]);
    }

    /** The empty users workbook: headers, dropdowns, Lists and Instructions (DEC-089). */
    public function downloadTemplate(UsersWorkbookService $workbook): BinaryFileResponse
    {
        if (! backpack_user()->can('org.user.im')) {
            abort(403, 'Unauthorized. You do not have permission to import users.');
        }

        return $this->workbookDownload($workbook, false, 'users-template.xlsx');
    }

    /** Every employee user in the users workbook; edit and upload back through the import (DEC-089). */
    public function export(UsersWorkbookService $workbook): BinaryFileResponse
    {
        if (! backpack_user()->can('org.user.ex')) {
            abort(403, 'Unauthorized. You do not have permission to export users.');
        }

        return $this->workbookDownload($workbook, true, 'users-'.now()->format('Ymd-Hi').'.xlsx');
    }

    private function workbookDownload(UsersWorkbookService $workbook, bool $withUsers, string $name): BinaryFileResponse
    {
        $path = storage_path('app/users-workbook-'.Str::random(12).'.xlsx');
        $workbook->export($path, $withUsers);

        return response()->download($path, $name)->deleteFileAfterSend();
    }
}
