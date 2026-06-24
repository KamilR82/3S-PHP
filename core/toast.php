<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

enum Toast_Type: string
{
	//default
    case None = '';
    case Debug = 'debug';
	//red
    case Error = 'error';
    case Critical = 'critical';
	//yellow
    case Alert = 'alert';
    case Warning = 'warning';
	//blue
    case Info = 'info';
    case Notice = 'notice'; 
	//green
    case Done = 'done';
    case Success = 'success';
}
	
Page::Style('toaster.css');

// Page::Toast(Toast_Type::Info, 'text'); //New Inline Toast

final class Toast extends Element
{
    public function __construct(Toast_Type $type, mixed $text, int $autohide = 0)
    {
		$close = input(type: 'checkbox')->arialabel('Close'); //close 'X' button
		parent::__construct('div', $text, $close); //make toast - calling the original element constructor
		$this->class('toast', $type->value); //set color & icon
		if ($autohide > 0) $this->attr('data-autohide', $autohide); //set autoclose time
    }
}
