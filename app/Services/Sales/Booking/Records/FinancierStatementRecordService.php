<?php

declare(strict_types=1);

namespace App\Services\Sales\Booking\Records;

use App\Models\Module\Finance\FinancierStatement;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;

/**
 * Financier statement lines pulled from the finance Google sheet (`xlr8_financer_statement`) — their only write path (DEC-177, to-do 1.61, BT-094). The booking workflow services
 * (`App\Services\Sales\Booking\Booking*Service`) keep the business rules and call this service to save: `save($model)`
 * after setting attributes, or `create()` / `update()` / `upsert()`.
 *
 * The fields are the live columns with the checks MySQL strict mode already applied (length, number, date), values
 * trimmed, and a blank kept as '' (the legacy code and lists compare with ''); NOT NULL columns without a default get
 * '' / 0 so a save that worked before still works. No new required field — the workflow services validate their forms.
 *
 * @extends EntityService<FinancierStatement>
 */
final class FinancierStatementRecordService extends EntityService
{
    protected function model(): string
    {
        return FinancierStatement::class;
    }

    protected function naturalKey(): array
    {
        return ['id'];
    }

    /** Field definitions (the live columns of the table). */
    public function fields(): array
    {
        $text = fn (string $name, int $max) => Field::text($name, $max)->keepBlank();
        $longText = fn (string $name) => Field::make($name)->transform('trim')->rules('string')->keepBlank();

        return [
            $text('financier_code', 50)->default(''),
            Field::make('trans_date')->rules('date'),
            $text('trans_description', 150)->default(''),
            $text('trans_type', 5)->default(''),
            $text('do_no', 150)->default(''),
            Field::make('debit_amount')->rules('numeric'),
            Field::make('credit_amount')->rules('numeric'),
            Field::make('running_balance')->rules('numeric'),
            Field::make('status')->rules('numeric'),
            Field::make('created_by')->rules('numeric'),
            Field::make('updated_by')->rules('numeric'),
            Field::make('deleted_by')->rules('numeric'),
        ];
    }
}
