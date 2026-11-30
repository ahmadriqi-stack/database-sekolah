/**
 * Page-specific JavaScript utilities
 * Extracted from inline scripts in various page files
 */

/**
 * Count-up animation for numbers
 */
function animateCount(element, target, duration = 1500) {
    const start = 0;
    const startTime = performance.now();

    function update(currentTime) {
        const elapsed = currentTime - startTime;
        const progress = Math.min(elapsed / duration, 1);
        const eased = 1 - Math.pow(1 - progress, 3);
        const current = Math.floor(start + (target - start) * eased);
        element.textContent = current.toLocaleString();

        if (progress < 1) {
            requestAnimationFrame(update);
        }
    }
    requestAnimationFrame(update);
}

/**
 * Initialize count-up animations on elements with .count-up class
 */
function initCountUps() {
    document.querySelectorAll('.count-up').forEach(el => {
        const target = parseInt(el.dataset.target || el.textContent);
        if (target) {
            animateCount(el, target);
        }
    });
}

/**
 * Table filter/search functionality
 */
function initTableFilter(tableSelector, searchSelector) {
    const table = document.querySelector(tableSelector);
    const search = document.querySelector(searchSelector);
    if (!table || !search) return;

    const rows = table.querySelectorAll('tbody tr');

    search.addEventListener('input', function() {
        const filter = this.value.toLowerCase();
        rows.forEach(row => {
            const text = row.textContent.toLowerCase();
            row.style.display = text.includes(filter) ? '' : 'none';
        });
    });
}

/**
 * Confirm delete action helper
 */
function confirmDelete(message) {
    return confirm(message || 'Apakah Anda yakin ingin menghapus data ini?');
}

/**
 * Select/deselect all checkboxes
 */
function initCheckAll(checkAllId, itemClass) {
    const checkAll = document.getElementById(checkAllId);
    if (!checkAll) return;
    const items = document.querySelectorAll('.' + itemClass);

    checkAll.addEventListener('change', function() {
        items.forEach(item => item.checked = this.checked);
    });

    items.forEach(item => {
        item.addEventListener('change', function() {
            checkAll.checked = [...items].every(i => i.checked);
        });
    });
}

// Auto-init on DOM ready
$(document).ready(function() {
    initCountUps();
});

/**
 * Format date to Indonesian format
 */
function formatTanggalIndonesia(tanggal) {
    const bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    const d = new Date(tanggal);
    return d.getDate() + ' ' + bulan[d.getMonth()] + ' ' + d.getFullYear();
}

