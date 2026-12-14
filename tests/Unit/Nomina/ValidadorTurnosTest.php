<?php

namespace Tests\Unit\Nomina;

use App\Services\Nomina\Dto\TurnoNomina;
use App\Services\Nomina\ValidadorTurnos;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ValidadorTurnosTest extends TestCase
{
    #[Test]
    public function rechaza_horas_mal_formadas(): void
    {
        $errores = (new ValidadorTurnos)->validarTurno('25:00', '06:00');

        $this->assertNotEmpty($errores);
        $this->assertStringContainsString('entrada', $errores[0]);
    }

    #[Test]
    public function rechaza_entrada_igual_a_salida(): void
    {
        $errores = (new ValidadorTurnos)->validarTurno('08:00', '08:00');

        $this->assertNotEmpty($errores);
    }

    #[Test]
    public function detecta_turnos_superpuestos(): void
    {
        $errores = (new ValidadorTurnos)->validarDia([
            new TurnoNomina('2026-01-05', '22:00', '02:00'),
            new TurnoNomina('2026-01-05', '23:00', '23:30'),
        ]);

        $this->assertNotEmpty($errores);
        $this->assertStringContainsString('superponen', $errores[0]);
    }

    #[Test]
    public function acepta_turnos_contiguos_sin_solape(): void
    {
        $errores = (new ValidadorTurnos)->validarDia([
            new TurnoNomina('2026-01-05', '06:00', '14:00'),
            new TurnoNomina('2026-01-05', '14:00', '22:00'),
        ]);

        $this->assertSame([], $errores);
    }
}
