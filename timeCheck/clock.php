<?php
session_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Clock In / Clock Out</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="src/output.css">
    <link rel="icon" type="image/png" href="../picture/logo2.png" />
    <script src="https://cdn.jsdelivr.net/npm/face-api.js@0.22.2/dist/face-api.min.js"></script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
        }
        .card { transition: all 0.3s ease; box-shadow: 0 10px 25px -5px rgba(0,0,0,0.1); }
        .card:hover { transform: translateY(-5px); box-shadow: 0 20px 35px -5px rgba(0,0,0,0.15); }
        .btn { transition: all 0.2s ease; }
        .btn:disabled { background-color: #9ca3af !important; cursor: not-allowed; }
    </style>
</head>
<body class="flex flex-col items-center justify-center min-h-screen p-4">

    <!-- Clock -->
    <div class="bg-white/80 backdrop-blur-sm rounded-2xl p-6 mb-8 w-full max-w-md text-center shadow-lg">
        <div id="clock" class="text-6xl font-bold text-gray-800 mb-2"></div>
        <div id="date" class="text-2xl text-gray-600"></div>
    </div>

    <!-- Main Card -->
    <div class="card bg-white p-8 rounded-2xl w-full max-w-md text-center">
        <div class="mb-6 flex justify-center">
            <div class="w-24 h-24 rounded-full bg-blue-100 flex items-center justify-center p-4 shadow-inner">
                <img src="../picture/logo2.png" alt="Company Logo" class="w-full h-full object-contain">
            </div>
        </div>

        <h2 class="text-2xl font-bold mb-2 text-gray-800">Facial Recognition Attendance</h2>
        <p class="text-gray-600 mb-6">Position your face in the frame and wait for liveness check</p>

        <!-- Flash Message -->
        <?php if (isset($_SESSION['flash_message'])): ?>
            <div id="flashMessage" class="mb-6 p-4 rounded-lg 
                <?php echo (strpos($_SESSION['flash_message'], 'success') !== false) 
                    ? 'bg-green-100 text-green-700 border border-green-200' 
                    : 'bg-red-100 text-red-700 border border-red-200'; ?>">
                <?php echo $_SESSION['flash_message']; ?>
            </div>
            <?php unset($_SESSION['flash_message']); ?>
        <?php endif; ?>

        <!-- Webcam -->
        <div class="relative mb-4 mx-auto w-80 h-60 rounded-xl overflow-hidden border-4 border-white shadow-lg">
            <video id="video" width="320" height="240" autoplay muted playsinline class="w-full h-full object-cover rounded-xl"></video>
            <canvas id="overlay" class="absolute top-0 left-0 w-full h-full"></canvas>
        </div>
        <p id="status" class="mb-4 text-yellow-500 font-semibold">Loading models...</p>
        <canvas id="canvas" width="320" height="240" style="display:none;"></canvas>

        <!-- Attendance Form -->
        <form id="attendanceForm" action="verify.php" method="POST">
            <input type="hidden" name="current" id="current">
            <button type="button" id="snap"
                class="btn bg-blue-600 hover:bg-blue-700 text-white font-semibold px-8 py-3 rounded-lg shadow-md transition disabled:opacity-50"
                disabled>
                Clock In / Clock Out
            </button>
        </form>

        <div class="mt-6 text-sm text-gray-500">
            Ensure good lighting and face the camera directly
        </div>
    </div>

<script>
// ========== Clock ==========
function updateClock() {
    const now = new Date();
    const timeString = now.toLocaleTimeString();
    const dateString = now.toLocaleDateString(undefined, { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
    document.getElementById('clock').textContent = timeString;
    document.getElementById('date').textContent = dateString;
}
setInterval(updateClock, 1000); updateClock();

// ========== Face Detection ==========
const video = document.getElementById("video");
const overlay = document.getElementById("overlay");
const statusEl = document.getElementById("status");
const snap = document.getElementById("snap");
const input = document.getElementById("current");
const form = document.getElementById("attendanceForm");

async function startCamera() {
    try {
        const stream = await navigator.mediaDevices.getUserMedia({ video: {} });
        video.srcObject = stream;
    } catch (err) {
        statusEl.textContent = "❌ Camera not accessible";
        statusEl.className = "text-red-500 font-bold";
    }
}

async function init() {
    await faceapi.nets.tinyFaceDetector.loadFromUri("./models");
    await faceapi.nets.faceLandmark68Net.loadFromUri("./models");
    await startCamera();

    video.addEventListener("play", () => {
        overlay.width = video.videoWidth;
        overlay.height = video.videoHeight;

        const options = new faceapi.TinyFaceDetectorOptions({ inputSize: 416, scoreThreshold: 0.3 });
        let lastBlinkTime = Date.now();
        let lastNose = null;
        let movementScore = 0;

        setInterval(async () => {
            const result = await faceapi.detectSingleFace(video, options).withFaceLandmarks();
            const ctx = overlay.getContext("2d");
            ctx.clearRect(0, 0, overlay.width, overlay.height);

            if (result) {
                const resized = faceapi.resizeResults(result, { width: video.videoWidth, height: video.videoHeight });
                faceapi.draw.drawDetections(overlay, [resized]);
                faceapi.draw.drawFaceLandmarks(overlay, [resized]);

                const lm = resized.landmarks;
                const leftEye = lm.getLeftEye();
                const rightEye = lm.getRightEye();
                const nose = lm.getNose()[3];

                if (isBlinking(leftEye) || isBlinking(rightEye)) lastBlinkTime = Date.now();
                if (lastNose) {
                    const dist = euclideanDistance(nose, lastNose);
                    if (dist > 2) movementScore += dist;
                }
                lastNose = nose;

                const secondsSinceBlink = (Date.now() - lastBlinkTime) / 1000;
                if (secondsSinceBlink > 8) {
                    statusEl.textContent = "⚠️ Spoof detected — no blink";
                    statusEl.className = "text-red-500 font-bold";
                    snap.disabled = true;
                } else if (movementScore < 10) {
                    statusEl.textContent = "⚠️ Spoof detected — no head movement";
                    statusEl.className = "text-red-500 font-bold";
                    snap.disabled = true;
                } else {
                    statusEl.textContent = "✅ Live face detected. You may clock in/out.";
                    statusEl.className = "text-green-600 font-bold";
                    snap.disabled = false;
                }
            } else {
                statusEl.textContent = "❌ No face detected";
                statusEl.className = "text-red-500 font-bold";
                snap.disabled = true;
            }
        }, 400);
    });
}

// Helpers
function euclideanDistance(p1, p2) {
    return Math.hypot(p1.x - p2.x, p1.y - p2.y);
}
function isBlinking(eye) {
    const vertical1 = euclideanDistance(eye[1], eye[5]);
    const vertical2 = euclideanDistance(eye[2], eye[4]);
    const horizontal = euclideanDistance(eye[0], eye[3]);
    const EAR = (vertical1 + vertical2) / (2.0 * horizontal);
    return EAR < 0.25;
}

init();

// ========== Capture & Submit ==========
snap.addEventListener("click", () => {
    const canvas = document.getElementById("canvas");
    canvas.getContext("2d").drawImage(video, 0, 0, canvas.width, canvas.height);
    input.value = canvas.toDataURL("image/jpeg");
    form.submit();
});
</script>
</body>
</html>
