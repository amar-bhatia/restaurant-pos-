import 'bootstrap/dist/css/bootstrap.min.css';
import 'bootstrap-icons/font/bootstrap-icons.min.css';
import '../css/app.css';

import * as bootstrap from 'bootstrap';
import Alpine from 'alpinejs';
import posScreen from './pos/billing';

window.bootstrap = bootstrap;
window.Alpine = Alpine;

// Confirm destructive actions: <form data-confirm="Delete this item?">
document.addEventListener('submit', (e) => {
    const message = e.target.dataset.confirm;
    if (message && !window.confirm(message)) {
        e.preventDefault();
    }
});

Alpine.data('posScreen', posScreen);
Alpine.start();

// Installable app (PWA). Browsers only allow this on https or on localhost.
if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}
