<script>
    (() => {
        if (window.__nerdikToastClickBound) {
            return;
        }

        window.__nerdikToastClickBound = true;
        window.__nerdikToastHref = '';

        window.addEventListener('mary-toast', (event) => {
            const toast = event.detail?.toast ?? {};
            const notificationId = typeof toast.notificationId === 'string' ? toast.notificationId.trim() : '';

            if (notificationId !== '') {
                window.__nerdikToastHref = `/notifications/${encodeURIComponent(notificationId)}/open`;

                return;
            }

            window.__nerdikToastHref = typeof toast.href === 'string' ? toast.href : '';
        });

        document.addEventListener('click', (event) => {
            const href = window.__nerdikToastHref;

            if (typeof href !== 'string' || href === '') {
                return;
            }

            const target = event.target;

            if (! (target instanceof Element) || ! target.closest('.toast')) {
                return;
            }

            window.location.assign(href);
        }, true);
    })();
</script>
