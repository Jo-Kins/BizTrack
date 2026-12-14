
<?php

/**
 * BizTrack Secure Image Upload Handler
 *
 * Supported formats: JPEG, PNG, WebP
 * Maximum file size: 3 MB
 * Images are stored separately for each user.
 *
 * Previous images are NOT deleted automatically.
 * They will only be deleted after a successful database update.
 */

require_once __DIR__ . '/auth.php';

if (!function_exists('upload_user_image')) {

    function upload_user_image(
        string $fieldName,
        string $imageType,
        ?string $oldImage = null
    ): array {

        $allowedTypes = [
            'profile_picture',
            'business_logo',
            'cover_image',
            'dashboard_background'
        ];

        if (!in_array($imageType, $allowedTypes, true)) {
            return [
                'success' => false,
                'message' => 'Invalid image category.'
            ];
        }

        if (!isset($_FILES[$fieldName])) {
            return [
                'success' => true,
                'path' => $oldImage
            ];
        }

        $file = $_FILES[$fieldName];

        if ($file['error'] === UPLOAD_ERR_NO_FILE) {
            return [
                'success' => true,
                'path' => $oldImage
            ];
        }

        if ($file['error'] !== UPLOAD_ERR_OK) {
            return [
                'success' => false,
                'message' => 'Image upload failed. Please try again.'
            ];
        }

        $maxSize = 3 * 1024 * 1024;

        if ($file['size'] > $maxSize) {
            return [
                'success' => false,
                'message' => 'Image must not exceed 3 MB.'
            ];
        }

        if (
            $file['size'] <= 0 ||
            !is_uploaded_file($file['tmp_name'])
        ) {
            return [
                'success' => false,
                'message' => 'Invalid uploaded file.'
            ];
        }

        // Validate the actual image.
        $imageInfo = @getimagesize($file['tmp_name']);

        if ($imageInfo === false) {
            return [
                'success' => false,
                'message' => 'Please upload a valid image.'
            ];
        }

        $mimeType = $imageInfo['mime'] ?? '';

        $allowedMimeTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp'
        ];

        if (!isset($allowedMimeTypes[$mimeType])) {
            return [
                'success' => false,
                'message' => 'Only JPEG, PNG and WebP images are allowed.'
            ];
        }

        // Confirm the user is logged in.
        $userId = current_user_id();

        if (!$userId) {
            return [
                'success' => false,
                'message' => 'Please log in before uploading an image.'
            ];
        }

        // Create a private folder for this user's images.
        $uploadDirectory = dirname(__DIR__)
            . DIRECTORY_SEPARATOR . 'uploads'
            . DIRECTORY_SEPARATOR . 'users'
            . DIRECTORY_SEPARATOR . $userId;

        if (
            !is_dir($uploadDirectory) &&
            !mkdir($uploadDirectory, 0755, true) &&
            !is_dir($uploadDirectory)
        ) {
            return [
                'success' => false,
                'message' => 'Could not create the image storage directory.'
            ];
        }

        // Generate a random filename.
        $filename = $imageType . '_'
            . bin2hex(random_bytes(16))
            . '.'
            . $allowedMimeTypes[$mimeType];

        $destination = $uploadDirectory
            . DIRECTORY_SEPARATOR . $filename;

        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            return [
                'success' => false,
                'message' => 'Could not save the uploaded image.'
            ];
        }

        // Store a relative path in the database.
        $relativePath = 'uploads/users/'
            . $userId . '/'
            . $filename;

        // The old image is deliberately preserved here.
        // It will be deleted separately after a successful database update.

        return [
            'success' => true,
            'path' => $relativePath
        ];
    }
}
