<?php

/**
 * Contrôle de tools/sync-demo.php : deux faux sites, un vrai MySQL et un mini serveur FTP.
 *
 *   ddev exec php tests/sync_demo.php
 *
 * Crée puis supprime les bases ocms_sync_prod et ocms_sync_demo (serveur : DB_HOST, compte root / DB_ROOT).
 */
if (PHP_SAPI != 'cli') {
    die();
}

// Mini serveur FTP : php tests/sync_demo.php ftp port racine
if (($argv[1] ?? '') == 'ftp') {
    $srv = stream_socket_server("tcp://127.0.0.1:$argv[2]");
    while ($c = stream_socket_accept($srv, -1)) {
        $dit = fn($m) => fwrite($c, $m . "\r\n");
        $dit('220 test');
        $cwd = '/';
        $connu = false;
        while (($l = fgets($c)) !== false) {
            [$cmd, $arg] = explode(' ', rtrim($l), 2) + [1 => ''];
            $f = $argv[3] . (str_starts_with($arg, '/') ? '' : $cwd . '/') . $arg;
            match (strtoupper($cmd)) {
                'USER' => $dit('331 mdp'),
                'PASS' => $dit(($connu = $arg == 'm#t:p@sse') ? '230 ok' : '530 non'),
                'PWD' => $dit("257 \"$cwd\""),
                'TYPE' => $dit('200 ok'),
                'CWD' => is_dir($f) ? [$cwd = str_starts_with($arg, '/') ? $arg : "$cwd/$arg", $dit('250 ok')] : $dit('550 non'),
                'EPSV' => [$d = stream_socket_server('tcp://127.0.0.1:0'), $dit('229 ok (|||' . explode(':', stream_socket_get_name($d, false))[1] . '|)')],
                'STOR' => [$dit('150 ok'), $x = stream_socket_accept($d), $connu && file_put_contents($f, stream_get_contents($x)), $dit('226 ok')],
                'DELE' => $dit($connu && @unlink($f) ? '250 ok' : '550 non'),
                'QUIT' => $dit('221 fin'),
                default => $dit('502 non'),
            };
        }
    }
    exit;
}

$tmp = sys_get_temp_dir() . '/ocms-sync-' . getmypid();
$hote = getenv('DB_HOST') ?: 'db';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli($hote, 'root', getenv('DB_ROOT') ?: 'root');
$db->set_charset('utf8mb4');
$procs = [];
$effacer = function ($d) use (&$effacer) {
    foreach (array_diff(scandir($d), ['.', '..']) as $f) {
        is_dir("$d/$f") && !is_link("$d/$f") ? $effacer("$d/$f") : unlink("$d/$f");
    }
    rmdir($d);
};
register_shutdown_function(function () use (&$procs, $db, $tmp, $effacer) {
    array_map('proc_terminate', $procs);
    $db->query('DROP DATABASE IF EXISTS ocms_sync_prod');
    $db->query('DROP DATABASE IF EXISTS ocms_sync_demo');
    $db->query("DROP USER IF EXISTS 'ocms_sync'@'%'");
    $effacer($tmp);
});

$verifie = function ($quoi, $ok, $detail = '') {
    echo($ok ? 'ok    ' : 'ÉCHEC ') . $quoi . "\n";
    if (!$ok) {
        echo $detail . "\n";
        exit(1);
    }
};
$config = function ($site, $base, $user = 'root', $mdp = null) use ($tmp, $hote) {
    $mdp ??= getenv('DB_ROOT') ?: 'root';
    // config.server.php désigne une mauvaise base : c'est config.locale.php qui doit gagner
    file_put_contents("$tmp/$site/include/config/config.server.php", '<?php global $_bdd_bdd, $_Gconfig; echo "bruit"; $_bdd_bdd = "mauvaise";');
    file_put_contents("$tmp/$site/include/config/config.locale.php", "<?php \$_bdd_host = '$hote'; \$_bdd_type = 'mysqli';"
        . "\$_bdd_user = '$user'; \$_bdd_pwd = '$mdp'; \$_bdd_bdd = '$base'; \$_Gconfig['postPushToken'] = 'jeton';");
};

foreach (['prod', 'demo'] as $site) {
    foreach (['include/config', 'admin', 'fichier'] as $d) {
        mkdir("$tmp/$site/$d", 0777, true);
    }
    $config($site, "ocms_sync_$site");
    file_put_contents("$tmp/$site/admin/post-push.php", '<?php if ($_POST["token"] !== "jeton") { http_response_code(403); } touch(__DIR__ . "/passe"); echo "caches vidés";');
    $db->query("DROP DATABASE IF EXISTS ocms_sync_$site");
    $db->query("CREATE DATABASE ocms_sync_$site CHARACTER SET utf8mb4");
}

