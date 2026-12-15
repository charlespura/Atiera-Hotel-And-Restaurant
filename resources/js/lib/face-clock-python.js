import { screenScope } from './screen-scope';
/*
 * Face Recognition kiosk: public/hr3/time-check/clockin-python.php (the main clock-in / clock-out page).
 *
 * Same steps as the old clockin.php: location check, clock, weather, camera, live check, Clock In / Clock Out.
 * What is different:
 *  - the face is followed with Google MediaPipe Face Landmarker, which gives an "eye closed" score made
 *    for blinks (face-api.js's eye points hardly move when the eyes close, so blinks were missed);
 *  - the face is checked as fast as the computer allows, so a blink (100-300 ms) is not missed;
 *  - "eyes closed" is measured against this person's own open-eye score, so narrow eyes and glasses work;
 *  - three frames are kept (main: eyes open looking at the camera, blink, turned head) and sent to
 *    verify-python.php, where the Python service checks them again with the same model, because a browser
 *    can be tricked;
 *  - the answer is shown on a card over the camera without reloading, then the page is ready for the next person.
 * Keys: Enter clocks in/out (or closes the result card), Escape closes the card. Add ?debug=1 for the eye numbers.
 */
export function mountClock(cfg, onDenied) {
    const scope = screenScope();
    let lock;
    var KEEP_MS = 12000;      // a step done longer ago than this has to be done again
    var CLOSED_RISE = 0.25;   // eyes closed: the blink score rose this much above the person's open-eye score
    var CLOSED_MIN = 0.45;    // and is at least this (0 = wide open, 1 = shut)
    var OPEN_RISE = 0.15;     // eyes open again: back within this of the open-eye score
    var BLINK_LONGEST = 2500; // eyes closed longer than this is not a blink
    var FRONTAL = 0.09;       // nose within 9% of the middle of the face: looking straight
    var TURN = 0.10;          // nose moved 10% of the face width: head turned
    var MIN_FACE = 0.15;      // the face is at least 15% of the frame wide
    var WORK_WIDTH = 640;
    var RESULT_MS = { success: 6000, info: 5000, error: 5000 };
    var DEBUG = /[?&]debug=1\b/.test(location.search);

    function $(id) { return document.getElementById(id); }
    var video = $('video');
    var overlay = $('overlay');
    var cameraBox = $('cameraBox');
    var placeholder = $('cameraPlaceholder');
    var placeholderText = $('placeholderText');
    var statusEl = $('status');
    var snap = $('snap');
    var snapLabel = $('snapLabel');
    var hint = $('actionHint');
    var banner = $('serviceBanner');
    var chip = $('serviceChip');
    var chipText = $('serviceChipText');
    var debugEl = $('debug');
    var result = $('result');
    var steps = { face: $('stepFace'), blink: $('stepBlink'), move: $('stepMove') };
    var work = document.createElement('canvas');
    var workCtx = work.getContext('2d', { willReadFrequently: true });

    var vision = null;          // the MediaPipe library
    var landmarker = null;      // its Face Landmarker
    var painter = null;
    var lastStamp = 0;
    var service = 'checking';   // checking | on | off (not responding) | disabled (switched off) | not_set_up
    var facesReady = false;
    var busy = false;           // a check is running or its result card is showing
    var resultTimer = null;
    var live = fresh();

    function fresh() {
        return { shut: [], dip: null, main: null, blink: null, move: null, lastFace: 0 };
    }

    // ---------------------------------------------------------------- clock
    function updateClock() {
        var now = new Date();
        var pad = function (n) { return String(n).padStart(2, '0'); };
        var days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        var months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
        $('clock').textContent = pad(now.getHours()) + ':' + pad(now.getMinutes()) + ':' + pad(now.getSeconds());
        $('date').textContent = days[now.getDay()] + ', ' + months[now.getMonth()] + ' ' + now.getDate() + ', ' + now.getFullYear();
    }
    scope.repeat(updateClock, 1000);
    updateClock();

    // ---------------------------------------------------------------- voice (same voices as clockin.php)
    function speak(message) {
        if (!message || !window.speechSynthesis) return;
        var text = String(message).replace(/[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}\u{2B00}-\u{2BFF}]|\u{FE0F}|\u{23F3}/gu, '').trim();
        window.speechSynthesis.cancel();
        scope.later(function () {
            var utterance = new SpeechSynthesisUtterance(text);
            utterance.lang = 'en-US';
            utterance.rate = 0.9;
            var voice = window.speechSynthesis.getVoices().find(function (v) {
                return /Google UK|Samantha|Female|Microsoft/.test(v.name);
            });
            if (voice) utterance.voice = voice;
            window.speechSynthesis.speak(utterance);
        }, 300);
    }

    // ---------------------------------------------------------------- what the screen shows
    function setStatus(text, tone) {
        if (statusEl.textContent !== text) statusEl.textContent = text;
        statusEl.className = 'fk-pill is-' + tone;
    }

    function setCamera(state) { // idle | face | ready | problem: the colour of the oval
        ['is-face', 'is-ready', 'is-problem'].forEach(function (name) {
            cameraBox.classList.toggle(name, name === 'is-' + state);
        });
    }

    function setBanner(html, tone) {
        if (!html) { banner.hidden = true; return; }
        banner.hidden = false;
        banner.className = 'fk-banner is-' + tone;
        banner.innerHTML = html;
    }

    function setChip(text, tone) {
        chipText.textContent = text;
        chip.className = 'fk-chip is-' + tone;
    }

    function escapeHtml(text) {
        return String(text).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    var TITLES = {
        not_recognized: 'Face not recognized', not_sure: 'Face not recognized', no_enrolled: 'No staff faces yet',
        no_blink: 'Live check failed', no_turn: 'Live check failed', eyes_closed: 'Live check failed',
        different_person: 'Live check failed', same_photo: 'Live check failed', no_face: 'No face found',
        many_faces: 'One person at a time', too_far: 'Too far from the camera', bad_frame: 'Camera problem',
        location: 'Location check needed', too_many: 'Too many tries', service_off: 'Face recognition is off',
        no_employee: 'No employee record', engine_error: 'Please try again'
    };

    function showResult(data, photo) {
        var tone = data.ok ? 'success' : (data.type === 'info' ? 'info' : 'error');
        var clockOut = data.action === 'clock_out';
        result.className = 'fk-result is-' + tone;
        $('resultFace').hidden = !data.ok;
        $('resultIcon').hidden = !!data.ok;
        $('resultIcon').textContent = tone === 'info' ? 'i' : '!';
        if (data.ok && photo) $('resultPhoto').src = photo;
        $('resultTitle').textContent = data.ok
            ? (clockOut ? 'Goodbye, ' : 'Welcome, ') + (data.name || '')
            : (tone === 'info' ? 'Already recorded' : (TITLES[data.code] || 'Not recorded'));
        $('resultText').textContent = data.ok
            ? (clockOut ? 'You have clocked out.' : 'You have clocked in.')
            : (data.message || 'Face not recognized! Please try again.');
        $('resultMeta').textContent = data.ok
            ? [data.time, clockOut ? (data.hours && data.hours + ' worked') : data.shift].filter(Boolean).join(' · ')
            : '';
        result.hidden = false;

        var ms = RESULT_MS[tone];
        var bar = $('resultBar');
        bar.style.animation = 'none';
        void bar.offsetWidth; // restart the countdown bar
        bar.style.animation = 'fk-countdown ' + ms + 'ms linear forwards';
        scope.cancel(resultTimer);
        resultTimer = scope.later(hideResult, ms);
    }

    function hideResult() {
        scope.cancel(resultTimer);
        if (result.hidden) return;
        result.hidden = true;
        busy = false;
        snapLabel.textContent = 'Clock In / Clock Out';
        snap.classList.remove('is-busy');
        refreshButton();
    }
    scope.listen(result, 'click', hideResult);

    // ---------------------------------------------------------------- Python service status
    var statusTimer = null;

    function checkService() {
        scope.cancel(statusTimer);
        return fetch(cfg.endpoint + '?action=status', { signal:scope.signal,
            method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' }
        }).then(function (res) { return res.json(); }).then(function (data) {
            service = data.service || 'off';
            // There is no other kiosk: when the service is off, HR enters the attendance (Time & Attendance → Manual entry).
            // The Super Admin turns it on or off on Settings → System Health.
            var admin = ' An administrator can turn it on in Settings → System Health.';
            if (service === 'not_set_up') {
                facesReady = false;
                setChip('Face recognition not set up', 'off');
                setBanner('⚠️ Face recognition is not set up: ' + escapeHtml(data.message)
                    + ' Ask HR to enter your attendance.', 'off');
            } else if (service === 'disabled') {
                facesReady = false;
                setChip('Face recognition off', 'off');
                setBanner('⚠️ Face recognition is turned off. Ask HR to enter your attendance.' + admin, 'off');
                statusTimer = scope.later(checkService, 15000);
            } else if (service === 'off') {
                facesReady = false;
                setChip('Face recognition starting…', 'wait');
                setBanner('⏳ Face recognition is starting or not responding. Try again in a minute, '
                    + 'or ask HR to enter your attendance.' + admin, 'off');
                statusTimer = scope.later(checkService, 8000);
            } else {
                var faces = data.faces || {};
                facesReady = faces.enrolled > 0;
                var problems = (faces.problems || []).length
                    ? 'Photos that cannot be used: ' + faces.problems.map(escapeHtml).join('; ') + '.' : '';
                if (faces.running || faces.pending > 0) {
                    setChip('Preparing staff faces…', 'wait');
                    setBanner('⏳ Reading staff reference photos (' + faces.pending + ' left)… ' + problems, 'wait');
                    statusTimer = scope.later(checkService, 3000);
                } else if (!facesReady) {
                    setChip('No staff faces', 'off');
                    setBanner('⚠️ No staff faces are ready. Add reference photos in User Management. ' + problems, 'off');
                    statusTimer = scope.later(checkService, 15000);
                } else {
                    setChip('Ready · ' + faces.enrolled + ' staff', 'ok');
                    setBanner(problems, 'wait');
                    statusTimer = scope.later(checkService, 60000); // keeps new or changed photos in step
                }
            }
            refreshButton();
        }).catch(function () {
            service = 'off';
            facesReady = false;
            setChip('Server not reachable', 'off');
            setBanner('⚠️ Cannot reach the server.', 'off');
            statusTimer = scope.later(checkService, 8000);
            refreshButton();
        });
    }

    // ---------------------------------------------------------------- location (same check as clockin.php)
    function denyAccess(reason) {
        if (scope.signal.aborted) return;
        onDenied(reason || 'Clocking in works only inside the allowed office area. Move closer, turn on location, and try again.');
        speak('Access denied. Location check required.');
    }

    function requestLocation() {
        if (!navigator.geolocation) {
            setBanner('⚠️ This browser cannot share its location, which clocking in needs.', 'off');
            return;
        }
        navigator.geolocation.getCurrentPosition(function (position) {
            if(scope.signal.aborted)return;
            var form = new FormData();
            form.append('lat', position.coords.latitude);
            form.append('lng', position.coords.longitude);
            form.append('accuracy', position.coords.accuracy); // the server refuses a position that could be anywhere
            fetchWeather(position.coords.latitude, position.coords.longitude);
            fetch(cfg.geo, { signal:scope.signal, method: 'POST', body: form, credentials: 'same-origin' }).then(function (res) {
                if (!res.ok) {
                    return res.json().catch(function () { return {}; }).then(function (data) { denyAccess(data.message); });
                }
                void checkService(); // now allowed to keep the staff faces in step
            }).catch(function () { console.warn('Location check completed'); });
        }, function () {
            denyAccess('Location permission is required to clock in. Allow access in your browser and try again.');
        }, { enableHighAccuracy: true, timeout: 10000 });
    }

    // ---------------------------------------------------------------- weather (same as clockin.php)
    var WEATHER = {
        0: 'Clear sky', 1: 'Mainly clear', 2: 'Partly cloudy', 3: 'Overcast', 45: 'Fog', 48: 'Rime fog',
        51: 'Light drizzle', 53: 'Moderate drizzle', 55: 'Dense drizzle', 56: 'Freezing drizzle', 57: 'Dense freezing drizzle',
        61: 'Slight rain', 63: 'Moderate rain', 65: 'Heavy rain', 66: 'Freezing rain', 67: 'Heavy freezing rain',
        71: 'Slight snow', 73: 'Moderate snow', 75: 'Heavy snow', 77: 'Snow grains', 80: 'Slight rain showers',
        81: 'Moderate rain showers', 82: 'Violent rain showers', 85: 'Slight snow showers', 86: 'Heavy snow showers',
        95: 'Thunderstorm', 96: 'Thunderstorm with hail', 99: 'Thunderstorm with heavy hail'
    };

    function fetchWeather(lat, lng) {
        var url = 'https://api.open-meteo.com/v1/forecast?latitude=' + encodeURIComponent(lat) + '&longitude=' + encodeURIComponent(lng)
            + '&current=temperature_2m,weather_code,wind_speed_10m&timezone=auto';
        fetch(url,{signal:scope.signal}).then(function (res) { return res.json(); }).then(function (data) {
            if (!data || !data.current) throw new Error('No weather data');
            $('weatherTemp').textContent = Math.round(data.current.temperature_2m) + '°C';
            $('weatherDesc').textContent = (WEATHER[data.current.weather_code] || 'Weather unavailable')
                + ' · Wind ' + Math.round(data.current.wind_speed_10m) + ' km/h';
        }).catch(function () {
            $('weatherTemp').textContent = 'Weather unavailable';
            $('weatherDesc').textContent = '';
        });
    }

    // ---------------------------------------------------------------- live check
    // How closed the eyes are, 0 (wide open) to 1 (shut): MediaPipe's eyeBlinkLeft/eyeBlinkRight scores.
    function eyesShut(blendshapes) {
        var total = 0;
        var count = 0;
        (blendshapes && blendshapes.categories || []).forEach(function (c) {
            if (c.categoryName === 'eyeBlinkLeft' || c.categoryName === 'eyeBlinkRight') { total += c.score; count++; }
        });
        return count ? total / count : null;
    }

    // This person's usual open-eye score: the 30th percentile of recent frames (blinks are the high ones).
    function openEyeScore(values) {
        if (values.length < 8) return null;
        var sorted = values.slice().sort(function (a, b) { return a - b; });
        return sorted[Math.floor(sorted.length * 0.3)];
    }

    // Where the nose tip sits between the two sides of the face: 0.5 when looking straight at the camera.
    function noseRatio(points) {
        var left = points[234].x;
        var right = points[454].x;
        return (points[1].x - left) / ((right - left) || 1);
    }

    function faceWidth(points) {
        var min = 1;
        var max = 0;
        points.forEach(function (p) { if (p.x < min) min = p.x; if (p.x > max) max = p.x; });
        return max - min;
    }

    function frame() { return work.toDataURL('image/jpeg', 0.9); }

    function expire(now) {
        ['main', 'blink', 'move'].forEach(function (key) {
            if (live[key] && now - live[key].at > KEEP_MS) live[key] = null;
        });
        if (!live.main) live.move = null; // a turn only counts against the main frame it was measured from
    }

    function ready() {
        return !!(live.main && live.blink && live.move);
    }

    function refreshSteps() {
        var done = { face: !!live.main, blink: !!live.blink, move: !!live.move };
        var next = !done.face ? 'face' : !done.blink ? 'blink' : !done.move ? 'move' : null;
        Object.keys(steps).forEach(function (key) {
            steps[key].classList.toggle('is-done', done[key]);
            steps[key].classList.toggle('is-next', key === next);
        });
        return next;
    }

    function refreshButton() {
        var on = ready() && !busy && service === 'on' && facesReady;
        snap.disabled = !on;
        hint.textContent = busy ? 'Checking your face…'
            : on ? 'All set. Press the button or Enter.'
            : service === 'disabled' ? 'Face recognition is turned off. Ask HR to enter your attendance.'
            : service === 'off' || service === 'not_set_up' ? 'Face recognition is not ready yet.'
            : 'The button turns green when the three steps are done.';
    }

    function draw(faces) {
        var ctx = overlay.getContext('2d');
        ctx.clearRect(0, 0, overlay.width, overlay.height);
        if (!faces.length || !overlay.width || !vision) return;
        painter = painter || new vision.DrawingUtils(ctx);
        var shapes = vision.FaceLandmarker;
        faces.forEach(function (points) {
            painter.drawConnectors(points, shapes.FACE_LANDMARKS_LEFT_EYE, { color: 'rgba(232,121,249,.9)', lineWidth: 1.5 });
            painter.drawConnectors(points, shapes.FACE_LANDMARKS_RIGHT_EYE, { color: 'rgba(232,121,249,.9)', lineWidth: 1.5 });
            painter.drawConnectors(points, shapes.FACE_LANDMARKS_LIPS, { color: 'rgba(165,180,252,.7)', lineWidth: 1 });
        });
    }

    function look(result, now) {
        var faces = result.faceLandmarks || [];
        if (!faces.length) {
            if (now - live.lastFace > 1500) live = fresh(); // the person walked away: start over
            return ['Step in front of the camera', 'wait', 'idle'];
        }
        if (faces.length > 1) return ['Only one person at a time, please', 'bad', 'problem'];

        var points = faces[0];
        live.lastFace = now;
        if (faceWidth(points) < MIN_FACE) return ['Please come a little closer', 'warn', 'problem'];

        var shut = eyesShut((result.faceBlendshapes || [])[0]);
        if (shut === null) return ['Hold still for a moment…', 'wait', 'face'];
        var nose = noseRatio(points);
        var open = openEyeScore(live.shut);
        if (!live.dip) {
            live.shut.push(shut);
            if (live.shut.length > 45) live.shut.shift();
        }
        if (DEBUG) {
            debugEl.hidden = false;
            debugEl.textContent = 'eyes closed ' + Math.round(shut * 100) + '% (open level ' + (open === null ? '…' : Math.round(open * 100) + '%')
                + ', blink needs ' + (open === null ? '…' : Math.round(Math.max(CLOSED_MIN, open + CLOSED_RISE) * 100) + '%')
                + ') · nose ' + nose.toFixed(2) + (live.main ? ' (turn ' + Math.abs(nose - live.main.nose).toFixed(2) + ' of ' + TURN + ')' : '');
        }
        if (open === null) return ['Hold still for a moment…', 'wait', 'face'];

        // Blink: the eyes close well past the person's own open level, then open again. Keep the most closed frame.
        if (shut >= Math.max(CLOSED_MIN, open + CLOSED_RISE)) {
            if (!live.dip) live.dip = { at: now, high: shut, frame: frame() };
            else if (shut > live.dip.high) { live.dip.high = shut; live.dip.frame = frame(); }
            if (now - live.dip.at > BLINK_LONGEST) live.dip = null;
        } else if (live.dip && shut <= open + OPEN_RISE) {
            if (now - live.dip.at <= BLINK_LONGEST) live.blink = { at: now, frame: live.dip.frame };
            live.dip = null;
        }

        var eyesOpen = shut <= open + OPEN_RISE;
        // Main frame: eyes open, looking straight. Refreshed until the head turn is caught, then kept.
        if (eyesOpen && Math.abs(nose - 0.5) < FRONTAL && !live.move && (!live.main || now - live.main.at > 600)) {
            live.main = { at: now, nose: nose, frame: frame() };
        }
        // Head turn: the nose moved sideways from where it was in the main frame. Keep the biggest turn.
        if (live.main && eyesOpen) {
            var turn = Math.abs(nose - live.main.nose);
            if (turn >= TURN && (!live.move || turn > live.move.turn)) live.move = { at: now, turn: turn, frame: frame() };
        }
        return null;
    }

    function tick() {
        if (busy || !landmarker || video.readyState < 2 || !video.videoWidth) {
            scope.later(tick, 150);
            return;
        }
        var width = WORK_WIDTH;
        var height = Math.round(WORK_WIDTH * video.videoHeight / video.videoWidth);
        if (work.width !== width || work.height !== height) { work.width = width; work.height = height; }
        if (overlay.width !== video.videoWidth) { overlay.width = video.videoWidth; overlay.height = video.videoHeight; }
        // The frame is drawn first and the face is measured on that same picture, so the kept frame is exactly
        // the one that was measured (a blink frame really has the eyes closed).
        workCtx.drawImage(video, 0, 0, width, height);
        lastStamp = Math.max(lastStamp + 1, Math.round(performance.now()));

        try {
            var found = landmarker.detectForVideo(work, lastStamp);
            var now = performance.now();
            draw(found.faceLandmarks || []);
            expire(now);
            var problem = look(found, now);
            var next = refreshSteps();
            if (problem) {
                setStatus(problem[0], problem[1]);
                setCamera(problem[2]);
            } else if (next) {
                setStatus({ face: 'Look straight at the camera', blink: 'Now blink once', move: 'Turn your head a little to the side' }[next], 'wait');
                setCamera('face');
            } else if (service !== 'on' || !facesReady) {
                setStatus('Live face found, but the face service is not ready', 'warn');
                setCamera('problem');
            } else {
                setStatus('✓ Ready. Press Clock In / Clock Out', 'ok');
                setCamera('ready');
            }
            refreshButton();
        } catch (error) {
            console.warn('Face check failed', error);
        }
        scope.later(tick, 15);
    }

    // ---------------------------------------------------------------- clock in / out
    scope.listen(snap, 'click', function () {
        if (!ready() || busy) return;
        busy = true;
        snap.disabled = true;
        snap.classList.add('is-busy');
        snapLabel.innerHTML = '<span class="fk-spinner" aria-hidden="true"></span> Checking…';
        hint.textContent = 'Checking your face…';
        setStatus('Checking your face…', 'wait');
        var frames = { main: live.main.frame, blink: live.blink.frame, move: live.move.frame };

        void fetch(cfg.endpoint + '?action=verify', { signal:scope.signal,
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({ frames: frames })
        }).then(function (res) {
            return res.json().catch(function () {
                return { ok: false, type: 'error', message: 'Unexpected answer from the server (HTTP ' + res.status + ').' };
            }).then(function (data) {
                if (res.status === 503) { service = 'off'; void checkService(); }
                if (res.status === 403 && data.code === 'location') requestLocation();
                return data;
            });
        }).catch(function () {
            return { ok: false, type: 'error', message: 'Network error. Please try again.' };
        }).then(function (data) {
            live = fresh(); // the next person (or the next try) starts from step 1
            refreshSteps();
            showResult(data, frames.main);
            speak(data.speech || data.message);
        });
    });

    scope.listen(document, 'keydown', function (event) {
        if (event.key === 'Escape') { hideResult(); return; }
        var target = event.target;
        if (event.key !== 'Enter' || (target && target.closest && target.closest('a, input, textarea, [data-theme-toggle], #fullscreenBtn'))) return;
        if (!result.hidden) { event.preventDefault(); hideResult(); return; }
        if (!snap.disabled && target !== snap) { event.preventDefault(); snap.click(); }
    });

    // ---------------------------------------------------------------- kiosk helpers
    $('fullscreenBtn').addEventListener('click', function () {
        if (document.fullscreenElement) void document.exitFullscreen();
        else if (document.documentElement.requestFullscreen) document.documentElement.requestFullscreen().catch(function () {});
    });

    // Keeps the screen from going to sleep while the page is open (where the browser supports it).
    function keepAwake() {
        if (navigator.wakeLock && document.visibilityState === 'visible') navigator.wakeLock.request('screen').then(handle=>{if(scope.signal.aborted)void handle.release();else lock=handle}).catch(function () {});
    }
    scope.listen(document, 'visibilitychange', keepAwake);

    // ---------------------------------------------------------------- start
    function startCamera() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            return Promise.reject(new Error('no camera API'));
        }
        return navigator.mediaDevices.getUserMedia({ video: { width: { ideal: 1280 }, height: { ideal: 720 }, facingMode: 'user' } })
            .then(function (stream) { if(scope.signal.aborted){stream.getTracks().forEach(track=>track.stop());return;} video.srcObject = stream; });
    }

    scope.listen(video, 'playing', function () {
        if (landmarker) placeholder.hidden = true;
        else placeholderText.textContent = 'Loading face model…';
    });

    function createLandmarker(files, delegate) {
        return vision.FaceLandmarker.createFromOptions(files, {
            baseOptions: { modelAssetPath: cfg.model, delegate: delegate },
            runningMode: 'VIDEO',
            numFaces: 2,                 // to notice a second person, not to follow them
            outputFaceBlendshapes: true  // the eyeBlinkLeft / eyeBlinkRight scores
        });
    }

    function init() {
        setStatus('Loading face model…', 'wait');
        // The camera starts at once; the face model loads meanwhile and the face loop waits for it.
        startCamera().then(tick).catch(function () {
            placeholder.hidden = false;
            placeholder.classList.add('is-error');
            placeholderText.textContent = '📷 Camera not available. Allow camera access for this site, then reload the page.';
            setStatus('Camera not available', 'bad');
        });
        var slow = scope.later(function () {
            if (!landmarker) {
                var text = cfg.local ? 'Loading face model…'
                    : 'Loading face model from the internet (the first time can take a few minutes on a slow connection)…';
                placeholderText.textContent = text;
                setStatus(text, 'wait');
            }
        }, 6000);
        import(/* @vite-ignore */ cfg.bundle).then(function (module) {
            vision = module;
            return vision.FilesetResolver.forVisionTasks(cfg.wasm);
        }).then(function (files) {
            // The graphics chip is fastest; some computers cannot use it from the browser, so fall back to the CPU.
            return createLandmarker(files, 'GPU').catch(function () { return createLandmarker(files, 'CPU'); });
        }).then(function (created) {
            scope.cancel(slow);
            if(scope.signal.aborted){created.close();return;} landmarker = created;
            if (video.readyState >= 2) placeholder.hidden = true;
            setStatus('Step in front of the camera', 'wait');
        }).catch(function (error) {
            scope.cancel(slow);
            console.error(error);
            placeholder.classList.add('is-error');
            placeholderText.textContent = 'The face model could not load. Check the internet connection, or ask an administrator to turn on face recognition once (Settings → System Health) so this computer keeps its own copy.';
            setStatus('Face model could not load', 'bad');
        });
    }

    refreshSteps();
    void checkService();
    requestLocation();
    // The server accepts a location for 15 minutes; a kiosk that stays open checks again every 10.
    scope.repeat(requestLocation, 10 * 60 * 1000);
    keepAwake();
    init();

    return ()=>{
        scope.dispose();
        video.srcObject?.getTracks().forEach(track=>track.stop());
        video.srcObject=null;
        landmarker?.close();
        lock?.release();
    };
}
