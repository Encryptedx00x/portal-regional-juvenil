const header = document.getElementById('site-header');
const hamburger = document.getElementById('hamburger');
const nav = document.getElementById('site-nav');

if (header) {
    const toggleHeader = () => {
        if (window.scrollY > 12) {
            header.classList.add('scrolled');
        } else {
            header.classList.remove('scrolled');
        }
    };
    toggleHeader();
    window.addEventListener('scroll', toggleHeader, { passive: true });
}

if (hamburger && nav) {
    hamburger.addEventListener('click', () => {
        const isOpen = nav.classList.toggle('open');
        hamburger.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });
}

const observer = new IntersectionObserver(
    (entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
            }
        });
    },
    { threshold: 0.2 }
);

document.querySelectorAll('.fade-up').forEach((el) => observer.observe(el));

const lightbox = document.getElementById('lightbox');
const lightboxImage = document.getElementById('lightbox-image');
const lightboxTitle = document.getElementById('lightbox-title');
const lightboxClose = document.getElementById('lightbox-close');

if (lightbox) {
    document.querySelectorAll('.lightbox-trigger').forEach((trigger) => {
        trigger.addEventListener('click', () => {
            const src = trigger.getAttribute('data-src');
            const title = trigger.getAttribute('data-title');
            lightboxImage.src = src;
            lightboxImage.alt = title;
            lightboxTitle.textContent = title;
            lightbox.classList.add('open');
            lightbox.setAttribute('aria-hidden', 'false');
        });
    });

    const closeLightbox = () => {
        lightbox.classList.remove('open');
        lightbox.setAttribute('aria-hidden', 'true');
    };

    lightboxClose?.addEventListener('click', closeLightbox);
    lightbox.addEventListener('click', (event) => {
        if (event.target === lightbox) {
            closeLightbox();
        }
    });
}

document.querySelectorAll('.hero-slider').forEach((slider) => {
    const slides = Array.from(slider.querySelectorAll('.hero-slide'));
    const slidesWrap = slider.querySelector('.hero-slides');
    const dots = Array.from(slider.querySelectorAll('.hero-slider-dot'));
    const prevBtn = slider.querySelector('.hero-slider-arrow.prev');
    const nextBtn = slider.querySelector('.hero-slider-arrow.next');
    const total = slides.length;

    if (total <= 1) {
        prevBtn?.remove();
        nextBtn?.remove();
        slider.querySelector('.hero-slider-dots')?.remove();
        if (slidesWrap && slides[0]) {
            slidesWrap.style.height = slides[0].offsetHeight + 'px';
        }
        return;
    }

    let current = slides.findIndex((s) => s.classList.contains('is-active'));
    if (current < 0) current = 0;
    let timer = null;
    const interval = Math.max(2000, parseInt(slider.dataset.autoplay || '6000', 10));

    const syncHeight = () => {
        if (!slidesWrap) return;
        const active = slides[current];
        if (active) {
            slidesWrap.style.height = active.offsetHeight + 'px';
        }
    };

    const goTo = (index) => {
        const newIndex = ((index % total) + total) % total;
        if (newIndex === current) return;
        slides[current].classList.remove('is-active');
        dots[current]?.classList.remove('is-active');
        current = newIndex;
        slides[current].classList.add('is-active');
        dots[current]?.classList.add('is-active');
        syncHeight();
    };

    const start = () => {
        stop();
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        timer = window.setInterval(() => goTo(current + 1), interval);
    };

    const stop = () => {
        if (timer) {
            window.clearInterval(timer);
            timer = null;
        }
    };

    prevBtn?.addEventListener('click', () => { goTo(current - 1); start(); });
    nextBtn?.addEventListener('click', () => { goTo(current + 1); start(); });
    dots.forEach((dot, i) => dot.addEventListener('click', () => { goTo(i); start(); }));

    slider.addEventListener('mouseenter', stop);
    slider.addEventListener('mouseleave', start);
    slider.addEventListener('focusin', stop);
    slider.addEventListener('focusout', start);

    syncHeight();
    window.addEventListener('resize', syncHeight);
    if (typeof ResizeObserver !== 'undefined') {
        const ro = new ResizeObserver(syncHeight);
        slides.forEach((s) => ro.observe(s));
    }

    let touchStartX = null;
    slider.addEventListener('touchstart', (e) => {
        touchStartX = e.touches[0].clientX;
        stop();
    }, { passive: true });
    slider.addEventListener('touchend', (e) => {
        if (touchStartX === null) return;
        const delta = e.changedTouches[0].clientX - touchStartX;
        if (Math.abs(delta) > 40) goTo(current + (delta < 0 ? 1 : -1));
        touchStartX = null;
        start();
    });

    start();
});

const eventModal = document.getElementById('event-modal');
if (eventModal) {
    const closeModal = () => {
        eventModal.classList.remove('open');
        eventModal.setAttribute('aria-hidden', 'true');
    };
    document.querySelectorAll('.event-open').forEach((button) => {
        button.addEventListener('click', () => {
            document.getElementById('modal-title').textContent = button.dataset.title;
            document.getElementById('modal-category').textContent = button.dataset.category;
            document.getElementById('modal-date').textContent = button.dataset.date;
            document.getElementById('modal-time').textContent = button.dataset.time;
            const modalScope = document.getElementById('modal-scope');
            if (modalScope) {
                modalScope.textContent = button.dataset.scope || 'Regional';
            }
            document.getElementById('modal-location').textContent = button.dataset.location;
            document.getElementById('modal-description').textContent = button.dataset.description;
            eventModal.classList.add('open');
            eventModal.setAttribute('aria-hidden', 'false');
        });
    });
    eventModal.querySelector('.modal-close')?.addEventListener('click', closeModal);
    eventModal.addEventListener('click', (event) => {
        if (event.target === eventModal) {
            closeModal();
        }
    });
}
