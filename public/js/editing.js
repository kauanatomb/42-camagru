const overlayOptions = document.getElementById('overlay-options');
const captureButton = document.getElementById('capture-button');
const captureActions = document.getElementById('capture-actions');
const photoActions = document.getElementById('photo-actions');
const retakeButton = document.getElementById('retake-button');
const saveButton = document.getElementById('save-button');
const camera = document.getElementById('camera');
const cameraStatus = document.getElementById('camera-status');
const capturedPhoto = document.getElementById('captured-photo');
const photoPreview = document.getElementById('photo-preview');
const overlayPreview = document.getElementById('overlay-preview');
const overlayHelp = document.getElementById('overlay-help');
const overlayFraction = Number(photoPreview.dataset.overlayFraction);
const csrfField = photoActions.parentElement.querySelector('input[name="csrf_token"]');

let cameraReady = false;
let cameraStream = null;
let saving = false;
let position = null;
let drag = null;

function getSelectedOverlay() {
    return overlayOptions.querySelector('input[name="overlay"]:checked:not([value=""])');
}

function updateButtons() {
    captureButton.disabled = !cameraReady || getSelectedOverlay() === null;
    saveButton.disabled = saving || photoPreview.hidden
        || (getSelectedOverlay() !== null && position === null);
    retakeButton.disabled = saving;
}

function moveOverlay(x, y) {
    position.x = Math.max(0, Math.min(1 - position.width, x));
    position.y = Math.max(0, Math.min(1 - position.height, y));
    overlayPreview.style.left = `${position.x * 100}%`;
    overlayPreview.style.top = `${position.y * 100}%`;
}

function showOverlay() {
    if (photoPreview.hidden || getSelectedOverlay() === null || position !== null
        || !overlayPreview.complete || !overlayPreview.naturalWidth) {
        return;
    }

    const scale = overlayFraction * Math.min(
        capturedPhoto.width / overlayPreview.naturalWidth,
        capturedPhoto.height / overlayPreview.naturalHeight
    );
    const width = Math.max(1, Math.round(overlayPreview.naturalWidth * scale)) / capturedPhoto.width;
    const height = Math.max(1, Math.round(overlayPreview.naturalHeight * scale)) / capturedPhoto.height;
    position = { width, height };
    overlayPreview.style.width = `${width * 100}%`;
    overlayPreview.style.height = `${height * 100}%`;
    moveOverlay((1 - width) / 2, (1 - height) / 2);
    overlayPreview.hidden = false;
    overlayHelp.hidden = false;
    if (!saving) {
        cameraStatus.textContent = 'Adjust the overlay, then save your photo.';
    }
    updateButtons();
}

function selectPreviewOverlay() {
    position = null;
    drag = null;
    overlayPreview.hidden = true;
    overlayHelp.hidden = true;
    updateButtons();

    const selected = getSelectedOverlay();
    if (!photoPreview.hidden && selected !== null) {
        overlayPreview.src = selected.closest('label').querySelector('img').src;
        showOverlay();
    } else if (!photoPreview.hidden && !saving) {
        cameraStatus.textContent = 'Photo captured. Save it as-is or add an overlay.';
    }
}

overlayOptions.addEventListener('change', selectPreviewOverlay);
overlayPreview.addEventListener('load', showOverlay);
overlayPreview.addEventListener('error', function () {
    if (!photoPreview.hidden && getSelectedOverlay() !== null) {
        cameraStatus.textContent = 'Could not load the selected overlay. Try another one.';
    }
});

overlayPreview.addEventListener('pointerdown', function (event) {
    if (position === null || drag !== null || event.button !== 0) {
        return;
    }

    overlayPreview.focus();
    overlayPreview.setPointerCapture(event.pointerId);
    drag = { id: event.pointerId, x: event.clientX, y: event.clientY };
});

overlayPreview.addEventListener('pointermove', function (event) {
    if (drag === null || drag.id !== event.pointerId || position === null) {
        return;
    }

    const bounds = photoPreview.getBoundingClientRect();
    moveOverlay(
        position.x + (event.clientX - drag.x) / bounds.width,
        position.y + (event.clientY - drag.y) / bounds.height
    );
    drag.x = event.clientX;
    drag.y = event.clientY;
});

overlayPreview.addEventListener('lostpointercapture', function () {
    drag = null;
});

overlayPreview.addEventListener('keydown', function (event) {
    const offsets = {
        ArrowLeft: [-0.02, 0], ArrowRight: [0.02, 0],
        ArrowUp: [0, -0.02], ArrowDown: [0, 0.02],
    };
    if (position !== null && event.key.startsWith('Arrow') && offsets[event.key]) {
        event.preventDefault();
        const [dx, dy] = offsets[event.key];
        moveOverlay(position.x + dx, position.y + dy);
    }
});

camera.addEventListener('playing', function () {
    if (cameraStream === null) {
        return;
    }
    cameraReady = camera.videoWidth > 0 && camera.videoHeight > 0;
    cameraStatus.textContent = 'Your camera is ready. Select an overlay before taking a photo.';
    updateButtons();
});

function stopCamera() {
    if (cameraStream !== null) {
        cameraStream.getTracks().forEach(function (track) {
            track.stop();
        });
        cameraStream = null;
        camera.srcObject = null;
    }
    cameraReady = false;
    updateButtons();
}

async function startCamera() {
    cameraStatus.textContent = 'Starting your camera...';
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
        stopCamera();

        cameraStatus.textContent = error.name === 'NotAllowedError'
            ? 'Camera permission was denied. Allow access in your browser to use the webcam.'
            : 'Could not start the camera. Check that it is connected and not in use.';

        console.error('Camera startup failed:', error);
    }
}

captureButton.addEventListener('click', function () {
    if (!cameraReady) {
        cameraStatus.textContent = 'Wait for the camera to be ready.';
        return;
    }

    if (getSelectedOverlay() === null) {
        cameraStatus.textContent = 'Select an overlay before taking a photo.';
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

    stopCamera();
    camera.hidden = true;
    photoPreview.hidden = false;
    captureActions.hidden = true;
    photoActions.hidden = false;
    selectPreviewOverlay();
    retakeButton.focus();
});

retakeButton.addEventListener('click', function () {
    if (saving) {
        return;
    }

    camera.hidden = false;
    photoPreview.hidden = true;
    captureActions.hidden = false;
    photoActions.hidden = true;
    selectPreviewOverlay();
    startCamera();
});

saveButton.addEventListener('click', async function () {
    const overlay = getSelectedOverlay();
    const placement = position === null ? null : { x: position.x, y: position.y };
    if (saving || photoPreview.hidden || (overlay !== null && placement === null)) {
        return;
    }

    saving = true;
    updateButtons();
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
        if (overlay !== null && placement !== null) {
            data.append('overlay', overlay.value);
            data.append('overlay_x', String(placement.x));
            data.append('overlay_y', String(placement.y));
        }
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
        updateButtons();
    }
});

window.addEventListener('pagehide', stopCamera);
window.addEventListener('pageshow', function (event) {
    if (event.persisted && photoPreview.hidden) {
        startCamera();
    }
});

startCamera();