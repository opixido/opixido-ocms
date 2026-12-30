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


if (!class_exists('genSecurity')) {

    /**
     * Gestion des autorisations d'accès
     */
    class genSecurity
    {

        public $authentified = false;
        public $adminuser = "";
        public $adminnom = "";
        public $adminid = "";
        public $checkedAuth = false;
        public $justLoggedIn = false;
        public $admintype = "";
        public $admindroits = "";
        public $superAdmin = false;
        public $myroles = false;
        public $tables = [];
        public $uniqueId = null;
        public $roles = [];
        public $cacheRow = [];
        public $crypto = null;
        public $adminemail = '';
        public $doneActions;

        public function __construct()
        {

            global $alreadySecurising;
            global $gs_roles;

            /**
             * Type de Crypto
             */
            $this->crypto = new Crypt_AES();
            $this->crypto->setKey(\CRYPTO_KEY);
            $this->tables = getTables();

            /**
             * Clef unique pour la requete en cours
             */
            $this->uniqueId = random_int(0, mt_getrandmax());

            /**
             * Singleton manuel ...
             */
            if (ake($GLOBALS, 'gs_alreadySecurising')) {
                trigger_error('Trop d\'instances de genSecurity, verifier le code php', E_USER_ERROR);
            }
            $GLOBALS['gs_alreadySecurising'] = true;

            /**
             * Infos sur l'utilisateur
             */
            $this->roles = $gs_roles;
            $this->cacheRow = [];

            if (!empty($_POST['gs_adminpassword']) && is_string($_POST['gs_adminpassword']) && is_string($_POST['gs_adminuser'] ?? null)) {
                $this->login($_POST['gs_adminuser'], $_POST['gs_adminpassword']);
            }

            if (ake($_POST, 'gs_logout') && $_GET['gs_logout']) {
                $this->clearAuth();
            }

            $this->checkAuth();
        }

        public function encrypt($str)
        {
            return $this->crypto->encrypt($str);
        }

        public function decrypt($str)
        {
            return $this->crypto->decrypt($str);
        }

        public function recurseArbo($rubrique_id = 0, $fk_rub = 0)
        {
            /*
              On stock toutes les rubriques auquelles on a acc�
             */

            $this->allowedRubs[$rubrique_id] = true;
            if ($fk_rub) {
                $this->allowedRubs[$fk_rub] = true;
            }
            $sql = 'SELECT rubrique_id FROM s_rubrique WHERE  fk_rubrique_id = ' . $rubrique_id . ' ';
            $res = GetAll($sql);

            foreach ($res as $row) {
                $this->recurseArbo($row['rubrique_id']);
            }
        }

        public function needAuth()
        {

            if (!$this->authentified) {

                $this->showForm();
                die();
            } else {
                return true;
            }
        }

        public function notifyAdd($table, $id)
        {
            /*             * *
              Methode à appeller apres un ajout dans une table, afin de mettre a jour le cache
             */
            if (!empty($this->myroles[$table]) && $this->myroles[$table]['type'] !== 'all') {
                $this->myroles[$table]['rows'][] = $id;
                $this->myroles[$table]['initrows'][] = $id;
                $_SESSION['myRoles'][$table]['rows'][] = $id;
                $_SESSION['myRoles'][$table]['initrows'][] = $id;
                $this->cacheRow[$table . "_-_" . $id] = false;
            }
        }

        public function isLogged()
        {
            return $this->checkAuth();
        }

        /**
         * Vérifie le mot de passe et ouvre la session
         *
         * @param string $user
         * @param string $password
         * @return bool
         */
        private function login($user, $password)
        {
            $row = GetSingle('SELECT admin_id, admin_login, admin_pwd, admin_last_cx FROM s_admin WHERE admin_login = ' . sql($user));

            // Un octet par échec, par compte et par adresse. 10 échecs : 15 minutes d'attente
            // shortcut: remis à zéro quand on vide le cache, à passer en base si cela devient gênant
            $echecs = GEN_INCLUDE_PATH . '/cache/login_' . hash('sha256', $_SERVER['REMOTE_ADDR'] . '|' . ($row['admin_id'] ?? mb_strtolower($user)));
            if (is_file($echecs) && filemtime($echecs) < time() - 900) {
                unlink($echecs);
            }
            if (is_file($echecs) && filesize($echecs) >= 10) {
                $GLOBALS['errors'] = 'Trop d\'essais. Réessayez dans 15 minutes.';
                return false;
            }

            if (empty($row['admin_pwd']) || !password_verify($password, $row['admin_pwd'])) {
                file_put_contents($echecs, '.', FILE_APPEND | LOCK_EX);
                $GLOBALS['errors'] = ta('error_bad_login_or_password');
                return false;
            }

            if (is_file($echecs)) {
                unlink($echecs);
            }

            // Nouvel identifiant de session, pour ne pas reprendre celui d'avant la connexion
            session_regenerate_id(true);
            $cookie = session_get_cookie_params();
            setcookie(session_name(), session_id(), [
                'expires' => $cookie['lifetime'] ? time() + $cookie['lifetime'] : 0,
                'path' => $cookie['path'],
                'domain' => $cookie['domain'],
                'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] != 'off',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);

            unset($_SESSION['myRoles']);
            $_SESSION['gs_admin_id'] = $row['admin_id'];
            $_SESSION['gs_adminuser'] = $row['admin_login'];
            $_SESSION['gs_admin_key'] = hash('sha256', $row['admin_pwd']);
            $_SESSION['last_cx'] = $row['admin_last_cx'];
            DoSql('UPDATE s_admin SET admin_last_cx = NOW() WHERE admin_id = ' . sql($row['admin_id'], 'int'));
            $this->justLoggedIn = true;

            return true;
        }

        public function checkAuth()
        {
            if ($this->checkedAuth) {
                return $this->authentified;
            }
            $this->checkedAuth = true;

            // Restes de l'ancien fonctionnement, qui gardait le mot de passe
            unset($_SESSION['gs_adminpassword']);
            if (isset($_COOKIE['gs_admin'])) {
                setcookie('gs_admin', '', ['expires' => time() - 3600]);
            }

            if (empty($_SESSION['gs_admin_id'])) {
                return false;
            }

            $row = GetSingle('SELECT admin_nom, admin_pwd, admin_type, admin_id, admin_email FROM s_admin WHERE admin_id = ' . sql($_SESSION['gs_admin_id'], 'int'));
            if (!is_array($row)) {
                return false;
            }

            // Compte supprimé ou mot de passe changé : la session n'est plus valable
            if (empty($row['admin_pwd']) || !hash_equals(hash('sha256', $row['admin_pwd']), $_SESSION['gs_admin_key'] ?? '')) {
                unset($_SESSION['gs_admin_id'], $_SESSION['gs_adminuser'], $_SESSION['gs_admin_key'], $_SESSION['superAdmin'], $_SESSION['myRoles']);
                return false;
            }

            $this->authentified = true;
            $this->adminuser = $_SESSION['gs_adminuser'];
            $this->adminnom = $row['admin_nom'];
            $this->adminid = $row['admin_id'];
            $this->admintype = $row['admin_type'];
            $this->adminemail = $row['admin_email'];

            $this->getRoles();
            $_SESSION['superAdmin'] = $this->superAdmin;

            return true;
        }

        /**
         * Récupère la liste de mes roles
         * et les droits associés aux tables et enregistrements
         *
         */
        public function getRoles($force = false)
        {

            global $_Gconfig;

            if (!empty($_SESSION['myRoles']) && !$force) {
                $this->myroles = $_SESSION['myRoles'];
                return;
            }
            $this->myroles = [];

            $sql = 'SELECT * FROM s_admin_role AS AR, s_role AS R , s_role_table AS RT WHERE
    					AR.fk_admin_id = "' . $this->adminid . '" 
    					AND
    					AR.fk_role_id = R.role_id
    					AND 
    					RT.fk_role_id = R.role_id
    					
    				';
            $res = GetAll($sql);

            if (isset($res[0]['role_table_table']) && $res[0]['role_table_table'] == 'all') {
                $this->superAdmin = True;

                return;
            }

            foreach ($res as $row) {

                if (strpos($row['role_table_champs'], ',')) {
                    $champs = $row['role_table_champs'] ? explode(',', $row['role_table_champs']) : 'all';
                } else {
                    $row['role_table_champs'] = str_replace("\r", "\n", $row['role_table_champs']);
                    $row['role_table_champs'] = str_replace("\n\n", "\n", $row['role_table_champs']);
                    $champs = $row['role_table_champs'] ? explode("\n", $row['role_table_champs']) : 'all';
                }

                $acs = array_values(explode(',', $row['role_table_actions']));
                $actions = [];
                foreach ($acs as $v) {
                    if ($v)
                        $actions[$v] = true;
                }
                /*
                  $actions[] = 'edit';
                  $actions[] = 'view';
                 */

                /**
                 * On definit les droits par défaut
                 */
                $tro = [
                    'view' => $row['role_table_view'],
                    'add' => $row['role_table_add'],
                    'edit' => $row['role_table_edit'],
                    'del' => $row['role_table_delete'],
                    'champs' => $champs,
                    'condition' => ['arbo' => 1, 'proprio' => 1],
                    'actions' => $actions,
                    'type' => $row['role_table_type'],
                    'rows' => [],
                    'initrows' => []
                ];

                if (isset($this->myroles[$row['role_table_table']]) && is_array($this->myroles[$row['role_table_table']])) {

                    $this->myroles[$row['role_table_table']]['rows'] ??= [];
                    $this->myroles[$row['role_table_table']]['rows'] = array_merge($this->myroles[$row['role_table_table']]['rows'], $tro['rows']);

                    $this->myroles[$row['role_table_table']]['initrows'] ??= [];
                    $this->myroles[$row['role_table_table']]['initrows'] = array_merge($this->myroles[$row['role_table_table']]['initrows'], $tro['initrows']);
                                
                } else {
                    $this->myroles[$row['role_table_table']] = $tro;
                }


                /**
                 * Si on est dans un type PerUser on sélectionne les rows auquel cet user a accès
                 */
                if ($row['role_table_type'] == 'per_user') {


                    $sql = 'SELECT * FROM s_admin_rows
    						WHERE fk_admin_id = "' . $this->adminid . '" 
    						AND fk_table = "' . $row['role_table_table'] . '"';
                    $rRes = GetAll($sql);

                    /**
                     * On autorise toutes ces rows là
                     */
                    foreach ($rRes as $rRow) {
                        $this->myroles[$row['role_table_table']]['rows'][] = $rRow['fk_row_id'];
                        $this->myroles[$row['role_table_table']]['initrows'][] = $rRow['fk_row_id'];
                        /*
                          $tmp = array();
                          if ($row['role_table_table'] == 's_rubrique') {
                          $sql = 'SELECT rubrique_id FROM s_rubrique WHERE rubrique_id = ' . $rRow['fk_row_id'];
                          $rowww = GetSingle($sql);
                          $tmp[] = $rowww['rubrique_id'];

                          }
                         */
                    }
                    /* debug($rRes);
                      $this->myroles[$row['role_table_table']]['rows'] = array_merge($this->myroles[$row['role_table_table']]['rows'], $tmp);
                      $this->myroles[$row['role_table_table']]['initrows'] = array_merge($this->myroles[$row['role_table_table']]['initrows'], $tmp);
                     */

                    /**
                     * On autorise toutes les tables de relation inverse
                     * avec comme condition "arbo"
                     */
                    $this->recurvRelInv($row['role_table_table']);
                    $this->recurvRelTable($row['role_table_table']);
                }


                /**
                 * Si c'est specifique à ce role on voit à quoi ce role a accès
                 */
                if ($row['role_table_type'] == 'specific') {

                    /**
                     * On ajoute les identifiants listés
                     */
                    if (is_array($this->myroles[$row['role_table_table']]['rows'])) {
                        $this->myroles[$row['role_table_table']]['initrows'] = array_merge(explode(',', $row['role_table_specific']), $this->myroles[$row['role_table_table']]['initrows']);
                        $this->myroles[$row['role_table_table']]['rows'] = array_merge(explode(',', $row['role_table_specific']), $this->myroles[$row['role_table_table']]['rows']);
                    } else {
                        $this->myroles[$row['role_table_table']]['initrows'] = $this->myroles[$row['role_table_table']]['rows'] = explode(',', $row['role_table_specific']);
                    }

                    /**
                     * On autorise toutes les tables de relation inverse
                     * avec comme condition "arbo"
                     */
                    $this->recurvRelInv($row['role_table_table']);
                    $this->recurvRelTable($row['role_table_table']);
                } else if ($row['role_table_type'] == 'all') {
                    $this->recurvRelInv($row['role_table_table']);
                    $this->recurvRelTable($row['role_table_table']);
                }


                /**
                 * Si on peut ajouter dans cette table
                 * alors on regarde tous les enregistrements déjà ajoutés
                 * par cet utilisateur
                 *
                 * et le laisse les modifier
                 *
                 */
                if ($row['role_table_add']) {
                    if (in_array($row['role_table_table'], $this->tables)) {
                        $table = getTabField($row['role_table_table']);
                        $pk = getPrimaryKey($row['role_table_table']);

                        $chp = false;
                        if (!empty($table[$_Gconfig['field_creator']])) {
                            $chp = $_Gconfig['field_creator'];
                        } else if (!empty($table['fk_admin_id'])) {
                            $chp = 'fk_admin_id';
                        }

                        if ($chp) {
                            $sql = 'SELECT ' . $pk . ' FROM ' . $row['role_table_table'] . ' WHERE ' . $chp . ' = ' . sql($this->adminid);
                            $res = GetAll($sql);

                            foreach ($res as $Aow) {
                                $this->myroles[$row['role_table_table']]['rows'][] = $Aow[$pk];
                            }
                        }
                    }
                }
            }
        
            if (isset($this->myroles['s_rubrique']['initrows']) 
                && is_array($this->myroles['s_rubrique']['initrows']) 
                && count($this->myroles['s_rubrique']['initrows'])) {

                $ar = $this->myroles['s_rubrique']['initrows'];
                foreach ($ar as $rid) {
                    $this->recurseRubrique($rid);
                }
            }
            $_SESSION['myRoles'] = $this->myroles;
        }

        public function recurseRubrique($rid)
        {
            $sql = 'SELECT rubrique_id FROM s_rubrique WHERE '
                . 'fk_rubrique_id = ' . sql($rid);
            $res = DoSql($sql);
            foreach ($res as $r) {
                $this->myroles['s_rubrique']['rows'][] = $r['rubrique_id'];
                $this->recurseRubrique($r['rubrique_id']);
            }
        }

        public function recurvRelTable($table)
        {

            global $tablerel, $_Gconfig;

            reset($tablerel);
            foreach ($tablerel as $reltable => $tab) {
                $otherTable = '';
                $found = false;
                foreach ($tab as $k => $v) {
                    if ($v == $table) {
                        $found = true;
                    } else if ($v != 's_admin') {
                        $otherTable = $v;
                    }
                }
                if ($found && $otherTable && $otherTable != $table) {
                    if (empty($this->myroles[$otherTable]) && !@in_array($table . '.' . $otherTable, $_Gconfig['gsNoFollowRel'])) {
                        $this->myroles[$otherTable] = [
                            'view' => true,
                            'add' => true,
                            'edit' => true,
                            'del' => false,
                            'champs' => 'all',
                            'type' => 'all',
                            'condition' => 'none',
                            'actions' => []
                        ];
                    }
                }
            }

            reset($tablerel);
        }

        /**
         * We have access to all relinv linked to an allowed table
         *
         * @param string $table
         */
        public function recurvRelInv($table)
        {

            global $relinv, $co;

            reset($relinv);

            /**
             * No relinv ... nothing to do
             */
            if (!ake($relinv, $table)) {
                return;
            }


            foreach ($relinv[$table] as $fkChamp => $tableau) {

                /**
                 * if relinv is not linking to self table
                 */
                if ($tableau[0] != $table) {

                    /**
                     * Can do anything
                     */
                    if (empty($this->myroles[$tableau[0]])) {

                        $this->myroles[$tableau[0]] = [
                            'view' => true,
                            'add' => true,
                            'edit' => true,
                            'del' => true,
                            'champs' => 'all',
                            'type' => 'all',
                            'condition' => ['arbo', 'proprio'],
                            'actions' => [],
                            'rows' => []
                        ];
                        if (!empty($this->myroles[$table]['rows'])) {
                            $this->myroles[$tableau[0]]['conditionSqlWhere'] = ' AND ' . $tableau[1] . ' IN (' . implode(',', $this->myroles[$table]['rows']) . ') ';
                        }
                    }

                    /**
                     * If parent tables has limited access
                     */
                    if (!empty($this->myroles[$table]['rows'])) {
                        /**
                         * Foreign key
                         */
                        $a = ($relinv[$table][$fkChamp]);

                        /**
                         * Selecting allowed parents to get allowed children
                         */
                        $sql = 'SELECT REL.' . getPrimaryKey($a[0]) . ' , REL.' . getPrimaryKey($a[0]) . '
								FROM ' . $a[0] . ' AS REL, ' . $table . ' AS T 
								WHERE REL.' . $a[1] . ' = T.' . getPrimaryKey($table) . '
								AND T.' . getPrimaryKey($table) . ' IN (' . implode(",", $this->myroles[$table]['rows']) . ') ';

                        $res = $co->GetAssoc($sql);


                        /**
                         * Avoid array_merge warning on non-array argument
                         */
                        if (!($this->myroles[$tableau[0]]['rows'])) {
                            $this->myroles[$tableau[0]]['rows'] = [0];
                        }

                        /**
                         * Adding allowed rows of relinv
                         */
                        $this->myroles[$tableau[0]]['rows'] = array_merge(array_keys($res), $this->myroles[$tableau[0]]['rows']);

                        $this->recurvRelInv($tableau[0]);
                    } /**
                     * If access to all parents, then access all children ...
                     */ else if ($this->myroles[$table]['type'] == 'all') {
                        $this->myroles[$tableau[0]]['type'] = 'all';
                    }
                } else {
                    $this->myroles[$tableau[0]] = $this->myroles[$table];
                }
            }

            reset($relinv);
        }

        public function saveAuth()
        {

        }

        /**
         * Clearing authentification informations
         *
         * @return bool
         */
        public function clearAuth()
        {

            $gl = new GenLocks();
            $this->adminuser = '';
            $this->authentified = false;
            $_SESSION = [];
            session_regenerate_id();
            session_destroy();
            setcookie('PHPSESSID', 0, ['expires' => time() - 3600]);

            return true;
        }

        /**
         * Logging action
         *
         * @param string $action
         * @param string $table
         * @param array $row
         * @param mixed $id
         * @param string $champ
         * @param mixed $valeur
         */
        public function logAction($action, $table, $row = [], $id = 0, $champ = "", $valeur = '')
        {

            $this->doneActions[] = [$action, $table, $row, $id, $champ, $valeur];
        }

        /**
         * Returns allowed actions for table/$id
         *
         * @param string $table
         * @param mixed $id
         * @param array $tab_default_field
         * @return array Actions
         */
        public function getActions($table, $id = 0, $tab_default_field = [])
        {

            global $_Gconfig;

            /**
             * Default defined actions
             */
            $actions = akev($_Gconfig['rowActions'], $table);


            /**
             * Compatibility with old syntax
             */
            if (is_array($actions)) {
                $actions = array_keys($actions);
            } else {
                $actions = [];
            }

            /**
             * Adding default "view" action
             */
            if ($this->can('view', $table, $id)) {
                array_unshift($actions, 'view');
            }

            /**
             * Adding default "edit" action
             */
            if ($this->can('edit', $table, $id)) {
                array_unshift($actions, 'edit');
            }
            $delete = true;

            if ($id && $id != 'new') {
                $tab_field = getTabField($table);
                if (!count($tab_default_field)) {
                    $tab_default_field = getRowFromId($table, $id);
                }

                /**
                 * On ajoute l'action VALIDER / Masquer si l'on est dans une rubrique avec VERSION_FIELD
                 */
                if (in_array($table, $_Gconfig['versionedTable'])) {


                    if (!ake(ONLINE_FIELD, $tab_field) || !ake(VERSION_FIELD, $tab_field)) {
                        derror(t('dev_please_create_online_field_and_version_field_in_table_to_make_it_versioned') . ' : ' . ONLINE_FIELD . ' : ' . VERSION_FIELD);
                    } else {
                        $actions[] = 'validateVersion';
                        $actions[] = 'hideVersion';
                        $actions[] = 'askValidation';
                        $actions[] = 'refuseValidation';
                    }
                } /**
                 * On ajoute l'action MASQUER / Mettre en ligne pour les objets avec ONLINE_FIELD
                 */ else if (in_array($table, $_Gconfig['hideableTable'])) {

                    if (!ake(ONLINE_FIELD, $tab_field)) {
                        derror(t('dev_please_create_online_field_in_table_to_make_it_hideable') . ' : ' . ONLINE_FIELD);
                    } else
                        $actions[] = 'hideObject';
                    $actions[] = 'showObject';
                } else if (isMultiVersion($table)) {
                    $oldActions = $actions;
                    array_shift($oldActions);
                    $actions = (['showMV']);

                    if ($tab_default_field[MULTIVERSION_STATE] === MV_STATE_ARCHIVE) {
                        $actions[] = 'unarchiveMv';
                        //$actions[] = 'del';

                        $actions[] = 'duplicateMV';
                        $actions[] = 'publishMV';
                    } else
                        if ($tab_default_field[MULTIVERSION_STATE] === MV_STATE_DRAFT) {
                            $actions[] = 'edit';
                            //$actions[] = 'del';

                            $actions[] = 'duplicateMV';
                            $actions[] = 'publishMV';
                        } else if ($tab_default_field[MULTIVERSION_STATE] === MV_STATE_ONLINE) {
                            $actions[] = 'editOtherMV';
                            $actions[] = 'unpublishMV';
                            //$actions[] = 'del';
                            //$actions[] = 'deleteMV';
                            $actions[] = 'duplicateMV';
                            $delete = true;
                        } else if ($tab_default_field[MULTIVERSION_STATE] === MV_STATE_OFFLINE) {
                            $actions[] = 'edit';

                            $actions[] = 'publishMV';
                            //$actions[] = 'del';
                            //$actions[] = 'deleteMV';
                            $actions[] = 'duplicateMV';
                            $delete = true;
                        }

                    $actions = array_merge($actions, $oldActions);
                }
            } else {
                if (in_array($table, $_Gconfig['hideableTable'])) {
                    $actions[] = 'hideObject';
                    $actions[] = 'showObject';
                }
            }

            if ($delete && $this->can('del', $table, $id)) {
                $actions[] = 'del';
            }

            return $actions;
        }

        /**
         * Trigger use error
         * Unauthorized action
         *
         */
        public function showError(): never
        {

            $i = array_pop($this->doneActions);

            debug_print_backtrace();
            trigger_error('
        <h4><a href="javascript:history.go(-1);">&laquo; retour</a></h4>
        <h2>Action non autorise</h2>
        <p>
        <span style="font-weight:bolder;color:red;">' . implode('</span> &raquo; <span style="font-weight:bolder;color:red;">', $i) . '</span>
        </p>' . '
         ', E_USER_ERROR); //,'rubrique_url_fr','rubrique_url_en'
        }

        public function can($action, $table = "", $row = [], $id = "0", $champ = "", $valeur = 0)
        {


            $tmpcans = $action . '-' . $table . '-' . $id . '-' . $champ . '-' . $valeur;

            if (@ake($GLOBALS['cans'], $tmpcans)) {
                //	return $GLOBALS['cans'][$tmpcans];
            }

            $return = false;

            if ($id && !isValidId($table, $id)) {
                return false;
            }

            if ($action == "edit" && $id != "0") {
                $gl = new GenLocks();
                $lt = $gl->getLock($table, $id);
                if (is_array($lt)) {
                    return false;
                }
            }

            $this->logAction($action, $table, $row, $id, $champ, $valeur);

            if ($this->superAdmin) {
                /* Par defaut le superadmin peut tout faire, donc on ne check plus rien */
                $return = true;
            } else if (akev($this->myroles, $table) == 'all') {
                /* Administrateur de "Table" peut tout faire dedans */
                $return = true;
            } else if (strlen($champ) && strlen($table) && ((is_array($row) && count($row)) || $id != "0") && strlen($action)) {

                $return = $this->canChamp($action, $table, $row, $id, $champ, $valeur);
            } else if (strlen($table) && ((is_array($row) && count($row)) || ($id != "0" && $id != "")) && strlen($action)) {

                $return = $this->canRow($action, $table, $row, $id);
            } else if (strlen($action) && $table) {
                $return = $this->canTable($action, $table, $champ, $valeur);
            } else if (strlen($action)) {

                $return = $this->canGlobalAction($action);
            }

            $GLOBALS['cans'][$tmpcans] = $return;


            return $return;
        }

        public function canGlobalAction($action)
        {


            if ($this->superAdmin) {
                /* Par defaut le superadmin peut tout faire, donc on ne check plus rien */
                return true;
            }

            if (array_key_exists((string) $action, $this->myroles)) {
                return true;
            }

            return false;
        }

        public function canTable($action, $table, $champ = "", $valeur = "")
        {
            /*
              Retourne true ou false selon les droits sur une table en particulier
             */
            if (@array_key_exists((string) $table, $this->myroles)) {
                if ($action == "add") {
                    if ($this->myroles[$table]['add']) {
                        if ($this->myroles[$table]['condition'] == 'none')
                            return true;
                        /* else if(@in_array('arbo',$this->myroles[$table]['condition']))
                          return $this->checkRelInvField($table,$champ,$valeur);
                         */
                    }
                }
                if (!empty($this->myroles[$table][$action])) {
                    return true;
                } else if (!empty($this->myroles[$table]['actions'][$action])) {
                    return true;
                }
            }
            return false;
        }

        public function canRow($action, $table, $row = [], $id = 0)
        {

            /*
              Verifie dans l'ordre si on peut modifier la table, puis la ligne en question
             */


            if (!is_array($row) || !count($row)) {

                $row = $this->idToRow($table, $id);
            }
            if (!$id) {
                $id = $row[getPrimaryKey($table)];
            }

            if (isMultiVersion($table)) {
                $id = getRealRubId($row);
                $row = $this->idToRow($table, $id);
            }


            if (!empty($this->myroles[$table]) && (ake("all", $this->myroles[$table]) || $this->myroles[$table]['type'] == 'all')) {
                return true;
            } else if (!empty($this->myroles[$table]) && (!empty($this->myroles[$table][$action]) || !empty($this->myroles[$table]['actions'][$action]))) {

                if ($id == "new") {
                    return true;
                }

                if (array_key_exists("condition", $this->myroles[$table])) {

                    if ($this->myroles[$table]['condition'] == 'none') {
                        return true;
                    } else {
                        return $this->checkCondition($this->myroles[$table]['condition'], $table, $row);
                    }
                } else {
                    return true;
                }
            } else {


                return ($this->reverseRecurseArbo($table, $row, $id));
            }

            return false;
        }

        public function canChamp($action, $table, $row = [], $id = 0, $champ = '', $valeur = '')
        {


            $myChamps = $this->myroles[$table]['champs'] ?? [];

            if ($this->canRow($action, $table, $row, $id)) {

                if ($myChamps == 'all') {
                    return true;
                } else if (is_array($myChamps)) {

                    if (in_array($champ, $myChamps)) {

                        return true;
                    } else {
                        return $this->checkRelInvField($table, $champ, $valeur);
                    }
                }
            } else {
                return $this->checkRelInvField($table, $champ, $valeur);
            }

            return false;
        }

        public function checkRelInvField($table, $champ, $valeur)
        {
            /* Est ce un champ autoris�par l'arborescence ??? */

            global $relinv;
            reset($relinv);
            $monrelinv = &$relinv;

            if (!strlen($champ)) {
                foreach ($monrelinv as $mTable => $mChamp) {
                    foreach ($mChamp as $mChamp => $mArray) {
                        if ($mArray[0] == $table) {
                            $champ = $mArray[1];
                            $valeur = $_POST['genform_' . $champ];
                        }
                    }
                }
            }

            reset($monrelinv);


            foreach ($monrelinv as $mTable => $mChamp) {
                reset($mChamp);
                foreach ($mChamp as $mChamp => $mArray) {

                    if ($mTable == 's_rubrique' && $mArray[0] == $table && $mArray[1] == $champ) {

                        if ($this->isAllowedRubs($valeur)) {
                            return true;
                        } else {
                            return false;
                        }
                    } else if ($mArray[0] == $table && $mArray[1] == $champ) {

                        $sql = 'SELECT * FROM ' . $mTable . ' WHERE ' . GetPrimaryKey($mTable) . ' = ' . $valeur;

                        $mRow = GetSingle($sql);

                        $ret = $this->reverseRecurseArbo($mTable, $mRow);

                        return $ret;
                    }
                }
            }

            return false;
        }

        public function checkCondition($condition, $table, $row)
        {
            /*
              Conditions
              Du genre checkarbo, chekowner, ...

             */
            global $_Gconfig;
            if (@in_array($row[getPrimaryKey($table)], $this->myroles[$table]['rows'])) {
                return true;
            }

            if (in_array('proprio', $condition) || ake('proprio', $condition)) {
                if ($row[$_Gconfig['field_creator']] == $this->adminid || isNull($row[getPrimaryKey($table)])) {
                    return true;
                }
            }

            if (in_array('arbo', $condition) || ake('arbo', $condition)) {

                if ($table == "s_rubrique" && false) {

                    if ($this->isAllowedRubs($row['rubrique_id'])) {
                        return true;
                    }
                } else if ($condition == "none") {
                    return true;
                } else {

                    return $this->reverseRecurseArbo($table, $row);
                }
            }


            return false;
        }

        public function isAllowedRubs($id)
        {
            if ($this->allowedRubs[$id]) {
                return true;
            }
            return false;
        }

        public function reverseRecurseArbo($table, $row = [], $id = 0)
        {

            global $relinv;
            reset($relinv);
            $monrelinv = &$relinv;


            foreach ($monrelinv as $mTable => $mChamp) {

                foreach ($mChamp as $mChamp => $mArray) {
                    /*
                      if($mTable == 's_rubrique' && $mArray[0] == $table) {
                      if($this->isAllowedRubs($row[$mArray[1]])) {
                      return true;
                      }
                      else if(@in_array($row[$mArray[1]],$this->myroles[$table]['rows'])) {
                      return true;

                      }
                      }

                     */
                    if ($mArray[0] == $table && $row[$mArray[1]]) {

                        $pk = getPrimaryKey($mTable);

                        $mRow = GetRowFromId($mTable, $row[$mArray[1]]);

                        if (!empty($this->myroles[$mTable]) && (@in_array($mRow[$pk], $this->myroles[$mTable]['rows']) || $this->myroles[$mTable]['type'] == 'all')) {

                            return true;
                        }
                        $ret = $this->reverseRecurseArbo($mTable, $mRow);

                        return $ret;
                    }
                }
            }

            return false;
        }

        /**
         * Alias de getRowFromId
         *
         * @param unknown_type $table
         * @param unknown_type $id
         * @return unknown
         */
        public function idToRow($table, $id)
        {

            return getRowFromId($table, $id);
        }

        /**
         * Show login-form
         *
         */
        public function showForm()
        {


            global $gb_obj;

            $gb_obj->includeFile('inc.header.php', 'admin_html');
            $row = GetSingle('SELECT COUNT(*) AS nb FROM s_admin');

            // Une erreur SQL ne doit pas rouvrir l'installateur d'un site déjà installé.
            // LG_TEMP : installation en cours dans cette session
            if (isset($row['nb']) ? !$row['nb'] : (!empty($_SESSION['LG_TEMP']) || !is_file(GEN_INCLUDE_PATH . '/config/config.server.php'))) {
                //$GLOBALS['gb_obj']->includeFile('genInstall.php','');
                $gb_obj->includeFile('install.php', '.');
                $gi = new genInstall();
                $gi->gen();
            } else {
                $gb_obj->includeFile('form.login.php', 'admin_html');
            }
            $gb_obj->includeFile('inc.footer.php', 'admin_html');
        }

        /**
         * Injects SQL in a query to return only allowed rows of a table
         *
         * @param string $table
         * @param string $alias
         * @return string
         */
        public function sqlCanRow($table, $alias = '')
        {
            $a = '';
            if ($alias) {
                $a = $alias . '.';
            }

            if ($this->superAdmin)
                return '';

            if (!empty($this->myroles[$table]['view'])) {

                /**
                 * Ajout de Olivier le 24/11/2010 && count($this->myroles[$table]['rows'])
                 */
                if ($this->myroles[$table]['type'] == 'all') {
                    return ' ';
                } else if (is_array($this->myroles[$table]['rows']) && count($this->myroles[$table]['rows'])) {

                    $v = implode('","', $this->myroles[$table]['rows']);

                    if ($v) {
                        $a = ' AND ' . $a . getPrimaryKey($table) . ' IN ("' . $v . '") ';

                        return $a;
                    } else {
                        return ' AND 0 = 1 ';
                    }
                } else {
                    return ' AND 0 = 1 ';
                }
            }
        }

    }

}


