<?php

global $isTopNavRub, $noCopyTable, $tab_noCopyField, $tabForms, $uploadRep, $relations, $relinv, $tablerel, $searchField, $specialUpload, $previewField, $orderFields, $adminMenus, $rteFields, $neededFields, $neededSymbol, $uploadFields, $mailFields, $validateFields, $adminInfos, $gs_roles, $gs_actions, $formsRep, $frontAdminTrads, $gr_on, $rootId, $homeId, $headRootId, $footRootId, $basePath, $baseWebPath, $lexiqueId, $languages, $google_key, $_Gconfig, $adminTypesToMail, $functionField, $multiVersionField, $_Gconfig;


$_SESSION['cache'][UNIQUE_SITE] = [];

header('Content-Type: text/html; charset=utf-8');

define('RTYPE_SITEROOT', 'siteroot');
define('RTYPE_MENUROOT', 'menuroot');
define('RTYPE_LINK', 'link');

define('VERSION_FIELD', 'fk_version');
define('MULTIVERSION_FIELD', 'ocms_version');
define('MULTIVERSION_FIELDNAME', 'ocms_version_name');
define('MULTIVERSION_STATE', 'ocms_etat');

define('MV_STATE_DRAFT', 'brouillon');
define('MV_STATE_ONLINE', 'en_ligne');
define('MV_STATE_OFFLINE', 'publiable');
define('MV_STATE_ARCHIVE', 'archive');


define('ONLINE_FIELD', 'en_ligne');

/**
 * Les constantes sont sensibles à la casse : certains fichiers utilisent crypto_key, d'autres CRYPTO_KEY.
 * Chaque site ne définit généralement que crypto_key (config.server.php) : on crée l'alias manquant.
 */
if (defined('crypto_key') && !defined('CRYPTO_KEY')) {
    define('CRYPTO_KEY', constant('crypto_key'));
} elseif (defined('CRYPTO_KEY') && !defined('crypto_key')) {
    define('crypto_key', constant('CRYPTO_KEY'));
}

define('crypto_cipher', 'rijndael-256');
define('crypto_mode', 'cbc');

if (!defined('SEP')) {
    define('SEP', DIRECTORY_SEPARATOR);
}
if (!defined('ADMIN_FOLDER_NAME')) {
    define('ADMIN_FOLDER_NAME', 'admin');
}

$_Gconfig['relOne'] = [];


/**
 * Quel champs pour la date de mise a jour
 */
$_Gconfig['field_date_maj'] = 'ocms_date_modif';
$_Gconfig['field_date_crea'] = 'ocms_date_crea';
$_Gconfig['field_date_online'] = 'ocms_date_online';
$_Gconfig['field_date_offline'] = 'ocms_date_offline';


$_Gconfig['noCopyField'] = [VERSION_FIELD, ONLINE_FIELD, MULTIVERSION_FIELD, MULTIVERSION_FIELDNAME, MULTIVERSION_STATE, $_Gconfig['field_date_maj'], $_Gconfig['field_date_crea'], 's_rubrique.sousrubriques', 'rubrique_ordre'];

/* Vrai debut de configuration */

$uploadRep = "fichier/";
$basePath = $_Gconfig['basePath'];
$baseWebPath = $_Gconfig['baseWebPath'];


$_Gconfig['cacheGlobales'] = ['recursDone', 'tabUrl', 'urlCached'];
$_Gconfig['field_creator'] = 'ocms_creator';

/**
 * Liste des caches à vider
 */
$_Gconfig['cachePaths']['cms'] = INCLUDE_PATH . '/cache/';
$_Gconfig['cachePaths']['pages'] = INCLUDE_PATH . '/cache_agr/';
$_Gconfig['cachePaths']['thumbs'] = $_Gconfig['basePath'] . '/thumb/cache/';
$_Gconfig['cachePaths']['css'] = $_Gconfig['basePath'] . '/c/';
$_Gconfig['cachePaths']['admincss'] = $_Gconfig['basePath'] . '/' . ADMIN_FOLDER_NAME . '/c/';


/**
 * TABFORMS
 * $tabForms['TABLE']['pages'] = array(FORMULAIRES);
 * $tabForms['TABLE']['titre'] = array(CHAMPS);
 */
