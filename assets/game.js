// "پرش موج" (Wave Jump) — a small flappy-style canvas game. Self-contained:
// reads its config from window.GAME_CONFIG (set inline in game.php) and only
// talks to the rest of the site through game_score_action.php.
(function () {
    'use strict';

    var config = window.GAME_CONFIG || {};
    var canvas = document.getElementById('game_canvas');
    if (!canvas) {
        return;
    }
    var ctx = canvas.getContext('2d');

    var LOGICAL_WIDTH = 480;
    var LOGICAL_HEIGHT = 640;

    var stage = document.getElementById('game_stage');
    var scoreEl = document.getElementById('game_score');
    var startOverlay = document.getElementById('game_overlay');
    var startBtn = document.getElementById('game_start_btn');
    var overOverlay = document.getElementById('game_over_overlay');
    var restartBtn = document.getElementById('game_restart_btn');
    var finalScoreEl = document.getElementById('game_final_score');
    var bestNoteEl = document.getElementById('game_best_note');
    var leaderboardList = document.getElementById('game_leaderboard_list');
    var leaderboardEmpty = document.getElementById('game_leaderboard_empty');

    function toPersianDigits(value) {
        var latin = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        var persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        var str = String(value);
        for (var i = 0; i < latin.length; i++) {
            str = str.split(latin[i]).join(persian[i]);
        }
        return str;
    }

    function cssVar(name, fallback) {
        var value = getComputedStyle(document.documentElement).getPropertyValue(name);
        value = (value || '').trim();
        return value || fallback;
    }

    // --- Canvas sizing (crisp on high-DPI screens, drawing stays in a
    // fixed 480x640 logical coordinate space regardless of the actual
    // on-screen size). ---
    function resizeCanvas() {
        var dpr = window.devicePixelRatio || 1;
        var displayWidth = canvas.clientWidth || LOGICAL_WIDTH;
        var displayHeight = canvas.clientHeight || LOGICAL_HEIGHT;
        canvas.width = Math.round(displayWidth * dpr);
        canvas.height = Math.round(displayHeight * dpr);
        var scale = (displayWidth / LOGICAL_WIDTH) * dpr;
        ctx.setTransform(scale, 0, 0, scale, 0, 0);
    }

    window.addEventListener('resize', resizeCanvas);

    // --- Bird sprite (the site logo) ---
    var birdImg = new Image();
    var birdReady = false;
    birdImg.onload = function () { birdReady = true; };
    birdImg.src = config.birdImage || 'assets/favicon.png';

    var BIRD_RADIUS = 22;
    var BIRD_X = LOGICAL_WIDTH * 0.28;
    var GRAVITY = 1500;
    var FLAP_VELOCITY = -430;
    var MAX_FALL_SPEED = 620;

    var PIPE_WIDTH = 68;
    var PIPE_GAP = 178;
    var PIPE_SPACING = 240;
    var BASE_SPEED = 190;

    var state = 'ready'; // ready | playing | over
    var bird, pipes, score, speed, distanceSincePipe, lastTime, rafId, submitted;

    function resetGame() {
        bird = { y: LOGICAL_HEIGHT / 2, vy: 0, rotation: 0 };
        pipes = [];
        score = 0;
        speed = BASE_SPEED;
        distanceSincePipe = PIPE_SPACING * 0.6;
        submitted = false;
        updateScoreDisplay();
    }

    function updateScoreDisplay() {
        scoreEl.textContent = toPersianDigits(score);
    }

    function spawnPipe() {
        var margin = 60;
        var minTop = margin;
        var maxTop = LOGICAL_HEIGHT - margin - PIPE_GAP;
        var top = minTop + Math.random() * Math.max(1, (maxTop - minTop));
        pipes.push({ x: LOGICAL_WIDTH + PIPE_WIDTH, top: top, passed: false });
    }

    function flap() {
        if (state === 'ready') {
            startGame();
            return;
        }
        if (state === 'over') {
            return;
        }
        bird.vy = FLAP_VELOCITY;
    }

    function startGame() {
        resetGame();
        state = 'playing';
        startOverlay.classList.add('game-overlay--hidden');
        overOverlay.classList.add('game-overlay--hidden');
        lastTime = performance.now();
        cancelAnimationFrame(rafId);
        rafId = requestAnimationFrame(loop);
    }

    function endGame() {
        state = 'over';
        cancelAnimationFrame(rafId);
        finalScoreEl.textContent = toPersianDigits(score);
        bestNoteEl.textContent = '';
        overOverlay.classList.remove('game-overlay--hidden');
        submitScore();
    }

    function submitScore() {
        if (submitted) {
            return;
        }
        submitted = true;

        if (!config.isLoggedIn) {
            bestNoteEl.textContent = 'برای ثبت این امتیاز در جدول برترین‌ها وارد سیستم شوید.';
            return;
        }

        fetch(config.scoreEndpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({ score: score })
        })
            .then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
            .then(function (result) {
                if (!result.ok || !result.data || result.data.ok !== true) {
                    var message = (result.data && result.data.message) || 'خطایی در ثبت امتیاز رخ داد.';
                    if (window.showToast) { window.showToast(message, 'error'); }
                    return;
                }
                var data = result.data;
                bestNoteEl.textContent = data.is_new_best
                    ? 'رکورد جدید شما! (' + toPersianDigits(data.best) + ')'
                    : 'بهترین امتیاز شما: ' + toPersianDigits(data.best);
                renderLeaderboard(data.leaderboard || []);
            })
            .catch(function () {
                if (window.showToast) { window.showToast('خطا در ارتباط با سرور.', 'error'); }
            });
    }

    function renderLeaderboard(rows) {
        if (!leaderboardList) {
            return;
        }
        leaderboardList.innerHTML = '';
        if (!rows.length) {
            if (leaderboardEmpty) { leaderboardEmpty.style.display = ''; }
            return;
        }
        if (leaderboardEmpty) { leaderboardEmpty.style.display = 'none'; }

        var currentUserId = config.userId;
        rows.forEach(function (row, index) {
            var li = document.createElement('li');
            li.className = 'game-leaderboard-row' + (currentUserId && String(row.user_id) === String(currentUserId) ? ' is-me' : '');

            var rank = document.createElement('span');
            rank.className = 'game-rank';
            rank.textContent = '#' + toPersianDigits(index + 1);

            var name = document.createElement('span');
            name.className = 'game-player-name';
            name.textContent = row.user_full_name;

            var scoreSpan = document.createElement('span');
            scoreSpan.className = 'game-player-score';
            scoreSpan.textContent = toPersianDigits(row.best_score);

            li.appendChild(rank);
            li.appendChild(name);
            li.appendChild(scoreSpan);
            leaderboardList.appendChild(li);
        });
    }

    function rectCircleCollide(cx, cy, r, rx, ry, rw, rh) {
        var closestX = Math.max(rx, Math.min(cx, rx + rw));
        var closestY = Math.max(ry, Math.min(cy, ry + rh));
        var dx = cx - closestX;
        var dy = cy - closestY;
        return (dx * dx + dy * dy) < (r * r);
    }

    function update(dt) {
        bird.vy = Math.min(bird.vy + GRAVITY * dt, MAX_FALL_SPEED);
        bird.y += bird.vy * dt;
        bird.rotation = Math.max(-0.5, Math.min(1.1, bird.vy / 500));

        if (bird.y - BIRD_RADIUS < 0) {
            bird.y = BIRD_RADIUS;
            bird.vy = 0;
        }
        if (bird.y + BIRD_RADIUS > LOGICAL_HEIGHT) {
            bird.y = LOGICAL_HEIGHT - BIRD_RADIUS;
            endGame();
            return;
        }

        distanceSincePipe += speed * dt;
        if (distanceSincePipe >= PIPE_SPACING) {
            distanceSincePipe = 0;
            spawnPipe();
        }

        for (var i = pipes.length - 1; i >= 0; i--) {
            var pipe = pipes[i];
            pipe.x -= speed * dt;

            if (!pipe.passed && pipe.x + PIPE_WIDTH < BIRD_X - BIRD_RADIUS) {
                pipe.passed = true;
                score += 1;
                updateScoreDisplay();
                speed = Math.min(BASE_SPEED + score * 4, 340);
            }

            var hitsTop = rectCircleCollide(BIRD_X, bird.y, BIRD_RADIUS - 3, pipe.x, 0, PIPE_WIDTH, pipe.top);
            var hitsBottom = rectCircleCollide(BIRD_X, bird.y, BIRD_RADIUS - 3, pipe.x, pipe.top + PIPE_GAP, PIPE_WIDTH, LOGICAL_HEIGHT - (pipe.top + PIPE_GAP));
            if (hitsTop || hitsBottom) {
                endGame();
                return;
            }

            if (pipe.x + PIPE_WIDTH < -10) {
                pipes.splice(i, 1);
            }
        }
    }

    function drawBackground() {
        var bg = cssVar('--surface-alt', '#fbfcfd');
        var bg2 = cssVar('--surface-muted', '#eef3f6');
        var grad = ctx.createLinearGradient(0, 0, 0, LOGICAL_HEIGHT);
        grad.addColorStop(0, bg);
        grad.addColorStop(1, bg2);
        ctx.fillStyle = grad;
        ctx.fillRect(0, 0, LOGICAL_WIDTH, LOGICAL_HEIGHT);
    }

    function drawPipe(pipe) {
        var primary = cssVar('--primary', '#176b87');
        var accent = cssVar('--accent', '#3395D6');
        var grad = ctx.createLinearGradient(pipe.x, 0, pipe.x + PIPE_WIDTH, 0);
        grad.addColorStop(0, primary);
        grad.addColorStop(1, accent);
        ctx.fillStyle = grad;

        // Top wave pillar
        ctx.beginPath();
        ctx.roundRect(pipe.x, 0, PIPE_WIDTH, pipe.top, [0, 0, 10, 10]);
        ctx.fill();
        drawWaveCrest(pipe.x, pipe.top, PIPE_WIDTH, true);

        // Bottom wave pillar
        var bottomY = pipe.top + PIPE_GAP;
        ctx.beginPath();
        ctx.roundRect(pipe.x, bottomY, PIPE_WIDTH, LOGICAL_HEIGHT - bottomY, [10, 10, 0, 0]);
        ctx.fill();
        drawWaveCrest(pipe.x, bottomY, PIPE_WIDTH, false);
    }

    function drawWaveCrest(x, y, w, pointingDown) {
        var accentDark = cssVar('--accent-dark', '#2578ad');
        ctx.fillStyle = accentDark;
        ctx.beginPath();
        var dir = pointingDown ? 1 : -1;
        ctx.moveTo(x - 2, y);
        ctx.quadraticCurveTo(x + w / 2, y + dir * 14, x + w + 2, y);
        ctx.quadraticCurveTo(x + w / 2, y + dir * 4, x - 2, y);
        ctx.fill();
    }

    function drawBird() {
        ctx.save();
        ctx.translate(BIRD_X, bird.y);
        ctx.rotate(bird.rotation * 0.6);
        if (birdReady) {
            ctx.drawImage(birdImg, -BIRD_RADIUS, -BIRD_RADIUS, BIRD_RADIUS * 2, BIRD_RADIUS * 2);
        } else {
            ctx.fillStyle = cssVar('--accent', '#3395D6');
            ctx.beginPath();
            ctx.arc(0, 0, BIRD_RADIUS, 0, Math.PI * 2);
            ctx.fill();
        }
        ctx.restore();
    }

    function draw() {
        drawBackground();
        pipes.forEach(drawPipe);
        drawBird();
    }

    function loop(now) {
        var dt = Math.min((now - lastTime) / 1000, 0.033);
        lastTime = now;

        if (state === 'playing') {
            update(dt);
        }
        draw();

        if (state === 'playing') {
            rafId = requestAnimationFrame(loop);
        }
    }

    // --- Input ---
    canvas.addEventListener('pointerdown', function (e) {
        e.preventDefault();
        flap();
    });

    document.addEventListener('keydown', function (e) {
        if (e.code === 'Space' || e.code === 'ArrowUp') {
            e.preventDefault();
            flap();
        }
    });

    if (startBtn) {
        startBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            startGame();
        });
    }
    if (restartBtn) {
        restartBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            startGame();
        });
    }

    // --- Initial paint (idle bird floating on a still background) ---
    resizeCanvas();
    resetGame();
    draw();

    var idleFloat = 0;
    (function idleLoop() {
        if (state === 'ready') {
            idleFloat += 0.05;
            bird.y = LOGICAL_HEIGHT / 2 + Math.sin(idleFloat) * 14;
            draw();
            requestAnimationFrame(idleLoop);
        }
    })();
}());
