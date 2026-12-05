<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Waba;

use App\Exceptions\Waba\WabaApiException;
use App\Http\Controllers\Controller;
use App\Models\Waba\WabaAccount;
use App\Services\Waba\WabaAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Prologue\Alerts\Facades\Alert;

/**
 * WhatsApp → Accounts (DEC-291, ported from the WABA team's module): the WhatsApp Business numbers and how to reach
 * their API (Meta Cloud API or JS Coretech, per account). Rows are addressed by code. Gate: `waba.wacc.mg`.
 */
class WabaAccountController extends Controller
{
    /** Inject the account service (the only writer of the accounts). */
    public function __construct(private readonly WabaAccountService $accounts) {}

    /** The account list. */
    public function index(): View
    {
        if (! backpack_user()->can('waba.wacc.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp accounts.');
        }

        return view('admin.waba.accounts.index', [
            'title' => __('waba.titles.accounts'),
            'accounts' => WabaAccount::query()->withCount(['templates', 'campaigns'])->orderBy('name')->get(),
        ]);
    }

    /** The add form. */
    public function create(): View
    {
        if (! backpack_user()->can('waba.wacc.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp accounts.');
        }

        return view('admin.waba.accounts.form', [
            'title' => __('waba.titles.account_add'),
            'account' => new WabaAccount(['provider' => 'META', 'api_version' => config('waba.api_version'), 'is_active' => true]),
        ]);
    }

    /** Save a new account. */
    public function store(Request $request): RedirectResponse
    {
        if (! backpack_user()->can('waba.wacc.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp accounts.');
        }
        $account = $this->accounts->save(null, $request->all());
        Alert::success(__('waba.flash.account_added', ['name' => $account->name]))->flash();

        return redirect()->route('waba.accounts.index');
    }

    /** The edit form. */
    public function edit(string $code): View
    {
        if (! backpack_user()->can('waba.wacc.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp accounts.');
        }

        return view('admin.waba.accounts.form', ['title' => __('waba.titles.account_edit'), 'account' => $this->find($code)]);
    }

    /** Save changes (an empty API key keeps the stored one). */
    public function update(Request $request, string $code): RedirectResponse
    {
        if (! backpack_user()->can('waba.wacc.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp accounts.');
        }
        $account = $this->accounts->save($this->find($code), $request->all());
        Alert::success(__('waba.flash.account_saved', ['name' => $account->name]))->flash();

        return redirect()->route('waba.accounts.index');
    }

    /** Test the connection (phone number ID + token for Meta, the API key for JS Coretech). */
    public function verify(string $code): RedirectResponse
    {
        if (! backpack_user()->can('waba.wacc.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp accounts.');
        }
        $account = $this->find($code);
        try {
            $profile = $this->accounts->verify($account);
            Alert::success(__('waba.flash.account_connected', [
                'name' => $profile['verified_name'] ?? $account->name,
                'phone' => $profile['display_phone_number'] ?? $account->display_phone,
                'quality' => $profile['quality_rating'] ?? 'n/a',
            ]))->flash();
        } catch (WabaApiException $e) {
            Alert::error(__('waba.flash.account_connect_failed', ['error' => $e->getMessage()]))->flash();
        }

        return redirect()->route('waba.accounts.index');
    }

    /** Delete the account (not while a campaign is scheduled or running on it). */
    public function destroy(string $code): RedirectResponse
    {
        if (! backpack_user()->can('waba.wacc.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp accounts.');
        }
        $account = $this->find($code);
        $this->accounts->delete($account);
        Alert::success(__('waba.flash.account_deleted', ['name' => $account->name]))->flash();

        return redirect()->route('waba.accounts.index');
    }

    /** The account of a code, or 404. */
    private function find(string $code): WabaAccount
    {
        return WabaAccount::query()->where('code', $code)->firstOrFail();
    }
}
