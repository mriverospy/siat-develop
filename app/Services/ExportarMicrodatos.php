<?php

namespace App\Services;

use App\Models\Accidente;
use App\Models\Pregunta;
use RuntimeException;
use ZipArchive;

class ExportarMicrodatos
{
    public function generar(array $filtros): string
    {
        $catalogo = json_decode(file_get_contents(database_path('data/diccionario_siat_catalogo.json')), true, 512, JSON_THROW_ON_ERROR);
        $bloque = array_keys(config('bloque_24_horas.preguntas'));
        $columnas = ['accidente' => $bloque, 'vehiculo' => ['A_1'], 'persona' => ['A_1', 'V_1', 'P_01']];
        foreach ($catalogo as $fila) {
            $destino = str_starts_with($fila['grupo'], 'C:') ? 'vehiculo' : (str_starts_with($fila['grupo'], 'D:') ? 'persona' : 'accidente');
            if (!in_array($fila['codigo'], $columnas[$destino], true)) $columnas[$destino][] = $fila['codigo'];
        }
        // P_01 es el agrupador persistido de persona, no una pregunta del catálogo.
        $codigos = array_diff(array_merge(...array_values($columnas)), ['P_01']);
        $preguntas = Pregunta::whereIn('codigo', array_unique($codigos))->with('grupoDePreguntas')->get()->groupBy('codigo');
        foreach (array_unique($codigos) as $codigo) if (!isset($preguntas[$codigo]) || $preguntas[$codigo]->count() !== 1) throw new RuntimeException('El catálogo no tiene una pregunta única para '.$codigo.'.');
        $carpeta = storage_path('app/microdatos');
        if (!is_dir($carpeta) && !mkdir($carpeta, 0700, true) && !is_dir($carpeta)) throw new RuntimeException('No se pudo preparar la exportación.');
        $archivos = [];
        $zipPath = tempnam($carpeta, 'zip-');
        try {
            foreach ($columnas as $tipo => $cols) {
                $archivos[$tipo] = tempnam($carpeta, $tipo.'-');
                $handles[$tipo] = fopen($archivos[$tipo], 'wb');
                if (!$handles[$tipo]) throw new RuntimeException('No se pudo crear el archivo de exportación.');
                fputcsv($handles[$tipo], $cols);
            }
            $query = Accidente::query()->where('fecha_accidente', '>=', $filtros['desde'].' 00:00:00')->where('fecha_accidente', '<=', $filtros['hasta'].' 23:59:59');
            if (!empty($filtros['departamento_id']) || !empty($filtros['distrito_id'])) $query->whereHas('localidad.distrito', function ($q) use ($filtros) {
                    if (!empty($filtros['departamento_id'])) $q->where('departamento_id', $filtros['departamento_id']);
                    if (!empty($filtros['distrito_id'])) $q->where('id', $filtros['distrito_id']);
                });
            $query->with(['respuestas.pregunta.grupoDePreguntas']);
            $query->chunkById(100, function ($accidentes) use ($handles, $columnas) {
                foreach ($accidentes as $accidente) {
                    if (!$accidente->codigo_siat) throw new RuntimeException('Hay accidentes sin identificador SIAT en el período; revise los históricos antes de exportar.');
                    $grupos = ['accidente' => [], 'vehiculo' => [], 'persona' => []];
                    foreach ($accidente->respuestas as $respuesta) {
                        $pregunta = $respuesta->pregunta;
                        $nombre = $pregunta->grupoDePreguntas->nombre ?? '';
                        $tipo = str_starts_with($nombre, 'C:') ? 'vehiculo' : (str_starts_with($nombre, 'D:') ? 'persona' : 'accidente');
                        $codigo = $pregunta->codigo ?? null;
                        if (!$codigo || !in_array($codigo, $columnas[$tipo], true)) continue;
                        $valor = ($codigo === 'APY_01' || in_array($pregunta->tipo, ['radio', 'check'])) ? $respuesta->codigo : ($respuesta->respuesta_texto ?? $respuesta->respuesta_numero ?? ($respuesta->respuesta_fecha ? $respuesta->respuesta_fecha->format('Y-m-d') : null));
                        if ($valor === null && $respuesta->respuesta_texto !== null) throw new RuntimeException('Hay respuestas sin código verificado; revise el catálogo antes de exportar.');
                        $indice = $tipo === 'accidente' ? 0 : $respuesta->agrupador;
                        if ($pregunta->tipo !== 'check' && isset($grupos[$tipo][$indice][$codigo])) throw new RuntimeException('Hay respuestas duplicadas para '.$codigo.' en un mismo grupo; revise el registro antes de exportar.');
                        $grupos[$tipo][$indice][$codigo][] = $valor;
                    }
                    $grupos['accidente'][0]['A_1'] = [$accidente->codigo_siat];
                    foreach (array_keys(config('bloque_24_horas.preguntas')) as $codigo) if (!isset($grupos['accidente'][0][$codigo])) throw new RuntimeException('Hay accidentes con el bloque de 24 horas incompleto; revise los históricos antes de exportar.');
                    foreach ($grupos as $tipo => $filas) foreach ($filas as $agrupador => $fila) {
                        $fila['A_1'] = [$accidente->codigo_siat];
                        if ($tipo === 'vehiculo' && empty($fila['V_1'])) throw new RuntimeException('Hay vehículos sin V_1.');
                        if ($tipo === 'persona' && !isset($fila['P_1'])) throw new RuntimeException('Hay personas sin vehículo asociado P_1.');
                        if ($tipo === 'persona') {
                            $fila['V_1'] = $fila['P_1'];
                            $fila['P_01'] = [(string) $agrupador];
                        }
                        $salida = [];
                        foreach ($columnas[$tipo] as $codigo) $salida[] = implode('|', array_unique(array_map('strval', $fila[$codigo] ?? [])));
                        fputcsv($handles[$tipo], $salida);
                    }
                }
            });
            foreach ($handles as $handle) fclose($handle);
            $handles = [];
            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::OVERWRITE) !== true) throw new RuntimeException('No se pudo crear el ZIP.');
            foreach ($archivos as $tipo => $path) $zip->addFile($path, $tipo.'.csv');
            if (!$zip->close()) throw new RuntimeException('No se pudo finalizar el ZIP.');
            return $zipPath;
        } catch (\Throwable $e) {
            foreach ($handles ?? [] as $handle) if (is_resource($handle)) fclose($handle);
            if (is_file($zipPath)) unlink($zipPath);
            throw $e;
        } finally {
            foreach ($archivos as $archivo) if (is_file($archivo)) unlink($archivo);
        }
    }
}
