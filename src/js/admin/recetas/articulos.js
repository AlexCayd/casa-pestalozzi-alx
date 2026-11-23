(function () {
    'use strict';
    // Los enlaces de origen también pueden apuntar a información plegada.
    function abrirSeccion() {
        var id = window.location.hash.slice(1);
        if (!id) return;
        var seccion = document.getElementById(id);
        if (seccion && seccion.tagName === 'DETAILS') seccion.open = true;
    }
    abrirSeccion();
    window.addEventListener('hashchange', abrirSeccion);
    // Un segundo envío no debe duplicar la publicación. «Guardar receta» se
    // deshabilita al terminar el evento: si se hiciera dentro, el navegador
    // omitiría accion=publicar del envío.
    function marcarEnvio(form, event) {
        if (form.getAttribute('aria-busy') === 'true') { event.preventDefault(); return; }
        form.setAttribute('aria-busy', 'true');
        var boton = event.submitter;
        if (!boton || !boton.hasAttribute('data-m2-guardar')) return;
        var texto = boton.querySelector('[data-m2-guardar-texto]');
        window.setTimeout(function () {
            boton.disabled = true;
            if (texto) { texto.setAttribute('data-original', texto.textContent); texto.textContent = 'Guardando…'; }
        }, 0);
    }
    // Al volver con «Atrás» el navegador restaura la página ocupada: se libera.
    window.addEventListener('pageshow', function (event) {
        if (!event.persisted) return;
        document.querySelectorAll('form[aria-busy="true"]').forEach(function (form) {
            form.removeAttribute('aria-busy');
            form.querySelectorAll('[data-m2-guardar]').forEach(function (boton) {
                boton.disabled = false;
                var texto = boton.querySelector('[data-m2-guardar-texto]');
                if (texto && texto.getAttribute('data-original')) texto.textContent = texto.getAttribute('data-original');
            });
        });
    });
    // Errores de interacción: aviso visible del sistema (AppNotice, role=alert), no el
    // texto pequeño de ayuda. Sin AppNotice cae a la región viva que se indique.
    var avisoActual = null;
    function avisarError(texto, respaldo) {
        if (avisoActual) { avisoActual.close(); avisoActual = null; }
        if (window.AppNotice && typeof window.AppNotice.show === 'function') {
            avisoActual = window.AppNotice.show({ text: texto, variant: 'error' });
        } else if (respaldo) {
            respaldo.textContent = texto;
        }
    }
    // Un select realzado oculta el nativo: la marca de error y el foco van al disparador.
    function visibleDe(campo) {
        if (campo.tagName === 'SELECT' && campo.classList.contains('admin-select__native')) {
            return (campo.parentNode && campo.parentNode.querySelector('.admin-select__trigger')) || campo;
        }
        return campo;
    }
    function marcarInvalido(campo) {
        campo.setAttribute('aria-invalid', 'true');
        var visible = visibleDe(campo);
        if (visible !== campo) visible.setAttribute('aria-invalid', 'true');
        return visible;
    }
    function limpiarInvalido(campo) {
        campo.removeAttribute('aria-invalid');
        var visible = visibleDe(campo);
        if (visible !== campo) visible.removeAttribute('aria-invalid');
    }
    function nombreCampo(campo) {
        var etiqueta = campo.closest('label');
        var nodo = etiqueta && Array.prototype.find.call(etiqueta.childNodes, function (n) { return n.nodeType === 3 && n.textContent.trim(); });
        return nodo ? nodo.textContent.trim() : (campo.getAttribute('aria-label') || 'Este campo');
    }
    // Dice qué falta y dónde; el servidor sigue validando igual.
    function mensajeDe(campo) {
        var v = campo.validity;
        var builder = campo.closest('[data-m2-builder]');
        var fila = campo.closest('[data-m2-row]');
        var n = '';
        if (builder && fila) n = String(Array.prototype.indexOf.call(builder.querySelectorAll('[data-m2-row]'), fila) + 1);
        if (campo.matches('[data-m2-articulo]')) return 'Elige un ingrediente en la fila ' + n + '.';
        if (campo.matches('[data-m2-cantidad]')) {
            if (v.valueMissing || v.badInput) return 'Indica la cantidad del ingrediente ' + n + '.';
            if (v.rangeUnderflow) return 'La cantidad del ingrediente ' + n + ' debe ser mayor que cero.';
            if (v.rangeOverflow) return 'La cantidad del ingrediente ' + n + ' es demasiado grande.';
            return 'La cantidad del ingrediente ' + n + ' admite hasta tres decimales.';
        }
        if (fila && campo.name && /\[merma\]$/.test(campo.name)) return 'La merma del ingrediente ' + n + ' debe estar entre 0 y 99.999.';
        var nombre = nombreCampo(campo);
        if (campo.tagName === 'SELECT') return 'Elige una opción en «' + nombre + '».';
        if (v.valueMissing) return 'Completa «' + nombre + '».';
        return nombre + ': ' + (campo.validationMessage || 'el valor no es válido.');
    }
    // novalidate controlado: la burbuja nativa no sale en selects realzados (el nativo
    // está oculto) y es difícil de ver. Sin JS, el formulario conserva la validación nativa.
    document.querySelectorAll('form').forEach(function (form) {
        if (!form.querySelector('[data-m2-builder], [data-m6-pieza]')) return;
        form.noValidate = true;
        form.addEventListener('submit', function (event) {
            if (event.submitter && event.submitter.formNoValidate) return;
            var invalido = form.querySelector(':invalid:not(fieldset):not(form)');
            if (!invalido) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            var visible = marcarInvalido(invalido);
            avisarError(mensajeDe(invalido));
            visible.focus();
        }, true);
        function revisar(event) {
            var campo = event.target;
            if (campo.getAttribute && campo.getAttribute('aria-invalid') === 'true' && campo.checkValidity()) limpiarInvalido(campo);
        }
        form.addEventListener('input', revisar);
        form.addEventListener('change', revisar);
    });
    document.querySelectorAll('[data-m2-builder]').forEach(function (builder) {
        var rows = builder.querySelector('[data-m2-rows]');
        var template = builder.querySelector('[data-m2-template]');
        var status = builder.querySelector('[data-m2-status]');
        var nextIndex = rows.children.length;
        // La unidad del artículo sólo se muestra: el servidor la deriva al guardar.
        function sync(row) {
            var article = row.querySelector('[data-m2-articulo]');
            var unit = row.querySelector('[data-m2-unidad-texto]');
            var option = article && article.selectedOptions[0];
            if (unit) unit.textContent = option && option.dataset.unidad ? option.dataset.unidad : '';
        }
        function focusRow(row) {
            var target = row.querySelector('.admin-select__trigger') || row.querySelector('select');
            if (target) target.focus();
        }
        function addRow() {
            if (rows.children.length >= 100) { avisarError('Se admiten hasta cien ingredientes usados.', status); return null; }
            var holder = document.createElement('template');
            holder.innerHTML = template.innerHTML.replace(/__INDEX__/g, String(nextIndex++));
            rows.appendChild(holder.content.cloneNode(true));
            var added = rows.lastElementChild;
            sync(added);
            if (window.AdminSelect) window.AdminSelect.init(added);
            focusRow(added);
            status.textContent = 'Ingrediente agregado.';
            return added;
        }
        function renumber() {
            rows.querySelectorAll('[data-m2-numero]').forEach(function (n, i) { n.textContent = String(i + 1); });
        }
        rows.querySelectorAll('[data-m2-row]').forEach(function (row) { sync(row); });
        builder.addEventListener('change', function (event) {
            var row = event.target.closest('[data-m2-row]');
            if (row && event.target.matches('[data-m2-articulo]')) {
                sync(row);
                // Elegido el ingrediente, lo siguiente es la cantidad.
                var qty = row.querySelector('[data-m2-cantidad]');
                if (qty && qty.value === '') qty.focus();
            }
        });
        // Enter en la cantidad no envía el formulario: pasa al siguiente ingrediente o abre uno nuevo.
        builder.addEventListener('keydown', function (event) {
            if (event.key !== 'Enter' || !event.target.matches('[data-m2-cantidad]')) return;
            event.preventDefault();
            var row = event.target.closest('[data-m2-row]');
            if (!event.target.value || !event.target.checkValidity()) {
                marcarInvalido(event.target);
                avisarError(mensajeDe(event.target), status);
                return;
            }
            if (row.nextElementSibling) focusRow(row.nextElementSibling); else addRow();
            renumber();
        });
        builder.addEventListener('click', function (event) {
            var add = event.target.closest('[data-m2-agregar]');
            var remove = event.target.closest('[data-m2-quitar]');
            if (add) addRow();
            if (remove) {
                if (rows.children.length === 1) { avisarError('Conserva al menos un ingrediente usado.', status); return; }
                var row = remove.closest('[data-m2-row]');
                var focus = row.nextElementSibling || row.previousElementSibling;
                row.remove();
                if (focus) focusRow(focus);
                status.textContent = 'Ingrediente retirado del borrador.';
            }
            renumber();
        });
        var form = builder.closest('form');
        if (form) form.addEventListener('submit', function (event) { marcarEnvio(form, event); });
    });
    // «Se compra por pieza»: el contenido por pieza sólo se captura con la casilla
    // marcada y nunca en `pza`. Desmarcarla vacía el campo; deshabilitado, viaja el
    // oculto vacío del parcial y el servidor borra el valor guardado.
    document.querySelectorAll('[data-m6-pieza]').forEach(function (bloque) {
        var form = bloque.closest('form');
        var activar = bloque.querySelector('[data-m6-pieza-activar]');
        var campo = bloque.querySelector('[data-m6-pieza-campo]');
        if (!form || !activar || !campo) return;
        // Desmarcar por error no pierde el valor mientras no se guarde: volver a marcar lo devuelve.
        var recordado = campo.value;
        function sincronizar() {
            var unidad = form.querySelector('[name="unidad"]');
            var enPiezas = !!unidad && unidad.value === 'pza';
            if (enPiezas) activar.checked = false;
            activar.disabled = enPiezas;
            if (!activar.checked && campo.value !== '') recordado = campo.value;
            campo.disabled = !activar.checked;
            campo.required = activar.checked;
            if (!activar.checked) campo.value = '';
            else if (campo.value === '' && recordado !== '') campo.value = recordado;
        }
        activar.addEventListener('change', function () { sincronizar(); if (activar.checked) campo.focus(); });
        // El selector de unidad puede ser el realzado del panel: se escucha el cambio en el formulario.
        form.addEventListener('change', function (event) { if (event.target.name === 'unidad') sincronizar(); });
        sincronizar();
    });
    // Alta en un paso: el enlace «Nuevo artículo» lleva a la página de respaldo si no
    // hay JavaScript; con él, se queda en la lista y abre el diálogo.
    document.querySelectorAll('a[data-m6-abrir-alta]').forEach(function (enlace) {
        enlace.addEventListener('click', function (event) { event.preventDefault(); });
    });
    document.querySelectorAll('[data-m6-alta]').forEach(function (alta) {
        var enviar = alta.querySelector('[data-m6-alta-enviar]');
        // El botón dice lo que va a pasar: una preparación abre su receta al crearse.
        function rotular() {
            var tipo = alta.querySelector('[data-m6-tipo]:checked');
            if (enviar && tipo) enviar.textContent = enviar.getAttribute('data-etiqueta-' + tipo.value) || enviar.textContent;
        }
        alta.addEventListener('change', function (event) { if (event.target.matches('[data-m6-tipo]')) rotular(); });
        rotular();
        alta.addEventListener('submit', function (event) {
            // Un doble clic no debe crear dos artículos con el mismo nombre.
            if (alta.getAttribute('aria-busy') === 'true') { event.preventDefault(); return; }
            alta.setAttribute('aria-busy', 'true');
        });
        // Al volver con «Atrás» el navegador restaura la página tal como quedó: sin
        // esto el formulario seguía marcado como ocupado y ya no dejaba enviar.
        window.addEventListener('pageshow', function (event) {
            if (event.persisted) alta.removeAttribute('aria-busy');
        });
    });
    // Guardar datos generales o el uso recarga la ficha: si la receta de elaboración
    // tiene cambios sin publicar, se avisa antes de perderlos.
    var composicion = document.querySelector('[data-m2-builder]');
    var receta = composicion ? composicion.closest('form') : null;
    if (receta) {
        var recetaInicial = JSON.stringify(Array.from(new FormData(receta).entries()));
        document.querySelectorAll('form[data-m6-descarta-borrador]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (form.dataset.descarteConfirmado === '1' || (!receta.hasAttribute('data-m2-pendiente') && recetaInicial === JSON.stringify(Array.from(new FormData(receta).entries())))) return;
                event.preventDefault();
                if (!window.ConfirmationModal) return;
                var accion = form.getAttribute('data-m6-descarta-borrador');
                window.ConfirmationModal.get().open({
                    variant: 'warning', eyebrow: 'Cambios pendientes', title: 'La receta tiene cambios sin publicar',
                    description: accion + ' recarga la ficha y descarta los cambios pendientes de la receta. Cancela para seguir editándolos.',
                    consequence: 'La receta no se guardará ni publicará.',
                    secondaryLabel: 'Seguir editando', primaryLabel: 'Descartar y guardar',
                    onPrimary: function () { form.dataset.descarteConfirmado = '1'; form.requestSubmit(); }
                });
            });
        });
    }
    // Estado de borrador: texto vivo junto a las acciones. Con data-m2-draft-badge el
    // aviso es una insignia de estado (se vacía y se oculta al revertir los cambios);
    // data-m2-draft-texto fija el rótulo. Los formularios con data-m2-salida también
    // avisan al abandonar la página con cambios sin guardar.
    var conCambios = [];
    document.querySelectorAll('[data-m2-draft-status]').forEach(function (status) {
        var form = status.closest('form');
        if (!form) return;
        var insignia = status.hasAttribute('data-m2-draft-badge');
        var rotulo = status.getAttribute('data-m2-draft-texto') || 'Cambios pendientes de publicar. La revisión no guarda la receta.';
        var saved = insignia ? '' : status.textContent;
        var initial = JSON.stringify(Array.from(new FormData(form).entries()));
        function sucio() {
            return form.hasAttribute('data-m2-pendiente') || initial !== JSON.stringify(Array.from(new FormData(form).entries()));
        }
        function markDraft() {
            var dirty = sucio();
            status.textContent = dirty ? rotulo : saved;
            if (insignia) {
                status.classList.toggle('admin-badge', dirty);
                status.classList.toggle('admin-badge--warning', dirty);
            }
        }
        form.addEventListener('input', markDraft);
        form.addEventListener('change', markDraft);
        form.addEventListener('click', function (event) {
            if (event.target.closest('[data-m2-agregar], [data-m2-quitar]')) window.requestAnimationFrame(markDraft);
        });
        if (form.hasAttribute('data-m2-salida')) {
            conCambios.push({ form: form, sucio: sucio });
            // Se marca antes de enviar: guardar o revisar no es «salir con cambios».
            form.addEventListener('submit', function (event) {
                form.dataset.m2Enviando = '1';
                window.setTimeout(function () { if (event.defaultPrevented) delete form.dataset.m2Enviando; }, 0);
            });
        }
    });
    if (conCambios.length) {
        var salidaConfirmada = false;
        function hayCambios() {
            return conCambios.some(function (f) { return f.form.dataset.m2Enviando !== '1' && f.sucio(); });
        }
        window.addEventListener('beforeunload', function (event) {
            if (salidaConfirmada || !hayCambios()) return;
            event.preventDefault();
            event.returnValue = '';
        });
        window.addEventListener('pageshow', function (event) {
            if (event.persisted) conCambios.forEach(function (f) { delete f.form.dataset.m2Enviando; });
        });
        // Los enlaces internos usan el modal del sistema; sin él, queda el aviso del navegador.
        document.addEventListener('click', function (event) {
            var enlace = event.target.closest && event.target.closest('a[href]');
            if (!enlace || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            if (enlace.target && enlace.target !== '_self') return;
            if (enlace.hasAttribute('download') || (enlace.protocol !== 'http:' && enlace.protocol !== 'https:')) return;
            var destino = new URL(enlace.href, window.location.href);
            if (destino.origin === window.location.origin && destino.pathname === window.location.pathname && destino.search === window.location.search && destino.hash) return;
            if (!hayCambios() || !window.ConfirmationModal) return;
            event.preventDefault();
            window.ConfirmationModal.get().open({
                variant: 'warning', eyebrow: 'Cambios pendientes', title: 'Cambios sin guardar',
                description: 'Hiciste cambios en esta pantalla que aún no se guardan. Si sales ahora, se perderán.',
                consequence: 'Lo que no guardaste no se podrá recuperar.',
                secondaryLabel: 'Seguir editando', primaryLabel: 'Salir sin guardar',
                onPrimary: function () { salidaConfirmada = true; window.location.href = enlace.href; }
            });
        });
    }
})();
