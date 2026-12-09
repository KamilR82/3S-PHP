<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

//DIRS
define('DIR_IMAGES', 'images');
define('DIR_STYLES', 'styles');
define('DIR_SCRIPTS', 'scripts');

// =======================
// Base Node
// =======================
abstract class Node implements \Stringable, \Countable, \IteratorAggregate, \ArrayAccess
{
	protected ?Node $parent = null; //null = orphan
	protected ?array $children = []; // null = void/singular/leaf-node

	final public function void(): bool //is singular?
	{
		return $this->children === null;
	}

	public function add(Node $node, bool $add = true): self //not final
	{
		if(DEVELOPER_MODE) Page::Workflow(App::GetCallerStr().' + ADD '.$node->__debugInfo()['tag:id'].' TO '.$this->__debugInfo()['tag:id']);

		if(App::Env('APP_DEBUG')) {
			$parent = $this; //parent of future child (who will not be adopted)
			do if($node === $parent) throw new \LogicException('Cyclic error!');
			while ($parent = $parent->parent);
		}

		$node->del(); //prepare to move (make an orphan)

		if($add) {
			$node->parent = $this; //set parent to this
			$node->parent->children[spl_object_id($node)] = $node; //add children[node_id] = node
		}

		return $this; //return child (not this)
	}

	public function parent(): ?self //not final
	{
		return $this->parent;
	}

	final public function clear(): self //remove all children
	{
		if(DEVELOPER_MODE) Page::Workflow(App::GetCallerStr().' - CLEAR '.$this->__debugInfo()['tag:id'].' REMOVED '.count($this));

		if(!$this->void()) $this->children = [];
		return $this;
	}

	final public function rem(Node $node): self //remove child from self
	{
		if(DEVELOPER_MODE) Page::Workflow(App::GetCallerStr().' - REM '.$node->__debugInfo()['tag:id'].' FROM '.$node->parent ->__debugInfo()['tag:id']);

		unset($this->children[spl_object_id($node)]); //remove children[node_id]
		$node->parent = null;
		return $this;
	}

	final public function del(): self //remove self from parent
	{
		if ($this->parent !== null) $this->parent->rem($this);
		return $this;
	}

	abstract public function __toString(): string; //echo($obj) / strval($obj)
	abstract public function __debugInfo(): array; //var_dump($obj) / print_r($obj)

	public function __clone(): void {
		$this->parent = null; //reset parent
		//clone children
		if ($this->children) {
			$clonedChildren = [];
			foreach ($this->children as $child) {
				$clonedChild = clone $child;
				$clonedChild->parent = $this;
				$clonedChildren[spl_object_id($clonedChild)] = $clonedChild;
			}
			$this->children = $clonedChildren;
		}
	}

	//IteratorAggregate (foreach children)
	public function getIterator(): Traversable {
		return new ArrayIterator($this->children ?? []);
	}

	//Countable (count(children))
	public function count(): int {
		return is_array($this->children) ? count($this->children) : 0;
	}

	// ArrayAccess
	public function offsetExists(mixed $offset): bool { //isset() / empty()
		if (!is_array($this->children)) return false; //singular

		$count = count($this->children);
		if ($offset < 0) $offset = $count + $offset;
		return $offset >= 0 && $offset < $count;
	}

	public function offsetGet(mixed $offset): mixed { //$offset -1 for last item
		if (!isset($this[$offset])) throw new \OutOfBoundsException("Invalid offset: {$offset}");

		$count  = count($this->children);
		if ($offset < 0) $offset = $count + $offset;

		return array_values($this->children)[$offset];
	}

	final public function offsetSet(mixed $offset, mixed $value): never {
		throw new \LogicException('Node is read-only through ArrayAccess.');
	}

	final public function offsetUnset(mixed $offset): never {
		throw new \LogicException('Node is read-only through ArrayAccess.');
	}
}

// =======================
// Leaf nodes
// =======================
abstract class Leaf extends Node
{
	public function __construct() {
		$this->children = null; //singular
	}

	final public function add(Node $node, bool $add = false): never {
		throw new \LogicException('Leaf node cannot have children!');
	}

	final public function offsetExists(mixed $offset): bool {
		return false;
	}

