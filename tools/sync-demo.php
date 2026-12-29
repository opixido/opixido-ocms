<?php

/**
 * Recopie la base et le dossier /fichier/ d'un site de prod vers son site de démo.
 *
 *   php tools/sync-demo.php [/chemin/du/site] [options]
 *
 *   --simulation      compare et affiche, sans rien changer sur la démo
 *   --oui             ne demande pas de confirmation (tâche planifiée)
 *   --source=prod     section de phploy.ini, si elle n'est pas trouvée seule
 *   --cible=demo      idem
 *   --restaurer       remet la dernière sauvegarde de la base de démo
 *
 * Les accès viennent de phploy.ini, à compléter par l'adresse de chaque site (phploy ignore ces clés) :
 *
 *   [prod]
 *   url = https://www.exemple.fr
 *   [demo]
 *   url = https://utilisateur:motdepasse@demo.exemple.fr     (accès protégé par mot de passe)
 *   sync_vides[] = nom_de_table                              (copiée sans son contenu : contacts, inscrits...)
 *
 * Les tables de VIDES (journaux, verrous, index de recherche) sont toujours copiées sans leur contenu.
 * Le domaine de url est ajouté au rubrique_url du siteroot n°1 de la démo, s'il n'y est pas.
 *
 * Un agent PHP (sync-demo-agent.php) est déposé en FTP ou SFTP sur les deux sites. Il lit la base avec la configuration
 * du serveur (config.server.php, config.locale.php), la démo se sert directement chez la prod, puis il est supprimé.
 * Il faut seulement PHP et son extension curl ; sans SFTP dans curl, la commande sftp du système est utilisée.
 */
if (PHP_SAPI != 'cli') {
    die();
}

/** Tables copiées sans leur contenu, si elles existent ; comme o_dumpdb, plus les verrous */
const VIDES = ['s_log_action', 's_lock', 'os_obj', 'os_rel', 'os_word', 'os_recherches', 'os_tables'];

function stop($msg)
{
    fwrite(STDERR, "\n" . $msg . "\n");
    exit(1);
}

function taille($octets)
{
    return $octets > 1e9 ? round($octets / 1e9, 1) . ' Go' : round($octets / 1e6, 1) . ' Mo';
}

/** Options curl communes ; sous Windows, PHP n'a pas de liste de certificats : on prend celle du système */
function curl($url, array $options)
{
    $c = curl_init($url);
    if (PHP_OS_FAMILY == 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
        $options += [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA];
    }
    curl_setopt_array($c, $options + [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 20]);
    return $c;
}

/** Section de phploy.ini, complétée comme le fait phploy */
function serveur($dossier, array $ini, $nom)
{
    $s = $ini[$nom];
    if (isset($s['quickmode'])) {
        $s = array_merge($s, parse_url($s['quickmode']));
    }
    $s += (is_file("$dossier/.phploy") ? parse_ini_file("$dossier/.phploy", true)[$nom] ?? [] : []) + ($ini['*'] ?? []);
    $s += ['scheme' => 'ftp', 'user' => '', 'pass' => '', 'path' => '/', 'privkey' => '', 'url' => '', 'sync_vides' => []];
    $s['port'] = (int)($s['port'] ?? 0) ?: ($s['scheme'] == 'sftp' ? 22 : 21);
    $s['nom'] = $nom;
    $s['url'] = rtrim($s['url'], '/');
    if (str_starts_with($s['privkey'], '~')) {
        $s['privkey'] = (getenv('HOME') ?: getenv('USERPROFILE')) . substr($s['privkey'], 1);
    }
    if (empty($s['host'])) {
        stop("phploy.ini : pas de serveur dans [$nom].");
    }
    if (!in_array($s['scheme'], ['ftp', 'ftps', 'sftp'])) {
        stop("phploy.ini : protocole {$s['scheme']} non géré dans [$nom].");
    }
    return $s;
}

