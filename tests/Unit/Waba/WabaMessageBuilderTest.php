<?php

namespace Tests\Unit\Waba;

use App\Exceptions\Waba\MissingValueException;
use App\Exceptions\Waba\WabaApiException;
use App\Models\Waba\WabaCampaign;
use App\Models\Waba\WabaCampaignRecipient;
use App\Models\Waba\WabaTemplate;
use App\Services\Waba\WabaCampaignService;
use App\Services\Waba\WabaTemplateService;
use Tests\TestCase;

/** WABA module: template payload for Meta, placeholder discovery, and per-recipient message components (no database). */
class WabaMessageBuilderTest extends TestCase
{
    private function template(array $attrs = []): WabaTemplate
    {
        return (new WabaTemplate)->forceFill($attrs + [
            'name' => 'diwali_offer', 'language' => 'en', 'category' => 'MARKETING', 'parameter_format' => 'POSITIONAL',
            'header_type' => 'TEXT', 'header_text' => 'Hello {{1}}', 'header_example' => 'Amit',
            'body_text' => 'Hi {{1}}, get {{2}} on the {{3}}.', 'body_examples' => ['Amit', 'Rs 5,000 off', 'Thar'],
            'footer_text' => 'Reply STOP to opt out',
            'buttons' => [['type' => 'QUICK_REPLY', 'text' => 'Stop promotions'], ['type' => 'URL', 'text' => 'Book', 'url' => 'https://example.com/{{1}}', 'example' => 'https://example.com/thar']],
            'status' => 'APPROVED',
        ]);
    }

    public function test_components_for_template_creation(): void
    {
        $components = app(WabaTemplateService::class)->components($this->template());

        $this->assertSame(['type' => 'HEADER', 'format' => 'TEXT', 'text' => 'Hello {{1}}', 'example' => ['header_text' => ['Amit']]], $components[0]);
        $this->assertSame(['type' => 'BODY', 'text' => 'Hi {{1}}, get {{2}} on the {{3}}.', 'example' => ['body_text' => [['Amit', 'Rs 5,000 off', 'Thar']]]], $components[1]);
        $this->assertSame(['type' => 'FOOTER', 'text' => 'Reply STOP to opt out'], $components[2]);
        $this->assertSame('BUTTONS', $components[3]['type']);
        $this->assertSame(['type' => 'URL', 'text' => 'Book', 'url' => 'https://example.com/{{1}}', 'example' => ['https://example.com/thar']], $components[3]['buttons'][1]);
    }

    public function test_placeholders_cover_header_body_and_dynamic_url_buttons(): void
    {
        $keys = array_column(app(WabaTemplateService::class)->placeholders($this->template()), 'key');

        $this->assertSame(['header.1', 'body.1', 'body.2', 'body.3', 'button.1'], $keys);
    }

    public function test_default_map_uses_matching_then_next_columns(): void
    {
        $map = app(WabaCampaignService::class)->defaultMap($this->template(['header_type' => 'NONE', 'buttons' => null]), ['Offer', 'Model']);

        $this->assertSame(['source' => 'column', 'value' => 'Offer', 'fallback' => null], $map['body.1']);
        $this->assertSame(['source' => 'column', 'value' => 'Model', 'fallback' => null], $map['body.2']);
        $this->assertSame(['source' => 'name', 'value' => null, 'fallback' => 'Customer'], $map['body.3']);
    }

    public function test_recipient_components_fill_every_variable(): void
    {
        $campaign = (new WabaCampaign)->forceFill(['variable_map' => [
            'header.1' => ['source' => 'name', 'value' => null, 'fallback' => 'there'],
            'body.1' => ['source' => 'name', 'value' => null, 'fallback' => 'Customer'],
            'body.2' => ['source' => 'column', 'value' => 'Offer', 'fallback' => null],
            'body.3' => ['source' => 'static', 'value' => "Thar\nRoxx", 'fallback' => null],
            'button.1' => ['source' => 'phone', 'value' => null, 'fallback' => null],
        ]]);
        $campaign->setRelation('template', $this->template());
        $recipient = (new WabaCampaignRecipient)->forceFill(['phone' => '919876543210', 'name' => '', 'data' => ['Offer' => 'Rs 5,000 off']]);

        $components = app(WabaCampaignService::class)->components($campaign, $recipient);

        $this->assertSame([
            ['type' => 'header', 'parameters' => [['type' => 'text', 'text' => 'there']]],
            ['type' => 'body', 'parameters' => [
                ['type' => 'text', 'text' => 'Customer'],          // empty name → fallback
                ['type' => 'text', 'text' => 'Rs 5,000 off'],
                ['type' => 'text', 'text' => 'Thar Roxx'],         // line breaks are not allowed in parameters
            ]],
            ['type' => 'button', 'sub_type' => 'url', 'index' => '1', 'parameters' => [['type' => 'text', 'text' => '+919876543210']]],
        ], $components);
    }

