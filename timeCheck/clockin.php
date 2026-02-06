<?php
session_start();




/*
|--------------------------------------------------------------------------
| IP Restriction: Only allow IPs starting with 175.176
|--------------------------------------------------------------------------
*/

// // Allowed IP prefix
// $allowed_prefix = '175.176';

// // Detect visitor IP (works behind proxies)
// $client_ip = $_SERVER['REMOTE_ADDR'] ?? '';
// if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
//     $client_ip = $_SERVER['HTTP_CF_CONNECTING_IP'];
// } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
//     $parts = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
//     $client_ip = trim($parts[0]);
// }

// // Check if visitor IP starts with allowed prefix
// if (strpos($client_ip, $allowed_prefix) !== 0) {
//     header('HTTP/1.1 403 Forbidden');
//     echo "<h2>Access denied.</h2>";
//     echo "<p>This page can only be accessed from an allowed IP range.</p>";
//     echo "<p>Your detected IP: <strong>$client_ip</strong></p>";
//     exit;
// }

// ✅ Allowed: continue normal page logic
// echo "Welcome! Your IP is allowed.";


?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Clock In / Clock Out</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.2/dist/tailwind.min.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="/public_html/src/output.css">
    
    <script src="https://cdn.jsdelivr.net/npm/face-api.js"></script>
    <link rel="icon" type="image/png" href="../picture/logo2.png" />
    <script src="https://cdn.jsdelivr.net/npm/face-api.js@0.22.2/dist/face-api.min.js"></script>

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
        }

        .card { transition: all 0.3s ease; box-shadow: 0 10px 25px -5px rgba(0,0,0,0.1); }
        .card:hover { transform: translateY(-5px); box-shadow: 0 20px 35px -5px rgba(0,0,0,0.15); }

        .btn { transition: all 0.2s ease; position: relative; overflow: hidden; }
        .btn:disabled { background-color: #9ca3af !important; cursor: not-allowed; }

        .btn:after {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 5px;
            height: 5px;
            background: rgba(255, 255, 255, 0.5);
            opacity: 0;
            border-radius: 100%;
            transform: scale(1, 1) translate(-50%);
            transform-origin: 50% 50%;
        }

        .btn:focus:not(:active)::after { animation: ripple 1s ease-out; }
        @keyframes ripple {
            0% { transform: scale(0, 0); opacity: 1; }
            20% { transform: scale(25, 25); opacity: 1; }
            100% { opacity: 0; transform: scale(40, 40); }
        }

        .fade-in { animation: fadeIn 0.5s ease-in; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }

        .pulse { animation: pulse 2s infinite; }
        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(59, 130, 246, 0.4); }
            70% { box-shadow: 0 0 0 10px rgba(59, 130, 246, 0); }
            100% { box-shadow: 0 0 0 0 rgba(59, 130, 246, 0); }
        }

        .flash-message { transition: opacity 0.5s ease-out; }
    </style>
</head>

<body class="bg-gray-100 m-0 h-screen overflow-hidden flex items-center justify-center">

<!-- Main Container -->
<div class="flex flex-col items-center justify-center w-full h-full p-4">

    <!-- Main Card -->
    <div class="bg-white rounded-2xl w-full h-full max-w-5xl max-h-[95vh] text-center shadow-xl flex flex-col items-center overflow-hidden">

        <!-- Logo -->
        <div class="mb-2 mt-2 flex justify-center">
            <div class="w-24 h-24 rounded-full bg-blue-100 flex items-center justify-center p-4 shadow-inner">
                <img src="../picture/logo2.png" alt="Company Logo" class="w-full h-full object-contain">
            </div>
        </div>

        <!-- Clock -->
        <div class="bg-white/80 backdrop-blur-sm rounded-2xl p-2 mb-2 w-11/12 shadow-lg">
            <div id="clock" class="text-4xl md:text-5xl font-bold text-gray-800 mb-1"></div>
            <div id="date" class="text-lg md:text-xl text-gray-600"></div>
        </div>

        <h2 class="text-xl md:text-2xl font-bold mb-1 text-gray-800">Facial Recognition Attendance</h2>
        <p class="text-gray-600 mb-2">Position your face in the frame and wait for liveness check</p>

       <?php if (isset($_SESSION['flash_message'])): ?>
    <div id="flashMessage" class="mb-2 p-2 rounded-lg flash-message
        <?php echo ($_SESSION['flash_type'] ?? 'error') === 'success'
            ? 'bg-green-100 text-green-700 border border-green-200'
            : 'bg-red-100 text-red-700 border border-red-200'; ?>">
        <?php echo $_SESSION['flash_message']; ?>
    </div>
    <?php
        unset($_SESSION['flash_message']);
        unset($_SESSION['flash_type']);
    ?>
