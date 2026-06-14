<?php

namespace Tests\Feature;

use App\Services\TicketDeliveryService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Guards the "ticket delivery uses the approved template" contract.
 *
 * These assertions are DB-free on purpose: the WhatsApp send path is a pure
 * outbound HTTP call, so faking the HTTP client lets us prove the exact
 * template name + message shape Meta receives without standing up the schema.
 */
class WhatsAppTicketTemplateTest extends TestCase
{
    public function test_ticket_template_config_defaults_to_clean_final(): void
    {
        $this->assertSame('ticket_clean_final', config('whatsapp.ticket_template'));
    }

    public function test_send_template_posts_the_ticket_clean_final_template(): void
    {
        Http::fake([
            '*' => Http::response(['messages' => [['id' => 'wamid.test']]], 200),
        ]);

        app(TicketDeliveryService::class)->sendTemplate('+20 100 123 4567');

        Http::assertSent(function ($request) {
            $body = $request->data();

            return ($body['messaging_product'] ?? null) === 'whatsapp'
                // It MUST be a template send (works outside Meta's 24h window),
                // never a free-form image/text message.
                && ($body['type'] ?? null) === 'template'
                && ($body['template']['name'] ?? null) === 'ticket_clean_final'
                && ($body['template']['name'] ?? null) === config('whatsapp.ticket_template');
        });
    }
}