    public function test_media_header_and_named_parameters(): void
    {
        $template = $this->template(['header_type' => 'DOCUMENT', 'header_text' => null, 'parameter_format' => 'NAMED',
            'body_text' => 'Dear {{customer_name}}, your brochure is attached.', 'buttons' => null]);
        $campaign = (new WabaCampaign)->forceFill(['header_media_id' => '12345', 'header_media_name' => 'brochure.pdf',
            'variable_map' => ['body.customer_name' => ['source' => 'name', 'value' => null, 'fallback' => null]]]);
        $campaign->setRelation('template', $template);

        $components = app(WabaCampaignService::class)->components($campaign, (new WabaCampaignRecipient)->forceFill(['phone' => '919876543210', 'name' => 'Neha']));

        $this->assertSame(['type' => 'header', 'parameters' => [['type' => 'document', 'document' => ['id' => '12345', 'filename' => 'brochure.pdf']]]], $components[0]);
        $this->assertSame(['type' => 'body', 'parameters' => [['type' => 'text', 'text' => 'Neha', 'parameter_name' => 'customer_name']]], $components[1]);
    }

    public function test_an_empty_value_without_fallback_fails_the_recipient(): void
    {
        $campaign = (new WabaCampaign)->forceFill(['variable_map' => ['body.1' => ['source' => 'column', 'value' => 'Offer', 'fallback' => null]]]);
        $campaign->setRelation('template', $this->template(['header_type' => 'NONE', 'body_text' => 'Get {{1}}', 'body_examples' => ['x'], 'buttons' => null]));

        $this->expectException(MissingValueException::class);
        app(WabaCampaignService::class)->components($campaign, (new WabaCampaignRecipient)->forceFill(['phone' => '919876543210', 'data' => ['Offer' => '  ']]));
    }

    public function test_meta_errors_are_classified(): void
    {
        $limit = WabaApiException::fromResponse(400, ['error' => ['message' => 'Rate limit hit', 'code' => 130429]]);
        $auth = WabaApiException::fromResponse(401, ['error' => ['message' => 'Error validating access token', 'code' => 190]]);
        $other = WabaApiException::fromResponse(400, ['error' => ['message' => '(#131026) Message undeliverable', 'code' => 131026, 'error_data' => ['details' => 'Receiver is not on WhatsApp']]]);

        $this->assertTrue($limit->isRateLimit());
        $this->assertTrue($auth->isAuthError());
        $this->assertFalse($other->isRateLimit() || $other->isAuthError());
        $this->assertSame('Receiver is not on WhatsApp', $other->getMessage());
    }

    public function test_template_imported_from_meta(): void
    {
        $fields = app(WabaTemplateService::class)->fromMeta([
            'id' => '987', 'name' => 'welcome', 'language' => 'en_US', 'status' => 'APPROVED', 'category' => 'MARKETING',
            'components' => [
                ['type' => 'HEADER', 'format' => 'IMAGE', 'example' => ['header_handle' => ['4::abc']]],
                ['type' => 'BODY', 'text' => 'Hi {{1}}', 'example' => ['body_text' => [['Amit']]]],
                ['type' => 'BUTTONS', 'buttons' => [['type' => 'QUICK_REPLY', 'text' => 'Stop']]],
            ],
        ]);

        $this->assertSame('IMAGE', $fields['header_type']);
        $this->assertSame('Hi {{1}}', $fields['body_text']);
        $this->assertSame(['Amit'], $fields['body_examples']);
        $this->assertSame([['type' => 'QUICK_REPLY', 'text' => 'Stop']], $fields['buttons']);
        $this->assertSame('APPROVED', $fields['status']);
    }
}
