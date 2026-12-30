/**
 * This file is part of the esoBB project, a derivative of esoTalk.
 * It has been modified by several contributors.  (contact@geteso.org)
 * Copyright (C) 2023 esoTalk, esoBB.  <https://geteso.org>
 * 
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 * 
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 * 
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * eso's JavaScript: contains global functions, Animation class, Messages
 * system, Ajax system, Poller class, Conversation JavaScript, Search
 * JavaScript, 'Join this forum' JavaScript, and 'My settings' JavaScript.
 */

// document.getElementById shortcut.
function getById(id) {
	return document.getElementById(id) || null;
};

// Get elements by their class name.
function getElementsByClassName(parent, className) {
	var found = [];
	var elements = parent.getElementsByTagName("*");
	for (var i = 0; i < elements.length; i++) {
		var classes = elements[i].className.split(" ");
		for (var j in classes) if (classes[j] == className) found.push(elements[i]);
	}
	return found;
};

// Determine whether an object is an array or not.
function isArray(array) {
  return Object.prototype.toString.call(array) === "[object Array]";
};

// Functions to get the scrollTop, scrollHeight/Width, and clientHeight/Width.
function getScrollTop() {
	if (typeof window.pageYOffset == "number") return window.pageYOffset;
	else if (typeof document.documentElement.scrollTop == "number") return document.documentElement.scrollTop;
	else if (typeof document.body.scrollTop == "number") return document.body.scrollTop;
	return 0;
};
function getScrollDimensions() {
	if (typeof document.documentElement.scrollHeight == "number") return [document.documentElement.scrollWidth, document.documentElement.scrollHeight];
	else if (typeof document.body.scrollHeight == "number") return [document.body.scrollWidth, document.body.scrollHeight];
	return [0, 0];
};
function getClientDimensions() {
	if (typeof window.innerHeight == "number") return [window.innerWidth, window.innerHeight];
	else if (typeof document.documentElement.clientHeight == "number") return [document.documentElement.clientWidth, document.documentElement.clientHeight];
	return [0, 0];
};

// Get the offsetTop of an element that is embedded in relatively positioned elements.
function getOffsetTop(obj) {
	var top = 0;
	if (obj.offsetParent) {
		do {top += obj.offsetTop}
		while (obj = obj.offsetParent);
	}
	return top;
};


/*
Easing Equations v1.5
May 1, 2003
(c) 2003 Robert Penner, all rights reserved. 
This work is subject to the terms in http://www.robertpenner.com/easing_terms_of_use.html.  
*/
Math.easeOutQuart = function (t, b, c, d) {
	return -c * ((t=t/d-1)*t*t*t - 1) + b;
};


// Animation class: enables quick and easy animations. Example usage:
// (new Animation(function(height) {element.height = height + "px";}, {begin: 0, end: 100})).start();
var Animation = function(callback, parameters) {
	parameters = parameters || {};
	this.callback = callback;
	this.timeout = null;
	this.begin = parameters.begin || 0;
	this.end = parameters.end || 0;
	this.duration = parameters.duration || 20;
	this.easing = parameters.easing || Math.easeOutQuart;
	this.frame = 0;
	this.stopped = true;	
};

// Stop the animation.
Animation.prototype.stop = function() {
	clearTimeout(this.timeout);
	this.stopped = true;
};

// Start the animation.
Animation.prototype.start = function() {
	if (!this.stopped) return;
	
	// If the user has disabled animations, skip straight to the final frame.
	if (typeof eso != "undefined" && eso.disableAnimation) this.finalize();
	
	// Otherwise, proceed to the first frame of animation.
	else {
		this.stopped = false;
		this.nextFrame();
	}
};

// Apply the next frame in the animation.
Animation.prototype.nextFrame = function() {
	var animation = this;
	
	// If the begin and end parameters are arrays, progress each of the elements individually.
	if (isArray(this.begin) && isArray(this.end)) {
		this.frame++;
		var result = [];
		for (var i in this.begin) result.push(this.easing(this.frame, this.begin[i], this.end[i] - this.begin[i], this.duration));
	}
	// Otherwise, progress the value normally. 
	else var result = this.easing(this.frame++, this.begin, this.end - this.begin, this.duration);
	
	// Call the animation callback with the new value(s).
	this.callback(result);
	
	// Set a timeout for the next frame, or finalize the animation if finished.
	if (this.frame <= this.duration) this.timeout = setTimeout(function(){animation.nextFrame();}, 10);
	else this.finalize();
};

// Finalize the animation; call the animation callback with the final value.
Animation.prototype.finalize = function() {
	this.stopped = true;
	this.callback(this.end, true);
};


// Show/hide an element. An animation can be applied using options = {animation: type}.
function toggle(element, options) {
	if (typeof element.showing == "undefined") element.showing = element.style.display != "none";
	element.showing ? hide(element, options) : show(element, options);
};
function show(element, options) {
	element.style.display = "";
	element.showing = true;
	animate(element, options);
};
function hide(element, options) {
	element.style.display = "none";
	element.showing = false;
	animate(element, options);
};
function setShowHide(link, showing) {
	link.className = showing ? "hideLink" : "showLink";
	link.title = eso.language[showing ? "hide" : "show"];
};

// Wrap a new div around an element with overflow:hidden, so we can change the height of the element for animations.
function createOverflowDiv(element) {
	if (!element) return false;
	
	// If there's already an overflow div, use that.
	if (element.parentNode.className.indexOf("overflowDiv") != -1) return element.parentNode;
	
	// Otherwise, create one, insert it before the post, and move the post inside it.
	overflowDiv = document.createElement("div");
	overflowDiv.style.overflow = "hidden";
	overflowDiv.className = "overflowDiv";
	element.parentNode.insertBefore(overflowDiv, element);
	overflowDiv.appendChild(element);
	return overflowDiv;
};

// Animate the showing/hiding of an element.
function animate(element, options) {
	if (!options) return;
	switch (options.animation) {
		case "verticalSlide":
					
			// Create an overflow div to perform the animation on. Set some default attributes.
			var overflowDiv = createOverflowDiv(element);
			if (!overflowDiv.style.display) overflowDiv.style.display = element.showing ? "none" : "block";
			if (!overflowDiv.style.opacity) overflowDiv.style.opacity = element.showing ? 0 : 1;
			
			// Get the starting height and opacity of the overflow div.
			element.style.display = "";
			var initHeight = overflowDiv.offsetHeight;
			var initOpacity = parseFloat(overflowDiv.style.opacity);
			
			// Now show the overflow div and get the final height from it.
			overflowDiv.style.display = "block";
			overflowDiv.style.overflow = "hidden";
			var finalHeight = overflowDiv.offsetHeight;
						
			// Set up the animation on the overflow div.
			if (overflowDiv.animation) overflowDiv.animation.stop();
			overflowDiv.animation = new Animation(function(values, final) {
				overflowDiv.style.height = Math.round(values[0]) + "px";
				overflowDiv.style.opacity = values[1];
				
				// If this is the final frame, let the height be automatic and hide the overflow div if necessary.
				if (final) {
					overflowDiv.style.height = "";
					if (!element.showing) overflowDiv.style.display = "none";
				}
			}, {begin: [initHeight, initOpacity], end: [element.showing ? finalHeight : 0, element.showing ? 1 : 0]});
			overflowDiv.animation.start();
			break;
			
		case "collapse":
			if (element.animation) element.animation.stop();
			var fade = options.fade !== false;
			var sizes = ["height", "paddingTop", "paddingBottom", "marginTop", "marginBottom"];

			// Measure the element as it is when it's showing.
			element.style.display = "";
			for (var i = 0; i < sizes.length; i++) element.style[sizes[i]] = "";
			var computed = window.getComputedStyle ? window.getComputedStyle(element, null) : element.currentStyle;
			var full = [element.clientHeight - (parseFloat(computed.paddingTop) || 0) - (parseFloat(computed.paddingBottom) || 0)];
			for (var i = 1; i < sizes.length; i++) full.push(parseFloat(computed[sizes[i]]) || 0);
			full.push(1);
			var none = [0, 0, 0, 0, 0, 0];

			element.style.overflow = "hidden";
			element.animation = new Animation(function(values, final) {
				for (var i = 0; i < sizes.length; i++) element.style[sizes[i]] = final ? "" : values[i] + "px";
				if (fade) element.style.opacity = final ? "" : values[sizes.length];
				if (final) {
					element.style.overflow = "";
					if (!element.showing) element.style.display = "none";
					if (options.done) options.done();
				}
			}, {begin: element.showing ? none : full, end: element.showing ? full : none});
			element.animation.start();
			break;

		case "fade":
			element.style.display = "";
			var initOpacity = parseFloat(element.style.opacity);
			if (isNaN(initOpacity)) initOpacity = element.showing ? 0 : 1;
			if (element.animation) element.animation.stop();
			element.animation = new Animation(function(opacity, final) {
				element.style.opacity = opacity;
				element.style.filter = "alpha(opacity=" + Math.round(opacity * 100) + ")";
				if (final && !element.showing) element.style.display = "none";
			}, {begin: initOpacity, end: element.showing ? 1 : 0});
			element.animation.start();
	}
}

// Animate a scroll.
var scrollAnimation;
function animateScroll(scrollDest) {
	if (scrollAnimation) scrollAnimation.stop();
	(scrollAnimation = new Animation(function(top) {window.scroll(0, top);}, {begin: getScrollTop(), end: scrollDest})).start();
}

// Make an input a placeholder (grey text that disappears when you click on it.)
function makePlaceholder(element, text) {
	element.onfocus = function() {
		if (element.placeholderFlag) {
			element.value = "";
			element.placeholderFlag = false;
			element.className = element.className.replace("placeholder", "");
		}
	};
	element.onblur = function() {
		if (element.value == "") {
			element.placeholderFlag = true;
			element.value = text;
			if (element.className.indexOf("placeholder") < 0) element.className += " placeholder";
		}
	};
	element.value = "";
	element.onblur();
};

// Disable a button (add the [big]disabled class.)
function disable(button) {
	if (button.className.indexOf("big") != -1 && button.className.indexOf("bigDisabled") == -1) button.className += " bigDisabled";
	else if (button.className.indexOf("button") != -1 && button.className.indexOf("buttonDisabled") == -1) button.className += " buttonDisabled";
	else if (button.className.indexOf("disabled") == -1) button.className += " disabled";
	if (button.getElementsByTagName("input")[0]) button.getElementsByTagName("input")[0].disabled = "true";
	else button.disabled = "true";
};

// Enable a button (remove the [big]disabled class.)
function enable(button) {
	button.className = button.className.replace(/(buttonD|bigD|d)isabled/g, "");
	if (button.getElementsByTagName("input")[0]) button.getElementsByTagName("input")[0].disabled = "";
	else button.disabled = "";
};

function copyText(text) {
	Dropdown.closeAll();
	if (typeof text == "function") {
		if (navigator.clipboard && navigator.clipboard.write && window.ClipboardItem && window.isSecureContext) {
			var fetched, promise = new Promise(function(resolve) {
				text(function(result) {fetched = result; resolve(new Blob([result], {type: "text/plain"}));});
			});
			navigator.clipboard.write([new ClipboardItem({"text/plain": promise})]).then(showCopied, function() {promise.then(function() {copyText(fetched);});});
		}
		else text(copyText);
		return false;
	}
	var fallback = function() {
		var area = document.createElement("textarea"), copied = false;
		area.value = text;
		document.body.appendChild(area);
		area.select();
		try {copied = document.execCommand("copy");} catch (e) {}
		document.body.removeChild(area);
		if (copied) showCopied();
	};
	if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).then(showCopied, fallback);
	else fallback();
	return false;
};

function showCopied() {
	var copied = getById("copied");
	if (!copied) {
		copied = document.createElement("div");
		copied.id = "copied";
		copied.className = "info";
		copied.style.display = "none";
		copied.innerHTML = eso.language["Copied"];
		document.body.appendChild(copied);
	}
	clearTimeout(copied.timeout);
	show(copied, {animation: "fade"});
	copied.timeout = setTimeout(function() {hide(copied, {animation: "fade"});}, 1500);
};

// Dropdowns: stack controls under a single toggle.  Used by control rows (e.g. post/member controls) via $eso->htmlControls().
var Dropdown = {

// Find the .dropdown an element sits inside.
wrapper: function(element) {
	while (element && element != document) {
		if ((" " + (element.className || "") + " ").indexOf(" dropdown ") != -1) return element;
		element = element.parentNode;
	}
	return null;
},

// Find the menu belonging to a .dropdown wrapper.
menu: function(wrapper) {
	var children = wrapper.childNodes;
	for (var i = 0; i < children.length; i++)
		if (children[i].className && (" " + children[i].className + " ").indexOf(" dropdownMenu ") != -1) return children[i];
	return null;
},

hasClass: function(element, name) {
	return (" " + (element.className || "") + " ").indexOf(" " + name + " ") != -1;
},

setClass: function(element, name, on) {
	element.className = element.className.replace(new RegExp("\\s*\\b" + name + "\\b", "g"), "");
	if (on) element.className += " " + name;
},

// Returns true if $node is child to $ancestor.
contains: function(ancestor, node) {
	while (node) { if (node === ancestor) return true; node = node.parentNode; }
	return false;
},

// Used to identify the parent menu of a sub-dropdown, otherwise returns null.
parentMenu: function(wrapper) {
	var element = wrapper.parentNode;
	while (element && element.nodeType == 1) {
		if (this.hasClass(element, "dropdownMenu")) return element;
		element = element.parentNode;
	}
	return null;
},

style: function(element, property) {
	if (window.getComputedStyle) return window.getComputedStyle(element, null)[property];
	return element.currentStyle ? element.currentStyle[property] : "";
},

// Find the box a menu would be clipped by (nearest non-overflow ancestor).
clipper: function(element) {
	while (element && element.nodeType == 1 && element != document.documentElement) {
		if (this.style(element, "overflowY") != "visible") return element;
		element = element.parentNode;
	}
	return null;
},

// Open this dropdown menu and close any others.
toggle: function(link) {
	var wrapper = this.wrapper(link), menu = wrapper ? this.menu(wrapper) : null;
	if (!menu) return true;
	var wasOpen = this.hasClass(wrapper, "open");

	// If it is a sub-dropdown, prevent the ancestor menu from being closed.
	var parentMenu = this.parentMenu(wrapper);
	var keep = wasOpen ? (parentMenu ? this.wrapper(parentMenu) : null) : wrapper;

	this.closeAll(true, keep);
	if (!wasOpen) {
		wrapper.className += " open";
		this.settle(menu);
		this.place(wrapper, menu, link);
		this.animate(menu, true);
	}
	return false;
},

// Show a dropdown menu.
place: function(wrapper, menu, link) {
	var t = link.getBoundingClientRect();
	var clipper = this.clipper(link);
	var row = clipper ? clipper.getBoundingClientRect() : t;

	menu.style.left = "0px";
	menu.style.top = "0px";
	var box = menu.getBoundingClientRect();
	var w = box.width, h = box.height;
	var vw = document.documentElement.clientWidth, vh = document.documentElement.clientHeight;

	var alignRight = this.style(menu, "textAlign") == "right";
	var parentMenu = this.parentMenu(wrapper);
	var left, top;

	// Sub-dropdown menu opening to the left/right.
	if (parentMenu) {
		var parent = parentMenu.getBoundingClientRect();
		var fitsLeft = parent.left - w >= 0, fitsRight = parent.right + w <= vw;
		var flyLeft = alignRight ? (fitsLeft || !fitsRight) : (!fitsRight && fitsLeft);
		if (!fitsLeft && !fitsRight) flyLeft = parent.left > vw - parent.right;

		this.setClass(wrapper, "flyLeft", flyLeft);
		this.setClass(wrapper, "flyRight", !flyLeft);
		this.setClass(this.wrapper(parentMenu), "turned", this.hasClass(this.wrapper(parentMenu), flyLeft ? "flyRight" : "flyLeft"));
		box = menu.getBoundingClientRect();
		w = box.width; h = box.height;
		parent = parentMenu.getBoundingClientRect();

		left = flyLeft ? parent.left - w : parent.right;
		top = t.top;
		if (top + h > vh) top = vh - h;
	}

	// A menu in a control row hangs off the bottom edge of that row.
	else {
		left = alignRight ? t.right - w : t.left;
		if (alignRight && left + w < this.width(wrapper)) left = t.left;
		var bottom = row.bottom, above = row.top;
		if (clipper) {
			var gap = parseFloat(this.style(clipper, "paddingTop")) || 0;
			if (t.top - row.top > gap + t.height / 2) above = t.top - gap;
			gap = parseFloat(this.style(clipper, "paddingBottom")) || 0;
			if (row.bottom - t.bottom > gap + t.height / 2) bottom = t.bottom + gap;
			else bottom -= Math.max(0, (parseFloat(this.style(menu, "borderTopWidth")) || 0) - (parseFloat(this.style(clipper.parentNode, "borderBottomWidth")) || 0));
		}
		top = (bottom + h > vh && above - h >= 0) ? above - h : bottom;
	}

	box = menu.getBoundingClientRect();
	menu.style.left = Math.max(0, Math.min(left, vw - w)) - box.left + (parseFloat(this.style(menu, "marginLeft")) || 0) + "px";
	menu.style.top = Math.max(0, top) - box.top + (parseFloat(this.style(menu, "marginTop")) || 0) + "px";
},

width: function(wrapper) {
	var open = this.hasClass(wrapper, "open"), menu = this.menu(wrapper), inner = 0;
	if (!open) wrapper.className += " open";
	for (var i = 0; i < menu.children.length; i++)
		if (this.hasClass(menu.children[i], "dropdown")) inner = Math.max(inner, this.width(menu.children[i]));
	var width = menu.offsetWidth + inner;
	if (!open) this.setClass(wrapper, "open", false);
	return width;
},

resized: function() {
	var width = document.documentElement.clientWidth;
	if (width == this.pageWidth) return;
	this.pageWidth = width;
	Bar.fit();
	var wrappers = getElementsByClassName(document, "dropdown");
	for (var i = 0; i < wrappers.length; i++) {
		if (!this.hasClass(wrappers[i], "open")) continue;
		var link = getElementsByClassName(wrappers[i], "dropdownToggle")[0], menu = this.menu(wrappers[i]);
		if (!link.getClientRects().length) this.setClass(wrappers[i], "open", false);
		else { this.settle(menu); this.place(wrappers[i], menu, link); }
	}
},

// Cancel the ongoing animation of a menu (so its size can be measured).
settle: function(menu) {
	if (menu.animation) menu.animation.stop();
	menu.style.height = "";
	menu.style.opacity = "";
	menu.style.overflow = "";
},

// Slide open/close animation for menus.
animate: function(menu, opening, whenDone) {
	this.settle(menu);
	var height = menu.offsetHeight;
	menu.style.overflow = "hidden";
	if (opening) { menu.style.height = "0px"; menu.style.opacity = 0; }

	menu.animation = new Animation(function(values, final) {
		if (final) {
			// Hide the menu before the height is returned (to prevent flickering).
			if (whenDone) whenDone();
			menu.style.height = "";
			menu.style.opacity = "";
			menu.style.overflow = "";
		} else {
			menu.style.height = values[0] + "px";
			menu.style.opacity = values[1];
		}
	}, {begin: opening ? [0, 0] : [height, 1], end: opening ? [height, 1] : [0, 0], duration: 10});
	menu.animation.start();
},

// Close every open dropdown menu.
closeAll: function(animated, keep) {
	var wrappers = getElementsByClassName(document, "dropdown");
	for (var i = 0; i < wrappers.length; i++) {
		if (!this.hasClass(wrappers[i], "open")) continue;
		if (keep && this.contains(wrappers[i], keep)) continue;
		var wrapper = wrappers[i], menu = this.menu(wrapper);
		var shut = function(w) { return function() { w.className = w.className.replace(/\s*\bopen\b/g, ""); }; }(wrapper);
		if (animated && menu) this.animate(menu, false, shut);
		else {
			if (menu) this.settle(menu);
			shut();
		}
	}
},

// Close on Esc or a click outside the menu, and on scroll or resize (prevents fixed menu drifting away).
init: function() {
	var outside = function(e) {
		e = e || window.event;
		if (!Dropdown.wrapper(e.target || e.srcElement)) Dropdown.closeAll(true);
	};
	var escape = function(e) { e = e || window.event; if (e.keyCode == 27) Dropdown.closeAll(true); };
	var resized = function() { Dropdown.resized(); };
	this.pageWidth = document.documentElement.clientWidth;
	if (document.addEventListener) {
		document.addEventListener("click", outside, false);
		document.addEventListener("keydown", escape, false);
		window.addEventListener("resize", resized, false);
		window.addEventListener("load", resized, false);
	} else if (document.attachEvent) {
		document.attachEvent("onclick", outside);
		document.attachEvent("onkeydown", escape);
		window.attachEvent("onresize", resized);
		window.attachEvent("onload", resized);
	}
}

};
Dropdown.init();

// The navigation bar.
var Bar = {

moved: [],

// Get the width of a list item, with its margins.
width: function(item) {
	return item.offsetWidth ? item.getBoundingClientRect().width + parseFloat(Dropdown.style(item, "marginLeft")) + parseFloat(Dropdown.style(item, "marginRight")) : 0;
},

fit: function() {
	var bar = getById("bar"), more = getById("barMore");
	if (!more) return;
	var menu = Dropdown.menu(more.firstChild), left = getElementsByClassName(bar, "fl")[0], right = getElementsByClassName(bar, "fr")[0];
	for (var i = 0; i < this.moved.length; i++) {
		this.moved[i].item.appendChild(this.moved[i].content);
		this.align(this.moved[i].item, this.moved[i].item.parentNode == right);
	}
	this.moved = [];
	menu.innerHTML = "";
	more.style.display = "none";
	Dropdown.setClass(bar, "noUser", false);

	var margins = parseFloat(Dropdown.style(bar, "paddingLeft")) + parseFloat(Dropdown.style(bar, "paddingRight")), room = bar.clientWidth - margins;
	if (margins < 50) room = Math.min(room, 521 - window.innerWidth + bar.clientWidth);
	var used = 0, items = left.children, others = right ? right.children : [];
	for (var i = 0; i < items.length; i++) used += this.width(items[i]);
	var usedRight = 0;
	for (var i = 0; i < others.length; i++) usedRight += this.width(others[i]);
	if (used + (usedRight ? usedRight + 10 : 0) <= room) return;

	more.style.display = "";
	used += this.width(more.parentNode);
	for (var i = 0; i < others.length; i++) this.move(others[i], menu, null);
	var first = menu.firstChild;
	for (var i = items.length - 1; i > 0 && used > room; i--) {
		var content = items[i].firstChild;
		if (content.id == "profile") {
			used -= this.width(items[0]);
			Dropdown.setClass(bar, "noUser", true);
			used += this.width(items[i]);
			if (used <= room) break;
		}
		if (content == more || content.id == "logout" || !this.width(items[i])) continue;
		used -= this.width(items[i]);
		this.move(items[i], menu, menu.firstChild);
	}
	if (!menu.firstChild) more.style.display = "none";
	if (first && first != menu.firstChild) {
		var divider = document.createElement("span");
		divider.className = "divider";
		menu.insertBefore(divider, first);
	}

	// Open the menus towards the side with more room.
	var box = more.firstChild.firstChild.getBoundingClientRect();
	this.align(more, box.left > document.documentElement.clientWidth - box.right);
},

// Set which way the dropdowns in an element open.
align: function(element, right) {
	var dropdowns = getElementsByClassName(element, "dropdown");
	for (var i = 0; i < dropdowns.length; i++) Dropdown.setClass(dropdowns[i], "alignRight", right);
},

// Move a list item's content into the menu.
move: function(item, menu, before) {
	if (!item.firstChild) return;
	this.moved.push({item: item, content: item.firstChild});
	menu.insertBefore(item.firstChild, before);
}

};

// Show the login form (we're really just scrolling up to it.)
function showLogin() {
	if (!getById("loginName")) window.location = window.location;
	var top = getScrollTop();
	getById("loginName").focus();
	window.scroll(0, top);
	animateScroll(0);
}

// Toggle the state of a star.
function toggleStar(conversationId, star) {
	Ajax.request({
		"url": eso.baseURL + "ajax.php",
		"post": "action=star&conversationId=" + conversationId
	});
	star.className = star.className == "star0" ? "star1" : "star0";
	star.getElementsByTagName("span")[0].innerHTML = eso.language[star.className == "star1" ? "Starred" : "Unstarred"];
	// Update conversation row className if it exists (only present in search results view, not conversation view)
	var conversationRow = getById("c" + conversationId);
	if (conversationRow) {
		color = conversationRow.classList[0];
		color = color.startsWith("c") ? color : "";
		conversationRow.className = star.className == "star1" ? (color ? color + " starred" : "starred") : color;
	}
};

