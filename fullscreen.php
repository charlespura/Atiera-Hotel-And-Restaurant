<!-- fullscreen.php -->


<style>
#fullscreenToggle {
    background: none;
    border: none;
    cursor: pointer;
    padding: 8px;
    border-radius: 8px;
    transition: background 0.3s ease;
    position: fixed;
    top: 10px;
    right: 10px;
    z-index: 9999;
}
#fullscreenToggle:hover {
    background: rgba(0, 0, 0, 0.1);
}
#fullscreenToggle svg {
    width: 24px;
    height: 24px;
}
</style>

<button id="fullscreenToggle" title="Toggle Fullscreen">
    <!-- Expand Icon -->
    <svg id="expandIcon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
         stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M4 8V4h4M4 4l5 5m11-1V4h-4m4 0l-5 5M4 16v4h4m-4 0l5-5m11 5l-5-5m5 5v-4h-4"/>
    </svg>

    <!-- Collapse Icon -->
    <svg id="collapseIcon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
         stroke="currentColor" style="display:none;">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M8 3H5a2 2 0 00-2 2v3m0 0l4-4m-4 4h3m13 11h3a2 2 0 002-2v-3m0 0l-4 4m4-4h-3M3 16v3a2 2 0 002 2h3m0 0l-4-4m4 4v-3"/>
    </svg>
</button>

<script>
// Handle Fullscreen Toggle
document.addEventListener('DOMContentLoaded', () => {
    const btn = document.getElementById('fullscreenToggle');
    const expandIcon = document.getElementById('expandIcon');
    const collapseIcon = document.getElementById('collapseIcon');

    btn.addEventListener('click', () => {
        if (!document.fullscreenElement) {
            document.documentElement.requestFullscreen().then(() => {
                updateFullscreenSession('on');
            }).catch(err => console.error(err));
        } else {
            document.exitFullscreen().then(() => {
                updateFullscreenSession('off');
            }).catch(err => console.error(err));
        }
    });

    document.addEventListener('fullscreenchange', () => {
        const isFullscreen = !!document.fullscreenElement;
        expandIcon.style.display = isFullscreen ? 'none' : 'inline';
        collapseIcon.style.display = isFullscreen ? 'inline' : 'none';
    });

    // Auto-enter fullscreen if session says it's on
    const fullscreenStatus = "<?php echo isset($_SESSION['fullscreen']) ? $_SESSION['fullscreen'] : 'off'; ?>";
    if (fullscreenStatus === 'on' && !document.fullscreenElement) {
        document.documentElement.requestFullscreen().catch(err => console.error(err));
    }

    // Update PHP session via AJAX
    function updateFullscreenSession(status) {
        fetch('fullscreen_session.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'status=' + status
        });
    }
});
</script>
