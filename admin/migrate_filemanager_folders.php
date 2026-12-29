#!/usr/bin/env php
<?php
/**
 * Script de migration des dossiers utilisateurs du filemanager (/fichier/rte/)
 *
 * Ancien schéma : /fichier/rte/{admin_login}
 * Nouveau schéma : /fichier/rte/{admin_id}
 *
 * Ce script :
 *  1. Lit les utilisateurs dans la table `s_admin` (admin_id, admin_login).
 *  2. Renomme chaque dossier `/fichier/rte/{admin_login}` en `/fichier/rte/{admin_id}`
 *     (ou fusionne le contenu si `/fichier/rte/{admin_id}` existe déjà).
 *  3. Crée un lien symbolique relatif `{admin_login} -> {admin_id}` dans `/fichier/rte/`.
 *  4. Signale les éventuels dossiers orphelins (utilisateurs supprimés ou renommés).
 *
 * Après la migration, définir $_Gconfig['filemanagerLoginFolders'] = false dans config.server.php
 * (sinon la médiathèque continue de créer des dossiers par login).
 *
 * Usage :
 *   php admin/migrate_filemanager_folders.php --dry-run
 *   php admin/migrate_filemanager_folders.php
 *   php admin/migrate_filemanager_folders.php --server-addr=127.0.0.1 --dry-run
 *   php admin/migrate_filemanager_folders.php --rte-dir=/chemin/vers/fichier/rte
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Ce script doit être exécuté uniquement en ligne de commande (CLI).\n");
}

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);

// ---------------------------------------------------------------------------
// Parsing des options CLI
// ---------------------------------------------------------------------------
$options = getopt('h', ['dry-run', 'help', 'rte-dir:', 'server-addr:']);

if (isset($options['h']) || isset($options['help'])) {
    echo <<<HELP
Migration des dossiers utilisateurs du filemanager ({login} -> {admin_id} + symlink)

Usage :
  php admin/migrate_filemanager_folders.php [options]

Options :
  --dry-run             Simule la migration sans rien modifier sur le disque
  --rte-dir=CHEMIN      Chemin vers le dossier fichier/rte (défaut: ../fichier/rte)
  --server-addr=IP      Force \$_SERVER['SERVER_ADDR'] avant chargement de config.server.php
  -h, --help            Affiche cette aide

HELP;
    exit(0);
}

$dryRun = isset($options['dry-run']);
$rootDir = realpath(__DIR__ . '/..');
$rteDirOption = isset($options['rte-dir']) ? $options['rte-dir'] : ($rootDir . DIRECTORY_SEPARATOR . 'fichier' . DIRECTORY_SEPARATOR . 'rte');
$rteDir = realpath($rteDirOption);

if ($rteDir === false || !is_dir($rteDir)) {
    fwrite(STDERR, "[ERREUR] Le dossier RTE est introuvable : {$rteDirOption}\n");
    exit(1);
}

echo "=== Migration des dossiers filemanager ===\n";
echo "Dossier RTE : {$rteDir}\n";
echo "Mode        : " . ($dryRun ? "DRY-RUN (aucune modification)" : "EXECUTION REELLE") . "\n\n";

// ---------------------------------------------------------------------------
// Initialisation de la configuration et connexion BDD (oCMS / ADOdb)
// ---------------------------------------------------------------------------
if (!defined('IN_ADMIN')) {
    define('IN_ADMIN', true);
}

// Valeurs par défaut de $_SERVER attendues par include/config/config.server.php en CLI
$_SERVER['DOCUMENT_ROOT'] = $_SERVER['DOCUMENT_ROOT'] ?? $rootDir;
$_SERVER['SCRIPT_NAME'] = $_SERVER['SCRIPT_NAME'] ?? '/admin/migrate_filemanager_folders.php';
$_SERVER['SCRIPT_FILENAME'] = $_SERVER['SCRIPT_FILENAME'] ?? __FILE__;
if (isset($options['server-addr'])) {
    $_SERVER['SERVER_ADDR'] = $options['server-addr'];
} else {
    $_SERVER['SERVER_ADDR'] = $_SERVER['SERVER_ADDR'] ?? '127.0.0.1';
}

$autoloadPath = $rootDir . '/vendor/autoload.php';
if (!file_exists($autoloadPath)) {
    fwrite(STDERR, "[ERREUR] Autoloader Composer introuvable : {$autoloadPath}\n");
    exit(1);
}
require_once $autoloadPath;

$configServerPath = $rootDir . '/include/config/config.server.php';
if (!file_exists($configServerPath)) {
    fwrite(STDERR, "[ERREUR] Fichier de configuration introuvable : {$configServerPath}\n");
    exit(1);
}
require_once $configServerPath;

$connectPath = $rootDir . '/include/config/connect.php';
if (!file_exists($connectPath)) {
    fwrite(STDERR, "[ERREUR] Fichier de connexion BDD introuvable : {$connectPath}\n");
    exit(1);
}
require_once $connectPath;

/** @var ADOConnection|false $co */
global $co;
if (empty($co)) {
    fwrite(STDERR, "[ERREUR] Impossible de se connecter à la base de données. Vérifiez config.server.php (ou passez --server-addr=IP).\n");
    exit(1);
}

