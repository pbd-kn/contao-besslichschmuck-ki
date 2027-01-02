<?php

declare(strict_types=1);

$GLOBALS['TL_DCA']['tl_content']['palettes']['schmucksuche_ki'] = '{type_legend},type,headline,title;{besslich_ki_model_legend},besslich_ki_model;{template_legend:hide},customTpl;{protected_legend:hide},protected;{expert_legend:hide},cssID;{invisible_legend:hide},invisible,start,stop';

$GLOBALS['TL_DCA']['tl_content']['fields']['besslich_ki_model'] = [
    'label' => &$GLOBALS['TL_LANG']['tl_content']['besslich_ki_model'],
    'exclude' => true,
    'inputType' => 'text',
    'eval' => ['maxlength' => 128, 'tl_class' => 'w50'],
    'sql' => "varchar(128) NOT NULL default ''",
];
