<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-223 / DEC-224 (document manager, phase 1): the folder tree of My Docs, the document's home folder and the details
 * entered at upload (type, reference, issuer, issue date; the expiry date column exists), the renewal chain columns for
 * phase 3, and the permission `utl.docs.fldr` (create / change company folders — granted to selected users by hand).
 * Folders are written only by `App\Services\Platform\Docs\DocFolderService`. Guarded; down() removes only what this adds.
 */
return new class extends Migration
{
    private const PERMISSION = 'utl.docs.fldr';

    /** @var list<string> the document columns this migration adds */
    private const DOC_COLUMNS = ['folder_id', 'doc_type', 'reference_no', 'issuer', 'issue_date', 'previous_version_id', 'renewed_at'];

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_utils_docs_folder')) {
            Schema::create('xlr8_utils_docs_folder', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('parent_id')->nullable()->index();
                $table->string('name', 120);
                $table->string('path', 500)->default('/')->index()->comment('materialised ids, e.g. /1/7/23/ (own id last)');
                $table->unsignedTinyInteger('depth')->default(1);
                $table->unsignedInteger('sort_order')->default(0);
                $table->string('colour', 20)->nullable()->comment('Tabler colour name, e.g. blue');
                $table->string('kind', 10)->default('PERSONAL')->comment('COMPANY (utl.docs.fldr) or PERSONAL (owner only)');
                $table->unsignedBigInteger('owner_id')->nullable()->index();
                $table->timestamps();
                $table->unsignedBigInteger('created_by')->nullable()->index();
                $table->unsignedBigInteger('updated_by')->nullable()->index();
                $table->softDeletes();
                $table->unsignedBigInteger('deleted_by')->nullable()->index();
                $table->index(['kind', 'owner_id', 'parent_id'], 'xlr8_utils_docs_folder_scope_idx');
            });
        }

        if (Schema::hasTable('xlr8_utils_docs_document')) {
            Schema::table('xlr8_utils_docs_document', function (Blueprint $table) {
                if (! Schema::hasColumn('xlr8_utils_docs_document', 'folder_id')) {
                    $table->unsignedBigInteger('folder_id')->nullable()->index()->after('collection');
                }
                if (! Schema::hasColumn('xlr8_utils_docs_document', 'doc_type')) {
                    $table->string('doc_type', 100)->nullable()->index()->after('folder_id')->comment('free text, entered at upload (DEC-224 #8)');
                }
                if (! Schema::hasColumn('xlr8_utils_docs_document', 'reference_no')) {
                    $table->string('reference_no', 100)->nullable()->after('doc_type');
                }
                if (! Schema::hasColumn('xlr8_utils_docs_document', 'issuer')) {
                    $table->string('issuer', 150)->nullable()->after('reference_no');
                }
                if (! Schema::hasColumn('xlr8_utils_docs_document', 'issue_date')) {
                    $table->date('issue_date')->nullable()->after('issuer');
                }
                if (! Schema::hasColumn('xlr8_utils_docs_document', 'previous_version_id')) {
                    $table->unsignedBigInteger('previous_version_id')->nullable()->index()->comment('the copy this one renews (phase 3)');
                }
                if (! Schema::hasColumn('xlr8_utils_docs_document', 'renewed_at')) {
                    $table->dateTime('renewed_at')->nullable()->comment('set when a newer version replaces this copy (phase 3)');
                }
            });
            if (Schema::hasColumn('xlr8_utils_docs_document', 'expiry_date') && ! Schema::hasIndex('xlr8_utils_docs_document', 'xlr8_utils_docs_document_expiry_idx')) {
                Schema::table('xlr8_utils_docs_document', fn (Blueprint $table) => $table->index('expiry_date', 'xlr8_utils_docs_document_expiry_idx'));
            }
        }

        if (Schema::hasTable('xlr8_iam_permissions')) {
            if (! DB::table('xlr8_iam_permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->exists()) {
                DB::table('xlr8_iam_permissions')->insert(['name' => self::PERMISSION, 'guard_name' => 'web', 'module_code' => 'UTL',
                    'process_code' => 'DOCS', 'description' => 'Create and change company folders in My Docs', 'created_at' => now(), 'updated_at' => now()]);
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('xlr8_iam_permissions')) {
            $id = DB::table('xlr8_iam_permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->value('id');
            if ($id) {
                DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $id)->delete();
                DB::table('xlr8_iam_model_has_permissions')->where('permission_id', $id)->delete();
                DB::table('xlr8_iam_permissions')->where('id', $id)->delete();
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        if (Schema::hasTable('xlr8_utils_docs_document')) {
            if (Schema::hasIndex('xlr8_utils_docs_document', 'xlr8_utils_docs_document_expiry_idx')) {
                Schema::table('xlr8_utils_docs_document', fn (Blueprint $table) => $table->dropIndex('xlr8_utils_docs_document_expiry_idx'));
            }
            foreach (self::DOC_COLUMNS as $column) {
                if (Schema::hasColumn('xlr8_utils_docs_document', $column)) {
                    Schema::table('xlr8_utils_docs_document', fn (Blueprint $table) => $table->dropColumn($column));
                }
            }
        }

        Schema::dropIfExists('xlr8_utils_docs_folder');
    }
};
