(() => {
    let isLoggingOut = false;

    document.addEventListener("submit", (event) => {
        const form = event.target;

        if (!(form instanceof HTMLFormElement)) return;

        const action = new URL(form.action, window.location.href);

        if (!action.pathname.endsWith("/logout.php")) return;

        isLoggingOut = true;

        Object.keys(sessionStorage).forEach((key) => {
            if (key.startsWith("witchy-feed-scroll:")) {
                sessionStorage.removeItem(key);
            }
        });
    });

    const isFeed = window.location.pathname.endsWith("/feed.php");

    if (!isFeed) return;

    const feedScrollKey =
        `witchy-feed-scroll:${window.location.pathname}${window.location.search}`;

    history.scrollRestoration = "manual";

    const savedScroll = sessionStorage.getItem(feedScrollKey);

    if (savedScroll !== null) {
        document.documentElement.classList.add("feed-restoring");
    }

    window.addEventListener("pagehide", () => {
        if (isLoggingOut) return;

        sessionStorage.setItem(feedScrollKey, String(window.scrollY));
    });

    window.addEventListener("pageshow", () => {
        const position = sessionStorage.getItem(feedScrollKey);

        if (position === null) {
            document.documentElement.classList.remove("feed-restoring");
            return;
        }

        requestAnimationFrame(() => {
            requestAnimationFrame(() => {
                window.scrollTo({
                    top: Number(position),
                    left: 0,
                    behavior: "instant"
                });

                sessionStorage.removeItem(feedScrollKey);
                document.documentElement.classList.remove("feed-restoring");
            });
        });
    });
})();
