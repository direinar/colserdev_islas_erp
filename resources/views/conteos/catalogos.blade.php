@extends('layouts.app')

@section('title', 'Conteo - Destinos de los fondos del conteo')

@section('content')
    <x-page-header title="Destinos de los fondos del conteo" icon="bank"
        subtitle="No. de cuenta, destino, tercero y NIT de cada destino. En el conteo se elige la fila completa y de ella sale el comprobante contable.">
        <a href="{{ route('informes.comprobante-conteo.index') }}" class="btn btn-outline-light btn-sm">
            <i class="bi bi-journal-text" aria-hidden="true"></i> Comprobante contable de conteo
        </a>
        <a href="{{ route('conteos.index') }}" class="btn btn-light btn-sm">
            <i class="bi bi-list" aria-hidden="true"></i> CONTEOS
        </a>
    </x-page-header>

    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="card" id="destinos-fondos">
        <div class="card-header fw-bold">DESTINOS DE LOS FONDOS DEL CONTEO</div>
        <div class="card-body">
            <p class="small text-muted">En orden alfabético por destino. La caja (11050501) se acredita sola en el comprobante por el
                total consignado.</p>
            <form method="POST" action="{{ route('conteos.cuentas.store') }}" class="row g-2 mb-3">
                @csrf
                <div class="col-6 col-md-2"><input type="text" name="cuenta" class="form-control form-control-sm" inputmode="numeric" maxlength="20" required placeholder="No. de cuenta" aria-label="No. de cuenta"></div>
                <div class="col-6 col-md-4"><input type="text" name="concepto" class="form-control form-control-sm" maxlength="150" required placeholder="Destino de los fondos" aria-label="Destino de los fondos"></div>
                <div class="col-6 col-md-3"><input type="text" name="tercero" class="form-control form-control-sm" maxlength="120" placeholder="Tercero" aria-label="Tercero"></div>
                <div class="col-4 col-md-2"><input type="text" name="nit" class="form-control form-control-sm" maxlength="30" placeholder="NIT" aria-label="NIT"></div>
                <div class="col-2 col-md-1"><button type="submit" class="btn btn-sm btn-primary w-100 text-nowrap">+ AGREGAR</button></div>
            </form>
            <div class="table-responsive">
                <table class="table table-bordered table-sm mb-0 align-middle">
                    <thead class="table-light">
                        <tr><th style="width:14%;">No. DE CUENTA</th><th>DESTINOS DE LOS FONDOS DEL CONTEO</th><th>TERCERO</th><th style="width:14%;">NIT</th><th style="width:150px;"></th></tr>
                    </thead>
                    <tbody>
                        @forelse ($cuentas as $cuenta)
                            <tr>
                                <td colspan="4" class="p-1">
                                    <form method="POST" action="{{ route('conteos.cuentas.update', $cuenta) }}" class="row g-1" id="cuenta-{{ $cuenta->id }}">
                                        @csrf
                                        @method('PUT')
                                        <div class="col-md-2"><input type="text" name="cuenta" class="form-control form-control-sm" value="{{ $cuenta->cuenta }}" maxlength="20" required aria-label="No. de cuenta"></div>
                                        <div class="col-md-5"><input type="text" name="concepto" class="form-control form-control-sm" value="{{ $cuenta->concepto }}" maxlength="150" required aria-label="Destino de los fondos"></div>
                                        <div class="col-md-3"><input type="text" name="tercero" class="form-control form-control-sm" value="{{ $cuenta->tercero }}" maxlength="120" aria-label="Tercero"></div>
                                        <div class="col-md-2"><input type="text" name="nit" class="form-control form-control-sm" value="{{ $cuenta->nit }}" maxlength="30" aria-label="NIT"></div>
                                    </form>
                                </td>
                                <td class="text-center text-nowrap">
                                    <button type="submit" form="cuenta-{{ $cuenta->id }}" class="btn btn-sm btn-outline-primary">Guardar</button>
                                    @if ($cuenta->aplicaciones_count === 0)
                                        <form method="POST" action="{{ route('conteos.cuentas.destroy', $cuenta) }}" class="d-inline"
                                            onsubmit="return confirm('¿Eliminar este destino de la tabla?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-danger" aria-label="Eliminar">×</button>
                                        </form>
                                    @else
                                        <span class="badge text-bg-light border" title="Usado en conteos">{{ $cuenta->aplicaciones_count }} uso(s)</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-3">Sin destinos registrados.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
