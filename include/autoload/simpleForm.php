<?php

#
# This file is part of oCMS.
#
# oCMS is free software: you cgan redistribute it and/or modify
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
# @copyright opixido 2012
# @link http://code.google.com/p/opixido-ocms/
# @package ocms
#

class simpleForm
{

    public $badFields = [];
    public $form_attr = '';
    private $fieldsetStarted = false;
    public $postLabel = ' : ';
    public $radioBeforeLabel = false;
    public $submitAsImage = false;
    public $maxFileSize = 3000000;
    public $addDivSeparation = TRUE;
    public $simpleformNeeded = NULL;
    public $needEnd = false;
    public $nbField = 0;

    public $divClass = 'container';
    public $fieldClass = '';
    public $class, $action, $method, $id, $neededSymbol, $defaultField, $fields, $site;

    /**
     * Champ date : true = <input type="date"> natif, false = champ texte + datepicker jQuery UI (rendu historique)
     * Surchargeable globalement via $_Gconfig['simpleFormNativeDate']
     */
    public $nativeDate = true;

    /**
     * Validation JavaScript des champs obligatoires à l'envoi du formulaire
     * Surchargeable globalement via $_Gconfig['simpleFormClientValidation']
     */
    public $clientValidation = true;

    public function __construct($action = '', $method = 'get', $id = '', $class = false)
    {

        global $_Gconfig;
        if (isset($_Gconfig['simpleFormNativeDate'])) {
            $this->nativeDate = (bool)$_Gconfig['simpleFormNativeDate'];
        }
        if (isset($_Gconfig['simpleFormClientValidation'])) {
            $this->clientValidation = (bool)$_Gconfig['simpleFormClientValidation'];
        }

        $this->class = $class;
        $this->action = $action;
        $this->method = $method;
        $this->id = $id ?: 'form_' . random_int(1, 1000);

        $this->neededSymbol = '<span class="important">*</span>';

        $this->simpleformNeeded = t('simpleform_info_needed');

        $this->defaultField = ['type' => 'text', 'value' => '', 'label' => 'Champ Inconnu', 'needed' => false];

        $_REQUEST['fromSimpleForm'] = akev($_REQUEST, 'fromSimpleForm') ? $_REQUEST['fromSimpleForm'] : '';
        return $this;
    }

