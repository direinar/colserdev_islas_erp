<?php

namespace App\Http\Controllers\Nomina;

use App\Http\Controllers\Controller;
use App\Models\Nomina\Ausencia;
use App\Models\Nomina\Empleado;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Novedades de ausencia: incapacidades, suspensiones, permisos y licencias no remunerados. Sus días
 * se descuentan del tiempo laborado en la nómina, la prima, la consolidación y la liquidación.
 */
class AusenciaController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate(['anio' => ['nullable', 'integer', 'min:2020', 'max:2100'], 'empleado' => ['nullable', 'integer']]);
        $anio = $request->integer('anio') ?: now()->year;

        $ausencias = Ausencia::query()
            ->with('empleado')
            ->whereDate('fecha_inicio', '<=', $anio.'-12-31')
            ->whereDate('fecha_fin', '>=', $anio.'-01-01')
            ->when($request->integer('empleado'), fn ($query, int $empleado) => $query->where('empleado_id', $empleado))
            ->orderByDesc('fecha_inicio')
            ->get();

        return view('nomina.ausencias.index', [
            'anio' => $anio,
            'ausencias' => $ausencias,
            'empleados' => Empleado::query()->vinculadosEntre(($anio - 1).'-01-01', $anio.'-12-31')->orderBy('nombres')->get(),
            'empleadoId' => $request->integer('empleado') ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'empleado_id' => ['required', 'integer', 'exists:nomina_empleados,id'],
            'tipo' => ['required', Rule::in(array_keys(Ausencia::TIPOS))],
            'fecha_inicio' => ['required', 'date'],
            'fecha_fin' => ['required', 'date', 'after_or_equal:fecha_inicio'],
            'observaciones' => ['nullable', 'string', 'max:500'],
        ], [], [
            'empleado_id' => 'empleado',
            'fecha_inicio' => 'fecha inicial',
            'fecha_fin' => 'fecha final',
        ]);

        $cruce = Ausencia::query()->where('empleado_id', $validated['empleado_id'])
            ->whereDate('fecha_inicio', '<=', $validated['fecha_fin'])
            ->whereDate('fecha_fin', '>=', $validated['fecha_inicio'])
            ->exists();
        if ($cruce) {
            return back()->withInput()->withErrors(['fecha_inicio' => 'El empleado ya tiene una novedad en esas fechas.']);
        }

        $ausencia = Ausencia::create($validated);

        return redirect()
            ->route('nomina.ausencias.index', ['anio' => $ausencia->fecha_inicio->year])
            ->with('success', Ausencia::TIPOS[$ausencia->tipo].' registrada: '.$ausencia->dias().' día(s). Si la nómina del periodo ya se creó, actualice sus días.');
    }

    public function destroy(Ausencia $ausencia): RedirectResponse
    {
        $anio = $ausencia->fecha_inicio->year;
        $ausencia->delete();

        return redirect()->route('nomina.ausencias.index', ['anio' => $anio])->with('success', 'Novedad eliminada.');
    }
}
