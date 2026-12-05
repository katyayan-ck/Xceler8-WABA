<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Waba;

use App\Exceptions\Waba\WabaApiException;
use App\Http\Controllers\Controller;
use App\Models\Waba\WabaAccount;
use App\Models\Waba\WabaTemplate;
use App\Services\Waba\WabaTemplateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Prologue\Alerts\Facades\Alert;

/**
 * WhatsApp → Templates (DEC-291, ported): create, submit for approval, sync from the provider, delete. Rows are
 * addressed by code. Gate: `waba.wtpl.mg`.
 */
class WabaTemplateController extends Controller
{
    /** Inject the template service (the only writer of the templates). */
    public function __construct(private readonly WabaTemplateService $templates) {}

    /** The template list, filtered by account / status / name. */
    public function index(Request $request): View
    {
        if (! backpack_user()->can('waba.wtpl.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp templates.');
        }
        $query = WabaTemplate::query()->with('account')->latest('id');
        if ($request->filled('account')) {
            $query->where('account_code', (string) $request->input('account'));
        }
        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }
        if ($request->filled('q')) {
            $query->where('name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], (string) $request->input('q')).'%');
        }

        return view('admin.waba.templates.index', [
            'title' => __('waba.titles.templates'),
            'templates' => $query->paginate(25)->withQueryString(),
            'accounts' => $this->accountOptions(),
        ]);
    }

    /** The new-template form. */
    public function create(): View|RedirectResponse
    {
        if (! backpack_user()->can('waba.wtpl.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp templates.');
        }
        if (! WabaAccount::query()->where('is_active', true)->exists()) {
            Alert::warning(__('waba.flash.template_need_account'))->flash();

            return redirect()->route('waba.templates.index');
        }

        return $this->form(new WabaTemplate(['category' => 'MARKETING', 'language' => 'en', 'header_type' => 'NONE']), __('waba.titles.template_new'));
    }

    /** Save a new draft; action "submit" also sends it for approval. */
    public function store(Request $request): RedirectResponse
    {
        if (! backpack_user()->can('waba.wtpl.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp templates.');
        }
        $template = $this->templates->save(null, $request->except('header_media'), $request->file('header_media'));

        return $this->afterSave($request, $template);
    }

    /** One template: content, preview, status. */
    public function show(string $code): View
    {
        if (! backpack_user()->can('waba.wtpl.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp templates.');
        }
        $template = $this->find($code);

        return view('admin.waba.templates.show', [
            'title' => $template->name,
            'template' => $template,
            'mediaUrl' => $template->header_media_path ? Storage::disk('public')->url($template->header_media_path) : null,
            'placeholders' => $this->templates->placeholders($template),
        ]);
    }

    /** The edit form (draft or rejected templates only). */
    public function edit(string $code): View|RedirectResponse
    {
        if (! backpack_user()->can('waba.wtpl.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp templates.');
        }
        $template = $this->find($code);
        if (! $template->isEditable()) {
            Alert::warning(__('waba.flash.template_not_editable'))->flash();

            return redirect()->route('waba.templates.show', $code);
        }

        return $this->form($template, __('waba.titles.template_edit'));
    }

    /** Save changes to a draft / rejected template. */
    public function update(Request $request, string $code): RedirectResponse
    {
        if (! backpack_user()->can('waba.wtpl.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp templates.');
        }
        $template = $this->find($code);
        abort_unless($template->isEditable(), 422, 'Only draft or rejected templates can be edited.');
        $template = $this->templates->save($template, $request->except('header_media'), $request->file('header_media'));

        return $this->afterSave($request, $template);
    }

    /** Send the template for approval. */
    public function submit(string $code): RedirectResponse
    {
        if (! backpack_user()->can('waba.wtpl.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp templates.');
        }
        $this->submitTemplate($this->find($code));

        return redirect()->route('waba.templates.show', $code);
    }

    /** Import / refresh the templates of one account (or all active accounts) from the provider. */
    public function sync(Request $request): RedirectResponse
    {
        if (! backpack_user()->can('waba.wtpl.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp templates.');
        }
        $accounts = WabaAccount::query()->where('is_active', true)
            ->when($request->filled('account'), fn ($q) => $q->where('code', (string) $request->input('account')))->get();
        if ($accounts->isEmpty()) {
            Alert::warning(__('waba.flash.template_no_account_to_sync'))->flash();
        }
        foreach ($accounts as $account) {
            try {
                ['created' => $created, 'updated' => $updated] = $this->templates->sync($account);
                Alert::success(__('waba.flash.template_synced', ['account' => $account->name, 'created' => $created, 'updated' => $updated]))->flash();
            } catch (WabaApiException $e) {
                Alert::error(__('waba.flash.template_sync_failed', ['account' => $account->name, 'error' => $e->getMessage()]))->flash();
            }
        }

        return redirect()->route('waba.templates.index', $request->only('account'));
    }

    /** Delete here and at the provider. */
    public function destroy(string $code): RedirectResponse
    {
        if (! backpack_user()->can('waba.wtpl.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp templates.');
        }
        $template = $this->find($code);
        try {
            $this->templates->delete($template);
            Alert::success(__('waba.flash.template_deleted', ['name' => $template->name]))->flash();
        } catch (WabaApiException $e) {
            Alert::error(__('waba.flash.template_delete_refused', ['error' => $e->getMessage()]))->flash();
        }

        return redirect()->route('waba.templates.index');
    }

    /** The template of a code (with its account), or 404. */
    private function find(string $code): WabaTemplate
    {
        return WabaTemplate::query()->with('account')->where('code', $code)->firstOrFail();
    }

    /** The add / edit form. */
    private function form(WabaTemplate $template, string $title): View
    {
        return view('admin.waba.templates.form', [
            'title' => $title,
            'template' => $template,
            'accounts' => $this->accountOptions(true),
            'languages' => (array) config('waba.languages'),
            'mediaUrl' => $template->header_media_path ? Storage::disk('public')->url($template->header_media_path) : null,
        ]);
    }

    /** After a save: submit when asked, else the draft message; then the template page. */
    private function afterSave(Request $request, WabaTemplate $template): RedirectResponse
    {
        if ($request->input('action') === 'submit') {
            $template->load('account');
            $this->submitTemplate($template);
        } else {
            Alert::success(__('waba.flash.template_saved', ['name' => $template->name]))->flash();
        }

        return redirect()->route('waba.templates.show', $template->code);
    }

    /** Submit and flash the outcome. */
    private function submitTemplate(WabaTemplate $template): void
    {
        try {
            $this->templates->submit($template);
            Alert::success(__('waba.flash.template_submitted', ['name' => $template->name, 'status' => $template->status]))->flash();
        } catch (WabaApiException $e) {
            Alert::error(__('waba.flash.template_refused', ['error' => $e->getMessage()]))->flash();
        }
    }

    /**
     * Account code => label.
     *
     * @return array<string, string>
     */
    private function accountOptions(bool $activeOnly = false): array
    {
        return WabaAccount::query()->when($activeOnly, fn ($q) => $q->where('is_active', true))->orderBy('name')->get()
            ->mapWithKeys(fn (WabaAccount $a) => [$a->code => $a->label()])->all();
    }
}