/** Dépose le fichier $local à la racine du site, ou y supprime $nom si $local est null */
function transfert(array $s, $nom, $local)
{
    $chemin = ($s['path'] === '' ? '' : rtrim($s['path'], '/') . '/') . $nom;
    $sftp = $s['scheme'] == 'sftp';
    if ($sftp && ($s['privkey'] || $s['pass'] === '' || !in_array('sftp', curl_version()['protocols']))) {
        return transfertSysteme($s, $chemin, $local);
    }

    $absolu = $chemin[0] == '/';
    $url = implode('/', array_map('rawurlencode', explode('/', ltrim($chemin, '/'))));
    if ($sftp) {
        $url = ($absolu ? '/' : '/~/') . $url;
    } else {
        $url = '/' . ($absolu ? '%2F' : '') . $url;
    }
    $implicite = $s['scheme'] == 'ftps' && $s['port'] == 990;
    $racine = ($sftp ? 'sftp' : ($implicite ? 'ftps' : 'ftp')) . "://{$s['host']}:{$s['port']}";
    $options = [CURLOPT_USERPWD => $s['user'] . ':' . $s['pass']];
    if (str_contains($s['user'], ':')) {
        $options = [CURLOPT_USERNAME => $s['user'], CURLOPT_PASSWORD => $s['pass']];
    }
    if (!$sftp) {
        // shortcut: certificat FTP non vérifié, comme phploy (souvent au nom de l'hébergeur) ; à vérifier si les hôtes le permettent
        $options += [
            CURLOPT_USE_SSL => $s['scheme'] == 'ftps' ? CURLUSESSL_ALL : CURLUSESSL_TRY,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
        ];
        if (isset($s['passive']) && !$s['passive']) {
            $options[CURLOPT_FTPPORT] = '-';
        }
    }
    if ($local === null) {
        $options[CURLOPT_NOBODY] = true;
        $options[CURLOPT_QUOTE] = [$sftp ? 'rm "' . addcslashes($chemin, '"\\') . '"' : 'DELE ' . $chemin];
        $url = '/';
    }
    // FTP simple : chiffré si le serveur le propose, sinon en clair comme phploy
    foreach ($s['scheme'] == 'ftp' ? [[], [CURLOPT_USE_SSL => CURLUSESSL_NONE]] : [[]] as $essai) {
        if ($local !== null) {
            $h = fopen($local, 'rb');
            $options = [CURLOPT_UPLOAD => true, CURLOPT_INFILE => $h, CURLOPT_INFILESIZE => filesize($local)] + $options;
        }
        $c = curl($racine . $url, $essai + $options);
        if (curl_exec($c) !== false) {
            return true;
        }
        $erreur = curl_error($c);
    }
    throw new Exception("[{$s['nom']}] {$s['scheme']} : $erreur");
}

/** Même chose par la commande sftp, livrée avec macOS, Linux et Windows 10 */
function transfertSysteme(array $s, $chemin, $local)
{
    $q = fn($f) => '"' . addcslashes(str_replace('\\', '/', $f), '"') . '"';
    $lot = tempnam(sys_get_temp_dir(), 'sync');
    file_put_contents($lot, ($local === null ? 'rm ' : 'put ' . $q($local) . ' ') . $q($chemin) . "\n");

    // BatchMode=no avant -b : le mot de passe reste possible
    $cmd = ['sftp', '-q', '-P', (string)$s['port'], '-o', 'BatchMode=no', '-o', 'StrictHostKeyChecking=accept-new',
        '-o', 'NumberOfPasswordPrompts=1', '-o', 'ConnectTimeout=20'];
    $env = getenv();
    $reponse = null;
    if ($s['privkey']) {
        array_push($cmd, '-i', $s['privkey']);
    } elseif ($s['pass'] !== '') {
        array_push($cmd, '-o', 'PubkeyAuthentication=no');
    }
    if ($s['pass'] !== '' && PHP_OS_FAMILY != 'Windows') {
        // Le mot de passe passe par l'environnement : ni sur la ligne de commande, ni dans un fichier
        $reponse = tempnam(sys_get_temp_dir(), 'sync');
        file_put_contents($reponse, "#!/bin/sh\nprintf '%s\\n' \"\$SYNC_PASS\"\n");
        chmod($reponse, 0700);
        $env = ['SSH_ASKPASS' => $reponse, 'SSH_ASKPASS_REQUIRE' => 'force', 'SYNC_PASS' => $s['pass']] + $env;
    }
    array_push($cmd, '-b', $lot, $s['user'] . '@' . $s['host']);
    $p = @proc_open($cmd, [STDIN, ['pipe', 'w'], STDERR], $pipes, null, $env);
    if ($p) {
        stream_get_contents($pipes[1]);
    }
    $code = $p ? proc_close($p) : -1;
    unlink($lot);
    if ($reponse) {
        unlink($reponse);
    }
    if ($code) {
        throw new Exception("[{$s['nom']}] échec de la commande sftp ($code)");
    }
    return true;
}