    /**
     * Genere le formulaire
     * en bouclant sur les champs
     *
     * @return Code HTML du formulaire
     */
    public function gen($needEnd = false)
    {
        $s = '<form id="' . $this->id . '" ' . $this->form_attr . ' class="simpleform ' . $this->class . '" enctype="multipart/form-data" method="' . strtolower($this->method) . '" action="' . $this->action . '">' . "\n";
        reset($this->fields);
        $atLeastOneNeeded = false;
        foreach ($this->fields as $field) {
            if ($field['needed']) {
                $atLeastOneNeeded = true;
                break;
            }
        }

        if ($atLeastOneNeeded && $needEnd === false) {

            $s .= '<p class="important need ' . (count($this->badFields) && $this->isSubmited() ? 'formError' : '') . '">' . $this->simpleformNeeded . '</p>';
        }

        $this->add('hidden', $this->id, '', 'simpleform_submitted');


        if (akev($_REQUEST, 'oID')) {
            $this->add('hidden', $_REQUEST['oID'], '', 'oID');
        }
        if (akev($_REQUEST, 'oLG')) {
            $this->add('hidden', $_REQUEST['oLG'], '', 'oLG');
        }

        reset($this->fields);
        foreach ($this->fields as $field) {


            if ($field['type'] == 'fieldset') {
                $s .= $this->getFieldset($field);
            } else if ($field['type'] == 'endfieldset') {
                //if ($this->fieldsetStarted) {
                $s .= '</fieldset>';
                $this->fieldsetStarted = false;
                //}
            } else {

                if ($field['type'] != 'html' && $this->addDivSeparation == TRUE) {
                    $s .= '<div id="div_' . $field['id'] . '" class="simpleform_field div_' . $field['type'] . ' ' . ($field['needed'] ? 'needed' : '') . ' ' . $this->divClass . '">';
                }
                switch ($field['type']) {


                    case 'password':

                        $s .= $this->getLabel($field);
                        $s .= $this->getPassword($field);
                        break;
                    case 'text':
                        $s .= $this->getLabel($field);
                        $s .= $this->getInputText($field);
                        break;
                    case 'textarea':
                        $s .= $this->getLabel($field);
                        $s .= $this->getTextarea($field);
                        break;
                    case 'wysiwyg':
                        $s .= $this->getLabel($field);
                        $s .= $this->getWysiwyg($field);
                        break;
                    case 'email':
                        $s .= $this->getLabel($field);
                        $s .= $this->getInputText($field);
                        break;
                    case 'submit':
                        $s .= $this->getSubmit($field);
                        break;
                    case 'image':
                        $s .= $this->getSubmitImage($field);
                        break;
                    case 'hidden':
                        $s .= $this->getHidden($field);
                        break;
                    case 'select':
                        $s .= $this->getLabel($field);
                        $s .= $this->getSelect($field);
                        break;
                    case 'selectm':
                        $s .= $this->getLabel($field);
                        $s .= $this->getSelect($field, true);
                        break;
                    case 'codepostal':
                        $s .= $this->getLabel($field);
                        $s .= $this->getInputText($field);
                        break;
                    case 'radio':
                        if ($this->radioBeforeLabel) {
                            $s .= $this->getRadio($field);
                            $s .= $this->getLabel($field);
                        } else {
                            $s .= $this->getLabel($field);
                            $s .= $this->getRadio($field);
                        }
                        break;
                    case 'radiom':
                        $s .= $this->getLabel($field);
                        $s .= $this->getRadiom($field);
                        break;
                    case 'captcha':
                        $s .= $this->getLabel($field);
                        $s .= $this->getCaptcha($field);
                        break;
                    case 'captcha_question':
                        $s .= $this->getLabel($field);
                        $s .= $this->getCaptchaQuestion($field);
                        break;
                    case 'html':
                        $s .= $field['value'];
                        break;
                    case 'file':
                        $s .= $this->getLabel($field);
                        $s .= $this->getFile($field);
                        break;
                    case 'date':
                        $s .= $this->getLabel($field);
                        $s .= $this->getDate($field);
                        break;
                    case 'checkbox':
                        $s .= $this->getCheckbox($field);
                        break;

                    case 'email_conf':

                        $s .= $this->getLabel($field);
                        $s .= $this->getInputText($field);

                        if ($field['needed']) {
                            $field['name'] = $field['name'] . '_confirmation';
                            $field['label'] = $field['label'] . t('simpleform_confirmation');
                            debug($_REQUEST);
                            if (!empty($_REQUEST[$field['name']])) {
                                $field['value'] = $_REQUEST[$field['name']];
                            }

                            $s .= $this->getLabel($field);
                            $s .= $this->getInputText($field);
                        }
                        break;

                    case 'pass_conf':
                    case 'password_conf':
                        $s .= '<div id="' . $field['name'] . '_1">';
                        $s .= $this->getLabel($field);
                        $s .= $this->getInputText($field);
                        $s .= '</div>';

                        if ($field['needed']) {

                            $field['name'] = $field['name'] . '_confirmation';
                            $field['label'] = $field['label'] . ' ' . t('simpleform_confirmation');
                            if (!empty($_REQUEST[$field['name']])) {
                                $field['value'] = $_REQUEST[$field['name']];
                            }
                            $s .= '<div id="' . $field['name'] . '_2">';
                            $s .= $this->getLabel($field);
                            $s .= $this->getInputText($field);
                            $s .= '</div>';
                        }
                        break;
                    default:
                        $s .= $this->getLabel($field);
                        $s .= $this->getInputText($field);
                        break;
                }


                if ($field['type'] != 'html' && $this->addDivSeparation == TRUE)
                    $s .= '</div>';
            }
        }

        if ($atLeastOneNeeded && $needEnd === true) {
            $s .= '<div class="important need">' . t('simpleform_info_needed') . '</div>';
        }

        $s .= '<div >' . $this->getHidden(['name' => 'fromSimpleForm', 'value' => '1', 'id' => $this->getNextId()]) . '</div>';

        if ($this->fieldsetStarted) {
            $s .= '</fieldset>';
            $this->fieldsetStarted = false;
        }

        $s .= '</form>' . "\n";

        $s .= '
				<script>
				' . ($this->clientValidation ? '$("#' . $this->id . '").submit(' : 'document.getElementById("' . $this->id . '").submit = (') . 'function(){

					var neededFields  = new Array(0	';

        foreach ($this->fields as $k => $v) {
            if ($v['needed']) {

                if ($v['type'] == 'checkbox') {
                    $s .= ',' . alt($k . '_' . niceName($v['value'][0]['value']));
                } else {
                    $s .= ',' . alt($k);
                }
            }
        }
        $s .= ' );

	    var errorFields = new Array();
	    var len = neededFields.length;
	    var message = ' . alt(t('simpleform_check')) . ' +"\n\n";
	    var errorFound = false;
	    var validRegExp = /^[^@]+@[^@]+.[a-z]{2,}$/i;
	    for(p=0;p<=len;p++) {
		    ob = $("#"+neededFields[p]);

		    if(ob.val() == "") {
			    $("#div_"+neededFields[p]).addClass("formError");
			    errorFound = true;
			    message += "- "+$("#div_"+neededFields[p]+" label:first span:first").text()+"\n";
            }
            else if(ob.attr("type") == "checkbox" && !ob.is(":checked")) {
                ob.closest(".div_checkbox").addClass("formError");
                errorFound = true;
                message += "- "+ob.val()+"\n";
            }
		    else if(ob.attr("rel") == "email" && ob.val().search(validRegExp) == -1) {
				    errorFound = true;
				    message += "- "+$("#div_"+neededFields[p]+" label:first span:first").text()+"\n";
		    } else {
			    $("#div_"+neededFields[p]).removeClass("formError");
			    $("#div_"+neededFields[p]+" label").removeClass("formError");
		    }
	    }
	    if(errorFound) {
		    alert(message);
		    return false;
	    }
	    });
	    </script>
';


        return $s;
    }

    public function getDate($field)
    {

        if (!$this->nativeDate) {
            return $this->getDatePicker($field);
        }

        $s = '<input ' . akev($field, 'tag') . '
                    class="text ' . $this->classError($field) . $this->fieldClass . '"
                    type="date"
                    name="' . $field['name'] . '"
                    id="' . $field['id'] . '" 
                    value="'.$field['value'].'"
					/>' . "\n";

        return $s;
    }

    /**
     * Champ date historique : texte + datepicker jQuery UI (format jj/mm/aaaa)
     */
    public function getDatePicker($field)
    {

        $s = '<input ' . akev($field, 'tag') . '
                    class="date' . $this->classError($field) . $this->fieldClass . '"
                    type="text"
                    name="' . $field['name'] . '"
                    id="' . $field['id'] . '" />' . "\n";

        $s .= '
		<script type="text/javascript">
		$(document).ready(
		function(){
			$("#' . $field['id'] . '").datepicker({
				showOn: "button",
				buttonImage: "' . BU . '/admin/img/calendar.gif",
				buttonImageOnly: true,
				changeMonth: true,
				changeYear: true,
				showButtonPanel: true,
				dateFormat:"dd/mm/yy",
				showAnim:"slideDown",
				buttonText:' . alt(t('calendar')) . '
			})
		}
		);

		</script>
		';

        return $s;
    }

    /**
     * Génère un message d'erreur avec la liste des champs mal remplis
     *
     * @return string
     */
    public function genErrorMessage()
    {
        $html = t('simpleform_error_message') . ' ';
        $tabErrors = [];

        foreach ($this->badFields as $field) {
            $tabErrors[] = strtolower($field['label']);
        }

        return $html . implode(', ', $tabErrors);
    }

    /**
     * Verifie si tous les champs obligratoires sont correctements renseignes
     *
     * @return boolean
     */
    public function isValid()
    {


        $isvalid = True;
        reset($this->fields);
        foreach ($this->fields as $field) {
            if ($field['needed']) {
                $v = akev($_REQUEST, $field['name']);

                if ($field['type'] == 'text' && !strlen(trim($v))) {
                    $this->badFields[$field['name']] = $field;
                } else if ($field['type'] == 'password' && !strlen(trim($v))) {
                    $this->badFields[$field['name']] = $field;
                } else if ($field['type'] == 'email' && !checkEmail($v)) {
                    $this->badFields[$field['name']] = $field;
                } else if ($field['type'] == 'textarea' && !strlen(trim($v))) {
                    $this->badFields[$field['name']] = $field;
                } else if (($field['type'] == 'email_conf') && (!checkEmail($v) || $v != $_REQUEST[$field['name'] . '_confirmation'])) {
                    $this->badFields[$field['name']] = $field;
                } else if ($field['type'] == 'select' && $v === "") {

                    $this->badFields[$field['name']] = $field;
                } else if ($field['type'] == 'checkbox' && (!$v || count($v) == 0)) {
                    $this->badFields[$field['name']] = $field;
                }
                if ($field['type'] == 'captcha') {
                    if (($v == "" || strtolower($v) != strtolower($_SESSION['CAPTCHAString'])) && !$GLOBALS['CAPTCHAOK']) {
                        $this->badFields[$field['name']] = $field;
                        $GLOBALS['CAPTCHAOK'] = true;
                    } else {
                        $_SESSION['CAPTCHAString'] = '';
                    }
                } else if ($field['type'] == 'file') {

                    if (($_FILES[$field['name']]['error'])) {
                        $this->badFields[$field['name']] = $field;
                    }
                }
            }

            // Mot de passe avec confirmation
            if (($field['type'] == 'password_conf' || $field['type'] == 'pass_conf') && !empty($_REQUEST[$field['name'] . '_confirmation']) && ($v != $_REQUEST[$field['name'] . '_confirmation'])) {
                $this->badFields[$field['name']] = $field;
            } else if (($field['type'] == 'password_conf' || $field['type'] == 'pass_conf') && $field['needed'] && empty($_REQUEST[$field['name'] . '_confirmation'])) {
                $this->badFields[$field['name']] = $field;
            }

            if ($field['type'] == 'captcha_question') {
                if (empty($_REQUEST['captchaq_uniq'])) {
                    $_REQUEST['captchaq_uniq'] = false;
                }
                if (!$_REQUEST['captchaq_uniq'] || !$_REQUEST['captchaq'] || $_REQUEST['captchaq'] != $_SESSION['captchaQuestion'][$_REQUEST['captchaq_uniq']]) {
                    $this->badFields[$field['name']] = $field;

                    $_SESSION['captchaQuestion'][$_REQUEST['captchaq_uniq']] = '';
                }
                $_SESSION['captchaQuestion'][$_REQUEST['captchaq_uniq']] = '';
            }
        }

        if (count($this->badFields))
            $isvalid = false;
        return $isvalid;
    }

    /**
     * Check if we are coming from this same form or not
     *
     * @return boolean
     */
    public function isSubmited()
    {
        if ($_REQUEST['fromSimpleForm'] && $_REQUEST['simpleform_submitted'] == $this->id) {
            return True;
        } else {
            return False;
        }
    }

    /**
     * Erreurs
     *
     * @param array $field
     * @return string
     */
    public function classError($field)
    {

        if ($this->isSubmited() && array_key_exists($field['name'], $this->badFields)) {
            return ' formError ';
        }
        return ' ';
    }

    /**
     * Retourne un champ select
     *
     * @param array $field
     */
    public function getSelect($field, $ismultiple = false)
    {
        $s = '' . "\n";
        $multi = false;
        if ($ismultiple) {
            $multi = ($ismultiple ? 'multiple="multiple"' : '');
            $field['name'] = $field['name'] . '[]';
        }

        $s = '<span class="select"><select ' . akev($field, 'tag') . '
                    class="' . $this->classError($field) . $this->fieldClass . '"
                     ' . $multi . '
                     name="' . akev($field, 'name') . '"
                     id="' . akev($field, 'id') . '" >' . "\n";
        if (!akev($field, 'needed')) {
            $s .= '<option value="">' . ($field['unselected'] ?? '-------------') . '</option>';
        }
        if ($field['selected'] && !is_array($field['selected'])) {
            $field['selected'] = [$field['selected']];
        }

        if (is_array($field['value'])) {
            foreach ($field['value'] as $k => $value) {

                if (!is_array($value)) {
                    $val = $value;
                    $value = [];
                    $value['label'] = $val;
                    $value['value'] = $k;
                }

                if (empty($value['value']) && !empty($value[1])) {
                    $value['value'] = $value[0];
                    $value['label'] = $value[1];
                }

                $sel = is_array($field['selected']) && in_array(trim($value['value']), $field['selected']) ? 'selected="selected"' : '';
                $s .= '<option ' . $sel . ' value="' . $value['value'] . '">' . $value['label'] . '</option>' . "\n";
            }
        }


        //debug($field['selected']);

        $s .= '</select></span>' . "\n";

        return $s;
    }

    /**
     * Génère une image Captcha
     *
     * @return unknown
     */
    public function getCaptcha($field)
    {

        if (is_object($GLOBALS['site']->plugins['captcha'])) {

            $html = '<div class="captcha">
						<img style="float:left;" id="captcha" src="' . $GLOBALS['site']->plugins['captcha']->getImg() . '" alt="" />
					 ' . t('simpleform_captcha') . '
					 <br/>
					 <input  ' . akev($field, 'tag') . ' type="text" name="' . $field['name'] . '" value="" maxlength="6" size="6" />
					 <a class="reload_captcha" href="javascript:;" onclick="javasript:gid(\'captcha\').src = gid(\'captcha\').src+\'r\'">' . t('simpleform_reload_captcha') . '</a>
					 </div>
					 <div class="clearer">&nbsp;</div>
					 ';
        } else {
            $html = '<strong>Plugin captcha is missing</strong>';
        }
        return $html;
    }

    /**
     * Génère un captcha par addition
     *
     * @param unknown_type $field
     */
    public function getCaptchaQuestion($field)
    {

        $chiffre1 = random_int(1, 10);
        $chiffre2 = random_int(1, 10);
        $unique = time() . random_int(0, 1000);
        $_SESSION['captchaQuestion'][$unique] = $chiffre1 + $chiffre2;

        $html = '<span class="captcha_q '.$this->classError($field).'">' . t('simpleform_captchaq') . '
					<strong>' . $chiffre1 . ' + ' . $chiffre2 . ' = </strong>
					<input  ' . akev($field, 'tag') . ' id="' . $field['id'] . '" type="text" name="captchaq" class="text captchaq  '.$this->classError($field).' " value="" size="2" />
					<input type="hidden" name="captchaq_uniq" class="hidden" value="' . $unique . '"/>
					</span>

					';

        return $html;
    }

    /**
     * Returns the start or end of a fieldset
     *
     * @param array $field
     */
    public function getFieldset($field)
    {
        $html = '';
        /* if ($this->fieldsetStarted) {
          $html .= '</fieldset>';
          } */
        $html .= '<fieldset ' . ($field['id'] ? 'id="' . $field['id'] . '"' : '') . '>';

        if ($field['value']) {
            $html .= '<legend>' . $field['value'] . '</legend>';
        }

        $this->fieldsetStarted = true;
        return $html;
    }

    /**
     * Retourne un champ <input type="text" ...
     *
     * @param array $field Tableau du champ
     * @return Code HTML du input
     */
    public function getInputText($field)
    {
        $r = akev($field, 'type') == 'email' ? 'rel="email"' : '';
        if (akev($field, 'type') == 'email' || akev($field, 'type') == 'email_conf')
            $ty = 'email';
        else if (akev($field, 'type') == 'password' || akev($field, 'type') == 'pass_conf' || akev($field, 'type') == 'password_conf')
            $ty = 'password';
        else if (akev($field, 'type'))
            $ty = akev($field, 'type');
        else
            $ty = 'text';

        $s = '<input  ' . akev($field, 'tag') . ' ' . $r . ' ' . (akev($field, 'disabled') ? 'disabled="disabled"' : '') . ' class="text ' . $this->classError($field) . $this->fieldClass . '" type="' . $ty . '" name="' . akev($field, 'name') . '" id="' . $field['id'] . '" value=' . alt($field['value']) . ' />' . "\n";

        return $s;
    }

    /**
     * Retourne un champ <input type="text" ...
     *
     * @param array $field Tableau du champ
     * @return Code HTML du input
     */
    public function getCheckbox($field)
    {
        $s = '<div class="checkbox" id="' . $field['id'] . '">' . "\n";

        if (!is_array($field['value'])) {
            return '';
        }
        if ($field['label']) {
            $s .= '<fieldset class="' . $this->classError($field) . '"><legend>' . $field['label'] . ' ' . ($field['needed'] ? $this->neededSymbol : '') . '</legend>';
            $end = '</fieldset>';
        } else {
            $s .= '<div class="' . $this->classError($field) . '">';
            if ($field['needed']) {
                $field['value'][0]['label'] .= $this->neededSymbol;
            }
            $end = '</div>';
        }

        if ($field['selected'] && !is_array($field['selected'])) {
            $field['selected'] = [$field['selected']];
        }
        if ($field['tag']) {
            $tag = $field['tag'];
        } else
            $tag = '';

        foreach ($field['value'] as $value) {
            if (!is_array($value)) {
                $val = $value;
                $value = [];
                $value['label'] = $val;
                $value['value'] = $val;
            }
            $sel = is_array($field['selected']) && in_array(trim($value['value']), $field['selected']) ? 'checked="checked"' : '';
            $s .= '<label id="label_' . niceName($field['name'] . '_' . $value['value']) . '" for="' . niceName($field['name'] . '_' . $value['value']) . '" ' . $field['tag'] . '>'
                . '<input type="checkbox" id="' . niceName($field['name'] . '_' . $value['value']) . '" name="' . $field['name'] . '[]" ' . $tag . ' ' . $sel . ' value="' . $value['value'] . '">'
                . '<p>' . $value['label'] . '</p>'
                . '<div class="clearfix"></div></label>' . "\n";
        }

        $s .= $end;

        $s .= '</div>' . "\n";

        return $s;
    }

    public function getFile($field)
    {

        $s = '<input type="hidden" name="MAX_FILE_SIZE" value="' . $this->maxFileSize . '" />
		<input  ' . akev($field, 'tag') . '  class="' . $this->classError($field) . $this->fieldClass . '" type="file" name="' . $field['name'] . '" id="' . $field['id'] . '" />' . "\n";

        return $s;
    }

    /**
     * Retourne un champ <input type="radio" ...
     *
     * @param array $field Tableau du champ
     * @return Code HTML du input
     */
    public function getRadio($field)
    {

        $disabled = ($field ['disabled']) ? 'disabled="disabled"' : '';

        $checked = ($field ['selected'] === ['checked']) ? 'checked="checked"' : '';

        $s = '<input ' . akev($field, 'tag') . ' class="radio_input ' . $this->classError($field) . $this->fieldClass . '"
                    type="radio" name="' . $field['name'] . '" id="' . $field['id'] . '"
                    value=' . alt($field['value']) . ' ' . $disabled . ' ' . $checked . ' />' . "\n";

        return $s;
    }

    /**
     * Génère un champ composé de plusieurs boutons radio
     *
     * @param array $field
     * @return string
     */
    public function getRadiom($field)
    {
        $s = '<div class="radiom_options">';

        if (!is_array($field['value'])) {
            return '';
        }

        $selected = $field['selected'];
        if (is_array($selected)) {
            $selected = count($selected) ? reset($selected) : null;
        }

        foreach ($field['value'] as $option) {
            $id = $field['id'] . '_' . $option['value'];
            $checked = ($option['value'] == $selected) ? 'checked="checked"' : '';

            if ($this->radioBeforeLabel == false) {
                $s .= '<label for="' . $id . '" class="radio_label">' . $option['label'] . '</label>';
                $s .= '<input class="radio_input ' . $this->classError($field) . $this->fieldClass . '" type="radio" name="' . $field['name'] . '" id="' . $id . '" value=' . alt($option['value']) . ' ' . $checked . ' />' . "\n";
            } else {
                $s .= '<input class="radio_input ' . $this->classError($field) . $this->fieldClass . '" type="radio" name="' . $field['name'] . '" id="' . $id . '" value=' . alt($option['value']) . ' ' . $checked . ' />' . "\n";
                $s .= '<label for="' . $id . '" class="radio_label">' . $option['label'] . '</label>';
            }
        }

        $s .= '<span class="clearer"></span></div>';

        return $s;
    }

    /**
     * Retourne un champ <input type="password" ...
     *
     * @param array $field Tableau du champ
     * @return Code HTML du input
     */
    public function getPassword($field)
    {

        $s = '<input  ' . akev($field, 'tag') . ' class="password" autocomplete="off" ' . $this->classError($field) . ' type="password" name="' . $field['name'] . '" id="' . $field['id'] . '" />' . "\n";

        return $s;
    }

    /**
     * Retourne un champ <textarea ...
     *
     * @param array $field Tableau du champ
     * @return Code HTML du textarea
     */
    public function getTextArea($field)
    {

        $s = '<textarea   ' . akev($field, 'tag') . ' rows="5" cols="20"
                class="' . $this->classError($field) . $this->fieldClass . '"
                name="' . $field['name'] . '" id="' . $field['id'] . '"
                >' . htmlentities($field['value'] ?? '') . '</textarea>' . "\n";

        return $s;
    }

    /**
     * Retourne un champ wysiwyg ...
     *
     * @param array $field Tableau du champ
     * @return Code HTML du wysiwyg
     */
    public function getWysiwyg($field)
    {

        $s = '<textarea   ' . akev($field, 'tag') . '
                    rows="5"
                    cols="60"
                    class="' . $this->classError($field) . $this->fieldClass . '"
                    name="' . $field['name'] . '"
                    id="' . $field['id'] . '"
                     >' . htmlentities($field['value']) . '</textarea>' . "\n";
        //$s .= '<script type="text/javascript" src="'.BU.'/wyzz/wyzz.js"></script>';
        $s .= '<script type="text/javascript" src="' . BU . '/nicedit/nicEdit.js"></script>';
        //$s .= '<script type="text/javascript">make_wyzz("'.$field['id'].'");</script>';
        $s .= '<script type="text/javascript">new nicEditor({iconsPath : "' . BU . '/nicedit/nicEditorIcons.gif"}).panelInstance("' . $field['id'] . '"); </script>';
        return $s;
    }

    /**
     * Retourne un champ <input type="submit"
     *
     * @param unknown_type $field
     * @return unknown
     */
    public function getSubmit($field)
    {

        if ($this->submitAsImage && function_exists('getImgText')) {
            $s = '<input  ' . akev($field, 'tag') . ' class="submitimg" src="' . getImgTextSrc($field['value'], 'submit') . '" type="image" name="' . $field['name'] . '" id="' . $field['id'] . '" alt=' . alt($field['value']) . ' />' . "\n";
        } else if (!empty($field['image'])) {
            $s = '<input  ' . akev($field, 'tag') . ' class="submit" type="image" name="' . $field['name'] . '" id="' . $field['id'] . '" value=' . alt($field['value']) . ' src=' . alt($field['image']) . '/>' . "\n";
        } else {
            $s = '<input  ' . akev($field, 'tag') . ' class="submit" type="submit" name="' . $field['name'] . '" id="' . $field['id'] . '" value=' . alt($field['value']) . ' />' . "\n";
        }
        return $s;
    }

    /**
     * Retourne un champ <input type="submit"
     *
     * @param unknown_type $field
     * @return unknown
     */
    public function getSubmitImage($field)
    {

        $s = '<input  ' . akev($field, 'tag') . ' class="submitimage" type="image" name="' . $field['name'] . '" id="' . $field['id'] . '" value=' . alt($field['label']) . ' src=' . alt($field['value']) . ' />' . "\n";

        return $s;
    }

    /**
     * Retourne un champ hidden
     *
     * @param array $field Tableau du champ
     * @return Code HTML du hidden
     */
    public function getHidden($field)
    {
        $s = '<input  ' . akev($field, 'tag') . ' class="hidden" type="hidden" name="' . $field['name'] . '" id="' . $field['id'] . '" value=' . alt($field['value']) . ' />' . "\n";
        return $s;
    }

    /**
     * Retourne le label pour le champ donn?
     *
     * @param array $field Tableau du champ
     * @return Code HTML du label
     */
    public function getLabel($field)
    {
        $s = '';
        if (strlen($field['label'])) {
            $needed = !empty($field['needed']) ? $this->neededSymbol : '';
            $s = '<label class="label ' . $this->classError($field) . '" id="label_' . akev($field, 'id') . '" for="' . akev($field, 'id') . '"><span>' . akev($field, 'label') . '</span> ' . $needed . '' . $this->postLabel . '</label>' . "\n";
        }
        return $s;
    }

    /**
     * Rajoute un champ
     *
     *
     * @param array $infos Doit etre un array avec les clef suivantes :
     *                type,value,label,name,id,needed
     */
    public function addfield($infos)
    {
        if (!$infos['id'] || !strlen($infos['id'])) {

            $infos['id'] = $this->getNextId();
        }

        $this->fields[] = $infos;
    }

    /**
     * Comme addField mais avec les infos en parametres plutot que dans un tableau
     *
     * @param string $type text,textarea,hidden,select,submit,email
     * @param string|array $value Pour les selects : Array('value'=>,'label'=>)
     * @param string $label Nom du champ pour les internautes
     * @param string $name nom du champ pour le formulaire
     * @param mixed $id Identifiant pour javascript/css
     * @param boolean $needed Champ obligatoire ?
     */
    public function add($type = 'text', $value = '', $label = '', $name = '', $id = false, $needed = false, $selected = [], $disabled = false, $tag = '')
    {
        if (!$id || !strlen($id)) {
            $id = $this->getNextId();
        }
        if (!is_array($value) && !empty($_REQUEST[$name]) && $name && $this->isSubmited() && $type != 'radio') {
            $value = $_REQUEST[$name];
        }
        if ($type == 'captcha') {
            $needed = true;
            $name = 'captcha_code';
        }
        if (is_array($value) && !empty($_REQUEST[$name]) && !is_array($_REQUEST[$name]) && !$selected) {
            $selected = [$_REQUEST[$name]];
        }
        if (is_array($value) && !empty($_REQUEST[$name]) && is_array($_REQUEST[$name]) && !$selected) {
            $selected = $_REQUEST[$name];
        }

        if ($needed) {
            $tag .= ' required="required" ';
        }

        $this->fields[$id] = [
            'type' => $type,
            'value' => $value,
            'label' => $label,
            'name' => $name,
            'id' => $id,
            'needed' => $needed,
            'selected' => $selected,
            'disabled' => $disabled,
            'tag' => $tag];

        return $this;
    }

    /**
     * Pour les champs sans ID="" on en créé un automatiquement
     *
     */
    public function getNextId()
    {

        $this->nbField++;
        return $this->id . '_field_' . $this->nbField;
    }

}
