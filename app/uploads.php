<?php
function handle_upload(array $file, string $destinationDir, array $allowedExtensions, array $allowedMimes, int $maxSizeBytes): array {
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['error' => 'Falha no upload.'];
    }
    if ($file['size'] > $maxSizeBytes) {
        return ['error' => 'Arquivo excede o tamanho permitido.'];
    }
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, $allowedExtensions, true)) {
        return ['error' => 'Extensão não permitida.'];
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if (!in_array($mime, $allowedMimes, true)) {
        return ['error' => 'Tipo de arquivo não permitido.'];
    }

    if (!is_dir($destinationDir)) {
        mkdir($destinationDir, 0755, true);
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extension;
    $destination = rtrim($destinationDir, '/') . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        return ['error' => 'Não foi possível salvar o arquivo.'];
    }

    return ['path' => $destination];
}
