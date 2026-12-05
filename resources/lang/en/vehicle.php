<?php

/**
 * Vehicle module field labels - single source of truth for validation error
 * messages across all 6 Admin\Vehicle\* sub-modules, per
 * the project UI rules (site date format, labels). Mirrors resources/lang/en/booking.php.
 */
return [

    'fields' => [
        // DEC-092 vehicle content
        'spec_category' => 'Specification category',
        'spec_item' => 'Specification',
        'unit' => 'Unit',
        'sort' => 'Order',
        'feature_group' => 'Feature group',
        'feature' => 'Feature',
        'value' => 'Value',
        'model' => 'Model',
        'variant' => 'Variant',
        'notes' => 'Notes',
        // Shared across most Vehicle sub-modules
        'code' => 'Code',
        // DEC-233 Incomplete / Inactive vehicle lists
        'vehicle_info_file' => 'Vehicle Info workbook',
        // DEC-236 variant = price point
        'stem_code' => 'Model Code (without colour)',
        'colours' => 'Colours',
        'accessories_pack' => 'Accessories Pack',   // DEC-277
        'merged_into' => 'Merged into',
        'vehicles' => 'Vehicles',
        'bulk_values' => 'Values',
        'color_hex' => 'Colour Hex',
        'name' => 'Name',
        'description' => 'Description',
        'is_active' => 'Active Status',
        // DEC-270 WhatsApp phone number ids per team
        'sales_waba_id' => 'Sales WhatsApp ID',
        'service_waba_id' => 'Service WhatsApp ID',
        'insurance_waba_id' => 'Insurance WhatsApp ID',
        'segment_code' => 'Segment',
        'image' => 'Image',
        'sub_segment_code' => 'Sub-Segment',
        'sub_segment_id' => 'Sub-Segment',
        'segment_id' => 'Segment',
        'model_code' => 'Model',
        'variant_code' => 'Variant',

        // Color
        'hex_code' => 'Hex Color Code',

        // Variant
        'body_make_id' => 'Body Make',
        'body_type_id' => 'Body Type',
        'cc_capacity' => 'CC Capacity',
        'csd_index' => 'CSD Index',
        'custom_name' => 'Custom Name',
        'display_name' => 'Display Name',
        'drivetrain' => 'Drivetrain',
        'fuel_type_id' => 'Fuel Type',
        'gvw' => 'GVW',
        'is_csd' => 'CSD Flag',
        'oem_name' => 'OEM Name',
        'permit_id' => 'Permit Type',
        'seating_capacity' => 'Seating Capacity',
        'status_id' => 'Status',
        'taxi_price' => 'Taxi Price',
        'transmission' => 'Transmission',
        'wheels' => 'Number of Wheels',
    ],

    // DEC-233: the vehicle lists of Admin → Vehicles Info
    'lists' => [
        'incomplete' => 'Incomplete Vehicles',
        'inactive' => 'Inactive Vehicles',
        // DEC-272: opened from Run Price List
        'only_new' => 'Showing only the :count new vehicle(s) from Run Price List. Fill every highlighted field and save, then go back to the run and press Analyse again.',
        'show_all' => 'Show all',
        'back_to_run' => 'Back to Run Price List',
    ],

    // DEC-240: the editable grid of the vehicle lists
    'grid' => [
        'save' => 'Save changes',
        'discard' => 'Discard changes',
        'discard_confirm' => 'Discard the unsaved changes?',
        'set_selected' => 'Set for selected',
        'active' => 'Active',
        'active_tip' => 'On = on sale (only when nothing is missing); off = Inactive',
        'incomplete_tip' => 'Fill the missing fields first',
        'pending' => ':count unsaved change(s)',
        'saving' => 'Saving…',
        'leave' => 'There are unsaved changes.',
        'help' => 'Click a cell to edit it (lists open as dropdowns); changed cells are highlighted until you save. A blank cell keeps the stored value. The Active switch takes a vehicle on or off sale — Active only when nothing is missing. To set one value on many rows, select them and use "Set for selected".',
        'locked' => 'Editing is off while an old item-by-item Pricing Process is open.',
    ],

    // Flash messages shown on admin screens (to-do W6): wording lives here, controllers call __('vehicle.flash.key').
    'flash' => [
        // DEC-092 vehicle content
        'content_saved' => 'Saved (:count changed).',
        'content_imported' => 'Import finished: :count values written. See the report below.',
        'item_added' => ':name added to the list.',
        'images_added' => ':count image(s) added.',
        'brochure_saved' => 'Brochure saved.',
        'file_removed' => 'File removed.',
        'import_failed' => 'Import failed: :message',
        // DEC-233 Incomplete / Inactive vehicle lists
        'bulk_edit_done' => ':vehicles vehicle(s) updated — :completed complete, :incomplete still incomplete, :rejected rejected.',
        'vehicle_info_import_queued' => 'Import queued — the progress shows below.',
        'vehicle_info_locked' => 'A Pricing Process is open — complete vehicles on its Vehicle Info step, or finish / discard it first.',
        'brand_updated_successfully' => 'Brand updated successfully!',
        'color_created_successfully' => 'Color created successfully!',
        'color_updated_successfully' => 'Color updated successfully!',
        'excel_file_empty' => 'Excel file is empty.',
        'import_completed' => 'Import Completed → :summary',
        'import_done_with_errors_br_check' => 'Import done with errors → :summary<br>Check laravel.log for failed rows.',
        'no_file_uploaded' => 'No file uploaded!',
        'only_excel_files_xlsx_xls_allowed' => 'Only Excel files (.xlsx, .xls) allowed',
        'segment_created_successfully' => 'Segment created successfully!',
        'segment_updated_successfully' => 'Segment updated successfully!',
        'sub_segment_created_successfully' => 'Sub Segment created successfully!',
        'sub_segment_updated_successfully' => 'Sub Segment updated successfully!',
        'variant_created_successfully' => 'Variant created successfully!',
        'variant_updated_successfully' => 'Variant updated successfully!',
        'vehicle_model_created_successfully' => 'Vehicle Model created successfully!',
        'vehicle_model_updated_successfully' => 'Vehicle Model updated successfully!',
    ],

];
