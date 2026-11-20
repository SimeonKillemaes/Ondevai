<?php

declare(strict_types=1);

namespace OndeVai\Tests\Http;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Nobody can see or change another user's request, delivery, group or rating by changing the URL
 * or the form values. Every attempt answers "not found" (404, so nobody learns which ids exist)
 * and the database is checked to be unchanged.
 *
 * Seed: request 1 open (Fernanda, group 1 only) · 3 accepted (Rui ← Inês) · 4 closed (Fernanda ← Inês, rated)
 * · 7 open (Rui, group 2 only) · 8 delivered (Fernanda ← Inês) · 9 closed (Rui ← Inês, not rated).
 * Group 1 private: Fernanda, Inês. Marta is in no group.
 */
final class CrossUserAccessTest extends HttpTestCase
{
    private const VALID_REQUEST_FORM = [
        'items' => [['product' => 'Sal', 'brand' => '', 'quantity' => '1', 'rule' => 'other_brand_ok']],
        'stores' => ['1'],
        'deadline_date' => '', // filled in below
        'deadline_time' => '18:00',
        'everyone' => '1',
    ];

    /** @return array<string, array{string, string, string}> [user, method, URL] */
    public static function attempts(): array
    {
        return [
            // someone else's request (Rui on Fernanda's)
            'view request' => ['rui', 'GET', '/requests/1'],
            'edit page' => ['rui', 'GET', '/requests/1/edit'],
            'save edit' => ['rui', 'POST', '/requests/1/edit'],
            'cancel page' => ['rui', 'GET', '/requests/1/cancel'],
            'cancel' => ['rui', 'POST', '/requests/1/cancel'],
            'confirm paid' => ['rui', 'POST', '/requests/8/paid'],
            'rate as requester' => ['rui', 'POST', '/requests/4/rating'],
            // a group-only request seen by a non-member (Marta)
            'group request' => ['marta', 'GET', '/bring-along/requests/1'],
            'accept group request' => ['marta', 'POST', '/bring-along/requests/1/accept'],
            'other group request' => ['marta', 'GET', '/bring-along/requests/7'],
            // someone else's delivery (task): Marta on Inês's, and the requester Rui on his own request's delivery page
            'delivery page' => ['marta', 'GET', '/deliveries/3'],
            'delivery page by requester' => ['rui', 'GET', '/deliveries/3'],
            'checklist' => ['marta', 'POST', '/deliveries/3/checklist'],
            'report payment' => ['marta', 'POST', '/deliveries/3/payment'],
            'mark delivered' => ['marta', 'POST', '/deliveries/3/delivered'],
            'nothing available' => ['marta', 'POST', '/deliveries/3/nothing-available'],
            'payment received by requester' => ['fernanda', 'POST', '/deliveries/8/payment-received'],
            'rate as helper' => ['marta', 'POST', '/deliveries/4/rating'],
            // a group you are not in
            'group page' => ['marta', 'GET', '/groups/1'],
            'leave page' => ['marta', 'GET', '/groups/1/leave'],
            'leave' => ['marta', 'POST', '/groups/1/leave'],
            'join private group without link' => ['marta', 'POST', '/groups/1/join'],
            'group page, unknown id' => ['marta', 'GET', '/groups/99999'],
        ];
    }

    #[DataProvider('attempts')]
    public function testSomeoneElsesDataIsNotFoundAndNothingChanges(string $user, string $method, string $url): void
    {
        $client = $this->as("$user@example.com");
        $before = $this->fingerprint();

        $response = $method === 'GET' ? $client->get($url) : $client->post($url, $this->formFields());

        $this->assertSame(404, $response->status, "$user $method $url");
        $this->assertSame($before, $this->fingerprint(), "$user $method $url changed data");
    }

    /** Valid-looking values for every form, so a refusal cannot come from a validation error. */
    private function formFields(): array
    {
        $fields = self::VALID_REQUEST_FORM;
        $fields['deadline_date'] = (new \DateTimeImmutable('+2 days', new \DateTimeZone('Europe/Lisbon')))->format('d/m/Y');

        return $fields + ['stars' => '1', 'comment' => 'x', 'outcome' => ['bought', 'bought', 'bought'],
            'store' => '1', 'amount' => '12,30', 'card_scanned' => 'yes'];
    }

    // --- changed form values ---

    public function testARatingAlwaysGoesToTheOtherPersonOfTheRequest(): void
    {
        // Rui rates request 9 (Inês helped); planted fields try to rate Marta from Fernanda's account
        $response = $this->as('rui@example.com')->post('/requests/9/rating', [
            'stars' => '4', 'comment' => '', 'to_user_id' => '4', 'from_user_id' => '1',
        ]);

        $this->assertSame(303, $response->status);
        $row = [
            (int) $this->fetchValue('SELECT from_user_id FROM ratings WHERE request_id = 9'),
            (int) $this->fetchValue('SELECT to_user_id FROM ratings WHERE request_id = 9'),
        ];
        $this->assertSame([3, 2], $row, 'from Rui to Inês, whatever the form says');
    }

    public function testAProfileChangeOnlyEverChangesYourOwnAccount(): void
    {
        $response = $this->as('rui@example.com')->post('/profile', [
            'user_id' => '1', 'id' => '1', 'name' => 'Rui Changed',
            'address' => 'Rua do Passeio Alegre 500', 'postcode' => '4150-570', 'home_store_id' => '3',
        ]);

        $this->assertSame(303, $response->status);
        $this->assertSame('Rui Changed', $this->fetchValue('SELECT name FROM users WHERE id = 3'));
        $this->assertSame('Fernanda Costa', $this->fetchValue('SELECT name FROM users WHERE id = 1'));
    }

    public function testSharingWithAGroupYouAreNotInIsRefused(): void
    {
        // Fernanda is not in group 3 (Leça da Palmeira Parents)
        $client = $this->as('fernanda@example.com');
        $before = $this->fingerprint();
        $fields = ['groups' => ['3']] + $this->formFields();
        unset($fields['everyone']);

        $this->assertSame(422, $client->post('/requests', $fields)->status, 'new request');
        $this->assertSame(422, $client->post('/requests/1/edit', $fields)->status, 'edit');
        $this->assertSame($before, $this->fingerprint());
    }

    public function testExtraChecklistItemsAreIgnored(): void
    {
        // request 3 has 3 items (positions 0–2); outcome[7] does not belong to it
        $response = $this->as('ines@example.com')->post('/deliveries/3/checklist', [
            'outcome' => [0 => 'bought', 1 => 'bought', 2 => 'skipped', 7 => 'bought'],
        ]);

        $this->assertSame(303, $response->status);
        $this->assertSame(0, (int) $this->fetchValue("SELECT count(*) FROM request_items WHERE request_id <> 3 AND outcome = 'bought' AND request_id IN (1, 2, 5, 6, 7)"));
    }

    public function testPaymentAtAStoreTheRequestDoesNotAllowIsRefused(): void
    {
        $ines = $this->as('ines@example.com');
        $ines->post('/deliveries/3/checklist', ['outcome' => ['bought', 'bought', 'bought']]);

        // request 3 allows stores 1 and 3; store 2 is Bom Dia Mota Pinto
        $response = $ines->post('/deliveries/3/payment', ['store' => '2', 'amount' => '25,00', 'card_scanned' => 'yes']);

        $this->assertSame(422, $response->status);
        $this->assertSame('accepted', $this->fetchValue('SELECT status FROM requests WHERE id = 3'));
        $this->assertSame(0, (int) $this->fetchValue('SELECT count(*) FROM till_transactions WHERE request_id = 3'));
    }
}
