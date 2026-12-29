<?php

/**
 * Partie distante de tools/sync-demo.php : déposée à la racine du site le temps de la synchronisation, puis supprimée.
 *
 * Inerte sans les constantes SYNC_* ajoutées à l'envoi. Sur la source, seules les actions de lecture existent.
 * Syntaxe PHP 5.6 : les sites ne sont pas tous à jour.
 */
if (!defined('SYNC_ROLE')) {
    die();
}
if (time() - filemtime(__FILE__) > 12 * 3600) {
    @unlink(__FILE__);
    die();
}
if (!isset($_SERVER['HTTP_X_SYNC_CLE']) || !hash_equals(SYNC_CLE, hash('sha256', $_SERVER['HTTP_X_SYNC_CLE']))) {
    header('HTTP/1.1 403 Forbidden');
    die();
}

define('SYNC_FICHIER', __DIR__ . '/fichier');
define('SYNC_TRAVAIL', __DIR__ . '/include/sync_demo');
/** Première ligne des fichiers SQL, en .php : illisibles par le web même sans .htaccess */
define('SYNC_ENTETE', "<?php die; ?>\n");
/** Fin d'une requête. Les données n'ont jamais de vrai saut de ligne, elles ne peuvent pas contenir cette ligne */
define('SYNC_SEP', "-- @@\n");
/** Durée d'un appel, et taille d'un lot de fichiers : à l'abri des limites des hébergeurs */
define('SYNC_DUREE', 15);
define('SYNC_LOT', 8388608);

// Même ordre que genBase::includeConfig(). Portée globale obligatoire : config.locale.php y pose $_bdd_*
define('IN_ADMIN', true);
ob_start();
foreach (array('config.server.php', 'config.locale.php') as $sync_f) {
    if (is_file(__DIR__ . '/include/config/' . $sync_f)) {
        include_once __DIR__ . '/include/config/' . $sync_f;
    }
}
while (ob_get_level()) {
    ob_end_clean();
}

ini_set('display_errors', '0');
@set_time_limit(0);
ignore_user_abort(false);
if (function_exists('apache_setenv')) {
    @apache_setenv('no-gzip', '1');
}
@ini_set('zlib.output_compression', '0');
header('Content-Type: application/octet-stream');
header('Cache-Control: no-store');
header('X-Accel-Buffering: no');

register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR))) {
        sync_repondre(array('erreur' => $e['message']));
    }
});

function sync_repondre($donnees)
{
    echo json_encode($donnees, JSON_PARTIAL_OUTPUT_ON_ERROR);
}

/** Des espaces, sans effet sur le JSON, pour que la connexion ne soit pas coupée pendant une longue étape */
function sync_patienter()
{
    static $dernier = 0;
    if (time() - $dernier >= 5) {
        $dernier = time();
        echo str_repeat(' ', 4096);
        flush();
    }
}

function sync_post($nom)
{
    return isset($_POST[$nom]) ? $_POST[$nom] : '';
}

function sync_bdd()
{
    global $_bdd_host, $_bdd_type, $_bdd_pwd, $_bdd_bdd, $_bdd_user;
    static $db;
    if ($db) {
        return $db;
    }
    if (empty($_bdd_bdd)) {
        throw new Exception('Aucune base définie par config.server.php / config.locale.php');
    }
    if (stripos($_bdd_type, 'mysql') === false) {
        throw new Exception("Base de type $_bdd_type non gérée");
    }
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $port = null;
    $hote = $_bdd_host;
    if (preg_match('/^([^:]+):(\d+)$/', $hote, $m)) {
        $hote = $m[1];
        $port = (int)$m[2];
    }
    $db = new mysqli($hote, $_bdd_user, $_bdd_pwd, $_bdd_bdd, $port);
    $db->set_charset('utf8mb4');
    $db->query("SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO,ALLOW_INVALID_DATES'");
    $db->query('SET SESSION foreign_key_checks = 0, unique_checks = 0, net_write_timeout = 600');
    return $db;
}