$tabForms = [];
$tabForms['s_rubrique']['pages'] = [
    'contenu' => ['form.rubrique.contenu.php'],
    'referencement' => ['form.rubrique.referencement.php'],
    'proprietes' => ['form.rubrique.proprietes.php'],
    'new' => ['form.rubrique.new.php']
];
//,'form.rubrique3.php','form.rubrique5.php','form.rubrique6.php','form.rubrique7.php'
$tabForms['s_rubrique']['titre'] = ['rubrique_titre'];

$tabForms['s_plugin']['titre'] = ['plugin_nom', 'plugin_actif'];
$tabForms['s_plugin']['pages'] = ['form.plugin.php'];

$tabForms['s_gabarit']['pages'] = ['form.gabarit.php'];
$tabForms['s_gabarit']['titre'] = ['gabarit_titre'];

$tabForms['s_admin']['pages'] = ['form.admin.php', 'admin_droits_specifiques' => 'form.admin2.php'];
$tabForms['s_admin']['titre'] = ['admin_nom'];


$tabForms['s_paragraphe']['pages'] = ['paragraphe' => ['type' => 'form.paragraphe.type.php', 'champs' => 'form.paragraphe.champs.php']];
$tabForms['s_paragraphe']['titre'] = ['paragraphe_titre', 'paragraphe_contenu', 'fk_para_type_id', 'paragraphe_img_1']; //,'paragraphe_ordre'


$tabForms['s_para_type']['pages'] = ['form.s_para_type.php'];
$tabForms['s_para_type']['titre'] = ['para_type_titre'];


$tabForms['s_trad']['pages'] = ['form.trad.php'];
$tabForms['s_trad']['titre'] = ['trad_id', 'trad'];


$tabForms['s_admin_trad']['pages'] = ['form.admin_trad.php'];
$tabForms['s_admin_trad']['titre'] = ['admin_trad_id', 'admin_trad'];

$tabForms['s_param']['pages'] = ['form.param.php'];
$tabForms['s_param']['titre'] = ['param_id', 'param_description', 'param_valeur'];


$tabForms['s_role']['pages'] = ['form.s_role.php'];
$tabForms['s_role']['titre'] = ['role_nom'];


$tabForms['s_role_table']['pages'] = ['form.admin_role_table.php'];
$tabForms['s_role_table']['titre'] = ['role_table_table'];


/**
 * Quand on modifie le champ X on reload le formulaire
 *
 * $_Gconfig['reloadOnChange'] = array('TABLE.CHAMP');
 */
$_Gconfig['reloadOnChange'] = ['s_rubrique.fk_gabarit_id', 's_rubrique.rubrique_type'];


/**
 *  On definit les relations
 *  simples (clef externe)
 *
 *  $relations['TABLE']['FK_CHAMP'] = 'FK_TABLE';
 */
$relations = [];
$relations['s_rubrique']['fk_gabarit_id'] = 's_gabarit';
$relations['s_rubrique']['fk_rubrique_id'] = 's_rubrique';

$relations['s_paragraphe']['fk_para_type_id'] = 's_para_type';
$relations['s_gabarit']['fk_default_rubrique_id'] = 's_rubrique';


$_Gconfig['specialListing'] = [];
$_Gconfig['specialListing']['s_para_type']['s_paragraphe' . '.' . 'fk_para_type_id'] = 'specialListingParagraphesGabarit';
function specialListingParagraphesGabarit($a)
{
    /**
     * On essai de retrouver la rubrique parente via les levels d'admin
     * */
    $curentRubrique = akev($_SESSION[gfuid()]['levels'],$_SESSION[gfuid()]['nbLevels']);
    if (!empty($curentRubrique['curId'])) {
        $row = getRowFromId($curentRubrique['curTable'], $curentRubrique['curId']);
        if (!empty($row['fk_gabarit_id'])) {
            return DoSql('SELECT * FROM s_para_type WHERE fk_gabarit_id = ' . sql($row['fk_gabarit_id']) . ' OR fk_gabarit_id = 0 ORDER BY para_type_titre ASC ');
        }
    }
    return DoSql('SELECT * FROM s_para_type WHERE fk_gabarit_id = 0 ORDER BY para_type_titre ASC');
}

/**
 *  Relations inverses
 *  Toutes les entrees de X table qui pointent vers moi
 *
 *  $relinv['TABLE PARENTE']['NOM_DU_FAUX_CHAMP'] = array('TABLE FILLE','CLEF EXTERNE');
 */
