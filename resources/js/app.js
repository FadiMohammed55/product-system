document.addEventListener("DOMContentLoaded", () => {
    const sidebarConfigs = [
        {
            root: ".admin-layout",
            sidebar: ".admin-layout .sidebar",
            toggle: ".admin-layout .sidebar-toggle",
            overlay: ".admin-layout .sidebar-overlay",
        },
        {
            root: ".customer-layout",
            sidebar: ".customer-layout .sidebar",
            toggle: ".customer-layout .customer-sidebar-toggle",
            overlay: ".customer-layout .customer-sidebar-overlay",
        },
    ];

    sidebarConfigs.forEach((config) => {
        const root = document.querySelector(config.root);
        const sidebar = document.querySelector(config.sidebar);
        const toggle = document.querySelector(config.toggle);
        const overlay = document.querySelector(config.overlay);
        const content = root?.querySelector(".content");

        if (!root || !sidebar || !toggle || !overlay || !content) {
            return;
        }

        const isMobile = () => window.matchMedia("(max-width: 900px)").matches;

        const setOpen = (open, restoreToggleFocus = false) => {
            const mobile = isMobile();
            const shouldOpen = mobile && open;

            sidebar.classList.toggle("open", shouldOpen);
            overlay.classList.toggle("show", shouldOpen);
            toggle.setAttribute("aria-expanded", String(shouldOpen));
            toggle.setAttribute(
                "aria-label",
                shouldOpen ? "Close navigation" : "Open navigation",
            );

            sidebar.inert = mobile && !shouldOpen;
            sidebar.setAttribute("aria-hidden", String(mobile && !shouldOpen));
            content.inert = shouldOpen;

            if (shouldOpen) {
                sidebar
                    .querySelector("a, button, input, select, textarea")
                    ?.focus();
            } else if (restoreToggleFocus) {
                toggle.focus();
            }
        };

        setOpen(false);

        toggle.addEventListener("click", () => {
            const isOpen = toggle.getAttribute("aria-expanded") === "true";
            setOpen(!isOpen, isOpen);
        });

        overlay.addEventListener("click", () => setOpen(false, true));

        document.addEventListener("keydown", (event) => {
            const isOpen = toggle.getAttribute("aria-expanded") === "true";

            if (!isOpen) {
                return;
            }

            if (event.key === "Escape") {
                event.preventDefault();
                setOpen(false, true);
                return;
            }

            if (event.key !== "Tab") {
                return;
            }

            const focusableElements = Array.from(
                sidebar.querySelectorAll(
                    'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
                ),
            ).filter(
                (element) =>
                    !element.hidden &&
                    element.getClientRects().length > 0 &&
                    !element.closest("[inert]"),
            );

            if (focusableElements.length === 0) {
                event.preventDefault();
                return;
            }

            const firstElement = focusableElements[0];
            const lastElement = focusableElements[focusableElements.length - 1];
            const focusIsOutsideSidebar = !sidebar.contains(
                document.activeElement,
            );

            if (
                event.shiftKey &&
                (document.activeElement === firstElement ||
                    focusIsOutsideSidebar)
            ) {
                event.preventDefault();
                lastElement.focus();
            } else if (
                !event.shiftKey &&
                (document.activeElement === lastElement ||
                    focusIsOutsideSidebar)
            ) {
                event.preventDefault();
                firstElement.focus();
            }
        });

        window.addEventListener("resize", () => {
            if (!isMobile()) {
                setOpen(false);
            } else if (toggle.getAttribute("aria-expanded") !== "true") {
                const focusWasInSidebar = sidebar.contains(
                    document.activeElement,
                );
                setOpen(false, focusWasInSidebar);
            }
        });
    });

    document.querySelectorAll("form[data-confirm]").forEach((form) => {
        form.addEventListener("submit", (event) => {
            if (!window.confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll("form[data-confirm-cancel]").forEach((form) => {
        form.addEventListener("submit", (event) => {
            const status = form.querySelector('[name="status"]');

            if (
                status?.value === "cancelled" &&
                !window.confirm(form.dataset.confirmCancel)
            ) {
                event.preventDefault();
            }
        });
    });
});
