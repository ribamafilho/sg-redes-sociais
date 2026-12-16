/*
 * Comprime no navegador vídeos que passam do limite da Meta (reel 300 MB, story 100 MB),
 * do mesmo jeito que o app do Instagram faz no celular antes de enviar.
 * Usa o codificador de vídeo do próprio navegador (WebCodecs) pela biblioteca Mediabunny,
 * que só é baixada quando um vídeo precisa ser comprimido.
 *
 * Saída dentro das especificações da Meta: MP4 com "moov" no início, H.264, no máximo 1080x1920,
 * até 30 fps, até 25 Mbps de vídeo e áudio AAC.
 */
(function () {
    const LIB = document.currentScript
        ? new URL('vendor/mediabunny-1.66.8.min.js', document.currentScript.src).href
        : '/js/vendor/mediabunny-1.66.8.min.js';
    const MAX_VIDEO_BPS = 25000000;   // limite da Meta para taxa de bits do vídeo
    const AUDIO_BPS = 128000;         // áudio recomendado pela Meta
    const MAX_SHORT = 1080;           // lado menor
    const MAX_LONG = 1920;            // lado maior
    const MAX_FPS = 30;

    let loading = null;

    function load() {
        if (window.Mediabunny) return Promise.resolve(window.Mediabunny);
        if (!loading) {
            loading = new Promise((resolve, reject) => {
                const s = document.createElement('script');
                s.src = LIB;
                s.onload = () => window.Mediabunny ? resolve(window.Mediabunny) : reject(new Error('lib'));
                s.onerror = () => { loading = null; reject(new Error('Não consegui carregar o compressor de vídeo. Confira a internet e tente de novo.')); };
                document.head.appendChild(s);
            });
        }
        return loading;
    }

    function even(n) {
        return Math.max(2, Math.round(n / 2) * 2);
    }

    /** O navegador tem o codificador de vídeo necessário? */
    function supported() {
        return typeof window.VideoEncoder === 'function' && typeof window.VideoDecoder === 'function';
    }

    /** Duração do vídeo em segundos, lida pelo próprio navegador (sem baixar a biblioteca). */
    function duration(file) {
        return new Promise(resolve => {
            const v = document.createElement('video');
            const url = URL.createObjectURL(file);
            const done = d => { URL.revokeObjectURL(url); resolve(d); };
            v.preload = 'metadata';
            v.onloadedmetadata = () => done(isFinite(v.duration) ? v.duration : null);
            v.onerror = () => done(null);
            v.src = url;
        });
    }

    /**
     * Devolve um novo File em MP4 com até `maxBytes`.
     * `onProgress(fração 0..1)` é chamado durante a compressão.
     */
    async function compress(file, maxBytes, onProgress) {
        if (!supported()) {
            throw new Error('Este navegador não consegue comprimir vídeos. Use o Chrome ou o Edge atualizado, ou comprima o vídeo antes (veja a dica abaixo).');
        }
        const MB = await load();
        const input = new MB.Input({ source: new MB.BlobSource(file), formats: MB.ALL_FORMATS });
        const video = await input.getPrimaryVideoTrack();
        if (!video) throw new Error(file.name + ' não tem imagem de vídeo.');
        const audio = await input.getPrimaryAudioTrack();
        const seconds = await input.computeDuration();
        if (!seconds) throw new Error('Não consegui ler a duração de ' + file.name + '.');

        const w = await video.getDisplayWidth();
        const h = await video.getDisplayHeight();
        const short = Math.min(w, h), long = Math.max(w, h);
        const scale = Math.min(1, MAX_SHORT / short, MAX_LONG / long);
        const outW = even(w * scale), outH = even(h * scale);

        // Margem de 8% para o contêiner e para a variação natural da taxa de bits do codificador.
        const budget = maxBytes * 0.92 * 8 / seconds;
        const audioBps = audio ? AUDIO_BPS : 0;
        let videoBps = Math.min(MAX_VIDEO_BPS, Math.floor(budget - audioBps));
        if (videoBps < 300000) {
            throw new Error(file.name + ' é longo demais para caber no limite com qualidade aceitável.');
        }
        if (!(await MB.canEncodeVideo('avc', { width: outW, height: outH, bitrate: videoBps }))) {
            throw new Error('Este navegador não consegue gerar vídeo H.264. Use o Chrome ou o Edge atualizado.');
        }
        const aacOk = audio ? await MB.canEncodeAudio('aac', { numberOfChannels: 2, sampleRate: 48000, bitrate: AUDIO_BPS }) : false;

        const fps = await video.computePacketStats(100).then(st => st.averagePacketRate).catch(() => null);

        for (let attempt = 0; attempt < 3; attempt++) {
            const output = new MB.Output({
                format: new MB.Mp4OutputFormat({ fastStart: 'in-memory' }),
                target: new MB.BufferTarget(),
            });
            const conversion = await MB.Conversion.init({
                input,
                output,
                video: {
                    codec: 'avc',
                    width: outW,
                    height: outH,
                    fit: 'fill',
                    bitrate: videoBps,
                    frameRate: fps && fps > MAX_FPS + 1 ? MAX_FPS : undefined,
                    forceTranscode: true,
                    allowRotationMetadata: false,
                },
                // Sem AAC no navegador, o áudio original é copiado (vídeos de celular já vêm em AAC).
                audio: aacOk
                    ? { codec: 'aac', bitrate: AUDIO_BPS, sampleRate: 48000, numberOfChannels: Math.min(2, audio.numberOfChannels || 2) }
                    : undefined,
            });
            if (!conversion.isValid) {
                throw new Error('Não consegui converter ' + file.name + ' neste navegador. Comprima o vídeo antes (veja a dica abaixo).');
            }
            conversion.onProgress = p => onProgress && onProgress(Math.min(1, p));
            await conversion.execute();

            const buffer = output.target.buffer;
            if (buffer.byteLength <= maxBytes) {
                const name = file.name.replace(/\.[^.]+$/, '') + '-comprimido.mp4';
                return new File([buffer], name, { type: 'video/mp4' });
            }
            // Passou do limite (o codificador gastou mais que o pedido): tenta de novo com menos bits.
            videoBps = Math.floor(videoBps * (maxBytes * 0.9 / buffer.byteLength));
        }
        throw new Error('Não consegui deixar ' + file.name + ' abaixo de ' + Math.round(maxBytes / 1048576) + ' MB.');
    }

    window.SGVideoCompress = { compress, duration, supported };
})();