// Work out the relative difference between the current time and a given timestamp.
// Returns a human-friendly string, ex. '1 hour ago'.
function relativeTime(then)
{	
	// If there is no "then", we can only assume that whatever it is never happened.
	if (!then) return eso.language["Never"];
	
	// Work out how many seconds it has been since then.
	var ago = eso.time - then;
	
	// If then happened less than 1 second ago (or is yet to happen,) say "Just now".
	if (ago < 1) return eso.language["Just now"];

	// 31536000 seconds = 1 year
	if (ago >= 31536000) {
		var years = Math.floor(ago / 31536000);
		return eso.language[(years == 1 ? "year" : "years") + " ago"].replace("%d", years);
	}
	// 2626560 seconds = 1 month
	else if (ago >= 2626560) {
		var months = Math.floor(ago / 2626560);
		return eso.language[(months == 1 ? "month" : "months") + " ago"].replace("%d", months);
	}
	// 604800 seconds = 1 week
	else if (ago >= 604800) {
		var weeks = Math.floor(ago / 604800);
		return eso.language[(weeks == 1 ? "week" : "weeks") + " ago"].replace("%d", weeks);
	}
	// 86400 seconds = 1 day
	else if (ago >= 86400) {
		var days = Math.floor(ago / 86400);
		return eso.language[(days == 1 ? "day" : "days") + " ago"].replace("%d", days);
	}
	// 3600 seconds = 1 hour
	else if (ago >= 3600) {
		var hours = Math.floor(ago / 3600);
		return eso.language[(hours == 1 ? "hour" : "hours") + " ago"].replace("%d", hours);
	}
	// 60 seconds = 1 minute
	else if (ago >= 60) {
		var minutes = Math.floor(ago / 60);
		return eso.language[(minutes == 1 ? "minute" : "minutes") + " ago"].replace("%d", minutes);
	}
	// 1 second = 1 second. Duh.
	else if (ago >= 1) {
		var seconds = Math.floor(ago / 1);
		return eso.language[(seconds == 1 ? "second" : "seconds") + " ago"].replace("%d", seconds);
	}
}


// Messages system.
var Messages = {

container: null,
messages: {},
onShow: {}, // Functions to run when a message is shown, by message key.
onHide: {}, // Functions to run when a message is hidden (however that happens), by message key.
onClose: {}, // Functions to run when a message is closed with its "x" link, by message key.

// Initialize: set up the messages container.
init: function() {
	this.container = getById("messages");
	this.container.innerHTML = "";
	// Vegeta, what does the scouter say about his power level?
	this.container.style.display = "";
	this.container.style.position = "fixed";
	this.container.style.top = "0";
	this.container.style.width = "100%";
	this.container.style.zIndex = /*IT'S OVER*/"9000";/*!!!!!*/
	
	// If we're using IE6, we need to emulate position:fixed. What fun.
	if (isIE6) {
		this.container.style.position = "absolute";
		this.container.runtimeStyle.setExpression("top", "eval(document.documentElement.scrollTop)");
		// The fixed element will flicker when the page is scrolled. Fix this by applying a "background image" to the
		// body. Thanks http://ie7-js.googlecode.com/svn/trunk/src/ie7-fixed.js!
		document.body.runtimeStyle.backgroundRepeat = "no-repeat";
		document.body.runtimeStyle.backgroundImage = "url(iTrickedYouIE.gif)";
		document.body.runtimeStyle.backgroundAttachment = "fixed";
	}
},

// Show a message in the message container.
showMessage: function(key, type, text, disappear, hideX) {
	
	// If this message is not already in the messages array, create an entry for it.
	if (!this.messages[key]) {
		this.messages[key] = {div: document.createElement("div")};
		this.container.appendChild(this.messages[key].div);
	}
	
	// Update the message details.
	this.messages[key].div.className = "msg " + type;
	this.messages[key].div.innerHTML = (!hideX ? "<a href='javascript:Messages.close(\"" + key + "\")' class='close'>x</a>" : "") + text;
	this.messages[key].type = type;
	this.messages[key].text = text;
	clearTimeout(this.messages[key].timeout);
	
	// Set a timeout if this message is supposed to automatically disappear.
	if (disappear) this.messages[key].timeout = setTimeout(function(){Messages.hideMessage(key);}, eso.messageDisplayTime * 1000);
	this.messages[key].div.style.top = -this.messages[key].div.offsetHeight + "px";
	
	// Animate the message.
	this.animateMessage(key, "show");
	if (this.onShow[key]) this.onShow[key]();
},

// Hide a specific message.
hideMessage: function(key) {
	if (!this.messages[key]) return false;
	if (this.onHide[key]) this.onHide[key]();
	this.animateMessage(key, "hide");
},

close: function(key) {
	this.hideMessage(key);
	if (this.onClose[key]) this.onClose[key]();
},

// Animate an individual message. type can be "show" or "hide".
animateMessage: function(key, type) {
	if (this.messages[key].animation) this.messages[key].animation.stop();
	var inside = this.messages[key].div;
	var outside = createOverflowDiv(inside);
	var container = this.container;
	inside.style.position = "relative";
	switch (type) {
		case "show":
			this.messages[key].animation = new Animation(function(top, final) {
				inside.style.top = top + "px";
				outside.style.height = inside.offsetHeight + top + "px";
				document.body.style.paddingTop = container.offsetHeight + "px";
				if (final) outside.style.height = inside.style.top = "";
			}, {begin: parseFloat(inside.style.top), end: 0, duration: 10});
			break;
			
		case "hide":
			this.messages[key].animation = new Animation(function(top, final) {
				inside.style.top = top + "px";
				outside.style.height = inside.offsetHeight + top + "px";
				document.body.style.paddingTop = container.offsetHeight + "px";
				if (final) {
					outside.parentNode.removeChild(outside);
					clearTimeout(Messages.messages[key].timeout);
					delete Messages.messages[key];
				}
			}, {begin: 0, end: -inside.offsetHeight, duration: 10});
			break;
			
		default: return false;
	}
	this.messages[key].animation.start();
},

// Hide all messages.
clearMessages: function() {
	for (var i in this.messages) this.hideMessage(i);
},

showShadow: function(id) {
	if (getById(id)) return getById(id);
	var div = document.createElement("div");
	div.id = id;
	div.style.background = "#000";
	div.style.opacity = "0.75";
	div.style.position = "fixed";
	div.style.top = div.style.right = div.style.bottom = div.style.left = "0px";
	div.style.zIndex = "8999";
	document.body.appendChild(div);

	// If we're using IE6, we need to emulate position:fixed (which also means giving the shadow a size.)
	if (isIE6) {
		var d = getClientDimensions();
		div.style.width = d[0] + "px";
		div.style.height = d[1] + "px";
		div.style.position = "absolute";
		div.runtimeStyle.setExpression("top", "eval(document.documentElement.scrollTop)");
		// The fixed element will flicker when the page is scrolled. Fix this by applying a "background image" to the
		// body. Thanks http://ie7-js.googlecode.com/svn/trunk/src/ie7-fixed.js!
		document.body.runtimeStyle.backgroundRepeat = "no-repeat";
		document.body.runtimeStyle.backgroundImage = "url(x.gif)";
		document.body.runtimeStyle.backgroundAttachment = "fixed";
		div.style.filter = "alpha(opacity=75)";
	}
	return div;
},

hideShadow: function(id) {
	if (getById(id)) document.body.removeChild(getById(id));
}

};