// ---------------------------------------------------------------------------
// Fonctions utilitaires
// ---------------------------------------------------------------------------

/**
 * Fusionne récursivement le contenu de $srcDir dans $dstDir sans écraser les fichiers existants.
 *
 * @param string $srcDir
 * @param string $dstDir
 * @param bool   $dryRun
 * @param array  $conflicts Liste des chemins en conflit (remplie par référence)
 * @return bool True si tous les éléments ont pu être déplacés sans erreur ni conflit
 */
function mergeDirectoryContents(string $srcDir, string $dstDir, bool $dryRun, array &$conflicts): bool
{
    $entries = scandir($srcDir);
    if ($entries === false) {
        fwrite(STDERR, "  [ERREUR] Impossible de lire le dossier : {$srcDir}\n");
        return false;
    }

    $allMoved = true;

    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }

        $srcPath = $srcDir . DIRECTORY_SEPARATOR . $entry;
        $dstPath = $dstDir . DIRECTORY_SEPARATOR . $entry;

        // Ancien config.php généré par ResponsiveFileManager : inutile dans le nouveau dossier
        if ($entry === 'config.php' && is_file($srcPath) && file_exists($dstPath)) {
            if ($dryRun) {
                echo "  [DRY-RUN] Suppression de l'ancien config.php en doublon : {$srcPath}\n";
            } else {
                @unlink($srcPath);
            }
            continue;
        }

        if (is_dir($srcPath) && !is_link($srcPath)) {
            if (!file_exists($dstPath)) {
                if ($dryRun) {
                    echo "  [DRY-RUN] Déplacement sous-dossier : {$srcPath} -> {$dstPath}\n";
                } else {
                    if (!rename($srcPath, $dstPath)) {
                        fwrite(STDERR, "  [ERREUR] Échec du déplacement : {$srcPath} -> {$dstPath}\n");
                        $allMoved = false;
                    }
                }
            } elseif (is_dir($dstPath) && !is_link($dstPath)) {
                $subOk = mergeDirectoryContents($srcPath, $dstPath, $dryRun, $conflicts);
                if ($subOk) {
                    if (!$dryRun && !@rmdir($srcPath)) {
                        fwrite(STDERR, "  [ERREUR] Impossible de supprimer le sous-dossier vide : {$srcPath}\n");
                        $allMoved = false;
                    }
                } else {
                    $allMoved = false;
                }
            } else {
                $conflicts[] = $dstPath;
                $allMoved = false;
            }
        } else {
            if (file_exists($dstPath) || is_link($dstPath)) {
                $conflicts[] = $dstPath;
                $allMoved = false;
            } else {
                if ($dryRun) {
                    echo "  [DRY-RUN] Déplacement fichier : {$srcPath} -> {$dstPath}\n";
                } else {
                    if (!rename($srcPath, $dstPath)) {
                        fwrite(STDERR, "  [ERREUR] Échec du déplacement : {$srcPath} -> {$dstPath}\n");
                        $allMoved = false;
                    }
                }
            }
        }
    }

    return $allMoved;
}