$relinv = [];
$relinv['s_rubrique']['fk_paragraphe_id'] = ['s_paragraphe', 'fk_rubrique_id'];
$relinv['s_rubrique']['sousrubriques'] = ['s_rubrique', 'fk_rubrique_id'];
$relinv['s_role']['fk_role_table_id'] = ['s_role_table', 'fk_role_id'];

$relinv['s_plugin']['fk_trad_id'] = ['s_trad', 'fk_plugin_id'];

$relinv['s_plugin']['fk_param_id'] = ['s_param', 'fk_plugin_id'];


$_Gconfig['ajaxRelinv']['s_rubrique']['FAUXPARA'] = ['s_paragraphe', 'fk_rubrique_id', ['fk_para_type_id', 'paragraphe_titre', 'paragraphe_contenu', 'param_img_1']];


$relinv['s_plugin']['fk_admin_trad_id'] = ['s_admin_trad', 'fk_plugin_id'];

/**
 *  On definit les tables de relation
 *
 *  $tablerel['TABLE_RELATION'] = array('FK_CHAMP1'=>'FK_TABLE1','FK_CHAMP2'=>'FK_TABLE2');
 */
$tablerel = [];

$tablerel['s_admin_role'] = ['fk_role_id' => 's_role', 'fk_admin_id' => 's_admin'];


/**
 * Liste des champs "Cherchables" dans l'admin
 * $searchField['TABLE'] = array('CHAMPS');
 */
$searchField = [];
$searchField['s_rubrique'] = ['rubrique_id', 'rubrique_titre'];
$searchField['s_admin'] = ['admin_nom', 'admin_login', 's_admin_role'];


/**
 * Liste des champs de type PASSWORD
 *
 * $_Gconfig['passwordFields'] = array('CHAMPS');
 */
$_Gconfig['passwordFields'] = ['admin_pwd'];
$_Gconfig['passwordFieldsMd5'] = [];

$_Gconfig['passwordFieldsMd5'] = [];

//'rubrique_date_crea','rubrique_date_modif','rubrique_date_publi'

/* Comment on upload les fichiers
  Parametres posibles :

 * FIELD*
 * NAME*
 * ID*
 * TABLE*
 * EXT*
 */


/**
 *  Version par defaut pour tous les champs non speciaux
 * */
$specialUpload["genfile_default"]["genfile_default"]["system"] = $basePath . SEP . "fichier" . SEP . "*TABLE*" . SEP . "*ID*" . SEP;
$specialUpload["genfile_default"]["genfile_default"]["name"] = "*NAME*.*EXT*";
$specialUpload["genfile_default"]["genfile_default"]["web"] = "/fichier/*TABLE*/*ID*/";


/**
 * On definit la liste des champs
 * qui afficheront un bouton preview
 * et les champs a afficher
 *
 * $previewField['TABLE']['CLEF EXTERNE'] = 'CHAMP DE LA TABLE EXTERNE A AFFICHER';
 */
$previewField = [];
//$previewField['s_paragraphe']['fk_para_type_id'] = 'para_type_vignette';


/**
 *      On definit la liste des champs
 *       qui gerent l'ordre
 *       On ajoute et regenere l'ordre directement
 *
 *  $orderFields['TABLE'] = array('CHAMP_ORDRE','EVENTUELLEMENT LE CHAMP DE SELECTION (seulement pour le fk = ....');
 */
$orderFields = [];
$orderFields['s_rubrique'] = ['rubrique_ordre', 'fk_rubrique_id', 'bottom'];
$orderFields['s_paragraphe'] = ['paragraphe_ordre', 'fk_rubrique_id', 'bottom'];


/**
 * Liste des champs IMAGES / UPLOAD ou l'on retaille l'image automatiquement
 * si elle est plus large ou pour haute que les valeurs ci-dessous
 *
 * $_Gconfig['imageAutoResize'] = array('FIELD_NAME'=>array(MAXWIDTH,MAXHEIGHT));
 *
 */
/**
 *  Liste des champs qui doivent etre en RTE (Wysiwyg)
 *  $rteFields = array('CHAMPS');
 * */
$rteFields = ['paragraphe_contenu', 'paragraphe_contenu'];


/**
 *  Liste des champs obligatoires
 *
 * $neededFields = array(CHAMPS);
 * */
$neededFields = ['fk_collection_id', 'rubrique_titre', 'publi_titre', 'auteur_nom'];


/**
 *  Symbole utilise pour signaler un champ obligatoire
 * */
