(function () {
    'use strict';

    function init(config) {
        const productSelect = document.getElementById(config.productSelectId);
        const variantSelect = document.getElementById(config.variantSelectId);
        const note = config.noteId ? document.getElementById(config.noteId) : null;
        if (!productSelect || !variantSelect) return;

        function renderVariants() {
            const selected = productSelect.options[productSelect.selectedIndex];
            const productStock = Math.max(0, Number(selected?.dataset.productStock) || 0);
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
                const option = new Option('Product stock (no variants; current: ' + productStock + ')', 'product');
                option.selected = true;
                variantSelect.add(option);
                variantSelect.required = false;
                if (note) note.textContent = 'This product has no recorded variants. Product-level stock is ' + productStock + ' units.';
                return;
            }

            const assignedVariantStock = variants.reduce((total, variant) => total + Math.max(0, Number(variant?.stock_qty) || 0), 0);
            const unassignedStock = Math.max(0, productStock - assignedVariantStock);
            const stockMismatch = Math.max(0, assignedVariantStock - productStock);
            variantSelect.required = true;
            variantSelect.add(new Option('Choose a variant or product-level stock…', ''));
            variantSelect.add(new Option('Product-level / unassigned stock (current: ' + unassignedStock + ')', 'product'));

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
                note.textContent = stockMismatch > 0
                    ? 'Saved product total is ' + stockMismatch + ' units below stock assigned to variants. Product-level reductions are blocked until this mismatch is reconciled.'
                    : 'Variant balances total ' + assignedVariantStock + '; ' + unassignedStock + ' product-level units are unassigned. Variant adjustments also update product total stock.';
            }
        }

        productSelect.addEventListener('change', renderVariants);
        renderVariants();
    }

    window.dtInventoryVariantStockPicker = init;
})();