// ---------------------------------------------------------------------------
// Lecture des administrateurs en BDD
// ---------------------------------------------------------------------------
$admins = $co->GetAll('SELECT admin_id, admin_login FROM s_admin ORDER BY admin_id ASC');
if ($admins === false) {
    fwrite(STDERR, "[ERREUR] Échec de la requête sur s_admin : " . $co->ErrorMsg() . "\n");
    exit(1);
}

$stats = [
    'migrated'         => 0,
    'merged'           => 0,
    'already_migrated' => 0,
    'skipped'          => 0,
    'errors'           => 0,
];

$knownAdminIds = [];
$knownLogins = [];

foreach ($admins as $admin) {
    $adminId = (string)(int)$admin['admin_id'];
    $rawLogin = trim((string)$admin['admin_login']);

    if ($adminId === '0' || $rawLogin === '') {
        continue;
    }

    $knownAdminIds[$adminId] = true;

    // Candidats possibles pour l'ancien nom de dossier (brut ou nettoyé comme dans connector.php)
    $sanitizedLogin = preg_replace('/[^a-zA-Z0-9_\.-]/', '', $rawLogin);
    $candidates = [$rawLogin];
    if ($sanitizedLogin !== '' && $sanitizedLogin !== $rawLogin) {
        $candidates[] = $sanitizedLogin;
    }

    foreach ($candidates as $oldName) {
        // Sécurité : ignorer les noms réservés ou dangereux
        if (
            $oldName === ''
            || $oldName === '.'
            || $oldName === '..'
            || strcasecmp($oldName, 'General') === 0
            || $oldName === $adminId
            || str_contains($oldName, '/')
            || str_contains($oldName, '\\')
        ) {
            continue;
        }

        $knownLogins[$oldName] = true;

        $oldPath = $rteDir . DIRECTORY_SEPARATOR . $oldName;
        $newPath = $rteDir . DIRECTORY_SEPARATOR . $adminId;

        if (!file_exists($oldPath) && !is_link($oldPath)) {
            $stats['skipped']++;
            continue;
        }

        echo "Admin #{$adminId} ({$oldName}) :\n";

        // Cas 1 : l'ancien chemin est déjà un lien symbolique
        if (is_link($oldPath)) {
            $target = readlink($oldPath);
            $resolvedOld = realpath($oldPath);
            $resolvedNew = realpath($newPath);
            if ($target === $adminId || ($resolvedOld !== false && $resolvedOld === $resolvedNew)) {
                echo "  [OK] Déjà migré (symlink {$oldName} -> {$target})\n";
                $stats['already_migrated']++;
            } else {
                echo "  [WARN] Symlink existant pointant vers une autre cible ({$oldName} -> {$target}), ignoré.\n";
                $stats['errors']++;
            }
            continue;
        }

        // Vérifier que la source est bien un dossier
        if (!is_dir($oldPath)) {
            echo "  [WARN] {$oldPath} n'est pas un dossier, ignoré.\n";
            $stats['errors']++;
            continue;
        }

        // Cas 2 : le nouveau dossier {admin_id} n'existe pas encore -> renommage simple + symlink relatif
        if (!file_exists($newPath) && !is_link($newPath)) {
            if ($dryRun) {
                echo "  [DRY-RUN] rename('{$oldName}', '{$adminId}')\n";
                echo "  [DRY-RUN] symlink('{$adminId}', '{$oldName}')\n";
                $stats['migrated']++;
            } else {
                if (!rename($oldPath, $newPath)) {
                    fwrite(STDERR, "  [ERREUR] Impossible de renommer {$oldPath} en {$newPath}\n");
                    $stats['errors']++;
                    continue;
                }
                if (!symlink($adminId, $oldPath)) {
                    fwrite(STDERR, "  [ERREUR] Dossier renommé en {$newPath}, mais échec de la création du symlink {$oldPath} -> {$adminId}\n");
                    $stats['errors']++;
                    continue;
                }
                echo "  [OK] Renommé en {$adminId} + symlink créé ({$oldName} -> {$adminId})\n";
                $stats['migrated']++;
            }
            continue;
        }

        // Cas 3 : le nouveau dossier {admin_id} existe déjà -> fusion puis remplacement par symlink relatif
        if (is_link($newPath) || !is_dir($newPath)) {
            fwrite(STDERR, "  [ERREUR] La cible {$newPath} existe déjà mais n'est pas un dossier valide, ignoré.\n");
            $stats['errors']++;
            continue;
        }

        echo "  [INFO] Le dossier cible {$adminId} existe déjà : fusion du contenu de {$oldName}...\n";
        $conflicts = [];
        $mergedOk = mergeDirectoryContents($oldPath, $newPath, $dryRun, $conflicts);

        if (!empty($conflicts)) {
            fwrite(STDERR, "  [CONFLIT] Fichiers déjà présents dans {$adminId} (non écrasés) :\n");
            foreach ($conflicts as $conflictPath) {
                fwrite(STDERR, "    - {$conflictPath}\n");
            }
            fwrite(STDERR, "  [WARN] Le dossier {$oldName} n'a pas été supprimé ni remplacé par un symlink.\n");
            $stats['errors']++;
            continue;
        }

        if (!$mergedOk) {
            fwrite(STDERR, "  [ERREUR] La fusion de {$oldName} vers {$adminId} a échoué.\n");
            $stats['errors']++;
            continue;
        }

        if ($dryRun) {
            echo "  [DRY-RUN] rmdir('{$oldName}')\n";
            echo "  [DRY-RUN] symlink('{$adminId}', '{$oldName}')\n";
            $stats['merged']++;
        } else {
            if (!rmdir($oldPath)) {
                fwrite(STDERR, "  [ERREUR] Impossible de supprimer l'ancien dossier {$oldPath} (non vide ?).\n");
                $stats['errors']++;
                continue;
            }
            if (!symlink($adminId, $oldPath)) {
                fwrite(STDERR, "  [ERREUR] Fusion réussie, mais échec de la création du symlink {$oldPath} -> {$adminId}\n");
                $stats['errors']++;
                continue;
            }
            echo "  [OK] Fusionné dans {$adminId} + symlink créé ({$oldName} -> {$adminId})\n";
            $stats['merged']++;
        }
    }
}

