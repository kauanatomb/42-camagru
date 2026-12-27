<?php
class EditingController 
{
    private const OVERLAY_DIRECTORY = __DIR__ . '/../../public/images/overlays';

    public function show(): void 
    {
        $user = $this->currentUser();

        if ($user === null) {
            header('Location: /login');
            return;
        }

        View::render('edit', ['title' => 'Create', 'overlays' => $this->overlayCatalog()]);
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

        $overlays = $this->overlayCatalog();
        $overlayId = $_POST['overlay'] ?? null;

        if (!is_string($overlayId) || !isset($overlays[$overlayId])) {
            $this->json(422, ['error' => 'Choose a valid overlay.']);
            return;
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

        $public = __DIR__ . '/../../public';
        $overlay = imagecreatefrompng(self::OVERLAY_DIRECTORY . '/' . $overlays[$overlayId]);
        if ($overlay === false) {
            $this->json(500, ['error' => 'The selected overlay could not be loaded.']);
            return;
        }

        [$width, $height] = $size;
        $scale = min($width / imagesx($overlay), $height / imagesy($overlay));
        $overlayWidth = max(1, (int) round(imagesx($overlay) * $scale));
        $overlayHeight = max(1, (int) round(imagesy($overlay) * $scale));

        imagealphablending($photo, true);
        if (!imagecopyresampled(
            $photo, $overlay,
            intdiv($width - $overlayWidth, 2), intdiv($height - $overlayHeight, 2),
            0, 0, $overlayWidth, $overlayHeight, imagesx($overlay), imagesy($overlay)
        )) {
            $this->json(500, ['error' => 'The photo could not be composed.']);
            return;
        }
            
        $filename = bin2hex(random_bytes(16)) . '.png';
        $path = $public . '/uploads/' . $filename;
        
        if (!imagepng($photo, $path) || !is_file($path) || filesize($path) === 0) {
            if (is_file($path)) {
                unlink($path);
            }
            $this->json(500, ['error' => 'The photo file could not be saved.']);
            return;
        }

        try {
            $stmt = Database::get()->prepare(
                'INSERT INTO images (user_id, filename) VALUES (:user_id, :filename)'
            );
            $stmt->execute(['user_id' => $user['id'], 'filename' => $filename]);
        } catch (PDOException $error) {
            unlink($path);
            error_log($error->getMessage());
            $this->json(500, ['error' => 'The photo could not be saved to the gallery.']);
            return;
        }

        $this->json(201, ['url' => '/uploads/' . $filename]);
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