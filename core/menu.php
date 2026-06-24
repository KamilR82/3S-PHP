<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

final class Menu extends Element
{
	final public function __construct(string|array $menu = [], mixed ...$attr)
	{
		parent::__construct('nav', ...$attr);
		$this->Load($menu);
	}

	final public function Load(string|array $menu, bool $ordered = false): void
	{
		if(is_string($menu)) $menu = App::Load($menu);
		if(empty($menu)) return;

		$list = new MenuList($menu, $ordered ? 'ol' : 'ul');
		$this->add($list);
	}
}

final class MenuList extends Element
{
	final public function __construct(array $menu, string $type = 'ul')
	{
		parent::__construct($type);

		foreach($menu as $item)
		{
			$li = new ListItem($item);
			$this->add($li);
		}
	}
}

final class ListItem extends Element
{
	final public function __construct(mixed $item, string $type = 'ul')
	{
		parent::__construct('li');

		if(is_array($item)) //item as array
		{
			foreach($item as $chunk)
			{
				if(is_array($chunk)) $this->add(new MenuList($chunk, $type)); //has submenu
				else $this->add_content($chunk); //data
			}
		}
		else $this->add_content($item); //data
	}

	private function add_content(mixed $item): void
	{
		if(empty($item)) return;

		if($item instanceof Node) {
			$this->add($item);
			if(isset($item['href']) && App::IsPage($item['href'])) $this->class('active'); //set <li class="active">
		}
		else if(is_scalar($item)) $this->add(new Text($item));
		else throw new \InvalidArgumentException('Unsupported menu item: ' . is_object($item) ? get_class($item) : gettype($item));
	}
}
