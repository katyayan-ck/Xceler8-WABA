<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Platform\Privacy\IdentifierRekeyService;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * DEC-218 / U-5: after a reference copy from another server is loaded, re-encrypt its Aadhaar / PAN with this server's
 * `APP_KEY` (they were encrypted with the source's, D-10). Reports only, unless `--apply`:
 * `php artisan privacy:rekey-identifiers --apply` (asks for the source key; `--from-key=` for scripts).
 */
class RekeyIdentifiersCommand extends Command
{
    protected $signature = 'privacy:rekey-identifiers {--from-key= : the source server\'s APP_KEY (asked when not given)} {--apply : write the changes}';

    protected $description = 'Re-encrypt Aadhaar / PAN copied from another server with this server\'s key';

    /** Report (and with --apply, write) the re-encryption. */
    public function handle(IdentifierRekeyService $rekey): int
    {
        $key = (string) ($this->option('from-key') ?: $this->secret('The source server\'s APP_KEY'));
        try {
            $out = $rekey->run($key, (bool) $this->option('apply'));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info(sprintf('%s: %d re-encrypted from the source key, %d already readable here, %d plain encrypted, %d unreadable by either key.',
            $this->option('apply') ? 'Applied' : 'Dry run', $out['rekeyed'], $out['already'], $out['plain'], $out['unreadable']));

        return $out['unreadable'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