$neededSymbol = "<span class='genform_neededsymbol'>*</span>";


/**
 *  Liste des champs de type UPLOAD
 *
 *  $uploadFields = array(CHAMPS OU FIN DE CHAMPS);
 * */
// NE PAS METTRE _img DANS CE TABLEAU SINON CA UPLOAD LES ALT DES IMAGES
//$uploadFields = array('_download','_screenshot', '_flag','fichier_fichier', '_swf', '_pdf', '_pdf1', '_pdf2', '_picto','img_1','img_1', '_img', 'img','1_img','2_img','3_img','4_img','_vignette','paragraphe_file_1','paragraphe_file_1','image_img','img_2','img_2_en','img_2_es');

$uploadFields = ['paragraphe_img_1', 'paragraphe_img_2', 'paragraphe_file_1', 'rubrique_picto'];

/**
 *  Liste des champs de type MAIL
 *
 * $mailFields[] = CHAMP;
 * */
$mailFields = ['_mail', '_courriel', '_email'];


/**
 * Images à retailler automatiquement
 * RETAILLAGE EXACT !
 * Ne conserve pas les proportions
 *
 * $_Gconfig['imageAutoResize']['CHAMP'] = array(LARGEUR,HAUTEUR);
 */
/*
  $_Gconfig['imageAutoResize']['rubrique_fond_img']  = array(683,204);
  $_Gconfig['imageAutoResize']['paragraphe_img_1']  = array(500,500);
  $_Gconfig['imageAutoResize']['paragraphe_img_1_en']  = array(500,500);
  $_Gconfig['imageAutoResize']['paragraphe_img_1_es']  = array(500,500);
  $_Gconfig['imageAutoResize']['paragraphe_img_2']  = array(500,500);
  $_Gconfig['imageAutoResize']['paragraphe_img_2_en']  = array(500,500);
  $_Gconfig['imageAutoResize']['paragraphe_img_2_es']  = array(500,500);
  $_Gconfig['imageAutoResize']['image_img']  = array(727,204);
 */

$_Gconfig['imageAutoResizeExact'] = [];


/* * ***************************
 * GenUser / GenAdmin
 * **************************** */

/*
  Les champs qui definissent si l'objet est visibile ou non
  pas encore utilises */
$validateFields = [];
$validateFields['s_rubrique'] = 'rubrique_visible';


/*
  Champs qui vont s'afficher avec le numerotage des lignes
  et une police à largeur fixe
 */
$_Gconfig['codeFields'] = ['para_type_template', 'para_type_dirty_template', 'bloc_home_code'];


/**
 * Gestion des champs de type "Lien" ou "URL"
 */
$_Gconfig['urlFields'] = ['_url', '_link_1', '_lien_', '_link'];


/*
  Extensions de fichier non autorises
 */

$_Gconfig['notAllowedFileExtension'] = ['php', 'php3', 'php4', 'cgi', 'php5', 'sh', 'phtml'];

/*
  Seules extensions acceptées à l'envoi. Pour en ajouter sur un site (config.app.php) :
  $_Gconfig['allowedFileExtension'][] = 'dwg';
 */
$_Gconfig['allowedFileExtension'] = [
    'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg', 'bmp', 'tif', 'tiff', 'ico', 'heic', 'psd', 'ai', 'eps',
    'pdf', 'txt', 'rtf', 'csv', 'doc', 'docx', 'docm', 'dot', 'dotx', 'xls', 'xlsx', 'xlsm', 'ppt', 'pptx', 'pptm', 'pps', 'ppsx',
    'odt', 'ods', 'odp', 'odg', 'sxw', 'sxc', 'sxi', 'epub', 'ics', 'vcf', 'json', 'kml', 'kmz', 'gpx', 'geojson',
    'mp3', 'wav', 'ogg', 'oga', 'm4a', 'aac', 'flac', 'wma', 'aif', 'aiff',
    'mp4', 'm4v', 'webm', 'ogv', 'mov', 'avi', 'wmv', 'mpg', 'mpeg', 'flv', 'srt', 'vtt',
    'zip', 'rar', '7z', 'gz', 'tar', 'bz2',
];

/*
  Liste des tables ou l'on renvoit sur le meme enregistrement pour edition apres insertion
 */
$_Gconfig['updateAfterInsert'] = [/* 't_publication', */
    't_site'];


