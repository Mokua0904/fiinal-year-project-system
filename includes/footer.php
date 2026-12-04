<?php
// eckose_pos/includes/footer.php
// Closes the document opened by header.php + sidebar.php
?>
    </main>
</div>

<script>
    // ============================================================
    // User menu toggle (used by sidebar.php)
    // ============================================================
    function toggleUserMenu() {
        const menu = document.getElementById('userMenu');
        if (menu) menu.hidden = !menu.hidden;
    }

    // Close user menu when clicking outside
    document.addEventListener('click', function (event) {
        const menu = document.getElementById('userMenu');
        if (!menu || menu.hidden) return;
        if (!event.target.closest('.sq-topbar__right')) {
            menu.hidden = true;
        }
    });

    // Close user menu on Escape
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            const menu = document.getElementById('userMenu');
            if (menu && !menu.hidden) menu.hidden = true;
        }
    });
</script>

<!-- ============================================================
     PAGE-SPECIFIC SCRIPTS
     If your old footer.php had any of these, paste them below:
       - SweetAlert <script src="...">
       - jQuery <script src="...">
       - Chart.js <script src="...">
       - Custom toast/notification helpers
       - Any inline functions that pages call
     Any page that relies on those will throw "X is not defined"
     if this section is left empty.
     ============================================================ -->
<!-- Toast notification container (modern POS toasts) -->
<div class='sq-toast-container' id='sqToastContainer'></div>

<script>
window.sqToast = function (type, message, duration) {
    if (duration === undefined) { duration = 4000; }
    var container = document.getElementById('sqToastContainer');
    if (!container) { return; }
    var el = document.createElement('div');
    el.className = 'sq-toast sq-toast--' + (type || 'info');
    el.innerHTML = '<div class=\'sq-badge sq-badge--blue sq-badge-dot\' style=\'width:8px;height:8px;\'></div><span>' + (message || '') + '</span>';
    container.appendChild(el);
    setTimeout(function () {
        el.style.opacity = '0';
        el.style.transform = 'translateX(40px)';
        setTimeout(function () { el.remove(); }, 300);
    }, duration);
};
</script>
</body>
</html>