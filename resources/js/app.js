// Photo gallery: thumbnails, arrows, swipe, keyboard, full-screen lightbox.
document.querySelectorAll('[data-gallery]').forEach((g) => {
    const main = g.querySelector('[data-gallery-main]');
    const bg = g.querySelector('[data-gallery-bg]');
    const thumbs = [...g.querySelectorAll('[data-gallery-thumb]')];
    const counter = g.querySelector('[data-gallery-counter]');
    if (!main) return;
    const urls = thumbs.length ? thumbs.map((t) => t.dataset.full) : [main.src];
    let i = 0;

    const show = (n) => {
        i = (n + urls.length) % urls.length;
        main.src = urls[i];
        if (bg) bg.style.backgroundImage = `url("${urls[i]}")`;
        thumbs.forEach((t, k) => {
            const on = k === i;
            t.classList.toggle('ring-2', on);
            t.classList.toggle('ring-sand-400', on);
            t.classList.toggle('opacity-100', on);
            t.classList.toggle('opacity-60', !on);
        });
        thumbs[i]?.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'smooth' });
        if (counter) counter.textContent = `${i + 1} / ${urls.length}`;
        if (lb) lbImg.src = urls[i];
    };

    thumbs.forEach((t, k) => t.addEventListener('click', () => show(k)));
    g.querySelector('[data-gallery-prev]')?.addEventListener('click', () => show(i - 1));
    g.querySelector('[data-gallery-next]')?.addEventListener('click', () => show(i + 1));

    const swipe = (el) => {
        let x0 = null;
        el.addEventListener('touchstart', (e) => (x0 = e.touches[0].clientX), { passive: true });
        el.addEventListener('touchend', (e) => {
            if (x0 === null) return;
            const dx = e.changedTouches[0].clientX - x0;
            if (Math.abs(dx) > 40) show(i + (dx < 0 ? 1 : -1));
            x0 = null;
        });
    };
    swipe(main);

    // Lightbox
    let lb = null;
    let lbImg = null;
    const close = () => {
        lb?.remove();
        lb = null;
        document.body.style.overflow = '';
    };
    main.addEventListener('click', () => {
        lb = document.createElement('div');
        lb.className = 'fixed inset-0 z-50 flex items-center justify-center bg-black/95';
        lb.innerHTML = `
            <img class="max-h-[92vh] max-w-[94vw] object-contain" alt="">
            <button type="button" data-x class="absolute top-4 right-4 grid size-11 place-items-center rounded-full bg-white/15 text-2xl text-white hover:bg-white/25">×</button>
            ${urls.length > 1 ? `
            <button type="button" data-p class="absolute top-1/2 left-4 grid size-12 -translate-y-1/2 place-items-center rounded-full bg-white/15 text-3xl text-white hover:bg-white/25">‹</button>
            <button type="button" data-n class="absolute top-1/2 right-4 grid size-12 -translate-y-1/2 place-items-center rounded-full bg-white/15 text-3xl text-white hover:bg-white/25">›</button>` : ''}`;
        lbImg = lb.querySelector('img');
        lbImg.src = urls[i];
        lb.querySelector('[data-x]').onclick = close;
        lb.querySelector('[data-p]')?.addEventListener('click', (e) => (e.stopPropagation(), show(i - 1)));
        lb.querySelector('[data-n]')?.addEventListener('click', (e) => (e.stopPropagation(), show(i + 1)));
        lb.addEventListener('click', (e) => e.target === lb && close());
        swipe(lbImg);
        document.body.append(lb);
        document.body.style.overflow = 'hidden';
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') return close();
        const inView = lb || (g.getBoundingClientRect().top < innerHeight && g.getBoundingClientRect().bottom > 0);
        if (!inView || ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName)) return;
        if (e.key === 'ArrowLeft') show(i - 1);
        if (e.key === 'ArrowRight') show(i + 1);
    });

    // Preload neighbours for instant switching
    urls.slice(1, 3).forEach((u) => (new Image().src = u));
});

// Auto-submit filter forms on select change.
document.querySelectorAll('form[data-autosubmit] select').forEach((s) =>
    s.addEventListener('change', () => s.form.requestSubmit()),
);

// Mobile menu
document.querySelectorAll('[data-toggle]').forEach((b) =>
    b.addEventListener('click', () => document.getElementById(b.dataset.toggle)?.classList.toggle('hidden')),
);

// Admin: "select all" checkbox
document.querySelectorAll('[data-check-all]').forEach((c) =>
    c.addEventListener('change', () =>
        document.querySelectorAll(c.dataset.checkAll).forEach((x) => (x.checked = c.checked)),
    ),
);

// A developer removed or renamed a photo we link to: hide the broken image (the grey card background shows instead),
// and drop it from galleries so the slider never shows an empty frame.
document.addEventListener('error', (e) => {
    const img = e.target;
    if (!(img instanceof HTMLImageElement) || img.dataset.broken) return;
    img.dataset.broken = '1';
    const thumb = img.closest('[data-gallery-thumb]');
    if (thumb) { thumb.remove(); return; }
    img.style.visibility = 'hidden';
}, true);
