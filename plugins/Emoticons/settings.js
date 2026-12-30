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

// Emoticons JavaScript: the plugin's settings.
var EmoticonSettings = {

row: function(element) {
	while (element.nodeName != "LI" || !element.getAttribute("data-codes")) element = element.parentNode;
	return element;
},

list: function(element) {
	while (!/\bemoticons\b/.test(element.className)) element = element.parentNode;
	return element;
},

rows: function(list) {
	var rows = list.getElementsByTagName("ul")[0].children, result = [];
	for (var i = 0; i < rows.length; i++) if (rows[i].showing !== false) result.push(rows[i]);
	return result;
},

addRows: function(list, rows) {
	var ul = list.getElementsByTagName("ul")[0], first = !EmoticonSettings.rows(list).length;
	if (first) ul.innerHTML = "";
	for (var i = 0; i < rows.length; i++) {
		ul.appendChild(rows[i]);
		if (!first) show(rows[i], {animation: "collapse"});
	}
	if (first && !list.showing) show(list, {animation: "collapse"});
},

removeRows: function(list, rows) {
	var ul = list.getElementsByTagName("ul")[0], remove = function(row) {
		return function() {if (row.parentNode) row.parentNode.removeChild(row);};
	};
	for (var i = 0; i < rows.length; i++) rows[i].showing = false;
	if (!EmoticonSettings.rows(list).length) hide(list, {animation: "collapse", done: function() {ul.innerHTML = "";}});
	else for (i = 0; i < rows.length; i++) hide(rows[i], {animation: "collapse", done: remove(rows[i])});
},

request: function(action, ids, data, success, failure) {
	var post = {"action": "settings", "plugin": "Emoticons", "do": action, "ids": ids}, messages = ["changesSaved", "emoticonCodeUsed", "emoticonCodesUsed", "emoticonImageError"];
	var form = data instanceof FormData, query = "";
	for (var i in post) {
		if (form) data.append(i, post[i]);
		else query += i + "=" + encodeURIComponent(post[i]) + "&";
	}
	for (i = 0; i < messages.length; i++) Messages.hideMessage(messages[i]);
	Ajax.request({
		"url": eso.baseURL + "ajax.php?controller=admin&section=plugins",
		"post": form ? data : query + (data || ""),
		"success": function() {
			if (this.result) success(this.result);
			else if (failure) failure();
		}
	});
	return false;
},

set: function(row, on) {
	row.className = on ? "enabled" : "";
	var link = getElementsByClassName(row, on ? "enable" : "disable")[0];
	if (link) {link.className = on ? "disable" : "enable"; link.innerHTML = eso.language[link.className];}
},

toggle: function(link) {
	return EmoticonSettings.toggleRows([EmoticonSettings.row(link)], /enable/.test(link.className));
},

toggleAll: function(link) {
	return EmoticonSettings.toggleRows(EmoticonSettings.rows(EmoticonSettings.list(link)), /enable/.test(link.className));
},

toggleRows: function(rows, on) {
	var ids = [];
	for (var i = 0; i < rows.length; i++) ids.push(rows[i].getAttribute("data-id"));
	return EmoticonSettings.request(on ? "enable" : "disable", ids.join(","), "", function(changed) {
		for (var i = 0; i < rows.length; i++) if (changed.indexOf(rows[i].getAttribute("data-id")) > -1) EmoticonSettings.set(rows[i], on);
		EmoticonSettings.update();
	});
},

update: function() {
	var lists = getElementsByClassName(getById("plugin-Emoticons-settings"), "emoticons");
	for (var i = 0; i < lists.length; i++) {
		if (lists[i].id == "emoticonsChosen") continue;
		var rows = EmoticonSettings.rows(lists[i]), action = "enable";
		for (var j = 0; j < rows.length; j++) if (rows[j].className == "enabled") action = "disable";
		var all = getElementsByClassName(lists[i], "all")[0];
		all.className = "all " + action;
		all.innerHTML = eso.language[action + " all"];
		getElementsByClassName(lists[i], "count")[0].innerHTML = rows.length;
	}
},

focus: function(input) {
	input.initValue = input.value;
},

key: function(input, e) {
	if (e.keyCode == 27) input.value = input.initValue;
	if (e.keyCode != 13 && e.keyCode != 27) return true;
	input.blur();
	return false;
},

save: function(input, field) {
	var row = EmoticonSettings.row(input), old = input.initValue;
	var value = field == "codes" ? input.value.replace(/^[\s,]+|[\s,]+$/g, "").replace(/[\s,]+/g, ", ") : input.value.replace(/^\s+|\s+$/g, "");
	input.value = value || old;
	if (!value || value == old) return;
	EmoticonSettings.request(field, row.getAttribute("data-id"), "value=" + encodeURIComponent(value), function(value) {
		input.value = value;
		if (field == "codes") row.setAttribute("data-codes", value);
	}, function() {
		input.value = old;
	});
},

confirm: function(key, row, extra, button, action) {
	var text = document.createElement("i");
	text.appendChild(document.createTextNode(getElementsByClassName(row, "name")[0].value));
	Messages.showMessage(key, "warning", eso.language[key].replace("%s", "<i>" + text.innerHTML + "</i>") + (extra || "<br>")
		+ "<div class='gap'></div><input type='button' value='" + eso.language[button] + "' onclick='EmoticonSettings." + action + "()'/> <input type='button' value='" + eso.language["Cancel"] + "' onclick='Messages.hideMessage(\"" + key + "\")'/>");
},

confirmDelete: function(link) {
	EmoticonSettings.confirm("deleteEmoticon", EmoticonSettings.deleting = EmoticonSettings.row(link), "", "Delete emoticon", "remove");
	return false;
},

remove: function() {
	var row = EmoticonSettings.deleting;
	Messages.hideMessage("deleteEmoticon");
	EmoticonSettings.request("delete", row.getAttribute("data-id"), "", function() {
		EmoticonSettings.removeRows(EmoticonSettings.list(row), [row]);
		EmoticonSettings.update();
	});
},

chooseImage: function(link) {
	EmoticonSettings.replacing = EmoticonSettings.row(link);
	getById("emoticonImage").value = "";
	getById("emoticonImage").click();
	return false;
},

confirmReplace: function(input) {
	if (!input.files.length) return;
	var row = EmoticonSettings.replacing;
	EmoticonSettings.confirm("replaceImage", row, "<div class='replaceImage'><img src='" + row.getElementsByTagName("img")[0].src + "' alt=''/> &rarr; <img src='" + URL.createObjectURL(input.files[0]) + "' alt=''/></div>", "Replace image", "replace");
},

replace: function() {
	var row = EmoticonSettings.replacing, file = getById("emoticonImage").files[0], data = new FormData();
	data.append("emoticonImage", file);
	Messages.hideMessage("replaceImage");
	EmoticonSettings.upload("replace", row.getAttribute("data-id"), data, [file], "", function(rows) {
		row.parentNode.replaceChild(EmoticonSettings.create(rows[0]), row);
	});
},

create: function(html) {
	var ul = document.createElement("ul");
	ul.innerHTML = html;
	return ul.firstChild;
},

upload: function(action, id, data, files, codes, success, failure) {
	var sizes = [];
	for (var i = 0; i < files.length; i++) sizes.push(files[i].size);
	return EmoticonSettings.request("check", "", "codes=" + encodeURIComponent(codes) + "&sizes=" + sizes.join(","), function() {
		EmoticonSettings.request(action, id, data, success, failure);
	}, failure);
},

add: function() {
	var chosen = EmoticonSettings.rows(getById("emoticonsChosen")), data = new FormData(), files = [], codes = [];
	for (var i = 0; i < chosen.length; i++) {
		files.push(chosen[i].file);
		codes.push(getElementsByClassName(chosen[i], "codes")[0].value);
		data.append("emoticonFiles[]", files[i]);
		data.append("emoticonCodes[]", codes[i]);
		data.append("emoticonNames[]", getElementsByClassName(chosen[i], "name")[0].value);
	}
	disable(getById("addEmoticons"));
	return EmoticonSettings.upload("add", "", data, files, codes.join("\n"), function(rows) {
		var added = [], done = [];
		for (var i in rows) {
			added.push(EmoticonSettings.create(rows[i]));
			done.push(chosen[i]);
		}
		if (getById("emoticonsCustom").className == "hidden") Settings.toggleFieldset("emoticonsCustom");
		EmoticonSettings.addRows(EmoticonSettings.list(getById("emoticonsCustom")), added);
		EmoticonSettings.update();
		EmoticonSettings.removeChosen(done);
	}, EmoticonSettings.updateChosen);
},

chosen: function(input) {
	var list = getById("emoticonsChosen"), rows = [], old = EmoticonSettings.rows(list);
	var text = function(key) {return eso.language[key].replace(/'/g, "&#39;");};
	for (var i = 0; i < input.files.length; i++) {
		var row = document.createElement("li");
		row.file = input.files[i];
		row.innerHTML = "<div class='hdr'><div class='controls'><a href='#' onclick='return EmoticonSettings.removeChosen([this.parentNode.parentNode.parentNode])'>" + eso.language["remove"] + "</a></div><div class='picture'><img class='emoticon' alt=''/></div><input type='text' class='text name' maxlength='40' title='" + text("Name") + "' placeholder='" + text("Enter a name") + "'/><small><abbr title='" + text("emoticonCodesInfo") + "'>" + eso.language["Code"] + "</abbr></small><input type='text' class='text codes' maxlength='255' oninput='EmoticonSettings.updateChosen()' title='" + text("Codes") + "' placeholder='" + text("emoticonCodesExample") + "'/></div>";
		row.getElementsByTagName("img")[0].src = URL.createObjectURL(row.file);
		rows.push(row);
	}
	if (rows.length) {
		for (i = 0; i < old.length; i++) old[i].parentNode.removeChild(old[i]);
		EmoticonSettings.addRows(list, rows);
		EmoticonSettings.updateChosen();
	}
	else if (old.length) EmoticonSettings.removeChosen(old);
},

removeChosen: function(rows) {
	var list = getById("emoticonsChosen"), files = new DataTransfer();
	EmoticonSettings.removeRows(list, rows);
	rows = EmoticonSettings.rows(list);
	for (var i = 0; i < rows.length; i++) files.items.add(rows[i].file);
	getById("emoticonFiles").files = files.files;
	EmoticonSettings.updateChosen();
	return false;
},

updateChosen: function() {
	var rows = EmoticonSettings.rows(getById("emoticonsChosen")), button = getById("addEmoticons"), ready = rows.length;
	for (var i = 0; i < rows.length; i++) if (!/[^\s,]/.test(getElementsByClassName(rows[i], "codes")[0].value)) ready = false;
	button.getElementsByTagName("input")[0].value = eso.language[rows.length > 1 ? "Add emoticons" : "Add emoticon"];
	if (ready) enable(button);
	else disable(button);
}

};
