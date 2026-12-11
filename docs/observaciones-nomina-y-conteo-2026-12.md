# Observaciones de nómina y conteo — diciembre de 2026

Recoge las observaciones de los usuarios sobre los módulos de **conteo** y **nómina**, cómo se resolvió cada una, dónde se ve en el sistema y qué queda pendiente por hacer.

Todos los cambios están en producción y en GitHub (rama `main`). En el servidor de pruebas pasan los 388 tests.

---

## 1. Conteo

| # | Observación | Solución | Dónde se ve | Commit |
|---|---|---|---|---|
| 1 | En el cuadre de efectivo del conteo 3 hay un retiro de $20.000 («ABONO TC BBVA - BANCO BBVA») que no pasó al comprobante. | Los **retiros antes de este cierre** van al comprobante contable de conteo: débito a la cuenta del destino y crédito a caja (11050501), después de los gastos. | Conteo → Comprobante contable | `eda2aa3` |
| 2 | En **Cuentas de los comprobantes** solo se podían agregar cuentas en Conteo, Bancos y Cajas. En Compras, Ventas y Recaudos de cartera no. | Ahora se pueden agregar cuentas en compras, ventas y recaudos, y van a su comprobante. | Informes → Contables → Cuentas de los comprobantes | `b78c206`, `b34da1b` |
| 3 | El margen mayorista y su porcentaje no aparecían para modificarlos. | El margen mayorista se edita en la pestaña Compras de Cuentas de los comprobantes. | Informes → Contables → Cuentas de los comprobantes → Compras | `b78c206` |
| 4 | En **Control de moneda** faltaba la lista para elegir el **destino de los fondos** de los retiros de moneda, y que se registraran en el comprobante de conteo. | El concepto de cada retiro de moneda se elige de la lista del destino de los fondos y es obligatorio si la fila tiene valor. Va al comprobante: débito a la cuenta del destino y crédito a caja. En un conteo cerrado, administración puede corregirlos sin cambiar el saldo inicial. | Conteo → Control de moneda / Comprobante contable | `4c00e10` |

### Pendiente en conteo

- **Conteo 1:** tiene un retiro de moneda de antes del cambio, «CONSIGNACION CHEVRON» por $1.500.000, sin destino. Un usuario de administración debe entrar a Control de moneda del conteo 1, elegirle el destino y guardar. Si el destino no existe, primero se agrega en Cuentas de los comprobantes, pestaña Conteo.

---

## 2. Nómina — documento «Primera revisión al programa de nómina»

### 2.1 Planilla de turnos

| Observación | Solución | Commit |
|---|---|---|
| Programar primero los horarios de los turnos y luego asignar el operario. | La pantalla **Programar turnos** abre **por turno**: las filas son los turnos y las columnas los días. En cada celda se eligen uno o varios operarios. La vista por empleado sigue disponible y un operario no puede quedar en dos turnos el mismo día. | `c6e910a` |
| El total de horas de la primera semana debe incluir los días que pertenecen al mes anterior. | Las horas de cada semana suman también los turnos de los días del mes vecino, programados en la planilla de ese mes. | `c6e910a` |
| Noviembre está cerrado en nómina pero su planilla de turnos aparecía en BORRADOR. | Se corrigió noviembre. Desde ahora, al cerrar la nómina del mes también se cierra su planilla. | `9d71ae1` |

### 2.2 Aportes del empleador

| Observación | Solución | Commit |
|---|---|---|
| Cambiar el nombre a «Aportes parafiscales». | Cambiado en la nómina. | `9d71ae1` |
| Informe de parafiscales a pagar por beneficiario (caja, ARL, etc.): subtotal + EPS = total aportes. | Pestaña **Parafiscales** de la nómina: ARL, caja y fondos de pensión con su subtotal, más la EPS y el total. Sale del comprobante de parafiscales, con los ajustes que se le hayan hecho. | `9d71ae1` |
| El costo total de la nómina no lleva la salud, porque la paga el empleado. | El costo total ya no incluye la salud. El comprobante de parafiscales sí lleva la EPS, como se pidió: se calcula en la nómina y se recupera por descuento al trabajador. | `9d71ae1` |

### 2.3 Nómina del mes

| Observación | Solución | Commit |
|---|---|---|
| Pasar los botones Volver, Reabrir, Desprendibles y Aprobar a donde están las novedades. | Los botones Volver, Desprendibles y Cerrar/Reabrir quedaron arriba de las pestañas. «Aprobar» ahora se llama «Cerrar nómina». | `9d71ae1` |
| Desprendibles: imprimir uno o todos, dos por página (media hoja). | Se elige un empleado o todos, dos por hoja (media hoja) o uno por hoja, en pantalla o PDF. | `9d71ae1` |
| Formas de pago (bancos / efectivo) al final de la nómina; el comprobante lleva totales por forma de pago, no valores individuales. | El cuadro de formas de pago está al final de la pestaña Nómina. En el comprobante el neto pagado va en total: una línea de efectivo y una de bancos. | `9d71ae1` |
| Definir cómo se cierra la nómina. | La pantalla muestra los pasos: 1) digitar las novedades y «Guardar y calcular»; 2) revisar los avisos, la forma de pago y los comprobantes; 3) «Cerrar nómina». Una nómina cerrada queda fija hasta que se reabre. | `9d71ae1` |
| Un comprobante por nómina y nóminas adicionales por liquidación de contrato o evento. Las primas y liquidaciones llevan una nómina adicional, «NÓMINA DE LIQUIDACIÓN DE PRESTACIONES SOCIALES mes de xxx». | Al crear una nómina se elige el tipo: **Nómina del mes** (una por mes) o **Nómina de liquidación de prestaciones sociales** (puede haber varias en el mes). Cada una tiene sus propios comprobantes. | `9d71ae1` |
| El comprobante debe poder ajustarse a lo que liquidó el operador (PILA). | Las cifras de cada comprobante se pueden modificar y guardar. «Restablecer» vuelve a lo calculado. La línea del banco no se edita: siempre cuadra el comprobante. | `9d71ae1` |
| Las formas de pago del empleado son solo para el enlace con PCE y el abono. | El comprobante ya no lleva el neto por empleado ni por banco del empleado. | `9d71ae1` |

