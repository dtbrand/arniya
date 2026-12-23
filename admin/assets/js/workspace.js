(() => {
    'use strict';
    const sidebar = document.getElementById('admSidebar');
    if (!sidebar) return;
    const panel = sidebar.querySelector('.adm-sidebar-scroll');
    const search = document.getElementById('admMenuSearch');
    const groups = [...panel.querySelectorAll('.adm-nav-group')];
    const submenus = [...panel.querySelectorAll('.adm-nav-submenu')];
    const opened = () => submenus.filter(menu => menu.classList.contains('open')).map(menu => menu.id);
    function expand(menu, open) {
        menu.classList.toggle('open', open);
        menu.parentElement.classList.toggle('open', open);
    }

    let beforeSearch;
    search.addEventListener('input', () => {
        const query = search.value.trim().toLowerCase();
        if (query && !beforeSearch) beforeSearch = opened();
        let matches = 0;
        for (const group of groups) {
            const heading = group.querySelector('.adm-nav-heading').textContent.toLowerCase();
            let count = 0;
            for (const item of group.querySelectorAll('.adm-nav-list > li')) {
                const title = item.querySelector('.adm-nav-label')?.textContent || '';
                const all = heading.includes(query) || title.toLowerCase().includes(query);
                const menu = item.querySelector('.adm-nav-submenu');
                let found = all;
                if (menu) {
                    for (const row of menu.children) {
                        row.hidden = !all && !row.textContent.toLowerCase().includes(query);
                        if (!row.hidden) found = true;
                    }
                    expand(menu, query ? found : (beforeSearch || opened()).includes(menu.id));
                }
                item.hidden = !found;
                if (found) count++;
            }
            group.hidden = !count;
            matches += count;
        }
        if (!query) beforeSearch = null;
        document.getElementById('admMenuEmpty').hidden = matches > 0;
        panel.scrollTop = 0;
    });
    const active = panel.querySelector('.adm-nav-subitem.active') || panel.querySelector('.adm-nav-item.active');
    active?.setAttribute('aria-current', 'page');

    const main = document.querySelector('.adm-main');
    const content = document.querySelector('.adm-content');
    const filters = ['wpCategoryFilter','wpBrandFilter','wpStockFilter','statusFilterSelect','paymentFilterSelect','parentFilter','catStatusFilter'];
    const positions = () => [window.scrollY, main?.scrollTop, content?.scrollTop, panel.scrollTop];
    function restore([y, m, c, s]) {
        window.scrollTo({top:y, behavior:'instant'});
        if (main) main.scrollTop = m;
        if (content) content.scrollTop = c;
        panel.scrollTop = s;
    }
    window.addEventListener('pagehide', () => {
        const admView = {
            position: positions(), menu: beforeSearch || opened(),
            page: window.DT_ORDER_LIST?.currentPage,
            filters: filters.map(id => document.getElementById(id)?.value)
        };
        history.replaceState({...history.state, admView}, '');
    });
    function applyFilters(page) {
        if (document.getElementById('ordersTableBody') && window.DT_ORDER_LIST) {
            const list = window.DT_ORDER_LIST;
            list.filterTable();
            list.currentPage = Math.min(page || 1, Math.max(1, Math.ceil(list.filteredRows.length / list.pageSize)));
            list.renderCurrentPage();
        }
        if (document.getElementById('catStatusFilter')) {
            window.filterCatByStatus?.(document.getElementById('catStatusFilter').value);
            window.searchWpCategories?.(document.getElementById('catSearchInput')?.value || '');
        }
        if (document.getElementById('parentFilter')) {
            window.filterSubcatByParent?.(document.getElementById('parentFilter').value);
            window.searchSubcats?.(document.getElementById('subcatSearchInput')?.value || '');
        }
        if (document.getElementById('attrSearchInput')) window.searchAttributes?.(document.getElementById('attrSearchInput').value);
        if (document.getElementById('wpProductsTableBody')) {
            window.applyWpFilters?.();
            const query = document.getElementById('wpSearchInput')?.value;
            if (query) window.searchWpProducts?.(query);
        }
    }
    window.addEventListener('pageshow', event => {
        const view = history.state?.admView;
        if (!view) return;
        if (!event.persisted) {
            for (const menu of submenus) expand(menu, view.menu.includes(menu.id));
            filters.forEach((id,i) => {
                const input = document.getElementById(id);
                if (input && view.filters[i] != null) input.value = view.filters[i];
            });
            applyFilters(view.page);
        }
        requestAnimationFrame(() => restore(view.position));
    });
    // Only use Back for a link targeting the actual previous list entry.
    document.addEventListener('click', event => {
        const link = event.target.closest('a.dt-btn[href], a.adm-btn-pale[href]');
        if (!link || link.target || event.defaultPrevented || event.button || event.ctrlKey ||
            event.metaKey || event.shiftKey || event.altKey || !document.referrer || history.length < 2) return;
        const prior = new URL(document.referrer);
        const path = url => url.pathname.replace(/index\.php$/, '');
        if (link.origin === location.origin && prior.origin === location.origin && !link.search &&
            !link.hash && /^\/admin\/[\w-]+\/$/.test(path(link)) && path(link) === path(prior) &&
            path(location) !== path(link) && /^(back\b|orders$|customers$|products$)/i.test(link.textContent.trim())) {
            event.preventDefault();
            history.back();
        }
    });

    // Re-read only server-rendered lists. Never replay scripts or replace an editor.
    let revision = 0;
    window.refreshAdminList = async function (kind) {
        const orders = kind === 'orders';
        const detail = orders && document.getElementById('admOrderTimeline');
        const sections = {
            coupons: ['#couponsTableBody', '.dt-kpi-grid'],
            discounts: ['#discountsTableBody'],
            zones: ['#shippingZonesCard', '.adm-kpi-grid'],
            expenses: ['#expensesTableBody', '.dt-expense-summary']
        };
        const catalogue = {
            categories: ['#categoriesTableBody', '#navItem-categories .adm-nav-badge'],
            subcategories: ['#subcategoriesTableBody'],
            brands: ['#brandsTableBody', '#addBrandModal'],
            attributes: ['#attributesTableBody', '#addAttributeModal']
        };
        const selectors = sections[kind] || (kind === 'customers' ? ['.dt-cust-kpi-grid', '#navItem-customers .adm-nav-badge']
            : catalogue[kind] ? [...catalogue[kind], '.dt-kpi-ribbon'] : detail ? ['#admOrderTimeline', '#viewPageStatusBadge'] : orders ? ['#ordersTableBody', '.dt-master-kpi-grid', '#admNavOrdersBadge']
            : ['#wpProductsTableBody', '#productGridView', '.dt-kpi-ribbon', '.wp-subsubsub', '#navItem-products .adm-nav-badge']);
        const token = ++revision;
        try {
            const response = await fetch(location.href, {cache:'no-store', mode:'same-origin', redirect:'error'});
            if (!response.ok) throw Error();
            const snapshot = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (token !== revision) return;
            const rows = snapshot.querySelector(selectors[0]);
            if (!rows || rows.dataset.sourceAvailable === 'false' || !document.querySelector(selectors[0])) throw Error();
            if (orders) {
                const data = JSON.parse(snapshot.querySelector('#admOrderData').textContent);
                if (detail) {
                    if (!data || String(data.id) !== String(window.currentOrder.id)) throw Error();
                    window.currentOrder = data;
                } else {
                    if (!Array.isArray(data)) throw Error();
                    window.SERVER_ORDERS = data;
                    if (window.DT_ORDERS) window.DT_ORDERS.orders = data;
                }
            }
            const position = positions();
            const customerFilter = document.querySelector('.dt-cust-kpi-card.active')?.dataset.filter;
            const tab = document.querySelector('.wp-subsubsub a.current')?.parentElement;
            const index = tab ? [...tab.parentElement.children].indexOf(tab) : -1;
            for (const selector of selectors) {
                const target = document.querySelector(selector);
                const updated = snapshot.querySelector(selector);
                if (target && updated) target.replaceChildren(...updated.childNodes);
            }
            const master = document.querySelector(selectors[0]).closest('table')?.querySelector('thead input[type="checkbox"]');
            if (master) master.checked = master.indeterminate = false;
            if (kind === 'customers' && customerFilter) {
                for (const card of document.querySelectorAll('.dt-cust-kpi-card[data-filter]')) {
                    card.classList.toggle('active', card.dataset.filter === customerFilter);
                }
            }
            if (orders) window.DT_BULK_ACTIONS?.clearSelection?.();
            if (kind === 'coupons') window.filterCouponsTable?.();
            applyFilters(window.DT_ORDER_LIST?.currentPage);
            if (kind === 'products' && index > 0) document.querySelector('.wp-subsubsub').children[index]?.querySelector('a')?.click();
            restore(position);
        } catch {
            if (token !== revision) return;
            const message = 'The list could not be refreshed. Reload to check the latest records before retrying.';
            if (typeof window.showToast === 'function') window.showToast(message, 'error');
            else window.alert(message);
        }
    };
})();
