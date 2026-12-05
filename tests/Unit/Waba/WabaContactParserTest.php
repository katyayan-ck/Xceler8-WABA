<?php

namespace Tests\Unit\Waba;

use App\Services\Waba\WabaContactParser;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** WABA module: campaign contacts from pasted text / spreadsheet rows (no database). */
class WabaContactParserTest extends TestCase
{
    private WabaContactParser $parser;

    protected function setUp(): void
    {
        parent::setUp();
        config(['waba.default_country_code' => '91', 'waba.max_recipients' => 50000]);
        $this->parser = new WabaContactParser;
    }

    public function test_phone_numbers_are_normalised_to_country_code_digits(): void
    {
        $this->assertSame('919876543210', $this->parser->normalisePhone('9876543210'));
        $this->assertSame('919876543210', $this->parser->normalisePhone('+91 98765-43210'));
        $this->assertSame('919876543210', $this->parser->normalisePhone('09876543210'));
        $this->assertSame('919876543210', $this->parser->normalisePhone('919876543210'));
        $this->assertSame('971501234567', $this->parser->normalisePhone('+971 50 123 4567'));
        $this->assertSame('971501234567', $this->parser->normalisePhone('00971501234567'));
        $this->assertNull($this->parser->normalisePhone('12345'));
        $this->assertNull($this->parser->normalisePhone('911234567890'));   // Indian mobiles start with 6–9
        $this->assertNull($this->parser->normalisePhone('abc'));
    }

    public function test_pasted_tab_separated_rows_with_a_header_keep_the_extra_columns(): void
    {
        $r = $this->parser->fromText("Name\tMobile No\tModel\nAmit\t9876543210\tThar\nNeha\t98123 45678\tXUV 3XO\nBad\t123\tX\nAmit again\t+91 9876543210\tThar");

        $this->assertSame(['Model'], $r['columns']);
        $this->assertCount(2, $r['rows']);
        $this->assertSame(['phone' => '919876543210', 'name' => 'Amit', 'data' => ['Model' => 'Thar']], $r['rows'][0]);
        $this->assertSame('919812345678', $r['rows'][1]['phone']);
        $this->assertSame(1, $r['duplicates']);
        $this->assertSame([['line' => 4, 'value' => '123', 'reason' => 'not a valid mobile number']], $r['invalid']);
    }

    public function test_pasted_numbers_without_a_header_use_phone_name_var_columns(): void
    {
        $r = $this->parser->fromText("9876543210, Amit, 25000\n9812345678");

        $this->assertSame(['var1'], $r['columns']);
        $this->assertSame(['phone' => '919876543210', 'name' => 'Amit', 'data' => ['var1' => '25000']], $r['rows'][0]);
        $this->assertSame(['phone' => '919812345678', 'name' => null, 'data' => ['var1' => '']], $r['rows'][1]);
    }

    public function test_a_single_column_of_numbers(): void
    {
        $r = $this->parser->fromText("9876543210\n9812345678\n");

        $this->assertSame([], $r['columns']);
        $this->assertSame(['919876543210', '919812345678'], array_column($r['rows'], 'phone'));
        $this->assertNull($r['rows'][0]['name']);
    }

    public function test_spreadsheet_numbers_read_as_floats_keep_all_digits(): void
    {
        $r = $this->parser->parse([['Phone', 'Customer Name', 'Offer'], [9876543210.0, 'Amit', 'Rs 5,000 off'], [919812345678, 'Neha', null]]);

        $this->assertSame(['919876543210', '919812345678'], array_column($r['rows'], 'phone'));
        $this->assertSame(['Amit', 'Neha'], array_column($r['rows'], 'name'));
        $this->assertSame(['Offer'], $r['columns']);
    }

    public function test_a_list_without_any_valid_number_is_refused(): void
    {
        $this->expectException(ValidationException::class);
        $this->parser->fromText("Name\tPhone\nAmit\t123");
    }
}