function sync_colonne($sql, $col = 0)
{
    $res = array();
    $q = sync_bdd()->query($sql);
    while ($r = $q->fetch_array(MYSQLI_BOTH)) {
        $res[] = $r[$col];
    }
    return $res;
}

function sync_nom($nom)
{
    return '`' . str_replace('`', '``', $nom) . '`';
}

/** Tables (ou vues) de la base */
function sync_tables($type)
{
    return sync_colonne("SHOW FULL TABLES WHERE Table_type = '$type'");
}

/** Écrit toute la base par $ecrire ; seule la structure des tables de $vides est écrite */
function sync_dump($ecrire, array $vides)
{
    $db = sync_bdd();
    $db->query('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $db->query('START TRANSACTION WITH CONSISTENT SNAPSHOT');
    $requete = function ($sql) use ($ecrire) {
        call_user_func($ecrire, $sql . ";\n" . SYNC_SEP);
    };
    $sansDefiner = function ($sql) {
        return preg_replace('/\sDEFINER\s*=\s*(`[^`]*`|\S+?)@(`[^`]*`|\S+)/', '', $sql, 1);
    };

    // Toutes supprimées avant d'en créer une : une clé étrangère vers une table à l'ancienne structure serait refusée
    $tables = sync_tables('BASE TABLE');
    foreach ($tables as $table) {
        $requete('DROP TABLE IF EXISTS ' . sync_nom($table));
    }
    foreach ($tables as $table) {
        $t = sync_nom($table);
        $creation = sync_colonne("SHOW CREATE TABLE $t", 1);
        $requete($creation[0]);
        if (in_array($table, $vides)) {
            continue;
        }

        $cols = array();
        $q = $db->query("SHOW COLUMNS FROM $t");
        while ($c = $q->fetch_assoc()) {
            // Les colonnes calculées ne s'insèrent pas
            if (!preg_match('/\b(VIRTUAL|STORED|PERSISTENT)\b/i', $c['Extra'])) {
                $cols[] = sync_nom($c['Field']);
            }
        }
        $cols = implode(', ', $cols);

        $q = $db->query("SELECT $cols FROM $t", MYSQLI_USE_RESULT);
        $champs = $q->fetch_fields();
        $lot = '';
        while ($ligne = $q->fetch_row()) {
            foreach ($ligne as $i => $v) {
                $c = $champs[$i];
                if ($v === null) {
                    $ligne[$i] = 'NULL';
                } elseif (in_array($c->type, array(0, 1, 2, 3, 4, 5, 8, 9, 13, 16, 246))) {
                    // Nombres, YEAR et BIT
                    $ligne[$i] = $v;
                } elseif ($c->charsetnr == 63 && $c->type >= 249 && $v !== '') {
                    // Binaire et géométrie
                    $ligne[$i] = '0x' . bin2hex($v);
                } else {
                    $ligne[$i] = "'" . $db->real_escape_string($v) . "'";
                }
            }
            $lot .= ($lot === '' ? "INSERT INTO $t ($cols) VALUES " : ',') . '(' . implode(',', $ligne) . ')';
            if (strlen($lot) > 200000) {
                $requete($lot);
                $lot = '';
            }
        }
        $q->free();
        if ($lot !== '') {
            $requete($lot);
        }
    }

    // Une vue peut en utiliser une autre : celles qui ne dépendent plus de rien d'abord
    $vues = array();
    foreach (sync_tables('VIEW') as $vue) {
        $creation = sync_colonne('SHOW CREATE VIEW ' . sync_nom($vue), 1);
        $vues[$vue] = $sansDefiner($creation[0]);
    }
    while ($vues) {
        $pretes = array_filter($vues, function ($sql) use ($vues) {
            $n = 0;
            foreach ($vues as $nom => $x) {
                $n += strpos($sql, sync_nom($nom)) !== false;
            }
            return $n <= 1;
        });
        foreach ($pretes ? $pretes : $vues as $vue => $sql) {
            $requete('DROP VIEW IF EXISTS ' . sync_nom($vue));
            $requete($sql);
            unset($vues[$vue]);
        }
    }

    foreach (sync_colonne('SHOW TRIGGERS') as $trigger) {
        $creation = sync_colonne('SHOW CREATE TRIGGER ' . sync_nom($trigger), 2);
        $requete($sansDefiner($creation[0]));
    }
    call_user_func($ecrire, "-- FIN\n");
    $db->query('COMMIT');
}

/** Exécute un fichier SQL à partir de $pos, pendant SYNC_DUREE ; rend la nouvelle position */
function sync_importer($fichier, $pos)
{
    $db = sync_bdd();
    $h = fopen($fichier, 'rb');
    fseek($h, max($pos, strlen(SYNC_ENTETE)));
    $fin = time() + SYNC_DUREE;
    $sql = '';
    while (($l = fgets($h)) !== false) {
        if ($l === SYNC_SEP) {
            try {
                $db->query($sql);
            } catch (Exception $e) {
                throw new Exception($e->getMessage() . ' — ' . substr($sql, 0, 150));
            }
            $sql = '';
            if (time() >= $fin) {
                return array('pos' => ftell($h), 'fini' => false);
            }
        } else {
            $sql .= $l;
        }
    }
    if ($sql !== "-- FIN\n") {
        throw new Exception('Fichier SQL incomplet : ' . basename($fichier));
    }
    return array('pos' => ftell($h), 'fini' => true);
}

/** Appelle $f(chemin relatif, taille, date) pour chaque fichier de /fichier/ ; rend le nombre d'éléments ignorés */
function sync_parcourir($f, $sous = '')
{
    $dossier = SYNC_FICHIER . ($sous === '' ? '' : '/' . $sous);
    $h = opendir($dossier);
    if (!$h) {
        throw new Exception('Dossier illisible : fichier/' . $sous);
    }
    $ignores = 0;
    while (($nom = readdir($h)) !== false) {
        if ($nom === '.' || $nom === '..') {
            continue;
        }
        $rel = ($sous === '' ? '' : $sous . '/') . $nom;
        $abs = SYNC_FICHIER . '/' . $rel;
        if (is_dir($abs) && !is_link($abs)) {
            $ignores += sync_parcourir($f, $rel);
        } elseif (is_file($abs) && is_readable($abs)) {
            call_user_func($f, $rel, filesize($abs), filemtime($abs));
        } else {
            $ignores++;
        }
    }
    closedir($h);
    return $ignores;
}

function sync_chemin($rel)
{
    if ($rel === '' || strpos($rel, "\0") !== false || preg_match('#(^|[/\\\\])\.\.?([/\\\\]|$)#', $rel)) {
        throw new Exception('Chemin refusé : ' . $rel);
    }
    return SYNC_FICHIER . '/' . $rel;
}

/** Appelle l'agent de la source ; la réponse va dans le fichier ouvert $h, ou est rendue */
function sync_source($action, array $post, $h = null)
{
    $c = curl_init(SYNC_SOURCE_URL);
    $post['action'] = $action;
    $options = array(
        CURLOPT_POSTFIELDS => http_build_query($post),
        CURLOPT_HTTPHEADER => array('X-Sync-Cle: ' . SYNC_SOURCE_CLE, 'Expect:'),
        CURLOPT_CONNECTTIMEOUT => 20,
        CURLOPT_LOW_SPEED_LIMIT => 1,
        CURLOPT_LOW_SPEED_TIME => 300,
        CURLOPT_NOPROGRESS => false,
        CURLOPT_PROGRESSFUNCTION => function () {
            sync_patienter();
            return 0;
        },
    );
    $options[$h ? CURLOPT_FILE : CURLOPT_RETURNTRANSFER] = $h ? $h : true;
    curl_setopt_array($c, $options);
    $res = curl_exec($c);
    $code = curl_getinfo($c, CURLINFO_HTTP_CODE);
    if ($res === false || $code != 200) {
        throw new Exception("La démo n'a pas pu lire la source ($action) : HTTP $code " . curl_error($c)
            . ($h || !$res ? '' : ' ' . substr($res, 0, 300)));
    }
    return $res;
}

/** Dernière ligne d'un fichier reçu ou sauvegardé, qui prouve qu'il est entier */
function sync_fin($fichier)
{
    $h = fopen($fichier, 'rb');
    fseek($h, -min(500, filesize($fichier)), SEEK_END);
    $fin = stream_get_contents($h);
    fclose($h);
    if (!preg_match('/^-- FIN.*\n\z/m', $fin, $m)) {
        throw new Exception('Fichier incomplet (' . basename($fichier) . ') : ' . $fin);
    }
    return $m[0];
}

/** Reçoit un fichier de la source, et vérifie qu'il est arrivé entier */
function sync_recevoir($action, array $post, $fichier)
{
    $h = fopen($fichier, 'wb');
    fwrite($h, SYNC_ENTETE);
    sync_source($action, $post, $h);
    fclose($h);
    return sync_fin($fichier);
}

/** Sauvegardes de la base de démo, de la plus ancienne à la plus récente */
function sync_sauvegardes()
{
    $res = glob(SYNC_TRAVAIL . '/base-*.sql.php');
    sort($res);
    return $res;
}

function sync_action_source($action)
{
    switch ($action) {
        case 'info':
            return sync_info();

        case 'marque':
            // Un repère posé par la démo est visible ici : les deux sites partagent leur base ou leurs fichiers
            return array(
                'base' => in_array(sync_post('marque'), sync_tables('BASE TABLE')),
                'fichier' => is_file(sync_chemin(sync_post('marque'))),
            );

        case 'dump':
            $vides = array_filter(explode(',', sync_post('vides')));
            sync_dump(function ($txt) {
                echo $txt;
            }, $vides);
            return null;

        case 'liste':
            if (!is_dir(SYNC_FICHIER)) {
                throw new Exception('Pas de dossier /fichier/ sur la source');
            }
            $ignores = sync_parcourir(function ($rel, $taille, $date) {
                echo $taille . ' ' . $date . ' ' . rawurlencode($rel) . "\n";
            });
            echo "-- FIN $ignores\n";
            return null;

        case 'lire':
            $lot = array();
            foreach (explode("\n", sync_post('lot')) as $l) {
                list($pos, $long, $taille, $rel) = explode(' ', $l);
                $abs = sync_chemin(rawurldecode($rel));
                if (!is_file($abs) || filesize($abs) != $taille) {
                    header('HTTP/1.1 409 Conflict');
                    echo 'fichier modifié pendant la synchronisation, à relancer : ' . rawurldecode($rel);
                    return null;
                }
                $lot[] = array($abs, $pos, $long);
            }
            foreach ($lot as $l) {
                if ($l[2] > 0) {
                    echo file_get_contents($l[0], false, null, (int)$l[1], (int)$l[2]);
                }
            }
            return null;
    }
    throw new Exception('Action inconnue : ' . $action);
}

function sync_info()
{
    global $_bdd_bdd, $_Gconfig;
    $res = array(
        'php' => PHP_VERSION,
        'base' => $_bdd_bdd,
        'tables' => sync_tables('BASE TABLE'),
        'routines' => count(sync_colonne('SELECT ROUTINE_NAME FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()')),
    );
    if (SYNC_ROLE == 'cible') {
        $res['jeton'] = isset($_Gconfig['postPushToken']) ? $_Gconfig['postPushToken'] : '';
    }
    return $res;
}

function sync_action_cible($action)
{
    if (!is_dir(SYNC_TRAVAIL) && !mkdir(SYNC_TRAVAIL, 0700, true)) {
        throw new Exception('Écriture impossible dans include/');
    }
    file_put_contents(SYNC_TRAVAIL . '/.htaccess', "Deny from all\n");
    $prod = SYNC_TRAVAIL . '/source.sql.php';
    $liste = SYNC_TRAVAIL . '/liste.php';
    $aCopier = SYNC_TRAVAIL . '/a-copier.php';
    $aSupprimer = SYNC_TRAVAIL . '/a-supprimer.php';

    switch ($action) {
        case 'info':
            if (!function_exists('curl_init')) {
                throw new Exception("L'extension curl manque");
            }
            return sync_info();

        case 'marque':
            // Seule écriture faite avant de savoir si les deux sites sont bien distincts
            if (!is_dir(SYNC_FICHIER)) {
                mkdir(SYNC_FICHIER, 0755);
            }
            $marque = 'sync_demo_' . bin2hex(openssl_random_pseudo_bytes(8));
            $db = sync_bdd();
            try {
                $db->query("CREATE TABLE $marque (id INT)");
                if (file_put_contents(SYNC_FICHIER . '/' . $marque, 'x') === false) {
                    throw new Exception('Écriture impossible dans /fichier/');
                }
                $vu = json_decode(trim(sync_source('marque', array('marque' => $marque))), true);
            } catch (Exception $e) {
                $vu = $e;
            }
            $db->query("DROP TABLE IF EXISTS $marque");
            @unlink(SYNC_FICHIER . '/' . $marque);
            if ($vu instanceof Exception) {
                throw $vu;
            }
            if (!isset($vu['base'], $vu['fichier'])) {
                throw new Exception('Réponse inattendue de la source' . (isset($vu['erreur']) ? ' : ' . $vu['erreur'] : ''));
            }
            return $vu;

        case 'comparer':
            $fin = sync_recevoir('liste', array(), $liste);
            $source = array();
            $h = fopen($liste, 'rb');
            fgets($h);
            while (($l = fgets($h)) !== false) {
                if (strpos($l, '-- FIN') !== 0) {
                    list($taille, $date, $rel) = explode(' ', rtrim($l));
                    $source[$rel] = array($taille, $date);
                }
            }
            fclose($h);
            $nb = count($source);
            $s = fopen($aSupprimer, 'wb');
            $nbSuppr = 0;
            $liens = sync_parcourir(function ($rel, $taille, $date) use (&$source, $s, &$nbSuppr) {
                sync_patienter();
                $cle = rawurlencode($rel);
                if (!isset($source[$cle])) {
                    fwrite($s, $cle . "\n");
                    $nbSuppr++;
                } elseif ($source[$cle][0] == $taille && $source[$cle][1] == $date) {
                    unset($source[$cle]);
                }
            });
            fclose($s);
            if (!$nb && $nbSuppr) {
                throw new Exception('/fichier/ est vide sur la source : arrêt, pour ne pas vider celui de la démo');
            }
            $h = fopen($aCopier, 'wb');
            $octets = 0;
            foreach ($source as $rel => $x) {
                fwrite($h, $x[0] . ' ' . $x[1] . ' ' . $rel . "\n");
                $octets += $x[0];
            }
            fclose($h);
            return array(
                'fichiers' => $nb, 'copier' => count($source), 'octets' => $octets, 'supprimer' => $nbSuppr,
                'ignores' => (int)substr($fin, 7) + $liens, 'libre' => @disk_free_space(SYNC_FICHIER),
            );

        case 'recevoir':
            sync_recevoir('dump', array('vides' => sync_post('vides')), $prod);
            return array('octets' => filesize($prod));

        case 'sauver':
            $f = SYNC_TRAVAIL . '/base-' . date('Ymd-His') . '-' . bin2hex(openssl_random_pseudo_bytes(4)) . '.sql.php';
            $h = fopen($f . '.tmp', 'wb');
            $ecrire = function ($txt) use ($h) {
                if (fwrite($h, $txt) !== strlen($txt)) {
                    throw new Exception('Sauvegarde impossible : disque plein ?');
                }
                sync_patienter();
            };
            $ecrire(SYNC_ENTETE);
            sync_dump($ecrire, array());
            fclose($h);
            rename($f . '.tmp', $f);
            return array('fichier' => basename($f));

        case 'importer':
            return sync_importer($prod, (int)sync_post('pos'));

        case 'domaine':
            return array('ajouts' => sync_domaine(sync_post('domaine')));

        case 'restaurer':
            $f = sync_sauvegardes();
            if (!$f) {
                throw new Exception('Aucune sauvegarde sur la démo');
            }
            sync_fin(end($f));
            if (!sync_post('pos')) {
                // La sauvegarde est complète : on repart d'une base vide, sans les tables venues de la source
                foreach (sync_tables('VIEW') as $vue) {
                    sync_bdd()->query('DROP VIEW ' . sync_nom($vue));
                }
                foreach (sync_tables('BASE TABLE') as $table) {
                    sync_bdd()->query('DROP TABLE ' . sync_nom($table));
                }
            }
            return sync_importer(end($f), (int)sync_post('pos')) + array('fichier' => basename(end($f)));

        case 'supprimer':
            $echecs = 0;
            foreach (file($aSupprimer, FILE_IGNORE_NEW_LINES) as $rel) {
                $rel = rawurldecode($rel);
                $echecs += !@unlink(sync_chemin($rel));
                // Dossiers devenus vides
                while (($rel = dirname($rel)) !== '.' && @rmdir(sync_chemin($rel))) {
                }
                sync_patienter();
            }
            return array('echecs' => $echecs);

        case 'copier':
            return sync_copier($aCopier, (int)sync_post('pos'), (int)sync_post('dans'));

        case 'fin':
            foreach (array($prod, $liste, $aCopier, $aSupprimer) as $f) {
                @unlink($f);
            }
            array_map('unlink', glob(SYNC_TRAVAIL . '/*.tmp'));
            // Les 3 dernières sauvegardes sont gardées
            array_map('unlink', array_slice(sync_sauvegardes(), 0, -3));
            return array();
    }
    throw new Exception('Action inconnue : ' . $action);
}

/**
 * Ajoute le domaine de la démo à rubrique_url, dans toutes les langues, pour le siteroot n°1 et son autre version
 * (brouillon ou en ligne). genUrlV4::getSiteRoot() cherche « ;domaine; ». Rend les valeurs modifiées
 */
function sync_domaine($domaine)
{
    $db = sync_bdd();
    $urls = $version = array();
    foreach (sync_colonne('SHOW COLUMNS FROM s_rubrique') as $col) {
        if (preg_match('/^rubrique_url(_|$)/', $col)) {
            $urls[] = $col;
        } elseif ($col == 'ocms_version' || $col == 'fk_rubrique_version_id') {
            $version[] = " OR $col = 1";
        }
    }
    $lignes = $db->query("SELECT * FROM s_rubrique WHERE rubrique_type = 'siteroot' AND (rubrique_id = 1"
        . implode('', $version) . ') ORDER BY rubrique_id')->fetch_all(MYSQLI_ASSOC);
    if (!$urls || !$lignes) {
        throw new Exception('siteroot n°1 introuvable dans s_rubrique');
    }
    // Une valeur trop longue doit être refusée, pas tronquée
    $db->query("SET SESSION sql_mode = 'STRICT_ALL_TABLES,ALLOW_INVALID_DATES'");
    $ajouts = array();
    foreach ($lignes as $r) {
        foreach ($urls as $col) {
            if (stripos((string)$r[$col], ";$domaine;") !== false) {
                continue;
            }
            // Les domaines déjà présents sont gardés, même s'il manquait des « ; »
            $domaines = array_filter(array_map('trim', explode(';', (string)$r[$col])), function ($d) use ($domaine) {
                return $d !== '' && strcasecmp($d, $domaine);
            });
            $domaines[] = $domaine;
            $valeur = ';' . implode(';', $domaines) . ';';
            $db->query('UPDATE s_rubrique SET ' . sync_nom($col) . " = '" . $db->real_escape_string($valeur)
                . "' WHERE rubrique_id = " . (int)$r['rubrique_id']);
            $ajouts[] = "rubrique $r[rubrique_id], $col : $valeur";
        }
    }
    return $ajouts;
}

/** Copie des fichiers pendant SYNC_DUREE ; $pos : ligne de la liste, $dans : position dans ce fichier */
function sync_copier($aCopier, $pos, $dans)
{
    $h = fopen($aCopier, 'rb');
    fseek($h, $pos);
    $limite = time() + SYNC_DUREE;
    $faits = 0;
    while (time() < $limite) {
        $lot = array();
        $total = 0;
        while ($total < SYNC_LOT && count($lot) < 200 && ($l = fgets($h)) !== false) {
            list($taille, $date, $rel) = explode(' ', rtrim($l));
            $long = min($taille - $dans, SYNC_LOT - $total);
            $lot[] = array($dans, $long, $taille, $rel, $date);
            $total += $long;
            if ($dans + $long < $taille) {
                // Gros fichier : la suite au prochain lot
                $dans += $long;
                fseek($h, $pos);
                break;
            }
            $dans = 0;
            $pos = ftell($h);
        }
        if (!$lot) {
            return array('pos' => $pos, 'dans' => 0, 'faits' => $faits, 'fini' => true);
        }
        $contenu = sync_source('lire', array('lot' => implode("\n", array_map(function ($x) {
            return "$x[0] $x[1] $x[2] $x[3]";
        }, $lot))));
        if (strlen($contenu) != $total) {
            throw new Exception('Lot de fichiers incomplet : ' . substr($contenu, 0, 300));
        }
        $lu = 0;
        foreach ($lot as $x) {
            $dest = sync_chemin(rawurldecode($x[3]));
            if (!is_dir(dirname($dest)) && !mkdir(dirname($dest), 0755, true)) {
                throw new Exception('Création impossible : ' . dirname($dest));
            }
            // Le fichier en place n'est remplacé qu'une fois la copie entière
            $part = $dest . '.sync-part';
            $p = fopen($part, 'cb');
            if (!$p) {
                throw new Exception('Écriture impossible : ' . $dest);
            }
            ftruncate($p, $x[0]);
            fseek($p, $x[0]);
            if (fwrite($p, substr($contenu, $lu, $x[1])) !== (int)$x[1]) {
                throw new Exception('Écriture impossible, disque plein ? ' . $dest);
            }
            fclose($p);
            $lu += $x[1];
            if ($x[0] + $x[1] == $x[2]) {
                touch($part, (int)$x[4]);
                if (!rename($part, $dest)) {
                    throw new Exception('Remplacement impossible : ' . $dest);
                }
                $faits++;
            }
        }
    }
    return array('pos' => $pos, 'dans' => $dans, 'faits' => $faits, 'fini' => false);
}

try {
    $sync_action = sync_post('action');
    if ($sync_action == 'fin') {
        unlink(__FILE__);
    }
    if (SYNC_ROLE == 'cible') {
        $sync_res = sync_action_cible($sync_action);
    } else {
        $sync_res = $sync_action == 'fin' ? array() : sync_action_source($sync_action);
    }
    if ($sync_res !== null) {
        sync_repondre($sync_res + array('ok' => true));
    }
} catch (Exception $e) {
    sync_repondre(array('erreur' => $e->getMessage()));
}