// Ajax system.
var Ajax = {

activeRequests: 0, // Number of currently running requests.
beenLoggedOut: false, // Has the user been logged out since we loaded the page? If so, disable ajax until it's resolved.
disconnected: false, // If we've been disconnected from the server...
disconnectedRequest: false, // The request to repeat after being disconnected from the server.
lastResponse: 0, // When (in milliseconds) we last got a response from the server.
maxSimultaneousRequests: 3, // Maximum number of ajax requests going at the same time.
queue: [], // A queue of requests waiting to be started or waiting to finish.

// Add a request to the request queue.
request: function(request) {
	if (!request || this.beenLoggedOut) return false;
	if (!request.success) request.success = function() {};
	this.queue.push(request);
	this.doNextRequest();
},

// Do the next request in the queue.
// Because we are doing simultaneous requests, requests must wait for their predecessors to finish before they can fire
// their success event. This function fires the first request in the queue's success event if it is completed, and then
// starts as many requests as it can.
doNextRequest: function() {
	if (!this.queue.length) return;
	while (this.queue.length && this.queue[0].completed) {
		this.queue.shift().success();
		if (Ajax.activeRequests < 1) hide(getById("loading"), {animation: "fade"});
	}
	for (var i in this.queue) {
		if (this.activeRequests >= this.maxSimultaneousRequests) break;
		if (!this.queue[i].http || this.queue[i].repeat) this.doRequest(this.queue[i]);
	}
},

// Start a request.
doRequest: function(request) {
	this.activeRequests++;
	request.repeat = false;
	request.http = window.ActiveXObject ? new ActiveXObject("Microsoft.XMLHTTP") : new XMLHttpRequest();
	// Open a connection.
	request.http.open("POST", request.url, true);
	var isForm = window.FormData && request.post instanceof FormData;
	if (!isForm) request.http.setRequestHeader("Content-Type", "application/x-www-form-urlencoded");
	
	// If the request has a timeout (in seconds), give up on it after that long.  It will be treated like a lost connection.
	if (request.timeout && "timeout" in request.http) request.http.timeout = request.timeout * 1000;
	
	// If another ajax request isn't already loading, change the window onbeforeunload.
	// Add an onbeforeunload to prevent the user from quitting during a request, but only if it's not a background
	// request.
	if (!this.loading && !request.background && typeof window._onbeforeunload == "undefined") {
		window._onbeforeunload = window.onbeforeunload;
		window.onbeforeunload = function onbeforeunload() {return eso.language["ajaxRequestPending"];};
	}
	
	// Set the onreadystatechange function to check for errors, messages, and then run the request's success function.
	request.http.onreadystatechange = function() {
		
		// (readyState 4 = completed loading)
		if (request.http.readyState == 4) {
		
			// We're not loading anymore. If there's an element with the id "loading", hide it.
			Ajax.activeRequests--;
			if (Ajax.activeRequests < 1) {
				Ajax.loading = false;
				if (!request.background) {
					if (getById("loading")) hide(getById("loading"), {animation: "fade"});
					window.onbeforeunload = window._onbeforeunload || null;
					if (window._onbeforeunload) window._onbeforeunload = undefined;
				}
			}
			
			// Check the status code to see if the request went OK (200). If we had problems, alert the user.
			if (request.http.status == 0) {
				if (request.quiet) {Ajax.drop(request); return;}
				setTimeout(function() {Ajax.disconnect(request);}, 1000);
				return;
			}
			// Something other than 200 - disconnect the ajax system.
			if (request.http.status != 200) {
				if (request.quiet) Ajax.drop(request);
				else Ajax.disconnect(request);
				return false;
			}
			// If the ajax system is disconnected but this request was successful, reconnect.
			else if (Ajax.disconnected && !request.background && (!Ajax.disconnectedRequest || Ajax.disconnectedRequest.background)) {
				Ajax.disconnected = false;
				Ajax.disconnectedRequest = false;
				Messages.clearMessages();
			}
			
			// Make the result into a nice JSON array. If there's a syntax error, disconnect the ajax system.
			try {request.json = JSON.parse(request.http.responseText);}
			catch (e) {
				if (request.quiet) Ajax.drop(request);
				else Ajax.disconnect(request);
				return false;
			}
			Ajax.lastResponse = new Date().getTime();
			request.result = request.json.result;
			request.messages = request.json.messages;
			Ajax.beenLoggedOut = false;
						
			// Did we get any messages? Show them via the messages system.
			for (var i in request.messages) {
				Messages.showMessage(i, request.messages[i][0], request.messages[i][1], request.messages[i][2], i == "beenLoggedOut" ? true : false);
				// If the message is "beenLoggedOut" (ie. user has been logged out), we'll have to deal with it later.
				if (i == "beenLoggedOut") Ajax.beenLoggedOut = true;
			}
		
			// Set the request's messages variable to false if there were no messages.
			if (request.messages.length < 1) request.messages = false;
			
			// Has the token changed? If so, update all hidden token inputs/links on the page.
			if (request.json.token) {
				eso.token = request.json.token;
				var links = document.getElementsByTagName("a");
				for (var i = 0; i < links.length; i++) {
					if (links[i].href.indexOf("token=") != -1)
						links[i].href = links[i].href.replace(/token=[^&]+/i, "token=" + eso.token);
				}
				var inputs = document.getElementsByTagName("input");
				for (var i = 0; i < inputs.length; i++) {
					if (inputs[i].type == "hidden" && inputs[i].name == "token") inputs[i].value = eso.token;
				}
			}

			// If the user has been logged out and our "beenLoggedOut" message is displaying...
			if (Ajax.beenLoggedOut) {
				
				// Show a big shadow over the page.
				Messages.showShadow("beenLoggedOutShadow");
				// Focus on the password input.
				getById("loginMsgPassword").focus();
				request.repeat = true;
			}

			// Everything went OK. Do the next request.
			else {
				request.completed = true;
				Ajax.doNextRequest();
			}
		}
	};
		 
	// Send the request data - the currently logged in user (so we can check if we're still logged in), the current 
	// token, and the request-specific post data.
	if (isForm) {
		request.post.set("loggedInAs", eso.user ? eso.user : "");
		request.post.set("token", eso.token);
		request.http.send(request.post);
	}
	else request.http.send("loggedInAs=" + (eso.user ? eso.user : "") + "&token=" + eso.token + "&" + (request.post ? request.post : ""));
	
	// Now we're loading... If there's an element with the id "loading", show it.
	this.loading = true;
	if (!request.background && getById("loading")) show(getById("loading"), {animation: "fade"});
},

// Resume normal activity after recovering from a disconnection: clear messages and repeat the request that failed.
resumeAfterDisconnection: function() {
	Ajax.disconnected = false;
	Messages.clearMessages();
	Ajax.request(Ajax.disconnectedRequest);
	Ajax.disconnectedRequest = false;
},

// Show a disconnection message: set the failed request to be repeated, clear the request queue, and show the message.
disconnect: function(request) {
	this.disconnected = true;
	request.repeat = true;
	if (!this.disconnectedRequest || !request.background) this.disconnectedRequest = request;
	for (var i = this.queue.length - 1; i >= 0; i--) {
		if (this.queue[i] === request) this.queue.splice(i, 1);
	}
	Messages.showMessage("ajaxDisconnected", "warning", eso.language["ajaxDisconnected"], false);
	this.doNextRequest();
},

// Give up on a failed request without disconnecting, for a request marked "quiet" (and call its "dropped" function, if
// it has one).
drop: function(request) {
	for (var i = this.queue.length - 1; i >= 0; i--) {
		if (this.queue[i] === request) this.queue.splice(i, 1);
	}
	if (request.dropped) request.dropped();
	this.doNextRequest();
},

// Dismiss the "beenLoggedOut" message by pressing cancel or successfully logging in.
dismissLoggedOut: function(loggedInAs, keep) {
	this.beenLoggedOut = false;
	// Hide the message and the shadow.
	for (var i in Messages.messages) {
		if (!keep || !(i in keep)) Messages.hideMessage(i);
	}
	Messages.hideShadow("beenLoggedOutShadow");
	// Set the new 'logged in' user.
	eso.user = loggedInAs ? loggedInAs : "";
},

// Carry on as a guest after being logged out
continueAsGuest: function() {
	this.dismissLoggedOut();
	if (window.location.href.indexOf("#") != -1) window.location.reload();
	else window.location.replace(window.location.href);
},

// Login from the form in the "beenLoggedOut" message.
login: function(password) {
	var name = eso.user.replace(/&#39;/g, "'").replace(/&quot;/g, "\"").replace(/&#92;/g, "\\").replace(/&lt;/g, "<").replace(/&gt;/g, ">").replace(/&amp;/g, "&");
	this.queue.unshift({
		"url": eso.baseURL + "ajax.php",
		"post": "login[name]=" + encodeURIComponent(name) + "&login[password]=" + encodeURIComponent(password),
		"success": function(){Ajax.dismissLoggedOut(eso.user, this.messages)}
	});
	this.doRequest(this.queue[0]);
}

};


function rememberLogin(remember, closed) {
	if (rememberLogin.answered) return false;
	rememberLogin.answered = true;
	var always = !closed && getById("rememberLoginAlways") && getById("rememberLoginAlways").checked;
	if (!closed) Messages.hideMessage("rememberLogin");
	Ajax.request({
		"url": eso.baseURL + "ajax.php",
		"post": "action=rememberLogin&remember=" + (remember ? 1 : 0) + "&always=" + (always ? 1 : 0)
	});
	return false;
}

Messages.onShow.rememberLogin = function() {rememberLogin.answered = false;};
Messages.onClose.rememberLogin = function() {rememberLogin(false, true);};

// When the member comes back to the page/browser window, let's make sure they're still logged in, so other pages aren't
// kept out of the loop.
(function() {
	var check = function() {
		if (document.hidden || typeof eso == "undefined" || !eso.user) return;
		if (Ajax.beenLoggedOut || Ajax.disconnected || Ajax.queue.length) return;
		if (new Date().getTime() - Ajax.lastResponse < 30000) return;
		Ajax.request({"url": eso.baseURL + "ajax.php", "background": true, "quiet": true, "timeout": 30});
	};
	// Wait a moment before checking so that a poller catching up on the same event goes first/can skip it...
	var soon = function() {setTimeout(check, 0);};
	if (document.addEventListener) {
		document.addEventListener("visibilitychange", soon, false);
		window.addEventListener("focus", soon, false);
	}
})();


// Poller class: repeatedly makes a background ajax request, one at a time. While nothing changes, it waits longer before
// each request (up to a limit.) It pauses while the page is hidden, and while the ajax system is disconnected or logged
// out. Example usage:
// (new Poller({
// 	interval: 4, multiplier: 1.5, limit: 60,
// 	request: function() {return {url: eso.baseURL + "ajax.php?controller=example", post: "action=getUpdates"};},
// 	update: function(result) {return result.updates.length > 0;}
// })).start();
var Poller = function(parameters) {
	this.interval = parameters.interval; // Seconds to wait before a request (to begin with, and after something changes.)
	this.multiplier = parameters.multiplier || 1; // Each time nothing changes, multiply the time to wait by this.
	this.limit = parameters.limit || 0; // The most seconds to wait between requests. (0 = no limit.)
	this.hiddenInterval = parameters.hiddenInterval || 0; // Seconds between requests while the page is hidden. (0 = pause.)
	this.timeout = parameters.timeout || 30; // Seconds to wait for a response before giving up on a request.
	this.request = parameters.request; // Returns the request's url and post data, or false to skip it for now.
	this.update = parameters.update; // Handles the request's result (with this = the request.) Returns true if something changed.
	this.delay = this.interval; // Seconds to wait before the next request.
	this.pending = null; // The request we're waiting for a response to.
	this.timer = null;
	this.running = false;
	this.paused = false; // Did we skip a request because the page was hidden?
	
	var poller = this;
	if (typeof document.hidden != "undefined" && document.addEventListener) {
		document.addEventListener("visibilitychange", function() {
			if (!document.hidden && poller.paused) poller.poll();
		}, false);
	}
};

Poller.prototype.start = function() {
	this.running = true;
	this.delay = this.interval;
	if (!this.pending) this.wait();
};

Poller.prototype.stop = function() {
	clearTimeout(this.timer);
	this.running = false;
	this.pending = null;
};

// Wait before making the next request.
Poller.prototype.wait = function() {
	clearTimeout(this.timer);
	if (!this.running) return;
	var poller = this;
	var seconds = document.hidden && this.hiddenInterval ? Math.max(this.delay, this.hiddenInterval) : this.delay;
	this.timer = setTimeout(function() {poller.poll();}, Math.max(1, seconds) * 1000);
};

// Make a request now, unless we're waiting for a response to one already.
Poller.prototype.poll = function() {
	if (!this.running || this.pending) return;
	clearTimeout(this.timer);
	this.paused = false;
	var poller = this;
	
	if (document.hidden && !this.hiddenInterval) {
		this.paused = true;
		return;
	}
	
	// If the ajax system is disconnected or logged out, check back every second until it's working again.
	if (Ajax.disconnected || Ajax.beenLoggedOut) {
		this.timer = setTimeout(function() {poller.poll();}, 1000);
		return;
	}
	
	// Get the request's details. If there's nothing to request right now, ask again later.
	var details = this.request();
	if (!details) {
		this.wait();
		return;
	}
	
	var request = this.pending = {
		"url": details.url,
		"post": details.post,
		"background": true,
		"timeout": this.timeout,
		"success": function() {
			if (poller.pending !== this) return;
			poller.pending = null;
			var changed = false;
			try {changed = poller.update.call(this, this.result);}
			finally {
				// If something changed, go back to the starting interval. Otherwise, wait longer before the next request.
				if (changed) poller.delay = poller.interval;
				else {
					poller.delay *= poller.multiplier;
					if (poller.limit) poller.delay = Math.min(poller.delay, poller.limit);
				}
				poller.wait();
			}
		}
	};
	this.watch(request, 0);
	Ajax.request(request);
};

// While a request is pending, check on it every second. If the connection has been lost (which takes our request with
// it), or it's been much too long, give up on it and make another request.
Poller.prototype.watch = function(request, seconds) {
	var poller = this;
	this.timer = setTimeout(function() {
		if (poller.pending !== request) return;
		if (Ajax.disconnected || Ajax.beenLoggedOut || seconds >= poller.timeout + 5) {
			poller.pending = null;
			poller.poll();
		}
		else poller.watch(request, seconds + 1);
	}, 1000);
};



// Conversation JavaScript
var Conversation = {

nav: null, // The navigation layout in use.
back: null, // Where the user was before they jumped, or null. See setBack.

// Pagination bar variables
dragging: false, // Are we dragging a pagination bar? Which one?
mouseStart: null, // The start position of the mouse (onmousedown) to calculate the relative position of the handle.
handleWidth: 0, // The width of the handle (%).
handlePos: 0, // The position of the handle (%) - i.e. the handle's marginLeft.
unreadWidth: 0, // The width of the unread area (%).
paginations: [], // An array of the pagination bars (0 => top bar, 1 => bottom bar).

// Conversation details
id: false, // The conversation ID.
title: "", // The title of the conversation.
posts: [], // Array of all the posts we have data for - i.e. the post cache.
hiddenPosts: {}, // Which posts the user has hidden, by post ID (including ones we don't have data for).
startFrom: 0, // What post are we starting from?
postCount: 0, // The total number of posts in the conversation.
lastActionTime: null, // The conversation's last action time.
lastRead: 0, // The last post in the conversation the user has read (start of the unread bar).
updateLastRead: false, // A flag for whether or not to make an AJAX request to update the last read when fetching posts.

poller: null, // Periodically checks for new posts.
disableJumpTo: false, // A flag for when the [viewing] part of the pagination bar is moused-over.
editingReply: false, // Are we typing a reply?
editingPosts: 0, // Number of posts being edited.
multiQuote: false, // If this flag is true, we won't scroll to the reply area when the user clicks 'quote' on a post.

// Initialize: set up the conversation, a timeout to check for new posts, follow the browser's Back/Forward buttons, etc.
init: function() {
	
	// Get conversation information from the eso variable.
	if (eso.conversation) {
		this.id = eso.conversation.id;
		this.postCount = eso.conversation.postCount;
		this.startFrom = parseInt(eso.conversation.startFrom) || 0;
		this.lastActionTime = eso.conversation.lastActionTime;
		this.lastRead = eso.conversation.lastRead;
		for (var i in eso.conversation.hiddenPosts) this.hiddenPosts[eso.conversation.hiddenPosts[i]] = true;
	}
	
	setInterval(function() {eso.time++}, 1000);

	// Hide the save title/tags button.
	if (getById("saveTitleTags")) getById("saveTitleTags").style.display = "none";
	
	// If we're not starting a new conversation...
	if (this.id) {
		
		this.poller = new Poller({
			interval: eso.autoReloadIntervalStart,
			multiplier: eso.autoReloadIntervalMultiplier,
			limit: eso.autoReloadIntervalLimit,
			request: Conversation.checkForNewPosts,
			update: Conversation.showNewPosts
		});
		this.poller.start();

		// Initialize the title/tag inputs.
		if (getById("cTitle").tagName.toLowerCase() == "input") {
			getById("cTitle").onfocus = function(){this.initValue=this.value;};
			getById("cTitle").onblur = function(){if(this.value!=this.initValue)Conversation.saveTitle(this.value);};
			getById("cTitle").onkeypress = function(e){if(!e)e=window.event;if(e.keyCode==13){this.blur();return false;}};
		}
		if (getById("cTags").tagName.toLowerCase() == "input") {
			getById("cTags").onfocus = function(){this.initValue=this.value;};
			getById("cTags").onblur = function(){if(this.value!=this.initValue)Conversation.saveTags(this.value);};
			getById("cTags").onkeypress = function(e){if(!e)e=window.event;if(e.keyCode==13){this.blur();return false;}};
		}
	}
	
	// Get the conversation title.
	Conversation.title = typeof getById("cTitle").value != "undefined" ? getById("cTitle").value : getById("cTitle").innerHTML;
	
	// Initialize the add member form.
	if (getById("addMemberSubmit")) {
		getById("addMemberSubmit").onclick = function onclick() {Conversation.addMember(getById("addMember").value); return false;};
		getById("addMember").onkeypress = function(e) {
			if (!e) e = window.event;
			if (e.keyCode == 13) {Conversation.addMember(getById("addMember").value); return false;}
			else enable(getById("addMemberSubmit"));
		};
		disable(getById("addMemberSubmit"));
		// Add a textInput event handler so the button is enabled when typing special characters in Safari.
		if (getById("addMember").addEventListener) getById("addMember").addEventListener("textInput", function() {
			enable(getById("addMemberSubmit"));
		});
	}
	
	// Initialize the navigation: the pagination bars, page numbers in them, or the side rail (the member's "Display the
	// scrollbar" setting, which the view has already drawn).
	var pagination = getById("pagination");
	if (getById("cRail")) Conversation.nav = Conversation.navs.rail;
	else Conversation.nav = pagination && /(^|\s)pages(\s|$)/.test(pagination.className) ? Conversation.navs.pages : Conversation.navs.bar;
	Conversation.nav.init();
	
	// If there's a reply box, initilize it.
	if (getById("reply")) Conversation.initReply();
	
	// Add an onbeforeunload handler (to warn the user if they have an unsaved post/draft).
	window.onbeforeunload = Conversation.beforeUnload;
	
	// Add events to tell whether the shift key is being held down. If so, don't scroll when the user clicks 'quote'.
	document.onkeydown = function(e) {
		if (!e) e = window.event;
		if (e.keyCode == 16) Conversation.multiQuote = true;
	};
	document.onkeyup = function(e) {
		if (!e) e = window.event;
		if (e.keyCode == 16) Conversation.multiQuote = false;
	};

	if (this.id) Conversation.initHistory();
},

// Follow the browser's Back/Forward buttons, which go back and forth between jumps (see setStartFrom).
initHistory: function() {
	if (window.history && history.pushState) window.onpopstate = Conversation.historyChanged;
	else window.onhashchange = Conversation.historyChanged;

	// Bring back the Back area from a jump made earlier in this browser tab.
	try {var back = parseInt(sessionStorage.getItem(Conversation.backKey()), 10);} catch (e) {}
	if (back >= 0) Conversation.back = back;

	// If the address has a post number in its hash (e.g. "#40", copied after moving around), go there. Otherwise, mark
	// this history entry with where we are, so coming back to it returns here.
	var startFrom = Conversation.hashStartFrom(), at = Conversation.at();
	if (startFrom !== null && startFrom != at) Conversation.moveTo(startFrom);
	else {
		if (window.history && history.replaceState) history.replaceState({startFrom: at}, "");
		if (!Conversation.nav.stream) Conversation.updateBack(Conversation.startFrom);
		Conversation.nav.showBack();
	}
},

// Where we are: the post we're viewing from (with the side rail, the post at the top of the screen).
at: function() {
	return Conversation.nav.at ? Conversation.nav.at() : Conversation.startFrom;
},

// Update the Back area for a move to startFrom. A jump leaves one where the user was (only the first place, until they
// go back); getting back there (to posts that overlap the ones they left), however the user does it, takes it away.
updateBack: function(startFrom, move) {
	if (move == "jump" && Conversation.back === null && startFrom != Conversation.startFrom) Conversation.setBack(Conversation.startFrom);
	if (Conversation.back !== null && Math.abs(Conversation.back - startFrom) < eso.postsPerPage) Conversation.setBack(null);
},

// Set the Back area to where the user was before a jump (or take it away, with null), and keep it for this browser tab.
setBack: function(back) {
	Conversation.back = back;
	try {
		if (back === null) sessionStorage.removeItem(Conversation.backKey());
		else sessionStorage.setItem(Conversation.backKey(), back);
	} catch (e) {}
},

// The sessionStorage key for this conversation's Back area.
backKey: function() {
	return "esoBack:" + eso.baseURL + ":" + Conversation.id;
},

// Go back to where the user was before they jumped (the Back area).
goBack: function() {
	if (Conversation.back !== null) Conversation.moveTo(Conversation.back, "top", "landmark");
	return false;
},

// Get the post number in the address's hash, or null if there isn't one (an empty hash, or one like "#p123" that points
// at a post on the page).
hashStartFrom: function() {
	var hash = window.location.hash.replace("#", "");
	return /^\d+$/.test(hash) ? parseInt(hash, 10) : null;
},

// The browser's Back/Forward buttons (or an edited hash) took us to another history entry: move to where it was.
historyChanged: function(e) {
	var state = e && e.state;
	var startFrom = state && typeof state.startFrom == "number" ? state.startFrom : Conversation.hashStartFrom();
	if (startFrom !== null && startFrom != Conversation.at()) Conversation.moveTo(startFrom);
},

// Set the post we're viewing from, and put it in the address (as the hash) and the browser's history. A jump gets a
// new history entry, so the Back button returns from it; anything else (Previous/Next, new posts, etc.) just updates
// the current entry.
setStartFrom: function(startFrom, move) {
	var push = startFrom != Conversation.startFrom && (move == "jump" || move == "landmark");
	Conversation.startFrom = startFrom;
	Conversation.setAddress(startFrom, push);
},

// Put a post number in the address (as the hash): in a new history entry if push, otherwise in the current one.
setAddress: function(n, push) {
	var address = window.location.href.split("#")[0] + "#" + n;
	if (window.history && history.pushState) {
		if (!push && history.state && history.state.startFrom === n && window.location.hash == "#" + n) return;
		try {history[push ? "pushState" : "replaceState"]({startFrom: n}, "", address);} catch (e) {}
	}
	else if (push) window.location.hash = n;
	else if (window.location.hash != "#" + n) window.location.replace(address);
},

// Remember where the bottom of the posts is on the screen, so scrollTo("pagination") can keep it there while the posts
// above it change.
holdPlace: function() {
	Conversation.scrollStart = getOffsetTop(Conversation.nav.bottom()) - getScrollTop();
},

// The start of the page that the post at index i is on.
pageStart: function(i) {
	return Math.floor(Math.max(0, Math.min(i, Conversation.postCount - 1)) / eso.postsPerPage) * eso.postsPerPage;
},

// Where to view from to see the last post: the last page, when the conversation is shown as pages; otherwise the last
// postsPerPage posts.
lastStart: function() {
	if (Conversation.nav.paged) return Conversation.pageStart(Conversation.postCount - 1);
	return Math.max(0, Conversation.postCount - eso.postsPerPage);
},

// Navigation layouts. Each one shows where we are in the conversation and lets the user move around it. The rest of the
// conversation code only uses them through these methods:
//   init()             Set up the controls.
//   show(startFrom)    Show that we're now viewing posts from startFrom (called by moveTo, before the posts load), and
//                      the Back area.
//   showBack()         Show the Back area (Conversation.back) or take it away.
//   top(), bottom()    The elements just above and below the posts, which scrollTo lines things up with.
//   paged              Whether views always start at the top of a page (see pageStart). moveTo puts them there, and
//                      new posts by others fill the page the user is on instead of moving them along.
// A move made with the controls passes moveTo how it was made: "jump" (to anywhere, e.g. by clicking the bar or a page
// number), or "landmark" (to a known place: the first post, the last post, the first unread post, or back where the
// user jumped from). Both get a history entry, and a jump leaves a Back area.
// A layout with stream set (the side rail) shows the posts as one stream that grows as the user scrolls, instead of a
// page at a time: Conversation.startFrom is the stream's first post, and its end is just after the last. It takes over
// moving (moveTo), reloading (reload), and new posts (newPosts), and says where the user is (at).
navs: {

	// The top and bottom bars, with a handle that slides along them.
	bar: {

		paged: false,

		init: function() {
			Conversation.initPagination();
		},

		// Update the numbers in '1-20 of 38 posts', disable/enable the previous/next buttons, and slide the handle and
		// unread area into place.
		show: function(startFrom) {
			for (var i in Conversation.paginations) {
				Conversation.paginations[i].from.innerHTML = Math.max(parseInt(startFrom) + 1, 1);
				Conversation.paginations[i].to.innerHTML = Math.min(Math.max(startFrom, 0) + eso.postsPerPage, Conversation.postCount);
				Conversation.paginations[i].count.innerHTML = Conversation.postCount;
				Conversation.paginations[i].viewingPosts.title = Conversation.paginations[i].viewingPosts.firstChild.innerHTML.replace(/<.+?>/g, "");
				if (startFrom <= 0) disable(Conversation.paginations[i].previous);
				else enable(Conversation.paginations[i].previous);
				if (startFrom + eso.postsPerPage >= Conversation.postCount) disable(Conversation.paginations[i].next);
				else enable(Conversation.paginations[i].next);
			}

			var handle = Conversation.navs.bar.handleAt(startFrom);
			Conversation.handleWidth = handle.width;
			Conversation.handlePos = handle.pos;

			Conversation.unreadWidth = Conversation.postCount ? Math.max(100 - Conversation.lastRead * (100 / Conversation.postCount), 0) : 0;

			// Animate the handle - let it slide!
			Conversation.animatePagination();

			Conversation.navs.bar.showBack();
		},

		// Work out where the handle goes (pos, its marginLeft) and how wide it is, in %, when viewing from startFrom.
		handleAt: function(startFrom) {
			var minPercent = 125 / Conversation.paginations[0].middle.offsetWidth;
			var curHandleWidth = Math.max(eso.postsPerPage / Conversation.postCount, minPercent) * 100;
			if (Conversation.postCount <= eso.postsPerPage) var percentPerPost = 100 / Conversation.postCount;
			else var percentPerPost = (100 - curHandleWidth) / (Conversation.postCount - eso.postsPerPage);

			// Work out how wide the handle can be.
			var width = Math.max(percentPerPost * Math.min(Conversation.postCount - startFrom, eso.postsPerPage), minPercent * 100);
			return {pos: Math.min(100 - width, startFrom * percentPerPost), width: width};
		},

		// Put the Back area in each bar where the handle would be when viewing from there, behind the handle (or take it
		// away). Its text takes the user back.
		showBack: function() {
			var at = Conversation.back === null ? null : Conversation.navs.bar.handleAt(Conversation.back);
			for (var i in Conversation.paginations) {
				var middle = Conversation.paginations[i].middle, back = getElementsByClassName(middle, "back")[0];
				if (!at) {
					if (back) {
						middle.removeChild(back);
						// It won't get its mouseout now.
						Conversation.disableJumpTo = false;
					}
					continue;
				}
				if (!back) {
					back = document.createElement("a");
					back.className = "back";
					back.innerHTML = eso.language["back"];
					back.onclick = function(e) {(e || window.event).cancelBubble = true; return Conversation.goBack();};
					// Like the unread area, keep the bar's click (a jump) from happening as well.
					back.onmouseover = function() {Conversation.disableJumpTo = true;};
					back.onmouseout = function() {Conversation.disableJumpTo = false;};
					// First in the track, so the handle is drawn over it.
					middle.insertBefore(back, middle.firstChild);
				}
				back.href = "#" + Conversation.back;
				back.title = eso.language["backTitle"].replace("%s", Conversation.back + 1);
				// Kept off the buttons' borders at the ends (the track runs 1px under them).
				var left = at.pos, right = 100 - at.pos - at.width;
				back.style.left = left < 1 ? "1px" : left + "%";
				back.style.right = right < 1 ? "1px" : right + "%";
				back.style.borderLeftWidth = left < 1 ? "0" : "";
				back.style.borderRightWidth = right < 1 ? "0" : "";
			}
		},

		top: function() {return Conversation.paginations[0].bar;},
		bottom: function() {return Conversation.paginations[1].bar;}
	},

	// The same bars, with page numbers in place of the handle: up to 7 pages around the current one.
	pages: {

		paged: true,

		init: function() {
			var bars = [getById("pagination"), getById("paginationBottom")];
			Conversation.paginations = [];
			for (var i = 0; i < bars.length; i++) {
				var pg = {
					"bar": bars[i],
					"middle": getElementsByClassName(bars[i], "middle")[0],
					"previous": getElementsByClassName(bars[i], "previous")[0],
					"first": getElementsByClassName(bars[i], "first")[0],
					"last": getElementsByClassName(bars[i], "last")[0],
					"next": getElementsByClassName(bars[i], "next")[0]
				};
				pg.middle.onclick = Conversation.navs.pages.click;
				pg.previous.onclick = Conversation.prevPage;
				pg.next.onclick = Conversation.nextPage;
				pg.first.onclick = Conversation.firstPage;
				pg.last.onclick = Conversation.lastPage;
				Conversation.paginations.push(pg);
			}
		},

		// A click on a page number: go to that page (a jump), or back to the page the user jumped from.
		click: function(e) {
			if (!e) e = window.event;
			var a = e.target || e.srcElement;
			if (!a || !a.tagName || a.tagName.toLowerCase() != "a") return;
			// Let the browser open it in a new tab or window.
			if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
			if (/(^|\s)backPage(\s|$)/.test(a.className)) return Conversation.goBack();
			Conversation.moveTo((parseInt(a.innerHTML, 10) - 1) * eso.postsPerPage, "top", "jump");
			return false;
		},

		// Draw the page numbers for viewing from startFrom (the same window the view draws), and disable/enable the
		// previous/next buttons. Pages with unread posts are marked like the unread area. The page the user jumped from
		// (the Back area) is marked too, and shown even when it's outside the window, with "…" for the pages between.
		show: function(startFrom) {
			var perPage = eso.postsPerPage, pages = Math.max(1, Math.ceil(Conversation.postCount / perPage));
			var current = Math.floor(startFrom / perPage) + 1;
			var firstUnread = Conversation.lastRead < Conversation.postCount ? Math.floor(Conversation.lastRead / perPage) + 1 : pages + 1;
			var backPage = Conversation.back === null ? 0 : Math.floor(Conversation.back / perPage) + 1;
			if (backPage == current) backPage = 0;
			var from = Math.max(1, Math.min(current - 3, pages - 6)), to = Math.min(pages, from + 6);
			var show = [];
			if (backPage && backPage < from) show.push(backPage);
			for (var p = from; p <= to; p++) show.push(p);
			if (backPage > to) show.push(backPage);

			var html = "", prev = 0;
			for (var i = 0; i < show.length; i++) {
				var p = show[i];
				if (p > prev + 1) html += "<span class='more'>&hellip;</span>";
				prev = p;
				var className = "page" + (p >= firstUnread ? " unreadPage" : "") + (p == backPage ? " backPage" : "");
				var title = (p == backPage
					? eso.language["backTitle"].replace("%s", Conversation.back + 1)
					: eso.language["viewingPosts"].replace(/<.+?>/g, "").replace("%s", (p - 1) * perPage + 1).replace("%s", Math.min(p * perPage, Conversation.postCount)).replace("%s", Conversation.postCount)
				).replace(/'/g, "&#39;");
				if (p == current) html += "<span class='" + className + " current' title='" + title + "'>" + p + "</span>";
				else html += "<a href='" + Conversation.navs.pages.link(p) + "' class='" + className + "' title='" + title + "'>" + p + "</a>";
			}
			if (prev < pages) html += "<span class='more'>&hellip;</span>";

			for (var i in Conversation.paginations) {
				Conversation.paginations[i].middle.innerHTML = html;
				if (startFrom <= 0) disable(Conversation.paginations[i].previous);
				else enable(Conversation.paginations[i].previous);
				if (startFrom + perPage >= Conversation.postCount) disable(Conversation.paginations[i].next);
				else enable(Conversation.paginations[i].next);
			}
		},

		// The address of page p (for opening it in a new tab), like the view's.
		link: function(p) {
			if (p <= 1) return Conversation.paginations[0].first.getAttribute("href");
			return eso.conversation.startLink.replace("%d", (p - 1) * eso.postsPerPage);
		},

		showBack: function() {
			Conversation.navs.pages.show(Conversation.startFrom);
		},

		top: function() {return Conversation.paginations[0].bar;},
		bottom: function() {return Conversation.paginations[1].bar;}
	},

	// A rail beside the posts (on the left or right) that stays in view, with the posts as one stream that loads more
	// above and below as the user scrolls. Its handle follows the post at the top of the screen.
	rail: {

		paged: false,
		stream: true,
		end: 0, // Just after the last post in the stream.
		side: false, // The side of the avatar of the stream's first post (see sidesFor).
		current: 0, // The post at the top of the screen.
		onScreenTo: 0, // The last post on the screen.
		between: 0, // Where the handle goes: the post at the top of the screen, and how far past it the user has scrolled.
		pending: null, // The post being jumped to, while its posts load.
		loading: false,
		generation: 0, // Goes up when the stream starts again somewhere else, so posts loading for the old one are ignored.
		shifts: 0, // Goes up when posts are deleted forever, so posts loading from before then (numbered as they were) aren't kept.
		retryAt: 0, // When loading fails, don't try again until then.
		dragging: false,
		dragTo: null,
		dropped: null, // The post the handle was let go at, while the page scrolls there.
		flight: null, // The scroll animation to a post.
		ready: false, // Has the page settled? (Moves made as it loads aren't animated.)

		init: function() {
			var rail = Conversation.navs.rail, el = getById("cRail");
			rail.el = el;
			rail.track = getElementsByClassName(el, "middle")[0];
			rail.handle = getElementsByClassName(el, "viewing")[0];
			rail.unread = getElementsByClassName(el, "unread")[0];
			rail.from = getElementsByClassName(el, "pgFrom")[0];
			rail.count = getElementsByClassName(el, "pgCount")[0];
			rail.buttons = {};
			var names = ["previous", "first", "last", "next"];
			for (var i = 0; i < names.length; i++) rail.buttons[names[i]] = getElementsByClassName(el, names[i])[0];

			// The date of the post at the top of the screen goes in a tip beside the handle (there's no room for it in the
			// rail). It shows while the user scrolls, drags, or points at the rail.
			rail.tip = document.createElement("div");
			rail.tip.className = "railTip";
			el.appendChild(rail.tip);

			// The stream starts as the posts the server drew.
			rail.end = Math.min(Conversation.postCount, Conversation.startFrom + eso.postsPerPage);
			rail.side = Conversation.startSide(Conversation.startFrom);
			rail.current = rail.onScreenTo = rail.initial = Conversation.startFrom;

			rail.buttons.previous.onclick = function() {return rail.step(-1);};
			rail.buttons.next.onclick = function() {return rail.step(1);};
			rail.buttons.first.onclick = function() {rail.moveTo(0, "top", "landmark"); return false;};
			rail.buttons.last.onclick = function() {rail.moveTo(Conversation.postCount - 1, "end", "landmark"); return false;};
			rail.unread.onclick = function() {rail.moveTo(Conversation.lastRead, "top", "landmark"); return false;};

			// Clicking the track jumps there (the middle of the handle goes where the user clicked).
			rail.track.onmousedown = function(e) {
				if (!e) e = window.event;
				if ((e.target || e.srcElement) != rail.track) return;
				rail.moveTo(rail.indexAt(e.clientY - rail.track.getBoundingClientRect().top - rail.handle.offsetHeight / 2), "top", "jump");
				return false;
			};
			rail.handle.onmousedown = function(e) {rail.startDrag((e || window.event).clientY); return false;};
			rail.handle.onselectstart = function() {return false;};
			rail.handle.addEventListener("touchstart", function(e) {if (e.touches.length == 1) rail.startDrag(e.touches[0].clientY);}, false);
			document.addEventListener("mousemove", function(e) {if (rail.dragging) rail.drag(e.clientY);}, false);
			document.addEventListener("touchmove", function(e) {
				if (!rail.dragging || e.touches.length != 1) return;
				rail.drag(e.touches[0].clientY);
				e.preventDefault(); // Don't scroll the page while dragging.
			}, {passive: false});
			document.addEventListener("mouseup", rail.endDrag, false);
			document.addEventListener("touchend", rail.endDrag, false);

			// Follow the scrolling (once a frame): what's on the screen, and loading more posts around it.
			var ticking = false, settle;
			var frame = window.requestAnimationFrame || function(f) {return setTimeout(f, 16);};
			window.addEventListener("scroll", function() {
				rail.setClass(el, "scrolling", true);
				clearTimeout(settle);
				settle = setTimeout(function() {rail.setClass(el, "scrolling", false);}, 900);
				if (ticking) return;
				ticking = true;
				frame(function() {
					ticking = false;
					rail.update();
					rail.maybeLoad();
				});
			}, false);
			window.addEventListener("resize", function() {rail.update();}, false);

			// Scroll positions are the rail's to keep: the browser's own would be for another stream of posts.
			if ("scrollRestoration" in history) history.scrollRestoration = "manual";

			// Start with the first post at the top of the screen - unless the address points at a post ("#p123": a link
			// to a post, the unread or last post), which the browser scrolls to itself.
			var hash = window.location.hash.replace("#", "");
			if (Conversation.startFrom > 0 && !(/^p\d+$/.test(hash) && getById(hash))) window.scrollTo(0, getOffsetTop(getById("cPosts")) - 10);

			// The server drew the posts, but they're needed in the post cache to draw them again when more load next to
			// them. Get them quietly, then load more to fill the screen.
			rail.loading = true;
			rail.fetch(Conversation.startFrom, rail.end, function() {
				rail.loading = false;
				rail.maybeLoad();
			}, function() {rail.loading = false;});
			setTimeout(function() {rail.ready = true;}, 0);
			rail.update();
		},

		// Get the posts from `from` to before `to` that aren't in the post cache (quietly, in the background), then call
		// success, unless the stream has started again somewhere else in the meantime. If it fails, call failure.
		fetch: function(from, to, success, failure) {
			var rail = Conversation.navs.rail, generation = rail.generation, shifts = rail.shifts, min = null, max = null;
			for (var i = from; i < to; i++) {
				if (typeof Conversation.posts[i] == "undefined") {
					if (min === null) min = i;
					max = i;
				}
			}
			if (min === null) {
				success();
				return;
			}
			Ajax.request({
				"url": eso.baseURL + "ajax.php?controller=conversation",
				"post": "action=getPosts&id=" + Conversation.id + "&start=" + min + "&end=" + max,
				"background": true,
				"quiet": true,
				"success": function() {
					if (this.result && shifts == rail.shifts) for (var i in this.result) Conversation.posts[i] = this.result[i];
					if (generation == rail.generation) success();
				},
				"dropped": function() {
					if (generation == rail.generation && failure) failure();
				}
			});
		},

		// Stop anything that's loading for the stream as it is now (because it's starting again, or changing).
		cancel: function() {
			var rail = Conversation.navs.rail;
			rail.generation++;
			rail.loading = false;
			rail.pending = rail.dropped = null;
		},

		// The posts' elements, in order: the first is post Conversation.startFrom. (A post in its own group has its ID on
		// the group's element; otherwise on its part of the group.)
		elements: function() {
			var all = getById("cPosts").querySelectorAll("[id^='p']"), els = [];
			for (var i = 0; i < all.length; i++) if (/^p\d+$/.test(all[i].id)) els.push(all[i]);
			return els;
		},

		// The index of the first element whose position (getBoundingClientRect) passes test - they're in order down the
		// page - or els.length if none does.
		search: function(els, test) {
			var lo = 0, hi = els.length;
			while (lo < hi) {
				var mid = (lo + hi) >> 1;
				if (test(els[mid].getBoundingClientRect())) hi = mid;
				else lo = mid + 1;
			}
			return lo;
		},

		// The bottom of the page, as far as it scrolls.
		maxScroll: function() {
			return Math.max(document.documentElement.scrollHeight, document.body.scrollHeight) - getClientDimensions()[1];
		},

		// Work out which posts are on the screen, as the user scrolls: the handle follows the one at the top, the ones
		// down to the bottom have been read, the Back area goes once its post is on the screen, and the address follows
		// along. (Not while scrolling to a post, or while the posts for a jump load.)
		update: function() {
			var rail = Conversation.navs.rail, els = rail.pending === null ? rail.elements() : [];
			if (els.length) {
				var screen = getClientDimensions()[1], n = els.length;
				var top = Math.min(n - 1, rail.search(els, function(r) {return r.bottom > 40;}));
				var bottom = Math.max(top, rail.search(els, function(r) {return r.top >= screen - 40;}) - 1);
				rail.current = Conversation.startFrom + top;
				rail.onScreenTo = Conversation.startFrom + bottom;
				// At the bottom of the page, the user is at the last post.
				if (rail.end >= Conversation.postCount && rail.maxScroll() > 10 && getScrollTop() >= rail.maxScroll() - 4)
					rail.current = rail.onScreenTo = Conversation.postCount - 1;
				rail.between = eso.disableAnimation ? rail.current : rail.scrolledTo(els);

				if (!rail.flying()) {
					if (rail.onScreenTo + 1 > Conversation.lastRead) {
						Conversation.lastRead = Math.min(rail.onScreenTo + 1, Conversation.postCount);
						rail.saveLastRead();
					}
					if (Conversation.back !== null && Conversation.back >= rail.current && Conversation.back <= rail.onScreenTo) Conversation.setBack(null);
					rail.address();
				}
			}
			rail.show();
		},

		scrolledTo: function(els) {
			var rail = Conversation.navs.rail, last = Conversation.postCount - 1, max = rail.maxScroll();
			var at = function(line) {
				var i = rail.search(els, function(r) {return r.top > line;}) - 1;
				if (i < 0) return Conversation.startFrom;
				var top = els[i].getBoundingClientRect().top, next = els[i + 1] ? els[i + 1].getBoundingClientRect().top : els[i].getBoundingClientRect().bottom;
				return Math.min(last, Conversation.startFrom + i + Math.min(1, (line - top) / Math.max(1, next - top)));
			};
			var now = at(10), left = Math.max(0, max - getScrollTop()), zone = Math.min(max, getClientDimensions()[1] / 2);
			if (rail.end > last && max > 10 && left < zone) now += (last - at(10 + left)) * (1 - left / zone);
			return now;
		},

		// Is the page scrolling to a post?
		flying: function() {
			var flight = Conversation.navs.rail.flight;
			return flight && !flight.stopped;
		},

		// Keep the address following the post at the top of the screen (once the user stops scrolling), without adding to
		// the history. (Not until they've moved from where the page started, so it doesn't get a "#" for nothing.)
		address: function() {
			var rail = Conversation.navs.rail;
			clearTimeout(rail.addressTimeout);
			rail.addressTimeout = setTimeout(function() {
				if (rail.pending !== null || rail.flying()) return;
				if (!window.location.hash && rail.current == rail.initial) return;
				Conversation.setAddress(rail.current, false);
			}, 300);
		},

		// Save how far the user has read (once they stop scrolling for a moment).
		saveLastRead: function() {
			var rail = Conversation.navs.rail;
			if (!eso.user) return;
			clearTimeout(rail.lastReadTimeout);
			rail.lastReadTimeout = setTimeout(function() {
				Ajax.request({
					"url": eso.baseURL + "ajax.php?controller=conversation",
					"post": "action=updateLastRead&id=" + Conversation.id + "&updateLastRead=" + Conversation.lastRead,
					"background": true,
					"quiet": true
				});
			}, 1000);
		},

		// How far the handle can move (px), where it goes for a post, and the post for where it is.
		travel: function() {
			var rail = Conversation.navs.rail;
			return Math.max(1, rail.track.clientHeight - rail.handle.offsetHeight);
		},
		topFor: function(index) {
			return Math.max(0, Math.min(1, index / Math.max(1, Conversation.postCount - 1))) * Conversation.navs.rail.travel();
		},
		indexAt: function(top) {
			var last = Conversation.postCount - 1;
			return Math.max(0, Math.min(last, Math.round(top / Conversation.navs.rail.travel() * last)));
		},

		// Draw the rail: the handle at the post at the top of the screen (or the one being jumped to), the unread area,
		// the buttons, the Back area, and the reply area.
		show: function() {
			var rail = Conversation.navs.rail, count = Conversation.postCount;
			var at = Conversation.at();
			var held = rail.dropped !== null && rail.flying();
			if (held) at = rail.dropped;
			var place = held || rail.pending !== null ? at : rail.between;
			if (!rail.dragging) rail.showHandle(Math.max(at, Math.floor(place)), rail.topFor(place));
			rail.count.innerHTML = count;

			rail.unread.style.top = Math.min(rail.topFor(Conversation.lastRead) + rail.handle.offsetHeight / 2, rail.track.clientHeight) + "px";
			rail.unread.style.display = Conversation.lastRead >= count ? "none" : "";

			rail.setClass(rail.buttons.previous, "disabled", at <= 0);
			rail.setClass(rail.buttons.next, "disabled", rail.end >= count && rail.onScreenTo >= count - 1 && rail.pending === null);

			var waiting = rail.showReply() && getById("reply-textarea") && getById("reply-textarea").value;
			rail.setClass(rail.buttons.last, "replyWaiting", waiting);
			rail.buttons.first.title = eso.language["First"] + (eso.conversation.startTime ? " · " + rail.date(eso.conversation.startTime) : "");
			rail.buttons.last.title = eso.language["Last"] + (eso.conversation.lastPostTime ? " · " + relativeTime(eso.conversation.lastPostTime) : "")
				+ (waiting ? " · " + eso.language["replyWaiting"] : "");

			rail.showBack();
		},

		// The reply area waits below the posts until the last post has loaded. Returns true if it's waiting.
		showReply: function() {
			var rail = Conversation.navs.rail, waiting = rail.end < Conversation.postCount;
			rail.setClass(getById("cContent"), "moreBelow", waiting);
			return waiting;
		},

		// Put the handle at top (px) for a post: its number, and its date in the tip.
		showHandle: function(index, top) {
			var rail = Conversation.navs.rail;
			rail.handle.style.top = top + "px";
			rail.from.innerHTML = index + 1;
			rail.handle.title = rail.handle.firstChild.innerHTML.replace(/<.+?>/g, "");
			rail.tip.innerHTML = rail.dateOf(index);
			rail.placeTip();
		},

		// Put the date tip level with the middle of the handle: out in the margin beside the page if it fits there (with a
		// little to spare), otherwise over the posts.
		placeTip: function() {
			var rail = Conversation.navs.rail;
			rail.tip.style.top = rail.track.offsetTop + rail.handle.offsetTop + rail.handle.offsetHeight / 2 + "px";
			var r = rail.el.getBoundingClientRect(), onLeft = /(^|\s)railLeft(\s|$)/.test(getById("cContent").className);
			var room = onLeft ? r.left : document.documentElement.clientWidth - r.right;
			rail.setClass(rail.el, "tipOutside", room >= rail.tip.offsetWidth + 12);
		},

		// A post's month and year: from the post cache, or for a post that hasn't loaded, worked out from the nearest posts
		// that have (as if the posts between them were spread out evenly in time).
		dateOf: function(index) {
			var rail = Conversation.navs.rail, posts = Conversation.posts, last = Conversation.postCount - 1;
			if (posts[index]) return rail.date(posts[index].time);
			var before = index, after = index;
			while (before >= 0 && !posts[before]) before--;
			while (after <= last && !posts[after]) after++;
			var i0 = before >= 0 ? before : 0, t0 = before >= 0 ? posts[before].time : eso.conversation.startTime;
			var i1 = after <= last ? after : last, t1 = after <= last ? posts[after].time : eso.conversation.lastPostTime;
			if (!t0 || !t1) return "";
			return rail.date(i1 > i0 ? t0 + (t1 - t0) * (index - i0) / (i1 - i0) : t0);
		},
		date: function(time) {
			var date = new Date(time * 1000);
			try {return date.toLocaleDateString(document.documentElement.lang || undefined, {month: "short", year: "numeric"});}
			catch (e) {return date.getFullYear();}
		},

		// The Back area: a ghost of the handle where it was before the user jumped, behind the handle (kept off the rail's
		// borders at the ends). Its text takes the user back.
		showBack: function() {
			var rail = Conversation.navs.rail, back = getElementsByClassName(rail.track, "back")[0];
			if (Conversation.back === null) {
				if (back) rail.track.removeChild(back);
				return;
			}
			if (!back) {
				back = document.createElement("a");
				back.className = "back";
				back.innerHTML = eso.language["back"];
				back.onclick = Conversation.goBack;
				// First in the track, so the handle is drawn over it.
				rail.track.insertBefore(back, rail.track.firstChild);
			}
			back.href = "#" + Conversation.back;
			back.title = eso.language["backTitle"].replace("%s", Conversation.back + 1);
			var top = rail.topFor(Conversation.back), bottom = rail.track.clientHeight - rail.handle.offsetHeight - top;
			back.style.borderTopWidth = top < 3 ? "0" : "";
			back.style.borderBottomWidth = bottom < 3 ? "0" : "";
			if (top < 3) top = 1;
			if (bottom < 3) bottom = 1;
			back.style.top = top + "px";
			back.style.height = Math.max(0, rail.track.clientHeight - top - bottom) + "px";
		},

		// Previous/Next: move up or down a page's worth of posts. They're steps: no Back area or history entry.
		step: function(dir) {
			var rail = Conversation.navs.rail, count = Conversation.postCount, at = Conversation.at();
			if (/(^|\s)disabled(\s|$)/.test((dir < 0 ? rail.buttons.previous : rail.buttons.next).className)) return false;
			if (dir > 0 && at + eso.postsPerPage >= count) rail.moveTo(count - 1, "end");
			else rail.moveTo(at + dir * eso.postsPerPage, "top");
			return false;
		},

		// Go to a post, putting it at the top of the screen - or with scrollTo "end" or "reply", to the end of the
		// conversation (the bottom of the page, or the reply area). Posts that have loaded are scrolled to; otherwise the
		// stream starts again from the post, and the handle slides there while it loads. move is how the user moved (see
		// navs). done is called once there.
		moveTo: function(index, scrollTo, move, done) {
			var rail = Conversation.navs.rail, count = Conversation.postCount, perPage = eso.postsPerPage;
			if (!count) return;
			var toEnd = scrollTo == "end" || scrollTo == "reply";
			index = toEnd ? count - 1 : Math.max(0, Math.min(count - 1, parseInt(index, 10) || 0));
			var from = Conversation.at(), loaded = index >= Conversation.startFrom && index < rail.end;

			// Starting the stream again loses any posts being edited: check with the user first.
			if (!loaded) {
				if (Conversation.editingPosts > 0 && !confirm(Conversation.beforeUnload())) return;
				Conversation.editingPosts = 0;
			}

			if (move == "jump" && Conversation.back === null && index != from) Conversation.setBack(from);
			var push = (move == "jump" || move == "landmark") && index != from;
			clearTimeout(rail.addressTimeout);
			// The history entry being left keeps where the user was.
			if (push) Conversation.setAddress(from, false);
			Conversation.setAddress(index, push);

			rail.cancel();

			if (loaded) rail.scrollTo(index, scrollTo, rail.ready, done);
			else {
				var start = toEnd ? Math.max(0, count - perPage) : Math.max(0, Math.min(index, count - perPage));
				var end = Math.min(count, start + perPage);
				rail.pending = index;
				rail.glide();
				rail.show();
				rail.fetch(start, end, function() {
					Conversation.startFrom = start;
					rail.end = end;
					rail.side = Conversation.startSide(start);
					Conversation.displayPosts();
					rail.pending = null;
					rail.scrollTo(index, scrollTo, false, done);
				}, function() {
					rail.pending = null;
					rail.show();
				});
			}
		},

		// Scroll to a post that has loaded (or the end: see moveTo), smoothly if animate.
		scrollTo: function(index, scrollTo, animate, done) {
			var rail = Conversation.navs.rail, dest, reply = getById("reply");
			rail.showReply();
			if (scrollTo == "end") dest = rail.maxScroll();
			else if (scrollTo == "reply" && reply) dest = getOffsetTop(reply) + reply.offsetHeight + 10 - getClientDimensions()[1];
			else {
				var el = rail.elements()[index - Conversation.startFrom];
				dest = el ? getOffsetTop(el) - 10 : getScrollTop();
			}
			dest = Math.max(0, Math.min(rail.maxScroll(), dest));
			var arrived = function() {
				rail.glide();
				rail.dropped = null;
				rail.update();
				rail.maybeLoad();
				if (done) done();
			};
			if (animate && Math.abs(dest - getScrollTop()) > 1) {
				if (scrollAnimation) scrollAnimation.stop();
				(rail.flight = scrollAnimation = new Animation(function(top, final) {
					window.scroll(0, top);
					if (final) arrived();
				}, {begin: getScrollTop(), end: dest})).start();
			}
			else {
				window.scroll(0, dest);
				arrived();
			}
		},

		// Let the handle slide to where it's going next (after a jump to posts that haven't loaded).
		glide: function() {
			var rail = Conversation.navs.rail;
			if (eso.disableAnimation || !rail.ready) return;
			rail.setClass(rail.handle, "gliding", true);
			clearTimeout(rail.glideTimeout);
			rail.glideTimeout = setTimeout(function() {rail.setClass(rail.handle, "gliding", false);}, 400);
		},

		// Drag the handle: it shows the post and date it's at, and jumps there when let go.
		startDrag: function(y) {
			var rail = Conversation.navs.rail;
			rail.dragging = true;
			rail.dragTo = null;
			rail.grab = y - rail.handle.getBoundingClientRect().top;
			rail.setClass(rail.handle, "dragging", true);
			rail.setClass(rail.el, "dragging", true);
			document.body.style.cursor = "row-resize";
		},
		drag: function(y) {
			var rail = Conversation.navs.rail;
			var top = Math.max(0, Math.min(rail.travel(), y - rail.track.getBoundingClientRect().top - rail.grab));
			rail.dragTo = rail.indexAt(top);
			rail.showHandle(rail.dragTo, top);
		},
		endDrag: function() {
			var rail = Conversation.navs.rail;
			if (!rail.dragging) return;
			rail.dragging = false;
			rail.setClass(rail.handle, "dragging", false);
			rail.setClass(rail.el, "dragging", false);
			document.body.style.cursor = "";
			if (rail.dragTo !== null) {
				rail.moveTo(rail.dragTo, "top", "jump");
				rail.dropped = rail.dragTo;
			}
			else rail.show();
		},

		// Load more posts when the user gets near either end of the stream (600px from the screen). Not while posts are
		// being edited: the posts at the edges are drawn again.
		maybeLoad: function() {
			var rail = Conversation.navs.rail;
			if (rail.loading || rail.pending !== null || rail.flying() || rail.dragging || Conversation.editingPosts > 0 || new Date().getTime() < rail.retryAt) return;
			var r = getById("cPosts").getBoundingClientRect(), screen = getClientDimensions()[1];
			if (rail.end < Conversation.postCount && r.bottom - screen < 600) rail.load(1);
			else if (Conversation.startFrom > 0 && r.top > -600) rail.load(-1);
		},

		// Load a page's worth of posts below the stream (dir 1) or above it (dir -1).
		load: function(dir) {
			var rail = Conversation.navs.rail, perPage = eso.postsPerPage;
			var from = dir > 0 ? Conversation.startFrom : Math.max(0, Conversation.startFrom - perPage);
			var to = dir > 0 ? Math.min(Conversation.postCount, rail.end + perPage) : rail.end;
			rail.loading = true;
			rail.fetch(from, to, function() {
				rail.loading = false;
				// (If a post is being edited now, they'll be added after - they're in the post cache.)
				if (Conversation.editingPosts > 0) return;
				rail.extend(from, to);
				rail.maybeLoad();
			}, function() {
				rail.loading = false;
				rail.retryAt = new Date().getTime() + 5000;
			});
		},

		// Add posts that are in the post cache above or below the stream, so it runs from `from` to before `to`. Only the
		// edges are drawn: the new posts, and the post group at that end of the stream (which they might join, if they're
		// by the same member). The post at the top of the screen stays where it is, unless anchor is false.
		extend: function(from, to, anchor) {
			var rail = Conversation.navs.rail, start = Conversation.startFrom, end = rail.end;
			var place = anchor === false ? null : rail.place();
			if (from < start) {
				var first = rail.groups()[0], redrawTo = start + (first ? rail.postsIn(first) : 0);
				// The first post's avatar goes on whichever side keeps the avatars of the posts already showing where they
				// are.
				if (eso.avatarAlignment == "alternate") rail.side = Conversation.sidesFor(from, start, "r").next == rail.side ? "r" : "l";
				Conversation.startFrom = from;
				rail.replace(first, Conversation.postsHtml(from, redrawTo, Conversation.sidesFor(from, redrawTo, rail.side)), false);
			}
			if (to > end) {
				var groups = rail.groups(), last = groups[groups.length - 1], redrawFrom = end - (last ? rail.postsIn(last) : 0);
				rail.end = to;
				rail.replace(last, Conversation.postsHtml(redrawFrom, to, Conversation.sidesFor(Conversation.startFrom, to, rail.side)), true);
			}
			if (place) rail.restore(place);
			Conversation.postsDrawn(Conversation.startFrom, rail.end);
		},

		// The elements in #cPosts that hold posts: post groups, and posts shown collapsed.
		groups: function() {
			var children = getById("cPosts").childNodes, groups = [];
			for (var i = 0; i < children.length; i++) if (children[i].nodeType == 1 && children[i].tagName.toLowerCase() == "div") groups.push(children[i]);
			return groups;
		},

		postsIn: function(group) {
			var all = group.querySelectorAll("[id^='p']"), n = /^p\d+$/.test(group.id) ? 1 : 0;
			for (var i = 0; i < all.length; i++) if (/^p\d+$/.test(all[i].id)) n++;
			return n;
		},

		// Draw html in place of a post group (and the <hr/> before it), or at the start or end of the posts if there isn't
		// one.
		replace: function(group, html, atEnd) {
			var cPosts = getById("cPosts"), marker = document.createElement("div");
			if (group) {
				var hr = group.previousSibling;
				while (hr && hr.nodeType != 1) hr = hr.previousSibling;
				if (hr && hr.tagName.toLowerCase() != "hr") hr = null;
				cPosts.insertBefore(marker, hr || group);
				if (hr) cPosts.removeChild(hr);
				cPosts.removeChild(group);
			}
			else if (atEnd) cPosts.appendChild(marker);
			else cPosts.insertBefore(marker, cPosts.firstChild);
			marker.insertAdjacentHTML("beforebegin", html);
			cPosts.removeChild(marker);
		},

		// Remember where the post at the top of the screen is, so restore() can keep it there while the posts change.
		place: function() {
			var rail = Conversation.navs.rail, els = rail.elements();
			if (!els.length) return null;
			var el = els[Math.min(els.length - 1, rail.search(els, function(r) {return r.bottom > 40;}))];
			return {id: el.id, top: el.getBoundingClientRect().top};
		},
		restore: function(place) {
			var el = place && getById(place.id);
			if (el) window.scrollBy(0, el.getBoundingClientRect().top - place.top);
		},

		// Make sure all the posts in the stream are in the post cache, then draw them again (unless dontDisplay).
		reload: function(dontDisplay) {
			var rail = Conversation.navs.rail;
			rail.end = Math.min(rail.end, Conversation.postCount);
			Conversation.startFrom = Math.min(Conversation.startFrom, rail.end);
			rail.fetch(Conversation.startFrom, rail.end, function() {
				if (!dontDisplay) Conversation.displayPosts();
			});
		},

		// New and edited posts (from checking for them). Edited ones in the stream are drawn again. New ones are added to
		// the end if the stream reaches it; the user reads them by scrolling down. Returns true if there are new posts.
		newPosts: function(result, oldPostCount) {
			var rail = Conversation.navs.rail, count = Conversation.postCount;

			// Posts have been deleted forever, and we don't know which: get the stream again (the post at the top of the
			// screen stays where it is, if it's still there).
			if (count < oldPostCount) {
				rail.cancel();
				rail.shifts++;
				Conversation.posts = [];
				rail.reload();
				return false;
			}

			if (count > oldPostCount && Conversation.posts[count - 1]) eso.conversation.lastPostTime = Conversation.posts[count - 1].time;
			for (var i = oldPostCount; i < count; i++) if (Conversation.posts[i]) Conversation.posts[i].animateNew = true;
			var edited = false, grow = rail.end >= oldPostCount && count > oldPostCount;
			for (var i in result.newPosts) if (i >= Conversation.startFrom && i < Math.min(rail.end, oldPostCount)) edited = true;
			if (!edited && !grow) rail.show();
			// (Drawing them again needs the posts around them, which might not be in the cache: the server drew them.)
			else rail.fetch(Conversation.startFrom, rail.end, function() {
				if (!edited) rail.extend(Conversation.startFrom, Conversation.postCount);
				else {
					if (grow) rail.end = Conversation.postCount;
					Conversation.displayPosts();
				}
			});
			return count > oldPostCount;
		},

		setClass: function(element, name, on) {
			var padded = " " + element.className + " ", has = padded.indexOf(" " + name + " ") != -1;
			if (on && !has) element.className = (element.className + " " + name).replace(/^\s+/, "");
			else if (!on && has) element.className = padded.replace(" " + name + " ", " ").replace(/^\s+|\s+$/g, "");
		},

		at: function() {
			var rail = Conversation.navs.rail;
			return rail.pending !== null ? rail.pending : rail.current;
		},
		top: function() {return getById("cPosts");},
		bottom: function() {return getById("cReplyArea");}
	}
},

// Initialize the pagination bars: add click and mouse handling events.
initPagination: function() {
	
	// Loop through the bars and create an easy-to-access array of their child elements
	paginations = [getById("pagination"), getById("paginationBottom")];
	for (var i in paginations) {
		var pg = {
			"bar": paginations[i],
			"viewingPosts": getElementsByClassName(paginations[i], "viewing")[0],
			"middle": getElementsByClassName(paginations[i], "middle")[0],
			"previous": getElementsByClassName(paginations[i], "previous")[0],
			"first": getElementsByClassName(paginations[i], "first")[0],
			"last": getElementsByClassName(paginations[i], "last")[0],
			"next": getElementsByClassName(paginations[i], "next")[0],
			"unread": getElementsByClassName(paginations[i], "unread")[0],
			"from": getElementsByClassName(paginations[i], "pgFrom")[0],
			"to": getElementsByClassName(paginations[i], "pgTo")[0],
			"count": getElementsByClassName(paginations[i], "pgCount")[0]
		};
		// Disable selection on the handle.
		pg.viewingPosts.onselectstart = function() {return false;};
		pg.viewingPosts.unselectable = "on";
		pg.viewingPosts.style.MozUserSelect = "none";
		
		// Add some mouse handlers.
		pg.middle.onclick = Conversation.jumpTo;
		pg.unread.onclick = function() {Conversation.moveTo(Conversation.lastRead, null, "landmark");};
		pg.viewingPosts.onmousedown = Conversation.mouseDown;
		pg.viewingPosts.onmouseup = Conversation.mouseUp;

		// Add touch handlers for mobile support.
		pg.viewingPosts.addEventListener("touchstart", Conversation.touchStart, false);
		pg.viewingPosts.addEventListener("touchmove", Conversation.touchMove, false);
		pg.viewingPosts.addEventListener("touchend", Conversation.touchEnd, false);
		
		// When the mouse is over viewingPosts or unread, prevent the jumpTo click from being activated.
		Conversation.disableJumpTo = false;
		pg.viewingPosts.onmouseover = pg.unread.onmouseover = function(){Conversation.disableJumpTo=true;};
		pg.viewingPosts.onmouseout = pg.unread.onmouseout = function(){Conversation.disableJumpTo=false;};
		
		// Add click events to the buttons.
		pg.previous.onclick = Conversation.prevPage;
		pg.next.onclick = Conversation.nextPage;
		pg.first.onclick = Conversation.firstPage;
		pg.last.onclick = Conversation.lastPage;
		Conversation.paginations[i] = pg;
	}
	
	// Make sure we have the handle/unread position/width.
	Conversation.handlePos = parseFloat(Conversation.paginations[0].viewingPosts.style.marginLeft);
	Conversation.handleWidth = parseFloat(Conversation.paginations[0].viewingPosts.style.width);
	Conversation.unreadWidth = parseFloat(Conversation.paginations[0].unread.style.width);
	
	// Add document mouse handlers.
	document.onmousemove = Conversation.mouseMove;
	document.onmouseup = Conversation.mouseUp;
},

// Initialize the reply section: disable/enable buttons, add click events, etc.
initReply: function() {
	
	Conversation.editingReply = false;
	
	// Disable the "post reply" button if there's not a draft. Disable the save draft button regardless.
	if (!getById("reply-textarea").value) {disable(getById("postReply")); disable(getById("discardDraft"));}
	disable(getById("saveDraft"));
	
	// Add event handlers on the textarea to enable/disable buttons.
	getById("reply-textarea").onkeyup = function onkeyup() {
		if (this.value) {enable(getById("saveDraft")); enable(getById("postReply")); Conversation.editingReply = true;}
		else {disable(getById("saveDraft")); disable(getById("postReply")); Conversation.editingReply = false;}
	};
	getById("reply-previewCheckbox").checked = false;
	
	// Add click events to the buttons.
	if (getById("saveDraft")) getById("saveDraft").getElementsByTagName("input")[0].onclick = function onclick() {Conversation.saveDraft(); return false;};
	if (getById("discardDraft")) getById("discardDraft").getElementsByTagName("input")[0].onclick = function onclick() {Conversation.discardDraft(); return false;};
	if (getById("postReply")) getById("postReply").getElementsByTagName("input")[0].onclick = function onclick() {
		if (Conversation.id) Conversation.addReply();
		else Conversation.startConversation();
		return false;
	};
	
	// Register the Ctrl+Enter shortcut.
	getById("reply-textarea").onkeypress = function onkeypress(e) {
		if (!e) e = window.event;
		if (e.ctrlKey && e.keyCode == 13) {
			if (Conversation.editingReply) {
				if (Conversation.id) Conversation.addReply();
				else Conversation.startConversation();
			}
			return false;
		}
	}

	Conversation.initEditArea("reply");
},

// Reload the conversation post display, starting from a specific post.
reloadPosts: function(startFrom, scrollTo, dontDisplay, move) {

	if (Conversation.nav.stream) return Conversation.nav.reload(dontDisplay);
	
	// Make sure startFrom is a number within range.
	startFrom = Math.max(0, Math.min(Conversation.postCount, parseInt(startFrom)));

	// Prevent generating negative limits.
	if (startFrom >= Conversation.postCount) {
		startFrom = Conversation.lastStart();
		end = Conversation.postCount;
	}
	
	// Update the address and history.
	Conversation.setStartFrom(startFrom, move);
	
	// Do we need to make an ajax request to get more post information?
	// Within the posts we will be viewing, what are the first and last ones we _don't_ have? We'll need to fetch those.
	var min, max;
	maxPost = Math.min(startFrom + eso.postsPerPage, Conversation.postCount);
	for (var i = startFrom; i < maxPost; i++) {
		if (typeof Conversation.posts[i] == "undefined") {
			if (typeof min == "undefined") min = i;
			max = i;
		}
	}
	
	// If we do need to fetch some posts from the server...
	if (typeof min != "undefined") {
			
		// Make the ajax request.
		Ajax.request({
			"url": eso.baseURL + "ajax.php?controller=conversation",
			"success": function() {
				// Update our post cache with this new data.
				if (posts = this.result) for (var i in posts) Conversation.posts[i] = posts[i];

				// Only update the post display if the first/last post numbers of these ajax results are consistent with 
				// where we should be viewing. (Prevents blank display when a user clicks 'Next' or 'Previous' multiple 
				// times in a row.)
				if (min >= Conversation.startFrom && max <= Conversation.startFrom + eso.postsPerPage && !dontDisplay) Conversation.displayPosts(scrollTo);
			},
			"post": "action=getPosts&id=" + Conversation.id + "&start=" + min + "&end=" + max + (Conversation.updateLastRead ? "&updateLastRead=" + maxPost : "")
		});
	
	}
	// If we don't need to get any more data, just display the data we already have.
	else {
		if (!dontDisplay) Conversation.displayPosts(scrollTo);
		
		// Update the user's last read post if necessary.
		if (Conversation.updateLastRead) {
			Ajax.request({
				"url": eso.baseURL + "ajax.php?controller=conversation",
				"post": "action=updateLastRead&id=" + Conversation.id + "&updateLastRead=" + maxPost
			});
		}
	}
	Conversation.updateLastRead = false;
},

// Update the timestamps in posts.
updatePostTimes: function() {
	Conversation.posts.forEach(function(post) {
		// Find the post's timestamp
		var timestamp = document.querySelector("#p" + post.id + " .pTime a");
		if (timestamp) timestamp.textContent = relativeTime(post.time); // Update the relative time
	});
},

// Change and save a guest's avatar alignment.
changeAvatarAlignment: function(alignment) {
	eso.avatarAlignment = alignment;
	if (Conversation.nav.stream) {
		Conversation.nav.side = Conversation.startSide(Conversation.startFrom);
		Conversation.reloadPosts();
	}
	else Conversation.moveTo(Conversation.startFrom);
	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=conversation",
		"post": "action=saveAvatarAlignment&avatarAlignment=" + alignment,
		"background": true
	});
},

// Check if there are any new posts in the conversation, and update the conversation display as appropriate.
checkForNewPosts: function() {
	if (Conversation.editingPosts > 0) return false;
	// Ensure postCount is a valid number before using it
	var postCount = parseInt(Conversation.postCount) || 0;
	// If we're viewing the last post, the new posts will be shown, so the server can mark them as read. (Not with the
	// side rail: they're added below, and marked as read when the user scrolls to them.)
	var showing = Conversation.startFrom + eso.postsPerPage >= postCount && postCount > 0 && !Conversation.nav.stream;
	return {
		"url": eso.baseURL + "ajax.php?controller=conversation",
		"post": "action=getNewPosts&id=" + Conversation.id + "&lastActionTime=" + Conversation.lastActionTime + (showing ? "&oldPostCount=" + postCount : "")
	};
},

// Update the conversation display with the result of checking for new posts. Returns true if posts were added or removed
showNewPosts: function(result) {
	if (!result) return false;

	// Update the eso 'clock'.
	eso.time = result.time;
	
	// Update the timestamps in posts.
	Conversation.updatePostTimes();
	
	// If there are no updated or new posts, there's nothing else to do.
	if (!result.newPosts) return false;
	
	// Update our post cache with the new posts.
	for (var i in result.newPosts) Conversation.posts[i] = result.newPosts[i];
	var oldPostCount = Conversation.postCount;
	Conversation.postCount = result.postCount;
	Conversation.lastActionTime = result.lastActionTime;
	var newPosts = Conversation.postCount - oldPostCount;

	if (Conversation.nav.stream) return Conversation.nav.newPosts(result, oldPostCount);
	
	// Handle permanently deleted posts (when postCount decreases)
	if (newPosts < 0) {
		// When posts are permanently deleted, we need to reload the current view
		// because we don't know which specific post was deleted and indices may have shifted
		// Remove posts beyond the new count from cache
		for (var i = Conversation.postCount; i < oldPostCount; i++) {
			delete Conversation.posts[i];
		}
		// Clear the current view range to force reload with correct indices
		var currentViewStart = Conversation.startFrom;
		var currentViewEnd = Math.min(Conversation.startFrom + eso.postsPerPage, Conversation.postCount);
		for (var i = currentViewStart; i < currentViewEnd; i++) {
			delete Conversation.posts[i];
		}
		// Adjust startFrom if we're now past the end
		if (Conversation.startFrom >= Conversation.postCount && Conversation.postCount > 0)
			Conversation.setStartFrom(Conversation.lastStart());
		// Reload the current view to get posts with correct indices
		Conversation.reloadPosts(Conversation.startFrom, null, false);
		return true; // Don't continue with normal new posts handling
	}
	
	// Store the current position of the bottom pagination bar within the browser's window so it won't move
	// when changing the post area HTML.
	Conversation.holdPlace();
	
	// Mark the new posts for animation.
	for (var i = oldPostCount; i < Conversation.postCount; i++) Conversation.posts[i].animateNew = true;
	
	// If we were viewing the last post, move to the _new_ last post. (Not as pages: the new posts fill the page the user
	// is reading, and any that don't fit go on the next page.)
	if (Conversation.startFrom + eso.postsPerPage >= oldPostCount && !Conversation.nav.paged) {

		// If the amount of new posts is greater than the posts per page, go to the first new post.
		if (newPosts > eso.postsPerPage) Conversation.moveTo(oldPostCount, "top");
		
		// If we're _just_ on the edge of the conversation, move forward the amount of new posts
		else if (Conversation.startFrom + eso.postsPerPage <= Conversation.postCount) Conversation.moveTo(Conversation.postCount - eso.postsPerPage, "newReply");
		
		// Otherwise, just display from where we currently are.
		else Conversation.moveTo(Conversation.startFrom);
	
	} else Conversation.moveTo(Conversation.startFrom);
	
	// If there were only edited posts, check less often. If there were new ones, check sooner.
	return newPosts > 0;
},

// Deleted and hidden posts are shown collapsed, outside of any post 'group'.
isCollapsed: function(post) {
	return post.deleteMember || post.hidden;
},

// The side the first post's avatar goes on, showing posts from startFrom (the same as the server's).
startSide: function(startFrom) {
	switch (eso.avatarAlignment || "alternate") {
		case "alternate": return startFrom % 2 ? "l" : "r";
		case "right": return "r";
		case "left": return "l";
	}
	return false;
},

// Work out which side each post's avatar goes on (as if hidden posts were shown), from post `from` - whose avatar goes on
// `side` - to before `to`. With alternating avatars, the side swaps when the member changes; deleted posts don't have
// one. Returns {post index: side}, and as "next", the side the post at `to` would get.
sidesFor: function(from, to, side) {
	var sides = {};
	for (var k = from; k < to; k++) {
		var post = Conversation.posts[k], next = Conversation.posts[k + 1];
		if (typeof post == "undefined") continue;
		sides[k] = side;
		if (eso.avatarAlignment == "alternate" && typeof next != "undefined" && next.name != post.name) side = side == "r" ? "l" : "r";
	}
	sides.next = side;
	return sides;
},

// Where the posts on the page end (just after the last one).
viewEnd: function() {
	if (Conversation.nav.stream) return Conversation.nav.end;
	return Math.min(Conversation.startFrom + eso.postsPerPage, Conversation.postCount);
},

// Update the post area with new post HTML.
displayPosts: function(scrollTo) {
	var from = Conversation.startFrom, to = Conversation.viewEnd(), nav = Conversation.nav;
	var place = nav.stream ? nav.place() : null;
	getById("cPosts").innerHTML = Conversation.postsHtml(from, to, Conversation.sidesFor(from, to, nav.stream ? nav.side : Conversation.startSide(from)));
	if (place) nav.restore(place);
	Conversation.postsDrawn(from, to, scrollTo);
},

// Get the HTML for the posts from `from` to before `to`, with their avatars on `sides` (see sidesFor). Posts in a row by
// the same member are drawn as one 'group', so from and to have to be where groups start and end: the start or end of
// the posts on the page, or of a group in them.
postsHtml: function(from, to, sides) {
	var lo = Conversation.startFrom, hi = Conversation.viewEnd(), side = false;
	var html = [];

	for (var k = from; k < to; k++) {

		// Hmmm... missing data!
		if (typeof Conversation.posts[k] == "undefined") {
			html.push("<div class='p deleted'><div class='hdr'><h3>", eso.language["Missing data"], "</h3></div></div>");
			continue;
		}

		var post = Conversation.posts[k];
		var singlePost = false; // If this post is the only consecutive one by the same member.
		side = sides[k];

		var join = "";
		if (Conversation.isCollapsed(post)) {
			var prev = k != lo ? Conversation.posts[k - 1] : undefined, next = k != hi - 1 ? Conversation.posts[k + 1] : undefined;
			if (typeof prev != "undefined" && prev.name == post.name && !Conversation.isCollapsed(prev)) join += " joinAbove";
			if (typeof next != "undefined" && next.name == post.name) join += " joinBelow";
		}

		// If this post is deleted...
		if (post.deleteMember) {
			html.push("<hr/><div class='p deleted", join, "' id='p", post.id, "'><div class='hdr'>",
				post.canEdit ? "<div class='showHide " + (side != "l" ? "onLeft" : "onRight") + "'>" + window[!post.body ? "makeShowDeletedLink" : "makeHideDeletedLink"](post.id) + "</div>" : "",
				"<div class='pInfo'>",
				"<h3>" + post.name + "</h3> ",
				"<span title='", post.date, "' class='pTime'><a href='", makePermalink(post.id), "'>", relativeTime(post.time), "</a></span> ",
				"<span>", makeDeletedBy(post.deleteMember), "</span> ",
				"</div>",
				"<div class='controls'>");
			if (post.canEdit) html.push("<span>", makeRestoreLink(post.id), "</span> ");
			for (var i in post.controls) html.push(post.controls[i], " ");
			html.push("</div></div>");
			if (post.body) html.push("<div class='body'>", post.body, "</div>");
			html.push("</div>");
			continue;
		}

		// If this post is hidden from the user...
		if (post.hidden) {
			var toggle = "<div class='showHide " + (side != "l" ? "onLeft" : "onRight") + "'>" + (post.hiddenByUser ? makeUnhideLink(post.id) : window[!post.body ? "makeShowHiddenLink" : "makeHideHiddenLink"](post.id)) + "</div>";
			html.push("<hr/><div class='p hiddenPost", join, "' id='p", post.id, "'><div class='hdr'>",
				toggle,
				"<div class='pInfo'>",
				"<h3>" + post.name + "</h3> ",
				"<span title='", post.date, "' class='pTime'><a href='", makePermalink(post.id), "'>", relativeTime(post.time), "</a></span> ",
				"<span>", makeHiddenBy(post.hidden), "</span> ",
				"</div>",
				"</div>");
			if (post.body) html.push("<div class='body'>", post.body, "</div>");
			html.push("</div>");
			continue;
		}

		// If the post before this one is by a different member to this one, start a new post 'group'.
		if (k == lo || typeof Conversation.posts[k - 1] == "undefined" || Conversation.posts[k - 1]["name"] != post.name || Conversation.isCollapsed(Conversation.posts[k - 1])) {
			html.push("<hr/><div class='p "); if (side) html.push(side); html.push(" c", post.color, "'");
			
			// If this post is in its own group, assign the ID to the whole post (not just the post 'part').
			if (k == hi - 1 || typeof Conversation.posts[k + 1] == "undefined" || Conversation.posts[k + 1]["name"] != post.name || Conversation.isCollapsed(Conversation.posts[k + 1])) {
				singlePost = true;
				html.push(" id='p", post.id, "'");
			}
			
			html.push("><div class='parts'>");
		}

		// Regardless of post 'groups', output this individual post.
		html.push("<div", (!singlePost ? " id='p" + post.id + "'" : ""), ">",
			"<div class='hdr'>");
		if (side) html.push("<div class='thumb'>", makeMemberLink(post.memberId, "<img src='" + (post.thumb || ("skins/" +  eso.skin + "/" + eso.avatarThumb)) + "' alt=''/>"), "</div>");
		if (eso.user) html.push("<div class='showHide ", side != "l" ? "onLeft" : "onRight", "'>", makeHideLink(post.id), "</div>");
		html.push("<div class='pInfo'>");
		html.push("<h3>", makeMemberLink(post.memberId, post.name), "</h3> ",
			"<span title='", post.date, "' class='pTime'><a href='", makePermalink(post.id), "'>", relativeTime(post.time), "</a></span> ");
		if (post.editTime) html.push("<span id='editedBy'>", makeEditedBy(post.editMember, relativeTime(post.editTime)), "</span> ");
		// Output the member's account.
		if (post.accounts.length > 0) {
			html.push("<span><select onchange='Conversation.changeMemberGroup(", post.memberId, ",this.value)' name='group'>");
			for (var i in post.accounts) {
				html.push("<option value='", post.accounts[i], "'");
				if (post.accounts[i] == post.account) html.push(" selected='selected'");
				html.push(">", eso.language[post.accounts[i]], "</option>");
			}
			html.push("</select></span> ");
		} else if (post.account != "Member") html.push("<span>", eso.language[post.account], "</span> ");
		// Other post details.
		if (post.lastAction) html.push("<span>", makeLastAction(post.lastAction), "</span> ");
		for (var i in post.info) html.push("<span>", post.info[i], "</span> ");
		// Post controls.
		html.push("</div><div class='controls'>");
		if (getById("reply")) html.push(makeQuoteLink(post.id), " ");
		if (post.canEdit) html.push(makeEditLink(post.id), " ");
		for (var i in post.controls) html.push(post.controls[i], " ");
		html.push("</div></div><div class='body'>", post.body, "</div></div>");

		// If the post after this one is by a different member to this one, end the post 'group'.
		if (k == hi - 1 || typeof Conversation.posts[k + 1] == "undefined" || Conversation.posts[k + 1]["name"] != post.name || Conversation.isCollapsed(Conversation.posts[k + 1])) {
			html.push("</div>"); if (side) html.push("<div class='avatar'>", makeMemberLink(post.memberId, "<img src='" + (post.avatar || ("skins/" + eso.skin + "/" + (side == "l" ? eso.avatarLeft : eso.avatarRight))) + "' alt=''/>"), "</div>");
			html.push("<div class='clear'></div></div>");
		}
	}

	return html.join("");
},

// After drawing posts (from `from` to before `to`), set up links in them, animate new ones, and scroll (see scrollTo).
postsDrawn: function(from, to, scrollTo) {

	// Loop through all post links (i.e. "go to this post" links) and add a click handler to check if the post they are
	// directed at is in the current conversation post cache. If it is, go to it without loading the page.
	var postLinks = getElementsByClassName(getById("cPosts"), "postLink");
	for (var i = 0; i < postLinks.length; i++) {
		var linkParts = postLinks[i].href.split("/");
		// If we can get a proper postId from the link...
		if (postLinks[i].postId = parseInt(linkParts[linkParts.length - 2])) {
			postLinks[i].onclick = function onclick() {
				for (var i in Conversation.posts) {
					if (Conversation.posts[i].id == this.postId) {
						if (Conversation.nav.stream) Conversation.moveTo(i, "top", "jump");
						// If the post is on the current page, scroll up to it.
						else if (getById("p" + this.postId)) Conversation.scrollTo(getById("p" + this.postId).offsetTop);
						// Otherwise, move the pagination to where this post is. (As pages, to the page it's on, and
						// scroll to it there.)
						else Conversation.moveTo(i, Conversation.nav.paged ? "p" + this.postId : "top", "jump");
						return false;
					}
				}
			}
		}
	}
	
	// Run the IE6 PNG transparency script (because we have updated the page content.)
	if (isIE6 && supersleight) {
		supersleight.limitTo("cPosts");
		supersleight.run();
	}
	
	// Scroll to the bottom if necessary (we have to do this before animation of the posts).
	if (scrollTo == "bottom") {
		Conversation.scrollTo(scrollTo);
		scrollTo = undefined;
	}
	
	// Animate new posts.
	for (var i = from; i < to; i++) {
		if (Conversation.posts[i] && Conversation.posts[i].animateNew) {
			Conversation.animateNewPost(getById("p" + Conversation.posts[i].id));
			Conversation.posts[i].animateNew = false;
		}
	}
	
	Conversation.scrollTo(scrollTo);
	if (Conversation.nav.stream) Conversation.nav.update();
	Conversation.updateUnhideLink();
},

// Scroll to a specific position on the conversation page.
scrollTo: function(scrollTo) {
	if (typeof scrollTo == "undefined" || scrollTo == null) return false;
	Conversation.scrollDest = false;
	switch (scrollTo) {
		
		// Scroll to the top of the posts (the top pagination bar).
		case "top":
			if (getScrollTop() > getOffsetTop(Conversation.nav.top()) - 10)
				Conversation.scrollDest = getOffsetTop(Conversation.nav.top()) - 10;
			break;
		
		// Scroll to the bottom of the posts (the bottom pagination bar).
		case "bottom":
			if (getScrollTop() < getOffsetTop(Conversation.nav.bottom()) + Conversation.nav.bottom().offsetHeight + 10 - getClientDimensions()[1])
				Conversation.scrollDest = getOffsetTop(Conversation.nav.bottom()) + Conversation.nav.bottom().offsetHeight + 10 - getClientDimensions()[1];
			break;
		
		// Scroll back to where the bottom pagination bar was on the screen (when content height above it changes).
		case "pagination":
			window.scroll(0, getOffsetTop(Conversation.nav.bottom()) - Conversation.scrollStart);
			return;
			
		// Same as above.
		case "newReply":
			if (Conversation.postCount <= eso.postsPerPage) return;
			window.scroll(0, getOffsetTop(Conversation.nav.bottom()) - Conversation.scrollStart);
			return;
			
		// Scroll to the reply area.
		case "reply":
			Conversation.scrollDest = getOffsetTop(getById("reply")) + getById("reply").offsetHeight - getClientDimensions()[1] + 10;
			break;
			
		default:
			// A post ("p" and its ID).
			if (/^p\d+$/.test(scrollTo)) {
				if (getById(scrollTo)) Conversation.scrollDest = getOffsetTop(getById(scrollTo)) - 10;
			}
			else Conversation.scrollDest = parseInt(scrollTo);
	}
	// Animate the scroll.
	if (Conversation.scrollDest) animateScroll(Conversation.scrollDest);
},

// On page exit, display a confirmation message if the user is editing posts or hasn't saved their reply.
beforeUnload: function onbeforeunload() {
	if (Conversation.editingPosts > 0) return eso.language["confirmLeave"];
	else if (Conversation.editingReply) return eso.language["confirmDiscard"];
},

// Start dragging the pagination bar.
mouseDown: function(e) {
	if (!e) e = window.event;
	document.body.style.cursor = "col-resize";
	Conversation.draggingHandle = this;
	Conversation.mouseStart = e.clientX;
	Conversation.marginLeft = parseFloat(Conversation.paginations[0].viewingPosts.style.marginLeft);
	Conversation.holdPlace();
	if (Conversation.paginationAnimation) Conversation.paginationAnimation.stop();
},

// Stop dragging the pagination bar.
mouseUp: function(e) {
	if (!e) e = window.event;
	document.body.style.cursor = "auto";
	if (Conversation.draggingHandle) 
		Conversation.moveToPercent(parseFloat(Conversation.paginations[0].viewingPosts.style.marginLeft), Conversation.draggingHandle == Conversation.paginations[1].viewingPosts ? "pagination" : null, "jump");
	Conversation.draggingHandle = false;
	Conversation.mouseStart = null;
},

// Drag the handle of the pagination bar.
mouseMove: function(e) {
	if (!e) e = window.event;
	if (Conversation.draggingHandle && e.clientX) {
		// Work out the pagination handle's position in terms of %.
		var offsetPixels = e.clientX - Conversation.mouseStart;
		var offsetPercent = (offsetPixels / Conversation.paginations[0].middle.offsetWidth) * 100;
		Conversation.moveHandle(parseFloat(Conversation.marginLeft) + offsetPercent);
		
		// Update the numbers in '1-20 of 38 posts'.
		var startFrom = Math.round(parseFloat(Conversation.paginations[0].viewingPosts.style.marginLeft)
			* (Conversation.postCount - eso.postsPerPage) / Math.max(100 - Conversation.handleWidth, 1));
		for (var i in Conversation.paginations) {
			Conversation.paginations[i].from.innerHTML = Math.max(parseInt(startFrom) + 1, 1);
			Conversation.paginations[i].to.innerHTML = Math.min(Math.max(startFrom, 0) + eso.postsPerPage, Conversation.postCount);
			Conversation.paginations[i].viewingPosts.title = Conversation.paginations[i].viewingPosts.firstChild.innerHTML.replace(/<.+?>/g, "");
		}
	}
},

// Start dragging the pagination bar using touch.
touchStart: function(e) {
	if (e.touches.length === 1) {
		document.body.style.cursor = "col-resize";
		Conversation.draggingHandle = this;
		Conversation.mouseStart = e.touches[0].clientX;
		Conversation.marginLeft = parseFloat(Conversation.paginations[0].viewingPosts.style.marginLeft);
		Conversation.holdPlace();
		if (Conversation.paginationAnimation) Conversation.paginationAnimation.stop();
	}
},

// Drag the pagination bar handle using touch.
touchMove: function(e) {
	if (Conversation.draggingHandle && e.touches.length === 1) {
		var offsetPixels = e.touches[0].clientX - Conversation.mouseStart;
		var offsetPercent = (offsetPixels / Conversation.paginations[0].middle.offsetWidth) * 100;
		Conversation.moveHandle(parseFloat(Conversation.marginLeft) + offsetPercent);

		// Update the numbers in '1-20 of 38 posts'.
		var startFrom = Math.round(parseFloat(Conversation.paginations[0].viewingPosts.style.marginLeft)
			* (Conversation.postCount - eso.postsPerPage) / Math.max(100 - Conversation.handleWidth, 1));
		for (var i in Conversation.paginations) {
			Conversation.paginations[i].from.innerHTML = Math.max(parseInt(startFrom) + 1, 1);
			Conversation.paginations[i].to.innerHTML = Math.min(Math.max(startFrom, 0) + eso.postsPerPage, Conversation.postCount);
			Conversation.paginations[i].viewingPosts.title = Conversation.paginations[i].viewingPosts.firstChild.innerHTML.replace(/<.+?>/g, "");
		}

        e.preventDefault(); // Prevent scrolling the page while dragging.
	}
},

// Stop dragging the pagination bar using touch.
touchEnd: function(e) {
	if (!e) e = window.event;
	document.body.style.cursor = "auto";
	if (Conversation.draggingHandle) {
		Conversation.moveToPercent(parseFloat(Conversation.paginations[0].viewingPosts.style.marginLeft), Conversation.draggingHandle == Conversation.paginations[1].viewingPosts ? "pagination" : null, "jump");
	}
	Conversation.draggingHandle = false;
	Conversation.mouseStart = null;
},

// Animate the pagination bar moving and resizing.
animatePagination: function() {
	if (this.paginationAnimation) this.paginationAnimation.stop();
	(this.paginationAnimation = new Animation(function(data) {
		Conversation.moveHandle(data[0]);
		Conversation.resizeHandle(data[1]);
		Conversation.resizeUnread(data[2]);
	}, {
		begin: [parseFloat(this.paginations[0].viewingPosts.style.marginLeft), parseFloat(this.paginations[0].viewingPosts.style.width), parseFloat(this.paginations[0].unread.style.width)],
		end: [this.handlePos, this.handleWidth, this.unreadWidth]
	})).start();
},

// Move the handle to a specific position - update the handle's marginLeft/Right.
moveHandle: function(marginLeft) {
	marginLeft = Math.max(0, Math.min(100 - parseFloat(this.paginations[0].viewingPosts.style.width), marginLeft));
	var marginRight = 100 - marginLeft - parseFloat(this.paginations[0].viewingPosts.style.width);
	for (var i in Conversation.paginations) {
		Conversation.paginations[i].viewingPosts.style.marginLeft = marginLeft + "%";
		Conversation.paginations[i].viewingPosts.style.marginRight = marginRight + "%";
	}
},

// Resize the handle - change the handle's width.
resizeHandle: function(width) {
	width = Math.max(0, Math.min(100, width));
	for (var i in Conversation.paginations) Conversation.paginations[i].viewingPosts.style.width = width + "%";
},

// Resize the unread area.
resizeUnread: function(width) {
	width = Math.max(0, Math.min(100, width));
	for (var i in Conversation.paginations) {
		Conversation.paginations[i].unread.style.marginLeft = (100 - width) + "%";
		Conversation.paginations[i].unread.style.width = width + "%";
	}
},

// Go to the next page.
nextPage: function() {
	if (!this.className || this.className.indexOf("disabled") == -1)
		Conversation.moveTo(Math.min(Conversation.startFrom + eso.postsPerPage, Conversation.postCount - 1), "top");
	return false;
},

// Go to the previous page.
prevPage: function() {
	if (!this.className || this.className.indexOf("disabled") == -1) {
		Conversation.holdPlace();
		Conversation.moveTo(Math.max(0, Conversation.startFrom - eso.postsPerPage), this == Conversation.paginations[1].previous ? "pagination" : "bottom");
	}
	return false;
},

// Go to the first page.
firstPage: function() {
	Conversation.moveTo(0, "top", "landmark");
	return false;
},

// Go to the last page.
lastPage: function() {
	Conversation.holdPlace();
	Conversation.moveTo(Conversation.lastStart(), this == Conversation.paginations[1].last ? "pagination" : "bottom", "landmark");
	return false;
},

// Jump to a specific position on the pagination bar. Works out what post number is associated with the pixel position 
// on the bar.
jumpTo: function(e) {
	if (!e) e = window.event;
	
	// If the user is clicking on the unread link or dragging the viewing area, we have no business here!
	if (Conversation.disableJumpTo) return false;
	
	// Where did the user click in terms of pixels and percent?
	var pixels = e.clientX - Conversation.paginations[0].middle.offsetLeft;
	var clickPercent = (pixels / Conversation.paginations[0].middle.offsetWidth) * 100;
	
	// Move the handle so its middle is where the user clicked.
	var startFromPercent = Math.max(0, Math.min(100 - Conversation.handleWidth, clickPercent - Conversation.handleWidth / 2));
	Conversation.holdPlace();
	Conversation.moveToPercent(startFromPercent, this == Conversation.paginations[1].middle ? "pagination" : null, "jump");
},

// Move to a specific position. Takes care of the navigation, history, and reloading the posts. move is how the user
// moved, if it was a jump ("jump" or "landmark" - see navs).
moveTo: function(startFrom, scrollTo, move) {
	if (Conversation.nav.moveTo) return Conversation.nav.moveTo(startFrom, scrollTo, move);
	startFrom = parseInt(startFrom) || 0;
	if (Conversation.nav.paged) startFrom = Conversation.pageStart(startFrom);
	window[Conversation.postCount ? "show" : "hide"](getById("cBody"));
	
	// Check if we're editing any posts - if we are, confirm it with the user.
	if (Conversation.editingPosts > 0 && !confirm(Conversation.beforeUnload())) startFrom = Conversation.startFrom;
	else Conversation.editingPosts = 0;

	Conversation.updateBack(startFrom, move);

	// Are we overlapping the unread section?
	if (Math.min(startFrom + eso.postsPerPage, Conversation.postCount) > Conversation.lastRead) {
		Conversation.lastRead = Math.min(startFrom + eso.postsPerPage, Conversation.postCount);
		Conversation.updateLastRead = true;
	}
	
	Conversation.nav.show(startFrom);
	
	// Update the posts that are displaying.
	Conversation.reloadPosts(startFrom, scrollTo, false, move);
},

// Move to a specific post, but work out what post from a position (percent) in the bar.
moveToPercent: function(startFromPercent, scrollTo, move) {
	var postNum = Math.round(startFromPercent * (Conversation.postCount - eso.postsPerPage) / Math.max(100 - Conversation.handleWidth, 1));
	Conversation.moveTo(postNum, scrollTo, move);
},

// If the user hasn't disabled external link warnings, confirm before clicking on the link.
externalLink: function onclick() {
	if (typeof eso != "undefined" && eso.disableLinkAlerts) return;
	else return confirm(eso.language["confirmExternalLink"]);
},

// Add a reply.
addReply: function() {
	content = getById("reply-textarea").value;
	
	// Disable the reply/draft buttons.
	disable(getById("postReply")); disable(getById("saveDraft"));
	
	// What is the last post in the conversation we have data for? We'll need to get any posts we don't have.
	var max = 0;
	for (var i in Conversation.posts) {
		i = parseInt(i) + 1;
		if (i > max) max = i;
	}
	
	// Make the ajax request.
	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=conversation",
		"post": "action=addReply&id=" + Conversation.id + "&content=" + encodeURIComponent(content) + "&postCount=" + Conversation.postCount + "&haveDataUpTo=" + max,
		"success": function() {			
			// If there are messages, enable the reply/draft buttons and don't continue.
			if (this.messages) {
				enable(getById("postReply")); enable(getById("saveDraft"));
				return;
			}
			
			// Hide messages which may have been previously triggered.
			Messages.hideMessage("waitToReply");
			Messages.hideMessage("emptyPost");
			
			// Hide the draft label, clear the textarea, and initialize the reply area again.
			hide(getElementsByClassName(getById("cLabels"), "draft")[0]);
			Conversation.setContent("reply", "");
			Conversation.togglePreview("reply", false);
			Conversation.initReply();
				
			// Update our post cache with the posts that were returned.
			for (var i in this.result.posts) Conversation.posts[i] = this.result.posts[i];
			oldPostCount = Conversation.postCount;
			Conversation.postCount = this.result.postCount;
			Conversation.lastActionTime = eso.time = this.result.lastActionTime;
			newPosts = Conversation.postCount - oldPostCount;
			Conversation.holdPlace();
				
			// Mark the new posts for animation.
			for (i = oldPostCount; i < Conversation.postCount; i++) Conversation.posts[i].animateNew = true;

			// With a stream (the side rail), the reply area is only there once the stream reaches the end: add the new
			// posts to it, keeping the reply area where it is on the screen.
			if (Conversation.nav.stream) {
				eso.conversation.lastPostTime = Conversation.lastActionTime;
				if (Conversation.nav.end >= oldPostCount) {
					Conversation.nav.extend(Conversation.startFrom, Conversation.postCount, false);
					Conversation.scrollTo("pagination");
				}
				else Conversation.nav.moveTo(Conversation.postCount - 1, "end");
				Conversation.poller.start();
				return;
			}
				
			// Move the to last post.
			// If the amount of new posts is greater than the posts per page, go to the first new post.
			if (newPosts > eso.postsPerPage) Conversation.moveTo(oldPostCount);
			// If we're _just_ on the edge of the conversation, move forward the amount of new posts.
			else if (Conversation.startFrom + eso.postsPerPage <= Conversation.postCount) Conversation.moveTo(Conversation.lastStart(), "newReply");
			// Otherwise, just display from where we currently are.
			else Conversation.moveTo(Conversation.startFrom, "newReply");
			
			// Go back to checking for new posts often.
			Conversation.poller.start();
		}
	});
},

