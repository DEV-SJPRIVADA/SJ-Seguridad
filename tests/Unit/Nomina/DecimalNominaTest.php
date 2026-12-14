<?php

namespace Tests\Unit\Nomina;

use App\Enums\Nomina\ModoCalculo;
use App\Support\Nomina\Decimal;
use App\Support\Nomina\Horas;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DecimalNominaTest extends TestCase
{
    #[Test]
    public function suma_porcentajes_sin_perder_precision(): void
    {
        $this->assertSame('35.000000000000', Decimal::percent('100', '35'));
        $this->assertSame('124547.500000000000', Decimal::percent('249095', '50'));
    }

    #[Test]
    public function redondea_a_peso_con_mitad_hacia_arriba(): void
    {
        $this->assertSame(3, Decimal::toIntHalfUp('2.5'));
        $this->assertSame(2, Decimal::toIntHalfUp('2.4'));
        $this->assertSame(-3, Decimal::toIntHalfUp('-2.5'));
    }

    #[Test]
    public function redondea_decimas_de_hora_con_mitad_al_par(): void
    {
        $this->assertSame(5, Horas::minutosADecimasHalfEven(30));
        $this->assertSame(4, Horas::minutosADecimasHalfEven(27));
        $this->assertSame(6, Horas::minutosADecimasHalfEven(33));
        $this->assertSame(3, Horas::minutosADecimasHalfEven(20));
    }

    #[Test]
    public function convierte_minutos_y_decimas_a_horas_decimales(): void
    {
        $this->assertSame('1.500000000000', Horas::aHoras(90, ModoCalculo::Exacto));
        $this->assertSame('9.000000000000', Horas::aHoras(90, ModoCalculo::CompatibleExcel));
    }
}
