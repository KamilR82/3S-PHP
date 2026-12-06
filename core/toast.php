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

//Page::Toast(Toast_Type::Info, 'text'); //New Inline Toast

final class Toast extends Element
{
    public function __construct(Toast_Type $type, mixed $text, bool $autohide = false) //Page::Toast()
    {
		$close = input(type: 'checkbox')->arialabel('Close'); //close 'X' button
		$span = span($text, $close, class: 'toast-content'); //content
		parent::__construct('div', $span); //make toast - calling the original element constructor
		$this->class('toast', $type->value, $autohide ? 'autohide' : null); //set apperance
    }
}
