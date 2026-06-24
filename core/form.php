<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

enum Form_Method: string //submitting form data method (NEVER use GET to send sensitive data!)
{
    case Get = 'get'; //Default. Appends the form-data to the URL in name/value pairs: URL?name=value&name=value
    case Post = 'post'; //Sends the form-data as an HTTP post transaction
    case Dialog = 'dialog'; //When the form is inside a <dialog> element, it closes the dialog and causes a submit event to be executed on submission, without submitting data or clearing the form
}

final class Form extends Element
{
	use Patterns;

	final public function __construct(Form_Method $method = Form_Method::Post, mixed ...$attr) //NEVER use Form_Method::Get to send sensitive data!
	{
		parent::__construct(strtolower(__CLASS__), ...$attr);
		$this->attr('method', $method->value);
		if(strcasecmp($method->value, 'post') == 0) $this->attr('enctype', 'multipart/form-data'); //this value is necessary if the user will upload a file through the form
	}

//attributes

	final public function action(?string $action = null): void //If the action attribute is omitted, the action is set to the current page.
	{
		$this->attr('action', $action);
	}

	final public function target(?string $target = '_self'): void //The default Target is _self which means that the response will open in the current window.
	{
		$this->attr('target', $target);
	}

	final public function onsubmit(?string $onsubmit = 'return checkForm(this);'): void
	{
		$this->attr('onsubmit', $onsubmit);
	}

	final public function autocomplete(null|bool|string $autocomplete = null): void //browser automatically complete values based on values that the user has entered before
	{
		if($autocomplete === false) $this->attr('autocomplete', 'off'); //Autocomplete is disabled
		elseif($autocomplete === true) $this->attr('autocomplete', 'on'); //Default (enabled)
		else $this->attr('autocomplete', $autocomplete); //custom value
	}

	final public function novalidate(?bool $novalidate = null): void //specifies that the form-data (input) should not be validated when submitted
	{
		$this->attr('novalidate', $novalidate);
	}

//html tags
/*
	final public function fieldset(mixed ...$attr): Element
	{
		return $this->add(new Element(__FUNCTION__, ...$attr));
	}

	final public function legend(string $caption, mixed ...$attr): Element
	{
		return $this->add(new Element(__FUNCTION__, $caption, ...$attr));
	}
*/
	final public function label(string $caption, ?string $for = null, ?string $tooltip = null, bool $colon = true, mixed ...$attr): Element
	{ //label can also be bound to an element by placing the element inside the <label> element, then no need bind to inout id
		if($colon) $caption .= match(mb_substr($caption, -1)) {'.','!','?',':',';','>' => '', default => ':',}; //add colon
		return $this->add(new Element(__FUNCTION__, $caption, compact('for', 'tooltip'), ...$attr));
	}

	final public function submit(string $caption = 'Submit', string $name = 'submit', mixed ...$attr): Element
	{
		return $this->add(new Element('input', ['type'=>'submit', 'name'=>$name, 'id'=>$name, 'value'=>$caption], ...$attr));
	}

	final public function reset(string $caption = 'Reset', string $name = 'clear', mixed ...$attr): Element
	{ //JS function reset() does not work if form contains any field with attribute name='reset' !!!
		return $this->add(new Element('input', ['type'=>'reset', 'name'=>$name, 'id'=>$name, 'value'=>$caption, 'onclick'=>"this.closest('form').reset();"], ...$attr));
	}

	final public function reload(string $caption = 'Reload', string $name = 'reload', string $location = '', mixed ...$attr): Element
	{
		return $this->add(new Element('input', ['type'=>'button', 'name'=>$name, 'id'=>$name, 'value'=>$caption, 'onclick'=>'window.location=\''.$location.'\';'], ...$attr));
	}

	final public function file(string $name = 'file', string $accept = 'text/xml', mixed ...$attr): Element
	{
		return $this->add(new Element('input', ['type'=>'file', 'name'=>$name, 'id'=>$name, 'accept'=>$accept], ...$attr));
	}

	final public function hidden(string $name = 'hidden', ?string $value = null, mixed ...$attr): Element
	{
		return $this->add(new Element('input', ['type'=>'hidden', 'name'=>$name, 'id'=>$name, 'value'=>$value], ...$attr));
	}

