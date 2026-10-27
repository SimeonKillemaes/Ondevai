<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use OndeVai\Services\SimulatedContinenteGateway;
use PHPUnit\Framework\TestCase;

final class SimulatedContinenteGatewayTest extends TestCase
{
    private SimulatedContinenteGateway $continente;

    protected function setUp(): void
    {
        $this->continente = new SimulatedContinenteGateway();
    }

    public function testConfirmsAWellFormedPurchase(): void
    {
        $this->assertTrue($this->continente->confirmPurchase('2720004815162', 1, '23.47'));
    }

    public function testDoesNotConfirmAnInvalidCard(): void
    {
        $this->assertFalse($this->continente->confirmPurchase('27200048151', 1, '23.47'));
        $this->assertFalse($this->continente->confirmPurchase('', 1, '23.47'));
    }

    public function testDoesNotConfirmWithoutStoreOrAmount(): void
    {
        $this->assertFalse($this->continente->confirmPurchase('2720004815162', 0, '23.47'));
        $this->assertFalse($this->continente->confirmPurchase('2720004815162', 1, '0.00'));
    }

    public function testIsClearlyLabelledAsASimulation(): void
    {
        $this->assertSame('Continente confirmation – simulation', SimulatedContinenteGateway::LABEL);
    }
}
