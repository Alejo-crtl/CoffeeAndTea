/**
 * BLOQUE B13 · FRONTEND
 * Qué hace: interacciones centralizadas de la tienda, carrito, pedido,
 *          gestión y administración (sin scripts ni manejadores inline).
 */
(function () {
    'use strict';

    /** Formatea un número como pesos colombianos sin decimales. */
    function formatoMoneda(valor) {
        return '$' + new Intl.NumberFormat('es-CO', { maximumFractionDigits: 0 }).format(valor || 0);
    }

    /** Muestra el campo correspondiente al método de pago elegido. */
    function actualizarPago(form) {
        var metodo = form.querySelector('[data-metodo-pago]');
        if (!metodo) {
            return;
        }
        var efectivo = form.querySelector('[data-campo-efectivo]');
        var tarjeta = form.querySelector('[data-campo-tarjeta]');
        var esEfectivo = metodo.value === 'EFECTIVO';
        if (efectivo) {
            efectivo.hidden = !esEfectivo;
            var input = efectivo.querySelector('[data-recibido]');
            if (input) {
                input.required = esEfectivo;
            }
        }
        if (tarjeta) {
            tarjeta.hidden = esEfectivo;
        }
        actualizarCambio(form);
    }

    /** Calcula y muestra el cambio cuando el pago es en efectivo. */
    function actualizarCambio(form) {
        var recibido = form.querySelector('[data-recibido]');
        var salida = form.querySelector('[data-cambio]');
        if (!recibido || !salida) {
            return;
        }
        var total = parseFloat(recibido.getAttribute('data-total') || '0');
        var valor = parseFloat(recibido.value || '0');
        salida.textContent = formatoMoneda(Math.max(0, valor - total));
    }

    // Inicializa todos los formularios de pago de la página.
    document.querySelectorAll('[data-form-pago]').forEach(function (form) {
        var metodo = form.querySelector('[data-metodo-pago]');
        if (metodo) {
            metodo.addEventListener('change', function () {
                actualizarPago(form);
            });
        }
        var recibido = form.querySelector('[data-recibido]');
        if (recibido) {
            recibido.addEventListener('input', function () {
                actualizarCambio(form);
            });
        }
        actualizarPago(form);
    });

    // Confirmaciones seguras mediante atributo data-confirm (sin JS inline).
    document.addEventListener('submit', function (evento) {
        var form = evento.target;
        if (!form || !form.dataset || !form.dataset.confirm) {
            return;
        }
        if (!window.confirm(form.dataset.confirm)) {
            evento.preventDefault();
        }
    });

    // Bloquea el doble envío solo si el envío no fue cancelado.
    document.addEventListener('submit', function (evento) {
        if (evento.defaultPrevented) {
            return;
        }
        var form = evento.target;
        if (!form || form.dataset.sinBloqueo !== undefined) {
            return;
        }
        var boton = form.querySelector('button[type="submit"], input[type="submit"]');
        if (!boton || boton.disabled) {
            return;
        }
        if (boton.tagName === 'INPUT') {
            boton.dataset.textoOriginal = boton.value;
            boton.value = 'Procesando…';
        } else {
            boton.dataset.textoOriginal = boton.textContent || '';
            boton.textContent = 'Procesando…';
        }
        boton.disabled = true;
        form.setAttribute('aria-busy', 'true');
    });

    // Restaura botones si el navegador vuelve desde caché de historial (bfcache).
    window.addEventListener('pageshow', function (evento) {
        if (!evento.persisted) {
            return;
        }
        document.querySelectorAll('form[aria-busy="true"]').forEach(function (form) {
            form.removeAttribute('aria-busy');
            var boton = form.querySelector('button[type="submit"], input[type="submit"]');
            if (boton && boton.dataset.textoOriginal !== undefined) {
                if (boton.tagName === 'INPUT') {
                    boton.value = boton.dataset.textoOriginal;
                } else {
                    boton.textContent = boton.dataset.textoOriginal;
                }
                boton.disabled = false;
            }
        });
    });

    // Acciones delegadas por clic: cerrar toast, alternar filas, imprimir.
    function cerrarToast(toast) {
        if (!toast || toast.classList.contains('toast-saliendo')) {
            return;
        }
        toast.classList.add('toast-saliendo');
        window.setTimeout(function () {
            toast.remove();
        }, 260);
    }

    document.addEventListener('click', function (evento) {
        var botonToast = evento.target.closest('.toast button');
        if (botonToast) {
            cerrarToast(botonToast.closest('.toast'));
            return;
        }

        var botonToggle = evento.target.closest('[data-toggle-target]');
        if (botonToggle) {
            var destino = document.getElementById(botonToggle.getAttribute('data-toggle-target') || '');
            if (destino) {
                destino.hidden = !destino.hidden;
            }
            return;
        }

        var botonImprimir = evento.target.closest('[data-imprimir]');
        if (botonImprimir) {
            window.print();
        }
    });

    document.querySelectorAll('.toast').forEach(function (toast) {
        window.setTimeout(function () {
            cerrarToast(toast);
        }, 6000);
    });

    // Diálogo informativo antes del checkout de invitado.
    var dialogoInvitado = document.getElementById('dialogo-invitado');
    var enlaceContinuar = document.getElementById('continuar-pedido');
    if (dialogoInvitado && enlaceContinuar && typeof dialogoInvitado.showModal === 'function') {
        enlaceContinuar.addEventListener('click', function (evento) {
            evento.preventDefault();
            dialogoInvitado.showModal();
        });
        var btnContinuarInv = document.getElementById('continuar-invitado');
        if (btnContinuarInv) {
            btnContinuarInv.addEventListener('click', function () {
                window.location.href = enlaceContinuar.href;
            });
        }
        var btnCerrarInv = document.getElementById('cerrar-invitado');
        if (btnCerrarInv) {
            btnCerrarInv.addEventListener('click', function () {
                dialogoInvitado.close();
            });
        }
    }

    // Copiar enlace de seguimiento en la confirmación del pedido.
    var botonCopiar = document.getElementById('copiar-enlace');
    var estadoCopiar = document.getElementById('copiar-estado');
    if (botonCopiar && estadoCopiar) {
        function mostrarEnlaceManual(texto) {
            estadoCopiar.textContent = 'No se pudo copiar automáticamente. Selecciona el enlace: ';
            var campo = document.createElement('input');
            campo.type = 'text';
            campo.value = texto;
            campo.readOnly = true;
            campo.className = 'campo-enlace-manual';
            estadoCopiar.appendChild(campo);
            campo.focus();
            campo.select();
        }

        function copiarConRespaldo(texto) {
            var campo = document.createElement('textarea');
            campo.value = texto;
            campo.setAttribute('readonly', 'readonly');
            campo.className = 'sr-only';
            document.body.appendChild(campo);
            campo.select();
            var copiado = false;
            try {
                copiado = document.execCommand('copy');
            } catch (error) {
                copiado = false;
            }
            campo.remove();
            if (copiado) {
                estadoCopiar.textContent = 'Enlace copiado.';
            } else {
                mostrarEnlaceManual(texto);
            }
        }

        botonCopiar.addEventListener('click', function () {
            var texto = botonCopiar.dataset.enlace || window.location.href;
            estadoCopiar.textContent = '';
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(texto).then(function () {
                    estadoCopiar.textContent = 'Enlace copiado.';
                }).catch(function () {
                    copiarConRespaldo(texto);
                });
                return;
            }
            copiarConRespaldo(texto);
        });
    }

    // Marca las tablas que se desplazan en horizontal.
    function marcarTablas() {
        document.querySelectorAll('.tabla-scroll').forEach(function (caja) {
            caja.classList.toggle('con-desborde', caja.scrollWidth > caja.clientWidth + 4);
        });
    }
    marcarTablas();
    window.addEventListener('resize', marcarTablas);

    // Habilita la aceptación de una política después de abrirla en otra pestaña.
    document.querySelectorAll('[data-politica]').forEach(function (bloque) {
        var check = bloque.querySelector('[data-politica-check]');
        var enlace = bloque.querySelector('[data-politica-enlace]');
        var nota = document.getElementById(bloque.getAttribute('data-politica-nota') || '');
        if (!check || !enlace) {
            return;
        }

        var clave = 'politica:' + (check.name || 'aceptar');
        var abierta = false;
        try {
            abierta = window.sessionStorage.getItem(clave) === '1';
        } catch (error) {
            abierta = true;
        }

        function habilitar() {
            check.disabled = false;
            if (nota) {
                nota.hidden = true;
            }
            try {
                window.sessionStorage.setItem(clave, '1');
            } catch (error) {
                // Sin sessionStorage se habilita solo en esta página.
            }
        }

        if (abierta) {
            habilitar();
            return;
        }

        check.disabled = true;
        if (nota) {
            nota.hidden = false;
            var ids = (check.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
            if (ids.indexOf(nota.id) === -1) {
                ids.push(nota.id);
            }
            check.setAttribute('aria-describedby', ids.join(' '));
        }

        enlace.addEventListener('click', function () {
            habilitar();
            check.focus();
        });
    });

    // Lleva el foco al primer campo con error.
    var primerInvalido = document.querySelector('[aria-invalid="true"]');
    if (primerInvalido) {
        primerInvalido.focus();
    }
})();