$piege = "a'b\"c\\d;\n-- @@\nligne\r\0 é 😀 <?php echo 1;";
$db->select_db('ocms_sync_prod');
$db->query("SET sql_mode = 'NO_AUTO_VALUE_ON_ZERO,ALLOW_INVALID_DATES', foreign_key_checks = 0");
foreach ([
    'CREATE TABLE a_enfant (id INT PRIMARY KEY, fk INT, FOREIGN KEY (fk) REFERENCES parent (id)) ENGINE=InnoDB',
    'CREATE TABLE parent (id INT AUTO_INCREMENT PRIMARY KEY, txt TEXT, bin BLOB, vide BLOB, b BIT(4), d DATETIME, n DECIMAL(20,6), dbl DECIMAL(20,6) AS (n * 2) STORED) ENGINE=InnoDB',
    'CREATE TABLE latin (t VARCHAR(50)) CHARACTER SET latin1',
    'CREATE TABLE gros (id INT PRIMARY KEY, t TEXT)',
    'CREATE TABLE s_lock (id INT)',
    'CREATE TABLE os_word (id INT)',
    'INSERT INTO os_word VALUES (1)',
    "CREATE TABLE s_rubrique (rubrique_id INT PRIMARY KEY, ocms_version INT, rubrique_type VARCHAR(20), rubrique_url_fr VARCHAR(255), rubrique_url_en VARCHAR(255))",
    "INSERT INTO s_rubrique VALUES (1, 1, 'siteroot', ';www.a.fr;a.fr;', ''), (2, 1, 'siteroot', 'www.a.fr', ';127.0.0.1:9102;www.a.fr;'), (3, 3, 'siteroot', ';autre.fr;', ''), (4, 1, 'page', 'page', '')",
    'CREATE TABLE contacts (mail VARCHAR(50))',
    "INSERT INTO parent (id, txt, bin, vide, b, d, n) VALUES (0, '" . $db->real_escape_string($piege) . "', 0x00ff27, '', 5, '0000-00-00', 12345678901234.123456), (7, NULL, NULL, NULL, NULL, NULL, NULL)",
    'INSERT INTO a_enfant VALUES (1, 7)',
    "INSERT INTO latin VALUES ('été € œuf')",
    "INSERT INTO gros SELECT seq, REPEAT('é', 400) FROM seq_1_to_3000",
    'INSERT INTO s_lock VALUES (1)',
    "INSERT INTO contacts VALUES ('a@example.invalid')",
    'CREATE VIEW z_base AS SELECT id, txt FROM parent',
    'CREATE VIEW a_vue AS SELECT id FROM z_base',
    'CREATE TRIGGER trg BEFORE INSERT ON latin FOR EACH ROW BEGIN SET NEW.t = UPPER(NEW.t); END',
    'USE ocms_sync_demo',
    'CREATE TABLE parent (ancien INT)',
    'INSERT INTO parent VALUES (42)',
    'CREATE TABLE propre_demo (id INT)',
] as $sql) {
    $db->query($sql);
}

$fichiers = [
    'a.txt' => 'a',
    'vide.txt' => '',
    's_rubrique/12/été 100% + #1.jpg' => random_bytes(5000),
    's_rubrique/12/.htaccess' => 'Options -Indexes',
    'gros.bin' => str_repeat(random_bytes(1024), 20000),
];
for ($i = 0; $i < 450; $i++) {
    $fichiers["lot/$i.txt"] = "f$i";
}
foreach ($fichiers as $f => $txt) {
    @mkdir(dirname("$tmp/prod/fichier/$f"), 0777, true);
    file_put_contents("$tmp/prod/fichier/$f", $txt);
    touch("$tmp/prod/fichier/$f", 1500000000);
}
mkdir("$tmp/demo/fichier/vieux/sous", 0777, true);
file_put_contents("$tmp/demo/fichier/vieux/sous/x.txt", 'x');
file_put_contents("$tmp/demo/fichier/a.txt", 'b');

