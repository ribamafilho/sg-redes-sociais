// Linha-guia e caixinha com o valor ao passar o mouse (ou o dedo) nos gráficos.
document.querySelectorAll('figure.chart[data-points]').forEach((fig) => {
    const svg = fig.querySelector('svg');
    if (!svg) return;
    const pts = JSON.parse(fig.dataset.points || '[]');
    const W = Number(fig.dataset.w);
    const hit = svg.querySelector('.hit');
    const cross = svg.querySelector('.crosshair');
    const dot = svg.querySelector('.hover-dot');
    const tip = fig.querySelector('.chart-tip');
    const plot = fig.querySelector('.chart-plot');

    const show = (clientX) => {
        const box = svg.getBoundingClientRect();
        const vx = ((clientX - box.left) / box.width) * W;
        let best = pts[0];
        for (const p of pts) if (Math.abs(p.x - vx) < Math.abs(best.x - vx)) best = p;
        cross.setAttribute('x1', best.x); cross.setAttribute('x2', best.x);
        dot.setAttribute('cx', best.x); dot.setAttribute('cy', best.y);
        cross.hidden = dot.hidden = tip.hidden = false;
        tip.innerHTML = `<strong>${best.v}</strong><span>${best.d}</span>`;
        const scale = box.width / W;
        const left = Math.min(Math.max(best.x * scale - tip.offsetWidth / 2, 0), plot.clientWidth - tip.offsetWidth);
        tip.style.left = `${left}px`;
        tip.style.top = `${Math.max(best.y * scale - tip.offsetHeight - 12, 0)}px`;
    };
    const hide = () => { cross.hidden = dot.hidden = tip.hidden = true; };
    hit.addEventListener('pointermove', (e) => show(e.clientX));
    hit.addEventListener('pointerdown', (e) => show(e.clientX));
    hit.addEventListener('pointerleave', hide);
});
