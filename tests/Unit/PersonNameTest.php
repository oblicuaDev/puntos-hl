<?php

namespace Tests\Unit;

use App\Support\PersonName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PersonNameTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function names(): array
    {
        return [
            'apellido primero, dos palabras' => ['REYES SANDRA', 'Sandra', 'Reyes'],
            'nombre primero, dos palabras' => ['SANDRA REYES', 'Sandra', 'Reyes'],
            'apellidos primero, nombre al final' => ['IZQUIERDO DIAZ DANIELA', 'Daniela', 'Izquierdo Diaz'],
            'nombre primero, cuatro palabras' => ['MARIA CLAUDIA RUIZ DURAN', 'Maria Claudia', 'Ruiz Duran'],
            'apellidos primero, cuatro palabras' => ['MORALES MURCIA JOHANA PAOLA', 'Johana Paola', 'Morales Murcia'],
            'segundo nombre que no está en la lista' => ['ZAMBRANO LENIS ERLLYN MELISSA', 'Erllyn Melissa', 'Zambrano Lenis'],
            'segundo nombre cortado, nombre primero' => ['MARIA EUGENI GONZALEZ GONZALEZ', 'Maria Eugeni', 'Gonzalez Gonzalez'],
            'apellido de casada' => ['SONIA CHAVEZ DE GONZALEZ', 'Sonia', 'Chavez De Gonzalez'],
            'apellido de casada, apellido primero' => ['SEGURA DE HERNANDEZ NOHORA PAT', 'Nohora Pat', 'Segura De Hernandez'],
            'apellido con partícula' => ['DEL CASTILLO CANO CRISTINA', 'Cristina', 'Del Castillo Cano'],
            'nombre con partícula' => ['MARIA DEL PILAR SUAREZ JIMENEZ', 'Maria Del Pilar', 'Suarez Jimenez'],
            'tildes y eñes' => ['MUÑOZ ARBELAEZ OMAIRA', 'Omaira', 'Muñoz Arbelaez'],
            'sin nombres conocidos: por la mitad' => ['TAMAYO PRETELT', 'Tamayo', 'Pretelt'],
            'una sola palabra' => ['KATHERIN', 'Katherin', '-'],
            'espacios de más' => ['  REYES   SANDRA ', 'Sandra', 'Reyes'],
        ];
    }

    #[DataProvider('names')]
    public function test_splits_given_names_from_surnames(string $raw, string $givenNames, string $surnames): void
    {
        $this->assertSame([$givenNames, $surnames], PersonName::split($raw));
    }
}
