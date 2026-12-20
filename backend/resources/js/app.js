import { initCurrencyPreference } from './currency';
import { initInterfaceLanguage } from './interface-language';
import './catalog-discovery';

function initPreferenceFormScroll() {
    const form = document.querySelector('[data-preference-form]');
    const storageKey = 'tourismcloud.preferences-form-scroll';
    try {
        const scrollStorage = window.sessionStorage;
        const savedScroll = scrollStorage.getItem(storageKey);
        if (form?.dataset.validationErrors === 'true' && savedScroll !== null) {
            const scrollY = Number(savedScroll);
            scrollStorage.removeItem(storageKey);
            if (Number.isFinite(scrollY)) {
                window.requestAnimationFrame(() => window.scrollTo(0, scrollY));
            }
        } else {
            scrollStorage.removeItem(storageKey);
        }
        form?.addEventListener('submit', () => {
            scrollStorage.setItem(storageKey, String(window.scrollY));
        });
    } catch (error) {
        console.warn('No se pudo conservar la posición del formulario de preferencias.', error);
    }
}

/**
 * Formularios de operaciones costosas (p. ej. generar un itinerario con IA): tras el primer envío se
 * desactiva el botón, se indica que la operación está en curso y se ignoran los envíos repetidos.
 * Es una ayuda de interfaz; el servidor aplica sus propios límites.
 */
function initSingleSubmitForms() {
    document.querySelectorAll('form[data-envio-unico]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.dataset.enviando === 'true') {
                event.preventDefault();
                return;
            }
            form.dataset.enviando = 'true';
            form.setAttribute('aria-busy', 'true');
            form.querySelectorAll('button[type="submit"]').forEach((button) => {
                if (button.dataset.textoOriginal === undefined) {
                    button.dataset.textoOriginal = button.textContent;
                }
                button.disabled = true;
                if (button.dataset.textoEnviando) {
                    button.textContent = button.dataset.textoEnviando;
                }
            });
            // Aviso visible de que la operación sigue en curso (p. ej. «Generando tu itinerario…»).
            form.querySelectorAll('[data-estado-envio]').forEach((estado) => {
                estado.hidden = false;
            });
        });
    });

    // Al volver con el botón «Atrás», el navegador puede restaurar la página tal como quedó: se reactiva el formulario.
    window.addEventListener('pageshow', (event) => {
        if (!event.persisted) {
            return;
        }
        document.querySelectorAll('form[data-envio-unico][data-enviando="true"]').forEach((form) => {
            delete form.dataset.enviando;
            form.removeAttribute('aria-busy');
            form.querySelectorAll('button[type="submit"]').forEach((button) => {
                button.disabled = false;
                if (button.dataset.textoOriginal !== undefined) {
                    button.textContent = button.dataset.textoOriginal;
                }
            });
            form.querySelectorAll('[data-estado-envio]').forEach((estado) => {
                estado.hidden = true;
            });
        });
    });
}

function initPreferences() {
    initPreferenceFormScroll();
    initSingleSubmitForms();
    const helpDialog = document.querySelector('[data-help-dialog]');
    const toast = document.querySelector('[data-preference-toast]');
    let lastDialogTrigger = null;
    let toastTimeout;

    const showToast = (message) => {
        if (!toast) return;
        window.clearTimeout(toastTimeout);
        toast.textContent = message;
        toast.hidden = false;
        window.requestAnimationFrame(() => toast.classList.add('is-visible'));
        toastTimeout = window.setTimeout(() => {
            toast.classList.remove('is-visible');
            window.setTimeout(() => { toast.hidden = true; }, 180);
        }, 2500);
    };

    const closeAllDropdowns = () => {
        document.querySelectorAll('[data-dropdown]').forEach((wrap) => {
            const trigger = wrap.querySelector('[data-dropdown-trigger]');
            const menu = wrap.querySelector('.tc-dropdown-menu');
            if (trigger && menu) {
                trigger.setAttribute('aria-expanded', 'false');
                menu.hidden = true;
            }
        });
    };

    document.querySelectorAll('[data-dropdown]').forEach((wrap) => {
        const trigger = wrap.querySelector('[data-dropdown-trigger]');
        const menu = wrap.querySelector('.tc-dropdown-menu');
        if (!trigger || !menu) return;
        trigger.addEventListener('click', (event) => {
            event.stopPropagation();
            const isOpen = trigger.getAttribute('aria-expanded') === 'true';
            closeAllDropdowns();
            if (!isOpen) {
                trigger.setAttribute('aria-expanded', 'true');
                menu.hidden = false;
            }
        });
    });
    document.addEventListener('click', (event) => {
        if (!event.target.closest('[data-dropdown]')) closeAllDropdowns();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') closeAllDropdowns();
    });

    const openDialog = (dialog, trigger) => {
        if (!dialog) return;
        closeAllDropdowns();
        lastDialogTrigger = trigger;
        if (typeof dialog.showModal === 'function') {
            if (!dialog.open) dialog.showModal();
        } else {
            dialog.setAttribute('open', '');
        }
        const focusTarget = dialog.querySelector('button, a[href]');
        window.requestAnimationFrame(() => focusTarget?.focus({ preventScroll: true }));
    };

    if (helpDialog) {
        helpDialog.addEventListener('click', (event) => {
            if (event.target === helpDialog) helpDialog.close?.();
        });
        helpDialog.addEventListener('close', () => {
            const trigger = lastDialogTrigger;
            lastDialogTrigger = null;
            if (trigger?.isConnected) {
                window.requestAnimationFrame(() => trigger.focus({ preventScroll: true }));
            }
        });
    }
    document.querySelectorAll('[data-help-open]').forEach((button) => {
        button.addEventListener('click', () => openDialog(helpDialog, button));
    });
    document.querySelectorAll('[data-help-close]').forEach((button) => {
        button.addEventListener('click', () => helpDialog?.close?.());
    });

    initInterfaceLanguage();
    initCurrencyPreference({ showToast, closeAllDropdowns });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initPreferences, { once: true });
} else {
    initPreferences();
}