/* Table des administrateur, et clef externe pour les appropriations */
$adminInfos = ['s_admin' => 'fk_admin_id'];


/* * ****************************************
 * Actions à effectuer par objet
 */

/**
 * Rubriques
 */
$_Gconfig['rowActions']['s_rubrique'] = ['moveRubrique' => true];
//,'translate'=>true
//'ask_for_validation'=>true,'refuse'=>true,
//$_Gconfig['rowActions']['s_rubrique']['translate'] = true;
/**
 * Plugins
 */
$_Gconfig['rowActions']['s_plugin'] = ['InstallPlugin' => true, 'UninstallPlugin' => true];


/* * *****************************************
 * Liste des actions effectuables PAR TABLE
 *
 * Penser a rajouter pour chaque action dans le gs_roles['ROLE']['TABLE'] = array('actions'=>array('MES ACTIONS',...)
 * Pour autoriser les roles voulus à effectuer cette action
 *
 */
$_Gconfig['tableActions'] = [];

# Réindexer les campagnes
#$_Gconfig['tableActions']['s_image']= array('t_campagne_reindex');


/* * *****************************************
 * Gestion des actions globales à l'ensemble du site
 */
$_Gconfig['globalActions'] = [];

# Vider le cache
$_Gconfig['globalActions'][] = 'emptyCache';

# Reindexer le site pour la recherche et la tester
# $_Gconfig['globalActions'][]= 'reIndexSearch';
# $_Gconfig['globalActions'][]= 'testSearch';
# $_Gconfig['globalActions'][]= 'mostUsedWords';
# Afficher le phpInfo
$_Gconfig['globalActions'][] = 'showPhpInfo';

# Executer une requete SQL
$_Gconfig['globalActions'][] = 'executeSql';

# Réencoder les mots de passe
//$_Gconfig['globalActions'][]= 'encodePasswords';
# Ajouter ou supprimer des champs de langue
$_Gconfig['globalActions'][] = 'changeTranslations';
$_Gconfig['globalActions'][] = 'recheckTranslations';
$_Gconfig['globalActions'][] = 'setAllUrls';
$_Gconfig['globalActions'][] = 'cleanFiles';
$_Gconfig['globalActions'][] = 'updateDatabase';


/*
  Gestion des actions POST edition
  gr_onsave => Apres avoir la sauvegarde on efectue cette action
 */

$gr_on = [];

//$gr_on['save']['s_images'] = 's_images_updateImageSize';

$gr_on['save']['s_admin'][] = 's_admin_update';
$gr_on['save']['ANY_TABLE'][] = 'saveTemoinChange';
$gr_on['validate']['ANY_TABLE'][] = 'saveTemoinChange';
$gr_on['beforeDelete']['ANY_TABLE'][] = 'checkDeleteMv';


/* Repertoire des formulaires */
$formsRep = \GEN_INCLUDE_PATH . "/forms/";


/**
 * Function Fields avec before / after
 *  $functionField['admin_pwd']['before'] = 'decodePassword';
 *  $functionField['admin_pwd']['after'] = 'encodePassword';
 */
$functionField = [];

/* * *************
  GenFrontAdmin
 * ******************* */


$frontAdminTrads = [];
$frontAdminTrads["s_rubrique"] = "Rubrique";


$frontAdminTrads["trad_fr"] = "le Texte";
$frontAdminTrads["s_trad"] = "cette Traduction";
$frontAdminTrads["s_imagev"] = "cette Image Parametrable";


/* * ********************************************
  Tableau des champ a ne pas dupliquer
 * ******************************************* */

$tab_noCopyField = [];
$tab_noCopyField['s_rubrique'] = ['rubrique_id', 'fk_rubrique_version_id'];
$tab_noCopyField['s_paragraphe'] = ['fk_rubrique_id'];


$noCopyTable = ['t_collection', 'r_rubrique_lexique', 's_paragraphe'];


/**
 * Liste des clefs etrangeres  simple qui ne peuvent pas etre vide
 */
$_Gconfig['genform']['nonEmptyForeignKey'] = [
    's_paragraphe.fk_para_type_id'
];


/**
 * Plus utilisé je pense ...
 * Déprécié pour $_Gconfig['versionedTable']
 * @deprecated
 *
 * $multiVersionField['s_rubrique'] = 'fk_rubrique_version_id';
 */
/**
 * Liste des tables avec plusieurs versions possibles
 * $_Gconfig['multiVersionTable'][] = 'table';
 */