	final public function offsetGet(mixed $offset): never {
		throw new \LogicException('Leaf node has no children or attributes!');
	}

	final public function __debugInfo(): array {
		return array(
			'tag:id' => static::class . ':' . spl_object_id($this),
			'parent:id' => isset($this->parent) ? $this->parent->tag . ':' . spl_object_id($this->parent) : null,
		);
	}
}

final class Text extends Leaf
{
	private string $text;

	final public function __construct(mixed ...$parts) {
		parent::__construct(); //Leaf::__construct();
		foreach ($parts as $part) if (!is_scalar($part) && !$part instanceof Stringable) throw new InvalidArgumentException(static::class . ' must be stringable!');
		$this->text = implode(Page::Separator(null), array_map('strval', $parts));
	}

	final public function __toString(): string {
		return str_replace(['<','>'], ['&lt;','&gt;'], $this->text); //do not translate `&` !!!
		//return htmlspecialchars($this->text, ENT_NOQUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'); //do not use this !!!
	}
}

final class Comment extends Leaf
{
	private string $text;

	final public function __construct(mixed ...$parts) {
		parent::__construct(); //Leaf::__construct();
		foreach ($parts as $part) if (!is_scalar($part) && !$part instanceof Stringable) throw new InvalidArgumentException(static::class . ' must be stringable!');
		$this->text = implode(Page::Separator(null), array_map('strval', $parts));
	}

	final public function __toString(): string {
		$safe = htmlspecialchars($this->text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		if(empty($safe) && $this->parent) $safe = $this->parent->tag; //default text is parent tag
		return '<!-- ' . str_replace('--', '——', $safe) . ' -->';
	}
}

// =======================
// Multi-value attribute
// =======================
final class Attr implements \Stringable
{
	private const COMMA_SEPARATED = ['srcset' => true, 'sizes' => true, 'accept' => true, 'http-equiv' => true, ];

	/** @var array<string, true> $items */
	private array $items = []; //stored as keys (values ​​are always true)
	private string $separator = ' '; //or ',' for COMMA_SEPARATED

	private function normalize(array $attr): array //[null, '', 0, true, ' a b ', ' ', 'c', ['x', 'y']] => ['0', '1', 'a', 'b', 'c', 'x', 'y']
	{
		$flat = [];
		foreach ($attr as $val)
		{
			if($val === null) continue;
			if (is_array($val)) $flat = array_merge($flat, $val); //flatten variadic - div(class: ['same', 'next']);
			else {
				if(is_bool($val)) $val = $val ? '1' : '0'; //'true' : 'false';
				$flat[] = (string)$val;
			}
		}
		if($flat === []) return []; //no values
		$result = [];
		$flat = explode($this->separator, implode($this->separator, $flat)); //join & split
		foreach($flat as $item)
		{
			$item = trim($item);
			if($item !== '') $result[$item] = true;
		}
		return $result;
	}

	public function __construct(string $key, string ...$attr)
	{
		if(isset(self::COMMA_SEPARATED[strtolower($key)])) $this->separator = ',';
		$this->items = $this->normalize($attr);
	}

	public function set(mixed ...$attr): self //scalars
	{
		$this->items += $this->normalize($attr);
		return $this;
	}

	public function has(string $attr): bool
	{
		return array_key_exists($attr, $this->items);
	}

	public function rem(?string ...$attr): self
	{
		$attr = $this->normalize($attr);
		if(empty($attr)) $this->items = []; //remove all
		else foreach($attr as $key) unset($this->items[$key]); //remove values
		return $this;
	}

