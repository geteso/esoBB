<?php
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
if (!defined("IN_ESO")) exit;

/**
 * Emoticons plugin: converts emoticon text entities into graphic
 * emoticons.
 */
class Emoticons extends Plugin {

var $id = "Emoticons";
var $name = "Emoticons";
var $version = "1.1";
var $description = "Converts emoticon text entities into graphic emoticons";
var $author = "the esoBB team";
var $defaultConfig = array(
	"off" => array(),
	"codes" => array(),
	"custom" => array(),
	"lastId" => 0
);

var $emoticonDir = "plugins/Emoticons/";

function init()
{
    global $config, $language;

	parent::init();
	
	$this->addStyle();
	
	// Language definitions.
	$this->eso->addLanguage("Disable emoticons", "Disable image emoticons");

	// If we're on the settings view, add the emoticon setting!
	if ($this->eso->action == "settings") {
		$this->eso->controller->addHook("init", array($this, "addEmoticonSettings"));
	}
	
	$this->eso->addHook("init", array($this, "addEmoticonFormatter"));

	if ($this->eso->action == "conversation") {
		$this->eso->controller->addHook("displayPost", array($this, "updateEmoticons"));
		$this->eso->addLanguage("Emotes", "Emotes");
		$this->eso->controller->addHook("getEditControls", array($this, "addEmotesMenu"));
		if (!defined("AJAX_REQUEST")) {
			$this->eso->addScript("{$this->emoticonDir}emotes.js", 1000);
			$this->eso->addCSS("{$this->emoticonDir}emotes.css");
		}
	}
}

// Add the emoticon CSS style to the head.
function addStyle()
{
	$this->eso->addToHead("<style type='text/css'>.emoticon, .p .body p > .emoticon {width:16px; height:16px; object-fit:contain; background:url({$this->emoticonDir}emoticons.svg); background-repeat:no-repeat} li .emoticon {margin-bottom:-4px} .p .body h3 .emoticon {zoom:1.2; margin-bottom:-3px} .emoticon[style*=' -440px'], .p .body p > .emoticon[style*=' -440px'] {width:19px}</style>");
}

// Add a menu with a box for each emoticon.
function addEmotesMenu($controller, &$controls, $id)
{
	$text = !empty($this->eso->user["emoticons"]);
	$formatter = $this->eso->formatter->modes["emoticons"];
	$columns = $text ? 5 : 7;
	$boxes = 0;
	$grid = "";
	foreach ($formatter->all as $emoticon) {
		if (!$emoticon["on"]) continue;
		$code = sanitize($emoticon["codes"][0]);
		$wide = $text && strlen($emoticon["codes"][0]) > 8;
		$boxes += $wide ? 2 : 1;
		$grid .= "<a href='#' title='" . sanitize(($emoticon["name"] ? "{$emoticon["name"]}: " : "") . implode(", ", $emoticon["codes"])) . "' data-code='$code'" . ($wide ? " class='wide'" : "") . " onclick='return Emotes.insert(\"$id\",this)'>" . ($text ? $code : $formatter->html($emoticon, $emoticon["codes"][0])) . "</a>";
	}
	if (!$boxes) return;
	$grid .= str_repeat("<span></span>", ($columns - $boxes % $columns) % $columns);

	$pages = ceil($boxes / ($columns * 5));
	$html = "<span class='emotes'><span class='emoteGrid" . ($text ? " text" : "") . "' onscroll='Emotes.scrolled(this)'>$grid</span>";
	if ($pages > 1) {
		$html .= "<ul class='pg pages emotePages'><li class='left'><a href='#' class='previous disabled' onclick='return Emotes.move(this,-1)'></a></li><li class='middle'>";
		for ($p = 1; $p <= ($pages > 7 ? 6 : $pages); $p++) $html .= "<span class='page link" . ($p == 1 ? " current" : "") . "' onclick='Emotes.page(this,$p)'>$p</span>";
		if ($pages > 7) $html .= "<span class='more'>..</span>";
		$html .= "</li><li class='right'><a href='#' class='next' onclick='return Emotes.move(this,1)'></a></li></ul>";
	}
	$html .= "</span>";

	$controls[905] = $this->eso->htmlDropdown("Emotes", $html, array("panel" => true));
}

// Add the emoticon formatter that will parse and unparse emoticons.
function addEmoticonFormatter()
{
	$this->eso->formatter->addFormatter("emoticons", "Formatter_Emoticons");

	// Convert emoticons to text in the feed.
	if ($this->eso->action == "feed") $this->eso->controller->addHook("formatPost", array($this, "revertEmoticons"));
}

function updateEmoticons($controller, &$post)
{
	$post = $this->eso->formatter->modes["emoticons"]->update($post, empty($this->eso->user["emoticons"]));
}

function revertEmoticons($controller, &$post)
{
	$post = $this->eso->formatter->modes["emoticons"]->revert($post);
}

// This is the part where we add the setting to the settings screen. Fun!
function addEmoticonSettings(&$settings)
{
	global $language;

	$settings->addToForm("settingsOther", array(
		"id" => "emoticons",
		"html" => "<label for='emoticons' class='checkbox'>{$language["Disable emoticons"]} " . (empty($this->eso->user["emoticons"]) ? "<img src='js/x.gif' style='background-position:0 0' alt=':)' class='emoticon'/>" : ":)") . "</label> <input id='emoticons' type='checkbox' class='checkbox' name='emoticons' value='1' " .  (!empty($this->eso->user["emoticons"]) ? "checked='checked' " : "") . "/>",
		"databaseField" => "emoticons",
		"checkbox" => true
	), 600);
}

// The settings: a form to add emoticons, and a list of all of them.
function settings()
{
	global $config, $language;
	foreach (array(
		"Upload image(s)" => "Upload image(s)",
		"emoticonFiles" => "Supported images: JPEG, PNG, GIF, WebP.<br/>Larger images will be automatically resized to be 64 pixels high.",
		"Add emoticon" => "Add emoticon",
		"Add emoticons" => "Add emoticons",
		"Enter a name" => "Enter a name",
		"emoticonCodesExample" => "ex. :crazy:, o_0",
		"Code" => "Code",
		"emoticonCodesInfo" => "Any of these codes in a post will be replaced with the emoticon. Separate them with commas.",
		"remove" => "remove",
		"Your emoticons" => "Your emoticons",
		"Included emoticons" => "Included emoticons",
		"enable all" => "enable all",
		"disable all" => "disable all",
		"delete" => "delete",
		"Name" => "Name",
		"Codes" => "Codes",
		"Replace image" => "Replace image",
		"replaceImage" => "Are you sure you want to <strong>replace the image</strong> for %s? Posts that use it will show the new one.",
		"Delete emoticon" => "Delete emoticon",
		"deleteEmoticon" => "Are you sure you want to <strong>delete</strong> %s? Posts that use it will show its code instead."
	) as $k => $v) $this->eso->addLanguage($k, $v);
	$this->eso->addLanguageToJS("enable", "disable", "enable all", "disable all", "Name", "Codes", "Enter a name", "emoticonCodesExample", "Code", "emoticonCodesInfo", "remove", "Add emoticon", "Add emoticons", "deleteEmoticon", "Delete emoticon", "replaceImage", "Replace image", "Cancel");
	$this->eso->addMessage("emoticonCodeUsed", "warning", "<strong>%s</strong> is already used by another emoticon.");
	$this->eso->addMessage("emoticonCodesUsed", "warning", "These codes are already used by other emoticons: <strong>%s</strong>");
	$this->eso->addMessage("emoticonImageError", "warning", "<strong>%s</strong> couldn't be used. Make sure that it's a JPEG, PNG, GIF or WebP image, and that it isn't too big.");
	$this->eso->addMessage("emoticonsTooBig", "warning", "These images are too big to upload. Each one can be up to %s MB, and all of them together can be up to %s MB.");
	$this->eso->addMessage("emoticonsTooMany", "warning", "You can only upload %s images at a time.");
	$this->eso->addScript("{$this->emoticonDir}settings.js", 1000);
	$this->eso->addCSS("{$this->emoticonDir}settings.css");
	if (!in_array($this->id, $config["loadedPlugins"])) $this->addStyle();

	$types = "image/jpeg,image/png,image/gif,image/webp";
	$html = "<div id='emoticonsChosen' class='emoticons custom' style='display:none'><ul class='list'></ul></div>
<ul class='form' id='emoticonsForm'>
<li><label for='emoticonFiles'>{$language["Upload image(s)"]}</label> <div><input type='file' class='text' size='20' id='emoticonFiles' multiple='multiple' accept='$types' onchange='EmoticonSettings.chosen(this)'/><small>{$language["emoticonFiles"]}</small></div></li>
<li><label></label> " . $this->eso->skin->button(array("value" => $language["Add emoticon"], "id" => "addEmoticons", "class" => "buttonDisabled", "disabled" => "disabled", "onclick" => "return EmoticonSettings.add()")) . "</li>
</ul>
<input type='file' id='emoticonImage' accept='$types' style='display:none' onchange='EmoticonSettings.confirmReplace(this)'/>";

	$formatter = new Formatter_Emoticons($this->eso->formatter);
	foreach (array("emoticonsCustom" => "Your emoticons", "emoticonsIncluded" => "Included emoticons") as $id => $title) {
		$custom = $id == "emoticonsCustom";
		$ids = array();
		$on = 0;
		foreach ($formatter->all as $emoticonId => $emoticon) {
			if ($emoticon["custom"] != $custom) continue;
			$ids[] = $emoticonId;
			if ($emoticon["on"]) $on++;
		}
		$count = count($ids);
		$rows = implode("", $this->settingsRows($ids));
		$all = $on ? "disable" : "enable";
		$html .= "
<div class='emoticons" . ($custom ? " custom" : "") . "'" . ($count ? "" : " style='display:none'") . ">
<div id='$id'" . ($custom ? "" : " class='hidden'") . ">
<div class='hdr'><div class='controls'><a href='#' class='all $all' onclick='return EmoticonSettings.toggleAll(this)'>{$language["$all all"]}</a></div><h3><a href='#' onclick='Settings.toggleFieldset(\"$id\");return false'>{$language[$title]} (<span class='count'>$count</span>)</a></h3></div>
<ul class='list' id='{$id}Form'" . ($custom ? "" : " style='display:none'") . ">$rows</ul>
</div>
</div>";
	}
	return $html;
}

// Get the HTML for an emoticon in the list. Custom ones have a name, and their image can be replaced.
function settingsRow($id, $emoticon, $image)
{
	global $language;
	$action = $emoticon["on"] ? "disable" : "enable";
	$controls = array(200 => "<a href='#' class='$action' onclick='return EmoticonSettings.toggle(this)'>{$language[$action]}</a>");
	if ($emoticon["custom"]) {
		$controls[100] = "<a href='#' class='delete' onclick='return EmoticonSettings.confirmDelete(this)'>{$language["delete"]}</a>";
		$image = "<a href='#' title='{$language["Replace image"]}' onclick='return EmoticonSettings.chooseImage(this)'>$image</a>";
	}
	$codes = sanitize(implode(", ", $emoticon["codes"]));
	$html = "<li" . ($emoticon["on"] ? " class='enabled'" : "") . " data-id='" . sanitize($id) . "' data-codes='$codes'><div class='hdr'><div class='controls'>" . $this->eso->htmlControls($controls) . "</div><div class='" . ($emoticon["custom"] ? "controls " : "") . "picture'>$image</div>";
	foreach (array("name" => $emoticon["custom"] ? sanitize($emoticon["name"]) : false, "codes" => $codes) as $field => $value) {
		if ($value !== false) $html .= "<input type='text' class='text editable $field' value='$value' title='{$language[ucfirst($field)]}' maxlength='" . ($field == "name" ? 40 : 255) . "' onfocus='EmoticonSettings.focus(this)' onblur='EmoticonSettings.save(this,\"$field\")' onkeydown='return EmoticonSettings.key(this,event)'/>";
	}
	return "$html</div></li>";
}

function addEmoticons()
{
	global $config;
	$settings =& $config["Emoticons"];
	$added = $used = array();
	if (!isset($_FILES["emoticonFiles"]) or !is_array($_FILES["emoticonFiles"]["name"])) return false;
	foreach ($_FILES["emoticonFiles"]["name"] as $i => $fileName) {
		$codes = $this->splitCodes(@$_POST["emoticonCodes"][$i]);
		if (!$fileName or !$codes) continue;
		if ($alreadyUsed = $this->usedCodes($codes)) {
			$used = array_merge($used, $alreadyUsed);
			continue;
		}
		foreach ($_FILES["emoticonFiles"] as $k => $v) $_FILES["emoticonImage"][$k] = $v[$i];
		$id = "emoticon-" . ($settings["lastId"] + 1);
		if (!($image = $this->saveImage("emoticonImage", $id))) continue;

		// If it wasn't given a name, use the file's.
		$name = $this->cleanName(@$_POST["emoticonNames"][$i]);
		if ($name === "") $name = $this->cleanName(preg_replace("/\.[^.]*$/", "", $fileName));
		$settings["custom"][$id] = array("name" => $name, "codes" => $codes) + $image + array("version" => 0);
		$settings["lastId"]++;
		$added[$i] = $id;
	}
	if ($used) $this->showUsedCodes($used);
	if (!$added or !$this->saveConfig()) return false;
	$this->eso->message("changesSaved");
	return $this->settingsRows($added);
}

// Replace the image of a custom emoticon.
function replaceImage($id)
{
	global $config;
	$emoticon =& $config["Emoticons"]["custom"][$id];
	$oldFormat = $emoticon["format"];
	if (!($image = $this->saveImage("emoticonImage", $id))) return false;
	$emoticon = array_merge($emoticon, $image, array("version" => $emoticon["version"] + 1));
	if (!$this->saveConfig()) return false;
	if ($image["format"] != $oldFormat) @unlink(PATH_UPLOADS . "/$id.$oldFormat");
	$this->eso->message("changesSaved");
	return $this->settingsRows(array($id));
}

// Get the HTML for some emoticons in the list.
function settingsRows($ids)
{
	$formatter = new Formatter_Emoticons($this->eso->formatter);
	foreach ($ids as $i => $id) {
		$emoticon = $formatter->all[$id];
		$ids[$i] = $this->settingsRow($id, $emoticon, $formatter->html($emoticon, $emoticon["codes"][0]));
	}
	return $ids;
}

// Make a change to the list of emoticons.
function settingsAjax()
{
	global $config;
	$settings =& $config["Emoticons"];
	$formatter = new Formatter_Emoticons($this->eso->formatter);
	$ids = array_values(array_intersect(explode(",", desanitize((string)@$_POST["ids"])), array_keys($formatter->all)));
	$id = $ids ? $ids[0] : "";
	$custom = isset($settings["custom"][$id]);

	switch (@$_POST["do"]) {

		case "add":
			return $this->addEmoticons();

		case "replace":
			return $custom ? $this->replaceImage($id) : false;

		case "enable":
			$on = $used = array();
			foreach ($ids as $id) {
				if ($alreadyUsed = $this->usedCodes($formatter->all[$id]["codes"], $id)) {
					$used = array_merge($used, $alreadyUsed);
					continue;
				}
				$settings["off"] = array_values(array_diff($settings["off"], array($id)));
				$on[] = $id;
			}
			if ($used) $this->showUsedCodes($used);
			return $this->saveConfig() ? $on : false;

		case "disable":
			$settings["off"] = array_values(array_unique(array_merge($settings["off"], $ids)));
			return $this->saveConfig() ? $ids : false;

		case "name":
			$name = $this->cleanName(@$_POST["value"]);
			if (!$custom or $name === "") return false;
			$settings["custom"][$id]["name"] = $name;
			if (!$this->saveConfig()) return false;
			$this->eso->message("changesSaved");
			return $name;

		case "codes":
			$codes = $this->splitCodes(@$_POST["value"]);
			if (!$ids or !$codes) return false;
			if ($used = $this->usedCodes($codes, $id)) return $this->showUsedCodes($used);
			if ($custom) $settings["custom"][$id]["codes"] = $codes;
			else $settings["codes"][$id] = $codes;
			if (!$this->saveConfig()) return false;
			$this->eso->message("changesSaved");
			return implode(", ", $codes);

		case "delete":
			if (!$custom) return false;
			$file = PATH_UPLOADS . "/$id.{$settings["custom"][$id]["format"]}";
			unset($settings["custom"][$id]);
			$settings["off"] = array_values(array_diff($settings["off"], array($id)));
			if (!$this->saveConfig()) return false;
			@unlink($file);
			return true;

		case "check":
			$sizes = array_map("intval", explode(",", (string)@$_POST["sizes"]));
			$maxSize = $this->eso->uploader->maxUploadSize();
			$maxTotal = $this->eso->uploader->iniToBytes(ini_get("post_max_size"));
			if (count($sizes) > ini_get("max_file_uploads")) $this->eso->message("emoticonsTooMany", true, ini_get("max_file_uploads"));
			elseif (max($sizes) > $maxSize or array_sum($sizes) > $maxTotal) $this->eso->message("emoticonsTooBig", true, array(round($maxSize / 1048576, 1), round($maxTotal / 1048576, 1)));
			else {
				$codes = $used = array();
				foreach (explode("\n", (string)@$_POST["codes"]) as $line) {
					$line = $this->splitCodes($line);
					$used = array_merge($used, $this->usedCodes($line), array_intersect($line, $codes));
					$codes = array_merge($codes, $line);
				}
				return $used ? $this->showUsedCodes($used) : true;
			}
	}
	return false;
}

function saveConfig()
{
	global $config;
	if (writeConfigFile(PATH_CONFIG."/Emoticons.php", '$config["Emoticons"]', $config["Emoticons"])) return true;
	$this->eso->message("notWritable", false, "config/Emoticons.php");
	return false;
}

function cleanName($name)
{
	$name = trim(preg_replace("/[\s\p{C}]+/u", " ", desanitize((string)$name)));
	return preg_match("/^.{1,40}/u", $name, $match) ? trim($match[0]) : "";
}

function splitCodes($codes)
{
	$codes = preg_split("/[\s\p{Z}\p{Cc},]+/u", desanitize((string)$codes), -1, PREG_SPLIT_NO_EMPTY);
	return $codes ? array_values(array_unique($codes)) : array();
}

function usedCodes($codes, $id = false)
{
	$formatter = new Formatter_Emoticons($this->eso->formatter);
	$used = array();
	foreach ($codes as $code) if (isset($formatter->emoticons[$code]) and $formatter->ids[$code] !== $id) $used[] = $code;
	return $used;
}

function showUsedCodes($codes)
{
	$codes = array_unique($codes);
	$this->eso->message(count($codes) > 1 ? "emoticonCodesUsed" : "emoticonCodeUsed", true, sanitize(implode(", ", $codes)));
	return false;
}

function saveImage($key, $id)
{
	if (!is_writable(PATH_UPLOADS)) {
		$this->eso->message("notWritable", false, "uploads/");
		return false;
	}
	$uploader = $this->eso->uploader;
	$format = false;
	if ($file = $uploader->getUploadedFile($key, array("image/jpeg", "image/png", "image/gif", "image/webp"))) {
		list($width, $height) = $uploader->lastFileInfo;
		if ($this->isAnimated($file)) {
			$format = substr($uploader->lastFileInfo["mime"], 6);
			if (!$uploader->saveAs($file, PATH_UPLOADS . "/$id.$format")) $format = false;
		} else {
			$newHeight = min(64, $height);
			$result = $uploader->saveAsImage($file, PATH_UPLOADS . "/$id", array("width" => max(1, (int)round($width * $newHeight / $height)), "height" => $newHeight, "maxDimension" => 5000));
			if ($result["success"]) $format = $result["format"];
		}
	}
	if ($format) return array("format" => $format, "width" => max(1, min(48, (int)round($width * 16 / $height))));
	if ($uploader->lastError == "avatarError") $this->eso->message("emoticonImageError", true, sanitize($_FILES[$key]["name"]));
	else $this->eso->message($uploader->lastError);
	return false;
}

function isAnimated($file)
{
	$data = (string)@file_get_contents($file);
	if (substr($data, 0, 3) == "GIF") return preg_match_all('/\x21\xF9\x04.{4}\x00[\x21\x2C]/s', $data) > 1;
	if (substr($data, 12, 4) == "VP8X") return (bool)(ord($data[20]) & 2);
	return substr($data, 1, 3) == "PNG" && ($i = strpos($data, "acTL")) && $i < strpos($data, "IDAT");
}

// Add the table to the database.
function upgrade($oldVersion)
{
	global $config;
	
	if (!$this->eso->db->numRows("SHOW COLUMNS FROM {$config["tablePrefix"]}members LIKE 'emoticons'")) {
		$this->eso->db->query("ALTER TABLE {$config["tablePrefix"]}members ADD COLUMN emoticons tinyint(1) NOT NULL default '0'");
	}
}

function uninstall()
{
	global $config;

	if ($this->eso->db->numRows("SHOW COLUMNS FROM {$config["tablePrefix"]}members LIKE 'emoticons'")) {
		$this->eso->db->query("ALTER TABLE {$config["tablePrefix"]}members DROP COLUMN emoticons");
	}
	foreach ($config["Emoticons"]["custom"] as $id => $emoticon) @unlink(PATH_UPLOADS . "/$id.{$emoticon["format"]}");
}

}

