<?php

#
# This file is part of oCMS.
#
# oCMS is free software: you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation, either version 3 of the License, or
# (at your option) any later version.
#
# oCMS is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
# GNU General Public License for more details.
#
# You should have received a copy of the GNU General Public License
# along with oCMS. If not, see <http://www.gnu.org/licenses/>.
#
# @author Celio Conort / Opixido 
# @copyright opixido 2009
# @link http://code.google.com/p/opixido-ocms/
# @package ocms
#

ob_start();

define('IN_ADMIN', true);

error_reporting(E_ALL & ~E_NOTICE);

require_once('../include/include.php');
require_once('../vendor/autoload.php');


/* On aura toujours besoin de ca */

$gb_obj = new genBase();

$gb_obj->includeConfig();

if (!empty($_REQUEST['lg'])) {
    $lg = $_SESSION['lg'] = sanitizeLg($_REQUEST['lg']);
} else if (!empty($_SESSION['lg'])) {
    $lg = $_SESSION['lg'];
} else {
    $lg = LG_DEF;
}

ini_set('display_errors', 'on');
define('LG', $lg);


$gb_obj->includeBase();

$gb_obj->includeGlobal();

$t = getmicrotime();

$genMessages = new genMessages();

$gb_obj->includeAdmin();
// La liste des fichiers inclus est gardée en session : les sessions déjà ouvertes n'ont pas ce fichier
require_once('../include/admin/csrf.functions.php');

global $gs_obj;
/**
 * @var $gs_obj genSecurity
 */
$gs_obj = new genSecurity();


$gs_obj->needAuth();
checkCsrf($gs_obj->justLoggedIn);
if (!areSqlNamesValid($_REQUEST + $_FILES)) {
    http_response_code(400);
    die('Nom de table ou de champ invalide');
}

initPlugins();

if (isset($_POST['gs_adminuser'])) {
    $gs_obj->getRoles(true);
}

loadParams();


if (isset($_REQUEST['reindex'])) {

    die();
}
if (isset($_REQUEST['popup'])) {

    $gpopup = new genAdminPopup();
    $gpopup->gen();
} else if (isset($_REQUEST['gfa'])) {

    $gpopup = new genPopupAdmin(akev($_REQUEST, 'curTable'), akev($_REQUEST, 'curId'));
    $gpopup->gen();
} else if (isset($_REQUEST['xhr'])) {

    $gpopup = new genXhrAdmin(akev($_REQUEST, 'curTable'), akev($_REQUEST, 'curId'));
    $gpopup->gen();
} else {

    $gadmin = new genAdmin(akev($_REQUEST, 'curTable'), akev($_REQUEST, 'curId'));

    $gadmin->gen();
}

$genMessages->gen();


if (isset($profileSTR) && (strstr($_SERVER['REMOTE_ADDR'], '192.168.1.') || strstr($_SERVER['REMOTE_ADDR'], '82.67.200.175') || $_REQUEST['debug'])) {
    print($profileSTR);
}



