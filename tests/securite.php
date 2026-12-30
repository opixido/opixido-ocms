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

// CSRF : les liens d'action sont signés, les liens de lecture ne le sont pas
require __DIR__ . '/../include/admin/csrf.functions.php';
$suppr = adminActionUrl(['curTable' => 's_x', 'curId' => '1&"', 'genform_action' => ['del' => 1], 'relOne' => false]);
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = [];
$csrfAbsent = isCsrfValid();
$_POST['gs_csrf'] = ['x'];
$csrfTableau = isCsrfValid();
$_POST['gs_csrf'] = csrfToken();
$csrfBon = isCsrfValid();
$_POST = [];

// Un lien d'action écrit à la main n'aurait pas de jeton
$liensManuels = [];
foreach (['admin', 'admin_html', 'forms', 'template', 'plugins', 'plugins_base'] as $dossier) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../include/' . $dossier, FilesystemIterator::SKIP_DOTS)) as $f) {
        if ($f->getExtension() === 'php' && !str_starts_with($f->getFilename(), 'adminer')) {
            foreach (file($f->getPathname()) as $n => $ligne) {
                if (preg_match('/[?&;](globalAction|userAction|tableAction|logout|delId|vider|ocms_searchReindex|genform_action(\[|%5B)(?!view|edit))[^<>]*=/', $ligne)
                    && !preg_match('/simpleForm\(|o_adminer|^\s*(\/\/|\*)/', $ligne)) {
                    $liensManuels[] = $f->getFilename() . ':' . ($n + 1);
                }
            }
        }
    }
}

$tests = [
    'csrf : lien d\'action signé et échappé' => $suppr === '?curTable=s_x&curId=1%26%22&genform_action%5Bdel%5D=1&gs_csrf=' . csrfToken(),
    'csrf : lien de lecture sans jeton' => adminActionUrl(['curTable' => 's_x', 'genform_action' => ['edit' => 1]]) === '?curTable=s_x&genform_action%5Bedit%5D=1',
    'csrf : seul le bon jeton est accepté' => !$csrfAbsent && !$csrfTableau && $csrfBon,
    'csrf : aucun lien d\'action écrit à la main ' . implode(' ', $liensManuels) => !$liensManuels,
    'noms SQL : tables et champs normaux acceptés' => areSqlNamesValid(['curTable' => 's_rubrique', 'champ' => 'rubrique_titre_fr', 'table' => ['s_a', 's_b'], 'relOne' => '', 'q' => "l'été (1)"]),
    'noms SQL : requêtes refusées' => !array_filter(['s_admin--', '(select 1) t', 's_admin/**/', "s_admin\n", ['s_a', ['a b']]], fn($nom) => areSqlNamesValid(['table' => $nom])),
    'noms SQL : clés de formulaire normales acceptées' => areSqlNamesValid(['genform_rel__s_a__fk_b' => [1], 'genform_add_-_s_a_-_champ' => 1, 'genform__add_sub_id' => 1, "l'été" => 1]),
    'noms SQL : clés de formulaire piégées refusées' => !array_filter(['genform_a=1,b', 'genform_modfk__(select(1))t', 'genform_a--'], fn($cle) => areSqlNamesValid([$cle => 1])),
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
