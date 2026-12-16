<?php

namespace App\Services\Nomina;

use App\Models\Banco;
use App\Models\Nomina\ComprobanteNomina;
use App\Models\Nomina\CuentaContableNomina;
use App\Models\Nomina\LiquidacionContrato;
use App\Models\Nomina\LiquidacionNomina;
use App\Models\Nomina\LiquidacionNominaEmpleado;
use Illuminate\Support\Collection;

/**
 * Comprobantes contables de la nómina (documento "Primera revisión al programa de nómina"):
 * - nomina: la nómina del mes; el neto pagado va por forma de pago (bancos / efectivo) en total.
 * - parafiscales: aportes a ARL, EPS, pensión y caja por entidad, contra el banco.
 * - provision: provisión general de prestaciones sociales del mes.
 * - prestaciones: pago de la nómina de liquidación de prestaciones sociales (prima) y reversa de la provisión.
 * - consolidacion: consolidación de cesantías, intereses y vacaciones al 31 de diciembre.
 * - liquidacion_contrato: liquidación del contrato y prestaciones sociales y reversa de la provisión.
 *
 * Las cuentas salen de nomina_cuentas_contables (Informes → Contables → Cuentas de los
 * comprobantes, pestaña Nómina). Las cifras se pueden modificar para cuadrarlas con lo
 * liquidado por el operador (PILA): se guardan en nomina_comprobantes. La línea del banco
 * siempre cuadra el comprobante; el neto se puede repartir en varios pagos (bancos distintos,
 * el mismo banco varias veces o efectivo): cada uno con su valor y el que va sin valor lleva el resto.
 */
class ComprobantesNominaService
{
    /**
     * @var array<string, string>
     */
    public const TIPOS = [
        'nomina' => 'COMPROBANTE CONTABLE DE LA NÓMINA',
        'parafiscales' => 'COMPROBANTE CONTABLE DE APORTES PARAFISCALES',
        'provision' => 'COMPROBANTE CONTABLE DE PROVISIÓN PARA PRESTACIONES SOCIALES',
        'prestaciones' => 'COMPROBANTE CONTABLE DE PAGO DE PRIMA LEGAL Y PRESTACIONES SOCIALES',
        'consolidacion' => 'COMPROBANTE CONTABLE DE CONSOLIDACIÓN DE PRESTACIONES SOCIALES',
        'liquidacion_contrato' => 'COMPROBANTE CONTABLE DE LIQUIDACIÓN DE CONTRATO Y PRESTACIONES SOCIALES',
    ];

    /**
     * Entidad de cada aporte en la ficha del empleado (la caja es una sola, la de la empresa).
     *
     * @var array<string, array{0: ?string, 1: string}>
     */
    public const APORTES = [
        'aporte_riesgos' => ['arl', 'APORTE A RIESGOS PROFESIONALES'],
        'aporte_salud' => ['eps', 'APORTE A EPS'],
        'aporte_pension' => ['fondo_pension', 'APORTE A FONDO DE PENSIONES'],
        'aporte_caja' => [null, 'APORTE A CAJAS DE COMPENSACIÓN'],
    ];

    /**
     * Medio de un pago del neto que no es un banco.
     */
    public const EFECTIVO = 'efectivo';

    private ?Collection $cuentas = null;

    public function __construct(private PrestacionesSocialesService $prestaciones) {}

    /**
     * Comprobantes que tiene una nómina según su tipo.
     *
     * @return list<string>
     */
    public function tiposDeNomina(LiquidacionNomina $liquidacion): array
    {
        return $liquidacion->esDeSueldos() ? ['nomina', 'parafiscales', 'provision'] : ['prestaciones'];
    }

