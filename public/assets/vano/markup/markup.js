document.addEventListener('click', async (event) => {
    const target = event.target;

    if (!(target instanceof Element)) {
        return;
    }

    const button = target.closest('[data-va-copy-code]');

    if (!button) {
        return;
    }

    const container = button.closest('[data-va-code-block]');
    const code = container?.querySelector('code');

    if (!code) {
        return;
    }

    const text = code.textContent ?? '';

    try {
        if (!navigator.clipboard?.writeText) {
            throw new Error('Clipboard API nicht verfügbar.');
        }

        await navigator.clipboard.writeText(text);

        if (window.UIkit?.notification) {
            UIkit.notification({
                message: '<span uk-icon="check"></span> In Zwischenablage kopiert',
                status: 'primary',
                pos: 'bottom-center',
                timeout: 1200
            });
        }
    } catch (error) {
        if (window.UIkit?.notification) {
            UIkit.notification({
                message: 'Kopieren nicht möglich',
                status: 'danger',
                pos: 'bottom-center',
                timeout: 1800
            });
        }
    }
});
