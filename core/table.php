<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

//table elements must be in the following context:
//<table><caption> <colgroup><col> <thead><tr><th> <tbody><tr><td> <tfoot><tr><td>

final class Table extends Element
{
	private int $columns_count = 0;
	private array $columns = []; //column names index map

	private ?Element $caption = null;
	private ?Element $colgroup = null;
	private ?Element $thead = null;
	private ?Element $tbody = null;
	private ?Element $tfoot = null;

	private string $sort_table = 'table_sort'; //URI param key
	private string $sort_column = ''; //URI param value

	final public function __construct(string $caption = '', mixed ...$attr)
	{
		parent::__construct(strtolower(__CLASS__), $attr);

		if($caption !== '') $this->caption($caption);

		if(isset($attr['id'])) $this->sort_table .= '_'.$attr['id']; //get table id for sort
		$this->sort_column = Request::GetParam($this->sort_table, ''); //try get value from params
	}

	final public function sort(string $column, bool $asc = true): void 
	{
		$this->sort_column = $column;
	}

	final public function caption(string $caption, mixed ...$attrib): self //Element
	{
		if(!$this->caption) {
			$this->caption = new Element('caption', $caption, $attrib);
			$this->add($this->caption);
		} else $this->caption->clear()->text($caption);

		return $this;
	}

	final public function colgroup(?int $span = null, ?string $class = null): self //Element
	{
		if(!$this->colgroup)
		{
			$this->colgroup = new Element('colgroup');
			$this->add($this->colgroup);
		}
		$this->colgroup->add(new Element('col', span: $span, class: $class));

		return $this;
	}

	final public function thead(array $values = []): Element
	{
		if(!$this->thead)
		{
			$this->thead = new Element('thead');
			$this->add($this->thead);
		}

		if(!empty($values))
		{
			$tr = new Element('tr');
			$this->thead->add($tr);

			$this->getCount($values);
			$index = 0; //counter
			foreach($values as $name => $value)
			{
				if(is_string($name)) $this->columns[$name] = $index; //column names index map
				$index++;

				if(is_array($value)) //sortable
				{
					$label = $value['label'] ?? $value['l'] ?? $value[0] ?? ''; //label
					$column = $value['column'] ?? $value['c'] ?? $value[1] ?? ''; //column name
					$attrib = $value['attrib'] ?? $value['a'] ?? $value[2] ?? ''; //attributes
					if(!is_array($attrib)) $attrib = null; //no attributes
					if(Str::IsEmpty($column)) $column = $label;
					//sort
					$sort = null;
					if($this->sort_column && strcasecmp($this->sort_column, $column) == 0) //active sort on this column?
					{
						if(Str::IsCapitalLetter($this->sort_column))
						{
							$sort = 'sort_desc';
							$column = lcfirst($column); //set first char to lowercase
						}
						else
						{
							$sort = 'sort_asc';
							$column = ucfirst($column); //set first char to uppercase
						}
					}
					$tr->add(new Element('th', $attrib, new Element('a', $label, href: Request::Modify([$this->sort_table => $column])), class: $sort));
				}
				else $tr->add(new Element('th', $value)); //only string
			}
		}

		return $this->thead;
	}

	final public function tbody(array $values = []): Element
	{
		if(!$this->tbody)
		{
			$this->tbody = new Element('tbody');
			$this->add($this->tbody);
		}

		if(!empty($values))
		{
			$tr = new Element('tr');
			$this->tbody->add($tr);

			$this->getCount($values);
			$this->addRowData($tr, $values);
		}

		return $this->tbody;
	}

	public function tfoot(array $values = []): Element
	{
		if(!$this->tfoot)
		{
			$this->tfoot = new Element('tfoot');
			$this->add($this->tfoot);
		}

		if(!empty($values))
		{
			$tr = new Element('tr');
			$this->tfoot->add($tr);

			$this->getCount($values);
			$this->addRowData($tr, $values);
		}

		return $this->tfoot;
	}

	final public function db(object $result): int
	{		
		//head
		if(!$this->thead || count($this->thead) === 0) //only if head not exists or is empty
		{
			$fields = $result->fetch_fields();
			$this->thead(array_column($fields, 'name'));
		}
		
		//body
		while($row = $result->fetch_assoc()) $this->tbody($row); //while($row = $result->fetch_object()) $this->body(get_object_vars($row));
		
		return $result->field_count;
	}

//private

	private function getCount(array $values): void
	{
		if (empty($values)) return;

		if (array_is_list($values)) { //int keys (0..n)
			$index = count($values);
		} elseif (array_keys($values) === array_keys($values, null, true)) { //int keys (random)
			$index = max(array_keys($values)) + 1; 
		} else { //string keys
			$index = count($values);
		}

		if($index > $this->columns_count) $this->columns_count = $index;
	}

	private function addRowData(Element $tr, array $values): void
	{
		if(array_is_list($values)) {
			foreach($values as $value) {
				$tr->add(new Element('td', $value));
			}
			return;
		}

		$columns_count = count($this->columns);
		$row = [];
		foreach($values as $key => $val)
		{
			if (is_string($key)) //set by name
			{
				if(isset($this->columns[$key])) $row[$this->columns[$key]] = $val; //key exists (replace)
				elseif($columns_count === 0) $row[] = $val; //add (only if map is empty)
			}
			elseif (is_int($key)) $row[$key] = $val; //set by index (replace)
			else $row[] = $val; //add
		}

		for ($i = 0; $i < $this->columns_count; $i++) {
			$tr->add(new Element('td', $row[$i] ?? null));
		}
	}
}