	public function __toString(): string
	{
		return implode($this->separator, array_keys($this->items));
	}
}

// =======================
// Element node
// =======================
class Element extends Node
{
	private const TAG_TEXT = ['t' => true, 'txt' => true, 'text' => true, ];
	private const TAG_COMMENT = ['c' => true, 'rem' => true, 'comment' => true, ];
	private const TAG_SINGULARS = [
		/* head */ 'link' => true, 'meta' => true, 'base' => true, 
		/* body */ 'img' => true, 'br' => true, 'hr' => true, 'input' => true, 'radio' => true, 'col' => true, 'area' => true, 'source' => true, 'track' => true, 'embed' => true, 'wbr' => true,
		/* svg */ 'image' => true, 'path' => true, 'rect' => true, 'circle' => true, 'ellipse' => true, 'line' => true, 'polygon' => true, 'polyline' => true, 'stop' => true, 'set' => true, 'animate' => true, 'animatemotion' => true, 'animatetransform' => true,
	]; //all must be lowercase !
	private const TAG_PROPERTIES = [
		/* single-value */ 'id' => 'id', 'name' => 'name', 'value' => 'value', 'style' => 'style', 
		/* text */ 'textshadow' => 'text-shadow', 'textdecoration' => 'text-decoration', 'texttransform' => 'text-transform', 
		/* align */ 'verticalalign' => 'vertical-align', 'textalign' => 'text-align', 'textalignlast' => 'text-align-last', 
		/* spacing */ 'textindent' => 'text-indent', 'letterspacing' => 'letter-spacing', 'lineheight' => 'line-height', 'wordspacing' => 'word-spacing', 'whitespace' => 'white-space', 
		/* svg */ 'strokewidth' => 'stroke-width', 'textanchor' => 'text-anchor', 'dominant-baseline' => 'dominant-baseline', 
		/* multi-value */
		/* space */ 'class' => 'class', 'rel' => 'rel', 'ping' => 'ping', 'headers' => 'headers', 'sandbox' => 'sandbox',
		/* aria */ 'arialabel' => 'aria-label', 'arialabelledby' => 'aria-labelledby', 'ariadescribedby' => 'aria-describedby', 'ariaowns' => 'aria-owns', 'ariacontrols' => 'aria-controls', 'ariaselected' => 'aria-selected', 'ariaactivedescendant' => 'aria-activedescendant',
		/* comma */ 'srcset' => 'srcset', 'sizes' => 'sizes', 'accept' => 'accept', 'httpequiv' => 'http-equiv',
	]; //all must be lowercase !

	/** @var array<string, string|Attr> $attributes */
	private array $attributes = [];

	//internal logic for keep or close element
	private ?bool $flag = null; //true = keep open, false = only close
	private ?Element $active = null; //null = $this

	public function __construct(public readonly string $tag, mixed ...$data)
	{
		if(DEVELOPER_MODE) Page::Workflow(App::GetCallerStr().' * CREATED '.$this->__debugInfo()['tag:id']);

		if (!preg_match('/^[a-zA-Z][a-zA-Z0-9:-]*$/', $tag)) throw new \InvalidArgumentException("Invalid tag name: {$tag}");
		if(isset(self::TAG_SINGULARS[strtolower($this->tag)])) $this->children = null; //is singular?

		foreach($data as $key => $item) //parse data
		{
			if ($item === null) continue; //skip null
			match(true) { //don't change the order !
				is_string($key) => $this->attr($key, $item), //attributes (by named variables)
				is_bool($item) => $this->flag = $item, //set flag & skip bool
				is_array($item) => $this->attr($item), //attributes (by array)
				$item instanceof Node => $this->add($item), //children
				$item instanceof \Stringable => $this->add(new Text($item)), //objects with __toString()
				is_scalar($item) => $this->add(new Text($item)), //pure text
				default => throw new \InvalidArgumentException(
					sprintf('Cannot handle argument of type %s in dynamic tag %s',
					is_object($item) ? get_class($item) : gettype($item), $tag)
				)
			};
		}

		if(DEVELOPER_MODE) //add tag attribute `data-tag-caller` and `data-tag-id`
		{
			$caller = App::GetCaller();
			if(isset($caller['file'])) $this->attr('data-tag-caller', basename($caller['file']).':'.($caller['line'])); //__destruct has no file & line
			else $this->attr('data-tag-caller', ($caller['class']??'') . ($caller['type']??'') . $caller['function']); //class & function
			$this->attr('data-tag-id', $this->tag . ':' . spl_object_id($this)); //element object id
		}
	}

