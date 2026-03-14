<?php
/***************************************************
 * Secure 404 Page
 * - Shows only if triggered by Apache (REDIRECT_STATUS=404)
 * - Requires active session/login
 * - Includes inactivity timeout
 ***************************************************/

// --- START SESSION ---
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- SECURITY 1: Only show if Apache sent a real 404 ---
if (!isset($_SERVER['REDIRECT_STATUS']) || $_SERVER['REDIRECT_STATUS'] != 404) {
    // Direct access? Redirect to homepage
    header("Location: /");
    exit;
}

// --- SECURITY 2: Must be logged in ---
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php"); // login page
    exit;
}

// --- SECURITY 3: Inactivity timeout ---
$timeout = 900; // 15 minutes
if (isset($_SESSION['last_activity']) &&
    (time() - $_SESSION['last_activity']) > $timeout) {
    session_unset();
    session_destroy();
    header("Location: ../index.php?timeout=1");
    exit;
}
$_SESSION['last_activity'] = time(); // update activity

// --- Optional: user details ---
$roles          = $_SESSION['roles'] ?? 'Employee';
$loggedInUserId = $_SESSION['employee_id'] ?? null;
$loggedInUserName = $_SESSION['user_name'] ?? 'Guest';

// Optional: redirect if employee_id is missing
if (!$loggedInUserId) {
    header("Location: ../index.php");
    exit;
}

