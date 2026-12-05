<?php

namespace Tests\Feature\Platform;

use App\Models\Admin\Person;
use App\Services\Person\PersonRecordService;
use App\Services\Platform\Privacy\IdentifierRekeyService;
use App\Support\Privacy\BlindIndex;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * DEC-218 / U-5: Aadhaar / PAN copied from another server (encrypted with its APP_KEY) are re-encrypted with this
 * server's key and re-indexed; a dry run writes nothing; a wrong source key is refused.
 */
class IdentifierRekeyTest extends TestCase
{
    use DatabaseTransactions;

    public function test_values_encrypted_with_the_source_key_are_re_encrypted_and_re_indexed(): void
    {
        $sourceKey = Encrypter::generateKey((string) config('app.cipher'));
        $source = new Encrypter($sourceKey, (string) config('app.cipher'));
        $person = app(PersonRecordService::class)->create(['display_name' => 'Rekey Person']);
        // as a reference copy would bring it: the source's ciphertext and a hash that means nothing here
        Person::withTrashed()->whereKey($person->id)->toBase()->update(['pan_no' => $source->encryptString('FGHIJ5678K'), 'pan_hash' => str_repeat('0', 64)]);

        $dry = app(IdentifierRekeyService::class)->run('base64:'.base64_encode($sourceKey), apply: false);
        $this->assertGreaterThanOrEqual(1, $dry['rekeyed']);
        $this->assertSame(str_repeat('0', 64), Person::withTrashed()->whereKey($person->id)->toBase()->value('pan_hash'), 'a dry run writes nothing');

        app(IdentifierRekeyService::class)->run('base64:'.base64_encode($sourceKey), apply: true);

        $this->assertSame('FGHIJ5678K', Person::withTrashed()->find($person->id)?->pan_no);
        $this->assertSame(BlindIndex::of('pan', 'FGHIJ5678K'), Person::withTrashed()->whereKey($person->id)->toBase()->value('pan_hash'));
    }

    public function test_an_invalid_source_key_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(IdentifierRekeyService::class)->run('not-a-key', apply: false);
    }
}
