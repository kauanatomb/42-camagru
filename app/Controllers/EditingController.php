<?php
class EditingController 
{
    private const OVERLAY_DIRECTORY = __DIR__ . '/../../public/images/overlays';
    private const OVERLAY_FRACTION = 0.45;

    public function show(): void 
    {
        $user = $this->currentUser();

        if ($user === null) {
            header('Location: /login');
            return;
        }

        View::render('edit', [
            'title' => 'Create',
            'overlays' => $this->overlayCatalog(),
            'overlayFraction' => self::OVERLAY_FRACTION,
            'images' => Image::findByUser((int) $user['id']),
        ]);
    }

    public function create(): void 
    {
        $user = $this->currentUser();
        if ($user === null) {
            $this->json(401, ['error' => 'Log in to save a photo.']);
            return;
        }

        $token = $_POST['csrf_token'] ?? null;
        if (!is_string($token) || !Csrf::verify($token)) {
            $this->json(403, ['error' => 'Invalid request. Reload the page and try again.']);
            return;
        }

        $overlayId = $_POST['overlay'] ?? null;
        $overlayFile = null;
        if ($overlayId !== null) {
            $overlays = $this->overlayCatalog();
            if (!is_string($overlayId) || !isset($overlays[$overlayId])) {
                $this->json(422, ['error' => 'Choose a valid overlay.']);
                return;
            }
            $overlayFile = $overlays[$overlayId];
        }

        $upload = $_FILES['photo'] ?? [];
        $tmp = $upload['tmp_name'] ?? null;

        if (($upload['error'] ?? null) !== UPLOAD_ERR_OK
            || !is_string($tmp) || !is_uploaded_file($tmp)
            || ($upload['size'] ?? 0) > 2 * 1024 * 1024) {
                $this->json(422, ['error' => 'Send a photo no larger than 2MB.']);
                return;
            }
        
        $size = @getimagesize($tmp);
        if ($size === false || $size[2] !== IMAGETYPE_JPEG
            || $size[0] < 1 || $size[0] > 640 || $size[1] < 1 || $size[1] > 640) {
                $this->json(422, ['error' => 'Send a JPEG no larger than 640 by 640 pixels.']);
                return;
            }
        
        $photo = @imagecreatefromjpeg($tmp);
        if ($photo === false) {
            $this->json(422, ['error' => 'The photo could not be decoded.']);
            return;
        }

        if ($overlayFile !== null && !$this->applyOverlay($photo, $overlayFile)) {
            return;
        }

        $filename = bin2hex(random_bytes(16)) . '.png';
        $path = __DIR__ . '/../../public/uploads/' . $filename;

        if (!imagepng($photo, $path) || !is_file($path) || filesize($path) === 0) {
            if (is_file($path)) {
                unlink($path);
            }
            $this->json(500, ['error' => 'The photo file could not be saved.']);
            return;
        }

        try {
            $id = Image::create((int) $user['id'], $filename);
        } catch (PDOException $error) {
            unlink($path);
            error_log($error->getMessage());
            $this->json(500, ['error' => 'The photo could not be saved to the gallery.']);
            return;
        }

        $this->json(201, ['id' => $id, 'url' => '/uploads/' . $filename]);
    }

    public function delete(): void
    {
        $user = $this->currentUser();
        if ($user === null) {
            $this->json(401, ['error' => 'Log in to delete a photo.']);
            return;
        }

        $token = $_POST['csrf_token'] ?? null;
        if (!is_string($token) || !Csrf::verify($token)) {
            $this->json(403, ['error' => 'Invalid request. Reload the page and try again.']);
            return;
        }

        $value = $_POST['image_id'] ?? null;
        $id = is_string($value)
            ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        if ($id === false) {
            $this->json(422, ['error' => 'Choose a valid photo.']);
            return;
        }

        $pdo = Database::get();
        try {
            $pdo->beginTransaction();
            $image = Image::findOwned($id, (int) $user['id']);
            if ($image === null) {
                $pdo->rollBack();
                $this->json(404, ['error' => 'Photo not found.']);
                return;
            }

            if (preg_match('/\A[a-f0-9]{32}\.png\z/', $image['filename']) !== 1) {
                $pdo->rollBack();
                error_log('Invalid stored filename for image ' . $id);
                $this->json(500, ['error' => 'The photo file could not be deleted.']);
                return;
            }

            $path = __DIR__ . '/../../public/uploads/' . $image['filename'];
            if (!Image::deleteOwned($id, (int) $user['id'])) {
                $pdo->rollBack();
                $this->json(404, ['error' => 'Photo not found.']);
                return;
            }

            if (file_exists($path) || is_link($path)) {
                if (!is_file($path) || is_link($path) || !@unlink($path)) {
                    $pdo->rollBack();
                    error_log('Could not delete photo file for image ' . $id);
                    $this->json(500, ['error' => 'The photo file could not be deleted.']);
                    return;
                }
            } else {
                error_log('Photo file was already missing for image ' . $id);
            }
            $pdo->commit();
        } catch (PDOException $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($error->getMessage());
            $this->json(500, ['error' => 'The photo could not be deleted.']);
            return;
        }

        $this->json(200, ['id' => $id]);
    }

    private function applyOverlay(GdImage $photo, string $overlayFile): bool
    {
        $overlay = imagecreatefrompng(self::OVERLAY_DIRECTORY . '/' . $overlayFile);
        if ($overlay === false) {
            $this->json(500, ['error' => 'The selected overlay could not be loaded.']);
            return false;
        }

        $width = imagesx($photo);
        $height = imagesy($photo);
        $scale = self::OVERLAY_FRACTION * min($width / imagesx($overlay), $height / imagesy($overlay));
        $overlayWidth = max(1, (int) round(imagesx($overlay) * $scale));
        $overlayHeight = max(1, (int) round(imagesy($overlay) * $scale));

        $x = filter_input(INPUT_POST, 'overlay_x', FILTER_VALIDATE_FLOAT);
        $y = filter_input(INPUT_POST, 'overlay_y', FILTER_VALIDATE_FLOAT);
        if (!is_float($x) || !is_float($y) || $x < 0 || $x > 1 || $y < 0 || $y > 1) {
            $this->json(422, ['error' => 'Choose a valid overlay position.']);
            return false;
        }

        $left = (int) round($x * $width);
        $top = (int) round($y * $height);
        if ($left + $overlayWidth > $width || $top + $overlayHeight > $height) {
            $this->json(422, ['error' => 'Keep the overlay inside the photo.']);
            return false;
        }

        imagealphablending($photo, true);
        if (!imagecopyresampled(
            $photo, $overlay,
            $left, $top,
            0, 0, $overlayWidth, $overlayHeight, imagesx($overlay), imagesy($overlay)
        )) {
            $this->json(500, ['error' => 'The photo could not be composed.']);
            return false;
        }

        return true;
    }

    private function overlayCatalog(): array
    {
        $files = glob(self::OVERLAY_DIRECTORY . '/*.png');
        if ($files === false) {
            error_log('Could not read the bundled overlay catalog.');
            return [];
        }

        $overlays = [];
        foreach ($files as $file) {
            if (is_file($file) && !is_link($file)) {
                $overlays[pathinfo($file, PATHINFO_FILENAME)] = basename($file);
            }
        }

        return $overlays;
    }

    private function currentUser(): ?array 
    {
        $userId = $_SESSION['user_id'] ?? null;
        return is_int($userId) ? User::findById($userId) : null;
    }

    private function json(int $status, array $data): void 
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($data, JSON_THROW_ON_ERROR);
    }
}