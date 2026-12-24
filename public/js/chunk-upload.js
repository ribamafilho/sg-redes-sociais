/*
 * Envia fotos e vídeos em partes pequenas antes de enviar o formulário.
 * Assim, arquivos grandes não esbarram no limite de tamanho por envio do servidor (erro 413).
 */
(function () {
    const form = document.querySelector('form[data-chunk-upload]');
    const input = form && form.querySelector('input[type=file][name="files[]"]');
    if (!form || !input || !window.fetch || !window.FormData) return;

    const CHUNK = 2 * 1024 * 1024;
    const MAX = 300 * 1024 * 1024;
    const STORY_MAX = 100 * 1024 * 1024;
    const STORY_MAX_SECONDS = 60;
    const url = form.dataset.chunkUpload;
    const token = form.querySelector('input[name=_token]').value;
    const box = document.createElement('div');
    box.className = 'upload-progress';
    box.hidden = true;
    box.innerHTML = '<div class="upload-label"></div><div class="meter"><span></span></div>';
    input.insertAdjacentElement('afterend', box);
    const label = box.querySelector('.upload-label');
    const bar = box.querySelector('.meter span');
    let done = false;
    let busy = false; // outro script (ex.: a capa do reel) pode pedir um novo envio enquanto este ainda trabalha

    function uuid() {
        if (crypto.randomUUID) return crypto.randomUUID();
        return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => {
            const r = Math.random() * 16 | 0;
            return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
        });
    }

    async function send(file, i, n, sentBefore, total) {
        const id = uuid();
        const parts = Math.max(1, Math.ceil(file.size / CHUNK));
        let result = null;
        for (let p = 0; p < parts; p++) {
            const body = new FormData();
            body.append('upload_id', id);
            body.append('index', p);
            body.append('total', parts);
            body.append('name', file.name);
            body.append('chunk', file.slice(p * CHUNK, (p + 1) * CHUNK), 'parte');
            let res;
            for (let attempt = 0; attempt < 3; attempt++) {
                try {
                    res = await fetch(url, { method: 'POST', body, headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' }, credentials: 'same-origin' });
                    if (res.status < 500) break;
                } catch (e) { res = null; }
                await new Promise(r => setTimeout(r, 1500 * (attempt + 1)));
            }
            if (!res) throw new Error('Sem conexão com o servidor. Confira a internet e tente de novo.');
            if (res.status === 413) throw new Error('O servidor recusou o tamanho do envio. Avise o suporte do sistema.');
            if (res.status === 419) throw new Error('A sessão expirou. Recarregue a página e tente de novo.');
            const data = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(data.message || 'Não consegui enviar ' + file.name + '.');
            result = data;
            const sent = sentBefore + Math.min(file.size, (p + 1) * CHUNK);
            bar.style.width = Math.round(sent / total * 100) + '%';
            label.textContent = 'Enviando ' + (n > 1 ? 'arquivo ' + (i + 1) + ' de ' + n + ' · ' : '') + Math.round(sent / total * 100) + '%';
        }
        return result.upload;
    }

    form.addEventListener('submit', async e => {
        if (done || e.defaultPrevented || !input.files.length) return;
        e.preventDefault();
        if (busy) return;
        busy = true;
        try {
            await prepareAndSend();
        } finally {
            busy = false;
        }
    });

    async function prepareAndSend() {
        const files = Array.from(input.files);
        const type = (form.querySelector('input[name=type]:checked') || {}).value;
        const limit = type === 'story' ? STORY_MAX : MAX;
        const button = form.querySelector('button[type=submit]');
        const fail = msg => {
            label.textContent = msg;
            box.hidden = false; box.classList.add('error'); bar.style.width = '0';
            button.disabled = false;
        };
        const isVideo = f => /^video\//.test(f.type) || /\.(mp4|mov)$/i.test(f.name);
        const compressor = window.SGVideoCompress;

        if (type === 'story' && files.length === 1 && isVideo(files[0]) && compressor) {
            const secs = await compressor.duration(files[0]);
            if (secs && secs > STORY_MAX_SECONDS + 0.5) {
                fail('O vídeo tem ' + Math.round(secs) + ' s. A Meta aceita até ' + STORY_MAX_SECONDS + ' s em story. Corte o vídeo e escolha de novo.');
                return;
            }
        }

        const big = files.find(f => f.size > limit);
        if (big) {
            const mb = Math.round(big.size / 1048576);
            const canCompress = (type === 'reel' || type === 'story') && files.length === 1 && isVideo(big) && compressor && compressor.supported();
            if (!canCompress) {
                fail(big.name + ' tem ' + mb + ' MB. A Meta aceita até ' + (limit / 1048576) + ' MB ' + (type === 'story' ? 'em story' : 'por vídeo') + '. Comprima o vídeo (veja a dica abaixo) e escolha de novo.');
                return;
            }
            button.disabled = true;
            box.hidden = false;
            box.classList.remove('error');
            label.textContent = 'O vídeo tem ' + mb + ' MB. Comprimindo para caber no limite da Meta (' + (limit / 1048576) + ' MB)…';
            bar.style.width = '0';
            try {
                const small = await compressor.compress(big, limit, p => {
                    bar.style.width = Math.round(p * 100) + '%';
                    label.textContent = 'Comprimindo vídeo · ' + Math.round(p * 100) + '% (não feche esta página)';
                });
                files[0] = small;
            } catch (err) {
                fail(err.message || 'Não consegui comprimir o vídeo.');
                return;
            }
        }
        const total = files.reduce((s, f) => s + f.size, 0) || 1;
        button.disabled = true;
        box.hidden = false;
        box.classList.remove('error');
        try {
            let sent = 0;
            form.querySelectorAll('input[name="uploads[]"]').forEach(el => el.remove());
            for (let i = 0; i < files.length; i++) {
                const id = await send(files[i], i, files.length, sent, total);
                sent += files[i].size;
                const hidden = document.createElement('input');
                hidden.type = 'hidden'; hidden.name = 'uploads[]'; hidden.value = id;
                form.appendChild(hidden);
            }
            label.textContent = 'Arquivos enviados. Salvando…';
            input.removeAttribute('name');
            input.required = false;
            done = true;
            button.disabled = false;
            form.requestSubmit ? form.requestSubmit(button) : form.submit();
        } catch (err) {
            box.classList.add('error');
            label.textContent = err.message;
            button.disabled = false;
        }
    }
})();