$_Gconfig['multiVersionTable'] = ['s_rubrique'];


/**
 * VersionedTable : Liste des tables ayant une possibilité de "double" version avec validation
 * CHACUNE DE CES TABLES DOIT AVOIR UN CHAMP ONLINE_FIELD (en_ligne)
 * ET UN CHAMP VERSION_FIELD (fk_version)
 */
$_Gconfig['versionedTable'] = [''];


/**
 * Definit les tables qui ont un statut en_ligne OUI/NON
 * CHACUNE DE CES TABLES DOIT AVOIR UN CHAMP ONLINE_FIELD (en_ligne)
 */
$_Gconfig['hideableTable'] = [''];


/**
 * Relinv en arborescence
 */
$_Gconfig['fullArbo'] = [];

/**
 * Liste des extensions de fichiers de type images
 */
$_Gconfig['imageExtensions'] = ['jpg', 'jpeg', 'gif', 'png', 'bmp'];


/**
 * Tables dont on peut gérer l'ordre directement au niveau 0
 */
$_Gconfig['orderedTable'] = [];


/**
 * Tables à dupliquer en meme temps que les enregistrements de la rubrique
 */
$_Gconfig['duplicateWithRubrique'] = ['s_paragraphe'];

/**
 * RELINV EN AJAX
 */
$_Gconfig['ajaxRelinv']['TABLE']['NOM_DU_FAUX_CHAMP'] = ['SOUS_TABLE', 'CLEF EXTERNE', ['LISTE DES CHAMPS A AFFICHER']];


/**
 *   On liste les tables par menu
 *  Ca simplifie le tout
 */
$_Gconfig['adminMenus'] = [];
//$_Gconfig['adminMenus'][] = array( 's_rubrique');
$_Gconfig['bigMenus']['contenu'] = ['s_rubrique'];

$_Gconfig['nonMassAction'] = ['edit', 'view'];

$_Gconfig['relationToAjaxMinimum'] = 100;

define('ADMIN_PICTOS_FOLDER', ADMIN_URL . 'pictos_stock/tango/');
define('ADMIN_PICTOS_FOLDER2', ADMIN_URL . 'pictos_stock/icons8/');

define('ADMIN_PICTOS_ARBO_SIZE', '16x16');
define('ADMIN_PICTOS_FORM_SIZE', '24x24');
define('ADMIN_PICTOS_FRONT_SIZE', '24x24');
define('ADMIN_PICTOS_BIG_SIZE', '32x32');

define('FRONT_PICTOS_FOLDER', '/img/pictos');

define('PLUGINS_FOLDER', 'plugins/');

define('DEFAULT_URL_VALUE', 'http://www.');

$GLOBALS['cans'] = [];

$_Gconfig['tablerelAsTags'] = [];

$_Gconfig['tinyMce'] = [];


$_Gconfig['futurOfflineFields'] = [];

$_Gconfig['futurOnlineFields'] = [];

$_Gconfig['doDie404'] = true;

/**
 * Liste des actions accessibles en ligne de commande
 */
$_Gconfig['cmdActions'] = [];

$_Gconfig['setAsCheckbox'] = [];

if (!isset($_Gconfig['debugIps'])) {
    // Peut avoir été défini plus tôt (config.locale.php / config.server.php)
    $_Gconfig['debugIps'] = [];
}

/**
 * Liste des tags autorisés dans les champs wysiwyg
 */
$_Gconfig['rteAllowableTags']['default'] = '<img><p><a><abbr><acronym><sup><sub><ul><li><ol><br><br/><strong><em><span><div><table><thead><tbody><tr><td><th><figure><figcaption><iframe><video><audio><h1><h2><h3><h4><h5><h6><b><i><u><s><strike><code><pre><blockquote><hr>';

$_Gconfig['additionalAdminCSS'] = [];
$_Gconfig['additionalAdminJS'] = [];

/**
 * La langue sert de suffixe de colonne dans les requêtes (trad_fr, rubrique_titre_fr...) :
 * seule une langue configurée est acceptée, sinon injection SQL via ?lg= sur l'admin.
 */
function sanitizeLg($lg)
{
    global $_Gconfig;
    $ok = array_merge($_Gconfig['LANGUAGES'] ?? [], $_Gconfig['ADMIN_LANGUAGES'] ?? []);
    return in_array($lg, $ok, true) ? $lg : LG_DEF;
}