/** Dépose l'agent sur un site */
function deposer(array &$s, $role, array $source = [])
{
    global $agents;
    $s['cle'] = bin2hex(random_bytes(32));
    $s['agent'] = 'sync-' . bin2hex(random_bytes(12)) . '.php';
    $constantes = ['SYNC_ROLE' => $role, 'SYNC_CLE' => hash('sha256', $s['cle'])];
    if ($source) {
        $constantes += ['SYNC_SOURCE_URL' => $source['url'] . '/' . $source['agent'], 'SYNC_SOURCE_CLE' => $source['cle']];
    }
    $php = "<?php\n";
    foreach ($constantes as $k => $v) {
        $php .= "define('$k', " . var_export($v, true) . ");\n";
    }
    $local = tempnam(sys_get_temp_dir(), 'sync');
    file_put_contents($local, $php . '?>' . file_get_contents(__DIR__ . '/sync-demo-agent.php'));
    echo "Dépôt de l'agent sur [{$s['nom']}]...\n";
    // Noté avant l'envoi : un dépôt interrompu est aussi nettoyé
    $agents[$role] = $s;
    try {
        transfert($s, $s['agent'], $local);
    } finally {
        unlink($local);
    }
}

function agent(array $s, $action, array $post = [])
{
    $c = curl($s['url'] . '/' . $s['agent'], [
        CURLOPT_POSTFIELDS => http_build_query($post + ['action' => $action]),
        CURLOPT_HTTPHEADER => ['X-Sync-Cle: ' . $s['cle'], 'Expect:'],
        CURLOPT_LOW_SPEED_LIMIT => 1,
        CURLOPT_LOW_SPEED_TIME => 300,
    ]);
    $brut = curl_exec($c);
    $res = json_decode(trim((string)$brut), true);
    if (isset($res['erreur'])) {
        throw new Exception("[{$s['nom']}] {$res['erreur']}");
    }
    if (empty($res['ok'])) {
        $code = curl_getinfo($c, CURLINFO_HTTP_CODE);
        $vers = curl_getinfo($c, CURLINFO_REDIRECT_URL);
        throw new Exception("[{$s['nom']}] pas de réponse valable de l'agent ($action) : HTTP $code " . curl_error($c)
            . ($vers ? "\nLe site redirige vers $vers : corriger url dans phploy.ini." : '')
            . ($code == 404 ? "\nurl et path de phploy.ini ne désignent pas le même dossier ?" : '')
            . ($code == 401 ? "\nMettre l'utilisateur et le mot de passe dans url." : '')
            . "\n" . substr(trim(strip_tags((string)$brut)), 0, 300));
    }
    return $res;
}

/** Répète une action découpée en plusieurs appels */
function boucle(array $s, $action, callable $avance)
{
    $etat = ['pos' => 0];
    do {
        $etat = agent($s, $action, $etat);
        $avance($etat);
    } while (!$etat['fini']);
    echo "\n";
}

function restaurer(array $cible)
{
    boucle($cible, 'restaurer', function ($e) {
        echo "\rRestauration de {$e['fichier']}... " . taille($e['pos']) . '   ';
    });
}

/** Retire les agents, même après une erreur */
function nettoyer()
{
    global $agents;
    foreach ($agents as $role => $s) {
        unset($agents[$role]);
        try {
            agent($s, 'fin');
        } catch (Exception $e) {
            try {
                transfert($s, $s['agent'], null);
            } catch (Exception $e) {
                fwrite(STDERR, "À SUPPRIMER à la main sur [{$s['nom']}], s'il existe : {$s['agent']}\n");
            }
        }
    }
}

