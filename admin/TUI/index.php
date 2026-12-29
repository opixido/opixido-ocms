<?php

if (!defined('IN_ADMIN')) {
    define('IN_ADMIN', true);
}

if (file_exists(dirname(__DIR__, 2) . '/include/config/config.locale.php')) {
    require_once(dirname(__DIR__, 2) . '/include/include.php');
    if (file_exists(dirname(__DIR__, 2) . '/vendor/autoload.php')) {
        require_once(dirname(__DIR__, 2) . '/vendor/autoload.php');
    }

    $gb_obj = new genBase();
    $gb_obj->includeConfig();

    if (!defined('LG')) {
        define('LG', !empty($_SESSION['lg']) ? $_SESSION['lg'] : LG_DEF);
    }

    $gb_obj->includeBase();
    $gb_obj->includeGlobal();
    if (class_exists('genMessages')) {
        $genMessages = new genMessages();
    }
    $gb_obj->includeAdmin();
    require_once(dirname(__DIR__, 2) . '/include/admin/csrf.functions.php');

    if (class_exists('genSecurity')) {
        global $gs_obj;
        $gs_obj = new genSecurity();
        $gs_obj->needAuth();
    }
} else {
    http_response_code(400);
    die("Configuration invalide");
}

// Vérification que $_REQUEST['img'] pointe bien vers un fichier dans le sous-dossier /fichier/ du CMS
if (empty($_REQUEST['img']) || !is_string($_REQUEST['img'])) {
    http_response_code(400);
    die("Paramètre d'image manquant ou invalide.");
}

if (str_contains($_REQUEST['img'], "\0")) {
    http_response_code(400);
    die("Paramètre d'image invalide.");
}

$parsedUrl = parse_url($_REQUEST['img']);
if ($parsedUrl === false || empty($parsedUrl['path'])) {
    http_response_code(400);
    die("URL d'image invalide.");
}

if (!empty($parsedUrl['host'])) {
    if (empty($_SERVER['HTTP_HOST']) || strcasecmp($parsedUrl['host'], $_SERVER['HTTP_HOST']) !== 0) {
        http_response_code(403);
        die("Hôte non autorisé.");
    }
}

if (!empty($parsedUrl['scheme']) && !in_array(strtolower($parsedUrl['scheme']), ['http', 'https'])) {
    http_response_code(403);
    die("Protocole non autorisé.");
}

$urlPath = rawurldecode($parsedUrl['path']);
$urlPath = str_replace('\\', '/', $urlPath);

$fichierDir = realpath(dirname(__DIR__, 2) . '/fichier');
if ($fichierDir === false || !is_dir($fichierDir)) {
    http_response_code(500);
    die("Le dossier /fichier/ est introuvable sur le serveur.");
}

if (!preg_match('~(?:^|/)fichier/(.+)$~i', $urlPath, $matches) || empty($matches[1])) {
    http_response_code(403);
    die("L'image doit être située dans le sous-dossier /fichier/ du CMS.");
}

$candidatePath = $fichierDir . DIRECTORY_SEPARATOR . $matches[1];
$realPath = realpath($candidatePath);
$fichierPrefix = rtrim($fichierDir, '/\\') . DIRECTORY_SEPARATOR;

if ($realPath === false || !is_file($realPath) || !str_starts_with($realPath, $fichierPrefix)) {
    http_response_code(403);
    die("Fichier inexistant ou accès non autorisé hors du dossier /fichier/.");
}
?><html>

<head>
    <?= csrfScript() ?>
    <style type="text/css">
        html,
        body {
            margin: 0;
            padding: 0;
        }

        * {
            box-sizing: border-box;
        }
    </style>
    <link rel="stylesheet" href="https://uicdn.toast.com/tui-image-editor/latest/tui-image-editor.css">

    <script src="https://code.jquery.com/jquery-3.4.1.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/fabric.js/3.3.2/fabric.js"></script>
    <script src="https://uicdn.toast.com/tui.code-snippet/v1.5.0/tui-code-snippet.min.js"></script>
    <script src="https://uicdn.toast.com/tui-color-picker/v2.2.3/tui-color-picker.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/FileSaver.js/1.3.3/FileSaver.min.js"></script>
    <script src="https://uicdn.toast.com/tui-image-editor/latest/tui-image-editor.js"></script>
    <!--   <script src="../dist/tui-image-editor.js"></script>
       <script src="./js/theme/white-theme.js"></script>
       <script src="./js/theme/black-theme.js"></script>-->
</head>

