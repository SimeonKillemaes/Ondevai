<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use PHPUnit\Framework\TestCase;

/** store_name() and store_chips() from helpers.php: stores as small boxes instead of a long line. */
final class StoreChipsTest extends TestCase
{
    public function testContinenteIsHiddenVisuallyButStaysForScreenReaders(): void
    {
        $this->assertSame('<span class="visually-hidden">Continente </span>Bom Dia Foz', store_name('Continente Bom Dia Foz'));
    }

    public function testANameWithoutContinenteStaysAsItIs(): void
    {
        $this->assertSame('Pingo Doce', store_name('Pingo Doce'));
    }

    public function testStoreNamesAreEscaped(): void
    {
        $this->assertStringContainsString('&lt;script&gt;', store_name('Continente <script>'));
        $this->assertStringNotContainsString('<script>', store_chips('Continente <script>|Continente Antas'));
    }

    public function testOneChipPerStoreFromTheRepositoryText(): void
    {
        $html = store_chips('Continente Antas|Continente Matosinhos');

        $this->assertSame(2, substr_count($html, 'class="store-chip"'));
        $this->assertStringContainsString('Antas', $html);
        $this->assertStringContainsString('Matosinhos', $html);
    }

    public function testOneChipPerStoreFromAList(): void
    {
        $this->assertSame(3, substr_count(store_chips(['A', 'B', 'C']), 'class="store-chip"'));
    }

    public function testEveryStoreIsOneChip(): void
    {
        $html = store_chips('Continente Antas|Continente Matosinhos', allStores: true);

        $this->assertStringContainsString('Every store', $html);
        $this->assertStringNotContainsString('Antas', $html);
        $this->assertSame(1, substr_count($html, 'store-chip store-chip--all'));
    }

    public function testNoStoresGiveNoChips(): void
    {
        $this->assertStringNotContainsString('store-chip"', store_chips(null));
        $this->assertStringNotContainsString('store-chip"', store_chips(''));
    }
}
