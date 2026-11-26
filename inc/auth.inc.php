<?php

/**
 * Authentification via le SSO WordPress (plugin WP OAuth Server).
 * Seuls les utilisateurs ayant le rôle "administrator" sont autorisés.
 */

function ssoRedirectUri()
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' ? 'https' : 'http';
    return $scheme . '://' . $_SERVER['HTTP_HOST'] . strtok($_SERVER['REQUEST_URI'], '?');
}

function ssoHttp($url, $post = null, $bearer = null)
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
    ]);
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    if ($bearer) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $bearer]);
    }
    $body = curl_exec($ch);
    curl_close($ch);
    return json_decode((string) $body, true);
}

function ssoRefuser($message, $code = 403)
{
    http_response_code($code);
    echo '<!DOCTYPE html><meta charset="UTF-8"><title>Accès refusé</title><p>' . htmlspecialchars($message) . '</p><p><a href="?logout">Se reconnecter</a></p>';
    exit;
}

function requireAdminSso()
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
        session_start();
    }

    if (isset($_GET['logout'])) {
        $_SESSION = [];
        session_destroy();
        header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
        exit;
    }

    if (!empty($_SESSION['sso_admin'])) {
        return $_SESSION['sso_admin'];
    }

    // Retour du SSO avec un code
    if (isset($_GET['code'])) {
        $state = $_GET['state'] ?? '';
        if (!$state || !hash_equals($_SESSION['sso_state'] ?? '', $state)) {
            ssoRefuser('État de connexion invalide.', 400);
        }
        unset($_SESSION['sso_state']);

        $token = ssoHttp(WP_OAUTH_URL . '/oauth/token/', [
            'grant_type' => 'authorization_code',
            'code' => $_GET['code'],
            'redirect_uri' => ssoRedirectUri(),
            'client_id' => WP_OAUTH_CLIENT_ID,
            'client_secret' => WP_OAUTH_CLIENT_SECRET,
        ]);
        if (empty($token['access_token'])) {
            ssoRefuser('Échec de l\'authentification SSO.', 401);
        }

        $user = ssoHttp(WP_OAUTH_URL . '/oauth/me/', null, $token['access_token']);
        if (empty($user['ID'])) {
            ssoRefuser('Utilisateur SSO introuvable.', 401);
        }
        if (!in_array('administrator', $user['user_roles'] ?? [], true)) {
            ssoRefuser('Accès réservé aux administrateurs.');
        }

        session_regenerate_id(true);
        $_SESSION['sso_admin'] = [
            'id' => $user['ID'],
            'login' => $user['user_login'] ?? '',
            'email' => $user['user_email'] ?? '',
        ];
        // Retire code/state de l'URL
        header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
        exit;
    }

    // Pas connecté : redirection vers le SSO
    $state = bin2hex(random_bytes(16));
    $_SESSION['sso_state'] = $state;
    header('Location: ' . WP_OAUTH_URL . '/oauth/authorize/?' . http_build_query([
        'response_type' => 'code',
        'client_id' => WP_OAUTH_CLIENT_ID,
        'redirect_uri' => ssoRedirectUri(),
        'state' => $state,
    ]));
    exit;
}
