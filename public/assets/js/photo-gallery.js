// The same status and retry behaviour applies to previews and full-size images.
customElements.define('ob-photo', class extends HTMLElement {
    connectedCallback() {
        if (this.image) return;
        this.image = this.querySelector('img');
        this.image.addEventListener('load', () => this.updateStatus());
        this.image.addEventListener('error', () => this.updateStatus());
        // A cached image may already have loaded or failed before upgrade.
        this.updateStatus();
    }

    updateStatus() {
        const img = this.image;
        if (!img.hasAttribute('src') || (img.complete && img.naturalWidth)) {
            if (!this.status) return;
            delete this.dataset.state;
            if (document.activeElement === this.status) {
                const target = img.closest('button') || this.closest('.ob-lightbox')?.querySelector('.ob-lightbox__close') || img;
                target.focus({ preventScroll: true });
            }
            this.status.remove();
            this.status = null;
            return;
        }

        if (!this.status) {
            this.status = document.getElementById('ob-photo-status').content.firstElementChild.cloneNode(true);
            const retry = this.status.querySelector('button');
            retry.addEventListener('click', () => {
                if (document.activeElement === retry) this.status.focus({ preventScroll: true });
                // WebKit can ignore reassignment of the same failed URL.
                const src = img.src;
                img.removeAttribute('src');
                img.loading = 'eager';
                img.src = src;
                this.updateStatus();
            });
            this.append(this.status);
        }
        this.dataset.state = img.complete ? 'error' : 'loading';
        this.status.querySelector('span').textContent = img.alt;
        if (img.complete && document.activeElement === this.status) {
            this.status.querySelector('button').focus({ preventScroll: true });
        }
    }
});

// Custom elements also initialise posts appended by infinite scrolling.
customElements.define('ob-gallery', class extends HTMLElement {
    connectedCallback() {
        if (this.ready) {
            this.resize?.observe(this.querySelector('.ob-gallery__track'));
            return;
        }
        this.ready = true;
        const track = this.querySelector('.ob-gallery__track');
        const slides = Array.from(track.children);
        this.style.setProperty('--preview-limit', this.dataset.size + 'px');

        slides.forEach((slide, index) => {
            const img = slide.querySelector('img');
            const size = () => {
                const width = img.naturalWidth || Number(img.getAttribute('width'));
                const height = img.naturalHeight || Number(img.getAttribute('height'));
                if (!width || !height) return;

                const ratio = Math.max(0.8, Math.min(2, width / height));
                slide.style.setProperty('--photo-ratio', ratio);
                img.style.objectFit = 'cover';
                // Only the cover determines the height, even in a mixed album.
                if (index === 0) track.style.aspectRatio = ratio;
            };
            size();
            if (!img.naturalWidth) img.addEventListener('load', size, { once: true });
        });

        if (slides.length < 2) return;

        const controls = this.querySelector('.ob-gallery__controls');
        const prev = controls.querySelector('.ob-gallery__prev');
        const next = controls.querySelector('.ob-gallery__next');
        const count = controls.querySelector('.ob-gallery__count');
        const dots = Array.from(controls.querySelectorAll('.ob-gallery__dots button'));
        let current = -1;
        let width = track.clientWidth;

        function select(index) {
            if (index === current || !slides[index]) return;
            current = index;
            prev.disabled = index === 0;
            next.disabled = index === slides.length - 1;
            count.textContent = (index + 1) + ' / ' + slides.length;
            const start = Math.max(0, Math.min(index - 3, slides.length - 7));
            dots.forEach((dot, i) => {
                dot.hidden = i < start || i >= start + 7;
                dot.setAttribute('aria-current', String(i === index));
                slides[i].inert = i !== index;
            });
        }

        function go(index) {
            if (!slides[index]) return;
            track.focus({ preventScroll: true });
            // A user action can precede ResizeObserver after a viewport change.
            width = track.clientWidth;
            track.scrollTo({ left: index * width });
        }

        prev.addEventListener('click', () => go(current - 1));
        next.addEventListener('click', () => go(current + 1));
        dots.forEach((dot, i) => dot.addEventListener('click', () => go(i)));
        this.addEventListener('keydown', event => {
            if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
            event.preventDefault();
            go(current + (event.key === 'ArrowLeft' ? -1 : 1));
        });
        track.addEventListener('scroll', () => {
            if (width && width === track.clientWidth) select(Math.round(track.scrollLeft / width));
        });
        track.tabIndex = -1;
        select(0);
        controls.hidden = false;
        track.style.scrollbarWidth = 'none';
        this.resize = new ResizeObserver(() => {
            if (!track.clientWidth || width === track.clientWidth) return;
            width = track.clientWidth;
            track.scrollTo({ left: current * width, behavior: 'instant' });
        });
        this.resize.observe(track);
    }

    disconnectedCallback() {
        this.resize?.disconnect();
    }
});