// Animate a new post (e.g. reply), fading it in and expanding its height from 0.
animateNewPost: function(post) {
	show(post, {animation: "collapse"});
},

// Animate a post expanding/shrinking to the correct height when being edited.
animateEditPost: function(post, startHeight) {
	var overflowDiv = createOverflowDiv(post);
	(overflowDiv.animation = new Animation(function(height, final) {
		overflowDiv.style.height = final ? "" : height + "px";
	}, {begin: startHeight, end: overflowDiv.offsetHeight})).start();
},

// Animate a post being deleted, shrinking it from its height when it was not deleted (startHeight).
animateDeletePost: function(post, startHeight) {
	post.style.overflow = "hidden";
	(post.animation = new Animation(function(height, final) {
		post.style.height = final ? "" : height + "px";
	}, {begin: startHeight, end: post.offsetHeight})).start();
},

// Start a new conversation.
startConversation: function(draft) {

	// Prepare the conversation data.
	var title = encodeURIComponent(getById("cTitle").placeholderFlag ? "" : getById("cTitle").value);
	var content = encodeURIComponent(getById("reply-textarea").value);
	var tags = encodeURIComponent(getById("cTags").placeholderFlag ? "" : getById("cTags").value);
	
	// Disable the post reply and save draft buttons.
	disable(getById("postReply")); disable(getById("saveDraft"));
	
	// Make the ajax request.
	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=conversation",
		"post": "action=startConversation&content=" + content + "&title=" + title + "&tags=" + tags + (draft ? "&draft=true" : ""),
		"success": function() {
			// If there was an error, enable the buttons.
			if (this.messages) {enable(getById("postReply")); enable(getById("saveDraft"));}
			// Otherwise, redirect to the new conversation page.
			else if (!this.messages && this.result.redirect) {
				Conversation.editingReply = false;
				document.location = this.result.redirect;
			}
		}
	});
},

