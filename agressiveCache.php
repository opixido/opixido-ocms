<?php

/**
 * On utilise l'agressive cache ?
 */
$agressiveUseCache = false;

/**
 * Nombre de secondes avant de forcer une regénération de la page
 */
$agressiveCacheFor = 3600 * 2;

/**
 * Par défaut on ne met pas en cache les frontAdmin ni les actions de déconnexion de compte
 */
$tabNoCache = array(
    '_action/editer', // Front admin, version de prévisu
    'laLogout', // Déconnexion d'ocms_login
    'jsvote', // Déconnexion d'ocms_login
    'mon-espace', // Déconnexion d'ocms_login
    'paiement_securise'  // Déconnexion d'ocms_login
    // ... Autres à ajouter en fonction des besoins
    // ... Pages avec affichage aléatoire
    // ... Pages avec contenu non maitrisé
    // ... Pages avec un contenu d'internaute
);

/**
 * Url complète de la page en cours
 */
$url = ('http://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']);

/**
 * Un hachage : l'URL ne doit jamais composer le chemin du fichier
 */
$agressiveFname = __DIR__ . '/include/cache_agr/' . hash('sha256', (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] == 'off' ? 'http' : 'https') . $url) . '.html';

$agressiveCacheContent = false;


/**
 * On démarre hélas obligatoirement la session maintenant pour récupérer l'info de connexion ou non ...
 * On peut le supprimer pour les sites sans ocms_login
 */
ini_set('session.gc_maxlifetime', 7200);
session_start();

/**
 * Vérification de la présence chaque élément d'un array $arr dans un string $word
 *
 * @param array $arr
 * @param string $word
 * @return bool Le string a été trouvé ou non
 */
function newarrayInWord($arr, $word)
{
    foreach ($arr as $v) {
        if (strstr($word, $v) !== false)
            return true;
    }
    return false;
}

/**
 * Si on est dans une page qu'on ne doit surtout pas cacher
 */
if (newarrayInWord($tabNoCache, $url)) {
    $agressiveUseCache = false;
}

/**
 * Si on cache, qu'on ne demande pas explicitement à ne pas cacher, qu'on est pas connecté, et qu'on a pas soumis de formulaire :
 */
if ($agressiveUseCache &&
    empty($_REQUEST['nocache']) &&
    empty($_REQUEST['_version']) &&
    empty($_SESSION['ocms_login']['utilisateur_id']) &&
    !count($_POST)
) {
    /**
     * Si le fichier de cache existe déjà on continue
     */
    if (is_file($agressiveFname)) {
        $mtime = filemtime($agressiveFname);
        /**
         * Si le fichier de cache date de moins de $agressiveCacheFor,
         * et est plus récent que la dernière modification de l'admin
         */
        $next = file_get_contents('./include/temoinnextcache');

        $t = !$next || time() <= $next;

        if ($mtime >= (time() - $agressiveCacheFor) && $mtime >= (filemtime('./include/temoinchange')) && $t) {
            /**
             * Headers et page. Sans le marqueur, le fichier est abîmé : on régénère la page
             */
            $cached = explode('---HEADERSEND--', file_get_contents($agressiveFname), 2);
            if (count($cached) == 2) {
                header('Content-Type: text/html; charset=utf-8');
                header('Last-Modified: ' . date('r', $mtime));
                header('Expires: ' . date('r', $mtime + $agressiveCacheFor));
                foreach (explode("\n", $cached[0]) as $v) {
                    header($v);
                }
                echo $cached[1];
                die();
            }
        } else if (!$t) {
            file_put_contents('./include/temoinchange', date('c'));
        }
    }

    /**
     * Enregistrement dans un fichier de cache de l'ensemble de la page à la fin de sa génération
     */
    function agressiveCacheShutdown()
    {

        global $agressiveUseCache, $agressiveFname, $site;
        if ($agressiveUseCache && $agressiveFname && http_response_code() == 200 && !$site->isCurrent404) {

            $content = ob_get_contents();
            global $agressiveCacheContent;
            if ($agressiveCacheContent !== false) {
                $content = $agressiveCacheContent;
            }

            if ($content && strlen($content) > 1) {
                $hds = headers_list();
                $heads = '';
                foreach ($hds as $v) {
                    if (strstr(strtolower($v), 'set-cookie') === false) {
                        $heads .= $v . "\n";
                    }
                }
                $heads .= 'X-cache: Agressive';


                // Écriture puis renommage : un visiteur ne lit jamais un fichier incomplet
                $tmp = $agressiveFname . uniqid('.', true);
                if (file_put_contents($tmp, $heads . '---HEADERSEND--' . $content) !== false) {
                    rename($tmp, $agressiveFname);
                }
            }
        }
    }

    /**
     * Appel automatique en fin de script
     */
    register_shutdown_function('agressiveCacheShutdown');

    /**
     * On commence à loggé afin de mettre en cache à la fin du script ...
     */
    ob_start();
} else {
    /**
     * Sinon on utilise pas le cache et on ne met pas en cache le résultat
     * On pourrait tout aussi bien supprimer ce bloc
     * Mais comme je suis bavard ça me fait plaisir ...
     */
    $agressiveUseCache = false;
}
