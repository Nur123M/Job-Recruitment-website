/* JobMatch — shared JS (Phase 1 minimal) */
(function () {
    'use strict';

    // Auto-dismiss alerts after 6s
    document.querySelectorAll('.alert').forEach(function (el) {
        setTimeout(function () {
            el.style.transition = 'opacity .4s, transform .4s';
            el.style.opacity = '0';
            el.style.transform = 'translateY(-4px)';
            setTimeout(function () { el.remove(); }, 400);
        }, 6000);
    });

    // Close mobile nav after clicking a link
    var navToggle = document.getElementById('nav-toggle');
    if (navToggle) {
        document.querySelectorAll('.nav-links a').forEach(function (a) {
            a.addEventListener('click', function () { navToggle.checked = false; });
        });
    }
    // Confirm-on-click for elements with data-confirm
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        el.addEventListener('click', function (ev) {
            if (!confirm(el.getAttribute('data-confirm'))) {
                ev.preventDefault();
            }
        });
    });

    // Prevent accidental double-submit on POST forms (except file uploads handled by server)
    document.querySelectorAll('form[method="post"]').forEach(function (form) {
        if (form.hasAttribute('data-no-lock')) return;
        form.addEventListener('submit', function () {
            var btn = form.querySelector('button[type="submit"]');
            if (btn) {
                setTimeout(function () { btn.disabled = true; }, 10);
            }
        });
    });

        // Back-to-top button — appears after scrolling 500px
    (function () {
        var btn = document.createElement('button');
        btn.className = 'btn btn-primary back-to-top';
        btn.setAttribute('aria-label', 'Back to top');
        btn.innerHTML = '↑';
        btn.style.cssText =
            'position:fixed;right:1.25rem;bottom:1.25rem;width:44px;height:44px;' +
            'border-radius:50%;padding:0;font-size:1.2rem;z-index:80;' +
            'display:none;box-shadow:0 6px 20px rgba(15,42,82,.25);';
        document.body.appendChild(btn);

        window.addEventListener('scroll', function () {
            btn.style.display = (window.scrollY > 500) ? 'inline-flex' : 'none';
        });
        btn.addEventListener('click', function () {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    })();

})();
