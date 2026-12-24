const overlayOptions = document.getElementById('overlay-options');
const captureButton = document.getElementById('capture-button');
const camera = document.getElementById('camera');
const cameraStatus = document.getElementById('camera-status');
const capturedPhoto = document.getElementById('captured-photo');

let cameraReady = false;
let cameraStream = null;

function updateCaptureButton() {
    const selectedOverlay = overlayOptions.querySelector(
        'input[name="overlay"]:checked'
    );

    captureButton.disabled = !cameraReady || selectedOverlay === null;
}

overlayOptions.addEventListener('change', updateCaptureButton);

camera.addEventListener('playing', function () {
    cameraReady = camera.videoWidth > 0 && camera.videoHeight > 0;
    cameraStatus.textContent = 'Choose an overlay, then capture your photo.';
    updateCaptureButton();
});

async function startCamera() {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        cameraStatus.textContent =
            'Camera access is unavailable. Use localhost or HTTPS with a supported browser.';
        return;
    }

    try {
        cameraStream = await navigator.mediaDevices.getUserMedia({
            video: true,
            audio: false,
        });

        camera.srcObject = cameraStream;
        await camera.play();
    } catch (error) {
        if (cameraStream !== null) {
            cameraStream.getTracks().forEach(function (track) {
                track.stop();
            });
        }

        cameraReady = false;
        updateCaptureButton();

        cameraStatus.textContent = error.name === 'NotAllowedError'
            ? 'Camera permission was denied. Allow access in your browser to use the webcam.'
            : 'Could not start the camera. Check that it is connected and not in use.';

        console.error('Camera startup failed:', error);
    }
}

captureButton.addEventListener('click', function () {
    updateCaptureButton();

    if (captureButton.disabled) {
        cameraStatus.textContent = 'Wait for the camera and select an overlay.';
        return;
    }

    const context = capturedPhoto.getContext('2d');

    if (context === null) {
        cameraStatus.textContent = 'Your browser could not create the photo preview.';
        return;
    }

    capturedPhoto.width = Math.min(camera.videoWidth, 640);
    capturedPhoto.height = Math.round(
        capturedPhoto.width * camera.videoHeight / camera.videoWidth
    );

    context.drawImage(
        camera,
        0,
        0,
        capturedPhoto.width,
        capturedPhoto.height
    );

    capturedPhoto.hidden = false;
    cameraStatus.textContent = 'Photo captured below. It has not been saved yet.';
});

window.addEventListener('pagehide', function () {
    if (cameraStream !== null) {
        cameraStream.getTracks().forEach(function (track) {
            track.stop();
        });
    }

    cameraReady = false;
    updateCaptureButton();
});

startCamera();