// Confirm the deletion of the conversation.
deleteConversation: function onclick() {
	Dropdown.closeAll();
	return confirm(eso.language["confirmDeleteConversation"]);
},

// Copy the conversation's title.
copyTitle: function() {
	var title = getById("cTitle");
	return copyText(title.value || title.textContent);
},

// Save a draft.
saveDraft: function() {
	
	// If this is a new conversation, just use the startConversation function
	if (!Conversation.id) {
		Conversation.startConversation(true);
		return;
	}
	// Make the ajax request.
	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=conversation",
		"post": "action=saveDraft&id=" + Conversation.id + "&content=" + encodeURIComponent(getById("reply-textarea").value),
		"success": function() {
			if (this.messages) return;
			Messages.hideMessage("emptyPost");
			
			// Show the draft label, disable the save draft button, and enable the discard draft button.
			show(getElementsByClassName(getById("cLabels"), "draft")[0]);
			disable(getById("saveDraft")); enable(getById("discardDraft"));
			Conversation.editingReply = false;
		}
	});
},

// Discard a draft.
discardDraft: function() {
	
	// If there are no posts in the conversation (ie. it's a draft conversation), delete the conversation.
	if (this.postCount == 0) {
		window.location = window.location.split("?")[0] + "?delete";
		return;
	}
	// Make the ajax request.
	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=conversation",
		"post": "action=discardDraft&id=" + Conversation.id,
		"success": function() {
			
			// Hide the draft label and reinitialize the reply area.
			hide(getElementsByClassName(getById("cLabels"), "draft")[0]);
			Conversation.setContent("reply", "");
			Conversation.togglePreview("reply", false);
			Conversation.initReply();
		}
	});
},

