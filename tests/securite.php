<?php

/**
 * Contrôles de sécurité sans base de données : php tests/securite.php
 */
if (PHP_SAPI != 'cli') {
    die();
}

define('UNIQUE_SITE', 'tests');
define('IN_ADMIN', false);
$_SESSION = [];
$_Gconfig = ['debugIps' => ['192.168.1.'], 'debugSql' => true];
$_SERVER['REMOTE_ADDR'] = '8.8.8.8';
$_REQUEST['debug'] = '1';

require __DIR__ . '/../include/base/base.functions.php';
require __DIR__ . '/../include/base/bdd.functions.php';

$_GET = ['w' => '99999', 'h' => '1e9', 'wl' => '300', 'md5s' => '', 'fltr' => ['blur|1', 'wmi|ftp://10.0.0.1/a.jpg|C']];
require __DIR__ . '/../thumb/phpThumb.config.php';

$_SERVER['REMOTE_ADDR'] = '192.168.1.12';
$ipAutorisee = isDebugIp();
$_SERVER['REMOTE_ADDR'] = '8.8.8.8';

// Envoi de fichiers
$_Gconfig['notAllowedFileExtension'] = ['php'];
$_Gconfig['allowedFileExtension'] = ['pdf', 'php'];
require __DIR__ . '/../include/base/genfile.php';
$genMessages = new class {
    public $n = 0;

    public function add($txt)
    {
        $this->n++;
    }
};
$refuses = 0;
foreach (['a.php', 'a.PHP', 'a.php.', 'a.phar', 'a'] as $nom) {
    $gf = new genFile();
    $gf->fileName = $nom;
    $refuses += $gf->uploadFile('inexistant') === false ? 1 : 0;
}

// Cache de pages : l'URL ne compose pas le chemin
$_SERVER['HTTP_HOST'] = '../..';
$_SERVER['REQUEST_URI'] = '/page?/../../../../fichier/x';
$_POST = [];
ob_start();
require __DIR__ . '/../agressiveCache.php';
ob_end_clean();

$tests = [
    'envoi : extensions interdites refusées' => $refuses === 5 && $genMessages->n === 5,
    'cache de pages : fichier dans cache_agr' => dirname($agressiveFname) === dirname(__DIR__) . '/include/cache_agr'
        && preg_match('/^[a-f0-9]{64}\.html$/', basename($agressiveFname)) === 1,
    'mes() échappe les antislashs' => mes('\\" OR 1=1 -- ') === '\\\\\\" OR 1=1 -- ',
    'mes() échappe les guillemets' => mes("l'\"a") === "l\\'\\\"a",
    'debug autorisé pour debugIps' => $ipAutorisee,
    'debug refusé aux autres' => !isDebugIp(),
    'debugSql coupé hors debugIps' => empty($_Gconfig['debugSql']),
    'phpThumb refuse les images externes' => $PHPTHUMB_CONFIG['nohotlink_enabled'] && !$PHPTHUMB_CONFIG['nohotlink_valid_domains'],
    'phpThumb refuse les filtres externes' => $_GET['fltr'] === ['blur|1'] && !isset($_GET['md5s']),
    'phpThumb plafonne les dimensions' => $_GET['w'] == 4000 && $_GET['h'] == 4000 && $_GET['wl'] === '300',
];

foreach ($tests as $nom => $ok) {
    echo ($ok ? 'OK     ' : 'ECHEC  ') . $nom . "\n";
}
exit(in_array(false, $tests, true) ? 1 : 0);