<body>
    <div id="tui-image-editor"></div>
    <script>
        var imageEditor = new tui.ImageEditor(document.querySelector('#tui-image-editor'), {
            includeUI: {
                loadImage: {
                    path: <?= alt($_REQUEST['img']) ?>,
                    name: "oCMS"
                },
                theme: {
                    'common.bi.image': 'https://uicdn.toast.com/toastui/img/tui-image-editor-bi.png',
                    'common.bisize.width': '251px',
                    'common.bisize.height': '21px',
                    'common.backgroundImage': 'none',
                    'common.backgroundColor': '#1e1e1e',
                    'common.border': '0px',

                    // header
                    'header.backgroundImage': 'none',
                    'header.backgroundColor': 'transparent',
                    'header.border': '0px',

                    // load button
                    'loadButton.backgroundColor': '#fff',
                    'loadButton.border': '1px solid #ddd',
                    'loadButton.color': '#222',
                    'loadButton.fontFamily': '\'Noto Sans\', sans-serif',
                    'loadButton.fontSize': '12px',

                    // download button
                    'downloadButton.backgroundColor': '#fdba3b',
                    'downloadButton.border': '1px solid #fdba3b',
                    'downloadButton.color': '#fff',
                    'downloadButton.fontFamily': '\'Noto Sans\', sans-serif',
                    'downloadButton.fontSize': '12px',

                    // main icons
                    'menu.normalIcon.path': './img/icon-d.svg',
                    'menu.normalIcon.name': 'icon-d',
                    'menu.activeIcon.path': './img/icon-b.svg',
                    'menu.activeIcon.name': 'icon-b',
                    'menu.disabledIcon.path': './img/icon-a.svg',
                    'menu.disabledIcon.name': 'icon-a',
                    'menu.hoverIcon.path': './img/icon-c.svg',
                    'menu.hoverIcon.name': 'icon-c',
                    'menu.iconSize.width': '24px',
                    'menu.iconSize.height': '24px',

                    // submenu primary color
                    'submenu.backgroundColor': '#1e1e1e',
                    'submenu.partition.color': '#3c3c3c',

                    // submenu icons
                    'submenu.normalIcon.path': './img/icon-d.svg',
                    'submenu.normalIcon.name': 'icon-d',
                    'submenu.activeIcon.path': './img/icon-c.svg',
                    'submenu.activeIcon.name': 'icon-c',
                    'submenu.iconSize.width': '32px',
                    'submenu.iconSize.height': '32px',

                    // submenu labels
                    'submenu.normalLabel.color': '#8a8a8a',
                    'submenu.normalLabel.fontWeight': 'lighter',
                    'submenu.activeLabel.color': '#fff',
                    'submenu.activeLabel.fontWeight': 'lighter',

                    // checkbox style
                    'checkbox.border': '0px',
                    'checkbox.backgroundColor': '#fff',

                    // range style
                    'range.pointer.color': '#fff',
                    'range.bar.color': '#666',
                    'range.subbar.color': '#d1d1d1',

                    'range.disabledPointer.color': '#414141',
                    'range.disabledBar.color': '#282828',
                    'range.disabledSubbar.color': '#414141',

                    'range.value.color': '#fff',
                    'range.value.fontWeight': 'lighter',
                    'range.value.fontSize': '11px',
                    'range.value.border': '1px solid #353535',
                    'range.value.backgroundColor': '#151515',
                    'range.title.color': '#fff',
                    'range.title.fontWeight': 'lighter',

                    // colorpicker style
                    'colorpicker.button.border': '1px solid #1e1e1e',
                    'colorpicker.title.color': '#fff'
                },
                menuBarPosition: 'left',
                usageStatistics: false
            },
            usageStatistics: false,

        });


        $('.tui-image-editor-header-logo img').attr('src', '../img/logo.png').css('width', 'auto').css('height', 'auto');
        $('.tui-image-editor-header-buttons > *').remove();
        $('.tui-image-editor-header-buttons').append('<button class="tui-image-editor-download-btn" style="background: #00b4fa;border: none;border-radius: 5px;">Valider</button>');

        $('.tui-image-editor-download-btn').on('click', saveTUI);

        function saveTUI() {
            $('#loading').show();
            var name = <?= alt($_REQUEST['curName']) ?>;
            var format = name.toLowerCase().indexOf('.png') !== -1 ? 'png' : 'jpeg';
            var newURL = imageEditor.toDataURL({
                format: format,
                quality: .8
            });
            $.ajax({
                type: "POST",
                url: "../index.php?xhr=uploadBase64",
                data: {
                    image: newURL,
                    curTable: <?= alt($_REQUEST['curTable']) ?>,
                    curChamp: <?= alt($_REQUEST['curChamp']) ?>,
                    curName: <?= alt($_REQUEST['curName']) ?>,
                    curId: "<?= (int)$_REQUEST['curId'] ?>"
                }
            }).done(function(msg) {
                window.opener.$('#lgfield_<?= nicename($_REQUEST['curChamp']) ?> .genform_uploadfile').replaceWith(msg);
                window.close();
            });
            return false;
        }
    </script>

    <style>
        #loading {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: url(../img/loading_old.gif) no-repeat center center rgba(0, 0, 0, .7);
            z-index: 9;
            display: none;
        }
    </style>
    <div id="loading"></div>
</body>

</html>