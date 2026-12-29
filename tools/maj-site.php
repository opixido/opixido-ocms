<?php

/**
 * Met à jour le coeur oCMS d'un site, sur une nouvelle branche git du site.
 *
 *   php tools/maj-site.php /chemin/du/site [ref du coeur, HEAD par défaut]
 *
 * Fusion à trois : la base est reconstruite fichier par fichier, avec la version historique du coeur
 * la plus proche de celle du site. Une modification locale est donc conservée, ou signalée en conflit.
 *
 *  - connexion, contenus et habillage du site (SITE) : jamais touchés ;
 *  - config.app.php : fusionné comme le reste, car il doit suivre les bibliothèques (ex. TinyMCE) ;
 *  - bibliothèques tierces (TIERS) : remplacées par celles du coeur, les modifications locales sont listées ;
 *  - plugins absents du site : non ajoutés ; plugins retirés du coeur : conservés.
 *
 * Si include/ocms_version contient le commit du coeur déjà installé, ce commit sert de base : seules les nouveautés
 * du coeur sont appliquées, les écarts du site sont tous conservés. Le script écrit ce fichier ; il peut aussi être
 * créé à la main (sans le commiter) avant une première mise à jour, si la version installée est connue.
 */
if (PHP_SAPI != 'cli') {
    die();
}

const SITE = '#^(include/config/config\.(server|locale)\.php$|(css|js|img|c|upload)/|include/(cache|cache_agr|exports|upload)/|include/temoin|(robots\.txt|README\.md)$|favicon\.ico$)#';
const TIERS = '#^(vendor/|composer\.lock$|admin/(tinymce|filemanager|plupload|edit_area|pictos|pictos_stock)/)#';

/** Fichier du site qui retient le commit du coeur installé */
const VERSION = 'include/ocms_version';

/** Version de PHP exigée par le coeur (array_any, new X()->...) */
const PHP_MIN = '8.4';

function stop($msg)
{
    fwrite(STDERR, $msg . "\n");
    exit(1);
}

/** Lance git dans un dépôt ; code de sortie rendu dans $code, sinon arrêt en cas d'erreur */
function git($depot, array $args, $stdin = '', &$code = null)
{
    // Entrée et sortie par fichiers : pas d'interblocage sur les gros volumes
    $in = tmpfile();
    $out = tmpfile();
    fwrite($in, $stdin);
    rewind($in);
    $p = proc_open(array_merge(['git', '-C', $depot], $args), [$in, $out, STDERR], $pipes);
    $ret = proc_close($p);
    if (func_num_args() < 4 && $ret) {
        stop('Échec : git ' . implode(' ', $args));
    }
    $code = $ret;
    rewind($out);
    return stream_get_contents($out);
}

/** chemin => [mode, blob] */
function arbre($depot, $ref)
{
    $res = [];
    foreach (array_filter(explode("\0", git($depot, ['ls-tree', '-r', '-z', $ref]))) as $l) {
        [$infos, $chemin] = explode("\t", $l, 2);
        [$mode, , $blob] = explode(' ', $infos);
        $res[$chemin] = [$mode, $blob];
    }
    return $res;
}

/** blob => contenu, fins de ligne normalisées */
function contenus($depot, array $blobs)
{
    $brut = git($depot, ['cat-file', '--batch'], implode("\n", $blobs) . "\n");
    $res = [];
    $pos = 0;
    foreach ($blobs as $blob) {
        $fin = strpos($brut, "\n", $pos);
        $taille = (int)explode(' ', substr($brut, $pos, $fin - $pos))[2];
        $res[$blob] = rtrim(str_replace("\r\n", "\n", substr($brut, $fin + 1, $taille)));
        $pos = $fin + 1 + $taille + 1;
    }
    return $res;
}

/** Nombre de lignes différentes, sans tenir compte de l'ordre */
function distance($a, $b)
{
    $n = array_count_values(explode("\n", $a));
    foreach (explode("\n", $b) as $l) {
        $n[$l] = ($n[$l] ?? 0) - 1;
    }
    return array_sum(array_map('abs', $n));
}

function liste($titre, array $fichiers)
{
    if ($fichiers) {
        echo "\n" . $titre . ' (' . count($fichiers) . ") :\n  " . implode("\n  ", array_slice($fichiers, 0, 60)) . "\n";
        if (count($fichiers) > 60) {
            echo "  ...\n";
        }
    }
}

$coeur = dirname(__DIR__);
$site = realpath($argv[1] ?? '');
$ref = $argv[2] ?? 'HEAD';
if (!$site || !is_file($site . '/include/include.php')) {
    stop('Usage : php tools/maj-site.php /chemin/du/site [ref]');
}
if (realpath(trim(git($site, ['rev-parse', '--show-toplevel']))) != $site) {
    stop("Le site n'est pas la racine de son dépôt git.");
}
if (trim(git($site, ['status', '--porcelain', '--untracked-files=no', '--', '.', ':!include/temoinnextcache', ':!include/temoinchange']))) {
    stop('Le site a des modifications non commitées.');
}

