{{--
    WABA module: a WhatsApp message bubble for a template. $template (WabaTemplate), $body (text to show; variables are
    highlighted), optional $mediaUrl (image header sample).
--}}
@php
    $render = fn (string $text) => preg_replace(
        ['/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/', '/\*([^*\n]+)\*/', '/(?<![A-Za-z0-9])_([^_\n]+)_(?![A-Za-z0-9])/', '/~([^~\n]+)~/'],
        ['<span class="waba-var">{{$1}}</span>', '<strong>$1</strong>', '<em>$1</em>', '<s>$1</s>'],
        e($text),
    );
    $mediaIcon = ['IMAGE' => 'la-image', 'VIDEO' => 'la-video', 'DOCUMENT' => 'la-file-pdf'][$template->header_type] ?? null;
@endphp
<div class="waba-phone">
    <div class="waba-bubble">
        @if ($mediaIcon)
            <div class="waba-bubble-media">
                @if (($mediaUrl ?? null) && $template->header_type === 'IMAGE')
                    <img src="{{ $mediaUrl }}" alt="Header image">
                @else
                    <i class="la {{ $mediaIcon }}"></i>
                @endif
            </div>
        @elseif ($template->header_type === 'TEXT' && $template->header_text)
            <div class="waba-bubble-header">{!! $render($template->header_text) !!}</div>
        @endif
        <div class="waba-bubble-body">{!! $render((string) $body) !!}</div>
        @if ($template->footer_text)
            <div class="waba-bubble-footer">{{ $template->footer_text }}</div>
        @endif
    </div>
    @if ($template->buttons)
        <div class="waba-bubble-buttons">
            @foreach ($template->buttons as $b)
                <span><i class="la {{ ['URL' => 'la-external-link-alt', 'PHONE_NUMBER' => 'la-phone'][$b['type'] ?? ''] ?? 'la-reply' }} me-1"></i>{{ $b['text'] ?? '' }}</span>
            @endforeach
        </div>
    @endif
</div>
