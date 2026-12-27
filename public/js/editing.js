const overlayOptions = document.getElementById('overlay-options');
const captureButton = document.getElementById('capture-button');
const camera = document.getElementById('camera');
const cameraStatus = document.getElementById('camera-status');
const capturedPhoto = document.getElementById('captured-photo');
const csrfField = document.querySelector('.editing-main input[name="csrf_token"]');

let cameraReady = false;
let cameraStream = null;
let saving = false;

function getSelectedOverlay() {
    return overlayOptions.querySelector('input[name="overlay"]:checked');
}

function updateCaptureButton() {
    captureButton.disabled = saving || !cameraReady || getSelectedOverlay() === null;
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

captureButton.addEventListener('click', async function () {
    const overlay = getSelectedOverlay();

    if (saving) {
        return;
    }

    if (!cameraReady || overlay === null) {
        cameraStatus.textContent = 'Wait for the camera and select an overlay.';
        return;
    }

    const context = capturedPhoto.getContext('2d');

    if (context === null) {
        cameraStatus.textContent = 'Your browser could not create the photo preview.';
        return;
    }

    const scale = Math.min(1, 640 / camera.videoWidth, 640 / camera.videoHeight);
    capturedPhoto.width = Math.max(1, Math.round(camera.videoWidth * scale));
    capturedPhoto.height = Math.max(1, Math.round(camera.videoHeight * scale));

    context.drawImage(
        camera,
        0,
        0,
        capturedPhoto.width,
        capturedPhoto.height
    );

    capturedPhoto.hidden = false;
    saving = true;
    updateCaptureButton();
    cameraStatus.textContent = 'Saving your photo...';

    try {
        if (csrfField === null || csrfField.value === '') {
            throw new Error('Missing request token. Reload the page and try again.');
        }

        const photo = await new Promise(function (resolve) {
            capturedPhoto.toBlob(resolve, 'image/jpeg', 0.9);
        });
        if (photo === null) {
            throw new Error('Could not encode the captured photo.');
        }

        const data = new FormData();
        data.append('photo', photo, 'capture.jpg');
        data.append('overlay', overlay.value);
        data.append('csrf_token', csrfField.value);

        const response = await fetch('/edit', { method: 'POST', body: data });
        if (!(response.headers.get('Content-Type') || '').includes('application/json')) {
            throw new Error('Could not save the photo. Unexpected server response (' + response.status + ').');
        }
        const result = await response.json();

        if (!response.ok) {
            throw new Error(result.error || 'Could not save the photo.');
        }

        cameraStatus.textContent = 'Photo saved.';
    } catch (error) {
        cameraStatus.textContent = error.message;
    } finally {
        saving = false;
        updateCaptureButton();
    }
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