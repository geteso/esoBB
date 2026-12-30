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

// Emoticons JavaScript: the menu of emoticons in the formatting buttons.

var Emotes = {

insert: function(id, link) {
	Dropdown.closeAll(true);
	var editor = Conversation.editors[id];
	if (editor && editor.insertHTML && editor.insertHTML(link.innerHTML) !== false) return false;
	var textarea = getById(id + "-textarea"), scrollTop = textarea.scrollTop;
	var before = textarea.value.substr(0, textarea.selectionEnd), after = textarea.value.substr(textarea.selectionEnd);
	before += (/\S$/.test(before) ? " " : "") + link.getAttribute("data-code") + " ";
	textarea.value = before + after.replace(/^ /, "");
	textarea.scrollTop = scrollTop;
	textarea.focus();
	textarea.setSelectionRange(before.length, before.length);
	if (textarea.onkeyup) textarea.onkeyup();
	return false;
},

page: function(link, page) {
	var grid = Emotes.grid(link), top = Math.min((page - 1) * (grid.clientHeight + 1), grid.scrollHeight - grid.clientHeight);
	if (grid.animation) grid.animation.stop();
	grid.style.scrollSnapType = "none";
	grid.animation = new Animation(function(value, final) {
		grid.scrollTop = value;
		if (final) grid.style.scrollSnapType = "";
	}, {begin: grid.scrollTop, end: Math.max(0, top), duration: 15});
	grid.animation.start();
	return false;
},

move: function(link, direction) {
	return Emotes.page(link, Emotes.currentPage(Emotes.grid(link)) + direction);
},

scrolled: function(grid) {
	var middle = getElementsByClassName(grid.parentNode, "middle")[0];
	if (!middle) return;
	var current = Emotes.currentPage(grid), pages = Math.ceil((grid.scrollHeight + 1) / (grid.clientHeight + 1));
	if (current != grid.page) {
		grid.page = current;
		var from = 1, to = pages, more = "<span class='more'>..</span>";
		if (pages > 7) {
			if (current <= 4) to = 6;
			else if (current > pages - 4) from = pages - 5;
			else {from = current - 2; to = current + 2;}
		}
		var html = from > 1 ? more : "";
		for (var i = from; i <= to; i++) html += "<span class='page link" + (i == current ? " current" : "") + "' onclick='Emotes.page(this," + i + ")'>" + i + "</span>";
		middle.innerHTML = html + (to < pages ? more : "");
	}
	getElementsByClassName(grid.parentNode, "previous")[0].className = "previous" + (grid.scrollTop < 1 ? " disabled" : "");
	getElementsByClassName(grid.parentNode, "next")[0].className = "next" + (grid.scrollTop > grid.scrollHeight - grid.clientHeight - 1 ? " disabled" : "");
},

grid: function(link) {
	while (!Dropdown.hasClass(link, "emotes")) link = link.parentNode;
	return getElementsByClassName(link, "emoteGrid")[0];
},

currentPage: function(grid) {
	return Math.ceil((grid.scrollTop - 1) / (grid.clientHeight + 1)) + 1;
}

};
