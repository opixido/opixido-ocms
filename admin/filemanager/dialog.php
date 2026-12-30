<?php

ini_set('display_errors', 0);
error_reporting(E_ALL & ~E_DEPRECATED);
define('IN_ADMIN',true);

// L'autoload composer avant la config : config.locale.php peut utiliser des classes (Tracy, ...)
if (file_exists(dirname(__FILE__) . '/../../vendor/autoload.php')) {
    require_once dirname(__FILE__) . '/../../vendor/autoload.php';
}
require_once dirname(__FILE__) . '/../../include/config/config.server.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['gs_admin_id']) || empty($_SESSION['gs_adminuser'])) {
    header('HTTP/1.0 403 Forbidden');
    die('Accès refusé. Veuillez vous connecter à l\'administration.');
}

$fieldId = !empty($_GET['field_id']) ? htmlspecialchars($_GET['field_id'], ENT_QUOTES, 'UTF-8') : '';
$type = !empty($_GET['type']) ? (int)$_GET['type'] : 0;
$direct = !empty($_GET['direct']) ? 1 : 0;
$lang = !empty($_GET['lang']) ? $_GET['lang'] : (empty($_SESSION['lg']) ? 'fr' : $_SESSION['lg']);
if (strpos($lang, '_') !== false) {
    $lang = explode('_', $lang)[0];
}
$lang = strtolower($lang);
if (!file_exists(dirname(__FILE__) . '/js/i18n/elfinder.' . $lang . '.js')) {
    $lang = 'fr';
}
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=2">
    <title>Médiathèque - elFinder</title>

    <!-- jQuery UI CSS -->
    <link rel="stylesheet" type="text/css" href="lib/jquery-ui/themes/smoothness/jquery-ui.min.css">

    <!-- elFinder CSS -->
    <link rel="stylesheet" type="text/css" href="css/elfinder.min.css">
    <link rel="stylesheet" type="text/css" href="css/theme.css">

    <style>
        html, body {
            margin: 0;
            padding: 0;
            height: 100%;
            overflow: hidden;
            background: #f7f7f9;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        }
        #elfinder {
            height: 100% !important;
            border: none;
        }
        .elfinder-toolbar {
            padding: 4px;
        }
    </style>

    <!-- jQuery and jQuery UI -->
    <script src="lib/jquery/jquery.min.js"></script>
    <script src="lib/jquery-ui/jquery-ui.min.js"></script>

    <!-- elFinder JS -->
    <script src="js/elfinder.min.js"></script>

    <!-- Language translation -->
    <script src="js/i18n/elfinder.<?= $lang ?>.js"></script>

    <script type="text/javascript">
        $(document).ready(function() {
            var fieldId = <?= json_encode($fieldId) ?>;
            var type = <?= json_encode($type) ?>;
            var onlyMimes = [];
            if (type === 1) {
                onlyMimes = ['image'];
            } else if (type === 3) {
                onlyMimes = ['video', 'audio'];
            }

            // Commandes masquées : cacher, monter un volume réseau, vider le dossier, aide, plein écran
            // (suppression et non option « commands » : elFinder charge toujours « help », même absente de la liste)
            ['hide', 'netmount', 'empty', 'help', 'fullscreen'].forEach(function(name) {
                delete elFinder.prototype.commands[name];
            });

            var elf = $('#elfinder').elfinder({
                url: 'php/connector.php',
                lang: <?= json_encode($lang) ?>,
                cssAutoLoad: false,
                baseUrl: './',
                height: $(window).height(),
                resizable: false,
                ui: ['toolbar', 'tree', 'path', 'stat'],
                onlyMimes: onlyMimes,
                // Réaffiche les fichiers déjà cachés dans ce navigateur : sans « Cacher », ils seraient irrécupérables
                bootCallback: function(fm) {
                    fm.storage('hide', null);
                },
                commandsOptions: {
                    getfile: {
                        onlyURL: true,
                        multiple: false,
                        folders: false,
                        oncomplete: 'close'
                    }
                },
                handlers: {
                    init: function(event, instance) {
                        try {
                            instance.toast({
                                mode: 'info',
                                msg: instance.i18n('dblclickToSelect')
                            });
                        } catch(e) {}
                    }
                },
                getFileCallback: function(file, fm) {
                    var url = '';
                    var filename = '';
                    if (typeof file === 'string') {
                        url = file;
                        filename = url.split('/').pop().split('?')[0];
                    } else if (file && typeof file === 'object') {
                        url = file.url || (fm && typeof fm.url === 'function' ? fm.url(file.hash) : '') || '';
                        filename = file.name || (url ? url.split('/').pop().split('?')[0] : '');
                    }
                    if (!url && fm && file && file.hash && typeof fm.url === 'function') {
                        url = fm.url(file.hash);
                    }
                    if (!filename && url) {
                        filename = url.split('/').pop().split('?')[0];
                    }

                    // Mode 1: Called from genform / genfile with field_id
                    if (fieldId) {
                        var relUrl = url;
                        var rteIdx = relUrl.indexOf('/fichier/rte/');
                        if (rteIdx !== -1) {
                            relUrl = relUrl.substring(rteIdx);
                        }
                        var win = window.opener || window.parent;
                        if (win) {
                            try {
                                if (win.jQuery && win.jQuery('#' + fieldId).length) {
                                    win.jQuery('#' + fieldId).val(relUrl).trigger('change');
                                } else if (win.document && win.document.getElementById(fieldId)) {
                                    var el = win.document.getElementById(fieldId);
                                    el.value = relUrl;
                                    var evt = document.createEvent('HTMLEvents');
                                    evt.initEvent('change', false, true);
                                    el.dispatchEvent(evt);
                                }
                            } catch (e) {
                                console.error('Erreur lors de la mise à jour du champ cible :', e);
                            }
                        }
                        window.close();
                        return;
                    }

                    // Mode 2: Called from TinyMCE (or iframe/popup)
                    var targetWin = window.opener || window.parent;
                    if (targetWin) {
                        var mime = (typeof file === 'object' && file.mime) ? file.mime : '';
                        var isImage = (mime && mime.indexOf('image/') === 0) || /\.(jpe?g|png|gif|webp|svg)$/i.test(url);

                        // TinyMCE 5 postMessage protocol
                        targetWin.postMessage({
                            sender: 'elfinder',
                            mceAction: 'customAction',
                            url: url,
                            alt: filename,
                            text: filename,
                            filename: filename,
                            isImage: isImage,
                            direct: <?= $direct ?>
                        }, '*');

                        // Backward-compatible responsivefilemanager sender
                        targetWin.postMessage({
                            sender: 'responsivefilemanager',
                            url: url,
                            field_id: null,
                            alt: filename,
                            text: filename,
                            filename: filename,
                            isImage: isImage
                        }, '*');

                        // Direct TinyMCE 4 setUrl fallback if available
                        try {
                            if (targetWin.tinymce && targetWin.tinymce.activeEditor) {
                                if (targetWin.tinymce.activeEditor.windowManager && targetWin.tinymce.activeEditor.windowManager.getParams) {
                                    var p = targetWin.tinymce.activeEditor.windowManager.getParams();
                                    if (p && typeof p.setUrl === 'function') {
                                        p.setUrl(url);
                                    }
                                }
                            }
                        } catch(e) {}
                    }

                    if (window.opener) {
                        window.close();
                    }
                }
            }).elfinder('instance');

            // Quick action button on file single-click
            elf.bind('select', function(event) {
                var selected = event.data.selected;
                if (selected && selected.length === 1) {
                    var file = elf.file(selected[0]);
                    if (file && file.mime !== 'directory') {
                        var isImg = file.mime && file.mime.indexOf('image/') === 0;
                        $('#selected-filename').text(file.name + ' (' + elf.formatSize(file.size) + ')');
                        $('#btn-insert-file').text(isImg ? 'Insérer cette image' : 'Insérer ce fichier');
                        $('#selection-bar').stop(true, true).css('display', 'flex').hide().fadeIn(150);
                        return;
                    }
                }
                $('#selection-bar').stop(true, true).fadeOut(150);
            });

            $('#btn-insert-file').on('click', function(e) {
                e.preventDefault();
                elf.exec('getfile');
            });

            $(window).resize(function() {
                var h = $(window).height();
                if (elf && typeof elf.resize === 'function') {
                    elf.resize(null, h);
                }
            });
        });
    </script>
</head>
<body>
    <div id="elfinder"></div>
    <div id="selection-bar" style="display:none; position:fixed; bottom:0; left:0; right:0; height:46px; background:#1e293b; color:#fff; padding:6px 16px; box-sizing:border-box; z-index:9000; align-items:center; justify-content:space-between; box-shadow: 0 -2px 10px rgba(0,0,0,0.15); font-size:13px;">
        <div style="display:flex; align-items:center; gap:8px; overflow:hidden;">
            <span style="background:#3b82f6; color:#fff; padding:2px 8px; border-radius:3px; font-size:11px; font-weight:600; text-transform:uppercase;">Sélection</span>
            <span id="selected-filename" style="font-weight:500; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;"></span>
        </div>
        <button id="btn-insert-file" type="button" style="background:#10b981; color:#fff; border:none; padding:7px 18px; border-radius:4px; font-weight:600; font-size:13px; cursor:pointer; box-shadow: 0 1px 3px rgba(0,0,0,0.2); transition: background 0.2s;">
            Insérer ce fichier
        </button>
    </div>
</body>
</html>