### 2.4 Comprobantes contables

Cuentas, conceptos y valores se pueden modificar. Las cuentas y los nombres de los conceptos se configuran en Informes → Contables → Cuentas de los comprobantes → **Nómina**, agrupados por comprobante.

| Comprobante | Dónde se ve | Contenido |
|---|---|---|
| Nómina | Nómina del mes → Comprobantes | Conceptos por empleado. El neto pagado va en total por efectivo y bancos. |
| Aportes parafiscales | Nómina del mes → Comprobantes | Débitos a ARL 510568, EPS 510569, pensiones 510570 y caja 510572, con cada entidad como tercero. Crédito al banco elegido por el neto. |
| Provisión de prestaciones sociales | Nómina del mes → Comprobantes | Débito a 510599 y crédito a 261025, con tercero General. |
| Pago de prima y prestaciones | Nómina de prestaciones → Comprobantes | Prima, cesantías e intereses por empleado y crédito al banco. Incluye la reversa 261025 / 510599. |
| Consolidación de prestaciones | Prestaciones → Consolidación | Créditos a 251010, 251501 y 252501 por empleado. Débitos a 510530, 510533 y 510539 por empleado. Reversa 261025 / 510599 por el total. |
| Liquidación de contrato | Liquidación del contrato | Débitos por sueldo, recargos, auxilio, cesantías, intereses, prima y vacaciones. Créditos por EPS, pensión, otras deducciones (11050501) y banco. Reversa de la provisión solo por las prestaciones. |

### 2.5 Prima semestral

| Observación | Solución | Commit |
|---|---|---|
| María Berenice Grosso estaba mal liquidada. En término fijo las renovaciones no liquidan prestaciones, así que la prima va por el semestre completo y no desde la última renovación. Conviene preguntar si el último contrato se liquidó. | En término fijo, la prima se cuenta desde la fecha de ingreso del **primer contrato**. Si al renovar sí se liquidaron prestaciones, se registra en la ficha del empleado el campo nuevo **«Prestaciones liquidadas hasta»** y se cuenta desde el día siguiente. Las pantallas de prima y de liquidación avisan para preguntarlo. | `7248b58` |
| «Llevar a nómina» debe crear una nómina adicional a la mensual. | Lleva la prima a la nómina de liquidación de prestaciones sociales del mes: usa la que esté abierta o crea una nueva. | `7248b58` |

### 2.6 Consolidación de prestaciones

| Observación | Solución | Commit |
|---|---|---|
| No lleva retención de salud ni pensión. | Se quitaron esas columnas. | `7248b58` |
| La prima solo debe aparecer si no se pagó. | La columna «Prima pendiente» aparece solo si la prima del segundo semestre está pendiente. | `7248b58` |
| Las vacaciones solo por lo que se debe, no por las disfrutadas ni las pagadas en dinero. | Días que se deben según el **libro de vacaciones** (15 por cada año desde el ingreso, menos disfrutados y pagados en dinero) × promedio ÷ 30. | `7248b58`, `19fc400` |

### 2.7 Liquidación de contratos

| Observación | Solución | Commit |
|---|---|---|
| Ventana para seleccionar el empleado que se retira y poder corregir la liquidación. | Se elige el empleado. Una liquidación ya hecha se abre con **Corregir** y se recalcula. | `19fc400` |
| Permitir sueldos pendientes, descuentos y días para descontar sanciones. | Hay campos de sueldo, recargos y auxilio pendientes, otras deducciones y **días de sanción a descontar**. El salario base también se puede digitar. | `19fc400` |
| Usar el libro de vacaciones para saber desde cuándo se deben las vacaciones. | Las vacaciones salen de los días pendientes del libro de vacaciones a la fecha de retiro. | `19fc400` |

---

## 3. Datos y revisiones pendientes

1. **María Berenice Grosso:** su ficha tiene fecha de ingreso 05/11/2025, y con eso el sistema le calcula 180 días y una prima de $1.192.210 en el segundo semestre de 2026. Si esa fecha es la de una renovación y no la del primer contrato, hay que corregirla en la ficha.
2. **Libro de vacaciones:** las vacaciones de la consolidación y de las liquidaciones salen de este libro. Debe estar al día con lo disfrutado y lo pagado en dinero; si no, las cifras saldrán más altas.
3. **Liquidaciones de contrato anteriores:** las 2 que ya existían conservan sus valores. Se recalculan solo si se abren con «Corregir».
4. **Entidades de cada empleado:** el comprobante de parafiscales agrupa por el nombre de ARL, EPS y fondo de pensión de cada ficha. Las fichas sin entidad salen como «SIN ENTIDAD».
5. **Caja de compensación:** se llama «CAJA DE COMPENSACIÓN FAMILIAR» por defecto. Se cambia con la variable `NOMINA_CAJA_COMPENSACION` del archivo `.env` del servidor.
6. **Cuenta de la prima:** el documento indica 510539 para el pago de la prima, pero esa es la cuenta de vacaciones. Quedó configurada la 510536 (prima) y se puede cambiar en Cuentas de los comprobantes → Nómina.
7. **Conteo 1:** falta asignar el destino al retiro de moneda «CONSIGNACION CHEVRON» (ver sección 1).