// Delete a post.
deletePost: function(postId) {
	Dropdown.closeAll();
	
	// Check if we're editing any posts - if we are, confirm it with the user.
	if (Conversation.editingPosts > 0 && !confirm(Conversation.beforeUnload())) return false;
	else Conversation.editingPosts = 0;
	
	// Reload the posts on this page so we can redisplay them when needed.
	Conversation.reloadPosts(Conversation.startFrom, null, true);
	
	// Make the ajax request.
	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=conversation",
		"post": "action=deletePost&postId=" + postId,
		"success": function() {
			if (this.messages) return;
			
			// Update the post cache with the deleted post, and redisplay the posts.
			for (var i in this.result) Conversation.posts[i] = this.result[i];
			var oldHeight = getById("p" + postId).offsetHeight;
			Conversation.displayPosts();
			Conversation.animateDeletePost(getById("p" + postId), oldHeight);
		}
	});
},

// Restore a deleted post.
restorePost: function(postId) {
	
	// Check if we're editing any posts - if we are, confirm it with the user.
	if (Conversation.editingPosts > 0 && !confirm(Conversation.beforeUnload())) return false;
	else Conversation.editingPosts = 0;
	
	// Reload the posts on this page so we can redisplay them when needed.
	Conversation.reloadPosts(Conversation.startFrom, null, true);

	// Make the ajax request.
	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=conversation",
		"success": function() {
			if (this.messages) return;
			
			// Update the post cache with the restored post, and redisplay the posts.
			for (var i in this.result) Conversation.posts[i] = this.result[i];
			var oldHeight = getById("p" + postId).offsetHeight;
			Conversation.displayPosts();
			Conversation.animateNewPost(getById("p" + postId));
		},
		"post": "action=restorePost&postId=" + postId
	});
},

// Show a deleted post.
showDeletedPost: function(postId) {
	
	// Reload the posts on this page so we can redisplay them when needed.
	Conversation.reloadPosts(Conversation.startFrom, null, true);
	
	// Make the ajax request.
	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=conversation",
		"post": "action=showDeletedPost&postId=" + postId,
		"success": function() {
			if (this.messages) return;
			
			// Find the post we're showing and update its body, then redisplay the posts.
			for (var i in Conversation.posts) {
				if (Conversation.posts[i].id == postId) {
					Conversation.posts[i].body = this.result;
					var oldHeight = getById("p" + postId).offsetHeight;
					Conversation.displayPosts();
					Conversation.animateDeletePost(getById("p" + postId), oldHeight);
					break;
				}
			}
		}
	});
},

// Hide a deleted post.
hideDeletedPost: function(postId) {
	
	// Reload the posts on this page so we can redisplay them when needed.
	Conversation.reloadPosts(Conversation.startFrom, null, true);
	
	// Find the post we're hiding and clear its body, then redisplay the posts.
	for (var i in Conversation.posts) {
		if (Conversation.posts[i].id == postId) {
			Conversation.posts[i].body = "";
			var oldHeight = getById("p" + postId).offsetHeight;
			Conversation.displayPosts();
			Conversation.animateDeletePost(getById("p" + postId), oldHeight);
			break;
		}
	}
},

// Hide a post from the user until they show it again.
hidePost: function(postId) {

	// Confirm if we're editing any posts.
	if (Conversation.editingPosts > 0 && !confirm(Conversation.beforeUnload())) return false;
	else Conversation.editingPosts = 0;

	Conversation.reloadPosts(Conversation.startFrom, null, true);

	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=conversation",
		"post": "action=hidePost&postId=" + postId,
		"success": function() {
			if (this.messages) return;

			// Mark it as hidden by the user, then redisplay the posts.
			for (var i in Conversation.posts) {
				if (Conversation.posts[i].id == postId) {
					Conversation.posts[i].hidden = eso.language["hidden"];
					Conversation.posts[i].hiddenByUser = true;
					Conversation.posts[i].body = "";
					var oldHeight = getById("p" + postId).offsetHeight;
					Conversation.displayPosts();
					Conversation.animateDeletePost(getById("p" + postId), oldHeight);
					break;
				}
			}
		}
	});
},

// Unhide a post from the user.
unhidePost: function(postId) {

	// Confirm if we're editing any posts.
	if (Conversation.editingPosts > 0 && !confirm(Conversation.beforeUnload())) return false;
	else Conversation.editingPosts = 0;

	Conversation.reloadPosts(Conversation.startFrom, null, true);

	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=conversation",
		"post": "action=unhidePost&postId=" + postId,
		"success": function() {
			if (this.messages) return;

			// Update the post's details and redisplay.
			for (var i in this.result) Conversation.posts[i] = this.result[i];
			Conversation.displayPosts();
			Conversation.animateNewPost(getById("p" + postId));
		}
	});
},

// Unhide all the posts the user has hidden in this conversation.
unhideAllPosts: function() {
	Dropdown.closeAll();

	// Confirm if we're editing any posts.
	if (Conversation.editingPosts > 0 && !confirm(Conversation.beforeUnload())) return false;
	else Conversation.editingPosts = 0;

	Conversation.reloadPosts(Conversation.startFrom, null, true);

	var postIds = [];
	for (var id in Conversation.hiddenPosts) if (Conversation.hiddenPosts[id]) postIds.push(id);

	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=conversation",
		"post": "action=unhideAllPosts&id=" + Conversation.id + "&postIds=" + postIds.join(","),
		"success": function() {
			if (this.messages) return;

			var place = Conversation.navs.rail.place(), posts = [];
			for (var i in this.result) Conversation.posts[i] = this.result[i];
			Conversation.hiddenPosts = {};
			Conversation.displayPosts();
			Conversation.navs.rail.restore(place);
			for (var i in this.result) {
				var post = getById("p" + this.result[i].id);
				if (post && post.getBoundingClientRect().top >= 0) posts.push(post);
			}
			for (var i = 0; i < posts.length; i++) Conversation.animateNewPost(posts[i]);
		}
	});
	return false;
},

updateUnhideLink: function() {
	var hidden = false, links = document.querySelectorAll("[id=unhideLink]");
	for (var i in Conversation.posts) Conversation.hiddenPosts[Conversation.posts[i].id] = Conversation.posts[i].hiddenByUser;
	for (var id in Conversation.hiddenPosts) if (Conversation.hiddenPosts[id]) hidden = true;
	for (var i = 0; i < links.length; i++) links[i].style.cssText = hidden ? "" : "display:none!important";
},

// Show the contents of a hidden post without unhiding it.
showHiddenPost: function(postId) {

	Conversation.reloadPosts(Conversation.startFrom, null, true);

	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=conversation",
		"post": "action=showHiddenPost&postId=" + postId,
		"success": function() {
			if (this.messages) return;

			// Update the post's details and redisplay.
			for (var i in Conversation.posts) {
				if (Conversation.posts[i].id == postId) {
					Conversation.posts[i].body = this.result;
					var oldHeight = getById("p" + postId).offsetHeight;
					Conversation.displayPosts();
					Conversation.animateDeletePost(getById("p" + postId), oldHeight);
					break;
				}
			}
		}
	});
},

// Collapse a post that has been hidden.
hideHiddenPost: function(postId) {
	Conversation.hideDeletedPost(postId);
},

copyPostText: function(postId) {
	return copyText(function(gotText) {
		Ajax.request({
			"url": eso.baseURL + "ajax.php?controller=conversation",
			"post": "action=getPostText&postId=" + postId,
			"success": function() {
				if (!this.messages) gotText(this.result);
			}
		});
	});
},

// Delete a post forever.
deletePostForever: function(postId) {
	Dropdown.closeAll();
	
	// Check if we're editing any posts - if we are, confirm it with the user.
	if (Conversation.editingPosts > 0 && !confirm(Conversation.beforeUnload())) return false;
	else if (!confirm(eso.language["confirmDeletePost"])) return false;
	else Conversation.editingPosts = 0;

	// Find the post index in the array
	var postIndex = -1;
	for (var i in Conversation.posts) {
		if (Conversation.posts[i].id == postId) {
			postIndex = parseInt(i);
			break;
		}
	}
	
	// If post not found in array, it might be outside current view - just make the request
	if (postIndex == -1) {
		Ajax.request({
			"url": eso.baseURL + "ajax.php?controller=conversation",
			"post": "action=deletePostForever&postId=" + postId,
			"success": function() {
				if (this.messages) return;
				// Update post count from server response
				if (this.result && typeof this.result.postCount != "undefined") {
					Conversation.postCount = this.result.postCount;
				}
				// Reload to reflect changes
				Conversation.reloadPosts(Conversation.startFrom, null, false);
			}
		});
		return;
	}
	
	// Store the current view range before deletion
	var currentStart = Conversation.startFrom;
	var currentEnd = Math.min(Conversation.startFrom + eso.postsPerPage, Conversation.postCount);
	
	// Get the post element and its height before deletion for animation
	var postElement = getById("p" + postId);
	var oldHeight = postElement ? postElement.offsetHeight : 0;
	
	// Make the ajax request.
	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=conversation",
		"post": "action=deletePostForever&postId=" + postId,
		"success": function() {
			if (this.messages) {
				// If there was an error, reload to restore the post
				Conversation.reloadPosts(Conversation.startFrom, null, false);
				return;
			}
			
			// Function to process deletion after animation (or immediately if no animation)
			var processDeletion = function() {
				// Update post count from server response
				var oldPostCount = Conversation.postCount;
				if (this.result && typeof this.result.postCount != "undefined" && this.result.postCount !== null) {
					Conversation.postCount = parseInt(this.result.postCount) || 0;
				} else {
					// Fallback: decrement by 1, but ensure it's a valid number
					Conversation.postCount = Math.max(0, (parseInt(Conversation.postCount) || 0) - 1);
				}

				// Ensure postCount is always a valid number
				if (isNaN(Conversation.postCount) || Conversation.postCount < 0) {
					Conversation.postCount = 0;
				}

				// Remove the post from the array
				delete Conversation.posts[postIndex];
				
				// Shift all posts after the deleted one down by 1
				// Posts are indexed by their position in the conversation (0, 1, 2, ...)
				// When we delete post at index N, all posts after N need to shift to N, N+1, N+2, etc.
				// Each post moves into the place below it, so go upwards (each place has been moved out of before it's
				// filled). Places we don't have a post for stay empty.
				var maxIndex = -1;
				for (var i in Conversation.posts) {
					var idx = parseInt(i);
					if (!isNaN(idx) && idx > maxIndex) maxIndex = idx;
				}
				
				for (var i = postIndex + 1; i <= maxIndex; i++) {
					if (typeof Conversation.posts[i] != "undefined") Conversation.posts[i - 1] = Conversation.posts[i];
					else delete Conversation.posts[i - 1];
				}
				delete Conversation.posts[maxIndex];

				// Draw the stream again so the posts on either side can join up.
				if (Conversation.nav.stream) {
					Conversation.nav.cancel();
					Conversation.nav.shifts++;
					if (postIndex < Conversation.startFrom) Conversation.startFrom--;
					if (postIndex < Conversation.nav.end) Conversation.nav.end--;
					Conversation.nav.reload();
					return;
				}

				// Adjust startFrom if we're now past the end
				if (Conversation.startFrom >= Conversation.postCount && Conversation.postCount > 0)
					Conversation.setStartFrom(Conversation.lastStart());

				// Check if we need to fetch a post to fill a gap at the end of the current view
				var maxPost = Math.min(Conversation.startFrom + eso.postsPerPage, Conversation.postCount);
				var lastVisibleIndex = maxPost - 1;
				var needToFetch = false;
				
				// If the deleted post was in the current view and we're not at the very end
				if (postIndex >= currentStart && postIndex < currentEnd && lastVisibleIndex < Conversation.postCount - 1) {
					// Check if we now have a gap at the last position of the current view
					if (typeof Conversation.posts[lastVisibleIndex] == "undefined") {
						needToFetch = true;
					}
				}

				// If we need to fetch a post to fill the gap
				if (needToFetch && lastVisibleIndex < Conversation.postCount) {
					Ajax.request({
						"url": eso.baseURL + "ajax.php?controller=conversation",
						"success": function() {
							if (posts = this.result) {
								for (var i in posts) Conversation.posts[i] = posts[i];
							}
							Conversation.displayPosts();
						},
						"post": "action=getPosts&id=" + Conversation.id + "&start=" + lastVisibleIndex + "&end=" + lastVisibleIndex
					});
				} else {
					// Re-render with the updated posts array
					Conversation.displayPosts();
				}
			};
			
			// Animate the post shrinking before removing it
			if (postElement && oldHeight > 0) {
				var self = this; // Store reference to the AJAX response
				hide(postElement, {animation: "collapse", done: function() {
					if (postElement.parentNode) postElement.parentNode.removeChild(postElement);
					processDeletion.call(self);
				}});
			} else {
				// If we couldn't get height or element, remove immediately and process
				if (postElement) postElement.parentNode.removeChild(postElement);
				processDeletion.call(this);
			}
		}
	});
},

// Edit a post - make the post area into a textarea.
editPost: function(postId) {
	
	// If we're already editing this post, don't do anything.
	if (getById("p" + postId).editing) return;
	getById("p" + postId).editing = true;
	
	// Get the editing controls and textarea HTML with an ajax request.
	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=conversation",
		"post": "action=getEditPost&postId=" + postId,
		"success": function() {
			if (this.messages) return;
			Conversation.editingPosts++;
			var startHeight = getById("p" + postId).offsetHeight;

			// Update the post controls and body HTML.
			var controls = getElementsByClassName(getById("p" + postId), "controls")[0];
			var body = getElementsByClassName(getById("p" + postId), "body")[0];
			controls.old = controls.innerHTML;
			body.old = body.innerHTML;
			body.className += " edit";
			controls.innerHTML = this.result.controls;
			body.innerHTML = this.result.body;
			
			// Animate the post.
			Conversation.animateEditPost(getById("p" + postId), startHeight);
			
			// Scroll to the bottom of the edit area if necessary.
			var scrollTo = getOffsetTop(getById("p" + postId)) + getById("p" + postId).offsetHeight - getClientDimensions()[1] + 10;
			if (getScrollTop() < scrollTo) Conversation.scrollTo(scrollTo);
			
			// Regsiter the Ctrl+Enter shortcut on the post's textarea.
			getById("p" + postId + "-textarea").onkeypress = function onkeypress(e) {
				if (!e) e = window.event;
				if (e.ctrlKey && e.keyCode == 13) {
					Conversation.saveEditPost(postId, this.value);
					return false;
				}
			}

			Conversation.initEditArea("p" + postId);
		}
	});
},

// Save an edited post to the database.
saveEditPost: function(postId, content) {

	// Disable the buttons.
	var buttons = getElementsByClassName(getElementsByClassName(getById("p" + postId), "editButtons")[0], "button");
	for (var i in buttons) disable(buttons[i]);
	
	// Make the ajax request.
	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=conversation",
		"success": function() {
			// If there was an error, enable the buttons.
			if (this.messages) {
				for (var i in buttons) enable(buttons[i]);
				return;
			}
			// Success! Revert the post back to normal.
			getElementsByClassName(getById("p" + postId), "body")[0].old = this.result.content;
			Conversation.cancelEdit(postId);
			// In the post cache, find the post we just edited and change its content to the new content.
			for (var i in Conversation.posts) {
				if (Conversation.posts[i].id == postId) {
					Conversation.posts[i].body = this.result.content;
					break;
				}
			}
			// Update the timestamps.
			Conversation.updatePostTimes();
		},
		"post": "action=editPost&postId=" + postId + "&content=" + encodeURIComponent(content)
	});
},

// Cancel editing a post.
cancelEdit: function(postId) {
	Conversation.editingPosts--;
	getById("p" + postId).editing = false;
	Conversation.unregisterEditor("p" + postId);

	// Change the post control and body HTML back to what it was before.
	var controls = getElementsByClassName(getById("p" + postId), "controls")[0];
	var body = getElementsByClassName(getById("p" + postId), "body")[0];
	body.className = body.className.replace(" edit", "");
	var startHeight = getById("p" + postId).offsetHeight;
	controls.innerHTML = controls.old;
	body.innerHTML = body.old;
	
	// Animate the post.
	Conversation.animateEditPost(getById("p" + postId), startHeight);
},

// Toggle sticky.
toggleSticky: function() {
	Dropdown.closeAll();
	var label = getElementsByClassName(getById("cLabels"), "sticky")[0];
	toggle(label);
	var buttons = document.querySelectorAll("[id=stickyLink]");
	for (var i = 0; i < buttons.length; ++i) {
		buttons[i].value = eso.language[label.showing ? "Unsticky" : "Sticky"];
	}
	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=conversation",
		"post": "action=toggleSticky&id=" + Conversation.id
	});
},

