/**
 * SMPIT SALSABILA - Custom JavaScript
 */

$(document).ready(function() {
    // Sidebar Toggle (Mobile)
    var $sidebar = $('#sidebar');
    var $toggle = $('#sidebarToggle');
    var $overlay = $('#sidebarOverlay');

    function openSidebar() {
        $sidebar.addClass('show');
        $overlay.addClass('active');
        $toggle.addClass('active').find('i').removeClass('bi-list').addClass('bi-x-lg');
        document.body.style.overflow = 'hidden'; // prevent scroll
    }

    function closeSidebar() {
        $sidebar.removeClass('show');
        $overlay.removeClass('active');
        $toggle.removeClass('active').find('i').removeClass('bi-x-lg').addClass('bi-list');
        document.body.style.overflow = '';
    }

    $toggle.on('click', function() {
        if ($sidebar.hasClass('show')) {
            closeSidebar();
        } else {
            openSidebar();
        }
    });

    // Close sidebar when clicking overlay
    $overlay.on('click', function() {
        closeSidebar();
    });

    // Close sidebar when clicking outside on mobile
    $(document).on('click', function(e) {
        if ($(window).width() < 992) {
            if (!$(e.target).closest('.sidebar, #sidebarToggle, .sidebar-overlay').length) {
                closeSidebar();
            }
        }
    });

    // Swipe gesture untuk buka/tutup sidebar di mobile
    var touchStartX = 0;
    var touchStartY = 0;
    var touchMoved = false;

    $(document).on('touchstart', function(e) {
        touchStartX = e.originalEvent.touches[0].clientX;
        touchStartY = e.originalEvent.touches[0].clientY;
        touchMoved = false;
    });

    $(document).on('touchmove', function(e) {
        if (!touchMoved) {
            var deltaX = e.originalEvent.touches[0].clientX - touchStartX;
            var deltaY = Math.abs(e.originalEvent.touches[0].clientY - touchStartY);
            // Only register horizontal swipes
            if (Math.abs(deltaX) > 10 && deltaY < 50) {
                touchMoved = true;
            }
        }
    });

    $(document).on('touchend', function(e) {
        if (!touchMoved) return;
        var touchEndX = e.originalEvent.changedTouches[0].clientX;
        var deltaX = touchEndX - touchStartX;
        var threshold = 80; // minimum swipe distance

        if ($(window).width() < 992) {
            // Swipe right dari tepi kiri → buka sidebar
            if (touchStartX < 30 && deltaX > threshold) {
                openSidebar();
            }
            // Swipe left saat sidebar terbuka → tutup sidebar
            else if ($sidebar.hasClass('show') && deltaX < -threshold) {
                closeSidebar();
            }
        }
    });

    // Sidebar group open/close state tracking
    $('.sidebar-group').each(function() {
        var $group = $(this);
        var $collapse = $group.find('.collapse');
        var $toggle = $group.find('.group-toggle');

        $collapse.on('show.bs.collapse', function() {
            $group.addClass('group-open');
            $toggle.attr('aria-expanded', 'true');
        });
        $collapse.on('hide.bs.collapse', function() {
            $group.removeClass('group-open');
            $toggle.attr('aria-expanded', 'false');
        });
    });

    // Auto-hide alerts after 5 seconds with fade
    setTimeout(function() {
        $('.alert').fadeOut('slow');
    }, 5000);

    // Confirm delete actions
    $(document).on('click', '.btn-delete', function(e) {
        if (!confirm('Apakah Anda yakin ingin menghapus data ini? Tindakan ini tidak dapat dibatalkan.')) {
            e.preventDefault();
        }
    });

    // Select all checkboxes
    $('#checkAll').on('change', function() {
        $('.check-item').prop('checked', this.checked);
    });

    // Tooltip init
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.forEach(function(el) {
        if (!el._tooltip) {
            el._tooltip = new bootstrap.Tooltip(el);
        }
    });

    // Add fade-in animation to cards on page load
    $('.card').addClass('fade-in');

    // Load notifications
    loadNotifications();
    setInterval(loadNotifications, 300000);
});

// Dark Mode Toggle - deferred init
document.addEventListener('DOMContentLoaded', function() {
    const darkModeToggle = document.getElementById('darkModeToggle');
    if (darkModeToggle) {
        darkModeToggle.addEventListener('click', function(e) {
            e.preventDefault();
            const html = document.documentElement;
            const current = html.getAttribute('data-theme');
            const next = current === 'dark' ? 'light' : 'dark';
            html.setAttribute('data-theme', next);
            localStorage.setItem('theme', next);
            const icon = document.getElementById('darkModeIcon');
            if (icon) icon.className = next === 'dark' ? 'bi bi-sun-fill' : 'bi bi-moon-fill';
        });
    }
    const savedTheme = localStorage.getItem('theme');
    if (savedTheme) {
        document.documentElement.setAttribute('data-theme', savedTheme);
        const icon = document.getElementById('darkModeIcon');
        if (icon) icon.className = savedTheme === 'dark' ? 'bi bi-sun-fill' : 'bi bi-moon-fill';
    }
});

/**
 * Load notifications for the bell dropdown
 */
function loadNotifications() {
    // Prefer APP_BASE dari server (footer.php) — jangan tebak dari pathname
    var basePath = window.APP_BASE;
    if (basePath === undefined || basePath === null) {
        basePath = window.location.pathname.replace(/\/(index\.php|pages\/.*|api\/.*)$/, '').replace(/\/$/, '');
    }
    basePath = String(basePath || '').replace(/\/$/, '');
    fetch(basePath + '/api/get_notifications.php')
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const badge = document.getElementById('notifBadge');
                if (badge && data.unread > 0) {
                    badge.textContent = data.unread;
                    badge.style.display = 'inline';
                }
                const list = document.getElementById('notifList');
                if (list && data.notifications) {
                    function _escHtml(s) {
                        const d = document.createElement('div');
                        d.appendChild(document.createTextNode(s || ''));
                        return d.innerHTML;
                    }
                    list.innerHTML = data.notifications.map(n => `
                        <a class="dropdown-item ${n.is_read ? '' : 'fw-bold'}" href="#">
                            <small>${_escHtml(n.title)}</small><br>
                            <small class="text-muted">${_escHtml(n.message)}</small>
                        </a>
                    `).join('');
                }
            }
        });
}

/**
 * Format number as Rupiah
 */
function formatRupiah(angka) {
    return 'Rp ' + angka.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

/**
 * Show loading spinner
 */
function showLoading(btn) {
    var originalText = btn.html();
    btn.data('original-text', originalText);
    btn.prop('disabled', true);
    btn.html('<span class="spinner-border spinner-border-sm me-1"></span>Memproses...');
}

/**
 * Hide loading spinner
 */
function hideLoading(btn) {
    btn.prop('disabled', false);
    btn.html(btn.data('original-text'));
}
