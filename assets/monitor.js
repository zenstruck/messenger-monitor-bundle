import { Application, Controller } from '@hotwired/stimulus';
import * as bootstrap from 'bootstrap';
import { Idiomorph } from 'idiomorph/dist/idiomorph.esm.js';

const Stimulus = Application.start();
window.Stimulus = Stimulus;
window.bootstrap = bootstrap;
window.Idiomorph = Idiomorph;

Stimulus.register('refreshable', class extends Controller {
    static values = {
        url: String,
        poll: {
            type: Number,
            default: 5000,
        },
        autorefresh: {
            type: Boolean,
            default: true,
        }
    };
    static targets = ['indicator', 'content', 'start', 'pause', 'refresh'];

    interval;

    connect() {
        if (this.autorefreshValue) {
            this.start();
        }
    }

    start() {
        this.interval = setInterval(() => this.refresh(), this.pollValue);

        if (this.hasStartTarget) {
            this.startTarget.classList.add('d-none');
        }

        if (this.hasPauseTarget) {
            this.pauseTarget.classList.remove('d-none');
        }

        if (this.hasRefreshTarget) {
            this.refreshTarget.classList.add('d-none');
        }

        if (this.hasIndicatorTarget) {
            this.indicatorTarget.classList.remove('d-none');
        }
    }

    pause() {
        clearInterval(this.interval);

        if (this.hasStartTarget) {
            this.startTarget.classList.remove('d-none');
        }

        if (this.hasPauseTarget) {
            this.pauseTarget.classList.add('d-none');
        }

        if (this.hasRefreshTarget) {
            this.refreshTarget.classList.remove('d-none');
        }

        if (this.hasIndicatorTarget) {
            this.indicatorTarget.classList.add('d-none');
        }
    }

    async refresh() {
        if (document.hidden) {
            return;
        }

        try {
            const response = await fetch(this.urlValue);
            const html = await response.text();

            Idiomorph.morph(this.contentTarget, html, { morphStyle: 'innerHTML'});
        } catch (error) {
            console.error('Error:', error);
        }
    }
});

Stimulus.register('message-details', class extends Controller {
    click(event) {
        event.preventDefault();

        fetch(this.element.getAttribute('href'))
            .then(response => response.text())
            .then(html => {
                const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('message-details-modal'));
                const modalContent = modal._element.querySelector('.modal-content');

                modalContent.innerHTML = html;
                modal.show();
            })
            .catch(error => console.error('Error:', error))
        ;
    }
});

Stimulus.register('toast', class extends Controller {
    connect() {
        (new bootstrap.Toast(this.element)).show();
    }
});

Stimulus.register('post-link', class extends Controller {
    click(event) {
        event.preventDefault();

        if (this.element.dataset.confirm && !confirm(this.element.dataset.confirm)) {
            return;
        }

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = this.element.getAttribute('href');

        if (this.element.dataset.token) {
            form.appendChild(this.csrfToken(this.element.dataset.token));
        }

        document.body.appendChild(form);
        form.requestSubmit();
    }

    csrfToken(value) {
        const token = document.createElement('input');
        token.type = 'hidden';
        token.name = '_token';
        token.value = value;
        token.dataset.controller = 'csrf-protection';

        // Symfony's stateless marker becomes a matching form token and cookie.
        if (/^[-_a-zA-Z0-9]+$/.test(value)) {
            token.dataset.csrfProtectionCookieValue = value;
            token.value = btoa(String.fromCharCode(...crypto.getRandomValues(new Uint8Array(18))));
            const cookie = `${value}_${token.value}=${value}; path=/; samesite=strict`;
            document.cookie = location.protocol === 'https:' ? `__Host-${cookie}; secure` : cookie;
        }

        return token;
    }
});

Stimulus.register('clipboard', class extends Controller {
    static targets = ['source', 'button'];

    async copy() {
        try {
            await navigator.clipboard.writeText(this.sourceTarget.textContent);
            this.showFeedback(true);
        } catch (err) {
            this.showFeedback(false);
        }
    }

    showFeedback(success) {
        const button = this.buttonTarget;
        const icon = button.querySelector('use');

        clearTimeout(this.feedbackTimeout);

        icon.setAttribute('xlink:href', success ? '#check-circle-fill' : '#exclamation-triangle-fill');
        button.classList.toggle('text-success', success);
        button.classList.toggle('text-danger', !success);

        this.feedbackTimeout = setTimeout(() => {
            icon.setAttribute('xlink:href', '#clipboard-icon');
            button.classList.remove('text-success', 'text-danger');
        }, 1500);
    }
});