    /**
     * Comprobante con los ajustes guardados aplicados.
     *
     * @return array{tipo: string, titulo: string, origen: int, lineas: list<array<string, mixed>>, debito: float, credito: float, ajustado: bool, banco_id: ?int, pagos: list<array{medio: string, valor: ?float}>, bancos: Collection<int, Banco>}
     */
    public function generar(string $tipo, LiquidacionNomina|LiquidacionContrato|int $origen): array
    {
        $registro = $this->registro($tipo, $origen);
        $banco = $registro?->banco;
        $lineas = $this->calculadas($tipo, $origen, $banco);
        $valores = $registro?->valores ?? [];

        foreach ($lineas as &$linea) {
            $linea['calculado'] = ['debito' => $linea['debito'], 'credito' => $linea['credito']];
            $linea['ajustado'] = false;
            if (! $linea['banco'] && isset($valores[$linea['clave']])) {
                $linea['debito'] = (float) $valores[$linea['clave']]['debito'];
                $linea['credito'] = (float) $valores[$linea['clave']]['credito'];
                $linea['ajustado'] = $linea['debito'] != $linea['calculado']['debito'] || $linea['credito'] != $linea['calculado']['credito'];
            }
        }
        unset($linea);

        $lineas = $this->repartirPagos($this->cuadrarConBanco($lineas), $registro?->pagos ?? []);
        $lineas = array_values(array_filter($lineas, fn (array $linea): bool => round($linea['debito'], 2) != 0.0 || round($linea['credito'], 2) != 0.0 || $linea['ajustado']));

        return [
            'tipo' => $tipo,
            'titulo' => self::TIPOS[$tipo],
            'origen' => $origen instanceof LiquidacionNomina || $origen instanceof LiquidacionContrato ? $origen->id : $origen,
            'lineas' => $lineas,
            'debito' => array_sum(array_column($lineas, 'debito')),
            'credito' => array_sum(array_column($lineas, 'credito')),
            'ajustado' => collect($lineas)->contains('ajustado', true),
            'banco_id' => $registro?->banco_id,
            'pagos' => $registro?->pagos ?: $this->pagosSugeridos($tipo, $origen, $registro?->banco_id),
            'bancos' => Banco::query()->orderBy('name')->get(),
        ];
    }

    /**
     * Guarda los pagos del neto (bancos o efectivo con su valor; el que va sin valor lleva el resto) y
     * las cifras modificadas (solo las que difieren de lo calculado).
     *
     * @param  array<string, array{debito?: mixed, credito?: mixed}>  $valores
     * @param  list<array{medio: string, valor: mixed}>  $pagos  medio = id del banco o «efectivo»
     */
    public function guardarAjustes(string $tipo, LiquidacionNomina|LiquidacionContrato|int $origen, array $pagos, array $valores, ?int $usuarioId): void
    {
        $pagos = $this->normalizarPagos($pagos);
        $banco = $this->primerBanco($pagos);
        $ajustes = [];

        foreach ($this->calculadas($tipo, $origen, $banco) as $linea) {
            if ($linea['banco'] || ! isset($valores[$linea['clave']])) {
                continue;
            }
            $debito = round((float) ($valores[$linea['clave']]['debito'] ?? 0));
            $credito = round((float) ($valores[$linea['clave']]['credito'] ?? 0));
            if ($debito != $linea['debito'] || $credito != $linea['credito']) {
                $ajustes[$linea['clave']] = ['debito' => $debito, 'credito' => $credito];
            }
        }

        ComprobanteNomina::query()->updateOrCreate(
            ['tipo' => $tipo, 'referencia' => $this->referencia($tipo, $origen)],
            ['banco_id' => $banco?->id, 'pagos' => $pagos ?: null, 'valores' => $ajustes ?: null, 'user_id' => $usuarioId],
        );
    }

    /**
     * Forma de pago de la nómina definida por el administrador: bancos de la empresa y/o efectivo con su
     * valor, sin relación con las cuentas de los empleados. Se guarda como los pagos del comprobante
     * que paga el neto (nómina o prestaciones) y no cambia sus cifras ajustadas.
     *
     * @param  list<array{medio: string, valor: mixed}>  $pagos  medio = id del banco o «efectivo»
     */
    public function guardarPagos(LiquidacionNomina $liquidacion, array $pagos, ?int $usuarioId): void
    {
        $pagos = $this->normalizarPagos($pagos);

        ComprobanteNomina::query()->updateOrCreate(
            ['tipo' => $this->tipoDelPago($liquidacion), 'referencia' => $this->referencia($this->tipoDelPago($liquidacion), $liquidacion)],
            ['banco_id' => $this->primerBanco($pagos)?->id, 'pagos' => $pagos ?: null, 'user_id' => $usuarioId],
        );
    }

    /**
     * Comprobante donde se paga el neto de la nómina.
     */
    public function tipoDelPago(LiquidacionNomina $liquidacion): string
    {
        return $liquidacion->esDeSueldos() ? 'nomina' : 'prestaciones';
    }