// Toggle lock.
toggleLock: function() {
	Dropdown.closeAll();
	label = getElementsByClassName(getById("cLabels"), "locked")[0];
	toggle(label);
	var buttons = document.querySelectorAll("[id=lockLink]");
	for (var i = 0; i < buttons.length; ++i) {
		buttons[i].value = eso.language[label.showing ? "Unlock" : "Lock"];
	}
	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=conversation",
		"post": "action=toggleLock&id=" + Conversation.id
	});
},

// Add a member to the members allowed list.
addMember: function(name) {
	if (!name) return;
	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=conversation",
		"success": function() {
			// Reset the add member form.
			getById("addMember").value = "";
			disable(getById("addMemberSubmit"));
			if (this.messages) return;
			// Update the members allowed list and show the private label.
			getById("allowedList").innerHTML = this.result.list;
			show(getElementsByClassName(getById("cLabels"), "private")[0]);
			if (this.result.title && getById("cTitle") && getById("cTitle").placeholderFlag) makePlaceholder(getById("cTitle"), this.result.title);
		},
		"post": "action=addMember&member=" + encodeURIComponent(name) + (Conversation.id ? "&id=" + Conversation.id : "")
	});
},

// Remove a member from the members allowed list.
removeMember: function(name) {
	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=conversation",
		"success": function() {
			// Update the members allowed list and hide the private label.
			getById("allowedList").innerHTML = this.result.list;
			if (!this.result.private) hide(getElementsByClassName(getById("cLabels"), "private")[0]);
			if (this.result.title && getById("cTitle") && getById("cTitle").placeholderFlag) makePlaceholder(getById("cTitle"), this.result.title);
		},
		"post": "action=removeMember&member=" + encodeURIComponent(name) + (Conversation.id ? "&id=" + Conversation.id : "")
	});
},

// Save the tags.
saveTags: function(tags) {
	if (!Conversation.id) return false;
	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=conversation",
		"success": function() {getById("cTags").value = this.result;},
		"post": "action=saveTags&id=" + Conversation.id + "&tags=" + encodeURIComponent(tags)
	});
},

// Save the title.
saveTitle: function(title) {
	if (!Conversation.id) return false;
	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=conversation",
		"success": function() {
			// Update the title in the page titlebar as well as in the title input.
			document.title = document.title.replace(Conversation.title, this.result);
			getById("cTitle").value = Conversation.title = this.result;
		},
		"post": "action=saveTitle&id=" + Conversation.id + "&title=" + encodeURIComponent(title)
	});
},

// Change a member's group.
changeMemberGroup: function(memberId, group) {
	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=conversation",
		"success": function() {
			if (this.messages) return;
			
			// Update all posts in the post cache by this member, and redisplay the posts.
			for (var i in Conversation.posts) {
				if (Conversation.posts[i].memberId == memberId) Conversation.posts[i].account = group;
			}
			Conversation.reloadPosts(Conversation.startFrom);
		},
		"post": "action=changeMemberGroup&memberId=" + encodeURIComponent(memberId) + "&group=" + encodeURIComponent(group)
	});
},

// Text editors that use the existing post textarea, indexed by the area's id ("reply", or "p" + postId).
//   element - shown in place of the textarea.
//   format(format) - apply formatting (e.g. "bold"); default false
//   insertText(text) - add formatting code to the end of the content; default false
//   setValue(value) - replace content with formatting code when changed from outside editor
//   destroy() - clean up after editor is unregistered
editors: {},

// Register an editor for an area.
registerEditor: function(id, editor) {
	Conversation.unregisterEditor(id);
	Conversation.editors[id] = editor;
},

// Unregister an editor for an area, if it has one.
unregisterEditor: function(id) {
	var editor = Conversation.editors[id];
	if (!editor) return;
	delete Conversation.editors[id];
	editor.destroy();
},

// Called when an area has been set up so plugins can extend it.
initEditArea: function(id) {},

// Set the content of an area to formatting code.
setContent: function(id, value) {
	getById(id + "-textarea").value = value;
	if (Conversation.editors[id]) Conversation.editors[id].setValue(value);
},

// Apply formatting to an area.
format: function(id, format, tagStart, tagEnd, selectArgument, defaultArgumentValue) {
	Dropdown.closeAll(true);
	var editor = Conversation.editors[id];
	if (editor && editor.format(format, tagStart, tagEnd) !== false) return;
	Conversation.wrapText(getById(id + "-textarea"), tagStart, tagEnd, selectArgument, defaultArgumentValue);
},

// Formatting buttons.
bold: function(id) {Conversation.format(id, "bold", "<b>", "</b>");},
italic: function(id) {Conversation.format(id, "italic", "<i>", "</i>");},
strikethrough: function(id) {Conversation.format(id, "strikethrough", "<s>", "</s>");},
header: function(id) {Conversation.format(id, "header", "<h1>", "</h1>");},
link: function(id) {Conversation.format(id, "link", "<a href='https://example.com'>", "</a>", "https://example.com", eso.language["link text"]);},
image: function(id) {Conversation.format(id, "image", "<img src='", "'>", "", "https://example.com/image.jpg");},
video: function(id) {Conversation.format(id, "video", "<video src='", "'>", "", "https://example.com/video.mp4");},
fixed: function(id) {Conversation.format(id, "fixed", "<pre>", "</pre>");},

// Quotes.
quote: function(id, name, quote) {
	Conversation.format(id, "quote", "<blockquote><cite>" + (name ? name : eso.language["Name"]) + "</cite> " + (quote ? quote : ""), "</blockquote>", (!name ? eso.language["Name"] : null));
},
// Quote a post.
quotePost: function(postId) {
	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=conversation",
		"success": function() {
			var top = getScrollTop();
			// Add the quote to the reply textarea.
			Conversation.insertText(getById("reply-textarea"), "<blockquote><cite>" + this.result.member + "</cite> " + this.result.content + "</blockquote>\n");
			// Scroll to the reply box if the user isn't holding down shift. (With the side rail, it waits at the end
			// until the last post has loaded: go there, unless they're holding down shift - then Last says it's waiting.)
			window.scroll(0, top);
			var nav = Conversation.nav;
			if (nav.stream && nav.end < Conversation.postCount) {
				if (Conversation.multiQuote) nav.show();
				else nav.moveTo(Conversation.postCount - 1, "reply", "landmark", function() {
					var field = Conversation.editors["reply"] ? Conversation.editors["reply"].element : getById("reply-textarea");
					if (field && field.focus) field.focus();
				});
			}
			else if (!Conversation.multiQuote) Conversation.scrollTo("reply");
		},
		"post": "action=getPost&postId=" + postId
	});
},

// Add text to the reply area at the very end, and move the cursor to the very end.
insertText: function(textarea, text) {
	var editor = Conversation.editors[textarea.id.replace(/-textarea$/, "")];
	if (editor && editor.insertText(text) !== false) return;
	textarea.focus();
	textarea.value += text;
	textarea.focus();
	// Trigger the textarea's keyup to emulate typing.
	if (textarea.onkeyup) textarea.onkeyup();
},

// Add text to the reply area, with the options of wrapping it around a selection and selecting a part of it when it's
// inserted.
wrapText: function(textarea, tagStart, tagEnd, selectArgument, defaultArgumentValue) {
	Dropdown.closeAll(true);
	
	// Save the scroll position of the textarea.
	var scrollTop = textarea.scrollTop;
	
	// Work out what text is currently selected.
	if (typeof textarea.selectionStart != "undefined") {
		var start = textarea.selectionStart, end = textarea.selectionEnd;
		// Trim a space off either side.
		if (textarea.value.substring(start, start + 1) == " ") start++;
		if (textarea.value.substring(end - 1, end) == " ") end--;
		var selection = textarea.value.substring(start, end);
		var selectionStart = start;
	} else if (document.selection.createRange) {
		var selection = document.selection.createRange().text;
		var selectionStart = 0;
	}
	
	// Work out the text to insert over the selection.
	selection = selection ? selection : (defaultArgumentValue ? defaultArgumentValue : "");
	var text = tagStart + selection + (typeof tagEnd != "undefined" ? tagEnd : tagStart);
	
	// Replace the textarea's value (or the selection's value in IE's case).
	if (typeof textarea.selectionStart != "undefined")
		textarea.value = textarea.value.substr(0, start) + text + textarea.value.substr(end);
	else if (document.selection && document.selection.createRange) {
		textarea.focus();
		range = document.selection.createRange();
		range.text = text.replace(/\r?\n/g, "\r\n");
		range.select();
	} else textarea.value += text;
	// Scroll back down and refocus on the textarea.
	textarea.scrollTop = scrollTop;
	textarea.focus();
	
	// If a selectArgument was passed, work out where it is and select it. Otherwise, select the text that was selected
	// before this function was called.
	// IE - move the cursor position relatively (from the end of the endTag).
	if (typeof textarea.setSelectionRange == "undefined") {
		range = document.selection.createRange();
		tagEndLength = (typeof tagEnd != "undefined" ? tagEnd : tagStart).length;
		if (selectArgument) {
			argStart = tagStart.indexOf(selectArgument);
			argEnd = argStart + selectArgument.length;
			range.moveStart("character", -tagEndLength - selection.length - selectArgument.length - tagStart.length + argEnd);
			range.moveEnd("character", -tagEndLength - selection.length - tagStart.length + argEnd);
		} else {
			range.moveStart("character", -tagEndLength - selection.length);
			range.moveEnd("character", -tagEndLength);
		}
		range.select();
	// Good browsers - move the cursor position easily.
	} else {
		if (selectArgument) {
			newStart = selectionStart + tagStart.indexOf(selectArgument);
			newEnd = newStart + selectArgument.length;
		} else {
			newStart = selectionStart + tagStart.length;
			newEnd = newStart + selection.length;
		}
		textarea.setSelectionRange(newStart, newEnd);
	}

	// Trigger the textarea's keyup to emulate typing.
	if (textarea.onkeyup) textarea.onkeyup();
},

// Toggle preview on an editing area.
togglePreview: function(id, preview) {
	
	// If the preview box is checked...
	if (preview) {
		
		var preview = getById(id + "-preview");
		var textarea = getById(id + "-textarea");
		var field = Conversation.editors[id] ? Conversation.editors[id].element : textarea;

		// Keep the minimum height - won't work in IE. :(
		preview.style.minHeight = field.offsetHeight + "px";
		preview.innerHTML = "";
		// Hide the formatting buttons.
		hide(getElementsByClassName(getById(id), "formattingButtons")[0]);
		hide(field);
		show(preview);

		// Get the formatted post and show it.
		Ajax.request({
			"url": eso.baseURL + "ajax.php?controller=conversation",
			"success": function() {
				preview.innerHTML = this.result;
			},
			"post": "action=getPostFormatted&content=" + encodeURIComponent(textarea.value)
		});
	}
	
	// The preview box isn't checked...
	else {
		// Show the formatting buttons and the textarea (or its editor); hide the preview area.
		show(getElementsByClassName(getById(id), "formattingButtons")[0]);
		show(Conversation.editors[id] ? Conversation.editors[id].element : getById(id + "-textarea"));
		hide(getById(id + "-preview"));
	}
}

};



// Search JavaScript

var Search = {

currentSearch: "", // The current search string.
negativeGambit: false, // A flag which determines whether gambits should be added negatively when clicked on.
updateCurrentResultsPoller: null,
checkForNewResultsPoller: null,

init: function() {

	// Add an onclick handler to the search button.
	getById("submit").getElementsByTagName("input")[0].onclick = function onclick() {
		Search.search(getById("searchText").value);
		return false;
	};
	// Add an onkeydown handler for when you press enter/escape in the search input.
	getById("searchText").onkeydown = function onkeydown(e) {
		if (!e) e = window.event;
		if (e.keyCode == 13) { // Enter: perform a search.
			Search.search(getById("searchText").value);
			return false;
		} else if (e.keyCode == 27) { // Escape: clear the search.
			if (getById("searchText").value != "") setTimeout(function(){Search.search("");}, 1);
			return false;
		}
	};
	// Add an onclick handler to the reset link.
	getById("reset").onclick = function onclick() {
		Search.search("");
		return false;
	};

	// Set an interval to check for changes to the URL hash
	setInterval(function() {
		var hash = window.location.hash.replace("#", "");
		if (hash.length < 1) return;
		var newSearch = decodeURIComponent(hash.substr(7));
		if (Search.currentSearch != newSearch) {Search.search(newSearch);}
	}, 500);
	
	// Initialise timeouts to update current results and check for new results.
	Search.resetUpdateCurrentResultsTimeout();
	Search.resetCheckForNewResultsTimeout();
	
	// Add click and double click handlers to all the tags and gambits.
	var t = getById("tags").getElementsByTagName("a");
	for (var i = 0; i < t.length; i++) {
		t[i].onclick = function onclick() {Search.tag(Search.desanitize(this.innerHTML)); return false;};
		t[i].ondblclick = function ondblclick() {Search.search((Search.negativeGambit ? "!" : "") + eso.language["tag:"] + Search.desanitize(this.innerHTML)); return false;};
	}
	var g = getById("gambits").getElementsByTagName("a");
	for (var i = 0; i < g.length; i++) {
		g[i].onclick = function onclick() {Search.gambit(Search.desanitize(this.innerHTML)); return false;};
		g[i].ondblclick = function ondblclick() {Search.search((Search.negativeGambit ? "!" : "") + Search.desanitize(this.innerHTML)); return false;};
	}
	
	// Add events to tell whether the shift key is being held down. If so, set a flag to negate all gambit clicks.
	document.onkeydown = function(e) {
		if (!e) e = window.event;
		if (e.keyCode == 16) Search.negativeGambit = true;
	};
	document.onkeyup = function(e) {
		if (!e) e = window.event;
		if (e.keyCode == 16) Search.negativeGambit = false;
	};

},

// Set a timeout to update current results.
resetUpdateCurrentResultsTimeout: function() {
	if (!eso.updateCurrentResultsInterval) return;
	if (!this.updateCurrentResultsPoller) this.updateCurrentResultsPoller = new Poller({
		interval: eso.updateCurrentResultsInterval,
		request: Search.updateCurrentResults,
		update: Search.showUpdatedResults
	});
	this.updateCurrentResultsPoller.start();
},

// Set a timeout to check for new results.
resetCheckForNewResultsTimeout: function() {
	if (!eso.checkForNewResultsInterval) return;
	if (!this.checkForNewResultsPoller) this.checkForNewResultsPoller = new Poller({
		interval: eso.checkForNewResultsInterval,
		request: Search.checkForNewResults,
		update: Search.showNewResults
	});
	this.checkForNewResultsPoller.start();
},

// Get rid of HTML entities from tags and gambits.
desanitize: function(value) {
	return value.replace(/\u00a0|&nbsp;/gi, " ").replace(/&gt;/gi, ">").replace(/&lt;/gi, "<").replace(/&amp;/gi, "&");
},

// Perform a search.
search: function(query, hideLoading) {
	Search.currentSearch = getById("searchText").value = query;
	window.location.hash = "search:" + (query ? encodeURIComponent(query) : "");
	Search.resetUpdateCurrentResultsTimeout();
	Search.resetCheckForNewResultsTimeout();
		
	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=search",
		"post": "action=search&query=" + encodeURIComponent(query),
		"background": hideLoading,
		"success": function() {
			if (this.messages) return;
			// Display the new results.
			getById("searchResults").innerHTML = this.result;
			Messages.hideMessage("waitToSearch");
		}
	});
},

// Check for new results in the current search.
checkForNewResults: function() {
	
	// Construct a list of the conversation IDs which are in the current resultset.
	var conversationIds = "";
	var rows = getById("conversations").getElementsByTagName("tr");
	for (var i = 0; i < rows.length; i++) conversationIds += rows[i].id.substr(1) + ",";
	
	return {
		"url": eso.baseURL + "ajax.php?controller=search",
		"post": "action=checkForNewResults&conversationIds=" + conversationIds + "&query=" + encodeURIComponent(Search.currentSearch)
	};
},

// If there is new activity in the current search, show the 'new activity' message and stop checking.
showNewResults: function(result) {
	if (!result || !result.newActivity) return false;
	getById("newResults").style.display = "table-row";
	show(getById("newResults").getElementsByTagName("div")[0], {animation: "verticalSlide"});
	Search.checkForNewResultsPoller.stop();
	return true;
},

updateCurrentResults: function() {
	
	// Construct a list of conversation IDs for which to get updated details.
	var conversationIds = "";
	var rows = getById("conversations").getElementsByTagName("tr");
	var count = Math.min(rows.length, 20);
	for (var i = 0; i < count; i++) conversationIds += rows[i].id.substr(1) + ",";
	if (!conversationIds) return false;
	
	return {
		"url": eso.baseURL + "ajax.php?controller=search",
		"post": "action=updateCurrentResults&conversationIds=" + conversationIds
	};
},

// Update the current search results with the details we got from the server.
showUpdatedResults: function(result) {
	if (!result) return false;
	
	// For each of the conversations...
	for (var i in result.conversations) {
		if (!getById("c" + i)) continue;
		var row = getById("c" + i);
		var data = result.conversations[i];
		
		// Update the last post member and time.
		if (data.postCount > 1) {
			getElementsByClassName(row, "lastPostMember")[0].innerHTML = data.lastPostMember;
			getElementsByClassName(row, "lastPostTime")[0].innerHTML = data.lastPostTime;
		}
		
		// Update the post count.
		getElementsByClassName(row, "postCount")[0].innerHTML = data.postCount;
		
		// Mark the conversation title as read or unread.
		row.getElementsByTagName("strong")[0].className = data.unread ? "" : "read";
		
		// Update the star.
		var star, cell;
		if ((cell = getElementsByClassName(row, "star")[0]) && (star = cell.getElementsByTagName("a")[0])) {
			star.className = data.starred ? "star1" : "star0";
			star.getElementsByTagName("span")[0].innerHTML = eso.language[data.starred ? "Starred" : "Unstarred"];
			row.className = "c" + data.color + (data.starred ? " starred" : "");
		}
	}
	
	// Update forum statistics.
	for (var i in result.statistics) {
		if (getById("statistic-" + i)) getById("statistic-" + i).innerHTML = result.statistics[i];
	}
	return false;
},

// View more search results - just search with the "limit:100" gambit.
viewMore: function() {
	Search.search(Search.currentSearch + (Search.currentSearch ? " + " : "") + eso.language["limit:"] + eso.language["100"]);
},

// Show new activity - an alias for reperforming the current search.
showNewActivity: function() {
	Search.search(Search.currentSearch);
	Search.resetCheckForNewResultsTimeout();
},

// Add (or take away) a gambit from the search input.
gambit: function(gambit) {
	
	// Get the initial length of the search text.
	var initialLength = getById("searchText").value.length;
	
	// Make a regular expression to find any instances of the gambit already in there.
	var safe = gambit.replace(/([?^():\[\]])/g, "\\$1");
	var regexp = new RegExp(this.negativeGambit
		? "( ?(- *|!)" + safe + " *$|^ *!" + safe + " *\\+ ?| ?(- *|!)" + safe + "|^ *!" + safe + " *$)"
		: "( ?\\+ *" + safe + " *$|^ *" + safe + " *\\+ ?| ?\\+ *" + safe + "|^ *" + safe + " *$)"
	, "i");
	
	// If there is an instance, take it out.
	if (getById("searchText").value.match(regexp)) getById("searchText").value = getById("searchText").value.replace(regexp, "");
	
	// Otherwise, insert the gambit with a +, -, or ! before it.
	else {
		var insert = (getById("searchText").value ? (this.negativeGambit ? " - " : " + ") : (this.negativeGambit ? "!" : "")) + gambit;
		getById("searchText").focus();
		getById("searchText").value += insert;
		
		// If there is an instance of "?" or ":member" in the gambit, we want to select it so the user can type over it.
		var placeholderIndex, placeholder;
		if (insert.indexOf("?") != -1) {
			placeholderIndex = insert.indexOf("?");
			placeholder = "?";
		} else if (insert.indexOf(":" + eso.language["member"]) != -1) {
			placeholderIndex = insert.indexOf(":" + eso.language["member"]) + 1;
			placeholder = eso.language["member"];
		}
		if (placeholderIndex) {
			// IE - move the cursor position relatively.
			if (typeof getById("searchText").setSelectionRange == "undefined") {
				var range = document.selection.createRange();
				range.moveStart("character", -insert.length + placeholderIndex);
				range.moveEnd("character", -insert.length + placeholderIndex + placeholder.length);
				range.select();
			// Good browsers - move the cursor position easily.
			} else getById("searchText").setSelectionRange(initialLength + placeholderIndex, initialLength + placeholderIndex + placeholder.length);
		}
	}
},

// Add (or take away) a tag from the search input.
tag: function(tag) {
	Search.gambit(eso.language["tag:"] + tag);
}

};



// Form class: centralized form validation, designed mainly for Join and My settings.
var Form = {

// Handle confirm password field validation when password field changes.
handleConfirmPassword: function(fieldId, passwordFieldId, formConfig, isEmpty) {
	if (fieldId != passwordFieldId) return;
	
	var confirmField = getById("confirm");
	if (!confirmField) return;
	
	// If password field is now empty, clear confirm error immediately
	if (isEmpty) {
		formConfig.fieldsValidated["confirm"] = true;
		var confirmMsg = getById("confirm-message");
		if (confirmMsg) confirmMsg.innerHTML = "";
	} else {
		// Password has a value - always validate confirm (even if confirm is empty)
		clearTimeout(formConfig.timeouts["confirm"]);
		formConfig.timeouts["confirm"] = setTimeout(function() {
			Form.validateField(confirmField, formConfig);
		}, 100);
	}
},

// Setup field handlers with configurable options.
setupFieldHandlers: function(formConfig, options) {
	options = options || {};
	var includeKeyup = options.includeKeyup || false;
	var customHandlers = options.customHandlers || {};
	
	for (var fieldId in formConfig.fields) {
		var field = getById(fieldId);
		if (!field) continue;
		
		// Use custom handler if provided
		if (customHandlers[fieldId]) {
			if (field.tagName == "SELECT") {
				field.onchange = customHandlers[fieldId];
			} else {
				field.onkeydown = customHandlers[fieldId];
				field.oninput = customHandlers[fieldId];
				if (includeKeyup) {
					field.onkeyup = function(e) {
						var f = this;
						if (!e) e = window.event;
						if (e && (e.keyCode == 46 || e.keyCode == 8)) {
							customHandlers[fieldId].call(f);
						}
					};
				}
			}
			continue;
		}
		
		// Default handler setup
		if (field.tagName == "SELECT") {
			field.onchange = function() {
				var f = this;
				Form.validateField(f, formConfig);
			};
		} else {
			var validateHandler = function() {
				var f = this;
				Form.validateField(f, formConfig);
			};
			field.onkeydown = validateHandler;
			field.oninput = validateHandler;
			if (includeKeyup) {
				field.onkeyup = function(e) {
					var f = this;
					if (!e) e = window.event;
					if (e && (e.keyCode == 46 || e.keyCode == 8)) {
						Form.validateField(f, formConfig);
					}
				};
			}
		}
	}
},

// Initialize form validation with configuration object.
init: function(formConfig, options) {
	var disableButton = false;
	
	// Set up field handlers using shared function
	Form.setupFieldHandlers(formConfig, options);
	
	// Check if button should be disabled initially.
	for (var fieldId in formConfig.fields) {
		if (!formConfig.fieldsValidated[fieldId]) {
			disableButton = true;
			break;
		}
	}
	
	// Set initial button state.
	var submitButton = Form.getSubmitButton(formConfig.submitButtonId);
	if (submitButton) {
		if (disableButton) disable(submitButton);
		else enable(submitButton);
	}
},

// Validate a field with AJAX.
validateField: function(field, formConfig) {
	clearTimeout(formConfig.timeouts[field.id]);
	
	// Capture field reference and value at event time to ensure correct value when timeout executes
	var fieldElement = field;
	
	// Call beforeValidate hook if provided
	if (formConfig.hooks && formConfig.hooks.beforeValidate) {
		formConfig.hooks.beforeValidate(fieldElement, formConfig);
	}
	
	// Set a timeout so that validation only takes place after the user has finished typing.
	formConfig.timeouts[field.id] = setTimeout(function() {
		// Read value at execution time (not capture time) to handle select+delete correctly
		var value = fieldElement.value;
		var isEmpty = !value || value.length === 0;
		var postData = "action=validate&field=" + fieldElement.id + "&form=" + formConfig.formId + "&value=" + encodeURIComponent(value);
		
		// Special handling for confirm password field (needs password value).
		if (fieldElement.id == "confirm" && formConfig.confirmPasswordField) {
			var passwordField = getById(formConfig.confirmPasswordField);
			if (passwordField) postData += "&password=" + encodeURIComponent(passwordField.value);
		}
		
		// Special handling for confirm password field in Settings (needs newPassword value).
		if (fieldElement.id == "confirm" && formConfig.newPasswordField) {
			var newPasswordField = getById(formConfig.newPasswordField);
			if (newPasswordField) postData += "&newPassword=" + encodeURIComponent(newPasswordField.value);
		}
		
		Ajax.request({
			"url": eso.baseURL + "ajax.php?controller=" + formConfig.ajaxController,
			"success": function() {
				var wasValidated = this.result.validated;
				var message = this.result.message;
				
				// Use server response directly - no error persistence
				formConfig.fieldsValidated[fieldElement.id] = wasValidated;
				
				// Call afterValidate hook if provided
				if (formConfig.hooks && formConfig.hooks.afterValidate) {
					var hookResult = formConfig.hooks.afterValidate(fieldElement, wasValidated, message, formConfig);
					if (hookResult) {
						wasValidated = hookResult.wasValidated !== undefined ? hookResult.wasValidated : wasValidated;
						message = hookResult.message !== undefined ? hookResult.message : message;
					}
				}
				
				// Update the message next to the field.
				var messageEl = getById(fieldElement.id + "-message");
				if (messageEl) messageEl.innerHTML = message;
				
				// Handle confirm password field validation when password field changes
				if (formConfig.confirmPasswordField) {
					Form.handleConfirmPassword(fieldElement.id, formConfig.confirmPasswordField, formConfig, isEmpty);
				} else if (formConfig.newPasswordField) {
					Form.handleConfirmPassword(fieldElement.id, formConfig.newPasswordField, formConfig, isEmpty);
				}
				
				// Check if form is complete and enable/disable submit button.
				Form.updateButtonState(formConfig);
			},
			"post": postData
		});
	}, 500);
},

// Check if a form is valid and update submit button state.
updateButtonState: function(formConfig) {
	// Call beforeButtonUpdate hook if provided
	if (formConfig.hooks && formConfig.hooks.beforeButtonUpdate) {
		formConfig.hooks.beforeButtonUpdate(formConfig);
	}
	
	var formCompleted = true;
	
	// Use custom button state function if provided
	if (formConfig.customButtonState) {
		formCompleted = formConfig.customButtonState(formConfig);
	} else {
		// Default: check all fields are validated
		for (var fieldId in formConfig.fieldsValidated) {
			if (!formConfig.fieldsValidated[fieldId]) {
				formCompleted = false;
				break;
			}
		}
	}
	
	var submitButton = Form.getSubmitButton(formConfig.submitButtonId);
	if (submitButton) {
		if (formCompleted) enable(submitButton);
		else disable(submitButton);
	}
	
	// Call afterButtonUpdate hook if provided
	if (formConfig.hooks && formConfig.hooks.afterButtonUpdate) {
		formConfig.hooks.afterButtonUpdate(formConfig);
	}
},

// Get the submit button element by ID or name.
getSubmitButton: function(buttonId) {
	var button = getById(buttonId);
	if (button) return button;
	
	// Try to find by name attribute.
	var inputs = document.getElementsByTagName("input");
	for (var i = 0; i < inputs.length; i++) {
		if (inputs[i].name == buttonId && inputs[i].type == "submit") {
			// Return the parent span.button if it exists, otherwise the input itself.
			var parent = inputs[i].parentNode;
			if (parent && parent.className && parent.className.indexOf("button") !== -1) {
				return parent;
			}
			return inputs[i];
		}
	}
	return null;
}

};

