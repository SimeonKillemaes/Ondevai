<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use OndeVai\Core\View;
use OndeVai\Services\ReceiptOverview;
use PHPUnit\Framework\TestCase;

/**
 * The receipt overview (US-36, US-37): the builder and the rendered partial, with test data shaped like
 * the rows of ReceiptMatchRepository. No database.
 */
final class ReceiptOverviewTest extends TestCase
{
    private const MATCH = ['store_name_printed' => 'CONTINENTE BOM DIA FOZ', 'purchased_at' => '2026-12-12 18:42:00+00', 'total' => '9.01'];

    public function testEveryOutcomeIsShownWithItsLabelInListOrder(): void
    {
        $html = $this->render();

        $this->assertMatchesRegularExpression('/Leite meio-gordo.*Asked: Ovos \(Continente\).*Bananas.*Café \(Delta\)/s', $html, 'list order');
        $this->assertStringContainsString('Taken: OVOS SOLO M 12UN', $html);
        $this->assertSame(1, substr_count($html, '>Other brand</span>'));
        $this->assertSame(2, substr_count($html, '>Bought</span>'));
        $this->assertStringContainsString('<li class="item-list-view__item--skipped">', $html);
        $this->assertStringContainsString('>Not available</span>', $html, 'skipped has a text label, not only grey');
    }

    public function testTwoLinesForOneItemAreBothShownBelowEachOther(): void
    {
        $html = $this->render();

        $this->assertSame(2, substr_count($html, 'LEITE MG MIMOSA 1L'));
        $this->assertSame(2, substr_count($html, '1 × €0.89'));
    }

    public function testAWeighedLineShowsWeightTimesPricePerKg(): void
    {
        $this->assertStringContainsString('0.452 kg × €1.99/kg', $this->render());
        $this->assertSame('0.452 kg × €1.99/kg', ReceiptOverview::lineDetail('0.452', 'kg', '1.99'));
        $this->assertSame('2 × €1.45', ReceiptOverview::lineDetail('2.000', 'each', '1.45'));
    }

    public function testTheAmountToRepayIsTheMatchedTotalWithTheCheckedBadgeAndTheStore(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('<strong class="receipt-total__amount">€9.01</strong>', $html);
        $this->assertStringContainsString('Checked by receipt', $html);
        $this->assertStringContainsString('<svg class="icon"', $html, 'the badge has an icon and a text, not colour alone');
        $this->assertStringContainsString('12 December 2026, 18:42', $html, 'Lisbon time');
        $this->assertStringContainsString('Store on the receipt: CONTINENTE BOM DIA FOZ', $html, 'as printed, not checked');
        $this->assertStringNotContainsString('No store printed', $html);
        $this->assertStringContainsString('Joana will repay €9.01.', $html);
    }

    public function testNoStorePrintedIsSaidInWords(): void
    {
        foreach ([null, '   '] as $printed) {
            $html = $this->render(match: ['store_name_printed' => $printed] + self::MATCH);

            $this->assertStringContainsString('No store printed on the receipt', $html);
            $this->assertStringNotContainsString('Store on the receipt:', $html);
        }
    }

    public function testEverythingFromDistillIsEscaped(): void
    {
        $lines = [$this->line(1, '<script>alert(1)</script>', 'each', '1.000', '0.89', '0.89')];
        $lines[0]['brand'] = '"><img src=x>';
        $html = $this->render([$this->item(1, 1, 'Leite', null, 1, 'bought', '0.89')], $lines);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<img', $html);

        $html = $this->render(match: ['store_name_printed' => '<b>CONTINENTE</b>'] + self::MATCH);
        $this->assertStringContainsString('Store on the receipt: &lt;b&gt;CONTINENTE&lt;/b&gt;', $html, 'the printed store too');
    }

    /**
     * @param list<array<string, mixed>>|null $items
     * @param list<array<string, mixed>>|null $lines
     */
    private function render(?array $items = null, ?array $lines = null, array $match = self::MATCH): string
    {
        $items ??= [
            $this->item(1, 1, 'Leite meio-gordo', null, 2, 'bought', '1.78'),
            $this->item(2, 2, 'Ovos', 'Continente', 1, 'alternative', '2.35'),
            $this->item(3, 3, 'Bananas', null, 1, 'bought', '0.90'),
            $this->item(4, 4, 'Café', 'Delta', 1, 'skipped', null),
        ];
        $lines ??= [
            $this->line(1, 'LEITE MG MIMOSA 1L', 'each', '1.000', '0.89', '0.89'),
            $this->line(1, 'LEITE MG MIMOSA 1L', 'each', '1.000', '0.89', '0.89'),
            $this->line(2, 'OVOS SOLO M 12UN', 'each', '1.000', '2.35', '2.35'),
            $this->line(3, 'BANANA', 'kg', '0.452', '1.99', '0.90'),
        ];

        return View::render('partials/receipt-overview', [
            'overview' => ReceiptOverview::build($match, $items, $lines),
            'heading' => 'What you bought',
            'repayText' => 'Joana will repay €9.01.',
        ], null);
    }

    /** @return array<string, mixed> */
    private function item(int $id, int $position, string $product, ?string $brand, int $quantity, string $outcome, ?string $price): array
    {
        return ['id' => $id, 'position' => $position, 'product' => $product, 'brand' => $brand, 'quantity' => $quantity, 'outcome' => $outcome, 'receipt_price' => $price];
    }

    /** @return array<string, mixed> */
    private function line(int $itemId, string $name, string $unit, string $quantity, string $unitPrice, string $price): array
    {
        return ['request_item_id' => $itemId, 'name' => $name, 'brand' => null, 'quantity' => $quantity, 'unit' => $unit, 'unit_price' => $unitPrice, 'price' => $price];
    }
}