	final public function add(Node $node, bool $add = true): self
	{
		if($node instanceof Element && $node->flag === false) { //close
			if(DEVELOPER_MODE) Page::Workflow(App::GetCallerStr().' / CLOSE '.$node->tag.' IN '.$this->active->__debugInfo()['tag:id']);

			$id = $node['id'] ?? ''; //element property id
			$parent = $this->active()->is($node->tag, $id) ? $this->active() : $this->active()->parent($node->tag, $id); //check self or parents
			if($parent) $parent = $parent->parent(); //parent of closed tag
			else throw new \LogicException('Tag to close `' . $node->tag . '['.$id.']` not open.');
			return $this->active($parent); //set to active (null do nothing)
		}

		parent::add($node, false); //false = dont add to parent

		if($add) {
			$node->parent = $this->active(); //set parent to this->active
			$node->parent->children[spl_object_id($node)] = $node; //add children[node_id] = node
		}

		if($node instanceof Element && $node->flag === true) {
			$this->active = $node; //keep open
		}

		return $this;
	}

	final public function active(?Element $element = null): self
	{
		if($element !== null) $this->active = $element;
		return $this->active ?? $this;
	}

	final public function attr(string|array $key, mixed ...$val): self //attributes (or children)
	{
		if(is_array($key))
		{
			foreach ($key as $k => $v) {
				if(is_int($k)) {
					if ($v instanceof self) $this->add($v);// child Element
					else $this->add(txt($v)); //child text
				}
				else $this->attr($k, $v); //if(is_string($k) || is_array($k)) attr recursion
			}
			return $this;
		}

		if(!preg_match('/^[a-zA-Z_:][a-zA-Z0-9_:.-]*$/', $key)) throw new \InvalidArgumentException("Invalid attribute name: {$key}"); //class, data-id, xml:lang, ...

		$key = strtolower($key); //key to lowercase

		if(isset(self::TAG_PROPERTIES[$key])) $key = self::TAG_PROPERTIES[$key]; //add missing special chars

		if($val === [null] || empty($val)) unset($this->attributes[$key]); //remove whole attribute
		else if(count($val) > 1 || (count($val) === 1 && is_array($val[0]))) //else if(is_array($val))
		{
			$existing = $this->attributes[$key] ?? null;
			if (!$existing instanceof Attr)
			{
				$this->attributes[$key] = new Attr($key); //promote
				if($existing !== null) $this->attributes[$key]->set($existing);
			}
			$this->attributes[$key]->set(...$val);
		}
		else $this->attributes[$key] = $val[0]; //create or replace scalar

		return $this;
	}

	final public function is(string $tag, string $id = ''): bool //compare
	{
		return ($tag === '' || (strcasecmp($this->tag, $tag) === 0)) && //compare tag name
			($id === '' || (isset($this->attributes['id']) && strcasecmp((string)$this->attributes['id'], $id) === 0)); //compare id
	}

	final public function parent(string $tag = '', string $id = ''): ?self //look up in tree (root is on the top)
	{
		$parent = parent::parent(); //Node::parent()
		if ($parent === null) return null; //throw new \RuntimeException('No matching parent found.');
		if ($parent->is($tag, $id)) return $parent; //match
		return $parent->parent($tag, $id); //recursion
	}

	final public function find(string $tag = '', string $id = '', bool $deep = false): ?self //look down in tree (root is on the top)
	{
		if ($this->children) {
			foreach ($this->children as $child) {
				if ($child instanceof self) { //only element
					if ($child->is($tag, $id)) return $child; //check
					if($deep) {
						$found = $child->find($tag, $id, $deep); //recursion
						if ($found !== null) return $found;
					}
				}
			}
		}
		return null;
	}

	public function sort(string $attr, bool $asc = true): void //sort children (case insensitive natural order)
	{
		if (!is_array($this->children)) return;

		usort($this->children, function($a, $b) use ($attr, $asc) 
		{
			if($a instanceof Element && $b instanceof Element)
			{
				if(isset($a->attributes[$attr]) && isset($b->attributes[$attr]))
				{
					return $asc ? strnatcasecmp($a->attributes[$attr], $b->attributes[$attr]) : strnatcasecmp($b->attributes[$attr], $a->attributes[$attr]);
				}
			}
			return 0; //equal or incomparable
		});
	}

