const overlayOptions = document.getElementById('overlay-options');
const captureButton = document.getElementById('capture-button');

overlayOptions.addEventListener('change', function () {
    const selectedOverlay = overlayOptions.querySelector(
        'input[name="overlay"]:checked'
    );

    captureButton.disabled = selectedOverlay === null;
});