<?php endif; ?>


        <!-- Webcam (Taller) -->
        <div class="relative w-90 h-[80vh] rounded-xl overflow-hidden border-4 border-white shadow-lg pulse mb-2">
            <video id="video" autoplay muted playsinline class="w-full h-full object-cover rounded-xl"></video>
            <canvas id="overlay" class="absolute top-0 left-0 w-full h-full"></canvas>
            <div class="absolute inset-0 border-2 border-blue-400 rounded-xl m-2 pointer-events-none"></div>
        </div>

        <p id="status" class="mb-1 text-yellow-500 font-semibold">Loading models...</p>
        <canvas id="canvas" width="640" height="480" style="display:none;"></canvas>

        <!-- Attendance Form -->
        <form id="attendanceForm" action="verify.php" method="POST" class="w-full flex justify-center mb-2">
            <input type="hidden" name="current" id="current">
            <button type="button" id="snap"
                class="btn bg-blue-600 hover:bg-blue-700 text-white font-semibold px-6 py-2 rounded-lg shadow-md transition disabled:opacity-50"
                disabled>
                Clock In / Clock Out
            </button>
        </form>

        <div class="text-sm text-gray-500 mb-2">
            Ensure good lighting and face the camera directly
        </div>

    </div>
</div>




<script>
// ========== Clock ==========
function updateClock() {
    const now = new Date();
    const hours = now.getHours().toString().padStart(2, '0');
    const minutes = now.getMinutes().toString().padStart(2, '0');
    const seconds = now.getSeconds().toString().padStart(2, '0');
    const timeString = `${hours}:${minutes}:${seconds}`;

    const days = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
    const months = ['January','February','March','April','May','June','July','August','September','October','November','December'];
    const day = days[now.getDay()];
    const date = now.getDate();
    const month = months[now.getMonth()];
    const year = now.getFullYear();
    const suffix = (date===1||date===21||date===31)?'st':(date===2||date===22)?'nd':(date===3||date===23)?'rd':'th';
    const dateString = `${day}, ${month} ${date}${suffix}, ${year}`;

    document.getElementById('clock').textContent = timeString;
    document.getElementById('date').textContent = dateString;
}
setInterval(updateClock, 1000); updateClock();

// ========== Face Detection & Liveness ==========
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
        let movementHistory = [];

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

                // Blink detection
                if (isBlinking(leftEye) || isBlinking(rightEye)) lastBlinkTime = Date.now();

                // Head movement
                if (lastNose) {
                    const dist = euclideanDistance(nose, lastNose);
                    movementHistory.push(dist);
                    if (movementHistory.length > 10) movementHistory.shift();
                    movementScore = movementHistory.reduce((a,b) => a+b, 0);
                }
                lastNose = nose;

                const secondsSinceBlink = (Date.now() - lastBlinkTime) / 1000;

                if (secondsSinceBlink <= 2 && movementScore >= 5) { // smooth threshold
                    statusEl.textContent = "✅ Live face detected. You may clock in/out.";
                    statusEl.className = "text-green-600 font-bold";
                    snap.disabled = false;
                    snap.classList.remove('bg-gray-600','cursor-not-allowed');
                    snap.classList.add('bg-green-600','cursor-pointer');
                } else if (secondsSinceBlink > 3) {
                    statusEl.textContent = "⚠️ Spoof detected — no blink";
                    statusEl.className = "text-red-500 font-bold";
                    snap.disabled = true;
                    snap.classList.add('bg-gray-600','cursor-not-allowed');
                    snap.classList.remove('bg-green-600','cursor-pointer');
                } else if (movementScore < 5) {
                    statusEl.textContent = "⚠️ Spoof detected — no head movement";
                    statusEl.className = "text-red-500 font-bold";
                    snap.disabled = true;
                    snap.classList.add('bg-gray-600','cursor-not-allowed');
                    snap.classList.remove('bg-green-600','cursor-pointer');
                }
            } else {
                statusEl.textContent = "❌ No face detected";
                statusEl.className = "text-red-500 font-bold";
                snap.disabled = true;
                snap.classList.add('bg-gray-600','cursor-not-allowed');
                snap.classList.remove('bg-green-600','cursor-pointer');
            }
        }, 400);
    });
}

init();

// ========== Capture & Submit ==========
snap.addEventListener("click", () => {
    snap.disabled = true;
    snap.textContent = 'Processing...';
    const canvas = document.getElementById("canvas");
    canvas.getContext("2d").drawImage(video, 0, 0, canvas.width, canvas.height);
    input.value = canvas.toDataURL("image/jpeg");
    form.submit();
});

// ========== Flash Message Auto Hide ==========
document.addEventListener("DOMContentLoaded", () => {
    const flash = document.getElementById("flashMessage");
    if (flash) {
        setTimeout(() => { flash.style.opacity = "0"; }, 5000);
        setTimeout(() => { flash.remove(); }, 6000);
    }
});
</script>

<script>
function requestLocation() {
    if (!navigator.geolocation) {
        alert("Geolocation not supported");
        return;
    }

    navigator.geolocation.getCurrentPosition(
        position => {
            const formData = new FormData();
            formData.append('lat', position.coords.latitude);
            formData.append('lng', position.coords.longitude);

            fetch('geoLocation.php', {
                method: 'POST',
                body: formData
            })
            .then(res => {
                if (!res.ok) {
                    document.body.innerHTML = `
                        <div style="display:flex;align-items:center;justify-content:center;height:100vh;">
                            <h2>❌ Access denied. You are not in the office.</h2>
                        </div>`;
                }
            });
        },
        error => {
            alert("Location permission required to clock in.");
            location.reload();
        },
        {
            enableHighAccuracy: true,
            timeout: 10000
        }
    );
}

requestLocation();
</script>

</body>
</html>
