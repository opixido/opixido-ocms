<?php

ini_set('display_errors', 'on');
error_reporting(E_ALL & ~E_DEPRECATED);
define('IN_ADMIN',true);
// Include server configuration
// L'autoload composer avant la config : config.locale.php peut utiliser des classes (Tracy, ...)
if (file_exists(dirname(__FILE__) . '/../../../vendor/autoload.php')) {
    require_once dirname(__FILE__) . '/../../../vendor/autoload.php';
}
require_once dirname(__FILE__) . '/../../../include/config/config.server.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Security: require authenticated admin session
if (empty($_SESSION['gs_admin_id']) || empty($_SESSION['gs_adminuser'])) {
    header('HTTP/1.0 403 Forbidden');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('error' => 'Accès refusé. Veuillez vous connecter à l\'administration.'));
    exit;
}
ini_set('display_errors', 'on');
$rawUsername = !empty($_SESSION['gs_adminuser']) ? $_SESSION['gs_adminuser'] : '';
$username = preg_replace('/[^a-zA-Z0-9_\.-]/', '', $rawUsername);
$adminId = !empty($_SESSION['gs_admin_id']) ? (int)$_SESSION['gs_admin_id'] : 0;

if ($adminId <= 0 && empty($username)) {
    header('HTTP/1.0 403 Forbidden');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('error' => 'Identifiant utilisateur invalide.'));
    exit;
}

$isSuperAdmin = !empty($_SESSION['superAdmin']);

// Web URL helper
function elfinderWebUrl($path) {
    $bu = defined('BU') ? rtrim(BU, '/') : '';
    return $bu . '/' . ltrim($path, '/');
}

// Base directory for RTE files: /fichier/rte/
$baseRteDir = realpath(dirname(__FILE__) . '/../../../fichier/rte');
if (!$baseRteDir) {
    $baseRteDir = dirname(__FILE__) . '/../../../fichier/rte';
    if (!file_exists($baseRteDir)) {
        mkdir($baseRteDir, 0755, true);
    }
    $baseRteDir = realpath($baseRteDir);
}

// 1. User dedicated directory: /fichier/rte/{login} (default) or /fichier/rte/{admin_id}
$userDirId = $adminId > 0 ? (string)$adminId : $username;
// Dossiers par login par défaut. Pour passer à {admin_id} : lancer admin/migrate_filemanager_folders.php
// puis définir $_Gconfig['filemanagerLoginFolders'] = false dans config.server.php
// Login brut, comme ResponsiveFileManager ; un login inutilisable comme nom de dossier garde {admin_id}
$useLoginDir = ($_Gconfig['filemanagerLoginFolders'] ?? true)
    && !preg_match('#^\.|[/\\\\\x00-\x1f]|^General$#i', $rawUsername);
if ($useLoginDir) {
    $userDirId = $rawUsername;
}
$userDir = $baseRteDir . '/' . $userDirId;
if (!file_exists($userDir)) {
    mkdir($userDir, 0755, true);
}
$userUrl = elfinderWebUrl('/fichier/rte/' . rawurlencode($userDirId) . '/');

// 2. Legacy username directory check: /fichier/rte/{username} (ignore symlinks created by migration)
$oldUserDir = (!$useLoginDir && !empty($username) && $userDirId !== $username) ? ($baseRteDir . '/' . $username) : '';
$hasOldUserDir = ($oldUserDir && is_dir($oldUserDir) && !is_link($oldUserDir));

// 3. General shared directory: /fichier/rte/General
$generalDir = $baseRteDir . '/General';
if (!file_exists($generalDir)) {
    mkdir($generalDir, 0755, true);
}
$generalUrl = elfinderWebUrl('/fichier/rte/General/');

// 4. Central thumbnail cache directory: /admin/c/tmb
$tmbBaseDir = realpath(dirname(__FILE__) . '/../../c');
if (!$tmbBaseDir) {
    $tmbBaseDir = dirname(__FILE__) . '/../../c';
}
$tmbBaseDir .= '/tmb';
$tmbUserDir = $tmbBaseDir . '/user_' . $userDirId;
$tmbGeneralDir = $tmbBaseDir . '/general';
if (!file_exists($tmbUserDir)) {
    mkdir($tmbUserDir, 0777, true);
}
if (!file_exists($tmbGeneralDir)) {
    mkdir($tmbGeneralDir, 0777, true);
}
$tmbUserUrl = elfinderWebUrl('/admin/c/tmb/user_' . rawurlencode($userDirId) . '/');
$tmbGeneralUrl = elfinderWebUrl('/admin/c/tmb/general/');