$lance = function (array $cmd, array $env = []) use (&$procs, $tmp) {
    $procs[] = proc_open($cmd, [['file', '/dev/null', 'r'], ['file', "$tmp/log", 'a'], ['file', "$tmp/log", 'a']], $p, null, $env + getenv());
};
$lance([PHP_BINARY, __FILE__, 'ftp', '9121', $tmp]);
foreach (['prod' => 9101, 'demo' => 9102] as $site => $port) {
    $lance([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', "$tmp/$site"], ['PHP_CLI_SERVER_WORKERS' => '3']);
}
sleep(1);

$phploy = '';
foreach (['prod' => 9101, 'demo' => 9102] as $site => $port) {
    $phploy .= "[$site]\nscheme = ftp\nhost = 127.0.0.1\nport = 9121\nuser = u\npass = \"m#t:p@sse\"\npath = /$site\nurl = http://127.0.0.1:$port\n";
}
file_put_contents("$tmp/phploy.ini", $phploy . "sync_vides[] = contacts\n");

$sync = function ($args = '--oui') use ($tmp) {
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/tools/sync-demo.php') . " $tmp $args 2>&1 </dev/null", $out, $code);
    return [$code, implode("\n", $out)];
};
$lit = fn($sql) => $db->query($sql)->fetch_all();
$agents = fn() => array_merge(glob("$tmp/*/sync-*.php"), glob("$tmp/prod/include/sync_demo"));

[$code, $out] = $sync('--simulation');
$verifie('simulation', $code == 0 && $lit('SELECT * FROM ocms_sync_demo.parent') == [['42']]
    && file_get_contents("$tmp/demo/fichier/a.txt") == 'b', $out);
$verifie('agents retirés, prod intacte', !$agents(), print_r($agents(), true));

[$code] = $sync('');
$verifie('sans confirmation : abandon', $code == 1 && $lit('SELECT * FROM ocms_sync_demo.parent') == [['42']]);

[$code, $out] = $sync('--oui --cible=prod');
$verifie('écriture sur [prod] refusée', $code == 1 && str_contains($out, 'Refus'), $out);

// Compte sans le droit TRIGGER : l'import échoue à la fin
$db->query("CREATE USER 'ocms_sync'@'%' IDENTIFIED BY 'x'");
$db->query("GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, ALTER, INDEX, REFERENCES, CREATE VIEW, SHOW VIEW ON ocms_sync_demo.* TO 'ocms_sync'@'%'");
$config('demo', 'ocms_sync_demo', 'ocms_sync', 'x');
[$code, $out] = $sync();
$verifie('import en échec : base de démo remise en état', $code == 1 && str_contains($out, 'état précédent')
    && $lit('SELECT * FROM ocms_sync_demo.parent') == [['42']] && !$agents(), $out);
$config('demo', 'ocms_sync_demo');

[$code, $out] = $sync();
$verifie('synchronisation', $code == 0 && !$agents(), $out);
foreach (['parent', 'a_enfant', 'latin', 'gros', 'a_vue'] as $t) {
    $verifie("table $t identique", $lit("SELECT * FROM ocms_sync_prod.$t") === $lit("SELECT * FROM ocms_sync_demo.$t"));
}
$verifie('tables vidées', $lit('SELECT * FROM ocms_sync_demo.contacts') == [] && $lit('SELECT * FROM ocms_sync_demo.s_lock') == []
    && $lit('SELECT * FROM ocms_sync_demo.os_word') == []);
$d = '127.0.0.1:9102';
$verifie('domaine de démo ajouté au siteroot n°1 seulement', $lit('SELECT rubrique_url_fr, rubrique_url_en FROM ocms_sync_demo.s_rubrique ORDER BY rubrique_id')
    == [[";www.a.fr;a.fr;$d;", ";$d;"], [";www.a.fr;$d;", ";$d;www.a.fr;"], [';autre.fr;', ''], ['page', '']], $out);
$verifie('rubrique_url de la prod inchangé', $lit('SELECT rubrique_url_fr FROM ocms_sync_prod.s_rubrique WHERE rubrique_id = 1') == [[';www.a.fr;a.fr;']]);
$verifie('table propre à la démo conservée', $lit("SHOW TABLES FROM ocms_sync_demo LIKE 'propre_demo'") != []);
$verifie('trigger copié', count($lit('SHOW TRIGGERS FROM ocms_sync_demo')) == 1);
foreach ($fichiers as $f => $txt) {
    if (@file_get_contents("$tmp/demo/fichier/$f") !== $txt || filemtime("$tmp/demo/fichier/$f") != 1500000000) {
        $verifie("fichier $f", false);
    }
}
$verifie('fichiers identiques, anciens supprimés', !file_exists("$tmp/demo/fichier/vieux") && !glob("$tmp/demo/fichier/{,*/}*.sync-part", GLOB_BRACE));
$verifie('post-push appelé', is_file("$tmp/demo/admin/passe"));

[$code, $out] = $sync('--simulation');
$verifie('deuxième passage : rien à copier', str_contains($out, ' 0 à copier') && str_contains($out, ' 0 à supprimer'), $out);

[$code, $out] = $sync('--oui --restaurer');
$verifie('restauration exacte', $code == 0 && $lit('SELECT * FROM ocms_sync_demo.parent') == [['42']]
    && $lit('SHOW TABLES FROM ocms_sync_demo') == [['parent'], ['propre_demo']], $out);

$config('demo', 'ocms_sync_prod');
[$code, $out] = $sync();
$verifie('même base des deux côtés : arrêt', $code == 1 && str_contains($out, 'la même base')
    && count($lit('SELECT * FROM ocms_sync_prod.parent')) == 2 && !$lit("SHOW TABLES FROM ocms_sync_prod LIKE 'sync_demo%'"), $out);

echo "Tout est bon.\n";