class Formatter_Emoticons {
	
var $formatter;
var $emoticons = array(); // The HTML for each code that's in use.
var $all = array(); // Every emoticon, whether it's on or not.
var $ids = array(); // The emoticon that each code belongs to.
	
function __construct(&$formatter)
{
	$this->formatter = &$formatter;
	
	// Define the emoticons.
	$this->emoticons[":)"] = "<img src='js/x.gif' style='background-position:0 0' alt=':)' class='emoticon'/>";
	$this->emoticons[":]"] = "<img src='js/x.gif' style='background-position:0 0' alt=':]' class='emoticon'/>";
	$this->emoticons["=)"] = "<img src='js/x.gif' style='background-position:0 0' alt='=)' class='emoticon'/>";
	$this->emoticons["=]"] = "<img src='js/x.gif' style='background-position:0 0' alt='=]' class='emoticon'/>";
	$this->emoticons[":D"] = "<img src='js/x.gif' style='background-position:0 -20px' alt=':D' class='emoticon'/>";
	$this->emoticons[":d"] = "<img src='js/x.gif' style='background-position:0 -20px' alt=':d' class='emoticon'/>";
	$this->emoticons["=D"] = "<img src='js/x.gif' style='background-position:0 -20px' alt='=D' class='emoticon'/>";
	$this->emoticons["^_^"] = "<img src='js/x.gif' style='background-position:0 -40px' alt='^_^' class='emoticon'/>";
	$this->emoticons["^^"] = "<img src='js/x.gif' style='background-position:0 -40px' alt='^^' class='emoticon'/>";
	$this->emoticons[":("] = "<img src='js/x.gif' style='background-position:0 -60px' alt=':(' class='emoticon'/>";
	$this->emoticons["=("] = "<img src='js/x.gif' style='background-position:0 -60px' alt='=(' class='emoticon'/>";
	$this->emoticons["-_-"] = "<img src='js/x.gif' style='background-position:0 -80px' alt='-_-' class='emoticon'/>";
	$this->emoticons[";)"] = "<img src='js/x.gif' style='background-position:0 -100px' alt=';)' class='emoticon'/>";
	$this->emoticons[";]"] = "<img src='js/x.gif' style='background-position:0 -100px' alt=';]' class='emoticon'/>";
	$this->emoticons["^_-"] = "<img src='js/x.gif' style='background-position:0 -100px' alt='^_-' class='emoticon'/>";
	$this->emoticons["~_-"] = "<img src='js/x.gif' style='background-position:0 -100px' alt='~_-' class='emoticon'/>";
	$this->emoticons["-_^"] = "<img src='js/x.gif' style='background-position:0 -100px' alt='-_^' class='emoticon'/>";
	$this->emoticons["-_~"] = "<img src='js/x.gif' style='background-position:0 -100px' alt='-_~' class='emoticon'/>";
	$this->emoticons["^_^;"] = "<img src='js/x.gif' style='background-position:0 -120px; width:18px' alt='^_^;' class='emoticon'/>";
	$this->emoticons["^^;"] = "<img src='js/x.gif' style='background-position:0 -120px; width:18px' alt='^^;' class='emoticon'/>";
	$this->emoticons[">_<"] = "<img src='js/x.gif' style='background-position:0 -140px' alt='&gt;_&lt;' class='emoticon'/>";
	$this->emoticons[":/"] = "<img src='js/x.gif' style='background-position:0 -160px' alt=':/' class='emoticon'/>";
	$this->emoticons["=/"] = "<img src='js/x.gif' style='background-position:0 -160px' alt='=/' class='emoticon'/>";
	$this->emoticons[":\\"] = "<img src='js/x.gif' style='background-position:0 -160px' alt=':&#92;' class='emoticon'/>";
	$this->emoticons["=\\"] = "<img src='js/x.gif' style='background-position:0 -160px' alt='=&#92;' class='emoticon'/>";
	$this->emoticons[":x"] = "<img src='js/x.gif' style='background-position:0 -180px' alt=':x' class='emoticon'/>";
	$this->emoticons["=x"] = "<img src='js/x.gif' style='background-position:0 -180px' alt='=x' class='emoticon'/>";
	$this->emoticons[":|"] = "<img src='js/x.gif' style='background-position:0 -180px' alt=':|' class='emoticon'/>";
	$this->emoticons[":L"] = "<img src='js/x.gif' style='background-position:0 -180px' alt=':L' class='emoticon'/>";
	$this->emoticons[":l"] = "<img src='js/x.gif' style='background-position:0 -180px' alt=':l' class='emoticon'/>";
	$this->emoticons["=|"] = "<img src='js/x.gif' style='background-position:0 -180px' alt='=|' class='emoticon'/>";
	$this->emoticons["=L"] = "<img src='js/x.gif' style='background-position:0 -180px' alt='=L' class='emoticon'/>";
	$this->emoticons["=l"] = "<img src='js/x.gif' style='background-position:0 -180px' alt='=l' class='emoticon'/>";
	$this->emoticons["'_'"] = "<img src='js/x.gif' style='background-position:0 -180px' alt='&#39;_&#39;' class='emoticon'/>";
	$this->emoticons["<_<"] = "<img src='js/x.gif' style='background-position:0 -200px' alt='&lt;_&lt;' class='emoticon'/>";
	$this->emoticons[">_>"] = "<img src='js/x.gif' style='background-position:0 -220px' alt='&gt;_&gt;' class='emoticon'/>";
	$this->emoticons["x_x"] = "<img src='js/x.gif' style='background-position:0 -240px' alt='x_x' class='emoticon'/>";
	$this->emoticons["o_O"] = "<img src='js/x.gif' style='background-position:0 -260px' alt='o_O' class='emoticon'/>";
	$this->emoticons["O_o"] = "<img src='js/x.gif' style='background-position:0 -260px' alt='O_o' class='emoticon'/>";
	$this->emoticons["o_0"] = "<img src='js/x.gif' style='background-position:0 -260px' alt='o_0' class='emoticon'/>";
	$this->emoticons["0_o"] = "<img src='js/x.gif' style='background-position:0 -260px' alt='0_o' class='emoticon'/>";
	$this->emoticons[";_;"] = "<img src='js/x.gif' style='background-position:0 -280px' alt=';_;' class='emoticon'/>";
	$this->emoticons[":'("] = "<img src='js/x.gif' style='background-position:0 -280px' alt=':&#39;(' class='emoticon'/>";
	$this->emoticons[":O"] = "<img src='js/x.gif' style='background-position:0 -300px' alt=':O' class='emoticon'/>";
	$this->emoticons["=O"] = "<img src='js/x.gif' style='background-position:0 -300px' alt='=O' class='emoticon'/>";
	$this->emoticons[":o"] = "<img src='js/x.gif' style='background-position:0 -300px' alt=':o' class='emoticon'/>";
	$this->emoticons["=o"] = "<img src='js/x.gif' style='background-position:0 -300px' alt='=o' class='emoticon'/>";
	$this->emoticons[":P"] = "<img src='js/x.gif' style='background-position:0 -320px' alt=':P' class='emoticon'/>";
	$this->emoticons[":p"] = "<img src='js/x.gif' style='background-position:0 -320px' alt=':p' class='emoticon'/>";
	$this->emoticons["=P"] = "<img src='js/x.gif' style='background-position:0 -320px' alt='=P' class='emoticon'/>";
	$this->emoticons[";P"] = "<img src='js/x.gif' style='background-position:0 -320px' alt=';P' class='emoticon'/>";
	$this->emoticons[":["] = "<img src='js/x.gif' style='background-position:0 -340px' alt=':[' class='emoticon'/>";
	$this->emoticons["=["] = "<img src='js/x.gif' style='background-position:0 -340px' alt='=[' class='emoticon'/>";
	$this->emoticons[":3"] = "<img src='js/x.gif' style='background-position:0 -360px' alt=':3' class='emoticon'/>";
	$this->emoticons["=3"] = "<img src='js/x.gif' style='background-position:0 -360px' alt='=3' class='emoticon'/>";
	$this->emoticons["._.;"] = "<img src='js/x.gif' style='background-position:0 -380px; width:18px' alt='._.;' class='emoticon'/>";
	$this->emoticons["<(^.^)>"] = "<img src='js/x.gif' style='background-position:0 -400px; width:19px' alt='&lt;(^.^)&gt;' class='emoticon'/>";
	$this->emoticons["(>'.')>"] = "<img src='js/x.gif' style='background-position:0 -400px; width:19px' alt='(&gt;&#39;.&#39;)&gt;' class='emoticon'/>";
	$this->emoticons["(>^.^)>"] = "<img src='js/x.gif' style='background-position:0 -400px; width:19px' alt='(&gt;^.^)&gt;' class='emoticon'/>";
	$this->emoticons["-_-;"] = "<img src='js/x.gif' style='background-position:0 -420px; width:18px' alt='-_-;' class='emoticon'/>";
	$this->emoticons["(o^_^o)"] = "<img src='js/x.gif' style='background-position:0 -440px' alt='(o^_^o)' class='emoticon'/>";
	$this->emoticons["(^_^)/"] = "<img src='js/x.gif' style='background-position:0 -460px; width:19px' alt='(^_^)/' class='emoticon'/>";
	$this->emoticons[">:("] = "<img src='js/x.gif' style='background-position:0 -480px' alt='&gt;:(' class='emoticon'/>";
	$this->emoticons[">:["] = "<img src='js/x.gif' style='background-position:0 -480px' alt='&gt;:[' class='emoticon'/>";
	$this->emoticons["._."] = "<img src='js/x.gif' style='background-position:0 -500px' alt='._.' class='emoticon'/>";
	$this->emoticons["T_T"] = "<img src='js/x.gif' style='background-position:0 -520px' alt='T_T' class='emoticon'/>";
	$this->emoticons["XD"] = "<img src='js/x.gif' style='background-position:0 -540px' alt='XD' class='emoticon'/>";
	$this->emoticons["xd"] = "<img src='js/x.gif' style='background-position:0 -540px' alt='xd' class='emoticon'/>";
	$this->emoticons["('<"] = "<img src='js/x.gif' style='background-position:0 -560px' alt='(&#39;&lt;' class='emoticon'/>";
	$this->emoticons["B)"] = "<img src='js/x.gif' style='background-position:0 -580px' alt='B)' class='emoticon'/>";
	$this->emoticons["XP"] = "<img src='js/x.gif' style='background-position:0 -600px' alt='XP' class='emoticon'/>";
	$this->emoticons[":S"] = "<img src='js/x.gif' style='background-position:0 -620px' alt=':S' class='emoticon'/>";
	$this->emoticons["=S"] = "<img src='js/x.gif' style='background-position:0 -620px' alt='=S' class='emoticon'/>";
	$this->emoticons[">:)"] = "<img src='js/x.gif' style='background-position:0 -640px' alt='&gt;:)' class='emoticon'/>";
	$this->emoticons[">:D"] = "<img src='js/x.gif' style='background-position:0 -640px' alt='&gt;:D' class='emoticon'/>";

	global $config;
	$settings = (array)@$config["Emoticons"] + array("off" => array(), "codes" => array(), "custom" => array());
	foreach ($settings["custom"] as $id => $emoticon) {
		$this->all[$id] = $emoticon + array(
			"image" => "<img src='uploads/$id.{$emoticon["format"]}" . ($emoticon["version"] ? "?{$emoticon["version"]}" : "") . "' style='width:{$emoticon["width"]}px; background:none' class='emoticon'/>",
			"custom" => true
		);
	}
	foreach ($this->emoticons as $code => $image) {
		preg_match("/style='(.*?)'/", $image, $style);
		if (isset($this->ids[$style[1]])) $this->all[$this->ids[$style[1]]]["codes"][] = $code;
		else {
			$this->ids[$style[1]] = $code;
			$this->all[$code] = array("name" => "", "codes" => array($code), "image" => preg_replace("/ alt='.*?'/", "", $image), "custom" => false);
		}
	}

	// Find out which codes are in use.
	$this->emoticons = array();
	foreach ($this->all as $id => $emoticon) {
		if (isset($settings["codes"][$id])) $emoticon["codes"] = $settings["codes"][$id];
		$emoticon["on"] = !in_array($id, $settings["off"], true);
		$this->all[$id] = $emoticon;
		if ($emoticon["on"]) foreach ($emoticon["codes"] as $code) {
			if (isset($this->emoticons[$code])) continue;
			$this->emoticons[$code] = $this->html($emoticon, $code);
			$this->ids[$code] = $id;
		}
	}
}

// Get the HTML of an emoticon, with one of its codes as the text.
function html($emoticon, $code)
{
	return str_replace(" class=", " alt='" . sanitize($code) . "' class=", $emoticon["image"]);
}

// Add an emoticon to the output.
function emoticon($match, $state)
{
	$this->formatter->output .= $this->emoticons[desanitize($match)];
	return true;
}

// Set up the lexer to parse emoticons.
function format()
{
	// Make an array of regular-expression-safe emoticon patterns.
	$patterns = array();
	foreach ($this->emoticons as $k => $v) $patterns[] = preg_quote(sanitize($k), "/");
	if (!$patterns) return;

	// Look for the longest ones first, in case one is the start of another.
	usort($patterns, function($a, $b) {return strlen($b) - strlen($a);});
	
	// Map a function to handle emoticons.
	$this->formatter->lexer->mapFunction("emoticon", array($this, "emoticon"));
	
	// Add the emoticon mode to the lexer - emoticons are allowed in all modes.
	$allowedModes = $this->formatter->getModes($this->formatter->allowedModes["inline"]);
	foreach ($allowedModes as $mode) {
		$this->formatter->lexer->addSpecialPattern('(?<=\G|[\s.,!<>])(?-i:' . implode("|", $patterns) . ')(?=[\s.,!<>)]|&lt;\/|\[\/|$)', $mode, "emoticon");
	}
}

// Convert emoticons back into their corresponding text entity.
function revert($string)
{
	return $this->update($string, false);
}

function update($string, $images = true)
{
	return preg_replace_callback("/<img src='([^']*)' style='([^']*)' alt='([^']*)' class='emoticon'\/>/", function($match) use ($images) {
		$code = desanitize($match[3]);
		if (preg_match("/^uploads\/([\w-]+)/", $match[1], $file)) $id = $file[1];
		else $id = isset($this->ids[$match[2]]) ? $this->ids[$match[2]] : "";

		if (isset($this->ids[$code])) $id = $this->ids[$code];
		elseif (empty($this->all[$id]["on"])) return $match[3];

		$emoticon = $this->all[$id];
		if (!in_array($code, $emoticon["codes"], true)) $code = $emoticon["codes"][0];
		if (!$images) return sanitize($code);
		$html = $this->html($emoticon, $code);
		return $emoticon["name"] ? str_replace(" class=", " title='" . sanitize($emoticon["name"]) . "' class=", $html) : $html;
	}, $string);
}

}

?>
