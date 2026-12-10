<?php

namespace App\Services;

use App\Models\Respuesta;
use Illuminate\Support\Facades\DB;

class ContadoresAccidente
{
    public function actualizar(int $accidenteId): void
    {
        $gravedades = Respuesta::where('accidente_id', $accidenteId)
            ->whereHas('pregunta', fn ($q) => $q->where('codigo', 'P_6'))
            ->get()->groupBy('agrupador');
        DB::table('accidentes')->where('id', $accidenteId)->update($this->calcular($gravedades));
    }

    public function calcular($gravedades): array
    {
        $totales = ['participantes_siniestro' => 0, 'fallecidos' => 0, 'heridos' => 0, 'ilesos' => 0];
        foreach ($gravedades as $grupo) {
            $valores = $grupo->pluck('respuesta_texto')->filter(fn ($v) => $v !== null && $v !== '')->unique()->values();
            if ($valores->isEmpty()) continue;
            if ($valores->count() !== 1) throw new \RuntimeException('Hay gravedades contradictorias para una persona.');
            $valor = $valores->first();
            $totales['participantes_siniestro']++;
            if ($valor === 'Fallecido (murió de inmediato o en las 24 horas siguientes)') $totales['fallecidos']++;
            elseif (in_array($valor, ['Lesionado hospitalizado (al menos 24 horas)', 'Lesionado no hospitalizado (menos de 24 horas)'], true)) $totales['heridos']++;
            elseif ($valor === 'Ileso (no sufrió ningún traumatismo)') $totales['ilesos']++;
        }
        return $totales;
    }
}
