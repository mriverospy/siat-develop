<?php

namespace App\Services;

use App\Models\GrupoDePreguntas;
use App\Models\Localidad;
use App\Models\Pregunta;

class ValidarCargaExterna
{
    public function cabecera(array $datos): array
    {
        $localidad = Localidad::with('distrito')->find($datos['localidad_id'] ?? null);
        $datos['distrito_id'] = $localidad->distrito_id ?? null;
        $datos['departamento_id'] = $localidad->distrito->departamento_id ?? null;
        $validator = app(FormularioAccidente::class)->cabecera($datos);
        if (!array_key_exists('area', $datos)) {
            $reglas = $validator->getRules();
            unset($reglas['area']);
            $validator->setRules($reglas);
        }
        if ($validator->fails()) return $validator->errors()->all();
        $error = app(GeografiaAccidente::class)->validar($datos);
        return $error ? [$error] : [];
    }

    /** Adaptar las filas existentes al formato de validación de la web. */
    public function validar(array $filas, $institucion, string $campoValor): array
    {
        $grupos = GrupoDePreguntas::where('master', 1)->pluck('id')
            ->merge($institucion->grupoDePreguntas()->pluck('grupos_de_preguntas.id'));
        $preguntas = Pregunta::activas()->with('detalles')->whereIn('grupo_de_preguntas_id', $grupos)
            ->whereHas('grupoDePreguntas', fn ($q) => $q->where('visible', true)->where('nombre', '<>', Bloque24Horas::NOMBRE))->get();
        $porId = $preguntas->keyBy('id');
        $respuestas = [];
        $filasPorPregunta = [];
        foreach ($filas as $fila) {
            $id = $fila['pregunta_id'];
            // Un mismo agrupador puede repetirse en capítulos distintos.
            $grupo = ($porId[$id]->grupo_de_preguntas_id ?? 'desconocido').':'.$fila['agrupador'];
            $valor = $fila[$campoValor];
            if (isset($porId[$id]) && $porId[$id]->tipo === 'date' && is_string($valor)
                && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $valor)) $valor = substr($valor, 0, 10);
            $respuestas[$grupo][$id][] = $valor;
            if (isset($fila['fila'])) $filasPorPregunta[$id][] = $fila['fila'];
        }
        $originales = $respuestas;
        $errores = app(FormularioAccidente::class)->respuestas($respuestas, $preguntas);
        // La web descarta campos que no aplican; en cargas externas se informa para no perder datos silenciosamente.
        foreach ($originales as $grupo => $campos) {
            foreach ($campos as $id => $valor) {
                if (!array_key_exists($id, $respuestas[$grupo] ?? [])) {
                    $errores[] = ['pregunta_id' => $id, 'mensaje' => 'La pregunta no aplica a las respuestas del grupo '.$grupo.'.'];
                }
            }
        }
        $errores = array_merge($errores, app(ConsistenciaOcupantes::class)->validar($respuestas));
        return array_map(function ($error) use ($filasPorPregunta) {
            $filas = $filasPorPregunta[$error['pregunta_id'] ?? ''] ?? [];
            return ($filas ? 'Fila(s) '.implode(', ', array_unique($filas)).': ' : '').$error['mensaje'];
        }, $errores);
    }
}