    /**
     * Forma de pago de la nómina: los pagos (los guardados o los sugeridos por el medio de pago de los
     * empleados), el valor de cada uno según el comprobante y la diferencia con el neto.
     *
     * @return array{tipo: string, definida: bool, pagos: list<array{medio: string, valor: ?float}>, detalle: list<array{medio: string, efectivo: bool, valor: float}>, total: float, neto: float, diferencia: float, bancos: Collection<int, Banco>}
     */
    public function formaDePago(LiquidacionNomina $liquidacion): array
    {
        $tipo = $this->tipoDelPago($liquidacion);
        $comprobante = $this->generar($tipo, $liquidacion);
        $detalle = collect($comprobante['lineas'])
            ->filter(fn (array $linea): bool => str_starts_with($linea['clave'], 'neto_'))
            ->map(fn (array $linea): array => [
                'medio' => str_contains($linea['concepto'], 'EFECTIVO') ? 'Efectivo (caja)' : $linea['tercero'],
                'efectivo' => str_contains($linea['concepto'], 'EFECTIVO'),
                'valor' => $linea['credito'] - $linea['debito'],
            ])->values()->all();
        $total = array_sum(array_column($detalle, 'valor'));
        $neto = (float) $this->filas($liquidacion)->sum('neto_pagar');

        return [
            'tipo' => $tipo,
            'definida' => (bool) $this->registro($tipo, $liquidacion)?->pagos,
            'pagos' => $comprobante['pagos'],
            'detalle' => $detalle,
            'total' => $total,
            'neto' => $neto,
            'diferencia' => $total - $neto,
            'bancos' => $comprobante['bancos'],
        ];
    }

    /**
     * Nómina acumulada: los comprobantes de varias nóminas del mes en uno por tipo. Las líneas de la
     * misma cuenta, tercero y concepto se suman (débitos y créditos por separado) y el texto nombra
     * todas las nóminas.
     *
     * @param  Collection<int, LiquidacionNomina>  $liquidaciones
     * @return list<array{tipo: string, titulo: string, lineas: list<array<string, mixed>>, debito: float, credito: float}>
     */
    public function acumulados(Collection $liquidaciones): array
    {
        $numeros = 'NÓMINAS No. '.$liquidaciones->pluck('id')->implode(' Y ');
        $porTipo = [];

        foreach ($liquidaciones as $liquidacion) {
            foreach ($this->tiposDeNomina($liquidacion) as $tipo) {
                foreach ($this->generar($tipo, $liquidacion)['lineas'] as $linea) {
                    $concepto = preg_replace('/NÓMINA No\. \d+/u', $numeros, $linea['concepto']);
                    $clave = implode('|', [$linea['cuenta'], $linea['tercero'], $linea['identificacion'], $concepto]);
                    $porTipo[$tipo][$clave] ??= ['cuenta' => $linea['cuenta'], 'concepto' => $concepto, 'tercero' => $linea['tercero'], 'identificacion' => $linea['identificacion'], 'debito' => 0.0, 'credito' => 0.0];
                    $porTipo[$tipo][$clave]['debito'] += $linea['debito'];
                    $porTipo[$tipo][$clave]['credito'] += $linea['credito'];
                }
            }
        }

        return collect($porTipo)->map(fn (array $lineas, string $tipo): array => [
            'tipo' => $tipo,
            'titulo' => self::TIPOS[$tipo].' ACUMULADA',
            'lineas' => array_values($lineas),
            'debito' => array_sum(array_column($lineas, 'debito')),
            'credito' => array_sum(array_column($lineas, 'credito')),
        ])->values()->all();
    }

    /**
     * Forma de pago de varias nóminas juntas: el valor de cada banco o del efectivo sumado.
     *
     * @param  Collection<int, LiquidacionNomina>  $liquidaciones
     * @return array{detalle: list<array{medio: string, efectivo: bool, valor: float}>, total: float, neto: float, diferencia: float}
     */
    public function formaDePagoAcumulada(Collection $liquidaciones): array
    {
        $formas = $liquidaciones->map(fn (LiquidacionNomina $liquidacion): array => $this->formaDePago($liquidacion));
        $detalle = $formas->flatMap(fn (array $forma): array => $forma['detalle'])
            ->groupBy('medio')
            ->map(fn (Collection $pagos, string $medio): array => ['medio' => $medio, 'efectivo' => (bool) $pagos->first()['efectivo'], 'valor' => (float) $pagos->sum('valor')])
            ->values()
            ->all();

        return [
            'detalle' => $detalle,
            'total' => (float) $formas->sum('total'),
            'neto' => (float) $formas->sum('neto'),
            'diferencia' => (float) $formas->sum('diferencia'),
        ];
    }

