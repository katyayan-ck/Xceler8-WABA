<?php

namespace Tests\Feature\Vehicle;

use App\Models\Vehicle\Color;
use App\Models\Vehicle\Variant;
use App\Services\Vehicle\ColorService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * DEC-177 (to-do 1.61): vehicle colours are written only through ColorService — its fields format the values (code /
 * hex upper-case, name Title Case), refuse unknown references and keep the code fixed once saved. The colour master
 * screen was retired (DEC-216, D-15); the service stays for the lead form's colour reference.
 */
class ColorServiceTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array<string, string> a live vehicle's segment / sub-segment / model / variant codes */
    private function vehicle(): array
    {
        $variant = Variant::query()->whereNotNull('sub_segment_code')->whereRaw('CHAR_LENGTH(code) <= 20')->whereRaw('CHAR_LENGTH(model_code) <= 30')
            ->whereHas('vehicleModel')->first() ?? $this->markTestSkipped('no live variant in this copy');

        return ['segment_code' => (string) $variant->segment_code, 'sub_segment_code' => (string) $variant->sub_segment_code,
            'model_code' => (string) $variant->model_code, 'variant_code' => (string) $variant->code];
    }

    public function test_the_service_formats_values_and_keeps_the_code_fixed(): void
    {
        $code = 'Z'.strtoupper(substr(uniqid(), -3));
        $service = app(ColorService::class);
        $color = $service->create($this->vehicle() + ['code' => strtolower($code), 'name' => 'deep  <b>red</b>', 'hex_code' => '#b00020', 'is_active' => 1]);
        $this->assertSame([$code, 'Deep Red', '#B00020', true], [$color->code, $color->name, $color->hex_code, (bool) $color->is_active]);

        $service->update($color, ['code' => 'OTHER', 'name' => 'deep blue', 'hex_code' => '#00f']);
        $color->refresh();
        $this->assertSame([$code, 'Deep Blue', '#00F'], [$color->code, $color->name, $color->hex_code], 'the code never changes');
    }

    public function test_unknown_references_and_missing_values_are_refused(): void
    {
        try {
            app(ColorService::class)->create(['segment_code' => 'NOPE', 'sub_segment_code' => 'NOPE', 'model_code' => 'NOPE', 'variant_code' => 'NOPE', 'code' => 'ZQX']);
            $this->fail('the service accepted unknown references');
        } catch (ValidationException $e) {
            foreach (['segment_code', 'sub_segment_code', 'model_code', 'variant_code', 'name'] as $field) {
                $this->assertArrayHasKey($field, $e->errors());
            }
        }
        $this->assertFalse(Color::query()->where('code', 'ZQX')->exists());
    }
}
