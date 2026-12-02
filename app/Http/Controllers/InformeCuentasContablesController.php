<?php

namespace App\Http\Controllers;

use App\Models\Proveedor;
use App\Services\CuentasComprobantesService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Informes → Contables → Cuentas de los comprobantes: una sola pantalla, con una pestaña por
 * comprobante, para administrar sus cuentas contables. Cada pestaña guarda con la ruta de su
 * comprobante y vuelve aquí.
 */
class InformeCuentasContablesController extends Controller
{
    public function index(Request $request, CuentasComprobantesService $cuentas): View
    {
        $request->validate(['pestana' => ['nullable', Rule::in(array_keys(CuentasComprobantesService::PESTANAS))]]);

        return view('informes.cuentas-contables.index', [
            'pestana' => $request->query('pestana', 'compras'),
            'pestanas' => CuentasComprobantesService::PESTANAS,
            'datos' => $cuentas->datos(),
            'pendientes' => $cuentas->pendientes(),
            'proveedores' => Proveedor::query()->orderBy('name')->get(),
        ]);
    }
}