	public function __toString(): string
	{
		$output = '<' . $this->tag;
		foreach($this->attributes as $key => $val) 
		{
			if($val === null || $val === false) continue; //null & false is skipped
			if($val === true) $output .= ' ' . $key; //add key only
			else $output .= ' ' . $key . '="' . str_replace('"', '&quot;', (string)$val) . '"'; //scalar or instanceof Attrib / convert only double quotes !
		}
		if($this->void()) $output .= ' /'; //singular (XHTML/XML need self-closing, HTML5 not)
		return $output . '>';
	}

	public function __debugInfo(): array
	{
		return array(
			'tag:id' => $this->tag . ':' . spl_object_id($this),
			'parent:id' => $this->parent !== null ? $this->parent->tag . ':' . spl_object_id($this->parent) : null,
			'children' => $this->children !== null ? count($this) : null, //singleton = null
		);
	}

	public function __clone(): void
	{
		parent::__clone(); //Node::__clone()
		$this->active = null; //reset active
		//clone attributes
		$this->attributes = array_map(
			fn($value) => is_object($value) ? clone $value : $value,
			$this->attributes
		);
	}

	//if function missing: div()->span()->what();
	public function __call(string $name, array $arguments): self
	{
		$name = strtolower($name);
		return match(true) {
			isset(self::TAG_TEXT[$name]) => $this->add(new Text(...$arguments)), //text
			isset(self::TAG_COMMENT[$name]) => $this->add(new Comment(...$arguments)), //comment
			isset(self::TAG_PROPERTIES[$name]) => $this->attr($name, ...$arguments), //properties as functions
			default => $this->add(new Element($name, ...$arguments)) //all others
		};
	}

	// ArrayAccess (int for children / string for attributes)
	final public function offsetExists(mixed $offset): bool {
		if (is_string($offset)) return isset($this->attributes[$offset]); //attributes

		if (!is_array($this->children)) return false; //singular

		$count = count($this->children);
		if ($offset < 0) $offset = $count + $offset;
		return $offset >= 0 && $offset < $count;
	}

	final public function offsetGet(mixed $offset): mixed { //$offset -1 for last item
		if (is_string($offset)) {
			if (isset($this->attributes[$offset])) return $this->attributes[$offset];
			else throw new \OutOfBoundsException("Invalid attribute: {$offset}");
		}

		if (!is_array($this->children)) return null;

		$values = array_values($this->children);
		$count  = count($values);

		if ($offset < 0) $offset = $count + $offset;

		if (!isset($values[$offset])) throw new \OutOfBoundsException("Invalid child offset: {$offset}");

		return $values[$offset];
	}

//custom tag aliases

	final public function href(?string $href = null, mixed ...$data): self //a hyperlink
	{
		return $this->add(new Element('a', ['href' => $href], ...$data));
	}

	final public function click(?string $onclick = null, mixed ...$data): self //a onclick
	{
		return $this->add(new Element('a', ['href' => 'javascript:;', 'onclick' => $onclick], ...$data)); //run only onclick javascript
	}

	final public function img(string|array $src, string|array $alt = [], mixed ...$data): self //img
	{
		if(is_string($src)) $src = array('src' => $src);
		if(is_string($alt)) $alt = array('alt' => $alt);
		return $this->add(new Element(__FUNCTION__, $src, $alt, ...$data));
	}
}

final class Page extends Singleton
{
	use Render; //implements render functions

	private static float $time_start = 0;
	private static float $time_end = 0;

	private static array $workflow = []; //for developer mode only

	private static string $separator = ' '; //for implode parts of texts and comments

	private static ?Element $html = null; //root element
	private static ?Element $head = null; //head element
	private static ?Element $body = null; //body element

	protected function __construct()
	{
		self::$time_start = App::Time(); //set start time
		//create root element
		self::$html = new Element('html', lang: App::Env('APP_LANGUAGE')); //language declaration meant to assist search engines and browsers
		//create head
		self::$head = new Element('head', true); //create head
		self::$html->add(self::$head); //open head
		if(method_exists(__CLASS__, 'Metadata')) self::Metadata(); //head
		self::$html->head(false); //close head
		//create body
		self::$body = new Element('body', true, id: 'app'); //create body (id="app" is not used in the framework, only for custom js)
		self::$html->add(self::$body); //open body
		if(method_exists(__CLASS__, 'Begin')) self::Begin(); //body begin
		//dont close body - keep it open (active) for user input
	}

