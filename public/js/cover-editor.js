/*
 * Editor da capa do reel e busca de localização do formulário de publicação.
 * A capa é recortada no navegador em 9:16 (1080x1920) e enviada como JPG,
 * então o que se vê na prévia é exatamente o que vai para o Instagram.
 */
(function () {
    const OUT_W = 1080, OUT_H = 1920;

    function coverEditor() {
        const root = document.getElementById('cover-editor');
        if (!root) return;
        const form = root.closest('form');
        const canvas = document.getElementById('cover-canvas');
        const stage = document.getElementById('cover-stage');
        const empty = document.getElementById('cover-empty');
        const sourceInput = document.getElementById('cover-source');
        const output = document.getElementById('cover');
        const zoom = document.getElementById('cover-zoom');
        const adjust = document.getElementById('cover-adjust');
        const video = document.getElementById('cover-video');
        const time = document.getElementById('cover-time');
        const useFrame = document.getElementById('cover-use-frame');
        const videoHelp = document.getElementById('cover-video-help');
        const filesInput = document.getElementById('files');

        const dpr = window.devicePixelRatio || 1;
        const VW = canvas.width, VH = canvas.height; // tamanho da prévia em CSS px
        canvas.width = VW * dpr; canvas.height = VH * dpr;
        canvas.style.width = VW + 'px'; canvas.style.height = VH + 'px';

        let source = null; // imagem ou canvas com o quadro do vídeo
        let state = { z: 1, ox: 0, oy: 0 }; // deslocamento em px da prévia

        function geometry(W, H) {
            const k = W / VW;
            const sw = source.width, sh = source.height;
            const base = Math.max(W / sw, H / sh);
            const dw = sw * base * state.z, dh = sh * base * state.z;
            let x = (W - dw) / 2 + state.ox * k, y = (H - dh) / 2 + state.oy * k;
            x = Math.min(0, Math.max(W - dw, x));
            y = Math.min(0, Math.max(H - dh, y));
            return { x, y, dw, dh };
        }

        function clampState() {
            const g = geometry(VW, VH);
            state.ox = g.x - (VW - g.dw) / 2;
            state.oy = g.y - (VH - g.dh) / 2;
        }

        function draw(ctx, W, H) {
            const g = geometry(W, H);
            ctx.fillStyle = '#000';
            ctx.fillRect(0, 0, W, H);
            ctx.imageSmoothingQuality = 'high';
            ctx.drawImage(source, g.x, g.y, g.dw, g.dh);
        }

        function render() {
            if (!source) return;
            draw(canvas.getContext('2d'), VW * dpr, VH * dpr);
        }

        function setSource(src) {
            source = src;
            state = { z: 1, ox: 0, oy: 0 };
            zoom.value = 1;
            adjust.hidden = false;
            empty.hidden = true;
            stage.classList.add('has-cover');
            render();
        }

        sourceInput.addEventListener('change', () => {
            const file = sourceInput.files[0];
            if (!file) return;
            const img = new Image();
            img.onload = () => setSource(img);
            img.src = URL.createObjectURL(file);
        });

        zoom.addEventListener('input', () => { state.z = parseFloat(zoom.value); clampState(); render(); });
        document.getElementById('cover-reset').addEventListener('click', () => {
            state = { z: 1, ox: 0, oy: 0 }; zoom.value = 1; render();
        });

        // Arrastar para enquadrar (mouse e toque).
        let drag = null;
        stage.addEventListener('pointerdown', e => {
            if (!source) return;
            drag = { x: e.clientX, y: e.clientY, ox: state.ox, oy: state.oy };
            stage.setPointerCapture(e.pointerId);
        });
        stage.addEventListener('pointermove', e => {
            if (!drag) return;
            state.ox = drag.ox + (e.clientX - drag.x);
            state.oy = drag.oy + (e.clientY - drag.y);
            clampState();
            render();
        });
        ['pointerup', 'pointercancel'].forEach(t => stage.addEventListener(t, () => { drag = null; }));

        // Quadros do vídeo.
        function loadVideo(url) {
            if (!url) return;
            video.src = url;
            video.hidden = false;
        }
        video.hidden = true;
        video.addEventListener('loadedmetadata', () => {
            time.max = Math.max(0, video.duration - 0.1).toFixed(1);
            time.disabled = false;
            useFrame.disabled = false;
            videoHelp.hidden = true;
            video.currentTime = 0.1;
        });
        time.addEventListener('input', () => { video.currentTime = parseFloat(time.value); });
        useFrame.addEventListener('click', () => {
            const c = document.createElement('canvas');
            c.width = video.videoWidth; c.height = video.videoHeight;
            c.getContext('2d').drawImage(video, 0, 0);
            sourceInput.value = '';
            setSource(c);
        });
        if (root.dataset.videoUrl) loadVideo(root.dataset.videoUrl);
        if (filesInput) {
            filesInput.addEventListener('change', () => {
                const f = filesInput.files[0];
                if (f && f.type.startsWith('video/')) loadVideo(URL.createObjectURL(f));
            });
        }

        // No envio, gera o JPG 1080x1920 e coloca no campo "cover".
        let ready = false;
        let drawing = false;
        form.addEventListener('submit', e => {
            const isReel = !root.hidden;
            if (ready || !source || !isReel) return;
            e.preventDefault();
            if (drawing) return;
            drawing = true;
            const out = document.createElement('canvas');
            out.width = OUT_W; out.height = OUT_H;
            draw(out.getContext('2d'), OUT_W, OUT_H);
            out.toBlob(blob => {
                const dt = new DataTransfer();
                dt.items.add(new File([blob], 'capa.jpg', { type: 'image/jpeg' }));
                output.files = dt.files;
                ready = true;
                form.requestSubmit ? form.requestSubmit() : form.submit();
            }, 'image/jpeg', 0.9);
        });
    }

    function locationPicker() {
        const root = document.getElementById('location-picker');
        if (!root) return;
        const search = document.getElementById('location-search');
        const go = document.getElementById('location-go');
        const list = document.getElementById('location-results');
        const msg = document.getElementById('location-msg');
        const idInput = document.getElementById('location_id');
        const nameInput = document.getElementById('location_name');
        const chosen = document.getElementById('location-chosen');
        const chosenName = document.getElementById('location-chosen-name');
        const defaultMsg = msg.textContent;

        function choose(id, name) {
            idInput.value = id || '';
            nameInput.value = name || '';
            chosenName.textContent = name || '';
            chosen.hidden = !id;
            list.innerHTML = '';
        }

        async function run() {
            const q = search.value.trim();
            if (q.length < 2) return;
            go.disabled = true;
            msg.textContent = 'Buscando...';
            list.innerHTML = '';
            try {
                const res = await fetch(root.dataset.url + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } });
                const data = await res.json();
                msg.textContent = data.error || (data.results.length ? 'Escolha o local:' : 'Nenhum local com endereço encontrado.');
                data.results.forEach(r => {
                    const li = document.createElement('li');
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'location-option';
                    b.innerHTML = '<strong></strong><span class="muted small"></span>';
                    b.querySelector('strong').textContent = r.name;
                    b.querySelector('span').textContent = r.address;
                    b.addEventListener('click', () => { choose(r.id, r.name); msg.textContent = defaultMsg; search.value = ''; });
                    li.appendChild(b);
                    list.appendChild(li);
                });
            } catch (e) {
                msg.textContent = 'Não foi possível buscar agora. Tente de novo.';
            } finally {
                go.disabled = false;
            }
        }

        go.addEventListener('click', run);
        search.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); run(); } });
        document.getElementById('location-clear').addEventListener('click', () => choose('', ''));
    }

    document.addEventListener('DOMContentLoaded', () => { coverEditor(); locationPicker(); });
})();
