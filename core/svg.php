<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

final class SVG extends Element
{
	final public function __construct(mixed ...$attr)
	{
		parent::__construct(strtolower(__CLASS__), $attr);
	}

	//https://www.w3schools.com/graphics/svg_intro.asp

	//some of these functions require re-declaration here (text, name...)
	//for the rest, the declaration is done automatically using Element::__call and is not needed here

	final public function rect(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); } //singular
	final public function circle(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); } //singular
	final public function ellipse(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); } //singular
	final public function line(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); } //singular
	final public function polygon(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); } //singular
	final public function polyline(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); } //singular
	final public function image(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); } //singular

	final public function text(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); } //define a text
	final public function tspan(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); } //mark up parts of a text (just like the HTML <span> element)
	final public function textPath(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); } //render a text along the shape of a path

	final public function title(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); } //not rendered short-text description (tooltip)
	final public function desc(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); } //not rendered description

	final public function defs(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); } //store graphical Nodes that will be used at a later time
	final public function use(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); } //clone element

	final public function marker(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); } //create a marker for the start, mid, and end of a <line>, <path>, <polyline> or <polygon>

	final public function filter(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function feBlend(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function feColorMatrix(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function feComponentTransfer(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function feComposite(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function feConvolveMatrix(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function feDiffuseLighting(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function feDisplacementMap(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function feDistantLight(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function feDropShadow(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function feFlood(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function feFuncA(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function feFuncB(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function feFuncG(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function feFuncR(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function feGaussianBlur(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function feImage(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function feMerge(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function feMergeNode(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function feMorphology(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function feOffset(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function fePointLight(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function feSpecularLighting(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function feSpotLight(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function feTile(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function feTurbulence(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }

	final public function linearGradient(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function radialGradient(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function stop(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); } //singular (always a child of a <linearGradient> or <radialGradient> element)

	final public function pattern(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function clipPath(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }
	final public function mask(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); }

	//animation
	final public function set(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); } //singular
	final public function animate(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); } //singular
	final public function animateMotion(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); } //singular
	final public function animateTransform(mixed ...$data): Node { return $this->add(new Element(__FUNCTION__, ...$data)); } //singular
}
