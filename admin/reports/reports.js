/**
 * reports.js — DT Brand's & Jai Hanuman Tex Reports & Analytics UI Interactive Script
 * Section 33: Reports / Analytics & Export Suite
 */

(function() {
    'use strict';

    // Auto-bind date range pill buttons
    document.addEventListener('DOMContentLoaded', function() {
        var pills = document.querySelectorAll('.dt-report-pill');
        pills.forEach(function(pill) {
            pill.addEventListener('click', function(e) {
                var range = this.getAttribute('data-range');
                if (!range) return;

                var currentUrl = new URL(window.location.href);
                currentUrl.searchParams.set('range', range);
                window.location.href = currentUrl.toString();
            });
        });

        // Quick Print Trigger
        var printBtns = document.querySelectorAll('.dt-print-trigger');
        printBtns.forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                window.print();
            });
        });

        // Instant Export Trigger
        var exportTriggers = document.querySelectorAll('[data-export-type]');
        exportTriggers.forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                var type = this.getAttribute('data-export-type');
                var format = this.getAttribute('data-export-format') || 'csv';
                var currentUrl = new URL(window.location.href);
                var range = currentUrl.searchParams.get('range') || 'all';

                var exportUrl = '/api/reports.php?action=export&type=' + encodeURIComponent(type) + '&range=' + encodeURIComponent(range) + '&format=' + encodeURIComponent(format);
                ['status', 'channel', 'role'].forEach(function(filterName) {
                    var filterValue = currentUrl.searchParams.get(filterName);
                    if (filterValue) exportUrl += '&' + encodeURIComponent(filterName) + '=' + encodeURIComponent(filterValue);
                });
                btn.disabled = true;
                var originalLabel = btn.textContent;
                btn.setAttribute('aria-busy', 'true');
                fetch(exportUrl, {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'text/csv, application/json' }
                }).then(function(response) {
                    var contentType = (response.headers.get('Content-Type') || '').toLowerCase();
                    if (!response.ok || contentType.indexOf('text/csv') === -1) {
                        return response.json().catch(function() { return {}; }).then(function(data) {
                            throw new Error(data.message || data.error || 'The report could not be exported.');
                        });
                    }
                    return response.blob().then(function(blob) {
                        var disposition = response.headers.get('Content-Disposition') || '';
                        var match = disposition.match(/filename="?([^";]+)"?/i);
                        var filename = match ? match[1] : 'dtbrand-report.csv';
                        var objectUrl = URL.createObjectURL(blob);
                        var link = document.createElement('a');
                        link.href = objectUrl;
                        link.download = filename;
                        link.style.display = 'none';
                        document.body.appendChild(link);
                        link.click();
                        link.remove();
                        window.setTimeout(function() { URL.revokeObjectURL(objectUrl); }, 1000);
                        if (typeof window.showToast === 'function') window.showToast('Report CSV downloaded.');
                    });
                }).catch(function(error) {
                    if (typeof window.showToast === 'function') window.showToast(error.message || 'The report could not be exported.');
                }).finally(function() {
                    btn.disabled = false;
                    btn.removeAttribute('aria-busy');
                    if (originalLabel && !btn.textContent.trim()) btn.textContent = originalLabel;
                });
            });
        });
    });
})();
