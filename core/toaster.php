<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

Page::Script('autohide.js');

/*
	$toaster = Page::Toaster($seconds); //Init & toast sliced ​​bread
	$toaster->Bread(Toast_Type::Info, 'text'); //prepare bread for next page reload
	$toaster->Toast(Toast_Type::Info, 'text'); //New Classic Toast
*/

final class Toaster extends Element
{
    final public function __construct(private int $autohide = 8)
    {
		parent::__construct('div', id: 'toaster'); //create container

		$toasts = $_SESSION['toasts'] ?? []; //load from session
		unset($_SESSION['toasts']); //discard from session

		foreach ($toasts as ['type' => $type, 'text' => $text])
		{
			 $type = Toast_Type::tryFrom($type) ?? Toast_Type::None; //convert string to enum item
			 $this->Toast($type, unserialize($text)); //put a slice of bread into the toaster
		}
    }

    public function Toast(Toast_Type $type, mixed $text): void
    {
		$this->add(new Toast($type, $text, $this->autohide)); //put a toast into the toaster
    }

    public function Bread(Toast_Type $type, mixed $text): void
    {
		$_SESSION['toasts'][] = ['type' => $type->value, 'text' => serialize($text)]; //save to session
    }
}
