<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

Page::Style('toaster.css');

/*
Toaster::Bread(Toast_Type::Alert, 'text'); //prepare bread for next page reload

$toaster = Page::Toaster(); //Init toaster & toast sliced ​​bread
$toaster->Toast(Toast_Type::Info, 'text'); //New Classic Toast

Page::Toast(Toast_Type::Info, 'text'); //New Inline Toast
*/

final class Toaster extends Element
{
    final public function __construct(private bool $autohide = true) //Page::Toaster();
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

    public function Toast(Toast_Type $type, mixed $text): void //$toaster->Toast()
    {
		$this->add(new Toast($type, $text, $this->autohide)); //put a toast into the toaster
    }

    public static function Bread(Toast_Type $type, mixed $text, bool $duplicates = false): void //Toaster::Bread()
    {
		$toast = [
			'type' => $type->value,
			'text' => serialize($text)
		];

		$_SESSION['toasts'] ??= [];

		if ($duplicates || !in_array($toast, $_SESSION['toasts'], true)) // prevent duplicates
			$_SESSION['toasts'][] = $toast; // save to session
    }
}
