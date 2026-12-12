<?php

namespace Tests\Feature\Waba;

use App\Models\Waba\WabaMessage;
use App\Services\Platform\Settings\SettingsService;
use App\Services\Waba\WabaEnquiryLinkService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * DEC-369 (WhatsApp meeting 05-12, to-do 1.133): only an "Interested" reply opens a campaign enquiry — the reply texts
 * come from Settings `whatsapp.interested_replies` (the button master until the WhatsApp team's list arrives) and the
 * rule can be switched off with `whatsapp.interested_only`.
 */
class InterestedReplyTest extends TestCase
{
    use DatabaseTransactions;

    private function message(string $body, string $type = 'button'): WabaMessage
    {
        return new WabaMessage(['direction' => 'IN', 'type' => $type, 'body' => $body]);
    }

    public function test_the_interested_button_or_the_same_words_count_and_other_replies_do_not(): void
    {
        $links = app(WabaEnquiryLinkService::class);

        $this->assertTrue($links->isInterested($this->message('Interested')));
        $this->assertTrue($links->isInterested($this->message('  INTERESTED ', 'text')), 'typed, case and spaces ignored');
        $this->assertFalse($links->isInterested($this->message('Not interested')));
        $this->assertFalse($links->isInterested($this->message('Stop')));
        $this->assertFalse($links->isInterested($this->message('', 'image')));
        $this->assertTrue($links->isInterested(null), 'a re-check without a message keeps the old behaviour');
    }

    public function test_the_reply_list_and_the_switch_come_from_settings(): void
    {
        $links = app(WabaEnquiryLinkService::class);
        app(SettingsService::class)->set('whatsapp.interested_replies', ['I am interested', 'Book a test drive']);

        $this->assertTrue($links->isInterested($this->message('Book a  test drive')));
        $this->assertFalse($links->isInterested($this->message('Interested')), 'only the listed texts');

        app(SettingsService::class)->set('whatsapp.interested_only', false);
        $this->assertTrue($links->isInterested($this->message('Price?')), 'switched off: every reply opens an enquiry');
    }
}
