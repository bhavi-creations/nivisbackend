(() => {
    const header = document.querySelector('.header-section');
    const main = document.getElementById('adminMainContent');
    const sidebar = document.getElementById('newAdminSidebar');
    const toggle = document.getElementById('newAdminSidebarToggle');
    const close = document.getElementById('newAdminSidebarClose');
    const overlay = document.getElementById('newAdminSidebarOverlay');
    const skipLink = document.querySelector('.admin-skip-link');
    const desktop = window.matchMedia('(min-width: 992px)');

    function setSidebarOpen(open, restoreFocus = false) {
        sidebar.classList.toggle('show', open);
        document.body.classList.toggle('new-admin-sidebar-open', open);
        overlay.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
        sidebar.inert = !desktop.matches && !open;
        header.inert = main.inert = skipLink.inert = open;

        if (open) {
            sidebar.setAttribute('role', 'dialog');
            sidebar.setAttribute('aria-modal', 'true');
            close.focus();
        } else {
            sidebar.removeAttribute('role');
            sidebar.removeAttribute('aria-modal');
            if (restoreFocus) toggle.focus();
        }
    }

    toggle.addEventListener('click', () => setSidebarOpen(true));
    close.addEventListener('click', () => setSidebarOpen(false, true));
    overlay.addEventListener('click', () => setSidebarOpen(false, true));
    desktop.addEventListener('change', () => setSidebarOpen(false));
    setSidebarOpen(false);

    sidebar.addEventListener('keydown', (event) => {
        if (!sidebar.classList.contains('show')) return;

        if (event.key === 'Escape') {
            setSidebarOpen(false, true);
        }

        if (event.key === 'Tab') {
            const focusable = sidebar.querySelectorAll('a[href], button');
            const first = focusable[0];
            const last = focusable[focusable.length - 1];

            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }
    });

    const search = header.querySelector('.header-section-center');
    const input = document.getElementById('headerGlobalSearch');
    const results = document.getElementById('headerSearchResults');
    const clear = document.getElementById('headerSearchClear');
    const shortcut = document.getElementById('headerSearchShortcut');
    const searchStatus = document.getElementById('headerSearchStatus');
    const account = header.querySelector('.header-section-account');
    const pages = Object.entries(JSON.parse(results.dataset.pages));

    if (/Mac|iPhone|iPad/.test(navigator.platform)) shortcut.textContent = '⌘ K';

    function hideSearch() {
        results.hidden = true;
        searchStatus.textContent = '';
    }

    function renderSearch() {
        const query = input.value.trim().toLowerCase();
        clear.hidden = input.value.length === 0;
        shortcut.hidden = !clear.hidden;
        results.replaceChildren();

        if (!query) {
            hideSearch();
            return;
        }

        const terms = query.split(/\s+/);
        const matches = pages.filter(([, page]) => {
            const text = [page.name, page.section, page.keywords].join(' ').toLowerCase();
            return terms.every((term) => text.includes(term));
        });

        for (const [url, page] of matches) {
            const link = document.createElement('a');
            link.className = 'header-section-result-item';
            link.href = url;

            const icon = document.createElement('i');
            icon.className = 'bi ' + page.icon;
            icon.setAttribute('aria-hidden', 'true');

            const label = document.createElement('span');
            label.textContent = page.name;

            link.append(icon, label);
            results.append(link);
        }

        if (!matches.length) {
            const message = document.createElement('p');
            message.className = 'header-section-no-results';
            message.textContent = 'No matching pages';
            results.append(message);
        }

        searchStatus.textContent = matches.length ? matches.length + ' pages found' : 'No matching pages';
        results.hidden = false;
    }

    input.addEventListener('input', renderSearch);
    input.addEventListener('focus', renderSearch);
    clear.addEventListener('click', () => {
        input.value = '';
        input.focus();
        renderSearch();
    });

    search.addEventListener('focusout', (event) => {
        if (!search.contains(event.relatedTarget)) hideSearch();
    });

    search.addEventListener('keydown', (event) => {
        if (results.hidden) return;

        if (event.key === 'Escape') {
            input.focus();
            hideSearch();
            return;
        }

        const links = Array.from(results.querySelectorAll('a'));
        if (!links.length) return;

        const index = links.indexOf(document.activeElement);
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            links[(index + 1) % links.length].focus();
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            links[index <= 0 ? links.length - 1 : index - 1].focus();
        } else if (event.key === 'Enter' && event.target === input) {
            event.preventDefault();
            links[0].click();
        }
    });

    account.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && account.open) {
            account.open = false;
            account.querySelector('summary').focus();
        }
    });

    document.addEventListener('click', (event) => {
        if (!search.contains(event.target)) hideSearch();
        if (!account.contains(event.target)) account.open = false;
    });

    document.addEventListener('keydown', (event) => {
        if (!header.inert && (event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            account.open = false;
            input.focus();
            renderSearch();
        }
    });
})();