if ($hasOldUserDir) {
    $tmbOldUserDir = $tmbBaseDir . '/user_old_' . $username;
    if (!file_exists($tmbOldUserDir)) {
        mkdir($tmbOldUserDir, 0777, true);
    }
    $tmbOldUserUrl = elfinderWebUrl('/admin/c/tmb/user_old_' . rawurlencode($username) . '/');
}

/**
 * Access control for User volume
 */
function elfinderAccessControlUser($attr, $path, $data, $volume, $isDir, $relpath) {
    $basename = basename($path);
    // Hide dot files except root
    if ($basename[0] === '.' && strlen($relpath) !== 1) {
        return !($attr === 'read' || $attr === 'write');
    }
    // Block PHP files, htaccess, etc.
    if (preg_match('/(\.ph(p\d*|ps|t|tml|ar)|\.htaccess)$/i', $basename)) {
        return ($attr === 'read' || $attr === 'write') ? false : true;
    }
    return null;
}

/**
 * Access control for General volume
 * Read-only for all users, Read/Write for superAdmin
 */
function elfinderAccessControlGeneral($attr, $path, $data, $volume, $isDir, $relpath) {
    global $isSuperAdmin;
    $basename = basename($path);
    // Hide dot files except root
    if ($basename[0] === '.' && strlen($relpath) !== 1) {
        return !($attr === 'read' || $attr === 'write');
    }
    // Block PHP files, htaccess, etc.
    if (preg_match('/(\.ph(p\d*|ps|t|tml|ar)|\.htaccess)$/i', $basename)) {
        return ($attr === 'read' || $attr === 'write') ? false : true;
    }
    // Normal users cannot write or modify General files
    if (!$isSuperAdmin) {
        if ($attr === 'write') {
            return false;
        }
        if ($attr === 'locked') {
            return true;
        }
        if ($attr === 'read') {
            return true;
        }
    }
    return null;
}

/**
 * Access control for Read-Only volume (e.g. legacy username folder)
 */
function elfinderAccessControlReadOnly($attr, $path, $data, $volume, $isDir, $relpath) {
    $basename = basename($path);
    // Hide dot files except root
    if ($basename[0] === '.' && strlen($relpath) !== 1) {
        return !($attr === 'read' || $attr === 'write');
    }
    // Block PHP files, htaccess, etc.
    if (preg_match('/(\.ph(p\d*|ps|t|tml|ar)|\.htaccess)$/i', $basename)) {
        return ($attr === 'read' || $attr === 'write') ? false : true;
    }
    if ($attr === 'write') {
        return false;
    }
    if ($attr === 'locked') {
        return true;
    }
    if ($attr === 'read') {
        return true;
    }
    return null;
}

// Standard allowed upload MIME types
$allowedUploadMimes = array(
    'image',
    'text/plain',
    'application/pdf',
    'application/msword',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'application/vnd.ms-excel',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'application/vnd.ms-powerpoint',
    'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'video/mp4',
    'video/webm',
    'video/quicktime',
    'video/x-msvideo',
    'audio/mpeg',
    'audio/mp3',
    'audio/wav',
    'audio/ogg',
    'application/zip'
);

// Types supplémentaires autorisés à l'envoi (config.server.php)
if (!empty($_Gconfig['filemanagerExtraMimes'])) {
    $allowedUploadMimes = array_merge($allowedUploadMimes, $_Gconfig['filemanagerExtraMimes']);
}