    public static function Workflow(string $text = ''): array
    {
		if($text !== '') self::$workflow[] = $text; //add
        return self::$workflow; //get all
    }

	public static function Active(?Element $element = null): Element //get
	{
		return self::$html->active($element);
	}

	public static function Activate(string $tag = 'body', string $id = ''): Element //set
	{
		return self::Active(self::Find($tag, $id));
	}

	public static function Find(string $tag = '', string $id = ''): ?Element
	{
		return self::$html->find($tag, $id, true); //deep
	}

	public static function Tag(string $tag, mixed ...$data): Node //calling from the functions listed below (at the end)
	{
		$obj = match($tag) {
			'', 't', 'txt', 'text' => new Text(...$data), //text
			'!', 'c', 'rem', 'comment' => new Comment(...$data), //comment
			default => new Element($tag, ...$data), //element
		};
		self::$html->add($obj); //add new object to parent
		return $obj; //return new object (not parent)
	}

	public static function __callStatic(string $name, array $arguments): object //Page::{method} (is_callable([__CLASS__, 'method_name']) also triggers this function)
	{
		$obj = new $name(...$arguments); //try to load class
		self::$html->add($obj); //add new object to parent
		return $obj; //return new object (not parent)
	}

	public static function Separator(?string $separator = ' '): string //() = reset to default, null = only return, string = set to new and return old
	{
		if($separator === null) return self::$separator;
		$old = self::$separator;
		self::$separator = $separator;
		return $old;
	}

//Page Head

	//<title>Page Title - App Name</title>
	public static function Title(?string $title = null, bool $only = false): string //single in a document
	{
		$e = self::$head->find('title');
		if ($title !== null) { //set
			//clear or add title element
			if($e) $e->clear();
			else {
				$e = new Element('title');
				self::$head->add($e);
			}
			//set text
			$app = App::Env('APP_NAME'); //app name
			if($title !== '') {
				$e->text($title); //page title
				
				if(!$only && $app !== $title) //not only & not same
				{
					$e->text(' - '); //separator
					$e->text($app); //app name
				}
			} else $e->text($app); //only app name
		}
		return (string)($e[0] ?? ''); //get first children of title element
	}

	//<base href="https://www.w3schools.com/" target="_blank">
	public static function Base(string $url = '', string $target = ''): void //single in a document
	{
		if($url === '') $url = Request::GetProtocol() . App::Env('DOMAIN');

		$e = self::$head->find('base');
		if(!$e) {
			$e = new Element('base');
			self::$head->add($e);
		}
		$e->attr('href', $url);
		if($target !== '') $e->attr('target', $target); //_blank, _parent, _self, _top
	}

	//Specify the character encoding for the HTML document
	public static function Charset(string $character_set = 'utf-8'): void //not tag
	{
		if($character_set === '') $character_set = strtolower(App::Env('APP_ENCODING'));
		self::$head->add(new Element('meta', charset: $character_set));
	}

	//Setting the viewport to make your website look good on all devices
	//<meta name="viewport" content="width=device-width, initial-scale=1.0">
	public static function Viewport(string $content = 'width=device-width, initial-scale=1.0'): void //not tag
	{
		self::$head->add(new Element('meta', name: 'viewport', content: $content));
	}

	//<meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
	public static function Cache(string $content = 'no-cache, no-store, must-revalidate'): void //not tag
	{
		self::$head->add(new Element('meta', httpequiv: 'Cache-Control', content: $content));
	}

	//<meta http-equiv="Expires" content="0">
	public static function Expires(string $content = '0'): void //not tag
	{
		self::$head->add(new Element('meta', httpequiv: 'Expires', content: $content));
	}

	//Refresh document every xx seconds
	//<meta http-equiv="refresh" content="5">
	//<meta http-equiv="refresh" content="10; url=https://example.com">
	public static function Refresh(int $seconds, string $url = ''): void //not tag
	{
		$content = $url !== '' ? $seconds . '; url=' . $url : $seconds;
		self::$head->add(new Element('meta', httpequiv: 'refresh', content: $content));
	}