// ---------------------------------------------------------------------------
// Détection des dossiers orphelins dans /fichier/rte/
// ---------------------------------------------------------------------------
$orphans = [];
$allEntries = scandir($rteDir);
if ($allEntries !== false) {
    foreach ($allEntries as $entry) {
        if ($entry === '.' || $entry === '..' || strcasecmp($entry, 'General') === 0) {
            continue;
        }
        $fullPath = $rteDir . DIRECTORY_SEPARATOR . $entry;
        if (is_link($fullPath) || !is_dir($fullPath)) {
            continue;
        }
        if (isset($knownAdminIds[$entry]) || isset($knownLogins[$entry])) {
            continue;
        }
        $orphans[] = $entry;
    }
}

// ---------------------------------------------------------------------------
// Résumé final
// ---------------------------------------------------------------------------
echo "\n=== Résumé ===\n";
echo "Migrés (renommés + symlink) : {$stats['migrated']}\n";
echo "Fusionnés + symlink         : {$stats['merged']}\n";
echo "Déjà migrés                 : {$stats['already_migrated']}\n";
echo "Sans ancien dossier         : {$stats['skipped']}\n";
echo "Erreurs / conflits          : {$stats['errors']}\n";

if (!empty($orphans)) {
    echo "\n[ATTENTION] Dossiers non associés à un utilisateur actuel dans s_admin :\n";
    foreach ($orphans as $orphan) {
        echo "  - {$orphan}\n";
    }
    echo "Vérifiez s'il s'agit d'anciens utilisateurs supprimés ou dont le login a changé.\n";
}

if ($dryRun) {
    echo "\n(Mode --dry-run : aucune modification n'a été effectuée.)\n";
}

if ($_Gconfig['filemanagerLoginFolders'] ?? true) {
    echo "\n[A FAIRE] Une fois la migration terminée, définir \$_Gconfig['filemanagerLoginFolders'] = false dans config.server.php.\n";
}

exit($stats['errors'] > 0 ? 1 : 0);
