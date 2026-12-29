<?php

/**
 * Contrôle de tools/maj-site.php sur deux petits dépôts temporaires : php tests/maj_site.php
 */
if (PHP_SAPI != 'cli') {
    die();
}

$tmp = sys_get_temp_dir() . '/ocms-maj-' . getmypid();
$sh = function ($cmd, $attendu = 0) use ($tmp) {
    exec("cd $tmp && $cmd 2>&1", $out, $code);
    if ($code != $attendu) {
        die("ÉCHEC ($code) : $cmd\n" . implode("\n", $out) . "\n");
    }
    return implode("\n", $out);
};
$ecrit = function ($depot, array $fichiers) use ($tmp, $sh) {
    foreach ($fichiers as $f => $txt) {
        @mkdir(dirname("$tmp/$depot/$f"), 0777, true);
        file_put_contents("$tmp/$depot/$f", $txt);
    }
    $sh("cd $depot && git add -A && git -c user.name=t -c user.email=t@example.invalid commit -qm x");
};
$lignes = fn($a, $z) => "<?php\n// $a\n" . str_repeat("// milieu\n", 9) . "// $z\n";

mkdir($tmp);
foreach (['coeur', 'site'] as $d) {
    $sh("git init -q $d && git -C $d config user.name t && git -C $d config user.email t@example.invalid && git -C $d config core.autocrlf false");
}
$v1 = [
    'include/include.php' => $lignes('v1', 'fin'),
    'include/conflit.php' => $lignes('v1', 'fin'),
    'include/crlf.php' => $lignes('v1', 'fin'),
    'include/retire.php' => '<?php',
    'include/config/config.server.php' => '<?php // v1',
    'include/config/config.app.php' => $lignes('v1', 'fin'),
    'include/plugins/ancien/config.php' => '<?php',
    'admin/tinymce/a.js' => 'v1',
    'vendor/a/a/a.php' => 'v1',
];
$ecrit('coeur', $v1);
$sh('mkdir coeur/tools && cp ' . escapeshellarg(dirname(__DIR__) . '/tools/maj-site.php') . ' coeur/tools/');

$ecrit('site', [
    'include/include.php' => $lignes('v1', 'fin du site'),
    'include/conflit.php' => $lignes('site', 'fin'),
    'include/crlf.php' => str_replace("\n", "\r\n", $v1['include/crlf.php']),
    'include/config/config.server.php' => '<?php // site',
    'include/config/config.app.php' => $lignes('v1', 'réglage du site'),
    'admin/tinymce/a.js' => 'site',
    'vendor/b/b/b.php' => 'site',
] + $v1);

$sh('rm -r coeur/include/retire.php coeur/include/plugins/ancien');
$ecrit('coeur', [
    'include/include.php' => $lignes('v2', 'fin'),
    'include/conflit.php' => $lignes('v2', 'fin'),
    'include/crlf.php' => $lignes('v2', 'fin'),
    'include/config/config.server.php' => '<?php // v2',
    'include/config/config.app.php' => $lignes('v2', 'fin'),
    'include/plugins/nouveau/config.php' => '<?php',
    'admin/tinymce/a.js' => 'v2',
    'vendor/a/a/a.php' => 'v2',
]);

$sortie = $sh('php coeur/tools/maj-site.php site', 1);
$lit = fn($f) => (string)@file_get_contents("$tmp/site/$f");
$tests = [
    'modification du site et du coeur fusionnées' => $lit('include/include.php') === $lignes('v2', 'fin du site'),
    'seul vrai conflit signalé' => $sh('git -C site diff --name-only --diff-filter=U') === 'include/conflit.php',
    'fins de ligne CRLF sans conflit' => $lit('include/crlf.php') === $lignes('v2', 'fin'),
    'config.server.php conservé' => $lit('include/config/config.server.php') === '<?php // site',
    'config.app.php fusionné' => $lit('include/config/config.app.php') === $lignes('v2', 'réglage du site'),
    'bibliothèque remplacée et signalée' => $lit('admin/tinymce/a.js') === 'v2' && str_contains($sortie, 'admin/tinymce/a.js'),
    'vendor du coeur à jour' => $lit('vendor/a/a/a.php') === 'v2',
    'paquet propre au site conservé' => $lit('vendor/b/b/b.php') === 'site',
    'fichier retiré du coeur supprimé' => !is_file("$tmp/site/include/retire.php"),
    'plugin retiré du coeur conservé' => is_file("$tmp/site/include/plugins/ancien/config.php"),
    'nouveau plugin non ajouté' => !is_file("$tmp/site/include/plugins/nouveau/config.php"),
];
$ecrit('site', ['include/conflit.php' => $lignes('v2 site', 'fin')]);
$tests['second passage : déjà à jour'] = str_contains($sh('php coeur/tools/maj-site.php site'), 'Déjà à jour');
// Écarts volontaires après la première mise à jour : retour à une ancienne version, suppression, paquet plus récent
unlink("$tmp/site/include/conflit.php");
$ecrit('site', ['include/crlf.php' => $v1['include/crlf.php'], 'vendor/a/a/a.php' => 'v3 du site']);
$ecrit('coeur', ['include/include.php' => $lignes('v3', 'fin')]);
$sh('php coeur/tools/maj-site.php site');
$tests['mise à jour suivante automatique'] = $lit('include/include.php') === $lignes('v3', 'fin du site')
    && $sh('git -C site status --porcelain') === '';
$tests['version connue : écarts du site conservés'] = $lit('include/crlf.php') === $v1['include/crlf.php']
    && !is_file("$tmp/site/include/conflit.php") && $lit('vendor/a/a/a.php') === 'v3 du site';

$ko = array_keys(array_filter($tests, fn($ok) => !$ok));
exec('rm -rf ' . escapeshellarg($tmp));
echo $ko ? "ÉCHEC :\n - " . implode("\n - ", $ko) . "\n" : count($tests) . " contrôles OK\n";
exit($ko ? 1 : 0);
