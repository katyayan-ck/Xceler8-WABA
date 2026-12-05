<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Platform\Docs\DocFolderService;
use Illuminate\Console\Command;

/**
 * DEC-224 #4: turns the library paths (Entity → Location → Category → Sub → Item → FY) of unfiled library files into
 * My Docs company folders and files each document in its deepest folder. Idempotent: folders of the same name are
 * reused and filed documents are left alone; the path columns stay. Run once after the deploy of the document manager.
 *
 *   php artisan docs:folders-from-paths
 */
class DocsFoldersFromPaths extends Command
{
    protected $signature = 'docs:folders-from-paths';

    protected $description = 'Turn the document library paths into My Docs company folders (DEC-224)';

    /** `docs:folders-from-paths`: build the folders, file the documents and report the counts. */
    public function handle(DocFolderService $folders): int
    {
        $result = $folders->fromLibraryPaths();
        $this->info("{$result['folders']} folder(s) created; {$result['documents']} document(s) filed.");

        return self::SUCCESS;
    }
}
