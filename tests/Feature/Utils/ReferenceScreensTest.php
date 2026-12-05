<?php

namespace Tests\Feature\Utils;

use App\Models\User;
use App\Models\Utilities\LabelOverride;
use App\Models\Vehicle\Pricing\SheetHeader;
use App\Services\Utils\LabelOverrideService;
use App\Services\Utils\SynonymService;
use App\Services\Vehicle\Pricing\SheetHeaderService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use OwenIt\Auditing\Models\Audit;
use Tests\TestCase;

/**
 * DEC-212: Utilities → Synonyms / Workbook headers / Form labels — what used to change only by command, migration or
 * code. Viewing needs `utl.settings.vw`, changing `utl.settings.mg`; each change takes effect at once (caches cleared)
 * and is audited; the guards hold (a title names one column, a required column stays on, only real labels).
 */
class ReferenceScreensTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        config(['audit.console' => true]);   // auditing is off for console runs by default (AuditTrailTest)
    }

    private function as(string ...$permissions): static
    {
        $user = User::create(['username' => 'ref_'.uniqid(), 'password' => bcrypt('password'), 'user_type' => 'Emp', 'is_active' => 1]);
        $user->givePermissionTo($permissions);
        $this->flushSession();
        $this->app['auth']->guard('backpack')->setUser($user->fresh());

        return $this;
    }

    public function test_the_screens_open_with_the_view_permission_only(): void
    {
        foreach (['utils.synonyms.index', 'utils.workbook-headers.index', 'utils.form-labels.index'] as $route) {
            $this->as('sls.bkng.vw')->get(route($route))->assertForbidden();
            $this->as('utl.settings.vw')->get(route($route))->assertOk();
        }
        $header = SheetHeader::query()->firstOrFail();
        $this->as('utl.settings.vw')->post(route('utils.synonyms.save'), ['entity_type' => 'Branch', 'canonical' => 'X', 'synonyms' => 'Y', 'action' => 'ADD'])->assertForbidden();
        $this->as('utl.settings.vw')->put(route('utils.workbook-headers.update', $header->id), ['label' => 'X'])->assertForbidden();
        $this->as('utl.settings.vw')->post(route('utils.form-labels.save', 'vehicle'), ['labels' => []])->assertForbidden();
    }

    public function test_a_synonym_added_and_removed_on_the_screen_takes_effect_at_once(): void
    {
        $synonyms = app(SynonymService::class);
        $this->assertNull($synonyms->getSynonym('Branch', 'ZZTESTTOWN'));

        $this->as('utl.settings.vw', 'utl.settings.mg')
            ->post(route('utils.synonyms.save'), ['entity_type' => 'Branch', 'canonical' => 'ZZB', 'synonyms' => 'ZZTESTTOWN, ZZ TEST TOWN', 'action' => 'ADD'])
            ->assertRedirect(route('utils.synonyms.index'));
        $this->assertSame('ZZB', $synonyms->getSynonym('Branch', 'zztesttown'));
        $this->get(route('utils.synonyms.index'))->assertOk()->assertSee('ZZTESTTOWN');

        $this->post(route('utils.synonyms.remove'), ['entity_type' => 'Branch', 'synonym' => 'ZZTESTTOWN'])->assertRedirect();
        $this->assertNull($synonyms->getSynonym('Branch', 'ZZTESTTOWN'));
        $this->assertSame('ZZB', $synonyms->getSynonym('Branch', 'ZZ TEST TOWN'));

        $this->post(route('utils.synonyms.save'), ['entity_type' => 'Nonsense', 'canonical' => 'A', 'synonyms' => 'B', 'action' => 'ADD'])
            ->assertSessionHasErrors('entity_type');
    }

    public function test_a_header_alias_is_used_by_the_importer_and_the_guards_hold(): void
    {
        [$one, $two] = SheetHeader::query()->where('sheet_code', 'PRICE_LIST_PV')->active()->ordered()->take(2)->get()->all();
        $headers = app(SheetHeaderService::class);
        $headers->labelMap('PRICE_LIST_PV');   // warm the cache: the save must clear it

        $this->as('utl.settings.vw', 'utl.settings.mg')
            ->put(route('utils.workbook-headers.update', $one->id), [
                'label' => $one->label, 'aliases' => "Zz Renamed Column\nzz other", 'data_type' => $one->data_type,
                'is_required' => $one->is_required ? '1' : '', 'is_active' => '1', 'sort_order' => $one->sort_order,
            ])->assertRedirect()->assertSessionHasNoErrors();
        [$index, $map] = $headers->findHeaderRow('PRICE_LIST_PV', [['ZZ RENAMED COLUMN*', $two->label]]);
        $this->assertSame(0, $map[$one->field_code] ?? null, 'the new title maps to the field');
        $this->assertTrue(Audit::query()->where('auditable_type', SheetHeader::class)->where('auditable_id', $one->id)->exists());

        // a title of another column is refused
        $this->put(route('utils.workbook-headers.update', $one->id), [
            'label' => $one->label, 'aliases' => $two->label, 'is_active' => '1', 'is_required' => $one->is_required ? '1' : '',
            'sort_order' => $one->sort_order,
        ])->assertSessionHasErrors('aliases');

        // a required column cannot be switched off
        $this->put(route('utils.workbook-headers.update', $one->id), [
            'label' => $one->label, 'is_required' => '1', 'sort_order' => $one->sort_order,
        ])->assertSessionHasErrors('is_active');
        $this->assertNotNull($index);
    }

    public function test_a_label_override_replaces_the_file_text_and_clearing_restores_it(): void
    {
        $labels = app(LabelOverrideService::class);
        $key = array_key_first($labels->editable()['vehicle']);
        $fileText = $labels->editable()['vehicle'][$key];
        $param = str_replace('.', '__', $key);

        $this->as('utl.settings.vw', 'utl.settings.mg')
            ->post(route('utils.form-labels.save', 'vehicle'), ['labels' => [$param => 'Zz Custom Label', 'fields__no_such_key' => 'x']])
            ->assertRedirect(route('utils.form-labels.index', ['area' => 'vehicle']));
        $this->assertSame(1, LabelOverride::query()->where('group', 'vehicle')->count(), 'unknown keys are ignored');
        app('translator')->setLoaded([]);
        $this->assertSame('Zz Custom Label', __('vehicle.'.$key));
        $this->get(route('utils.form-labels.index', ['area' => 'vehicle']))->assertOk()->assertSee('Zz Custom Label');

        $this->post(route('utils.form-labels.save', 'vehicle'), ['labels' => [$param => '']])->assertRedirect();
        app('translator')->setLoaded([]);
        $this->assertSame($fileText, __('vehicle.'.$key));
        $this->assertSame(0, LabelOverride::query()->where('group', 'vehicle')->count());
    }
}
