/* =========================================================
   CRAD shared client script (loaded by includes/sidebar.php)
   1. Inactivity timeout (3 minutes) with a warning dialog
   2. Export of on-screen tables to CSV / PDF
========================================================= */
(function () {
    'use strict';

    const script = document.currentScript;
    const config = {
        timeout: (parseInt(script.dataset.timeout, 10) || 180) * 1000,
        warning: (parseInt(script.dataset.warning, 10) || 30) * 1000,
        csrf: script.dataset.csrf || ''
    };

    /* -----------------------------------------------------
       1. INACTIVITY TIMEOUT
    ----------------------------------------------------- */

    const STORAGE_KEY = 'crad:lastActivity';
    const PING_INTERVAL = 20000;
    let lastActivity = Date.now();
    let lastPing = Date.now();
    let pingTimer = null;
    let loggingOut = false;

    function readShared() {
        try {
            return parseInt(localStorage.getItem(STORAGE_KEY), 10) || 0;
        } catch (error) {
            return 0;
        }
    }

    function writeShared(value) {
        try {
            localStorage.setItem(STORAGE_KEY, String(value));
        } catch (error) { /* storage unavailable: single-tab mode */ }
    }

    function logout() {
        if (loggingOut) return;
        loggingOut = true;
        window.location.href = 'logout.php?reason=timeout';
    }

    function ping() {
        pingTimer = null;
        lastPing = Date.now();
        fetch('keepalive.php', {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
            cache: 'no-store'
        }).then(function (response) {
            if (response.status === 401) {
                loggingOut = true;
                window.location.href = 'login.php?timeout=1';
            }
        }).catch(function () { /* offline: the client timer still applies */ });
    }

    function schedulePing() {
        if (pingTimer) return;
        const wait = Math.max(0, PING_INTERVAL - (Date.now() - lastPing));
        pingTimer = setTimeout(ping, wait);
    }

    /* Warning dialog */
    const dialog = document.createElement('div');
    dialog.className = 'crad-timeout';
    dialog.hidden = true;
    dialog.setAttribute('role', 'alertdialog');
    dialog.setAttribute('aria-modal', 'true');
    dialog.setAttribute('aria-labelledby', 'cradTimeoutTitle');
    dialog.innerHTML =
        '<div class="crad-timeout-card">' +
        '<div class="crad-timeout-icon" aria-hidden="true">⏳</div>' +
        '<h2 id="cradTimeoutTitle">Are you still there?</h2>' +
        '<p>For your security you will be signed out in <strong class="crad-timeout-count">30</strong> seconds.</p>' +
        '<div class="crad-timeout-actions">' +
        '<button type="button" class="crad-timeout-stay">Stay signed in</button>' +
        '<button type="button" class="crad-timeout-leave">Sign out now</button>' +
        '</div></div>';

    function attachDialog() {
        if (!dialog.isConnected) document.body.appendChild(dialog);
    }

    dialog.querySelector('.crad-timeout-stay').addEventListener('click', function () {
        markActive();
        ping();
    });
    dialog.querySelector('.crad-timeout-leave').addEventListener('click', function () {
        window.location.href = 'logout.php';
    });

    function markActive() {
        lastActivity = Date.now();
        writeShared(lastActivity);
        if (!dialog.hidden) dialog.hidden = true;
        schedulePing();
    }

    let throttle = 0;
    function onActivity() {
        const now = Date.now();
        if (now - throttle < 1000) return;
        throttle = now;
        markActive();
    }

    ['mousemove', 'mousedown', 'keydown', 'wheel', 'scroll', 'touchstart', 'input', 'focus'].forEach(function (type) {
        window.addEventListener(type, onActivity, { passive: true, capture: true });
    });

    // Activity in another tab of the portal keeps this tab alive too.
    window.addEventListener('storage', function (event) {
        if (event.key === STORAGE_KEY) {
            lastActivity = Math.max(lastActivity, parseInt(event.newValue, 10) || 0);
            if (!dialog.hidden) dialog.hidden = true;
        }
    });

    setInterval(function () {
        const latest = Math.max(lastActivity, readShared());
        const idle = Date.now() - latest;

        if (idle >= config.timeout) {
            logout();
            return;
        }
        if (idle >= config.timeout - config.warning) {
            attachDialog();
            dialog.hidden = false;
            dialog.querySelector('.crad-timeout-count').textContent =
                String(Math.max(0, Math.ceil((config.timeout - idle) / 1000)));
        }
    }, 1000);

    writeShared(lastActivity);

    /* -----------------------------------------------------
       2. ON-SCREEN TABLE EXPORT
       <button data-crad-table-export="#table" data-format="csv|pdf"
               data-title="Report" data-source="grants">
    ----------------------------------------------------- */

    function cellText(cell) {
        const clone = cell.cloneNode(true);
        clone.querySelectorAll('button, .no-export, script, style').forEach(function (node) { node.remove(); });
        return clone.textContent.replace(/\s+/g, ' ').trim();
    }

    function readTable(table) {
        const headerRow = table.tHead ? table.tHead.rows[0] : table.rows[0];
        const headers = headerRow ? Array.from(headerRow.cells).map(cellText) : [];
        const skip = headers.map(function (header) { return /^(actions?|)$/i.test(header); });
        const bodyRows = table.tBodies.length
            ? Array.from(table.tBodies).flatMap(function (body) { return Array.from(body.rows); })
            : Array.from(table.rows).slice(1);

        const rows = bodyRows
            .filter(function (row) { return row.offsetParent !== null && row.cells.length > 1; })
            .map(function (row) {
                return Array.from(row.cells).filter(function (cell, index) { return !skip[index]; }).map(cellText);
            });

        return { headers: headers.filter(function (header, index) { return !skip[index]; }), rows: rows };
    }

    document.addEventListener('click', function (event) {
        const button = event.target.closest('[data-crad-table-export]');
        if (!button) return;

        const table = document.querySelector(button.dataset.cradTableExport);
        if (!table) {
            alert('There is no table to export on this page yet.');
            return;
        }

        const data = readTable(table);
        data.title = button.dataset.title || document.title;

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'export.php?dataset=table&format=' + encodeURIComponent(button.dataset.format || 'csv');
        form.hidden = true;
        [['source', button.dataset.source || ''], ['csrf_token', config.csrf], ['payload', JSON.stringify(data)]]
            .forEach(function (pair) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = pair[0];
                input.value = pair[1];
                form.appendChild(input);
            });
        document.body.appendChild(form);
        form.submit();
        form.remove();
    });
})();
