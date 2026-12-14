{{--
    Bloqueo en pantalla de turnos que se cruzan: al marcar una casilla de turno de un empleado se revisan
    sus demás turnos marcados (el mismo día y la noche anterior o siguiente); si los horarios se cruzan,
    la casilla se desmarca y se avisa. El servidor hace la misma validación al guardar.
    Cada casilla lleva data-empleado, data-nombre, data-fecha (Y-m-d), data-turno-nombre, data-inicio
    (minutos desde la medianoche) y data-duracion (minutos). Parámetro: $formulario (id del form).
--}}
<script>
    (() => {
        window.avisarPlanillaTurnos ??= (mensaje) => {
            if (window.Swal) {
                window.Swal.fire({ icon: 'warning', title: 'No se puede programar', text: mensaje });
            } else {
                alert(mensaje);
            }
        };

        const formulario = document.getElementById(@json($formulario));
        if (! formulario) {
            return;
        }

        const intervalo = (casilla) => {
            const inicio = Date.parse(`${casilla.dataset.fecha}T00:00:00Z`) / 60000 + Number(casilla.dataset.inicio);

            return [inicio, inicio + Number(casilla.dataset.duracion)];
        };
        const diaMes = (fecha) => fecha.slice(8, 10) + '/' + fecha.slice(5, 7);

        formulario.addEventListener('change', (evento) => {
            const casilla = evento.target;
            if (! casilla.matches('input[type="checkbox"][data-empleado][data-inicio]') || ! casilla.checked) {
                return;
            }

            const [inicio, fin] = intervalo(casilla);
            const cruce = [...formulario.querySelectorAll(`input[data-empleado="${casilla.dataset.empleado}"][data-inicio]:checked`)]
                .filter((otra) => otra !== casilla)
                .find((otra) => {
                    const [otroInicio, otroFin] = intervalo(otra);

                    return inicio < otroFin && otroInicio < fin;
                });

            if (cruce) {
                casilla.checked = false;
                casilla.dispatchEvent(new Event('change', { bubbles: true }));
                window.avisarPlanillaTurnos(`${casilla.dataset.nombre} ya está en el turno ${cruce.dataset.turnoNombre} del ${diaMes(cruce.dataset.fecha)}: `
                    + `no se puede programar en ${casilla.dataset.turnoNombre} porque los horarios se cruzan.`);
            }
        });
    })();
</script>