// "Join this forum" JavaScript.
var Join = {

fieldsValidated: {}, // An array of fields and if they've been validated (set by PHP).
formConfig: null, // Form configuration (set in init)

// Initialize: set up form validation using Form.
init: function() {
	// Create formConfig structure for Form
	Join.formConfig = {
		formId: "join",
		fields: {},
		fieldsValidated: Join.fieldsValidated,
		timeouts: {},
		submitButtonId: "joinSubmit",
		ajaxController: "join",
		confirmPasswordField: "password"
	};
	
	// Populate fields object from fieldsValidated
	for (var fieldId in Join.fieldsValidated) {
		Join.formConfig.fields[fieldId] = {};
	}
	
	// Initialize Form
	Form.init(Join.formConfig);
}

};

// "Forgot password" JavaScript.
var ForgotPassword = {

fieldsValidated: {}, // An array of fields and if they've been validated (set by PHP).
formConfig: null, // Form configuration (set in init)

// Initialize: set up form validation using Form.
init: function() {
	// Create formConfig structure for Form
	ForgotPassword.formConfig = {
		formId: "forgot-password",
		fields: {},
		fieldsValidated: ForgotPassword.fieldsValidated,
		timeouts: {},
		submitButtonId: "forgotPasswordSubmit",
		ajaxController: "forgot-password"
	};
	
	// Populate fields object from fieldsValidated
	for (var fieldId in ForgotPassword.fieldsValidated) {
		ForgotPassword.formConfig.fields[fieldId] = {};
	}
	
	// Initialize Form
	Form.init(ForgotPassword.formConfig);
}

};

// Settings JavaScript.
var Settings = {

timeouts: {}, // Debounce timers for field validation

// Change the user's color.
changeColor: function(color) {
	
	// Make sure the color exists.
	if (!eso.colors) color = 0;
	else if (color < 1 || color > eso.colors) return false;

	// If the user's color is already set to this, we don't need to do anything!
	if ((new RegExp("c" + color + "$")).test(getById("preview").className)) return;
	
	// Make an AJAX request to change the color.
	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=settings",
		"success": function() {
			if (this.messages) return;
			
			// Loop through the colors in the palette and "unselect" them.
			var colors = getById("palette").getElementsByTagName("a");
			for (var i = 0, c; c = colors[i]; i++) c.className = c.className.replace("selected", "");
			
			// Change the classes of the selected color and the preview post.
			getById("color-" + color).className += " selected";
			getById("preview").className = getById("preview").className.replace(/c\d+/, "c" + color);
			
		},
		"post": "action=changeColor&color=" + color,
		"background": false
	});
},

// Initialize avatar form handlers.
initAvatarForm: function() {
	var uploadRadio = getById("iconUpload");
	var urlRadio = getById("iconUrl");
	var noneRadio = getById("none");
	var fileInput = getById("avatarUpload");
	var urlInput = getById("avatarUrl");
	var submitButton = Form.getSubmitButton("changeAvatar");
	
	// Store button reference for reuse
	this.avatarSubmitButton = submitButton;
	
	// Start with button disabled.
	if (submitButton) disable(submitButton);
	
	// Radio button change handlers.
	if (uploadRadio) {
		uploadRadio.onchange = function() {
			Settings.validateAvatarForm();
		};
	}
	if (urlRadio) {
		urlRadio.onchange = function() {
			Settings.validateAvatarForm();
			if (urlInput) urlInput.focus();
		};
	}
	if (noneRadio) {
		noneRadio.onchange = function() {
			Settings.validateAvatarForm();
		};
	}
	
	// File input change handler.
	if (fileInput) {
		fileInput.onchange = function() {
			if (uploadRadio && uploadRadio.checked) {
				Settings.validateAvatarForm();
			}
		};
	}
	
	// URL input handler.
	if (urlInput) {
		urlInput.onkeydown = function() {
			var f = this;
			clearTimeout(Settings.timeouts["avatarUrl"]);
			Settings.timeouts["avatarUrl"] = setTimeout(function() {
				Settings.validateAvatarForm();
			}, 500);
		};
	}
	
	// Validate on initial load if a radio is already selected.
	this.validateAvatarForm();
},

// Validate avatar form.
validateAvatarForm: function() {
	var uploadRadio = getById("iconUpload");
	var urlRadio = getById("iconUrl");
	var noneRadio = getById("none");
	var fileInput = getById("avatarUpload");
	var urlInput = getById("avatarUrl");
	// Use stored button reference, or find it if not stored
	var submitButton = this.avatarSubmitButton || Form.getSubmitButton("changeAvatar");
	var isValid = false;
	var errorMsg = "";
	
	// Check which option is selected.
	if (noneRadio && noneRadio.checked) {
		// "No avatar" selected - always valid.
		isValid = true;
	} else if (urlRadio && urlRadio.checked) {
		// URL option selected - validate URL.
		var url = urlInput ? urlInput.value.trim() : "";
		if (!url) {
			isValid = false;
		} else {
			// Check if URL ends with valid image extension.
			var validExtensions = [".jpg", ".jpeg", ".png", ".gif", ".webp"];
			var urlLower = url.toLowerCase();
			var hasValidExtension = false;
			for (var i = 0; i < validExtensions.length; i++) {
				if (urlLower.indexOf(validExtensions[i], urlLower.length - validExtensions[i].length) !== -1) {
					hasValidExtension = true;
					break;
				}
			}
			// Also check URL format.
			var urlPattern = /^https?:\/\/.+/i;
			if (hasValidExtension && urlPattern.test(url)) {
				isValid = true;
				errorMsg = "";
			} else {
				isValid = false;
				if (!hasValidExtension) {
					errorMsg = eso.language["avatarUrlInvalidExtension"];
				} else {
					errorMsg = eso.language["avatarUrlInvalidFormat"];
				}
			}
		}
	} else if (uploadRadio && uploadRadio.checked) {
		// Upload option selected - validate file.
		if (fileInput && fileInput.files && fileInput.files.length > 0) {
			var file = fileInput.files[0];
			var validTypes = ["image/jpeg", "image/png", "image/gif", "image/webp", "image/pjpeg", "image/x-png"];
			if (validTypes.indexOf(file.type) !== -1) {
				// Check file size.
				if (eso.maxUploadSize && file.size > eso.maxUploadSize) {
					isValid = false;
					errorMsg = eso.language["avatarFileTooLarge"].replace("%d", Math.round(eso.maxUploadSize / 1024 / 1024));
				} else {
					isValid = true;
					errorMsg = "";
				}
			} else {
				isValid = false;
				errorMsg = eso.language["avatarFileInvalidType"];
			}
		} else {
			isValid = false;
		}
	} else {
		// No option selected.
		isValid = false;
	}
	
	// Update error messages.
	var uploadMsg = getById("avatarUpload-message");
	var urlMsg = getById("avatarUrl-message");
	if (uploadMsg) uploadMsg.innerHTML = "";
	if (urlMsg) urlMsg.innerHTML = "";
	
	if (urlRadio && urlRadio.checked && errorMsg) {
		if (urlMsg) urlMsg.innerHTML = "<div class='msg warning'>" + errorMsg + "</div>";
	} else if (uploadRadio && uploadRadio.checked && errorMsg) {
		if (uploadMsg) uploadMsg.innerHTML = "<div class='msg warning'>" + errorMsg + "</div>";
	}
	
	// Update button state.
	if (submitButton) {
		if (isValid) enable(submitButton);
		else disable(submitButton);
	}
},

// Toggle the visibility of a fieldset. The fieldset contents must have id='{id}Form'.
toggleFieldset: function(id) {
	toggle(getById(id + "Form"), {animation: "verticalSlide"});
	getById(id).className = getById(id + "Form").showing ? "" : "hidden";
},

// Hide a fieldset (without animation). The fieldset contents must have id='{id}Form'.
hideFieldset: function(id) {
	hide(getById(id + "Form"));
	getById(id).className = "hidden";
},

// Open a fieldset (if it's collapsed), scroll to it, and focus one of its fields.
showFieldset: function(id, focusId) {
	if (getById(id).className == "hidden") this.toggleFieldset(id);
	animateScroll(getOffsetTop(getById(id)));
	if (focusId) getById(focusId).focus({preventScroll: true});
	return false;
},

initSessions: function() {
	this.hideFieldset("settingsSessions");
	var details = getElementsByClassName(getById("settingsSessions"), "details");
	for (var i = 0; i < details.length; i++) hide(details[i]);
},

// Show or hide a session's details.
toggleSession: function(id) {
	var details = getById("session-" + id + "-details");
	toggle(details, {animation: "verticalSlide"});
	setShowHide(getById("session-" + id + "-toggle"), details.showing);
	return false;
},

logOutSession: function(id) {
	Dropdown.closeAll();
	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=settings",
		"post": "action=logOutSession&id=" + id,
		"success": function() {
			// A message comes back when this works (to say so), so it's the result that says whether it did.
			if (!this.result) return;
			Settings.removeSessions([id]);
		}
	});
	return false;
},

logOutOtherSessions: function() {
	if (!confirm(eso.language["confirmLogOutOtherSessions"])) return false;
	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=settings",
		"post": "action=logOutOtherSessions",
		"success": function() {
			if (!this.result) return;
			var ids = [], rows = getById("settingsSessions").getElementsByTagName("li");
			for (var i = 0; i < rows.length; i++) {
				if (/^session-\d+$/.test(rows[i].id) && !/(^|\s)current(\s|$)/.test(rows[i].className)) ids.push(rows[i].id.substr(8));
			}
			Settings.removeSessions(ids);
		}
	});
	return false;
},

removeSessions: function(ids) {
	for (var i = 0; i < ids.length; i++) {
		var row = getById("session-" + ids[i]);
		if (!row || row.removed) continue;
		row.removed = true;
		hide(row, {animation: "collapse"});
	}
	var left = 0, rows = getById("settingsSessions").getElementsByTagName("li");
	for (var i = 0; i < rows.length; i++) {
		if (/^session-\d+$/.test(rows[i].id) && !rows[i].removed) left++;
	}
	getById("sessionCount").innerHTML = left;
	if (left <= 1) {
		if (getById("otherSessionsMessage")) hide(getById("otherSessionsMessage"), {animation: "collapse"});
		if (getById("logOutOtherSessions")) hide(getById("logOutOtherSessions"), {animation: "collapse"});
		var passwordMsg = getById("newPassword-message");
		if (this.passwordHint && passwordMsg && passwordMsg.innerHTML == this.passwordHint) hide(passwordMsg.firstChild, {animation: "collapse"});
		this.passwordHint = "";
	}
},

copySessionDetail: function(id, className) {
	return copyText(getElementsByClassName(getById("session-" + id + "-details"), className)[0].textContent);
},

// Initialize settings form handlers.
initSettingsForm: function() {
	var settingsForm = document.querySelector("#settings > form");
	if (!settingsForm) return;
	
	// Select all inputs within fieldsets with class "form" under the settings form
	var inputs = settingsForm.querySelectorAll("form > fieldset .form input, form > fieldset .form select, form > fieldset .form textarea");
	
	// Find submit button within this specific form
	var submitButton = settingsForm.querySelector(".submit");
	if (submitButton) disable(submitButton);
	
	// Store original values for all inputs.
	this.otherSettingsOriginal = {};
	for (var i = 0; i < inputs.length; i++) {
		var input = inputs[i];
		if (input.type == "checkbox" || input.type == "radio") {
			this.otherSettingsOriginal[input.id || input.name] = input.checked;
		} else {
			this.otherSettingsOriginal[input.id || input.name] = input.value;
		}
	}
	
	// Set up change handlers for all inputs.
	for (var i = 0; i < inputs.length; i++) {
		var input = inputs[i];
		input.onchange = function() {
			Settings.checkSettingsChanged();
		};
		// Also handle input events for text inputs
		if (input.type == "text" || input.type == "email" || input.tagName == "TEXTAREA") {
			input.oninput = function() {
				Settings.checkSettingsChanged();
			};
		}
	}
},

// Check if the settings in the settings form have changed.
checkSettingsChanged: function() {
	var settingsForm = document.querySelector("#settings > form");
	if (!settingsForm) return;
	
	// Select all inputs within fieldsets with class "form" under the settings form
	var inputs = settingsForm.querySelectorAll("form > fieldset .form input, form > fieldset .form select, form > fieldset .form textarea");
	
	// Find submit button within this specific form
	var submitButton = settingsForm.querySelector(".submit");
	var changed = false;
	
	// Check if any input has changed from its original value.
	for (var i = 0; i < inputs.length; i++) {
		var input = inputs[i];
		var inputKey = input.id || input.name;
		var originalValue = this.otherSettingsOriginal[inputKey];
		
		if (input.type == "checkbox" || input.type == "radio") {
			if (originalValue !== input.checked) {
				changed = true;
				break;
			}
		} else {
			if (originalValue !== input.value) {
				changed = true;
				break;
			}
		}
	}
	
	// Update button state.
	if (submitButton) {
		if (changed) enable(submitButton);
		else disable(submitButton);
	}
},

// Initialize password/email form.
initPasswordForm: function(hint) {
	var div = document.createElement("div");
	div.innerHTML = hint || "";
	this.passwordHint = div.innerHTML;

	var formConfig = {
		formId: "settingsPassword",
		fields: {
			"newPassword": {},
			"confirm": {},
			"email": {},
			"current": {}
		},
		fieldsValidated: {
			"newPassword": true, // Optional, starts valid
			"confirm": true, // Optional, starts valid
			"email": true, // Optional, starts valid
			"current": false // Required if changing password/email
		},
		timeouts: {},
		submitButtonId: "settingsPasswordEmail[submit]",
		ajaxController: "settings",
		newPasswordField: "newPassword",
		mutuallyExclusive: ["newPassword", "email"],
		hooks: {
			afterValidate: function(field, wasValidated, message, formConfig) {
				// Handle mutual exclusivity for newPassword/email
				if (field.id == "newPassword" || field.id == "email") {
					var otherFieldId = field.id == "newPassword" ? "email" : "newPassword";
					var otherField = getById(otherFieldId);
					var isEmpty = !field.value || field.value.length === 0;
					
					// If this field has any value (valid or invalid) and other field is empty, clear other's error
					if (!isEmpty && otherField && !otherField.value) {
						formConfig.fieldsValidated[otherFieldId] = true;
						var otherMsg = getById(otherFieldId + "-message");
						if (otherMsg) otherMsg.innerHTML = otherFieldId == "newPassword" ? Settings.passwordHint : "";
					}
				}
				if (field.id == "newPassword" && wasValidated && !field.value) return {message: Settings.passwordHint};
			},
			beforeButtonUpdate: function(formConfig) {
				// Handle current password conditional requirement
				var newPasswordField = getById("newPassword");
				var emailField = getById("email");
				var currentField = getById("current");
				var hasValidChanges = (formConfig.fieldsValidated["newPassword"] && newPasswordField && newPasswordField.value) || 
				                      (formConfig.fieldsValidated["email"] && emailField && emailField.value);
				
				if (!hasValidChanges) {
					// No valid changes - current password not required
					formConfig.fieldsValidated["current"] = true;
					var currentMsg = getById("current-message");
					if (currentMsg) currentMsg.innerHTML = "";
				} else {
					// Valid changes exist - current password becomes required
					if (!currentField || !currentField.value) {
						// Current is empty but required - mark as invalid
						formConfig.fieldsValidated["current"] = false;
						var currentMsg = getById("current-message");
						if (currentMsg && !currentMsg.innerHTML) {
							// Show passwordTooShort message
							Ajax.request({
								"url": eso.baseURL + "ajax.php?controller=settings",
								"success": function() {
									currentMsg.innerHTML = this.result.message;
									Form.updateButtonState(formConfig);
								},
								"post": "action=validate&field=current&form=settingsPassword&value="
							});
						}
					}
				}
			}
		},
		customButtonState: function(formConfig) {
			// Check if at least one field has been changed (newPassword or email has a value)
			var newPasswordField = getById("newPassword");
			var emailField = getById("email");
			var hasChanges = (newPasswordField && newPasswordField.value) || (emailField && emailField.value);
			
			// If no changes, button should be disabled
			if (!hasChanges) return false;
			
			// Confirm password is only required when newPassword has a value
			var confirmRequired = newPasswordField && newPasswordField.value;
			
			// Temporarily mark confirm as valid if it's not required
			var originalConfirmValidated = formConfig.fieldsValidated["confirm"];
			if (!confirmRequired) {
				formConfig.fieldsValidated["confirm"] = true;
			}
			
			// Check all fields
			var formCompleted = true;
			for (var fieldId in formConfig.fieldsValidated) {
				if (!formConfig.fieldsValidated[fieldId]) {
					formCompleted = false;
					break;
				}
			}
			
			// Restore original confirm validation state
			formConfig.fieldsValidated["confirm"] = originalConfirmValidated;
			
			return formCompleted;
		}
	};
	
	// Initialize Form
	Form.init(formConfig);
	
	// Set initial button state (disabled)
	var submitButton = Form.getSubmitButton(formConfig.submitButtonId);
	if (submitButton) disable(submitButton);
	
	// Store config for later use
	this.passwordFormConfig = formConfig;
},

// Initialize username form.
initUsernameForm: function() {
	var formConfig = {
		formId: "settingsUser",
		fields: {
			"name": {},
			"password": {}
		},
		fieldsValidated: {
			"name": false,
			"password": false
		},
		timeouts: {},
		submitButtonId: "settingsUsername[submit]",
		ajaxController: "settings",
		customButtonState: function(formConfig) {
			// Check if both fields have values (not just validated)
			var nameField = getById("name");
			var passwordField = getById("password");
			var hasValues = (nameField && nameField.value) && (passwordField && passwordField.value);
			
			// If either field is empty, button should be disabled
			if (!hasValues) return false;
			
			// Both fields have values - check if they're validated
			var formCompleted = true;
			for (var fieldId in formConfig.fieldsValidated) {
				if (!formConfig.fieldsValidated[fieldId]) {
					formCompleted = false;
					break;
				}
			}
			
			return formCompleted;
		}
	};
	
	// Initialize Form with keyup support for select+delete scenarios
	Form.init(formConfig, {includeKeyup: true});
	
	// Set initial button state (disabled)
	var submitButton = Form.getSubmitButton(formConfig.submitButtonId);
	if (submitButton) disable(submitButton);
	
	// Store config for later use
	this.usernameFormConfig = formConfig;
}

};

// "Online members" JavaScript.
var Online = {

poller: null,
currentMemberIds: [],

init: function() {
	// Only initialize if we're on the online page and refresh is enabled.
	if (typeof eso.onlineRefreshInterval === "undefined" || !eso.onlineRefreshInterval) return;
	if (!getById("membersOnline")) return;
	
	// Collect current member IDs from the page.
	this.currentMemberIds = this.getMemberIdsFromDOM();
	
	// Start polling for updates.
	this.poller = new Poller({
		interval: eso.onlineRefreshInterval,
		request: function() {
			return {"url": eso.baseURL + "ajax.php?controller=online", "post": "action=getOnlineMembers"};
		},
		update: Online.refresh
	});
	this.poller.start();
},

// Get member IDs currently displayed in the DOM.
getMemberIdsFromDOM: function() {
	var ids = [];
	var container = getById("membersOnline");
	if (!container) return ids;
	var elements = container.querySelectorAll("[data-member-id]");
	for (var i = 0; i < elements.length; i++) {
		ids.push(parseInt(elements[i].getAttribute("data-member-id")));
	}
	return ids;
},

refresh: function(result) {
	if (!result || !result.memberIds) return;
	
	var container = getById("membersOnline");
	if (!container) return;
	
	var newIds = result.memberIds;
	var oldIds = Online.currentMemberIds;
	var members = result.members;
	
	// Find members to remove (in old but not in new).
	var toRemove = [];
	for (var i = 0; i < oldIds.length; i++) {
		if (newIds.indexOf(oldIds[i]) === -1) {
			toRemove.push(oldIds[i]);
		}
	}
	
	// Find members to add (in new but not in old).
	var toAdd = [];
	for (var i = 0; i < newIds.length; i++) {
		if (oldIds.indexOf(newIds[i]) === -1) {
			toAdd.push(newIds[i]);
		}
	}
	
	// Find members to update (in both).
	var toUpdate = [];
	for (var i = 0; i < newIds.length; i++) {
		if (oldIds.indexOf(newIds[i]) !== -1) {
			toUpdate.push(newIds[i]);
		}
	}
	
	// Animate out removed members.
	for (var i = 0; i < toRemove.length; i++) {
		Online.animateRemoveMember(toRemove[i]);
	}
	
	// Update existing members (no animation, just refresh text).
	for (var i = 0; i < toUpdate.length; i++) {
		Online.updateMember(toUpdate[i], members[toUpdate[i]]);
	}
	
	// Add new members with animation.
	for (var i = 0; i < toAdd.length; i++) {
		Online.animateAddMember(members[toAdd[i]]);
	}
	
	// Update our tracking array.
	Online.currentMemberIds = newIds;
	
	// Handle empty state.
	if (newIds.length === 0 && container.querySelector(".p")) {
		container.innerHTML = eso.noMembersOnlineHTML;
	}
},

// Build HTML for a single member.
buildMemberHTML: function(member) {
	return member.html || "";
},

// Animate a new member appearing (similar to Conversation.animateNewPost).
animateAddMember: function(member) {
	var container = getById("membersOnline");
	if (!container) return;
	
	// Remove "no members" message if present.
	var msg = container.querySelector(".msg");
	if (msg) container.removeChild(msg);
	
	// Create the element.
	var temp = document.createElement("div");
	temp.innerHTML = this.buildMemberHTML(member);
	var element = temp.firstChild;
	
	// Insert at the top (most recently active).
	if (container.firstChild) {
		container.insertBefore(element, container.firstChild);
	} else {
		container.appendChild(element);
	}
	
	// Animate if JS effects are enabled.
	show(element, {animation: "collapse"});
},

// Animate a member disappearing.
animateRemoveMember: function(memberId) {
	var container = getById("membersOnline");
	if (!container) return;
	
	var element = container.querySelector("[data-member-id='" + memberId + "']");
	if (!element) return;
	
	// Animate if JS effects are enabled.
	hide(element, {animation: "collapse", done: function() {
		if (element.parentNode) element.parentNode.removeChild(element);
	}});
},

// Update an existing member's display (color and status text).
updateMember: function(memberId, member) {
	var container = getById("membersOnline");
	if (!container) return;
	
	var element = container.querySelector("[data-member-id='" + memberId + "']");
	if (!element) return;
	
	// Update the color class if changed.
	var currentClass = element.className;
	var newClass = currentClass.replace(/\bc\d+\b/, "c" + member.color);
	if (currentClass !== newClass) {
		element.className = newClass;
	}
	
	// Update the status text.
	var span = element.querySelector(".hdr > span");
	if (span) {
		span.innerHTML = member.lastActionText + " (" + member.lastSeenText + ")";
	}
}

};