$options = $chemins = [];
foreach (array_slice($argv, 1) as $a) {
    if (!str_starts_with($a, '--')) {
        $chemins[] = $a;
    } elseif (preg_match('/^--(simulation|oui|restaurer|source|cible)(?:=(.+))?$/', $a, $m)) {
        $options[$m[1]] = $m[2] ?? true;
    } else {
        stop("Option inconnue : $a");
    }
}
if (!extension_loaded('curl')) {
    stop("L'extension curl de PHP est nécessaire.");
}
$dossier = realpath($chemins[0] ?? '.');
if (count($chemins) > 1 || !$dossier || !is_file("$dossier/phploy.ini")) {
    stop('Usage : php tools/sync-demo.php /chemin/du/site  (avec un fichier phploy.ini)');
}
$ini = parse_ini_file("$dossier/phploy.ini", true);
if (!$ini) {
    stop('phploy.ini est illisible.');
}

$section = function ($option, $motif) use ($ini, $options) {
    if (isset($options[$option])) {
        if (!is_array($ini[$options[$option]] ?? null)) {
            stop("Section [{$options[$option]}] absente de phploy.ini.");
        }
        return $options[$option];
    }
    $noms = array_values(preg_grep($motif, array_keys(array_filter($ini, 'is_array'))));
    if (count($noms) != 1) {
        stop(($noms ? 'Plusieurs sections possibles : ' . implode(', ', $noms) : 'Aucune section trouvée')
            . ". Préciser --$option=nom parmi : " . implode(', ', array_keys($ini)));
    }
    return $noms[0];
};
$nomCible = $section('cible', '/^demo/i');
if (!preg_match('/demo|recette|test/i', $nomCible) || preg_match('/^prod/i', $nomCible)) {
    stop("Refus d'écrire sur [$nomCible] : la cible doit être une démo, une recette ou un test.");
}
$cible = serveur($dossier, $ini, $nomCible);
$source = isset($options['restaurer']) ? null : serveur($dossier, $ini, $section('source', '/^prod/i'));
if ($source && $source['nom'] == $cible['nom']) {
    stop('La source et la cible sont la même section.');
}

foreach (array_filter([$source, $cible]) as $s) {
    if (!preg_match('#^https?://[^/]+#', $s['url'])) {
        stop("Ajouter l'adresse du site dans la section [{$s['nom']}] de phploy.ini :\n  url = https://...");
    }
    if (str_starts_with($s['url'], 'http:') && !in_array(parse_url($s['url'], PHP_URL_HOST), ['localhost', '127.0.0.1'])) {
        if ($s === $source) {
            stop("[{$s['nom']}] : https est obligatoire, toute la base passe par cette adresse.");
        }
        echo "ATTENTION : [{$s['nom']}] est en http, les échanges avec la démo ne sont pas chiffrés.\n";
    }
}

$agents = [];
register_shutdown_function('nettoyer');
if (function_exists('pcntl_async_signals')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGINT, fn() => exit(130));
} elseif (function_exists('sapi_windows_set_ctrl_handler')) {
    sapi_windows_set_ctrl_handler(fn() => exit(130));
}

$confirmer = function ($question) use ($options) {
    if (!isset($options['oui'])) {
        echo "\n$question [o/N] ";
        if (!in_array(strtolower(trim((string)fgets(STDIN))), ['o', 'oui'])) {
            echo "Abandon, rien n'a été changé.\n";
            exit(1);
        }
    }
};

