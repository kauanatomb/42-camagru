const overlayOptions = document.getElementById('overlay-options');
const captureButton = document.getElementById('capture-button');
const captureActions = document.getElementById('capture-actions');
const photoActions = document.getElementById('photo-actions');
const retakeButton = document.getElementById('retake-button');
const saveButton = document.getElementById('save-button');
const photoUpload = document.getElementById('photo-upload');
const camera = document.getElementById('camera');
const cameraStatus = document.getElementById('camera-status');
const capturedPhoto = document.getElementById('captured-photo');
const photoPreview = document.getElementById('photo-preview');
const overlayPreview = document.getElementById('overlay-preview');
const overlayHelp = document.getElementById('overlay-help');
const overlayFraction = Number(photoPreview.dataset.overlayFraction);
const csrfField = photoActions.parentElement.querySelector('input[name="csrf_token"]');
const savedPhotos = document.getElementById('saved-photos');
const photosEmpty = document.getElementById('photos-empty');
const photosStatus = document.getElementById('photos-status');

let cameraReady = false;
let cameraStream = null;
let saving = false;
let loadingPhoto = false;
let cameraRequest = 0;
let position = null;
let drag = null;

function getSelectedOverlay() {
    return overlayOptions.querySelector('input[name="overlay"]:checked:not([value=""])');
}

function updateButtons() {
    captureButton.disabled = loadingPhoto || !cameraReady || getSelectedOverlay() === null;
    saveButton.disabled = saving || loadingPhoto || photoPreview.hidden
        || getSelectedOverlay() === null || position === null;
    retakeButton.disabled = saving || loadingPhoto;
    photoUpload.disabled = saving || loadingPhoto;
    overlayOptions.disabled = saving || loadingPhoto;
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
        cameraStatus.textContent = 'Select an overlay before saving your photo.';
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
    if (saving || loadingPhoto || position === null || drag !== null || event.button !== 0) {
        return;
    }

    overlayPreview.focus();
    overlayPreview.setPointerCapture(event.pointerId);
    drag = { id: event.pointerId, x: event.clientX, y: event.clientY };
});

