/** Subcategory create/update actions for the catalogue admin. */
window.DT_SUBCATEGORIES = {
    saveForm: function(event) {
        if (event) event.preventDefault();
        const id = Number(document.getElementById('subcategoryId')?.value || 0);
        const name = (document.getElementById('subcategoryName')?.value || '').trim();
        const categoryId = Number(document.getElementById('subcategoryParent')?.value || 0);
        const description = (document.getElementById('subcategoryDescription')?.value || '').trim();
        const status = document.getElementById('subcategoryStatus')?.value || 'active';
        if (!name || name.length > 100 || categoryId <= 0 || !['active', 'inactive'].includes(status)) {
            window.DT_CATALOGUE.showToast('Enter a subcategory name, choose its parent, and select a valid status.');
            return false;
        }
        const payload = {
            action: id > 0 ? 'update_subcategory' : 'create_subcategory',
            name: name,
            category_id: categoryId,
            description: description,
            status: status
        };
        if (id > 0) payload.id = id;
        const button = document.querySelector('#subcategoryForm button[type="submit"]');
        if (button) button.disabled = true;
        window.dtAdminFetch('/api/categories.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        })
        .then(function(response) {
            return response.json().then(function(body) { return { ok: response.ok, body: body }; });
        })
        .then(function(result) {
            if (!result.ok || !result.body || result.body.success !== true) {
                throw new Error((result.body && result.body.message) || 'Subcategory could not be saved.');
            }
            window.DT_CATALOGUE.showToast(result.body.message || 'Subcategory saved.');
            window.location.href = '/admin/catalogue/subcategories/';
        })
        .catch(function(error) {
            if (button) button.disabled = false;
            window.DT_CATALOGUE.showToast(error.message || 'Network error saving subcategory.');
        });
        return false;
    },

    deleteRow: function(button, id, name) {
        const remove = function() {
            window.dtAdminFetch('/api/categories.php', {
                method: 'DELETE',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'delete_subcategory', id: Number(id) })
            })
            .then(function(response) {
                return response.json().then(function(body) { return { ok: response.ok, body: body }; });
            })
            .then(function(result) {
                if (!result.ok || !result.body || result.body.success !== true) {
                    throw new Error((result.body && result.body.message) || 'Subcategory could not be deleted.');
                }
                const row = button.closest('tr');
                if (row) row.remove();
                const count = document.getElementById('subcatTotalCount');
                if (count) count.textContent = String(Math.max(0, Number(count.textContent || 0) - 1));
                window.DT_CATALOGUE.showToast(result.body.message || 'Subcategory deleted.');
            })
            .catch(function(error) {
                window.DT_CATALOGUE.showToast(error.message || 'Network error deleting subcategory.');
            });
        };
        window.DT_CATALOGUE._confirm('Delete subcategory "' + String(name || '') + '"?', remove);
    }
};