try {
    if (!$source) {
        deposer($cible, 'cible');
        $info = agent($cible, 'info');
        $confirmer("Remettre la dernière sauvegarde dans la base {$info['base']} de [{$cible['nom']}] ?");
        restaurer($cible);
        echo "Base restaurée.\n";
        exit(0);
    }

    deposer($source, 'source');
    $infoSource = agent($source, 'info');
    deposer($cible, 'cible', $source);
    $infoCible = agent($cible, 'info');

    $commun = agent($cible, 'marque');
    if ($commun['base'] || $commun['fichier']) {
        throw new Exception('ARRÊT : la source et la cible partagent ' . ($commun['base'] ? 'la même base' : 'le même dossier /fichier/') . '.');
    }

    echo "Comparaison des fichiers...\n";
    $f = agent($cible, 'comparer');
    $sansUrl = fn($s) => preg_replace('#//[^/@]*@#', '//', $s['url']);
    echo "\nSource : [{$source['nom']}] {$sansUrl($source)}  base {$infoSource['base']}, " . count($infoSource['tables']) . " tables\n";
    echo "Cible  : [{$cible['nom']}] {$sansUrl($cible)}  base {$infoCible['base']}, " . count($infoCible['tables']) . " tables\n";
    echo "Fichiers : {$f['copier']} à copier (" . taille($f['octets']) . "), {$f['supprimer']} à supprimer de la démo, {$f['fichiers']} en source\n";
    $vides = (array)$cible['sync_vides'];
    if ($inconnues = array_diff($vides, $infoSource['tables'])) {
        throw new Exception('sync_vides : table inconnue en source : ' . implode(', ', $inconnues));
    }
    if ($vides = array_unique(array_merge(array_intersect(VIDES, $infoSource['tables']), $vides))) {
        echo 'Tables copiées sans contenu : ' . implode(', ', $vides) . "\n";
    }
    if ($propres = array_diff($infoCible['tables'], $infoSource['tables'])) {
        echo 'Tables propres à la démo, conservées : ' . implode(', ', $propres) . "\n";
    }
    if ($f['ignores']) {
        echo "ATTENTION : {$f['ignores']} éléments ignorés dans /fichier/ (liens vers des dossiers, ou illisibles)\n";
    }
    if ($infoSource['routines']) {
        echo "ATTENTION : {$infoSource['routines']} procédures ou fonctions SQL en source, non copiées\n";
    }
    if ($f['libre'] && $f['octets'] > $f['libre']) {
        throw new Exception("Espace disque insuffisant sur la démo : " . taille($f['libre']) . ' libres.');
    }
    if (isset($options['simulation'])) {
        echo "\nSimulation : rien n'a été changé.\n";
        exit(0);
    }
    $confirmer("Remplacer la base et les fichiers de [{$cible['nom']}] ?");

    echo "\nTransfert de la base...\n";
    agent($cible, 'recevoir', ['vides' => implode(',', $vides)]);
    echo 'Sauvegarde de la base de démo : include/sync_demo/' . agent($cible, 'sauver')['fichier'] . "\n";
    try {
        boucle($cible, 'importer', function ($e) {
            echo "\rImport de la base... " . taille($e['pos']) . '   ';
        });
    } catch (Exception $e) {
        echo "\nÉchec de l'import : {$e->getMessage()}\n";
        try {
            restaurer($cible);
        } catch (Exception $e2) {
            throw new Exception("LA BASE DE DÉMO EST INCOMPLÈTE : {$e2->getMessage()}\nRelancer avec --restaurer.");
        }
        throw new Exception('La base de démo a été remise dans son état précédent.');
    }

    $u = parse_url($cible['url']);
    try {
        foreach (agent($cible, 'domaine', ['domaine' => strtolower($u['host']) . (isset($u['port']) ? ':' . $u['port'] : '')])['ajouts'] as $a) {
            echo "Domaine de démo ajouté : $a\n";
        }
    } catch (Exception $e) {
        echo "ATTENTION : domaine de démo non ajouté à rubrique_url. {$e->getMessage()}\n";
    }

    $faits = 0;
    if ($f['supprimer'] && ($n = agent($cible, 'supprimer')['echecs'])) {
        echo "ATTENTION : $n fichiers n'ont pas pu être supprimés de la démo (droits ?)\n";
    }
    boucle($cible, 'copier', function ($e) use (&$faits, $f) {
        $faits += $e['faits'];
        echo "\rCopie des fichiers... $faits / {$f['copier']}   ";
    });

    echo "Mises à jour de la base et caches (admin/post-push.php)...\n";
    $c = curl($cible['url'] . '/admin/post-push.php', [CURLOPT_POSTFIELDS => ['token' => $infoCible['jeton']], CURLOPT_TIMEOUT => 600]);
    $sortie = trim((string)curl_exec($c));
    $code = curl_getinfo($c, CURLINFO_HTTP_CODE);
    if ($code != 200) {
        echo "ATTENTION : post-push.php a répondu HTTP $code. Vider les caches et faire les mises à jour depuis l'administration,\n"
            . "ou définir \$_Gconfig['postPushToken'] dans le config.locale.php de la démo.\n";
    } else {
        echo preg_replace('/^/m', '  ', substr(strip_tags($sortie), -1500)) . "\n";
    }
    echo "\nSynchronisation terminée.\n";
} catch (Exception $e) {
    stop($e->getMessage());
}