// --- Send correct 404 header ---
http_response_code(404);
?>
<?php include __DIR__ . '/../include/theme-sync.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>404: Lost in the Void</title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>
    <style>
        /* Base Styling and Inter Font */
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;700;900&display=swap');
        
        body {
            margin: 0;
            padding: 0;
            font-family: 'Inter', sans-serif;
            overflow: hidden;
            color: white;
            background-color: #0d0d1a; /* Dark background for the void effect */
        }

        /* Fullscreen Canvas */
        #three-canvas {
            display: block;
            position: absolute;
            top: 0;
            left: 0;
            width: 100vw;
            height: 100vh;
            z-index: 0;
        }

        /* Overlay UI Container */
        .overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100vw;
            height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            z-index: 10;
            background: rgba(0, 0, 0, 0.1); /* Slight overlay to make text pop */
            pointer-events: none; /* Allow mouse events to pass through to the canvas */
        }

        /* Text Styling */
        .error-code {
            font-size: clamp(60px, 15vw, 180px);
            font-weight: 900;
            color: #ff4b5c; /* Error red */
            text-shadow: 0 0 20px rgba(255, 75, 92, 0.5), 0 0 5px rgba(255, 75, 92, 0.8);
            letter-spacing: 10px;
            margin-bottom: 10px;
        }

        .message {
            font-size: clamp(18px, 4vw, 32px);
            font-weight: 700;
            margin-bottom: 40px;
            color: #ccc;
        }

        /* Button Styling */
        .btn-container {
            pointer-events: all; /* Re-enable pointer events for the button */
            margin-top: 20px;
        }

        .btn {
            display: inline-block;
            padding: 12px 30px;
            background: linear-gradient(135deg, #007bff, #0056b3);
            color: #fff;
            text-decoration: none;
            border: none;
            border-radius: 50px;
            font-size: 18px;
            font-weight: 700;
            box-shadow: 0 8px 15px rgba(0, 123, 255, 0.4);
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .btn:hover {
            background: linear-gradient(135deg, #0056b3, #003d80);
            box-shadow: 0 10px 20px rgba(0, 123, 255, 0.6);
            transform: translateY(-2px);
        }
    </style>
</head>
<body>
    <canvas id="three-canvas"></canvas>

    <div class="overlay">
        <div class="error-code">404</div>
        <div class="message">Lost in the Digital Void.</div>
        <div class="btn-container">
            <!-- Note: The anchor tag now points to a safe relative path -->
          <a href="/public_html/timesheet/dashboard.php" class="btn">Return to Safety</a>
        </div>
    </div>

    <script>
        const canvas = document.getElementById('three-canvas');
        
        // --- SCENE SETUP ---
        const scene = new THREE.Scene();
        const camera = new THREE.PerspectiveCamera(75, window.innerWidth / window.innerHeight, 0.1, 1000);
        const renderer = new THREE.WebGLRenderer({ canvas: canvas, antialias: true, alpha: true });
        
        renderer.setSize(window.innerWidth, window.innerHeight);
        renderer.setPixelRatio(window.devicePixelRatio);
        renderer.setClearColor(0x0d0d1a, 1);

        // --- CAMERA POSITION ---
        camera.position.z = 5;

        // --- LIGHTING ---
        const ambientLight = new THREE.AmbientLight(0x404040, 3); // soft white light
        scene.add(ambientLight);

        const pointLight = new THREE.PointLight(0xffffff, 50, 100);
        pointLight.position.set(5, 5, 5);
        scene.add(pointLight);

        // --- PARTICLE FIELD (The Void) ---
        const particleCount = 1000;
        const particlesGeometry = new THREE.BufferGeometry();
        const positions = new Float32Array(particleCount * 3);
        const velocities = new Float32Array(particleCount * 3);
        
        for (let i = 0; i < particleCount * 3; i += 3) {
            // Position randomly in a large cube
            positions[i] = (Math.random() - 0.5) * 50;  // x
            positions[i + 1] = (Math.random() - 0.5) * 50; // y
            positions[i + 2] = (Math.random() - 0.5) * 50; // z
            
            // Initial velocity
            velocities[i] = (Math.random() - 0.5) * 0.005;
            velocities[i + 1] = (Math.random() - 0.5) * 0.005;
            velocities[i + 2] = (Math.random() - 0.5) * 0.005;
        }

        particlesGeometry.setAttribute('position', new THREE.BufferAttribute(positions, 3));
        
        const particleMaterial = new THREE.PointsMaterial({
            color: 0xccbbaa,
            size: 0.05,
            sizeAttenuation: true
        });

        const particleMesh = new THREE.Points(particlesGeometry, particleMaterial);
        scene.add(particleMesh);


        // --- BROKEN OBJECT (The "404" Fragments) ---
        const fragments = new THREE.Group();
        const fragmentCount = 10;
        const fragmentGeometry = new THREE.BoxGeometry(0.5, 0.5, 0.5);
        
        for (let i = 0; i < fragmentCount; i++) {
            const material = new THREE.MeshStandardMaterial({
                color: new THREE.Color(Math.random(), Math.random(), Math.random()),
                metalness: 0.8,
                roughness: 0.2
            });
            const fragment = new THREE.Mesh(fragmentGeometry, material);
            
            fragment.position.set(
                (Math.random() - 0.5) * 2, 
                (Math.random() - 0.5) * 2, 
                (Math.random() - 0.5) * 2
            );
            
            fragment.rotation.set(
                Math.random() * Math.PI, 
                Math.random() * Math.PI, 
                Math.random() * Math.PI
            );

            fragment.userData.rotationSpeed = new THREE.Vector3(
                (Math.random() - 0.5) * 0.01,
                (Math.random() - 0.5) * 0.01,
                (Math.random() - 0.5) * 0.01
            );
            
            fragments.add(fragment);
        }
        scene.add(fragments);
        
        // --- MOUSE INTERACTION STATE ---
        let mouseX = 0;
        let mouseY = 0;

        document.addEventListener('mousemove', (event) => {
            mouseX = (event.clientX / window.innerWidth) * 2 - 1;
            mouseY = -(event.clientY / window.innerHeight) * 2 + 1;
        });


        // --- ANIMATION LOOP ---
        function animate() {
            requestAnimationFrame(animate);

            const time = Date.now() * 0.00005;
            const positions = particleMesh.geometry.attributes.position.array;
            
            // Particle Movement (Subtle floating)
            for (let i = 0; i < particleCount * 3; i += 3) {
                positions[i + 1] += Math.sin(time * 10 + i * 0.1) * 0.001; // Vertical sine wave movement
            }
            particleMesh.geometry.attributes.position.needsUpdate = true;
            particleMesh.rotation.y += 0.0005; // Rotate the whole field slowly
            
            // Fragments rotation and drift
            fragments.children.forEach(fragment => {
                fragment.rotation.x += fragment.userData.rotationSpeed.x;
                fragment.rotation.y += fragment.userData.rotationSpeed.y;
                fragment.rotation.z += fragment.userData.rotationSpeed.z;

                // Simple drift
                fragment.position.x += Math.sin(Date.now() * 0.0001 + fragment.position.x) * 0.0005;
                fragment.position.y += Math.cos(Date.now() * 0.0001 + fragment.position.y) * 0.0005;
            });
            
            // Camera/Object control via mouse (Lagging effect)
            camera.position.x += (mouseX * 0.5 - camera.position.x) * 0.05;
            camera.position.y += (mouseY * 0.5 - camera.position.y) * 0.05;
            camera.lookAt(scene.position);
            
            fragments.rotation.y += (mouseX * 0.5 - fragments.rotation.y) * 0.03;
            fragments.rotation.x += (mouseY * 0.5 - fragments.rotation.x) * 0.03;

            renderer.render(scene, camera);
        }

        // --- RESIZE HANDLING ---
        function onWindowResize() {
            camera.aspect = window.innerWidth / window.innerHeight;
            camera.updateProjectionMatrix();
            renderer.setSize(window.innerWidth, window.innerHeight);
        }

        window.addEventListener('resize', onWindowResize);
        
        // Start the animation loop
        window.onload = function () {
            animate();
        }
    </script>
</body>
</html>
