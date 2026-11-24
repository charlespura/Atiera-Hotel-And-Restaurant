<?php
// CCTV Monitoring Page for Tapo TC70
// Login, session timeout, active-user check and the RBAC page gate (Admins only).
require_once __DIR__ . '/../../bootstrap/app.php';

// Configuration
$camera_ip = '192.168.1.230'; // Replace with actual IP
require_once __DIR__ . '/../../app/Support/env.php';
$rtsp_username = hr3_env('CCTV_RTSP_USERNAME', '');
$rtsp_password = hr3_env('CCTV_RTSP_PASSWORD', '');
$stream_quality = 'stream2'; // or 'stream2' for lower quality

// Construct RTSP URL with authentication
$rtsp_url = "rtsp://{$rtsp_username}:{$rtsp_password}@{$camera_ip}:554/{$stream_quality}";

// Function to check if stream is accessible
function checkStreamAccess($url) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_NOBODY, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $httpCode < 400;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CCTV Monitoring - Tapo TC70</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
        }
        
        .header {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
        
        .header h1 {
            color: #333;
            margin-bottom: 10px;
        }
        
        .header .status {
            display: inline-block;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: bold;
        }
        
        .status.online {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .status.offline {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .video-container {
            background: #000;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
            margin-bottom: 20px;
            position: relative;
            padding-top: 56.25%; /* 16:9 Aspect Ratio */
        }
        
        .video-container video {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .video-container .placeholder {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #1a1a1a;
            color: white;
            font-size: 18px;
        }
        
        .controls {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }
        
        .control-btn {
            padding: 12px 24px;
            border: none;
            border-radius: 5px;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            transition: all 0.3s ease;
            background: #f0f0f0;
            color: #333;
        }
        
        .control-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
        
        .control-btn.primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        .control-btn.danger {
            background: #dc3545;
            color: white;
        }
        
        .info-panel {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-top: 20px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
        
        .info-panel h3 {
            color: #333;
            margin-bottom: 15px;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
        }
        
        .info-item {
            padding: 10px;
            background: #f8f9fa;
            border-radius: 5px;
            border-left: 4px solid #667eea;
        }
        
        .info-item strong {
            display: block;
            color: #666;
            font-size: 12px;
            margin-bottom: 5px;
        }
        
        .info-item span {
            color: #333;
            font-size: 14px;
            word-break: break-all;
        }
        
        .snapshot-btn {
            background: #28a745;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
            margin-top: 10px;
        }
        
        .snapshot-btn:hover {
            background: #218838;
        }
        
        .loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid #f3f3f3;
            border-top: 3px solid #667eea;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
    </style>
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Tapo TC70 CCTV Monitoring</h1>
            <?php
            $stream_accessible = checkStreamAccess($rtsp_url);
            $status_class = $stream_accessible ? 'online' : 'offline';
            $status_text = $stream_accessible ? '● Camera Online' : '● Camera Offline';
            ?>
            <div class="status <?php echo $status_class; ?>">
                <?php echo $status_text; ?>
            </div>
        </div>
        
        <div class="video-container">
            <?php if($stream_accessible): ?>
                <!-- Using HLS.js for better compatibility -->
                <video id="videoPlayer" controls autoplay muted></video>
                <script src="https://cdn.jsdelivr.net/npm/hls.js@latest"></script>
                <script>
                    document.addEventListener('DOMContentLoaded', function() {
                        var video = document.getElementById('videoPlayer');
                        
                        // You'll need to set up an FFmpeg conversion script
                        // This creates an HLS stream from RTSP
                        var hlsUrl = 'hls/stream.m3u8'; // Generated by FFmpeg
                        
                        if (Hls.isSupported()) {
                            var hls = new Hls();
                            hls.loadSource(hlsUrl);
                            hls.attachMedia(video);
                            hls.on(Hls.Events.MANIFEST_PARSED, function() {
                                video.play();
                            });
                        } else if (video.canPlayType('application/vnd.apple.mpegurl')) {
                            video.src = hlsUrl;
                            video.addEventListener('loadedmetadata', function() {
                                video.play();
                            });
                        }
                    });
                </script>
            <?php else: ?>
                <div class="placeholder">
                    <div>
                        <h2>Camera Offline</h2>
                        <p>Unable to connect to RTSP stream</p>
                        <p style="font-size: 14px; margin-top: 10px;">Check camera IP and credentials</p>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="controls">
            <button class="control-btn primary" onclick="takeSnapshot()">📸 Take Snapshot</button>
            <button class="control-btn" onclick="toggleFullscreen()">🖥️ Fullscreen</button>
            <button class="control-btn" onclick="toggleAudio()">🔊 Toggle Audio</button>
            <button class="control-btn" onclick="refreshStream()">🔄 Refresh Stream</button>
            <button class="control-btn danger" onclick="toggleRecording()">⏺️ Record</button>
        </div>
        
        <div class="info-panel">
            <h3>Camera Information</h3>
            <div class="info-grid">
                <div class="info-item">
                    <strong>Camera Model</strong>
                    <span>Tapo TC70</span>
                </div>
                <div class="info-item">
                    <strong>IP Address</strong>
                    <span><?php echo htmlspecialchars($camera_ip); ?></span>
                </div>
                <div class="info-item">
                    <strong>RTSP URL</strong>
                    <span>rtsp://[username]:[password]@<?php echo htmlspecialchars($camera_ip); ?>/<?php echo $stream_quality; ?></span>
                </div>
                <div class="info-item">
                    <strong>Stream Quality</strong>
                    <span><?php echo $stream_quality === 'stream1' ? 'High (1080P)' : 'Low (360P)'; ?></span>
                </div>
                <div class="info-item">
                    <strong>RTSP Port</strong>
                    <span>554</span>
                </div>
                <div class="info-item">
                    <strong>Username</strong>
                    <span><?php echo htmlspecialchars($rtsp_username); ?></span>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        function takeSnapshot() {
            const video = document.getElementById('videoPlayer');
            const canvas = document.createElement('canvas');
            canvas.width = video.videoWidth;
            canvas.height = video.videoHeight;
            canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
            
            // Create download link
            const link = document.createElement('a');
            link.download = `snapshot-${new Date().toISOString()}.png`;
            link.href = canvas.toDataURL('image/png');
            link.click();
        }
        
        function toggleFullscreen() {
            const container = document.querySelector('.video-container');
            if (!document.fullscreenElement) {
                container.requestFullscreen();
            } else {
                document.exitFullscreen();
            }
        }
        
        function toggleAudio() {
            const video = document.getElementById('videoPlayer');
            video.muted = !video.muted;
        }
        
        function refreshStream() {
            const video = document.getElementById('videoPlayer');
            const currentSrc = video.src;
            video.src = '';
            video.src = currentSrc;
            video.load();
        }
        
        function toggleRecording() {
            alert('Recording feature requires server-side implementation with FFmpeg');
            // Implement recording logic here
        }
        
        // Auto-reconnect if stream fails
        const video = document.getElementById('videoPlayer');
        if (video) {
            video.addEventListener('error', function() {
                setTimeout(refreshStream, 5000);
            });
        }
    </script>
</body>
</html>