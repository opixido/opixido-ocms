/**
 * TinyMCE 5/6/7/8 plugin for elFinder integration
 */
tinymce.PluginManager.add('filemanager', function(editor) {
    // Register and configure options for TinyMCE 6+ (editor.options) with fallback for TinyMCE 5 (editor.settings)
    if (editor.options && typeof editor.options.register === 'function') {
        editor.options.register('external_filemanager_path', {
            processor: 'string',
            default: './filemanager/'
        });
        editor.options.register('filemanager_title', {
            processor: 'string',
            default: 'Médiathèque'
        });
        editor.options.set('file_picker_types', 'file image media');
        editor.options.set('file_picker_callback', filemanagerCallback);
    } else if (editor.settings) {
        editor.settings.file_picker_types = 'file image media';
        editor.settings.file_picker_callback = filemanagerCallback;
    }

    function getOption(name, defaultValue) {
        if (editor.options && typeof editor.options.get === 'function') {
            var val = editor.options.get(name);
            return val !== undefined ? val : defaultValue;
        }
        if (editor.settings && editor.settings[name] !== undefined) {
            return editor.settings[name];
        }
        return defaultValue;
    }

    function getBaseDialogUrl(type, direct) {
        var basePath = getOption('external_filemanager_path', './filemanager/');
        if (basePath.substr(-1) !== '/') {
            basePath += '/';
        }
        var lang = getOption('language', 'fr');
        var url = basePath + 'dialog.php?type=' + type + '&lang=' + encodeURIComponent(lang);
        if (direct) {
            url += '&direct=1';
        }
        return url;
    }

    function getDialogDimensions() {
        var width = window.innerWidth - 40;
        var height = window.innerHeight - 60;
        if (width > 1600) width = 1600;
        if (height > 1000) height = 1000;
        return { width: width, height: height };
    }

    /**
     * File picker callback used by TinyMCE's internal dialogs (Image, Link, Media)
     */
    function filemanagerCallback(callback, value, meta) {
        var dims = getDialogDimensions();

        var urltype = 2; // 1 = image, 2 = all/file, 3 = media
        if (meta && (meta.filetype === 'image' || meta.mediaType === 'image')) {
            urltype = 1;
        } else if (meta && (meta.filetype === 'media' || meta.mediaType === 'media')) {
            urltype = 3;
        }

        var title = getOption('filemanager_title', 'Médiathèque');
        var dialogUrl = getBaseDialogUrl(urltype, 0);

        var pickerDialog = null;
        var handled = false;

        var onPickerMessage = function(event) {
            if (!event || !event.data) return;
            if (event.data.sender === 'elfinder' || event.data.sender === 'responsivefilemanager') {
                if (handled) return;
                handled = true;
                window.removeEventListener('message', onPickerMessage, false);

                var fileUrl = event.data.url;
                var filename = event.data.filename || event.data.alt || (fileUrl ? fileUrl.split('/').pop().split('?')[0] : '');
                var metaData = {
                    alt: event.data.alt || filename,
                    text: event.data.text || event.data.alt || filename,
                    title: filename
                };

                callback(fileUrl, metaData);

                if (pickerDialog && typeof pickerDialog.close === 'function') {
                    pickerDialog.close();
                }
            }
        };

        window.addEventListener('message', onPickerMessage, false);

        if (parseInt(tinymce.majorVersion, 10) > 4) {
            pickerDialog = editor.windowManager.openUrl({
                title: title,
                url: dialogUrl,
                width: dims.width,
                height: dims.height,
                onClose: function() {
                    window.removeEventListener('message', onPickerMessage, false);
                },
                onMessage: function(api, details) {
                    if (details.sender === 'elfinder' || details.sender === 'responsivefilemanager' || details.mceAction === 'customAction') {
                        if (handled) return;
                        handled = true;
                        window.removeEventListener('message', onPickerMessage, false);

                        var fileUrl = details.url;
                        var filename = details.filename || details.alt || (fileUrl ? fileUrl.split('/').pop().split('?')[0] : '');
                        var metaData = {
                            alt: details.alt || filename,
                            text: details.text || details.alt || filename,
                            title: filename
                        };

                        callback(fileUrl, metaData);
                        api.close();
                    }
                }
            });
        } else {
            pickerDialog = editor.windowManager.open({
                title: title,
                file: dialogUrl,
                width: dims.width,
                height: dims.height,
                resizable: true,
                maximizable: true,
                inline: 1
            });
        }
    }

    /**
     * Direct file manager opener for toolbar buttons (insertfile, filemanager)
     */
    function openDirectFileManager() {
        var dims = getDialogDimensions();
        var title = getOption('filemanager_title', 'Médiathèque');
        var dialogUrl = getBaseDialogUrl(0, 1);

        var directDialog = null;
        var handled = false;

        function insertIntoEditor(data) {
            var fileUrl = data.url;
            var filename = data.filename || data.alt || (fileUrl ? fileUrl.split('/').pop().split('?')[0] : '');
            var alt = data.alt || filename;
            var isImage = data.isImage || /\.(jpe?g|png|gif|webp|svg)$/i.test(fileUrl);

            if (isImage) {
                editor.insertContent('<img src="' + fileUrl + '" alt="' + editor.dom.encode(alt) + '" />');
            } else {
                var selectedText = editor.selection.getContent({ format: 'text' });
                var linkText = selectedText || alt || filename || 'Télécharger le fichier';
                editor.insertContent('<a href="' + fileUrl + '" target="_blank">' + editor.dom.encode(linkText) + '</a>');
            }
        }

        var onDirectMessage = function(event) {
            if (!event || !event.data) return;
            if (event.data.sender === 'elfinder' || event.data.sender === 'responsivefilemanager') {
                if (handled) return;
                handled = true;
                window.removeEventListener('message', onDirectMessage, false);

                insertIntoEditor(event.data);

                if (directDialog && typeof directDialog.close === 'function') {
                    directDialog.close();
                }
            }
        };

        window.addEventListener('message', onDirectMessage, false);

        if (parseInt(tinymce.majorVersion, 10) > 4) {
            directDialog = editor.windowManager.openUrl({
                title: title,
                url: dialogUrl,
                width: dims.width,
                height: dims.height,
                onClose: function() {
                    window.removeEventListener('message', onDirectMessage, false);
                },
                onMessage: function(api, details) {
                    if (details.sender === 'elfinder' || details.sender === 'responsivefilemanager' || details.mceAction === 'customAction') {
                        if (handled) return;
                        handled = true;
                        window.removeEventListener('message', onDirectMessage, false);

                        insertIntoEditor(details);
                        api.close();
                    }
                }
            });
        } else {
            directDialog = editor.windowManager.open({
                title: title,
                file: dialogUrl,
                width: dims.width,
                height: dims.height,
                resizable: true,
                maximizable: true,
                inline: 1
            });
        }
    }

    // Register toolbar buttons and menu items if supported by TinyMCE version
    if (editor.ui && editor.ui.registry) {
        // Register 'insertfile' button
        editor.ui.registry.addButton('insertfile', {
            icon: 'browse',
            tooltip: 'Insérer un fichier ou une image (Médiathèque)',
            onAction: function() {
                openDirectFileManager();
            }
        });

        // Register 'filemanager' button
        editor.ui.registry.addButton('filemanager', {
            icon: 'browse',
            tooltip: 'Médiathèque',
            onAction: function() {
                openDirectFileManager();
            }
        });

        // Register 'insertfile' menu item
        editor.ui.registry.addMenuItem('insertfile', {
            icon: 'browse',
            text: 'Insérer fichier / image (Médiathèque)...',
            onAction: function() {
                openDirectFileManager();
            }
        });

        // Register 'filemanager' menu item
        editor.ui.registry.addMenuItem('filemanager', {
            icon: 'browse',
            text: 'Médiathèque...',
            onAction: function() {
                openDirectFileManager();
            }
        });
    }

    return {
        getMetadata: function() {
            return {
                name: 'elFinder File Manager',
                url: 'https://studio-42.github.io/elFinder/'
            };
        }
    };
});