$cible = trim(git($coeur, ['rev-parse', '--verify', $ref . '^{commit}']));
git($site, ['fetch', '-q', '--no-tags', $coeur, $cible]);
git($site, ['merge-base', '--is-ancestor', $cible, 'HEAD'], '', $pasAJour);
if (!$pasAJour) {
    echo "Déjà à jour.\n";
    exit(0);
}

$nous = arbre($site, 'HEAD');
$eux = arbre($site, $cible);

// Toutes les versions connues de chaque fichier du coeur, de la plus récente à la plus ancienne
$versions = [];
$log = git($site, ['-c', 'core.quotePath=false', 'log', '-m', '--raw', '--no-abbrev', '--no-renames', '--format=', $cible]);
foreach (explode("\n", $log) as $l) {
    if ($l && $l[0] == ':') {
        [$infos, $chemin] = explode("\t", $l, 2);
        $blob = explode(' ', $infos)[3];
        if (trim($blob, '0') !== '') {
            $versions[preg_replace('#^trunk/#', '', $chemin)][$blob] = $blob;
        }
    }
}

// Site déjà mis à jour par ce script : la version d'origine est connue, inutile de la deviner
$precedent = trim((string)@file_get_contents($site . '/' . VERSION));
$installe = $precedent ? arbre($site, $precedent) : [];
foreach ($installe as $f => [, $blob]) {
    $versions[$f] = [$blob => $blob];
}
$vendor = fn($arbre) => array_filter($arbre, fn($f) => preg_match('#^(vendor/|composer\.lock$)#', $f), ARRAY_FILTER_USE_KEY);
$vendorChange = $vendor($installe) != $vendor($eux);

$plugin = fn($f) => preg_match('#^include/plugins(_base)?/[^/]+/#', $f, $m) ? $m[0] : null;
$paquet = fn($f) => preg_match('#^vendor/([^/]+/[^/]+/|[^/]+$)#', $f, $m) ? $m[0] : null;
$pluginsSite = array_flip(array_filter(array_map($plugin, array_keys($nous))));
$paquetsCoeur = array_flip(array_filter(array_map($paquet, array_keys($eux))));
$paquetsCoeur += array_flip(array_map(fn($f) => dirname($f) . '/', preg_grep('#^vendor/composer/#', array_keys($eux))));

$base = $aComparer = $ecrases = $pluginsAbsents = $supprimes = $locaux = [];
foreach ($nous + $eux as $f => $x) {
    $n = $nous[$f] ?? null;
    $e = $eux[$f] ?? null;
    $i = $installe[$f] ?? null;
    if ($n && $e && $n[1] == $e[1]) {
        $base[$f] = $e;
    } elseif ($installe && !preg_match(SITE, $f) && (!$plugin($f) || isset($pluginsSite[$plugin($f)]))
        && (!preg_match(TIERS, $f) || ($vendor([$f => 1]) ? !$vendorChange : $i == $e))) {
        // Version installée connue : fusion ordinaire. Un plugin retiré du coeur reste sur le site
        if ($i && ($e || !$plugin($f))) {
            $base[$f] = $i;
            if ($n && $n[1] != $i[1] && $i != $e) {
                $locaux[] = $f;
            }
        }
    } elseif (!$n) {
        // Absent du site : ajouté, sauf plugin non installé
        if ($plugin($f) && !isset($pluginsSite[$plugin($f)])) {
            $base[$f] = $e;
            $pluginsAbsents[$plugin($f)] = $plugin($f);
        } elseif ($i) {
            $base[$f] = $e;
        }
    } elseif (preg_match(SITE, $f)) {
        if ($e) {
            $base[$f] = $e;
        }
    } elseif (preg_match(TIERS, $f)) {
        // Un paquet composer propre au site est conservé
        if ($e || !$paquet($f) || isset($paquetsCoeur[$paquet($f)])) {
            if ($e || isset($versions[$f]) || $paquet($f)) {
                $base[$f] = $n;
                if (str_starts_with($f, 'admin/') && !isset($versions[$f][$n[1]])) {
                    $ecrases[$f] = $f;
                }
            }
        }
    } elseif (isset($versions[$f]) && ($e || !$plugin($f))) {
        $aComparer[$f] = $n;
    }
}

