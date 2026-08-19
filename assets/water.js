(function () {
    var fillBtn = document.getElementById('water_fill_btn');
    var drainBtn = document.getElementById('water_drain_btn');
    var waterBody = document.getElementById('water_body');
    var pourStream = document.getElementById('water_pour');
    var body = document.body;

    if (!fillBtn || !drainBtn || !waterBody) { return; }

    var FILL_LEVEL = 92;
    var FILL_DURATION = 6;
    var DRAIN_DURATION = 4.5;

    var audioCtx = null;
    var busy = false;

    function getCtx() {
        if (!audioCtx) {
            var Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) { return null; }
            audioCtx = new Ctx();
        }
        if (audioCtx.state === 'suspended') { audioCtx.resume(); }
        return audioCtx;
    }

    function makeNoiseBuffer(ctx, duration) {
        var bufferSize = Math.max(1, Math.floor(ctx.sampleRate * duration));
        var buffer = ctx.createBuffer(1, bufferSize, ctx.sampleRate);
        var data = buffer.getChannelData(0);
        for (var i = 0; i < bufferSize; i++) {
            data[i] = Math.random() * 2 - 1;
        }
        return buffer;
    }

    function playPourSound(duration) {
        var ctx = getCtx();
        if (!ctx) { return; }
        var now = ctx.currentTime;

        var noise = ctx.createBufferSource();
        noise.buffer = makeNoiseBuffer(ctx, duration);

        var filter = ctx.createBiquadFilter();
        filter.type = 'lowpass';
        filter.frequency.setValueAtTime(2400, now);
        filter.frequency.linearRampToValueAtTime(950, now + duration);

        var lfo = ctx.createOscillator();
        lfo.frequency.value = 4.5;
        var lfoGain = ctx.createGain();
        lfoGain.gain.value = 180;
        lfo.connect(lfoGain);
        lfoGain.connect(filter.frequency);

        var gain = ctx.createGain();
        gain.gain.setValueAtTime(0.0001, now);
        gain.gain.linearRampToValueAtTime(0.5, now + 0.5);
        gain.gain.linearRampToValueAtTime(0.32, now + duration - 0.8);
        gain.gain.linearRampToValueAtTime(0.0001, now + duration);

        noise.connect(filter);
        filter.connect(gain);
        gain.connect(ctx.destination);

        lfo.start(now);
        noise.start(now);
        lfo.stop(now + duration);
        noise.stop(now + duration);
    }

    function playDrainSound(duration) {
        var ctx = getCtx();
        if (!ctx) { return; }
        var now = ctx.currentTime;

        var noise = ctx.createBufferSource();
        noise.buffer = makeNoiseBuffer(ctx, duration);

        var filter = ctx.createBiquadFilter();
        filter.type = 'bandpass';
        filter.Q.value = 1.1;
        filter.frequency.setValueAtTime(1500, now);
        filter.frequency.exponentialRampToValueAtTime(120, now + duration);

        var lfo = ctx.createOscillator();
        lfo.frequency.value = 7;
        var lfoGain = ctx.createGain();
        lfoGain.gain.value = 100;
        lfo.connect(lfoGain);
        lfoGain.connect(filter.frequency);

        var gain = ctx.createGain();
        gain.gain.setValueAtTime(0.0001, now);
        gain.gain.linearRampToValueAtTime(0.45, now + 0.3);
        gain.gain.linearRampToValueAtTime(0.4, now + duration - 0.9);
        gain.gain.linearRampToValueAtTime(0.0001, now + duration);

        noise.connect(filter);
        filter.connect(gain);
        gain.connect(ctx.destination);

        lfo.start(now);
        noise.start(now);
        lfo.stop(now + duration);
        noise.stop(now + duration);
    }

    function setBusy(state) {
        busy = state;
        fillBtn.disabled = state;
        drainBtn.disabled = state;
    }

    fillBtn.addEventListener('click', function () {
        if (busy) { return; }
        setBusy(true);

        if (pourStream) { pourStream.classList.add('is-active'); }
        waterBody.style.transitionDuration = FILL_DURATION + 's';
        waterBody.style.height = FILL_LEVEL + '%';
        playPourSound(FILL_DURATION);

        setTimeout(function () {
            body.classList.add('is-water-floating');
        }, FILL_DURATION * 300);

        setTimeout(function () {
            if (pourStream) { pourStream.classList.remove('is-active'); }
            setBusy(false);
        }, FILL_DURATION * 1000);
    });

    drainBtn.addEventListener('click', function () {
        if (busy) { return; }
        setBusy(true);
        body.classList.remove('is-water-floating');

        waterBody.style.transitionDuration = DRAIN_DURATION + 's';
        waterBody.style.height = '0%';
        playDrainSound(DRAIN_DURATION);

        setTimeout(function () {
            setBusy(false);
        }, DRAIN_DURATION * 1000);
    });
}());