	final public function checkbox(string $name, ?string $value = null, mixed ...$attr): Element
	{
		if($value === null) $value = Request::GetParam($name); //try get value from params
		return $this->add(new Element('input', ['type'=>'checkbox', 'name'=>$name, 'id'=>$name, 'value'=>1, 'checked' => Any::ToBoolOnly($value)], ...$attr)); //without value sends $name="on"
	}

	final public function email(string $name, ?string $value = null, mixed ...$attr): Element
	{
		if($value === null) $value = Request::GetParam($name); //try get value from params
		$value = Str::Sanitize($value);
		return $this->add(new Element('input', ['type'=>'email', 'name'=>$name, 'id'=>$name, 'value'=>$value, 'pattern' => self::pattern_email], ...$attr));
	}

	final public function password(string $name, ?string $value = null, mixed ...$attr): Element
	{
		if($value === null) $value = Request::GetParam($name); //try get value from params
		$value = Str::Sanitize($value);
		return $this->add(new Element('input', ['type'=>'password', 'name'=>$name, 'id'=>$name, 'value'=>$value, 'pattern' => self::pattern_password], ...$attr));
	}

	final public function textarea(string $name, ?string $value = null, mixed ...$attr): Element
	{
		if($value === null) $value = Request::GetParam($name); //try get value from params
		$value = strval(Str::Sanitize($value)); //strval convert null to empty string (need for paired tag)
		return $this->add(new Element(__FUNCTION__, $value, ['name'=>$name, 'id'=>$name], ...$attr));
	}

	final public function select(string $name, mixed ...$attr): Element //only open or close
	{
		return $this->add(new Element(__FUNCTION__, ['name'=>$name, 'id'=>$name], ...$attr));
	}

	final public function option(string $content, ?string $value = null, mixed ...$attr): Element //$name is name of select
	{
		return $this->add(new Element(__FUNCTION__, $content, ['value'=>$value], ...$attr));
	}

	final public function dropdown(string $name, array $values, ?string $value = null, mixed ...$attr): Element //select + options
	{//bool $readonly = false, bool $required = false
		if($value === null) $value = Request::GetParam($name); //try get value from params
		$value = strval($value); //strval convert null to empty string (for strcmp)
		$select = new Element('select', ['name'=>$name, 'id'=>$name], ...$attr);
		$this->add($select);
		foreach($values as $key => $val)
		{
			if(is_null($val)) continue; //value can be empty, but null is skipped
			$key = strval($key); //strval convert null to empty string (for strcmp)
			$val = strval(Str::Sanitize($val)); //strval convert null to empty string (need for paired tag)
			$option = new Element('option', $val, value: $key);
			if(strcmp($key, $value) == 0) $option->attr('selected', true);
			$select->add($option);
		}
		return $select; //close
	}

	final public function radio(string $name, array $values, null|string|int|float $value = null, bool $readonly = false, bool $required = false, array ...$attr): void
	{
		if($value === null) $value = Request::GetParam($name); //try get value from params
		$value = strval($value); //strval convert null to empty string (for strcmp)
		foreach($values as $key => $val)
		{
			if(is_null($val)) continue; //value can be empty, but null is skipped
			$key = strval($key); //strval convert null to empty string (for strcmp)
			$val = strval(Str::Sanitize($val)); //strval convert null to empty string (need for paired tag)
			$radio = new Element('input', type: 'radio', name: $name, id: $key, value: $val);
			if(strcmp($key, $value) == 0) $option->attr('checked', true); // strcmp($val, $value) == 0 ? ['checked'] : ($readonly || ($required && Str::IsEmpty($key)) ? ['disabled'] : []), ...$attr)
			$this->add($radio);
		}
	}

	final public function range(string $name, null|string|int $value = null, mixed ...$attr): Element  //defaults: min=0, max=100, step=1
	{
		if($value === null) $value = Request::GetParam($name); //try get value from params
		if(!Num::IsInteger($value)) $value = null;
		else $value = Str::Sanitize($value);
		return $this->add(new Element('input', ['type' => 'range', 'name' => $name, 'id' => $name, 'value' => $value], ...$attr));
	}