$blobs = [];
foreach ($aComparer + $ecrases as $f => $x) {
    $blobs += [$nous[$f][1] => $nous[$f][1]] + ($versions[$f] ?? []);
}
$txt = contenus($site, array_values($blobs));
foreach ($aComparer as $f => $n) {
    $min = null;
    foreach ($versions[$f] as $blob) {
        $d = $txt[$blob] === $txt[$n[1]] ? 0 : 1 + distance($txt[$blob], $txt[$n[1]]);
        // À égalité, la plus ancienne : mieux vaut un conflit qu'un correctif du coeur perdu en silence
        if ($min === null || $d <= $min) {
            $min = $d;
            // Contenu identique : on prend le blob du site, pour ignorer les fins de ligne
            $base[$f] = [$n[0], $d ? $blob : $n[1]];
        }
    }
    if ($min) {
        $locaux[] = $f;
    } elseif (!isset($eux[$f])) {
        $supprimes[] = $f;
    }
}
foreach ($ecrases as $f) {
    foreach ($versions[$f] ?? [] as $blob) {
        if ($txt[$blob] === $txt[$nous[$f][1]]) {
            unset($ecrases[$f]);
        }
    }
}

// Arbre de base, construit dans un index temporaire
$index = tempnam(sys_get_temp_dir(), 'ocms');
unlink($index);
putenv('GIT_INDEX_FILE=' . $index);
$lignes = '';
foreach ($base as $f => [$mode, $blob]) {
    $lignes .= "$mode $blob\t$f\0";
}
git($site, ['update-index', '-z', '--index-info'], $lignes);
$arbreBase = trim(git($site, ['write-tree']));
putenv('GIT_INDEX_FILE');
unlink($index);

$branche = 'maj-ocms-' . substr($cible, 0, 8);
git($site, ['checkout', '-q', '-b', $branche]);
git($site, ['merge-recursive', '--no-renames', '--ignore-cr-at-eol', $arbreBase, '--', 'HEAD', $cible], '', $code);
if ($code > 1) {
    stop("La fusion a échoué ; la branche $branche est à supprimer.");
}

// Déclare la fusion en cours : le commit aura le coeur comme second parent
$gitPath = fn($f) => trim(git($site, ['rev-parse', '--path-format=absolute', '--git-path', $f]));
file_put_contents($gitPath('MERGE_HEAD'), $cible . "\n");
file_put_contents($gitPath('MERGE_MSG'), 'Mise à jour du coeur oCMS (' . substr($cible, 0, 8) . ")\n");

file_put_contents($site . '/' . VERSION, $cible . "\n");
git($site, ['add', VERSION]);

$conflits = array_filter(explode("\0", git($site, ['diff', '-z', '--name-only', '--diff-filter=U'])));
$modifies = array_filter(explode("\0", git($site, ['diff', '-z', '--name-only', '--diff-filter=AM', 'HEAD'])));
$erreurs = [];
$verifie = version_compare(PHP_VERSION, PHP_MIN, '>=');
foreach ($verifie ? $modifies : [] as $f) {
    if (str_ends_with($f, '.php') && !preg_match(TIERS, $f) && !in_array($f, $conflits)) {
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($site . '/' . $f) . ' 2>&1', $sortie, $ko);
        if ($ko) {
            $erreurs[] = $f;
        }
    }
}

echo "Branche $branche\n";
liste('Conflits à résoudre', $conflits);
liste('Erreurs de syntaxe PHP ' . PHP_VERSION, $erreurs);
liste('Bibliothèques modifiées localement, REMPLACÉES par celles du coeur', array_values($ecrases));
liste('Fichiers du coeur modifiés par le site, à relire', array_values(array_diff($locaux, $conflits)));
liste('Fichiers supprimés, car retirés du coeur', $supprimes);
liste('Plugins du coeur non ajoutés', array_values($pluginsAbsents));

$composer = fn($a) => json_decode(git($site, ['cat-file', 'blob', $a['composer.json'][1]]), true)['require'] ?? [];
if (isset($nous['composer.json'], $eux['composer.json'])) {
    liste('Paquets propres au site, à réinstaller avec composer', array_keys(array_diff_key($composer($nous), $composer($eux))));
}
if (preg_match('/^php_version:\s*"?([\d.]+)/m', (string)@file_get_contents($site . '/.ddev/config.yaml'), $m)
    && version_compare($m[1], PHP_MIN, '<')) {
    echo "\nATTENTION : ddev est en PHP $m[1], le coeur exige PHP " . PHP_MIN . ".\n";
}
if (!$verifie) {
    echo "\nSyntaxe non vérifiée : lancer ce script avec PHP " . PHP_MIN . " ou plus.\n";
}

if ($conflits || $erreurs) {
    echo "\nFusion non commitée : corriger, puis git add et git commit (ou git merge --abort).\n";
    exit(1);
}
git($site, ['commit', '-q', '--no-verify', '-F', $gitPath('MERGE_MSG')]);
echo "\nFusion commitée. Après déploiement : admin/post-push.php (base et caches).\n";