    /**
     * Pagos que se proponen mientras no se guarden: en la nómina, el efectivo de los empleados que cobran
     * en efectivo y el resto al banco; en los demás comprobantes, el banco elegido.
     *
     * @return list<array{medio: string, valor: ?float}>
     */
    private function pagosSugeridos(string $tipo, LiquidacionNomina|LiquidacionContrato|int $origen, ?int $bancoId): array
    {
        $banco = ['medio' => (string) ($bancoId ?? ''), 'valor' => null];
        if (! $origen instanceof LiquidacionNomina || ! in_array($tipo, ['nomina', 'prestaciones'], true)) {
            return [$banco];
        }

        $efectivo = (float) $this->filas($origen)->where('medio_pago', 'Efectivo')->sum('neto_pagar');

        return $efectivo > 0 ? [['medio' => self::EFECTIVO, 'valor' => round($efectivo)], $banco] : [$banco];
    }

    /**
     * @param  list<array{medio?: mixed, valor?: mixed}>  $pagos
     * @return list<array{medio: string, valor: ?float}>
     */
    private function normalizarPagos(array $pagos): array
    {
        return array_values(array_map(fn (array $pago): array => [
            'medio' => (string) $pago['medio'],
            'valor' => ($pago['valor'] ?? '') === '' || $pago['valor'] === null ? null : round((float) $pago['valor']),
        ], array_filter($pagos, fn (array $pago): bool => ($pago['medio'] ?? '') !== '')));
    }

    /**
     * @param  list<array{medio: string, valor: ?float}>  $pagos
     */
    private function primerBanco(array $pagos): ?Banco
    {
        $bancoId = collect($pagos)->first(fn (array $pago): bool => $pago['medio'] !== self::EFECTIVO)['medio'] ?? null;

        return $bancoId ? Banco::query()->find((int) $bancoId) : null;
    }

    /**
     * Vuelve a las cifras calculadas (conserva el banco elegido).
     */
    public function restablecer(string $tipo, LiquidacionNomina|LiquidacionContrato|int $origen): void
    {
        $this->registro($tipo, $origen)?->update(['valores' => null]);
    }

    /**
     * Informe de parafiscales a pagar: por beneficiario (ARL, cajas y fondos de pensiones), subtotal,
     * más EPS, total aportes. Sale del comprobante de aportes parafiscales (con sus ajustes).
     *
     * @return array{beneficiarios: list<array{tipo: string, entidad: string, valor: float}>, subtotal: float, eps: list<array{tipo: string, entidad: string, valor: float}>, total_eps: float, total: float}
     */
    public function parafiscalesAPagar(LiquidacionNomina $liquidacion): array
    {
        $tipos = ['aporte_riesgos' => 'RIESGOS PROFESIONALES (ARL)', 'aporte_caja' => 'CAJA DE COMPENSACIÓN', 'aporte_pension' => 'FONDO DE PENSIONES', 'aporte_salud' => 'EPS'];
        $filas = collect($this->generar('parafiscales', $liquidacion)['lineas'])
            ->reject(fn (array $linea): bool => $linea['banco'])
            ->map(fn (array $linea): array => [
                'concepto' => explode('|', $linea['clave'])[0],
                'tipo' => $tipos[explode('|', $linea['clave'])[0]] ?? '',
                'entidad' => $linea['tercero'],
                'valor' => $linea['debito'] - $linea['credito'],
            ]);
        $beneficiarios = $filas->where('concepto', '!=', 'aporte_salud')
            ->sortBy(fn (array $fila): int => array_search($fila['concepto'], array_keys($tipos), true))
            ->map(fn (array $fila): array => ['tipo' => $fila['tipo'], 'entidad' => $fila['entidad'], 'valor' => $fila['valor']])->values()->all();
        $eps = $filas->where('concepto', 'aporte_salud')
            ->map(fn (array $fila): array => ['tipo' => $fila['tipo'], 'entidad' => $fila['entidad'], 'valor' => $fila['valor']])->values()->all();
        $subtotal = array_sum(array_column($beneficiarios, 'valor'));
        $totalEps = array_sum(array_column($eps, 'valor'));

        return ['beneficiarios' => $beneficiarios, 'subtotal' => $subtotal, 'eps' => $eps, 'total_eps' => $totalEps, 'total' => $subtotal + $totalEps];
    }

