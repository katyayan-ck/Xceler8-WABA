{{--
    DEC-357: template picker of the floating chat window — the template, its text as a WhatsApp bubble, an input per
    variable (names as the inbox form: values[body:1]) and the header file for a picture / video / document template.
    $templates (WabaInboxService::templateOptions), $tplJson (closure → JSON for the script), $idPrefix.
--}}
<div data-rchat-tpl-box data-rchat-templates="{{ $tplJson($templates) }}">
    <label class="form-label small mb-0" for="{{ $idPrefix }}Code">Template</label>
    <select name="template_code" id="{{ $idPrefix }}Code" class="form-select form-select-sm" required data-rchat-tpl>
        @foreach ($templates as $t)
            <option value="{{ $t['code'] }}">{{ $t['name'] }} · {{ $t['language'] }}{{ empty($t['default']) ? '' : ' · default' }}</option>
        @endforeach
    </select>
    <div class="xl-rchat-preview mt-2"><div class="waba-bubble"><div class="waba-bubble-body" data-rchat-tpl-text></div></div></div>
    <div class="row g-1 mt-1" data-rchat-tpl-vars></div>
    <div class="mt-2 d-none" data-rchat-tpl-file>
        <label class="form-label small mb-0" for="{{ $idPrefix }}File">Header file</label>
        <x-ui.upload name="header_file" id="{{ $idPrefix }}File" accept=".jpg,.jpeg,.png,.mp4,.3gp,.pdf" :max-kb="102400" class="form-control-sm" />
    </div>
</div>
