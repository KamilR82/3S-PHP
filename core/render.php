<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

enum Render_Type: string
{
	case None = 'none';
	case HTML = 'html';
	case XML = 'xml';
}

enum Render_Mode: string
{
	case Inline = 'echoInline';
	case Pretty = 'echoPretty'; //default
	case Extra = 'echoExtra';
	case Unpack = 'echoUnpack';
}

if(!trait_exists('Template', false)) { trait Template {} } //abstract trait (workaround for: function trait_exists() cannot be used inside a class)

trait Render
{
	use Template; //implements user defined page template

	private static Render_Type $type = Render_Type::HTML;
	private static Render_Mode $mode = Render_Mode::Pretty;

	// Inline (no formatting)
	private static function echoInline(Node $node): void
	{
		echo (string)$node;
		if (!$node->void()) {
			foreach ($node as $child) self::{__FUNCTION__}($child); //recursion
			echo '</', $node->tag, '>';
		}
	}

	// Pretty (formatted with tabs)
	private static function echoPretty(Node $node, string $indent = '', bool &$prevText = false): void
	{
		$isText = $node instanceof Text;
		if(!$isText && !$prevText) echo PHP_EOL, $indent;
		$prevText = $isText;
		echo (string)$node;

		if (!$node->void()) {
			if(count($node)) { //has children?
				foreach ($node as $child) self::{__FUNCTION__}($child, $indent . "\t", $prevText); //recursion
				if(!$prevText) echo PHP_EOL, $indent; //for close tag
			}
			$prevText = false;
			echo '</', $node->tag, '>'; //close tag
		}
	}

	// Extra (no empty elements newline)
	private static function echoExtra(Node $node, string $indent = ''): void
	{
		echo PHP_EOL, $indent, (string)$node;

		if (!$node->void()) {
			if(count($node)) { //has children?
				foreach ($node as $child) self::{__FUNCTION__}($child, $indent . "\t"); //recursion
				echo PHP_EOL, $indent;
			}
			echo '</', $node->tag, '>';
		}
	}

	// Unpack (always newline)
	private static function echoUnpack(Node $node, string $indent = ''): void
	{
		echo PHP_EOL, $indent, (string)$node;

		if (!$node->void()) {
			foreach ($node as $child) self::{__FUNCTION__}($child, $indent . "\t"); //recursion
			echo PHP_EOL, $indent, '</', $node->tag, '>';
		}
	}

	// Set Renderer
	public static function Output(Render_Type $type = Render_Type::HTML, Render_Mode $mode = Render_Mode::Pretty): void
	{
		self::$type = $type;
		self::$mode = $mode;
	}

	// Render Page
	public static function Render(Node $node): void
	{
		if(method_exists(__CLASS__, 'Headers')) self::Headers();
		if(method_exists(__CLASS__, 'Finish')) self::Finish();

		switch (self::$type) {
			case Render_Type::XML:
				Response::Header('xml');
				echo '<?xml version="1.0" encoding="'.strtoupper(App::Env('APP_ENCODING')).'"?>';
				break;
			case Render_Type::HTML:
				Response::Header('html');
				echo '<!DOCTYPE html>'; //HTML5 declaration
				break;
			case Render_Type::None:
				return; //No output. The renderer is turned off.
			default:
				throw new \InvalidArgumentException('Unsupported Render_Type: ' . self::$type->name);
		};

		self::$time_end = App::Time();

		//render output
		echo PHP_EOL, '<!-- Created with '.constant('FRAMEWORK').' -->'; //about
		if(App::Env('APP_DEBUG')) echo PHP_EOL, '<!-- Debug mode is enabled! (Disabled debug mode shortens the execution time.) -->';

		$method = self::$mode->value; //get renderer function name
		if (method_exists(self::class, $method)) self::$method($node); //renderer function exists?
		else throw new \InvalidArgumentException('Unsupported Render_Mode: ' . self::$mode->name);

		//execution times
		echo PHP_EOL, sprintf('<!-- Loaded in %.04f seconds. (core modules) -->', self::$time_start);
		echo PHP_EOL, sprintf('<!-- Build in %.04f seconds. (user scripts) -->', self::$time_end);
		echo PHP_EOL, sprintf('<!-- Done in %.04f seconds. (render output) -->', App::Time());
		
		//files
		if(App::Env('APP_DEBUG') && DEVELOPER_MODE) {
			echo PHP_EOL, PHP_EOL, '<!-- DEVELOPER OUTPUT';
			echo PHP_EOL, 'Files used:';
			echo PHP_EOL, "\t", implode(PHP_EOL . "\t", get_included_files());
			echo PHP_EOL, 'Page workflow:';
			echo PHP_EOL, "\t", implode(PHP_EOL . "\t", Page::Workflow());
			echo PHP_EOL, '-->';
		}
	}
}