    /**
     * Líneas calculadas del comprobante (sin ajustes).
     *
     * @return list<array{clave: string, cuenta: ?string, concepto: string, tercero: string, identificacion: string, debito: float, credito: float, banco: bool}>
     */
    public function calculadas(string $tipo, LiquidacionNomina|LiquidacionContrato|int $origen, ?Banco $banco = null): array
    {
        return match ($tipo) {
            'nomina' => $this->nomina($origen, $banco),
            'parafiscales' => $this->parafiscales($origen, $banco),
            'provision' => $this->provision($origen),
            'prestaciones' => $this->pagoPrestaciones($origen, $banco),
            'consolidacion' => $this->consolidacion((int) $origen),
            'liquidacion_contrato' => $this->liquidacionContrato($origen, $banco),
        };
    }

    public function referencia(string $tipo, LiquidacionNomina|LiquidacionContrato|int $origen): string
    {
        return match (true) {
            $origen instanceof LiquidacionNomina => 'nomina:'.$origen->id,
            $origen instanceof LiquidacionContrato => 'contrato:'.$origen->id,
            default => 'anio:'.$origen,
        };
    }

    private function registro(string $tipo, LiquidacionNomina|LiquidacionContrato|int $origen): ?ComprobanteNomina
    {
        return ComprobanteNomina::query()->with('banco')->where('tipo', $tipo)->where('referencia', $this->referencia($tipo, $origen))->first();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function nomina(LiquidacionNomina $liquidacion, ?Banco $banco): array
    {
        $sufijo = ' NÓMINA No. '.$liquidacion->id.' MES DE '.$liquidacion->nombreDelMes();
        $lineas = [];

        foreach ($this->filas($liquidacion) as $fila) {
            foreach ([
                'basico' => $fila->basico,
                'vacaciones' => $fila->vacaciones,
                'recargos' => $fila->totalRecargos(),
                'auxilio_transporte' => $fila->auxilio_transporte,
                'cesantias' => $fila->cesantias,
                'intereses_cesantias' => $fila->intereses_cesantias,
                'prima' => $fila->prima,
                'salud_pension' => $fila->salud + $fila->pension,
                'anticipos_faltantes' => $fila->anticipos + $fila->faltantes,
            ] as $concepto => $valor) {
                $lineas[] = $this->linea($concepto.'|'.$fila->empleado_id, $concepto, $this->nombre($concepto).$sufijo, $valor, $fila->empleado->nombre_completo, (string) $fila->empleado->numero_documento);
            }
        }

        return [...$lineas, ...$this->pagos($liquidacion, $banco, 'NETO PAGADO'.$sufijo)];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function parafiscales(LiquidacionNomina $liquidacion, ?Banco $banco): array
    {
        $sufijo = ' NÓMINA No. '.$liquidacion->id.' MES DE '.$liquidacion->nombreDelMes();
        $caja = mb_strtoupper((string) config('nomina.caja_compensacion'));
        $lineas = [];

        foreach (self::APORTES as $concepto => [$campoEntidad, $nombre]) {
            $porEntidad = [];
            foreach ($this->filas($liquidacion) as $fila) {
                $entidad = $campoEntidad === null ? $caja : mb_strtoupper(trim((string) $fila->empleado->{$campoEntidad}));
                $entidad = $entidad !== '' ? $entidad : 'SIN ENTIDAD';
                $porEntidad[$entidad] = ($porEntidad[$entidad] ?? 0) + (float) $fila->{$concepto};
            }
            ksort($porEntidad);
            foreach ($porEntidad as $entidad => $valor) {
                $lineas[] = $this->linea($concepto.'|'.$entidad, $concepto, $nombre.$sufijo, $valor, $entidad);
            }
        }

        $lineas[] = $this->lineaBanco('banco', 'NETO PAGADO APORTES'.$sufijo, $banco);

        return $lineas;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function provision(LiquidacionNomina $liquidacion): array
    {
        $total = (float) $this->filas($liquidacion)->sum(fn (LiquidacionNominaEmpleado $fila): float => $fila->totalProvisiones());
        $concepto = 'PROVISIÓN GENERAL PREST. SOC. NÓMINA No. '.$liquidacion->id.' DE '.$liquidacion->nombreDelMes();

        return [
            $this->linea('provision_gasto', 'provision_gasto', $concepto, $total, 'GENERAL'),
            $this->linea('provision_pasivo', 'provision_pasivo', $concepto, $total, 'GENERAL'),
        ];
    }

    /**
     * Pago de la nómina de liquidación de prestaciones (prima, cesantías, intereses) y reversa de la provisión.
     *
     * @return list<array<string, mixed>>
     */
    private function pagoPrestaciones(LiquidacionNomina $liquidacion, ?Banco $banco): array
    {
        $sufijo = ' NÓMINA No. '.$liquidacion->id.' DE '.$liquidacion->nombreDelMes();
        $lineas = [];
        $totalPrestaciones = 0.0;

        foreach ($this->filas($liquidacion) as $fila) {
            foreach (['prima' => 'PAGO PRIMA LEGAL', 'cesantias' => 'PAGO CESANTÍAS', 'intereses_cesantias' => 'PAGO INTERESES S/CESANTÍAS'] as $concepto => $nombre) {
                $lineas[] = $this->linea($concepto.'|'.$fila->empleado_id, $concepto, $nombre.$sufijo, (float) $fila->{$concepto}, $fila->empleado->nombre_completo, (string) $fila->empleado->numero_documento);
                $totalPrestaciones += (float) $fila->{$concepto};
            }
            foreach (['salud_pension' => $fila->salud + $fila->pension, 'anticipos_faltantes' => $fila->anticipos + $fila->faltantes] as $concepto => $valor) {
                $lineas[] = $this->linea($concepto.'|'.$fila->empleado_id, $concepto, $this->nombre($concepto).$sufijo, $valor, $fila->empleado->nombre_completo, (string) $fila->empleado->numero_documento);
            }
        }

        return [
            ...$lineas,
            ...$this->pagos($liquidacion, $banco, 'NETO PAGADO'.$sufijo),
            ...$this->reversaProvision('REVERSA PROVISIÓN PREST. SOC.'.$sufijo, $totalPrestaciones),
        ];
    }

    /**
     * Consolidación al 31 de diciembre: pasivo por empleado contra el gasto, y reversa de la provisión del año.
     *
     * @return list<array<string, mixed>>
     */
    private function consolidacion(int $anio): array
    {
        $fecha = ' A DIC 31 DE '.$anio;
        $lineas = [];
        $total = 0.0;
        $conceptos = [
            'cesantias' => ['consolidado_cesantias', 'cesantias', 'CONSOLIDACIÓN CESANTÍAS'],
            'intereses' => ['consolidado_intereses', 'intereses_cesantias', 'CONSOLIDACIÓN INT. CESANTÍAS'],
            'vacaciones' => ['consolidado_vacaciones', 'vacaciones', 'CONSOLIDACIÓN VACACIONES'],
        ];

        $filas = $this->prestaciones->consolidacion($anio);
        foreach ($conceptos as $campo => [$pasivo, , $nombre]) {
            foreach ($filas as $fila) {
                $lineas[] = $this->linea($pasivo.'|'.$fila['empleado']->id, $pasivo, $nombre.$fecha, (float) $fila[$campo], $fila['empleado']->nombre_completo, (string) $fila['empleado']->numero_documento);
            }
        }
        foreach ($conceptos as $campo => [, $gasto, $nombre]) {
            foreach ($filas as $fila) {
                $lineas[] = $this->linea($gasto.'|'.$fila['empleado']->id, $gasto, $nombre.$fecha, (float) $fila[$campo], $fila['empleado']->nombre_completo, (string) $fila['empleado']->numero_documento);
                $total += (float) $fila[$campo];
            }
        }

        return [...$lineas, ...$this->reversaProvision('REVERSA CONSOLIDAC. PRESTAC. SOC.'.$fecha, $total)];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function liquidacionContrato(LiquidacionContrato $liquidacion, ?Banco $banco): array
    {
        $empleado = $liquidacion->empleado;
        $tercero = [$empleado->nombre_completo, (string) $empleado->numero_documento];
        $lineas = [];

        foreach ([
            ['sueldo', 'basico', 'SUELDO PENDIENTE', $liquidacion->sueldo_pendiente],
            ['recargos', 'recargos', 'RECARGOS NOCTURNOS Y FESTIVOS', $liquidacion->recargos_nocturnos + $liquidacion->recargos_festivos],
            ['auxilio', 'auxilio_transporte', 'AUXILIO DE TRANSPORTE', $liquidacion->auxilio_transporte],
            ['cesantias', 'cesantias', 'CESANTÍAS', $liquidacion->cesantias],
            ['intereses', 'intereses_cesantias', 'INTERESES SOBRE CESANTÍAS', $liquidacion->intereses_cesantias],
            ['prima', 'prima', 'PRIMA DE SERVICIOS', $liquidacion->prima],
            ['vacaciones', 'vacaciones', 'VACACIONES PENDIENTES', $liquidacion->vacaciones],
            ['salud', 'salud_pension', 'DEDUCCIÓN EPS', $liquidacion->salud],
            ['pension', 'salud_pension', 'DEDUCCIÓN PENSIONES', $liquidacion->pension],
        ] as [$clave, $concepto, $nombre, $valor]) {
            $lineas[] = $this->linea($clave, $concepto, $nombre, (float) $valor, ...$tercero);
        }
        $lineas[] = $this->linea('otras_deducciones', 'anticipos_faltantes', 'OTRAS DEDUCCIONES (FALTANTES, ANTICIPOS)', (float) $liquidacion->otras_deducciones, 'GENERAL');
        $lineas[] = $this->lineaBanco('banco', 'NETO PAGADO LIQUIDACIÓN '.$empleado->nombre_completo, $banco, $empleado->nombre_completo, (string) $empleado->numero_documento);

        return [...$lineas, ...$this->reversaProvision('REVERSA PROVISIÓN PREST. SOC. ESTA LIQUIDACIÓN', $liquidacion->subtotalPrestaciones())];
    }

    /**
     * Neto pagado en total y no por empleado: bancos (cuadra el comprobante) y efectivo.
     *
     * @return list<array<string, mixed>>
     */
    private function pagos(LiquidacionNomina $liquidacion, ?Banco $banco, string $concepto): array
    {
        // Con la forma de pago definida todo el neto se reparte en sus pagos; si no, el efectivo sale de los empleados.
        $definida = (bool) $this->registro($this->tipoDelPago($liquidacion), $liquidacion)?->pagos;
        $efectivo = $definida ? 0.0 : (float) $this->filas($liquidacion)->where('medio_pago', 'Efectivo')->sum('neto_pagar');

        return [
            $this->linea('neto_efectivo', 'efectivo', $concepto.' - EFECTIVO', $efectivo, 'GENERAL'),
            $this->lineaBanco('neto_bancos', $concepto.' - BANCOS', $banco),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function reversaProvision(string $concepto, float $valor): array
    {
        return [
            ['debito' => $valor, 'credito' => 0.0] + $this->linea('reversa_pasivo', 'provision_pasivo', $concepto, 0, 'GENERAL'),
            ['debito' => 0.0, 'credito' => $valor] + $this->linea('reversa_gasto', 'provision_gasto', $concepto, 0, 'GENERAL'),
        ];
    }

    /**
     * Línea con la cuenta y la naturaleza del concepto.
     *
     * @return array<string, mixed>
     */
    private function linea(string $clave, string $concepto, string $texto, float $valor, string $tercero, string $identificacion = ''): array
    {
        $cuenta = $this->cuentas()->get($concepto);
        $esDebito = ($cuenta?->naturaleza ?? CuentaContableNomina::NATURALEZA_DEBITO) === CuentaContableNomina::NATURALEZA_DEBITO;

        return [
            'clave' => $clave,
            'cuenta' => $cuenta?->cuenta,
            'concepto' => $texto,
            'tercero' => $tercero,
            'identificacion' => $identificacion,
            'debito' => $esDebito ? round($valor) : 0.0,
            'credito' => $esDebito ? 0.0 : round($valor),
            'banco' => false,
        ];
    }

    /**
     * Línea del banco: el valor lo pone cuadrarConBanco().
     *
     * @return array<string, mixed>
     */
    private function lineaBanco(string $clave, string $concepto, ?Banco $banco, ?string $tercero = null, string $identificacion = ''): array
    {
        return [
            'clave' => $clave,
            'cuenta' => $banco?->cuenta_contable ?: $this->cuentas()->get('bancos')?->cuenta,
            'concepto' => $concepto,
            'tercero' => $tercero ?? ($banco?->name ? mb_strtoupper($banco->name) : 'ELEGIR BANCO'),
            'identificacion' => $identificacion,
            'debito' => 0.0,
            'credito' => 0.0,
            'banco' => true,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     * @return list<array<string, mixed>>
     */
    private function cuadrarConBanco(array $lineas): array
    {
        $saldo = 0.0;
        foreach ($lineas as $linea) {
            if (! $linea['banco']) {
                $saldo += $linea['debito'] - $linea['credito'];
            }
        }

        foreach ($lineas as &$linea) {
            if ($linea['banco']) {
                $linea['debito'] = max(-$saldo, 0.0);
                $linea['credito'] = max($saldo, 0.0);
                $linea['calculado'] = ['debito' => $linea['debito'], 'credito' => $linea['credito']];
                $linea['ajustado'] = false;
                $saldo = 0.0;
            }
        }

        return $lineas;
    }

    /**
     * Reparte la línea del banco en los pagos elegidos: cada uno con su valor y el que va sin valor
     * con el resto. Sin pagos registrados queda la línea del banco tal cual (un solo banco). Si los
     * valores no suman el neto, el comprobante muestra el descuadre.
     *
     * @param  list<array<string, mixed>>  $lineas
     * @param  list<array{medio: string, valor: ?float}>  $pagos
     * @return list<array<string, mixed>>
     */
    private function repartirPagos(array $lineas, array $pagos): array
    {
        $indice = collect($lineas)->search(fn (array $linea): bool => $linea['banco']);
        if ($indice === false || $pagos === []) {
            return $lineas;
        }

        $original = $lineas[$indice];
        $lado = $original['debito'] > 0 ? 'debito' : 'credito';
        $total = $original[$lado];
        $resto = max(0.0, $total - array_sum(array_map(fn (array $pago): float => (float) ($pago['valor'] ?? 0), $pagos)));
        $conResto = collect($pagos)->search(fn (array $pago): bool => $pago['valor'] === null);
        $bancos = Banco::query()->whereIn('id', collect($pagos)->pluck('medio')->reject(self::EFECTIVO))->get()->keyBy('id');
        $nuevas = [];

        foreach ($pagos as $numero => $pago) {
            $valor = $pago['valor'] !== null ? (float) $pago['valor'] : ($numero === $conResto ? $resto : 0.0);
            $banco = $bancos->get((int) $pago['medio']);
            $efectivo = $pago['medio'] === self::EFECTIVO;
            $nuevas[] = [
                'clave' => count($pagos) === 1 ? $original['clave'] : $original['clave'].'#'.($numero + 1),
                'cuenta' => $efectivo ? $this->cuentas()->get('efectivo')?->cuenta : ($banco?->cuenta_contable ?: $this->cuentas()->get('bancos')?->cuenta),
                'concepto' => $original['concepto'].($efectivo ? ' - PAGO EN EFECTIVO' : (count($pagos) > 1 ? ' - PAGO '.($numero + 1) : '')),
                // En la liquidación de contrato el tercero del pago es el empleado.
                'tercero' => $original['identificacion'] !== '' ? $original['tercero'] : ($efectivo ? 'GENERAL' : ($banco ? mb_strtoupper($banco->name) : 'ELEGIR BANCO')),
                'debito' => $lado === 'debito' ? $valor : 0.0,
                'credito' => $lado === 'credito' ? $valor : 0.0,
                'banco' => true,
                'calculado' => ['debito' => 0.0, 'credito' => 0.0],
                'ajustado' => false,
            ] + $original;
        }

        array_splice($lineas, $indice, 1, $nuevas);

        return $lineas;
    }

    /**
     * @return Collection<int, LiquidacionNominaEmpleado>
     */
    private function filas(LiquidacionNomina $liquidacion): Collection
    {
        return $liquidacion->empleados()->with('empleado')->get()
            ->sortBy(fn (LiquidacionNominaEmpleado $fila): string => $fila->empleado->nombreParaNomina())
            ->values();
    }

    private function nombre(string $concepto): string
    {
        return (string) $this->cuentas()->get($concepto)?->nombre;
    }

    /**
     * @return Collection<string, CuentaContableNomina>
     */
    private function cuentas(): Collection
    {
        return $this->cuentas ??= CuentaContableNomina::query()->get()->keyBy('concepto');
    }
}