// Roots configuration
$roots = array(
    // Volume 1: Dedicated User folder (/fichier/rte/{login} or /fichier/rte/{admin_id}) - Read/Write
    array(
        'driver'        => 'LocalFileSystem',
        'path'          => $userDir . '/',
        'URL'           => $userUrl,
        'alias'         => 'Mon dossier',
        'winHashFix'    => DIRECTORY_SEPARATOR !== '/',
        'uploadDeny'    => array('all'),
        'uploadAllow'   => $allowedUploadMimes,
        'uploadOrder'   => array('deny', 'allow'),
        'accessControl' => 'elfinderAccessControlUser',
        'tmbPath'       => $tmbUserDir,
        'tmbURL'        => $tmbUserUrl,
        'attributes'    => array(
            array(
                'pattern' => '/(\.ph(p\d*|ps|t|tml|ar)|\.htaccess)$/i',
                'read'    => false,
                'write'   => false,
                'hidden'  => true,
                'locked'  => true
            )
        )
    ),
    // Volume 2: Shared General folder (/fichier/rte/General)
    array(
        'driver'        => 'LocalFileSystem',
        'path'          => $generalDir . '/',
        'URL'           => $generalUrl,
        'alias'         => 'Dossier Général',
        'winHashFix'    => DIRECTORY_SEPARATOR !== '/',
        'uploadDeny'    => array('all'),
        'uploadAllow'   => $allowedUploadMimes,
        'uploadOrder'   => array('deny', 'allow'),
        'accessControl' => 'elfinderAccessControlGeneral',
        'defaults'      => array(
            'read'   => true,
            'write'  => $isSuperAdmin,
            'locked' => !$isSuperAdmin,
            'hidden' => false
        ),
        'tmbPath'       => $tmbGeneralDir,
        'tmbURL'        => $tmbGeneralUrl,
        'attributes'    => array(
            array(
                'pattern' => '/(\.ph(p\d*|ps|t|tml|ar)|\.htaccess)$/i',
                'read'    => false,
                'write'   => false,
                'hidden'  => true,
                'locked'  => true
            )
        )
    )
);

// If legacy username folder exists, add it as a separate Read-Only volume
if ($hasOldUserDir) {
    $roots[] = array(
        'driver'        => 'LocalFileSystem',
        'path'          => $oldUserDir . '/',
        'URL'           => elfinderWebUrl('/fichier/rte/' . rawurlencode($username) . '/'),
        'alias'         => 'Ancien dossier (' . $username . ')',
        'winHashFix'    => DIRECTORY_SEPARATOR !== '/',
        'uploadDeny'    => array('all'),
        'uploadAllow'   => array(),
        'uploadOrder'   => array('deny', 'allow'),
        'accessControl' => 'elfinderAccessControlReadOnly',
        'defaults'      => array(
            'read'   => true,
            'write'  => false,
            'locked' => true,
            'hidden' => false
        ),
        'tmbPath'       => $tmbOldUserDir,
        'tmbURL'        => $tmbOldUserUrl,
        'attributes'    => array(
            array(
                'pattern' => '/(\.ph(p\d*|ps|t|tml|ar)|\.htaccess)$/i',
                'read'    => false,
                'write'   => false,
                'hidden'  => true,
                'locked'  => true
            )
        )
    );
}


/**
 * Médiathèque partagée : tous les administrateurs accèdent en lecture/écriture à l'ensemble de /fichier/rte/
 * (comportement de l'ancien ResponsiveFileManager). Activé par $_Gconfig['filemanagerFullRte'] = true
 */
if (!empty($_Gconfig['filemanagerFullRte'])) {
    $tmbRteDir = $tmbBaseDir . '/rte';
    if (!file_exists($tmbRteDir)) {
        mkdir($tmbRteDir, 0777, true);
    }
    $roots = array(
        array_merge($roots[0], array(
            'path'    => $baseRteDir . '/',
            'URL'     => elfinderWebUrl('/fichier/rte/'),
            'alias'   => 'Médiathèque',
            'tmbPath' => $tmbRteDir,
            'tmbURL'  => elfinderWebUrl('/admin/c/tmb/rte/'),
        ))
    );
}


// Load elFinder autoloader (Composer vendor or local fallback)
if (file_exists(dirname(__FILE__) . '/../../../vendor/autoload.php')) {
    require_once dirname(__FILE__) . '/../../../vendor/autoload.php';
} else if (file_exists(dirname(__FILE__) . '/autoload.php')) {
    require_once dirname(__FILE__) . '/autoload.php';
}

$opts = array(
    'roots' => $roots
);

$connector = new elFinderConnector(new elFinder($opts));
$connector->run();
