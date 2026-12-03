function togglePassword() {

    const password =
        document.getElementById("password");

    if (!password) return;

    const isVisible = password.type === "text";
    password.type = isVisible ? "password" : "text";

    const toggle = document.querySelector(".password-toggle");
    if (toggle) {
        toggle.setAttribute("aria-label", isVisible ? "Show password" : "Hide password");
        const label = toggle.querySelector("span");
        if (label) label.textContent = isVisible ? "Show" : "Hide";
    }

}


function toggleSidebar() {

    document.body.classList.toggle(
        "sidebar-hidden"
    );

}

function toggleSubmenu(id) {
    const el = document.getElementById(id);
    const btn = document.querySelector(`[data-target="${id}"]`);

    if (!el || !btn) return;

    const isExpanded = btn.getAttribute('aria-expanded') === 'true';
    el.style.display = isExpanded ? 'none' : 'block';
    btn.setAttribute('aria-expanded', String(!isExpanded));

    const arrow = btn.querySelector('.submenu-arrow');
    if (arrow) {
        arrow.style.transform = isExpanded ? '' : 'rotate(180deg)';
    }
}

document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.submenu-toggle').forEach(function(btn) {
        btn.addEventListener('click', function() {
            const target = btn.getAttribute('data-target');
            if (target) toggleSubmenu(target);
        });

        btn.addEventListener('keydown', function(event) {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                const target = btn.getAttribute('data-target');
                if (target) toggleSubmenu(target);
            }
        });
    });
});


function updateClock() {

    const clock =
        document.getElementById("clock");

    if (!clock) return;

    const now = new Date();

    clock.innerText =
        now.toLocaleTimeString(
            "en-US",
            {
                hour: "2-digit",
                minute: "2-digit",
                second: "2-digit"
            }
        );

}

setInterval(updateClock, 1000);

updateClock();


// Show a fullscreen loading animation and then optionally redirect
function showLoadingAnimation(ms, message, redirectUrl, autoHide = true) {

    // Create overlay if not present
    let overlay = document.getElementById('loadingOverlay');

    if (!overlay) {
        overlay = document.createElement('div');
        overlay.id = 'loadingOverlay';
        overlay.className = 'overlay';

        // Force full-viewport positioning to ensure coverage
        overlay.style.position = 'fixed';
        overlay.style.inset = '0';
        overlay.style.left = '0';
        overlay.style.top = '0';
        overlay.style.right = '0';
        overlay.style.bottom = '0';
        overlay.style.width = '100%';
        overlay.style.height = '100%';
        overlay.style.display = 'flex';
        overlay.style.alignItems = 'center';
        overlay.style.justifyContent = 'center';
        overlay.style.zIndex = '99999';
        overlay.style.background = 'black';
        overlay.style.borderRadius = '0';

        // prevent background scrolling while loading
        // prevent background scrolling while loading
        // Prefer applying to documentElement too to be robust
        document.body.style.overflow = 'hidden';
        document.documentElement.style.overflow = 'hidden';

        const loader = document.createElement('div');
        loader.className = 'loader';

        // prefer GIF if available
        const gif = document.createElement('img');
        gif.className = 'loader-gif';
        gif.src = 'assets/blue.gif';
        gif.alt = 'loading';

        // only show the gif; text is removed for a clean fullscreen animation
        loader.appendChild(gif);
        overlay.appendChild(loader);
        // Append to <html> if body is constrained; fall back to body
        try {
            (document.documentElement || document.body).appendChild(overlay);
        } catch (e) {
            document.body.appendChild(overlay);
        }
    } else {
        const text = overlay.querySelector('.loader-text');
        if (text) text.innerText = message || text.innerText;
        overlay.style.display = 'flex';
    }

    // If a redirect URL is provided, redirect after the timeout.
    // If autoHide is true and no redirect, hide overlay after timeout.
    if (redirectUrl) {
        setTimeout(() => { window.location.href = redirectUrl; }, ms || 2000);
    } else if (autoHide) {
        setTimeout(() => {
            const ov = document.getElementById('loadingOverlay');
            if (ov) ov.style.display = 'none';
            // restore scrolling
            document.body.style.overflow = '';
            document.documentElement.style.overflow = '';
        }, ms || 2000);
    }

    // Wire up continue button if present
    const continueBtn = document.getElementById('continueBtn');
    if (continueBtn) {
        continueBtn.addEventListener('click', function() {
            const target = continueBtn.getAttribute('data-target');
            if (target) window.location.href = target;
        });
    }

}