<!DOCTYPE html>
<html lang="fr">
<head>
    <title>Administration :: <?php echo ta('base_title') ?> :: </title>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>


    <?php
    $css = [
            ADMIN_FOLDER_NAME . '/css/arbo.css',
            ADMIN_FOLDER_NAME . '/jq/css/bootstrap/jquery-ui-1.8.16.custom.css',
            ADMIN_FOLDER_NAME . '/css/bootstrap-2.1.1.css',
            ADMIN_FOLDER_NAME . '/jq/css/tipsy.css',
            ADMIN_FOLDER_NAME . '/jq/css/fg.menu.css',
            ADMIN_FOLDER_NAME . '/jq/css/jquery.tagedit.css',
            ADMIN_FOLDER_NAME . '/css/style_v2.css'
    ];
    $js = [
            ADMIN_FOLDER_NAME . '/jq/js/jquery.js',
            ADMIN_FOLDER_NAME . '/js/bootstrap.min.js',
            ADMIN_FOLDER_NAME . '/genform/js/tjmlib.js',
            ADMIN_FOLDER_NAME . '/js/script.js',
            ADMIN_FOLDER_NAME . '/js/xhr.js',
            ADMIN_FOLDER_NAME . '/js/ajaxForm.js',
            ADMIN_FOLDER_NAME . '/jq/js/jquery-ui.js',
            ADMIN_FOLDER_NAME . '/jq/js/jquery.textarearesizer.compressed.js',
            ADMIN_FOLDER_NAME . '/jq/js/jquery.tablednd_0_5.js',
            ADMIN_FOLDER_NAME . '/jq/js/jquery.ui.nestedSortable.js',
            ADMIN_FOLDER_NAME . '/jq/js/jquery.autoGrowInput.js',
            ADMIN_FOLDER_NAME . '/jq/js/jquery.tagedit.js',
            ADMIN_FOLDER_NAME . '/jq/js/jquery.tree.js',
            ADMIN_FOLDER_NAME . '/plupload/js/plupload.full.min.js'
    ];

    global $_Gconfig;
    if (!empty($_Gconfig['additionalAdminCSS'])) {
        $css = array_merge($css, $_Gconfig['additionalAdminCSS']);
    }
    if (!empty($_Gconfig['additionalAdminJS'])) {
        $js = array_merge($js, $_Gconfig['additionalAdminJS']);
    }

    $g = new genHeaders(false);
    $g->fCacheFolder = ADMIN_FOLDER_NAME . '/c';
    $g->addFolder = ADMIN_FOLDER_NAME;

    $css = $g->getCssPath($css);
    $js = $g->getJsPath($js);

    echo '<link rel="stylesheet" type="text/css" href="' . $css . '" />';
    echo '<script type="text/javascript" src="' . $js . '"></script>	';
    echo csrfScript();
    ?>

    <script type="text/javascript">
        <?php
        global $_Gconfig;
        echo 'var lgs = ' . json_encode($_Gconfig['LANGUAGES']) . ';';
        ?>
    </script>

    <?php
    if (strstr($_SERVER["HTTP_USER_AGENT"], 'MSIE')) {
        p('<link rel="StyleSheet" href="css/ie.css" />');
    }
    ?>
</head>

<body onbeforeunload="showLoader()">

<div id="xhrloader"></div>

<div id="tooltip"></div>

<div id="info_picto">&nbsp;</div>

<div id="contenant">

    <?php if (!isset($_GET['simple'])) { ?>
        <div class="navbar navbar-fixed-top">
            <div class="navbar-inner">
                <div class="container" style="width:auto!important">
                    <a class="brand"
                       style="padding-top:0;padding-bottom:5px;line-height:35px;color:white;position:relative;height:35px;"
                       href="index.php?home=1">
                        <img style="vertical-align:bottom" src="img/logo.png" alt="" height="30"/>
                        <span style="font-family:Times new roman;text-transform:lowercase;position:relative;top:11px;left:-49px;font-size:18px;"><?php echo ta('base_title') ?></span>
                    </a>
                    <?php if ($GLOBALS['gs_obj']->isLogged()) { ?>


                        <div class="btn-toolbar pull-right">

                            <?php
                            $tables = getTables();
                            $nb = 1;
                            $menus = array_merge($_Gconfig['bigMenus'], $_Gconfig['adminMenus']);
                            foreach ($menus as $k => $menus) {
                                $men = current($menus);
                                $t = '<div class="btn-group"><a href="#" id="menu_' . $k . '"  class="btn dropdown-toggle" href="#" data-toggle="dropdown"><span><img src="' . getPicto($men, '16x16') . '" alt=' . alt(ta($k)) . '/></span></a>';
                                $t .= '<ul class="dropdown-menu" id="content_' . $k . '" class="" >';
                                $h = '';
                                foreach ($menus as $menu) {
                                    if ($GLOBALS['gs_obj']->can('edit', $menu)) {
                                        $url = getAdminLink($menu);
                                        //$url = in_array($menu, $tables) ? 'index.php?curTable=' . $menu : ta('cp_link_' . $menu);
                                        $h .= '<li><a href="' . $url . '" ><img src="' . getPicto($menu, '16x16') . '" alt=""/> <span>' . ta('cp_txt_' . $menu) . '</span></a></li>';
                                    }
                                }
                                if ($h) {
                                    $nb++;
                                    echo $t . $h . '</ul>';
                                    echo '</div>';
                                }

                            }
                            ?>

                            <div class="btn-group last">
                                <a class="btn dropdown-toggle" href="#" data-toggle="dropdown">
                                    <i class="icon-user"></i>
                                    <?= $GLOBALS['gs_obj']->adminnom ?>
                                    <span class="caret"></span>
                                </a>
                                <ul class="dropdown-menu">
                                    <li>
                                        <span class="badge"
                                              style="margin:10px;display: block"><?= ta('derniere_connexion') ?><br/><?= niceDateTime(($_SESSION['last_cx'])) ?></span>
                                    </li>
                                    <li class="divider"></li>
                                    <li style="text-align:right">
                                        <a href="<?= adminActionUrl(['logout' => 1]) ?>"><i class="icon-eject"></i> <?= t('logout') ?></a>
                                    </li>
                                </ul>
                            </div>
                        </div>


                    <?php } ?>
                </div>
            </div>
        </div>


    <?php } ?>

    <div id="bas" class="container-fluid">