overlayPreview.addEventListener('pointermove', function (event) {
    if (saving || loadingPhoto || drag === null || drag.id !== event.pointerId || position === null) {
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
    if (!saving && !loadingPhoto && position !== null
        && event.key.startsWith('Arrow') && offsets[event.key]) {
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
    if (!loadingPhoto) {
        cameraStatus.textContent = 'Your camera is ready. Select an overlay before taking a photo.';
    }
    updateButtons();
});

function stopCamera() {
    cameraRequest++;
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
    const request = ++cameraRequest;
    cameraStatus.textContent = 'Starting your camera...';
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        cameraStatus.textContent =
            'Camera access is unavailable. Upload a photo, or use localhost or HTTPS with a supported browser.';
        return;
    }

    try {
        const stream = await navigator.mediaDevices.getUserMedia({
            video: true,
            audio: false,
        });

        if (request !== cameraRequest) {
            stream.getTracks().forEach(function (track) {
                track.stop();
            });
            return;
        }
        cameraStream = stream;
        camera.srcObject = cameraStream;
        await camera.play();
    } catch (error) {
        if (request !== cameraRequest) {
            return;
        }
        stopCamera();

        cameraStatus.textContent = error.name === 'NotAllowedError'
            ? 'Camera permission was denied. Upload a photo, or allow access to use the webcam.'
            : 'Could not start the camera. Upload a photo, or check that the camera is connected and not in use.';

        console.error('Camera startup failed:', error);
    }
}

function showPhoto(source, width, height) {
    const context = capturedPhoto.getContext('2d');
    if (context === null) {
        throw new Error('Your browser could not create the photo preview.');
    }

    const scale = Math.min(1, 640 / width, 640 / height);
    capturedPhoto.width = Math.max(1, Math.round(width * scale));
    capturedPhoto.height = Math.max(1, Math.round(height * scale));

    context.fillStyle = '#fff';
    context.fillRect(0, 0, capturedPhoto.width, capturedPhoto.height);
    context.drawImage(source, 0, 0, capturedPhoto.width, capturedPhoto.height);

    stopCamera();
    camera.hidden = true;
    photoPreview.hidden = false;
    captureActions.hidden = true;
    photoActions.hidden = false;
    selectPreviewOverlay();
    retakeButton.focus();
}

captureButton.addEventListener('click', function () {
    if (loadingPhoto || saving) {
        return;
    }
    if (!cameraReady) {
        cameraStatus.textContent = 'Wait for the camera to be ready.';
        return;
    }
    if (getSelectedOverlay() === null) {
        cameraStatus.textContent = 'Select an overlay before taking a photo.';
        return;
    }

    try {
        showPhoto(camera, camera.videoWidth, camera.videoHeight);
    } catch (error) {
        cameraStatus.textContent = error.message;
    }
});

photoUpload.addEventListener('change', async function () {
    const file = photoUpload.files[0];
    if (!file || saving || loadingPhoto) {
        return;
    }

    loadingPhoto = true;
    updateButtons();
    cameraStatus.textContent = 'Loading your photo...';
    let url = null;
    try {
        if (file.size === 0 || file.size > 2 * 1024 * 1024) {
            throw new Error('Choose a photo no larger than 2 MB.');
        }

        const header = new Uint8Array(await file.slice(0, 8).arrayBuffer());
        const jpeg = header[0] === 0xff && header[1] === 0xd8 && header[2] === 0xff;
        const png = [137, 80, 78, 71, 13, 10, 26, 10].every(function (byte, index) {
            return header[index] === byte;
        });
        if (!jpeg && !png) {
            throw new Error('Choose a valid JPEG or PNG photo.');
        }

        url = URL.createObjectURL(file);
        const image = new Image();
        await new Promise(function (resolve, reject) {
            image.onload = resolve;
            image.onerror = function () {
                reject(new Error('The photo could not be decoded. Choose a valid JPEG or PNG.'));
            };
            image.src = url;
        });
        if (!image.naturalWidth || !image.naturalHeight) {
            throw new Error('The photo has invalid dimensions.');
        }

        showPhoto(image, image.naturalWidth, image.naturalHeight);
    } catch (error) {
        cameraStatus.textContent = error.message;
    } finally {
        if (url !== null) {
            URL.revokeObjectURL(url);
        }
        photoUpload.value = '';
        loadingPhoto = false;
        updateButtons();
    }
});

retakeButton.addEventListener('click', function () {
    if (saving || loadingPhoto) {
        return;
    }

    camera.hidden = false;
    photoPreview.hidden = true;
    captureActions.hidden = false;
    photoActions.hidden = true;
    selectPreviewOverlay();
    startCamera();
});

function addSavedPhoto(id, url) {
    const item = document.createElement('li');
    item.className = 'saved-photo';
    const link = document.createElement('a');
    link.href = url;
    const image = document.createElement('img');
    image.src = url;
    image.alt = `Saved photo ${id}`;
    image.loading = 'lazy';
    link.append(image);

    const form = document.createElement('form');
    form.action = '/edit/delete';
    form.method = 'post';
    const token = csrfField.cloneNode();
    const imageId = document.createElement('input');
    imageId.type = 'hidden';
    imageId.name = 'image_id';
    imageId.value = String(id);
    const button = document.createElement('button');
    button.type = 'submit';
    button.className = 'home-button';
    button.textContent = 'Delete';
    button.setAttribute('aria-label', `Delete photo ${id}`);
    form.append(token, imageId, button);
    item.append(link, form);
    savedPhotos.prepend(item);
    photosEmpty.hidden = true;
}

async function photoRequest(url, data) {
    const response = await fetch(url, { method: 'POST', body: data });
    if (!(response.headers.get('Content-Type') || '').includes('application/json')) {
        throw new Error('Unexpected server response (' + response.status + '). Reload the page and try again.');
    }
    const result = await response.json();
    if (!response.ok) {
        throw new Error(result.error || 'The photo request failed.');
    }
    return result;
}

savedPhotos.addEventListener('submit', async function (event) {
    event.preventDefault();
    const form = event.target;
    const button = form.querySelector('button');
    if (button.disabled) {
        return;
    }

    button.disabled = true;
    photosStatus.textContent = 'Deleting your photo...';
    try {
        await photoRequest(form.action, new FormData(form));
        form.closest('li').remove();
        photosEmpty.hidden = savedPhotos.children.length !== 0;
        photosStatus.textContent = 'Photo deleted.';
    } catch (error) {
        photosStatus.textContent = error.message;
    } finally {
        button.disabled = false;
    }
});

saveButton.addEventListener('click', async function () {
    const overlay = getSelectedOverlay();
    const placement = position === null ? null : { x: position.x, y: position.y };
    if (saving || loadingPhoto || photoPreview.hidden) {
        return;
    }
    if (overlay === null || placement === null) {
        cameraStatus.textContent = overlay === null
            ? 'Select an overlay before saving your photo.'
            : 'Wait for the selected overlay to load before saving.';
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
        data.append('overlay', overlay.value);
        data.append('overlay_x', String(placement.x));
        data.append('overlay_y', String(placement.y));
        data.append('csrf_token', csrfField.value);

        const result = await photoRequest('/edit', data);
        addSavedPhoto(result.id, result.url);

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