	final public function text(string $name, ?string $value = null, mixed ...$attr): Element //e.g. maxlength: 64
	{
		if($value === null) $value = Request::GetParam($name); //try get value from params
		$value = Str::Sanitize($value);
		return $this->add(new Element('input', ['type' => 'text', 'name' => $name, 'id' => $name, 'value' => $value], ...$attr));
	}

	final public function number(string $name, null|string|int|float $value = null, mixed ...$attr): Element
	{
		if($value === null) $value = Request::GetParam($name); //try get value from params
		if(!Num::IsInteger($value)) $value = null;
		return $this->add(new Element('input', ['type' => 'number', 'inputmode' => 'numeric', 'name' => $name, 'id' => $name, 'value' => (int)$value], ...$attr)); //number has no pattern !
	}

	final public function color(string $name, ?string $value = null, mixed ...$attr): Element
	{
		if($value === null) $value = Request::GetParam($name); //try get value from params
		$value = Str::Sanitize($value);
		return $this->add(new Element('input', ['type' => 'color', 'name' => $name, 'id' => $name, 'value' => $value], ...$attr));
	}

	final public function date(string $name, ?string $value = null, mixed ...$attr): Element
	{
		if($value === null) $value = Request::GetParam($name); //try get value from params
		$value = Str::Sanitize($value);
		return $this->add(new Element('input', ['type' => 'date', 'name' => $name, 'id' => $name, 'value' => $value], ...$attr));
	}

//input extended

	final public function integer(string $name, null|string|int $value = null, mixed ...$attr): Element
	{
		return $this->number($name, $value, ['step' => 1], ...$attr);
	}

	final public function floatP(string $name, null|string|int|float $value = null, mixed ...$attr): Element //float positive 12345.67 or 0.005 (not 0 or 0.0)
	{
		if($value === null) $value = Request::GetParam($name); //try get value from params
		if(!Num::IsFloat($value)) $value = null;
		return $this->text($name, $value, ['inputmode' => 'numeric', 'onkeyup' => "this.value=this.value.replace(',', '.');", 'pattern' => self::pattern_price], ...$attr); //numeric keyboard and comma to point replace
	}

	final public function floatPZ(string $name, null|string|int|float $value = null, mixed ...$attr): Element //float positive-zero 12345.67 (0 or 0.0 too)
	{
		if($value === null) $value = Request::GetParam($name); //try get value from params
		if(!Num::IsFloat($value)) $value = null;
		return $this->text($name, $value, ['inputmode' => 'numeric', 'onkeyup' => "this.value=this.value.replace(',', '.');", 'pattern' => self::pattern_num], ...$attr); //numeric keyboard and comma to point replace
	}

	final public function float(string $name, null|string|int|float $value = null, mixed ...$attr): Element //float 12345.67 (zero/plus/minus too)
	{
		if($value === null) $value = Request::GetParam($name); //try get value from params
		if(!Num::IsFloat($value)) $value = null;
		return $this->text($name, (string)$value, ['inputmode' => 'numeric', 'onkeyup' => "this.value=this.value.replace(',', '.');", 'pattern' => self::pattern_float], ...$attr); //numeric keyboard and comma to point replace
	}

	final public function year(string $name, null|string|int $value = null, mixed ...$attr): Element
	{
		return $this->integer($name, $value, ['min' => 1, 'max' => 9999], ...$attr);
	}

	final public function month(string $name, null|string|int $value = null, bool $whole_year = true, bool $with_numbers = true, mixed ...$attr): Element
	{
		$items = Lang::Months($whole_year, $with_numbers);
		if($attr['required'] ?? false) $items[''] = '('.Lang::Get('select_option', 0, 'select option').')'; //required = rename whole_year to select_option
		return $this->dropdown($name, $items, $value, ...$attr);
	}

	final public function day(string $name, null|string|int $value = null, mixed ...$attr): Element //required: true = disallow whole month
	{
		return $this->integer($name, $value, ['min' => 1, 'max' => 31], ...$attr);
	}
}
