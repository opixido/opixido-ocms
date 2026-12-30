<?php

/**
 * Protection CSRF de l'administration : un autre site ne peut pas faire exécuter
 * une action à un administrateur connecté.
 *
 * - toute requête POST doit porter le jeton de session
 * - une requête GET doit le porter si elle contient un des paramètres ci-dessous
 *
 * Pour un lien d'action, toujours passer par adminActionUrl(). Les formulaires et
 * les appels AJAX sont signés par csrfScript().
 */
const CSRF_GET_PARAMS = [
    'xhr', 'globalAction', 'userAction', 'tableAction', 'genform_relinvaction', 'mass_action',
    'delId', 'genform_upfk', 'genform_downfk', 'vider', 'destroy', 'logout', 'soumis', 'doCsv',
    'validRte', 'validRte_x', 'validRteClose', 'validRteClose_x', 'ocms_searchReindex',
    'haut_1', 'bas_1',
];

/** Paramètres qui portent un nom de table ou de champ, et composent les requêtes SQL */
const SQL_NAME_PARAMS = [
    'curTable', 'table', 'relOne', 'champ', 'curChamp', 'curTableKey',
    'newTable', 'tableToUpdate', 'fieldToUpdate', 'insertOtherField', 'genform__add_sub_table',
];

/**
 * Les noms de tables et de champs reçus sont-ils de simples noms ?
 * Un nom ne peut pas être échappé dans une requête : tout autre caractère est refusé.
 * Les clés genform_* contiennent aussi des noms, séparés par __ ou _-_
 */
function areSqlNamesValid(array $params)
{
    $ok = true;
    $noms = array_intersect_key($params, array_flip(SQL_NAME_PARAMS));
    array_walk_recursive($noms, function ($nom) use (&$ok) {
        $ok = $ok && preg_match('#^[\w.]*$#D', (string)$nom);
    });
    $cles = array_filter(array_keys($params), fn($cle) => str_starts_with($cle, 'genform_'));
    return $ok && count($cles) === count(preg_grep('#^\w+(-\w+)*$#D', $cles));
}

function csrfToken()
{
    return $_SESSION['gs_csrf'] ??= bin2hex(random_bytes(32));
}

/**
 * Ces paramètres d'URL déclenchent-ils une action ?
 */
function isAdminAction(array $params)
{
    // Présent mais vide dans l'URL de la pagination des listes
    if (empty($params['mass_action'])) {
        unset($params['mass_action']);
    }

    return array_intersect(CSRF_GET_PARAMS, array_keys($params))
        || array_diff(array_keys((array)($params['genform_action'] ?? [])), ['view', 'edit']);
}

/**
 * Crée l'URL d'un lien de l'admin, avec le jeton si c'est une action.
 * Les paramètres vides sont retirés. Le résultat peut aller tel quel dans un attribut HTML.
 *
 * @param array $params ex : ['globalAction' => 'emptyCache']
 * @return string
 */
function adminActionUrl(array $params)
{
    unset($params['gs_csrf']);
    $params = array_filter($params, fn($v) => $v !== false && $v !== '');
    if (isAdminAction($params)) {
        $params['gs_csrf'] = csrfToken();
    }
    return '?' . http_build_query($params);
}

function isCsrfValid()
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['gs_csrf'] ?? $_GET['gs_csrf'] ?? '';
    return is_string($token) && hash_equals(csrfToken(), $token);
}

/**
 * Bloque la requête en cours si elle demande une action sans le bon jeton
 *
 * @param bool $justLoggedIn le formulaire de connexion n'a pas de jeton : seule son URL compte
 */
function checkCsrf($justLoggedIn)
{
    $isRead = $justLoggedIn || in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true);

    if (($isRead && !isAdminAction($_GET)) || isCsrfValid()) {
        return;
    }

    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');

    if (!$isRead || isset($_GET['xhr'])) {
        die('Action refusée : votre session a changé. Copiez vos modifications non enregistrées, puis rechargez la page.');
    }

    // Favori, lien reçu par e-mail ou lien d'un plugin sans jeton : on demande confirmation
    $params = $_GET;
    unset($params['gs_csrf']);
    die('<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><title>Confirmation</title></head>
        <body style="font-family:sans-serif;max-width:600px;margin:80px auto">
        <h1>Confirmer cette action ?</h1>
        <p>Si vous ne l\'avez pas demandée, annulez.</p>
        <p><code>' . htmlspecialchars(urldecode(http_build_query($params)), ENT_QUOTES | ENT_SUBSTITUTE) . '</code></p>
        <p><a href="index.php">Annuler</a> &nbsp; <a href="' . adminActionUrl($params) . '">Confirmer</a></p>
        </body></html>');
}

/**
 * Signe les appels AJAX et les formulaires envoyés vers le site, plugins compris.
 * À placer dans le <head> de chaque page de l'admin.
 */
function csrfScript()
{
    return '<script type="text/javascript">
    (function (token, actions) {
        function isLocal(url) {
            try {
                return new URL(url || "", document.baseURI).origin === location.origin;
            } catch (e) {
                return false;
            }
        }

        var open = XMLHttpRequest.prototype.open;
        XMLHttpRequest.prototype.open = function (method, url) {
            var res = open.apply(this, arguments);
            if (isLocal(url)) {
                this.setRequestHeader("X-CSRF-Token", token);
            }
            return res;
        };

        function sign(form) {
            var isPost = (form.getAttribute("method") || "").toLowerCase() === "post";
            if (!isLocal(form.getAttribute("action")) || (!isPost && !actions.some(function (name) {
                var field = form.querySelector("[name=\'" + name + "\']");
                return field && field.value;
            }))) {
                return;
            }
            var input = form.querySelector("input[name=gs_csrf]");
            if (!input) {
                input = document.createElement("input");
                input.type = "hidden";
                input.name = "gs_csrf";
                form.appendChild(input);
            }
            input.value = token;
        }

        // form.submit() ne déclenche pas l\'événement submit
        var submit = HTMLFormElement.prototype.submit;
        HTMLFormElement.prototype.submit = function () {
            sign(this);
            return submit.call(this);
        };
        window.addEventListener("submit", function (e) {
            sign(e.target);
        }, true);
    })(' . json_encode(csrfToken()) . ', ' . json_encode(CSRF_GET_PARAMS) . ');
    </script>';
}
