/**
 * Gestiona la navegacion global del panel de administracion.
 * Sincroniza drawer movil, colapso desktop y persistencia local del sidebar.
 */
(function () {
    /*
     * Bloqueo de scroll de los modales. Delega en AdminScrollLock (motion.js),
     * que además para Lenis: sin pararlo, `overflow:hidden` no impide que la
     * rueda siga desplazando el fondo, porque Lenis desplaza por código.
     * El respaldo cubre el caso sin motor de scroll suave (táctil o
     * reduced-motion), donde AdminScrollLock existe igual pero sin Lenis.
     */
    function bloquearScroll() {
        if (window.AdminScrollLock) {
            window.AdminScrollLock.bloquear();
            return;
        }
        document.body.style.overflow = 'hidden';
    }

    function desbloquearScroll() {
        if (window.AdminScrollLock) {
            window.AdminScrollLock.desbloquear();
            return;
        }
        document.body.style.overflow = '';
    }

    function initAdminSidebar() {
        const body = document.body;
        const sidebar = document.querySelector('[data-admin-sidebar]');
        const toggle = document.querySelector('[data-admin-sidebar-toggle]');
        const closeButton = document.querySelector('[data-admin-sidebar-close]');
        const backdrop = document.querySelector('[data-admin-sidebar-backdrop]');
        const mobileQuery = window.matchMedia('(max-width: 992px)');
        const storageKey = 'cp-admin-sidebar-collapsed';
        const root = document.documentElement;

        if (!sidebar || !toggle || !closeButton || !backdrop) {
            return;
        }

        body.classList.toggle('is-sidebar-collapsed', root.classList.contains('admin-sidebar-collapsed'));

        function isCollapsed() {
            return root.classList.contains('admin-sidebar-collapsed');
        }

        function updateToggleLabel() {
            const isMobile = mobileQuery.matches;
            const isOpen = body.classList.contains('is-sidebar-open');
            const collapsed = isCollapsed();
            const label = isMobile
                ? (isOpen ? 'Cerrar navegacion' : 'Abrir navegacion')
                : (collapsed ? 'Expandir navegacion' : 'Contraer navegacion');

            toggle.setAttribute('aria-expanded', String(isMobile ? isOpen : !collapsed));
            toggle.setAttribute('aria-label', label);
            toggle.setAttribute('title', label);
        }

        function setCollapsed(shouldCollapse) {
            const nextState = Boolean(shouldCollapse);

            root.classList.toggle('admin-sidebar-collapsed', nextState);
            body.classList.toggle('is-sidebar-collapsed', nextState);

            try {
                window.localStorage.setItem(storageKey, nextState ? '1' : '0');
            } catch (error) {
                // localStorage can be unavailable in private or restricted contexts.
            }

            updateToggleLabel();
        }

        function setOpen(isOpen) {
            const shouldOpen = mobileQuery.matches && isOpen;

            body.classList.toggle('is-sidebar-open', shouldOpen);
            sidebar.setAttribute('aria-hidden', String(mobileQuery.matches && !shouldOpen));
            sidebar.inert = mobileQuery.matches && !shouldOpen;
            updateToggleLabel();
        }

        toggle.addEventListener('click', function () {
            if (mobileQuery.matches) {
                setOpen(!body.classList.contains('is-sidebar-open'));
                return;
            }

            setCollapsed(!isCollapsed());
        });

        closeButton.addEventListener('click', function () {
            setOpen(false);
            toggle.focus();
        });

        backdrop.addEventListener('click', function () {
            setOpen(false);
            toggle.focus();
        });

        sidebar.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', function () {
                setOpen(false);
            });
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && body.classList.contains('is-sidebar-open')) {
                setOpen(false);
                toggle.focus();
            }
        });

        mobileQuery.addEventListener('change', function () {
            setOpen(false);
            updateToggleLabel();
        });

        setOpen(false);

        window.requestAnimationFrame(function () {
            root.classList.remove('admin-sidebar-preload');
            root.classList.add('admin-sidebar-ready');
        });
    }

    function initPasswordToggles() {
        document.querySelectorAll('[data-password-toggle]').forEach(function (button) {
            const targetId = button.dataset.target;
            const input = targetId ? document.getElementById(targetId) : null;

            if (!input) {
                return;
            }

            button.addEventListener('click', function () {
                const shouldShow = input.type === 'password';
                const label = shouldShow ? 'Ocultar contraseña' : 'Mostrar contraseña';

                input.type = shouldShow ? 'text' : 'password';
                button.classList.toggle('is-visible', shouldShow);
                button.setAttribute('aria-label', label);
                button.setAttribute('title', label);
            });
        });
    }

    // Un solo botón para mostrar u ocultar todas las contraseñas de su sección:
    // el alta de usuarios pide tres campos y comparar a ciegas es lo que falla.
    // `data-pw-visible` marca lo que se destapó para no tocar otros campos de texto.
    function initPasswordToggleAll() {
        document.querySelectorAll('[data-password-toggle-all]').forEach(function (button) {
            const scope = button.closest('[data-user-credential-section], form') || document;
            const text = button.querySelector('[data-password-toggle-all-text]');

            button.addEventListener('click', function () {
                const show = button.getAttribute('aria-pressed') !== 'true';
                scope.querySelectorAll('input[type="password"], input[data-pw-visible]').forEach(function (input) {
                    input.type = show ? 'text' : 'password';
                    if (show) input.setAttribute('data-pw-visible', '');
                    else input.removeAttribute('data-pw-visible');
                });
                button.setAttribute('aria-pressed', show ? 'true' : 'false');
                if (text) text.textContent = show ? 'Ocultar contraseñas' : 'Mostrar contraseñas';
            });
        });
    }

    function initPasswordStrengthValidation() {
        const passwordPattern = /^(?=.*[A-Z])(?=.*\d).{8,}$/;

        document.querySelectorAll('[data-password-strength]').forEach(function (input) {
            const describedBy = input.getAttribute('aria-describedby');
            const form = input.closest('form');
            const feedback = describedBy
                ? document.getElementById(describedBy)
                : (form ? form.querySelector('[data-password-feedback]') : null);

            function updatePasswordFeedback() {
                if (!feedback) {
                    return;
                }

                const hasValue = input.value.length > 0;
                const isValid = passwordPattern.test(input.value);

                feedback.classList.toggle('is-valid', hasValue && isValid);
                feedback.classList.toggle('is-invalid', hasValue && !isValid);
            }

            input.addEventListener('input', updatePasswordFeedback);
            input.addEventListener('blur', updatePasswordFeedback);
            updatePasswordFeedback();
        });
    }

    // Respaldo de initUserDeleteModal para los formularios que no traen el
    // modal dedicado. Sin window.confirm: la confirmación siempre es un
    // componente con estilo (ver CLAUDE.md).
    //
    // Los textos se leen de data-confirm-*; los valores por omisión son los de
    // usuarios, que fue el primer módulo en usarlo.
    function initDeleteConfirmations() {
        document.querySelectorAll('[data-confirm-delete]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (form.dataset.deleteConfirmed === '1') {
                    return;
                }

                event.preventDefault();

                if (!window.ConfirmationModal) {
                    form.dataset.deleteConfirmed = '1';
                    form.submit();
                    return;
                }

                window.ConfirmationModal.get().open({
                    // Danger por omisión porque el caso original es un borrado,
                    // pero la vista puede pedir otra: una acción reversible de
                    // un toque —pausar la impresión— no debe pintarse con el
                    // rojo de lo que no se puede deshacer.
                    variant: form.dataset.confirmVariant || 'danger',
                    eyebrow: form.dataset.confirmEyebrow || 'Eliminar usuario',
                    title: form.dataset.confirmTitle || '¿Eliminar este usuario?',
                    description: form.dataset.confirmDescription || 'Perderá el acceso al sistema de inmediato.',
                    consequence: form.dataset.confirmConsequence || 'Esta acción no se puede deshacer.',
                    // Confirmación por escrito: el componente deja el botón
                    // principal deshabilitado hasta que se teclea este texto.
                    // Va por atributo para que cada vista decida QUÉ nombre hay
                    // que escribir sin tocar una línea de JS; sin el atributo el
                    // diálogo se comporta como siempre, así que ningún borrado
                    // se queda sin confirmación por olvidarse de ponerlo.
                    requireText: form.dataset.confirmRequire || '',
                    secondaryLabel: 'Cancelar',
                    primaryLabel: form.dataset.confirmPrimary || 'Eliminar',
                    onPrimary: function () {
                        form.dataset.deleteConfirmed = '1';
                        form.submit();
                    }
                });
            });
        });
    }

    function initUserDeleteModal() {
        const modal = document.querySelector('[data-user-delete-modal]');

        if (!modal) {
            return;
        }

        const nameEl = modal.querySelector('[data-modal-username]');
        const selfWarning = modal.querySelector('[data-modal-self]');
        const input = modal.querySelector('[data-modal-input]');
        const confirmBtn = modal.querySelector('[data-modal-confirm]');
        const closers = modal.querySelectorAll('[data-modal-close]');

        let activeForm = null;
        let targetName = '';
        let lastFocused = null;

        function normalize(value) {
            return (value || '').trim().toLowerCase().replace(/\s+/g, ' ');
        }

        function refreshConfirm() {
            confirmBtn.disabled = targetName === '' || normalize(input.value) !== normalize(targetName);
        }

        function openModal(button) {
            activeForm = button.closest('form');
            targetName = button.getAttribute('data-user-name') || '';
            lastFocused = button;

            if (nameEl) {
                nameEl.textContent = targetName;
            }

            // Un admin puede borrarse a sí mismo mientras quede otro admin
            // activo; el efecto colateral (perder la sesión) no es obvio.
            if (selfWarning) {
                selfWarning.hidden = button.getAttribute('data-user-self') !== '1';
            }

            input.value = '';
            confirmBtn.disabled = true;
            modal.hidden = false;
            bloquearScroll();

            window.requestAnimationFrame(function () {
                modal.classList.add('is-open');
                input.focus();
            });
        }

        function closeModal() {
            // Sin esta guarda, un Escape con el diálogo ya cerrado descontaba de
            // más el contador de bloqueos y dejaba el scroll trabado.
            if (modal.hidden) {
                return;
            }

            modal.classList.remove('is-open');
            desbloquearScroll();
            window.setTimeout(function () { modal.hidden = true; }, 220);

            if (lastFocused) {
                lastFocused.focus();
            }

            activeForm = null;
        }

        function submitDeletion() {
            if (confirmBtn.disabled || !activeForm) {
                return;
            }

            activeForm.submit();
        }

        document.addEventListener('click', function (event) {
            const button = event.target.closest('[data-user-delete]');

            if (button) {
                openModal(button);
            }
        });

        input.addEventListener('input', refreshConfirm);
        confirmBtn.addEventListener('click', submitDeletion);
        closers.forEach(function (element) {
            element.addEventListener('click', closeModal);
        });

        document.addEventListener('keydown', function (event) {
            if (modal.hidden) {
                return;
            }

            if (event.key === 'Escape') {
                closeModal();
            } else if (event.key === 'Enter' && document.activeElement === input) {
                event.preventDefault();
                submitDeletion();
            }
        });
    }

    function initAdminModals() {
        let activeModal = null;
        let lastFocused = null;
        let closeTimer = null;
        let closingModal = null;

        function focusableElements(modal) {
            const scope = modal.querySelector('[data-admin-modal-dialog]') || modal;
            return Array.from(scope.querySelectorAll(
                'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), details > summary, [tabindex]:not([tabindex="-1"])'
            )).filter(function (element) {
                // Un ancestro oculto o inerte también saca al elemento del orden de Tab;
                // contarlo dejaba escapar el foco del diálogo con paneles ocultos.
                if (element.closest('[hidden], [aria-hidden="true"], [inert]')) return false;
                // De un <details> cerrado sólo se ve su propio <summary>, y en cada nivel:
                // el summary de un details anidado en otro cerrado tampoco se ve (el
                // historial plegado dentro de una transferencia cerrada).
                let plegado = element.parentElement && element.parentElement.closest('details:not([open])');
                while (plegado) {
                    const resumen = plegado.querySelector(':scope > summary');
                    if (!resumen || !resumen.contains(element)) return false;
                    plegado = plegado.parentElement && plegado.parentElement.closest('details:not([open])');
                }
                return true;
            });
        }

        // `forzar` salta el aviso previo: lo usan quien ya preguntó (el editor
        // de variantes tras «Descartar cambios») y el relevo por otro modal.
        function closeModal(restoreFocus, forzar) {
            if (!activeModal) {
                return;
            }

            // Un contenido con cambios sin guardar puede detener el cierre
            // (preventDefault) y preguntar antes; después cierra con
            // `admin:close-modal` y `forzar`. Nadie más lo escucha: los modales
            // existentes cierran igual que siempre.
            if (!forzar && !activeModal.dispatchEvent(new CustomEvent('admin:modal-before-close', { cancelable: true }))) {
                return;
            }

            const modal = activeModal;
            activeModal = null;
            modal.classList.remove('is-open');
            desbloquearScroll();
            modal.dispatchEvent(new CustomEvent('admin:modal-closed'));

            window.clearTimeout(closeTimer);
            if (closingModal) closingModal.hidden = true;
            closingModal = modal;
            closeTimer = window.setTimeout(function () {
                modal.hidden = true;
                closingModal = null;
            }, 220);

            if (restoreFocus !== false && lastFocused && document.contains(lastFocused)) {
                lastFocused.focus();
            }
        }

        function openModal(modal, trigger) {
            if (!modal) {
                return;
            }

            if (activeModal && activeModal !== modal) {
                // El disparador intermedio desaparecerá con el diálogo anterior.
                trigger = lastFocused;
                // `forzar`: el relevo por otro modal no pasa por el aviso de
                // cambios sin guardar (ver closeModal).
                closeModal(false, true);
            }

            window.clearTimeout(closeTimer);
            if (closingModal) {
                closingModal.hidden = true;
                closingModal = null;
            }
            lastFocused = trigger || document.activeElement;
            activeModal = modal;
            modal.hidden = false;
            bloquearScroll();

            window.requestAnimationFrame(function () {
                if (activeModal !== modal) return;
                modal.classList.add('is-open');
                const preferred = modal.querySelector('[autofocus]');
                const focusables = focusableElements(modal);
                const dialog = modal.querySelector('[data-admin-modal-dialog]');
                const focusTarget = preferred || focusables[0] || dialog;
                if (focusTarget) {
                    focusTarget.focus();
                }
                // El disparador viaja en el detalle: quien escuche el evento
                // suele necesitar saber desde dónde se abrió el diálogo.
                modal.dispatchEvent(new CustomEvent('admin:modal-opened', {
                    detail: { trigger: trigger || null }
                }));
            });
        }

        document.querySelectorAll('[data-admin-modal-open]').forEach(function (trigger) {
            trigger.addEventListener('click', function () {
                openModal(document.getElementById(trigger.dataset.adminModalOpen), trigger);
            });
        });

        document.querySelectorAll('[data-admin-modal]').forEach(function (modal) {
            modal.querySelectorAll('[data-admin-modal-close]').forEach(function (closer) {
                closer.addEventListener('click', function () {
                    if (modal === activeModal) {
                        closeModal(true);
                    }
                });
            });
        });

        document.addEventListener('admin:open-modal', function (event) {
            const modalId = event.detail && event.detail.id;
            openModal(modalId ? document.getElementById(modalId) : null, event.detail ? event.detail.trigger : null);
        });

        // Cierre desde código: { id?, forzar? }. Sin id cierra el que esté abierto.
        document.addEventListener('admin:close-modal', function (event) {
            const detalle = event.detail || {};
            if (!activeModal || (detalle.id && activeModal.id !== detalle.id)) {
                return;
            }
            closeModal(true, !!detalle.forzar);
        });

        document.addEventListener('keydown', function (event) {
            if (!activeModal) {
                return;
            }

            // Un Escape que ya atendió algo de dentro (una lista desplegada,
            // el diálogo de confirmación encima) no cierra además el modal:
            // antes se iban los dos de un solo golpe.
            if (event.key === 'Escape' && event.defaultPrevented) {
                return;
            }

            if (event.key === 'Escape') {
                event.preventDefault();
                closeModal(true);
                return;
            }

            if (event.key !== 'Tab') {
                return;
            }

            const focusables = focusableElements(activeModal);
            if (focusables.length === 0) {
                event.preventDefault();
                return;
            }

            const first = focusables[0];
            const last = focusables[focusables.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        });
    }

    function initProblemReport() {
        const form = document.querySelector('[data-problem-report-form]');
        if (!form) {
            return;
        }

        const modal = form.closest('[data-admin-modal]');
        const routeInput = form.querySelector('[data-problem-route]');
        const browserSelect = form.querySelector('[data-problem-browser]');
        const otherGroup = form.querySelector('[data-problem-browser-other]');
        const otherInput = otherGroup ? otherGroup.querySelector('[name="navegador_otro"]') : null;
        const status = form.querySelector('[data-problem-status]');
        const validateButton = form.querySelector('[data-problem-validate]');
        const moduleInput = form.querySelector('[name="modulo"]');

        function detectBrowser() {
            const userAgent = window.navigator.userAgent;

            if (/Edg\//i.test(userAgent) || /Edge\//i.test(userAgent)) {
                return 'edge';
            }
            if (/Firefox\//i.test(userAgent)) {
                return 'firefox';
            }
            if (/Chrome\//i.test(userAgent) || /CriOS\//i.test(userAgent)) {
                return 'chrome';
            }
            if (/Safari\//i.test(userAgent) && !/Chrome\//i.test(userAgent)) {
                return 'safari';
            }
            return 'otro';
        }

        function updateOtherBrowser() {
            const isOther = browserSelect.value === 'otro';
            otherGroup.hidden = !isOther;
            otherInput.disabled = !isOther;
            otherInput.required = isOther;
            if (!isOther) {
                otherInput.value = '';
            }
        }

        /*
         * Desde la propia pantalla de reportes el módulo no se puede adivinar:
         * autocompletarlo con "Configuración" describiría dónde se llenó el
         * formulario, no dónde falló el sistema. El disparador de esa pantalla
         * lo marca y aquí se deja vacío.
         */
        let moduloEnBlanco = false;

        function prepareContext() {
            routeInput.value = window.location.pathname;
            if (moduleInput.value.trim() === '' && !moduloEnBlanco) {
                // El módulo es el enlace activo del sidebar. El header ya no
                // lleva un título: muestra el ámbito, que no es el módulo.
                const moduleTitle = document.querySelector('.admin-sidebar__link.is-active .admin-sidebar__link-text');
                moduleInput.value = moduleTitle ? moduleTitle.textContent.trim() : '';
            }
            status.textContent = '';
            status.className = 'admin-form-status admin-modal__field--wide';
        }

        browserSelect.value = detectBrowser();
        browserSelect.addEventListener('change', updateOtherBrowser);
        updateOtherBrowser();
        if (modal) {
            modal.addEventListener('admin:modal-opened', function (event) {
                const disparador = event.detail && event.detail.trigger;
                moduloEnBlanco = Boolean(disparador && disparador.hasAttribute('data-problem-blank-module'));
                prepareContext();
            });
        }

        validateButton.addEventListener('click', function () {
            prepareContext();
            status.classList.remove('is-error', 'is-pending');

            if (!form.checkValidity()) {
                status.textContent = 'Revisa los campos obligatorios antes de continuar.';
                status.classList.add('is-error');
                form.reportValidity();
                return;
            }

            const datos = {};
            new FormData(form).forEach(function (valor, clave) {
                datos[clave] = valor;
            });

            validateButton.disabled = true;
            status.textContent = 'Enviando el reporte…';
            status.classList.add('is-pending');

            fetch('/admin/api/reportes', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(datos)
            })
                .then(function (response) { return response.json(); })
                .then(function (resultado) {
                    validateButton.disabled = false;
                    status.classList.remove('is-pending');

                    if (!resultado || !resultado.ok) {
                        status.textContent = (resultado && resultado.msg) || 'No se pudo enviar el reporte.';
                        status.classList.add('is-error');
                        return;
                    }

                    form.reset();

                    // En la propia pantalla de reportes el reporte recién creado
                    // tiene que aparecer en la tabla; en el resto del panel basta
                    // con decir dónde seguirlo.
                    if (document.querySelector('[data-configuration-page="reports"]')) {
                        status.textContent = 'Reporte registrado. Actualizando la lista…';
                        window.setTimeout(function () { window.location.reload(); }, 700);
                        return;
                    }

                    // El folio se consulta en Configuración › Reportes del
                    // sistema, que es donde se le da seguimiento.
                    status.textContent = 'Reporte enviado. Puedes seguirlo en Configuración › Reportes del sistema.';
                })
                .catch(function () {
                    validateButton.disabled = false;
                    status.classList.remove('is-pending');
                    status.textContent = 'Error de conexión. Intenta de nuevo.';
                    status.classList.add('is-error');
                });
        });

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            validateButton.click();
        });
    }

    // Los avisos de resultado (confirmación o error tras guardar) estorban si se
    // quedan: a los 5 s se desvanecen y se retiran del DOM. Los de un diálogo se
    // respetan, porque ahí el error acompaña al formulario abierto.
    function initAvisosEfimeros() {
        const avisos = document.querySelectorAll('.admin-menu__flash, .admin-menu__alert');
        avisos.forEach(function (aviso) {
            if (aviso.closest('.admin-modal, dialog')) return;
            window.setTimeout(function () {
                if (!aviso.isConnected) return;
                let retirado = false;
                const retirar = function () {
                    if (retirado) return;
                    retirado = true;
                    aviso.remove();
                };
                aviso.style.maxHeight = aviso.offsetHeight + 'px';
                aviso.getBoundingClientRect(); // fija la altura de partida
                aviso.classList.add('is-saliendo');
                aviso.addEventListener('transitionend', function (e) {
                    if (e.propertyName === 'max-height') retirar();
                });
                window.setTimeout(retirar, 900);
            }, 5000);
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initAdminSidebar();
        initAvisosEfimeros();
        initPasswordToggles();
        initPasswordToggleAll();
        initPasswordStrengthValidation();
        initDeleteConfirmations();
        initUserDeleteModal();
        initAdminModals();
        initProblemReport();
    });
})();
