document.addEventListener('DOMContentLoaded', () => {
    const sidebarConfigs = [
        {
            root: '.admin-layout',
            sidebar: '.admin-layout .sidebar',
            toggle: '.admin-layout .sidebar-toggle',
            overlay: '.admin-layout .sidebar-overlay',
        },
        {
            root: '.customer-layout',
            sidebar: '.customer-layout .sidebar',
            toggle: '.customer-layout .customer-sidebar-toggle',
            overlay: '.customer-layout .customer-sidebar-overlay',
        },
    ];

    sidebarConfigs.forEach((config) => {
        const root = document.querySelector(config.root);
        const sidebar = document.querySelector(config.sidebar);
        const toggle = document.querySelector(config.toggle);
        const overlay = document.querySelector(config.overlay);
        const main = root?.querySelector('.main-content');

        if (!root || !sidebar || !toggle || !overlay || !main) {
            return;
        }

        const isMobile = () => window.matchMedia('(max-width: 900px)').matches;

        const setOpen = (open, restoreToggleFocus = false) => {
            const mobile = isMobile();
            const shouldOpen = mobile && open;

            sidebar.classList.toggle('open', shouldOpen);
            overlay.classList.toggle('show', shouldOpen);
            toggle.setAttribute('aria-expanded', String(shouldOpen));
            toggle.setAttribute('aria-label', shouldOpen ? 'Close navigation' : 'Open navigation');

            sidebar.inert = mobile && !shouldOpen;
            sidebar.setAttribute('aria-hidden', String(mobile && !shouldOpen));
            main.inert = shouldOpen;

            if (shouldOpen) {
                sidebar.querySelector('a, button, input, select, textarea')?.focus();
            } else if (restoreToggleFocus) {
                toggle.focus();
            }
        };

        setOpen(false);

        toggle.addEventListener('click', () => {
            const isOpen = toggle.getAttribute('aria-expanded') === 'true';
            setOpen(!isOpen, isOpen);
        });

        overlay.addEventListener('click', () => setOpen(false, true));

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
                setOpen(false, true);
            }
        });

        window.addEventListener('resize', () => {
            if (!isMobile()) {
                setOpen(false);
            } else if (toggle.getAttribute('aria-expanded') !== 'true') {
                const focusWasInSidebar = sidebar.contains(document.activeElement);
                setOpen(false, focusWasInSidebar);
            }
        });
    });

    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll('form[data-confirm-cancel]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const status = form.querySelector('[name="status"]');

            if (
                status?.value === 'cancelled' &&
                !window.confirm(form.dataset.confirmCancel)
            ) {
                event.preventDefault();
            }
        });
    });
});
