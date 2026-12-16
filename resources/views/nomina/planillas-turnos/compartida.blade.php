{{-- Planilla de turnos para los empleados (enlace compartido firmado): solo consulta, sin menú ni sesión. --}}
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Turnos {{ $planilla->nombreDelMes() }}</title>
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32x32.png') }}">
    @vite(['resources/css/app.css'])
</head>

<body class="bg-light">
    @include('nomina.planillas-turnos.estilos')

    <main class="container-fluid py-3">
        <h1 class="h4 mb-1">Planilla de turnos · {{ $planilla->nombreDelMes() }}</h1>
        <p class="text-muted small mb-3">Horarios de trabajo del mes. Los días en rojo son domingos o festivos.
            @unless ($planilla->estaCerrada())
                La programación puede cambiar: consulte este enlace antes de cada turno.
            @endunless
        </p>

        @include('nomina.planillas-turnos.semanas')

        @if ($planilla->observaciones)
            <p><strong>Observaciones:</strong> {{ $planilla->observaciones }}</p>
        @endif
    </main>
</body>

</html>
