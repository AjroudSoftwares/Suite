// Public site entry point. No framework: the few behaviours the site needs.

// Header shadow
const nav = document.querySelector('.site-nav');
const onScroll = () => nav?.classList.toggle('scrolled', window.scrollY > 8);
window.addEventListener('scroll', onScroll, {passive: true});
onScroll();

// Mobile menu
const toggle = document.querySelector('.menu-toggle');
const menu = document.querySelector('.site-menu');
const setMenu = (open) => {
    menu.classList.toggle('open', open);
    toggle.setAttribute('aria-expanded', String(open));
};
toggle?.addEventListener('click', () => setMenu(!menu.classList.contains('open')));

// Language list: close on outside click or Escape
const lang = document.querySelector('.lang-switch');
document.addEventListener('click', (event) => {
    if (lang?.open && !lang.contains(event.target)) lang.open = false;
});
document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    if (lang?.open) {
        lang.open = false;
        lang.querySelector('summary').focus();
    } else if (menu?.classList.contains('open')) {
        setMenu(false);
        toggle.focus();
    }
});

// Remember the chosen language for "/" and URLs without a locale (read by LocaleRedirectController)
document.querySelectorAll('a[data-locale]').forEach((link) => {
    link.addEventListener('click', () => {
        document.cookie = `lang=${link.dataset.locale}; path=/; max-age=31536000; samesite=lax`;
    });
});

// Analytics consent (window.loadAnalytics is defined in base.html.twig). Refusing after accepting takes full
// effect on the next page, since gtag.js is then no longer loaded.
const consent = document.querySelector('[data-consent]');
const storedConsent = () => { try { return localStorage.getItem('consent'); } catch { return null; } };
if (consent && storedConsent() === null) consent.hidden = false;
document.querySelectorAll('[data-consent-choice]').forEach((button) => {
    button.addEventListener('click', () => {
        const choice = button.dataset.consentChoice;
        try { localStorage.setItem('consent', choice); } catch { /* private mode: ask again next time */ }
        if (choice === 'granted') window.loadAnalytics?.();
        else {
            window.gtag?.('consent', 'update', {analytics_storage: 'denied'});
            // Remove the Google Analytics cookies left by an earlier "accept" (set on the bare domain).
            const domain = location.hostname.replace(/^www\./, '');
            document.cookie.split('; ').map((c) => c.split('=')[0]).filter((name) => name.startsWith('_ga')).forEach((name) => {
                document.cookie = `${name}=; max-age=0; path=/`;
                document.cookie = `${name}=; max-age=0; path=/; domain=.${domain}`;
            });
        }
        consent.hidden = true;
    });
});
document.querySelector('[data-consent-open]')?.addEventListener('click', () => {
    consent.hidden = false;
    consent.querySelector('[data-consent-choice="granted"]').focus();
});

// Dismissible messages
document.querySelectorAll('[data-dismiss-alert]').forEach((button) => {
    button.addEventListener('click', () => button.closest('.alert').remove());
});

// Image lightbox
document.querySelectorAll('[data-lightbox]').forEach((button) => {
    button.addEventListener('click', () => {
        const dialog = document.createElement('dialog');
        const img = document.createElement('img');
        dialog.className = 'lightbox';
        img.src = button.dataset.lightbox;
        img.alt = button.getAttribute('aria-label') ?? '';
        dialog.append(img);
        dialog.addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => dialog.remove());
        document.body.append(dialog);
        dialog.showModal();
    });
});

// Lead attribution: where the visitor came from (UTM parameters, referring site, landing page), noted on the
// first page of the visit in sessionStorage (no cookie, gone with the tab) and sent with the contact form.
try {
    const key = 'attribution';
    if (!sessionStorage.getItem(key)) {
        const params = new URLSearchParams(location.search);
        const referrer = document.referrer ? new URL(document.referrer).hostname : '';
        const data = {
            source: params.get('utm_source') || '',
            medium: params.get('utm_medium') || '',
            campaign: params.get('utm_campaign') || '',
            referrer: referrer && referrer !== location.hostname ? referrer : '',
            landing: location.pathname,
        };
        sessionStorage.setItem(key, JSON.stringify(data));
    }
    document.querySelectorAll('input[data-attribution]').forEach((input) => {
        input.value = sessionStorage.getItem(key) || '';
    });
} catch {
    // storage disabled: no attribution
}