	//<meta name='robots' content='index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1' />
	public static function Robots(string $content = 'none, noindex, nofollow, nocache, noarchive, nosnippet'): void //not tag
	{
		self::$head->add(new Element('meta', name: 'robots', content: $content));
	}

	//<meta name="description" content="Define a description of your web page">
	public static function Description(string $content): void //not tag
	{
		self::$head->add(new Element('meta', name: 'description', content: $content));
	}

	//Provides a link to the author of the document
	public static function Author(string $name, string $url = ''): void //not tag
	{
		self::$head->add(new Element('meta', name: 'author', content: $name));
		if($url !== '') self::$head->add(new Element('link', rel: 'author', href: $url));
	}

	//Provides a link to copyright information for the document
	public static function License(string $url): void //not tag
	{
		self::$head->add(new Element('link', rel: 'license', href: $url));
	}

	//<link rel="icon" type="image/x-icon" href="favicon.ico">
	public static function Icon(string $file = 'favicon.ico', string $sizes = ''): void //not tag
	{
		$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));

		$type = match($ext) {
			'ico' => 'image/x-icon',
			'png' => 'image/png',
			'svg' => 'image/svg+xml',
			'jpg', 'jpeg' => 'image/jpeg',
			'webp' => 'image/webp',
			default => null
		};

		if(FS::Lookup($file, DIR_IMAGES)) {
			$file = FS::PathToUrl($file);

			$e = new Element('link', rel: 'icon');
			if($type) $e->attr('type', $type);
			if($sizes !== '' && $ext !== 'svg') $e->attr('sizes', $sizes);
			$e->attr('href', $file);
			self::$head->add($e);

			//apple
			$e = new Element('link', rel: 'apple-touch-icon');
			if($sizes !== '') $e->attr('sizes', $sizes); //apple ignores type but accepts sizes
			$e->attr('href', $file);
			self::$head->add($e);
		} else self::$head->add(new Comment("Icon `$file` not found."));
	}

	public static function Style(string $file, string $media = 'all', ?bool $cache_busting = null): void //not tag
	{
		$result = FS::Lookup($file, DIR_STYLES);
		if($result !== false) {
			if($result === true) {
				if($cache_busting ?? App::Env('APP_DEBUG')) $file = FS::AddVersion($file); //cache busting
				$file = FS::PathToUrl($file);
			}

			self::$head->add(new Element('link', rel: 'stylesheet')
				->attr('type', 'text/css')
				->attr('href', $file)
				->attr('media', $media)
			);
		} else self::$head->add(new Comment("Style `$file` not found."));
	}

	public static function Script(string $file, ?bool $async_defer = null, ?bool $cache_busting = null): void
	{
		$result = FS::Lookup($file, DIR_SCRIPTS);
		if($result !== false) {
			if($result === true) {
				if($cache_busting ?? App::Env('APP_DEBUG')) $file = FS::AddVersion($file); //cache busting
				$file = FS::PathToUrl($file);
			}

			$e = new Element('script')
				->attr('type', 'text/javascript')
				->attr('src', $file);
			if($async_defer === false) $e->attr('defer', true); //script will be executed only after HTML parsing is complete, the order is guaranteed
			elseif($async_defer === true) $e->attr('async', true); //script is executed immediately after download, order is not guaranteed
			self::$head->add($e);
		} else self::$head->add(new Comment("Script `$file` not found."));
	}

	public static function Meta(mixed ...$data): void
	{
		self::$head->add(new Element('meta', ...$data));
	}

	public static function Link(mixed ...$data): void
	{
		self::$head->add(new Element('link', ...$data));
	}

	public function __destruct()
	{
		if(!App::Terminated()) self::Render(self::$html);
	}
}

Page::Initialize();

// =======================
// HTML Tags as functions
// =======================

