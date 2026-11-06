<?php

declare(strict_types=1);

namespace OndeVai\Tests\Http;

/**
 * Acceptance criteria that were only covered by hand or only in the services (gaps found in the
 * coverage table in docs/TESTING.md): what the pages actually show.
 */
final class PageContentTest extends HttpTestCase
{
    /** html_entity_decode, so the test reads the text as a visitor sees it. */
    private function text(HttpResponse $response): string
    {
        return html_entity_decode($response->body, ENT_QUOTES | ENT_HTML5);
    }

    public function testRequestDetailShowsEveryItemWithItsBrandRule(): void
    {
        // US-07/08: request 1 (Fernanda, building group) seen by Inês before accepting
        $page = $this->text($this->as('ines@example.com')->get('/bring-along/requests/1'));

        $this->assertStringContainsString('Mimosa · other brand is fine', $page);
        $this->assertStringContainsString('Bimbo · only this brand', $page);
        $this->assertStringContainsString('Bananas da Madeira (1 kg)', $page);
        $this->assertStringContainsString('Delta · only this brand', $page);
        $this->assertStringNotContainsString('Rua Brito Capelo 210', $page, 'never the address before accepting');
    }

    public function testTheSecondHelperSeesThatSomeoneElseWasFaster(): void
    {
        // US-09: request 5 (Rui, everyone). Inês accepts first, then Marta tries
        $this->assertSame('/deliveries/5', $this->as('ines@example.com')->post('/bring-along/requests/5/accept')->location());

        $marta = $this->as('marta@example.com');
        $response = $marta->post('/bring-along/requests/5/accept');

        $this->assertSame(303, $response->status);
        $this->assertStringStartsWith('/bring-along', (string) $response->location());
        $this->assertStringContainsString('Someone else just accepted this request.', $this->text($marta->get('/bring-along')));
        $this->assertSame(2, (int) $this->fetchValue('SELECT helper_id FROM assignments WHERE request_id = 5'));
    }

    public function testChangesAreNotSavedWhenAHelperAcceptedDuringEditingAndTheRequesterIsTold(): void
    {
        // US-28: Fernanda has the edit form of request 1 open; meanwhile Inês accepts it
        $fernanda = $this->as('fernanda@example.com');
        $this->assertSame(200, $fernanda->get('/requests/1/edit')->status);
        $this->as('ines@example.com')->post('/bring-along/requests/1/accept');

        $deadline = (new \DateTimeImmutable('+3 days', new \DateTimeZone('Europe/Lisbon')))->format('d/m/Y');
        $response = $fernanda->post('/requests/1/edit', [
            'items' => [['product' => 'Something else entirely', 'brand' => '', 'quantity' => '1', 'rule' => 'other_brand_ok']],
            'stores' => ['1'], 'deadline_date' => $deadline, 'deadline_time' => '18:00', 'everyone' => '1',
        ]);

        $this->assertSame('/requests/1', $response->location());
        $this->assertStringContainsString('Your changes were not saved: this request has already been accepted', $this->text($fernanda->get('/requests/1')));
        $this->assertSame(0, (int) $this->fetchValue("SELECT count(*) FROM request_items WHERE product = 'Something else entirely'"));
        $this->assertFalse($this->fetchValue('SELECT visible_to_all FROM requests WHERE id = 1'), 'visibility unchanged');
    }

    public function testProfileShowsTheAverageRatingAndCount(): void
    {
        // US-25: Inês has one 5-star rating in the seed; Marta has none
        $this->assertStringContainsString('Your rating: ★ 5.0 · 1 rating', $this->text($this->as('ines@example.com')->get('/profile')));
        $this->assertStringContainsString('Your rating: no ratings yet', $this->text($this->as('marta@example.com')->get('/profile')));
    }
}
