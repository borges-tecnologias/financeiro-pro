<?php
use Google\Client;
use Google\Service\Drive;

// ADICIONADO: O parâmetro $mimeType
function upload_to_google_drive($content, $file_id_to_update, $mimeType = 'application/octet-stream') {
    try {
        $client = new Client();
        // Credencial em arquivo .php (não pode ser baixada pela web); JSON só como fallback legado
        $keyPhp = __DIR__ . '/credentials/google_drive_key.php';
        $client->setAuthConfig(is_file($keyPhp) ? require $keyPhp : __DIR__ . '/credentials/google_drive_key.json');
        
        $client->addScope(Drive::DRIVE_FILE);
        $client->addScope(Drive::DRIVE);

        $service = new Drive($client);
        $emptyFileMetadata = new Drive\DriveFile();

        // ADICIONADO: Usando a variável $mimeType
        $file = $service->files->update($file_id_to_update, $emptyFileMetadata, [
            'data' => $content,
            'mimeType' => $mimeType, 
            'uploadType' => 'multipart',
            'fields' => 'id'
        ]);

        return ['success' => true, 'id' => $file->id];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}
