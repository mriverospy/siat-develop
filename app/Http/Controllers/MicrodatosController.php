<?php

namespace App\Http\Controllers;

use App\Models\Departamento;
use App\Models\Distrito;
use App\Services\ExportarMicrodatos;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MicrodatosController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->ability('sysadmin', 'microdatos-export'), 403);
        return view('microdatos.index', [
            'departamentos' => Departamento::orderBy('nombre')->get(),
            'distritos' => Distrito::orderBy('nombre')->get(),
        ]);
    }

    public function descargar(Request $request, ExportarMicrodatos $exportador)
    {
        abort_unless($request->user()->ability('sysadmin', 'microdatos-export'), 403);
        $datos = $request->validate([
            'desde' => 'required|date_format:Y-m-d',
            'hasta' => 'required|date_format:Y-m-d|after_or_equal:desde',
            'departamento_id' => 'nullable|required_with:distrito_id|exists:departamentos,id',
            'distrito_id' => ['nullable', Rule::exists('distritos', 'id')->where('departamento_id', $request->input('departamento_id'))],
        ]);
        try {
            $archivo = $exportador->generar($datos);
        } catch (\RuntimeException $e) {
            return back()->withInput()->withErrors(['exportacion' => $e->getMessage()]);
        }
        return response()->download($archivo, 'microdatos.csv.zip', ['Cache-Control' => 'private, no-store'])->deleteFileAfterSend(true);
    }
}
