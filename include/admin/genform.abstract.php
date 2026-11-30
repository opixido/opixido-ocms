<?php

abstract class genform_module
{
    /**
     * genform_module constructor.
     * @param $gf GenForm
     * @param \GenForm $gf
     */
    public function __construct(public $gf)
    {
    }

    /**
     * Implémenter un test pour vérifier si ce champ est à prendre en compte avec ce module
     * @param $field
     * @return mixed
     */
    public abstract function checkCondition($field);

    /**
     * Générer le champ en question ...
     * @return mixed
     */
    public abstract function gen($field);

}
