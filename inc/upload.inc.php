<?php

/**
 * Upload des images d'événements (admin uniquement, voir admin.php).
 * Les fichiers sont stockés dans uploads/ (ignoré par git) et l'URL publique
 * est enregistrée dans le champ image_url de l'événement.
 */

const UPLOAD_MAX_OCTETS = 8 * 1024 * 1024;
const UPLOAD_TYPES = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
    'image/gif' => 'gif',
];

function uploadDir()
{
    return __DIR__ . '/../uploads';
}

/**
 * Traite un fichier de $_FILES. Retourne [url, null] en cas de succès,
 * [null, message] en cas d'erreur.
 */
function enregistrerImageUpload($fichier)
{
    if (!is_array($fichier) || is_array($fichier['error'] ?? null)) {
        return [null, 'Envoi invalide.'];
    }
    switch ($fichier['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return [null, 'Image trop volumineuse (8 Mo maximum).'];
        default:
            return [null, 'Échec de l\'envoi du fichier (code ' . intval($fichier['error']) . ').'];
    }
    $tmp = $fichier['tmp_name'] ?? '';
    if (!is_uploaded_file($tmp) && !defined('UPLOAD_TEST')) {
        return [null, 'Envoi invalide.'];
    }
    if (filesize($tmp) > UPLOAD_MAX_OCTETS) {
        return [null, 'Image trop volumineuse (8 Mo maximum).'];
    }
    // Type réel du contenu (le nom et le type MIME envoyés par le client sont ignorés)
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $info = @getimagesize($tmp);
    if (!isset(UPLOAD_TYPES[$mime]) || !$info || ($info['mime'] ?? '') !== $mime) {
        return [null, 'Format non pris en charge (JPEG, PNG, WebP ou GIF uniquement).'];
    }
    $dir = uploadDir();
    if (!is_dir($dir) || !is_writable($dir)) {
        return [null, 'Dossier d\'upload indisponible.'];
    }
    $nom = bin2hex(random_bytes(16)) . '.' . UPLOAD_TYPES[$mime];
    $dest = $dir . '/' . $nom;
    if (!move_uploaded_file($tmp, $dest) && !(defined('UPLOAD_TEST') && rename($tmp, $dest))) {
        return [null, 'Impossible d\'enregistrer le fichier.'];
    }
    chmod($dest, 0644);
    return [baseUrl() . 'uploads/' . $nom, null];
}

/**
 * Chemin du fichier local correspondant à une image_url, ou null si l'URL
 * ne pointe pas vers notre dossier d'uploads.
 */
function cheminUploadLocal($url)
{
    if (!$url || !is_string($url)) return null;
    $p = parse_url($url);
    if (!$p || empty($p['path']) || ($p['host'] ?? '') !== ($_SERVER['HTTP_HOST'] ?? '')) return null;
    if (!preg_match('#^/uploads/([a-f0-9]{32}\.(?:jpg|png|webp|gif))$#', $p['path'], $m)) return null;
    $fichier = uploadDir() . '/' . $m[1];
    return is_file($fichier) ? $fichier : null;
}

/** Supprime le fichier local d'une image_url (et sa copie redimensionnée dans tmp/). */
function supprimerImageUpload($url)
{
    if ($fichier = cheminUploadLocal($url)) {
        @unlink($fichier);
    }
    if ($url && is_string($url)) {
        @unlink(__DIR__ . '/../tmp/' . sha1($url) . '.jpg');
    }
}

/** Vrai si une autre fiche (id différent) utilise encore cette image_url (ex. événement cloné). */
function imageUtiliseeAilleurs($url, $idExclu)
{
    foreach (getEvenements() as $e) {
        if (is_array($e) && ($e['image_url'] ?? null) === $url && (string) $e['id'] !== (string) $idExclu) {
            return true;
        }
    }
    return false;
}
