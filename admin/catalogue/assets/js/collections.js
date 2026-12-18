/**
 * collections.js — Curated Collections Interactive Controller
 * DT Brand's & Jai Hanuman Tex
 */
function dtCollectionEscapeHtml(value) {
    return String(value == null ? '' : value)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
}

function dtCollectionImageUrl(value) {
    try {
        const url = new URL(String(value == null ? '' : value).trim(), window.location.origin);
        return (url.protocol === 'http:' || url.protocol === 'https:') ? url.href : '/assets/images/product1.png';
    } catch (_) {
        return '/assets/images/product1.png';
    }
}

window.DT_COLLECTIONS = {
    addProductToCollection: function(id, title, sku, price, img) {
        const list = document.getElementById('assignedProductsList');
        if (!list) return;

        const productId = Number(id) || 0;
        const itemId = `assigned-prod-${productId}`;
        const existing = document.getElementById(itemId);
        if (existing) {
            if (window.DT_CATALOGUE) window.DT_CATALOGUE.showToast(`"${title}" is already in this collection`);
            return;
        }

        const item = document.createElement('div');
        item.className = 'dt-assign-item';
        item.id = itemId;
        item.style.animation = 'fadeIn 0.2s ease-out';
        item.innerHTML = `
            <div style="display:flex; align-items:center; gap:8px;">
                <img src="${dtCollectionEscapeHtml(dtCollectionImageUrl(img))}" onerror="this.src='/assets/images/product1.png';" style="width:28px; height:28px; border-radius:4px; object-fit:cover;">
                <div>
                    <strong>${dtCollectionEscapeHtml(title)}</strong>
                    <div style="font-size:10px; color:#64748b;">${dtCollectionEscapeHtml(sku)} • ${dtCollectionEscapeHtml(price)}</div>
                </div>
            </div>
            <button type="button" class="dt-btn-action-sm danger dt-remove-assigned-product" style="height:22px; padding:0 6px; font-size:10px;">Remove</button>
        `;
        item.querySelector('.dt-remove-assigned-product').addEventListener('click', function() {
            window.DT_COLLECTIONS.removeProductFromCollection(itemId, String(title));
        });
        list.appendChild(item);

        if (window.DT_CATALOGUE) {
            window.DT_CATALOGUE.showToast(`Added "${title}" to collection`);
        }
    },

    removeProductFromCollection: function(elementId, title) {
        const el = document.getElementById(elementId);
        if (el) {
            el.style.transition = 'all 0.2s ease';
            el.style.opacity = '0';
            el.style.transform = 'scale(0.95)';
            setTimeout(() => {
                el.remove();
                if (window.DT_CATALOGUE) {
                    window.DT_CATALOGUE.showToast(`Removed "${title}" from collection`);
                }
            }, 200);
        }
    },

    toggleFeatured: function(btn, id, title) {
        const isFeatured = btn.classList.toggle('active');
        if (window.DT_CATALOGUE) {
            window.DT_CATALOGUE.showToast(isFeatured ? `Marked "${title}" as Featured` : `Removed "${title}" from Featured`);
        }
    }
};
