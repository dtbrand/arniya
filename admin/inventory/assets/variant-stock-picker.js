(function () {
    'use strict';

    function init(config) {
        const productSelect = document.getElementById(config.productSelectId);
        const variantSelect = document.getElementById(config.variantSelectId);
        const note = config.noteId ? document.getElementById(config.noteId) : null;
        if (!productSelect || !variantSelect) return;

        function renderVariants() {
            const selected = productSelect.options[productSelect.selectedIndex];
            let variants = [];
            try {
                variants = JSON.parse(selected?.getAttribute('data-variants') || '[]');
            } catch (_) {
                variants = [];
            }

            const previous = variantSelect.value;
            const requested = String(config.initialVariantId || '');
            variantSelect.replaceChildren();

            if (!Array.isArray(variants) || variants.length === 0) {
                const option = new Option('Product stock (no variants)', 'product');
                option.selected = true;
                variantSelect.add(option);
                variantSelect.required = false;
                if (note) note.textContent = 'This product has no recorded variants. The adjustment changes product stock.';
                return;
            }

            variantSelect.required = true;
            variantSelect.add(new Option('Choose a variant or product-level stock…', ''));
            variantSelect.add(new Option('Product-level / unassigned stock', 'product'));

            variants.forEach(variant => {
                const id = String(variant?.id || '');
                if (!/^[1-9][0-9]{0,9}$/.test(id)) return;
                const details = [variant.color, variant.size].filter(Boolean).join(' / ');
                const sku = String(variant.sku || `Variant #${id}`);
                const label = `${sku}${details ? ` — ${details}` : ''} (current: ${Number(variant.stock_qty) || 0})`;
                const option = new Option(label, id);
                option.dataset.variantSku = sku;
                option.dataset.variantLabel = details;
                option.dataset.currentStock = String(Number(variant.stock_qty) || 0);
                variantSelect.add(option);
            });

            const initial = requested && requested !== '0' ? requested : '';
            const preferred = initial || previous;
            if (preferred && Array.from(variantSelect.options).some(option => option.value === preferred)) {
                variantSelect.value = preferred;
            }
            if (note) {
                note.textContent = 'Variant adjustments also update product total stock. Product-level adjustments leave variant quantities unchanged.';
            }
        }

        productSelect.addEventListener('change', renderVariants);
        renderVariants();
    }

    window.dtInventoryVariantStockPicker = init;
})();
