---
paths:
  - 'app/Services/Nomina/**'
---

# Nomina

## Nómina del mes y prestaciones (plantilla NOMINA PARA PROGRAMACION)
NominaLiquidacionService replica la hoja NOMINA: básico = sueldo/30×días; vacaciones = sueldo/30×(disfrutadas+dinero); recargos = horas × valor hora del PARÁMETRO (salario mínimo/horas_mensuales redondeado a pesos, $7.959 en 2026; no el sueldo del empleado); base aportes = básico+vacaciones+recargos; auxilio = aux/30×días; salud y pensión del empleado y aportes del empleador sobre la base; provisiones sobre el total devengado y los intereses sobre la provisión de cesantías (así lo hace la plantilla). Todo se redondea a pesos y se guarda en nomina_liquidacion_empleados; APROBADA queda fija y solo esas alimentan acumulados, prima, consolidación y certificados (PrestacionesSocialesService). Días con DAYS360 europeo +1 (dias360). Liquidación de contrato: base = promedio de 12 meses liquidados (ingreso salarial llevado a 30 días) o sueldo+auxilio sin historial; cesantías base/360×días año, intereses ×12%/360×días año, prima base/360×días semestre; los días de sanción se restan de los días liquidados y la base se puede digitar (base_manual). Cuentas de la contabilización en nomina_cuentas_contables (la de bancos no venía en la plantilla). Datos del empleador en config/nomina.php (NOMINA_* en .env).

## Primera revisión (dic 2026): decisiones del usuario
- Vacaciones (liquidación de contrato y consolidación) = días que se deben según el libro de vacaciones (15 por cada 360 desde el ingreso, menos disfrutados y en dinero; diasVacacionesPendientes) × base o promedio ÷ 30. No por días del año.
- Término fijo: las renovaciones NO liquidan prestaciones; fecha_ingreso es la del primer contrato. Si al renovar sí se liquidaron, la ficha guarda prestaciones_liquidadas_hasta y todo se cuenta desde el día siguiente (PrestacionesSocialesService::desde).
- Nóminas con tipo: mensual (una por mes) y prestaciones ("NÓMINA DE LIQUIDACIÓN DE PRESTACIONES SOCIALES MES DE X", varias por mes, sin días ni provisiones). "Llevar a nómina" de prima/intereses usa o crea la de prestaciones.
- Costo total de la nómina no incluye aporte_salud (la EPS la paga el empleado), pero el comprobante de parafiscales sí lleva la EPS.
- Comprobantes (ComprobantesNominaService): las cifras se ajustan al PILA guardando solo las diferencias por clave de línea en nomina_comprobantes; la línea del banco nunca se edita y siempre cuadra. El neto pagado va en total por forma de pago, no por empleado.
- Cerrar la nómina mensual cierra su planilla de turnos. La planilla se programa por turno (programacion[fecha][turno][] = empleados) y las horas de una semana incluyen los días del mes vecino.

## Planilla de turnos: varios turnos por día y horarios llamados (14/12/2026)
- Un empleado puede tener varios turnos el mismo día (única: planilla+empleado+fecha+turno). PlanillaTurnosService::guardar bloquea dos turnos cuyos horarios se crucen, incluida la noche anterior que termina en la mañana; los que solo se tocan (6AM-2PM y 2PM-10PM) sí se permiten. bloqueo-cruces.blade.php hace lo mismo en pantalla. En el resumen, dias[fecha] y fuera[fecha] son listas de asignaciones.
- Los horarios se crean, modifican y borran en el catálogo nomina.turnos. Cada planilla guarda en nomina_planillas_turnos.horarios los que se llamaron con el botón «Horarios de la planilla»; se muestran esos más los que ya tienen operarios. Con horarios null (planillas anteriores) se muestran todos los activos.
## Segunda revisión (14/12/2026): quincenas, anulación, pagos y renovaciones
- Tipos de nómina: mensual, quincena (quincena 1 = días 1-15, 2 = 16-fin, 15 días base) y prestaciones (varias por mes, con descripción). Los sueldos de un mes van en UNA mensual o en DOS quincenas, nunca ambas (LiquidacionNominaController::sueldosYaLiquidados). esDeSueldos() = mensual o quincena (aportes, provisiones, recargos, comprobantes nomina/parafiscales/provision); esMensual() es solo la mensual. Las quincenas toman los recargos de los turnos de sus días (PlanillaTurnosService::horasEntre) y solo la mensual o la segunda quincena cierran la planilla (cierraLaPlanilla). En acumulados, dos quincenas cuentan como un mes.
- Corregir = «Reabrir»; «Anular» (con motivo) deja la nómina en estado anulada: se conserva, no se edita ni se reabre, no cuenta (todo lo que suma usa estado aprobada) y libera el periodo para crear otra. Las vistas usan esEditable() (solo borrador).
- La forma de pago por empleado (medio_pago) se cambia en la pestaña Forma de pago aun con la nómina cerrada: no cambia valores, solo el comprobante.
- Comprobantes: nomina_comprobantes.pagos = [{medio: id del banco o "efectivo", valor|null}] reparte la línea del banco (repartirPagos); el pago sin valor lleva el resto (solo uno). Sin pagos queda la línea del banco elegido (banco_id).
- Planilla de turnos: se reabre y se anula (elimina) aunque esté cerrada, salvo que la nómina de sueldos del mes esté cerrada (para anular).
- Empleado: fecha_ingreso es la inicial (cuenta para prestaciones); fecha_ultima_renovacion solo informa y controla vencimientos.

## Tercera revisión (16/12/2026): ausencias, horas extra, forma de pago, base, compartir y acumular
- Ausencias (nomina_ausencias: incapacidad, suspensión, permiso y licencia no remunerados; sin cruces por empleado) restan días: diasSugeridos de la nómina, prima, consolidación, liquidación de contrato (dias_ausencia = las del año) y vacaciones pendientes (Empleado::diasAusente).
- Horas extra = exceso semanal (domingo-sábado) sobre horas_semanales vigente; cada semana se paga en el periodo que contiene su SÁBADO y suma turnos de todos sus días. El exceso son las últimas horas de la semana, partidas en diurnas/nocturnas según esos turnos (PlanillaTurnosService::horasExtra). Valor = hora ordinaria × (1 + % extra). La extra nocturna ya paga lo nocturno: traerRecargos la resta de horas_nocturnas. Entran a base de aportes, totalRecargos e ingreso salarial.
- La forma de pago de la nómina es de la empresa: se guarda como pagos del comprobante que paga el neto (nomina o prestaciones; guardarPagos). Con pagos guardados no hay línea de efectivo por empleados; sin guardar se proponen el efectivo de los empleados en efectivo y el resto al banco. El medio por empleado solo informa (abono/PCE).
- La base de liquidación muestra sus cifras (detalleBaseLiquidacion): nómina, días, básico, recargos y extras, auxilio, ingreso, llevado a 30.
- La planilla se comparte con URL::temporarySignedRoute (planillas-turnos.compartida, fuera de auth, 90 días); siempre muestra la programación vigente.
- Nómina acumulada (nominas/acumulada?ids[]=): dos o más del mismo mes, no anuladas; comprobantes sumados por tipo, cuenta, tercero y concepto (acumulados) y forma de pago sumada. No guarda nada.