//text and comment (not HTML tags)
function t(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //text
function txt(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //text
function text(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //text
function c(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //<!-- comment -->
function rem(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //<!-- comment -->
function comment(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //<!-- comment -->

//root tags
function html(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //root of an HTML document
function head(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //container for metadata
function body(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //contains all the contents of an HTML document

//head tags
function title(string $title): string { return Page::Title($title); } //text-only, required in HTML document, only once
function base(mixed ...$data): Node { return Page::Base(...$data); } //singular - specifies the base URL and/or target for all relative URLs
function meta(mixed ...$data): Node { return Page::Meta(...$data); } //singular - metadata (information data) about an HTML document
function style(mixed ...$data): Node { return Page::Style(...$data); }
function lnk(mixed ...$data): Node { return Page::Link(...$data); } //singular - defines the relationship between the current document and an external resource (style sheets or to add a favicon) (keyword link is used by php)
function script(mixed ...$data): Node { return Page::Script(...$data); }
function noscript(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //can be used in both <head> and <body>. When used inside <head>, could only contain <link>, <style>, and <meta> elements.

//main tags
function headr(mixed ...$data): Node { return Page::Tag('header', ...$data); } //represents a container for introductory content (keyword header is used by php)
function nav(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //defines a major navigation links or menu
function main(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //main content of the document
function footer(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //defines a footer for a document or section
function dialog(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //defines a dialog box or subwindow (popup dialogs and modals)

//blocks
function section(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //document section
function article(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //self-contained article
function div(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //division container
function p(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //paragraph of content
function pre(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //preformatted text
function blockquote(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //long quotation
function figure(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //self-contained content, like illustrations, diagrams, photos, etc.
function figcaption(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //<figcaption> element is FIRST or LAST child of the <figure> element

//headings
function h1(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); }
function h2(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); }
function h3(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); }
function h4(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); }
function h5(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); }
function h6(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); }

//breaks
function br(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //singular - single line break
function hr(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //singular - horizontal rule - defines a thematic break

//inlines
function data(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //machine-readable translation of a given content
function span(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //part of content
function code(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //text as computer code
function samp(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //sample output from a computer program
function strong(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //important text (bold)
function small(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //smaller text
function mark(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //marked/highlighted text
function cite(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //title of a work (italic)
function dfn(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //definition term
function del(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //deleted part
function ins(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //inserted part
function sub(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //subscript
function sup(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //superscript
function em(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //emphasized (italic)
function s(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //strikethrough (incorrect text)
function q(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //short quotation
function i(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //alternate text, technical term, a phrase from another language (italic)
function b(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //bold text without any extra importance (bold)
function a(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //anchor
function href(?string $href = null, mixed ...$data): object //a hyperlink
{
	return Page::Tag('a', ['href' => $href], ...$data);
}
function click(?string $onclick = null, mixed ...$data): object //a onclick
{
	return Page::Tag('a', ['href' => 'javascript:;', 'onclick' => $onclick], ...$data); //run only onclick javascript
}

//container
function template(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //container to hold hidden content when the page loads. can be rendered later with a JavaScript
function canvas(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //container for a script graphics
function svg(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //container for Scalable Vector Graphics

//list
function menu(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //unordered list (same as ul)
function ul(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //unordered list (same as menu)
function ol(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //ordered list
function li(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //list item
function dl(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //description list
function dt(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //term
function dd(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //description

//table
function table(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); }
function caption(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); }
function colgroup(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); }
function col(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //singular
function thead(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); }
function tbody(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); }
function tfoot(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); }
function tr(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); }
function th(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); }
function td(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); }

//form
function form(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); }
function fieldset(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); }
function legend(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); }
function label(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); }
function button(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); }
function select(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); }
function datalist(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //pre-defined options for an <input> element
function option(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //unisex (can be paired or singular (in datalist))
function optgroup(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); }
function textarea(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); }
function input(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //singular
function radio(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //singular

function meter(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //guage
function progress(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //completion progress of a task

//audio/video
function img(string|array $src = [], string|array $alt = [], mixed ...$data): object //singular - image
{
	if(is_string($src)) $src = array('src' => $src);
	if(is_string($alt)) $alt = array('alt' => $alt);
	return Page::Tag(__FUNCTION__, $src, $alt, ...$data);
}
function map(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //img usemap="#name"
function area(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //singular - defines an area inside an image map
function picture(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //image resources - contains one or more <source> tags and one <img> tag
function audio(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //embed sound content such as music or other audio streams
function video(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //embed video content such as a movie clip or other video streams
function source(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //singular - specify multiple media resources for media elements
function track(mixed ...$data): Node { return Page::Tag(__FUNCTION__, ...$data); } //singular - specifies text tracks for <audio> or <video> elements
