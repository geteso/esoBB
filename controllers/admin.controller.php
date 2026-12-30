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
 * Admin controller: handles the sections shown to admins, including the
 * admin dashboard and a way to change forum settings.
 */
class admin extends Controller {
	
var $view = "admin/admin.view.php";
var $subView = "";
var $sections = array();

function init()
{
	global $language;
	
	// Non-admins/mods aren't allowed here.
	if (!$this->eso->user["moderator"]) redirect("");

	// Add the default sections to the menu if the user is an administrator.
	if ($this->eso->user["admin"]) {
		$this->defaultSections = array("dashboard", "settings", "languages", "members", "plugins", "skins");
		$this->addSection("dashboard", $language["Dashboard"], array($this, "dashboardInit"), array($this, "dashboardAjax"));
		$this->addSection("settings", $language["Forum settings"], array($this, "settingsInit"));
		$this->addSection("languages", $language["Languages"], array($this, "languagesInit"));
		$this->addSection("members", $language["Member-plural"], array($this, "membersInit"));
		$this->addSection("plugins", $language["Plugins"], array($this, "pluginsInit"), array($this, "pluginsAjax"));
		$this->addSection("skins", $language["Skins"], array($this, "skinsInit"), array($this, "skinsAjax"));
	// If the user is a moderator, add a limited array of sections to the menu.
	} elseif ($this->eso->user["moderator"]) {
		$this->defaultSections = array("dashboard", "members");
		$this->addSection("dashboard", $language["Dashboard"], array($this, "dashboardInit"), array($this, "dashboardAjax"));
		$this->addSection("members", $language["Member-plural"], array($this, "membersInit"));
	}
	
	$this->callHook("init");
	
	// Work out the current section. Use the first section (Dashboard) by default.
	if (!$this->eso->user["admin"]) {
		foreach (array_diff(array_keys($this->sections), $this->defaultSections) as $id)
			if (empty($this->sections[$id]["moderators"])) unset($this->sections[$id]);
	}
	
 	$this->section = defined("AJAX_REQUEST") ? @$_GET["section"] : @$_GET["q2"];
	if (!array_key_exists($this->section, $this->sections)) $this->section = "dashboard";
	$this->title = $this->sections[$this->section]["title"];
	
	// Call the current section's initilization function.
	return call_user_func_array($this->sections[$this->section]["initFunction"], array(&$this));
}

function ajax()
{
 	if (empty($this->sections[$this->section]["ajaxFunction"])) return;
 	return call_user_func_array($this->sections[$this->section]["ajaxFunction"], array(&$this));
}

function dashboardInit(&$adminController)
{
	global $config, $language;
	$this->title = $language["Dashboard"];
	$this->subView = "admin/dashboard.php";
	
	// Get forum statistics to be outputted in the view.
	$this->stats = array(
		"Member-plural" => $this->eso->db->result("SELECT COUNT(*) FROM {$config["tablePrefix"]}members", 0),
 		"Conversation-plural" => $this->eso->db->result("SELECT COUNT(*) FROM {$config["tablePrefix"]}conversations", 0),
 		"Posts" => $this->eso->db->result("SELECT COUNT(*) FROM {$config["tablePrefix"]}posts", 0),
 		// "New members in the past week" => $this->eso->db->result("SELECT COUNT(*) FROM {$config["tablePrefix"]}members WHERE UNIX_TIMESTAMP()-60*60*24*7<joinTime", 0),
 		"New conversations in the past week" => $this->eso->db->result("SELECT COUNT(*) FROM {$config["tablePrefix"]}conversations WHERE UNIX_TIMESTAMP()-60*60*24*7<startTime", 0),
 		"New posts in the past week" => $this->eso->db->result("SELECT COUNT(*) FROM {$config["tablePrefix"]}posts WHERE UNIX_TIMESTAMP()-60*60*24*7<time", 0)	
	);
	
	$this->serverInfo = array(
 		"Forum version" => ESO_VERSION,
 		"PHP version" => phpversion(),
 		"MySQL version" => $this->eso->db->result("SELECT VERSION()", 0)
	);
	
	$this->callHook("dashboardInit");
}

function dashboardAjax(&$adminController)
{
	global $config;
	
 	switch (@$_POST["action"]) {
 		case "checkForUpdates":
 			if ($this->eso->user["memberId"] == $config["rootAdmin"]
				and $this->eso->validateToken(@$_POST["token"])
				and ($latestVersion = $this->eso->checkForUpdates(trim((string)@$_POST["latestVersion"]))))
 					return $this->eso->htmlMessage("updatesAvailable", $latestVersion);
 	}
}

function settingsInit(&$adminController)
{
	global $language, $config;
	$this->subView = "admin/settings.php";
	$this->languages = $this->eso->getLanguages();

	// Change the forum logo?
	if (isset($_POST["changeLogo"])
	 	and $this->eso->validateToken(@$_POST["token"])
		and $this->changeLogo()) $this->eso->message("changesSaved");

	// Change the forum icon?
	if (isset($_POST["changeIcon"])
	 	and $this->eso->validateToken(@$_POST["token"])
		and $this->changeIcon()) $this->eso->message("changesSaved");

	// Save the settings?
	if (isset($_POST["saveSettings"])
	 	and $this->eso->validateToken(@$_POST["token"])
		and $this->saveSettings()) {
			$this->eso->message("changesSaved");
			refresh();
		}

	// Save the advanced settings?
	if (isset($_POST["saveAdvancedSettings"])
		and $this->eso->user["memberId"] == $config["rootAdmin"]
	 	and $this->eso->validateToken(@$_POST["token"])
		and $this->saveAdvancedSettings()) {
			$this->eso->message("changesSaved");
			refresh();
		}
	
}

function saveSettings()
{
	$newConfig = array();
	
    // Forum title must contain at least one character.
	if (empty($_POST["forumTitle"]) or !strlen($_POST["forumTitle"])) {$this->eso->message("forumTitleError"); return false;}
	$newConfig["forumTitle"] = $_POST["forumTitle"];

    // Forum description must contain at least one character.
	if (empty($_POST["forumDescription"]) or !strlen($_POST["forumDescription"])) {$this->eso->message("forumDescriptionError"); return false;}
	$newConfig["forumDescription"] = $_POST["forumDescription"];
	
	$newConfig["useFriendlyURLs"] = (bool)!empty($_POST["useFriendlyURLs"]);

	$newConfig["showDescription"] = (bool)!empty($_POST["showDescription"]);

	$newConfig["metaDescription"] = (bool)!empty($_POST["metaDescription"]);
	
	if (count($newConfig)) $this->writeSettingsConfig($newConfig);

	return true;
}

function saveAdvancedSettings()
{
	$newConfig = array();

	$newConfig["gzipOutput"] = (bool)!empty($_POST["gzipOutput"]);

	$newConfig["https"] = (bool)!empty($_POST["https"]);

	$newConfig["uploadPackages"] = (bool)!empty($_POST["uploadPackages"]);

	if (empty($_POST["userOnlineExpire"]) or !is_numeric($_POST["userOnlineExpire"]) or ($_POST["userOnlineExpire"] < 1)) {$this->eso->message("invalidConfig"); return false;}
	$newConfig["userOnlineExpire"] = $_POST["userOnlineExpire"];

	if (empty($_POST["messageDisplayTime"]) or !is_numeric($_POST["messageDisplayTime"]) or ($_POST["messageDisplayTime"] < 1)) {$this->eso->message("invalidConfig"); return false;}
	$newConfig["messageDisplayTime"] = $_POST["messageDisplayTime"];

	if (empty($_POST["results"]) or !is_numeric($_POST["results"])) {$this->eso->message("invalidConfig"); return false;}
	$newConfig["results"] = $_POST["results"];

	if (!is_numeric($_POST["moreResults"])) {$this->eso->message("invalidConfig"); return false;}
	$newConfig["moreResults"] = $_POST["moreResults"];

	if (!is_numeric($_POST["numberOfTagsInTagCloud"])) {$this->eso->message("invalidConfig"); return false;}
	$newConfig["numberOfTagsInTagCloud"] = $_POST["numberOfTagsInTagCloud"];

	$newConfig["showAvatarThumbnails"] = (bool)!empty($_POST["showAvatarThumbnails"]);

	if (!is_numeric($_POST["updateCurrentResultsInterval"])) {$this->eso->message("invalidConfig"); return false;}
	$newConfig["updateCurrentResultsInterval"] = $_POST["updateCurrentResultsInterval"];

	if (!is_numeric($_POST["checkForNewResultsInterval"])) {$this->eso->message("invalidConfig"); return false;}
	$newConfig["checkForNewResultsInterval"] = $_POST["checkForNewResultsInterval"];

	// Amount of searches limited to per minute must be greater than or equal to 1.
	if (empty($_POST["searchesPerMinute"]) or !is_numeric($_POST["searchesPerMinute"]) or ($_POST["searchesPerMinute"] < 1)) {$this->eso->message("invalidConfig"); return false;}
	$newConfig["searchesPerMinute"] = $_POST["searchesPerMinute"];

	if (count($newConfig)) $this->writeSettingsConfig($newConfig);

	return true;
}

// Change the forum logo.
function changeLogo()
{
	if (empty($_POST["logo"]["type"])) return false;
	global $config;
	
	$allowedTypes = array("image/jpeg", "image/png", "image/gif", "image/pjpeg", "image/x-png", "image/webp");
	
	// This is where the forum logo will be saved, suffixed with an extension (eg. .jpg).
	$logoFile = PATH_UPLOADS."/logo";
	$file = false;
	$tempFile = false;
	
	switch ($_POST["logo"]["type"]) {
		
		// Upload a logo from the user's computer.
		case "upload":
			
			// Use uploader to validate and get the uploaded file.
			if (!($file = $this->eso->uploader->getUploadedFile("logoUpload", $allowedTypes))) {
				$this->eso->message($this->eso->uploader->lastError ? $this->eso->uploader->lastError : "avatarError");
				return false;
			}
			$tempFile = false; // Don't delete uploaded files
			break;
		
		// Upload a logo from a remote URL.
		case "url":
			
			// Use uploader to download and validate the remote image.
			if (!($file = $this->eso->uploader->downloadFromUrl($_POST["logo"]["url"], $allowedTypes))) {
				$this->eso->message($this->eso->uploader->lastError ? $this->eso->uploader->lastError : "avatarError");
				return false;
			}
			$tempFile = true; // Delete temporary downloaded file
			break;
		
		// Unset the forum logo.
		case "none":
		
			// If there's no logo, we don't need to do anything!
			if (empty($config["forumLogo"])) return true;
			
			// Delete the logo file.
			if (!empty($config["forumLogo"])) @unlink(PATH_INSTANCE . "/" . $config["forumLogo"]);
			
			$config["forumLogo"] = "";
			$this->writeSettingsConfig(array("forumLogo" => ""));
			return true;
			
		default: return false;
	}
	
	// Delete existing logo if it exists.
	if (!empty($config["forumLogo"])) @unlink(PATH_INSTANCE . "/" . $config["forumLogo"]);
	
	// Use uploader to save the image with max height constraint.
	$options = array(
		"maxHeight" => 32,
		"format" => "auto",
		"preserveAnimation" => true
	);
	
	$result = $this->eso->uploader->saveAsImage($file, $logoFile, $options);
	
	if (!$result["success"]) {
		if ($tempFile) @unlink($file);
		$this->eso->message($result["error"] ? $result["error"] : "avatarError");
		return false;
	}
	
	// Clean up temporary file if needed.
	if ($tempFile) @unlink($file);
	
	// Update config with the new logo path.
	$config["forumLogo"] = "uploads/" . basename($result["path"]);
	$this->writeSettingsConfig(array("forumLogo" => $config["forumLogo"]));
	
	return true;
}

// Change the forum icon.
function changeIcon()
{
	if (empty($_POST["icon"]["type"])) return false;
	global $config;
	
	$allowedTypes = array("image/jpeg", "image/png", "image/gif", "image/pjpeg", "image/x-png", "image/webp");
	
	// This is where the forum icon will be saved, suffixed with an extension (eg. .jpg).
	$iconFile = PATH_UPLOADS."/icon";
	$file = false;
	$tempFile = false;
	
	$favicon = "uploads/icon.ico";
	$changeFavicon = (empty($config["shortcutIcon"]) or $config["shortcutIcon"] == $favicon);
	
	switch ($_POST["icon"]["type"]) {
		
		// Upload an icon from the user's computer.
		case "upload":
			
			// Use uploader to validate and get the uploaded file.
			if (!($file = $this->eso->uploader->getUploadedFile("iconUpload", $allowedTypes))) {
				$this->eso->message($this->eso->uploader->lastError ? $this->eso->uploader->lastError : "avatarError");
				return false;
			}
			$tempFile = false; // Don't delete uploaded files
			break;
		
		// Upload an icon from a remote URL.
		case "url":
			
			// Use uploader to download and validate the remote image.
			if (!($file = $this->eso->uploader->downloadFromUrl($_POST["icon"]["url"], $allowedTypes))) {
				$this->eso->message($this->eso->uploader->lastError ? $this->eso->uploader->lastError : "avatarError");
				return false;
			}
			$tempFile = true; // Delete temporary downloaded file
			break;
		
		// Unset the forum icon.
		case "none":
		
			// If there's no icon, we don't need to do anything!
			if (empty($config["forumIcon"])) return true;
			
			// Delete the icon file.
			if (!empty($config["forumIcon"])) @unlink(PATH_INSTANCE . "/" . $config["forumIcon"]);
			
			$settings = array("forumIcon" => "");
			if ($changeFavicon) {
				@unlink("$iconFile.ico");
				$settings["shortcutIcon"] = "";
			}
			$this->writeSettingsConfig($settings);
			return true;
			
		default: return false;
	}
	
	// Delete existing icon if it exists.
	if (!empty($config["forumIcon"])) @unlink(PATH_INSTANCE . "/" . $config["forumIcon"]);
	
	// Use uploader to save the image with exact dimensions (256x256).
	$options = array(
		"width" => 256,
		"height" => 256,
		"format" => "auto",
		"preserveAnimation" => true
	);
	
	$result = $this->eso->uploader->saveAsImage($file, $iconFile, $options);
	
	if (!$result["success"]) {
		if ($tempFile) @unlink($file);
		$this->eso->message($result["error"] ? $result["error"] : "avatarError");
		return false;
	}
	
	$settings = array("forumIcon" => "uploads/" . basename($result["path"]));
	if ($changeFavicon) $settings["shortcutIcon"] = $this->eso->uploader->saveAsFavicon($file, "$iconFile.ico") ? $favicon : "";
	
	// Clean up temporary file if needed.
	if ($tempFile) @unlink($file);
	
	// Update config with the new icon path.
	$this->writeSettingsConfig($settings);
	
	return true;
}

function writeSettingsConfig($newConfigElements)
{
	include PATH_CONFIG."/config.php";
	writeConfigFile(PATH_CONFIG."/config.php", '$config', array_merge($config, $newConfigElements));
	global $config;
	$config = array_merge($config, $newConfigElements);
}

function addSection($id, $title, $initFunction, $ajaxFunction = false, $position = false, $moderators = false)
{
	addToArrayString($this->sections, $id, array("title" => $title, "initFunction" => $initFunction, "ajaxFunction" => $ajaxFunction, "moderators" => $moderators), $position);
}

function languagesInit()
{	
	global $language, $config;
	$this->title = $language["Languages"];
	$this->subView = "admin/languages.php";
	$this->languages = $this->eso->getLanguages();
	
	// If the "add a new language pack" form has been submitted, attempt to install the uploaded pack.
	if (isset($_FILES["installLanguage"]) and $this->eso->validateToken(@$_POST["token"]) and !empty($config["uploadPackages"])) $this->installLanguage();

	// Save the language settings.
	if (isset($_POST["forumLanguage"])
		and $this->eso->validateToken(@$_POST["token"])
		and $this->changeLanguage(@$_POST["forumLanguage"])) {
			$this->eso->message("changesSaved");
			refresh();
		}

}

function changeLanguage($language)
{
	$newConfig = array();

	if (in_array($language, $this->languages)) $newConfig["language"] = $language;
	else return false;

    if (count($newConfig)) $this->writeSettingsConfig($newConfig);

	return true;
}

// Return a sanitized uploaded filename or false if invalid.
function getSafeUploadedFilename($fieldName)
{
	if (empty($_FILES[$fieldName]["name"])) return false;
	$filename = sanitizeFileName((string)basename($_FILES[$fieldName]["name"]));
	return strlen($filename) ? $filename : false;
}

// Normalize a package entry path and reject path traversal attempts.
function normalizePackageEntryPath($path)
{
	$path = trim(str_replace("\\", "/", (string)$path));
	if ($path === "" or strpos($path, "\0") !== false) return false;
	$isDirectory = substr($path, -1) === "/";
	$path = ltrim($path, "/");
	if ($path === "" or preg_match("/^[A-Za-z]:/", $path)) return false;
	$parts = explode("/", $path);
	$normalized = array();
	foreach ($parts as $part) {
		if ($part === "") continue;
		if ($part === "." or $part === "..") return false;
		if (sanitizeFileName($part) !== $part) return false;
		$normalized[] = $part;
	}
	if (!count($normalized)) return false;
	$safePath = implode("/", $normalized);
	return $isDirectory ? "$safePath/" : $safePath;
}

// Extract the class name declared in a plugin/skin package.
// Anchors on the $parent class so that helpers in the same file don't match.
function getPackageClassName($content, $parent)
{
	if (!is_string($content) or $content === "") return false;
	$pattern = '/\bclass\s+([A-Za-z_]\w*)\s+extends\s+' . preg_quote($parent, "/") . '\b/';
	if (!preg_match($pattern, $content, $m)) return false;
	$className = $m[1];
	if (!preg_match('/^[A-Za-z_]\w*$/', $className)) return false;
	return $className;
}

// Install an uploaded language pack.
function installLanguage()
{
	// If the uploaded file has any errors, don't proceed.
	if ($_FILES["installLanguage"]["error"]) {
		$this->eso->message("invalidLanguagePack");
		return false;
	}
	
	$filename = $this->getSafeUploadedFilename("installLanguage");
	if (!$filename or strtolower(pathinfo($filename, PATHINFO_EXTENSION)) != "php") {
		$this->eso->message("invalidLanguagePack");
		return false;
	}
	$targetPath = "languages/$filename";
	
	// Move the uploaded language pack into the languages directory.
	if (!move_uploaded_file($_FILES["installLanguage"]["tmp_name"], $targetPath)) {
		$this->eso->message("notWritable", false, "languages/");
		return false;
	}
			
	// Everything worked correctly - success!
	$this->eso->message("languagePackAdded");
}

function membersInit(&$adminController)
{
	global $language, $config;
	$this->subView = "admin/members.php";
	$this->registrationSettings = array(
		"email" => $language["registrationEmail"],
		"manual" => $language["registrationManual"],
		"false" => $language["registrationAuto"]
	);

	// Save the settings?
	if (isset($_POST["saveMembersSettings"])
		and $this->eso->user["admin"]
	 	and $this->eso->validateToken(@$_POST["token"])
		and $this->saveMembersSettings()) {
			$this->eso->message("changesSaved");
			refresh();
		}

	// Save the default preferences?
	if (isset($_POST["saveDefaultPreferences"])
		and $this->eso->user["admin"]
	 	and $this->eso->validateToken(@$_POST["token"])
		and $this->saveDefaultPreferences()) {
			$this->eso->message("changesSaved");
			refresh();
		}

	// Fetch a list of unvalidated mmbers.
	$this->unvalidated = $this->eso->db->query("SELECT memberId, name, avatarFormat, IF(color>{$this->eso->skin->numberOfColors},{$this->eso->skin->numberOfColors},color) AS color, account, lastSeen, lastAction FROM {$config["tablePrefix"]}members WHERE account='Unvalidated' ORDER BY memberId DESC");
	$this->numberUnvalidated = $this->eso->db->numRows($this->unvalidated);
}

function saveMembersSettings()
{
	global $config;
	$newConfig = array();

	$newConfig["registrationOpen"] = (bool)!empty($_POST["registrationOpen"]);
	if (!empty($config["sendEmail"])) $newConfig["requireEmailApproval"] = (bool)!empty($_POST["requireEmailApproval"]);
	$newConfig["requireManualApproval"] = (bool)!empty($_POST["requireManualApproval"]);
	
	$newConfig["nonAsciiCharacters"] = (bool)!empty($_POST["nonAsciiCharacters"]);

	$newConfig["changeUsername"] = @$_POST["changeUsername"] === "changeCaps" ? "changeCaps" : !empty($_POST["changeUsername"]);

	// Minimum password length must be greater than or equal to 1.
	if (empty($_POST["minPasswordLength"]) or !is_numeric($_POST["minPasswordLength"]) or ($_POST["minPasswordLength"] < 1)) {$this->eso->message("invalidConfig"); return false;}
	$newConfig["minPasswordLength"] = $_POST["minPasswordLength"];

	// Logins per minute must be greater than or equal to 1.
	if (empty($_POST["loginsPerMinute"]) or !is_numeric($_POST["loginsPerMinute"]) or ($_POST["loginsPerMinute"] < 1)) {$this->eso->message("invalidConfig"); return false;}
	$newConfig["loginsPerMinute"] = $_POST["loginsPerMinute"];

	if (count($newConfig)) $this->writeSettingsConfig($newConfig);

	return true;
}

// Save the preferences that new members start out with.
function saveDefaultPreferences()
{
	$rememberMe = @$_POST["rememberMe"];
	validateRememberMe($rememberMe);

	$this->writeSettingsConfig(array("rememberMe" => $rememberMe));

	return true;
}

// Get all the plugins into an array and perform any plugin-related actions.
function pluginsInit(&$adminController)
{
	
	global $language, $config;
	$this->title = $language["Plugins"];
	$this->subView = "admin/plugins.php";
	
	// If the 'add a new plugin' form has been submitted, attempt to install the uploaded plugin.
	if (isset($_FILES["installPlugin"]) and $this->eso->validateToken(@$_POST["token"]) and !empty($config["uploadPackages"])) $this->installPlugin();
	
	// Get the installed plugins and their details by reading the plugins/ directory.
	if ($handle = opendir("plugins")) {
	    while (false !== ($file = readdir($handle))) {
		
			// Make sure the plugin is valid, and set up its class.
	        if ($file[0] != "." and is_dir("plugins/$file") and file_exists("plugins/$file/plugin.php") and (include_once "plugins/$file/plugin.php") and class_exists($file)) {
				$plugin = new $file;
				$plugin->eso =& $this->eso;
				
				// Has the settings form for this plugin been submitted?
				if (isset($_POST["saveSettings"]) and $_POST["plugin"] == $plugin->id and $this->eso->validateToken($_POST["token"]))
					$plugin->saveSettings();
				
				// Add the plugin to the installed plugins array.
				$this->plugins[$plugin->id] = array(
					"loaded" => in_array($file, $config["loadedPlugins"]),
					"name" => $plugin->name,
					"version" => $plugin->version,
					"description" => $plugin->description,
					"author" => $plugin->author,
					"settings" => $plugin->settings(),
					"plugin" => $plugin
				);
			}
			
	    }
	    closedir($handle);
	}
	ksort($this->plugins);

	// Work out which plugins can be deleted.
	global $versions;
	$required = array();
	foreach ($this->plugins as $plugin) foreach (class_parents($plugin["plugin"]) as $parent) $required[$parent] = true;
	foreach ($this->plugins as $id => $plugin) {
		$dir = get_class($plugin["plugin"]);
		$uninstall = new ReflectionMethod($plugin["plugin"], "uninstall");
		$this->plugins[$id]["dir"] = $dir;
		$this->plugins[$id]["deletable"] = !$plugin["loaded"] && !empty($config["uploadPackages"]) && !is_link("plugins/$dir") && !isset($required[$dir]);
		$this->plugins[$id]["deleteSettings"] = file_exists(PATH_CONFIG . "/" . sanitizeFileName($id) . ".php");
		$this->plugins[$id]["deleteData"] = isset($versions["plugins"][$id]) && $uninstall->getDeclaringClass()->getName() != "Plugin";
	}

	if (defined("AJAX_REQUEST")) return;
	
	// Toggle a plugin if necessary.
	if (!empty($_GET["toggle"]) and $this->eso->validateToken(@$_GET["token"]) and $this->togglePlugin($_GET["toggle"]))
 		redirect("admin", "plugins");

	$this->eso->addLanguageToJS("show", "hide");
}


// Handle the plugins section's AJAX requests.
function pluginsAjax(&$adminController)
{
	switch (@$_POST["action"]) {

		// Delete a plugin (and its settings if desired).
		case "delete":
			if (!$this->eso->validateToken(@$_POST["token"])) return;
			return $this->deletePlugin(@$_POST["id"], !empty($_POST["deleteData"]));

		case "settings":
			if (!$this->eso->validateToken(@$_POST["token"])) return;
			foreach ($this->plugins as $id => $plugin) if ($id === @$_POST["plugin"]) return $plugin["plugin"]->settingsAjax();
	}
}

// Delete a plugin's files.  If $deleteData is true, the plugin's settings file and database changes will also be deleted.
// Returns true if the plugin was deleted.
function deletePlugin($id, $deleteData = false)
{
	if (!is_string($id) or !array_key_exists($id, $this->plugins) or !$this->plugins[$id]["deletable"]) return false;
	global $versions, $messages;
	$plugin = $this->plugins[$id];
	$dir = "plugins/{$plugin["dir"]}";
	$deleteSettings = $deleteData && $plugin["deleteSettings"];
	$deleteData = $deleteData && $plugin["deleteData"];

	// Make sure everything can be deleted before deleting anything.
	foreach (array($dir => canDeleteDir($dir), "config/" => !($deleteSettings || $deleteData) || is_writable(PATH_CONFIG)) as $path => $ok) {
		if (!$ok) {
			$this->eso->message("notWritable", false, $path);
			return false;
		}
	}

	// Undo any changes to the database first.
	if ($deleteData) {
		if ($msg = $plugin["plugin"]->uninstall()) {
			$this->eso->message("pluginCannotBeDeleted", false, array($plugin["name"], $messages[$msg]["message"]));
			return false;
		}
		unset($versions["plugins"][$id]);
		writeConfigFile(PATH_CONFIG."/versions.php", '$versions', $versions);
	}
	if ($deleteSettings) @unlink(PATH_CONFIG . "/" . sanitizeFileName($id) . ".php");

	// Delete the files.
	if (!deleteDir($dir)) {
		$this->eso->message("notWritable", false, $dir);
		return false;
	}
	return true;
}

// Toggle a plugin.
function togglePlugin($plugin)
{
	if (!$plugin or !array_key_exists($plugin, $this->plugins)) return false;
	global $config, $messages;
	
	// If the plugin is currently enabled, take it out of the loaded plugins array.
	$k = array_search($plugin, $config["loadedPlugins"]);
	if ($k !== false) unset($config["loadedPlugins"][$k]);
	
	// Otherwise, if it's not enabled, add it to the array.
	elseif ($k === false) {
		$config["loadedPlugins"][] = $plugin;
		if ($msg = $this->plugins[$plugin]["plugin"]->enable()) {
			$this->eso->message("pluginCannotBeEnabled", false, array($this->plugins[$plugin]["name"], $messages[$msg]["message"]));
			return false;
		}
	}
	
	// Strip out duplicate and non-existing plugins from the array.
	$config["loadedPlugins"] = array_unique($config["loadedPlugins"]);
	foreach ($config["loadedPlugins"] as $k => $v) {
		if (!array_key_exists($v, $this->plugins)) unset($config["loadedPlugins"][$k]);
	}
	
	// Write the config/plugins.php file.
	if (!writeConfigFile(PATH_CONFIG."/plugins.php", '$config["loadedPlugins"]', array_values((array)$config["loadedPlugins"]))) {
		$this->eso->message("notWritable", false, "config/plugins.php");
		return false;
	}
	
	return true;
}

// Install an uploaded plugin.
function installPlugin()
{
	// If the uploaded file has any errors, don't proceed.
	if ($_FILES["installPlugin"]["error"]) {
		$this->eso->message("invalidPlugin");
		return false;
	}

	$filename = $this->getSafeUploadedFilename("installPlugin");
	if (!$filename) {
		$this->eso->message("invalidPlugin");
		return false;
	}
	$archivePath = "plugins/$filename";
	
	// Temorarily move the uploaded plugin into the plugins directory so that we can read it.
	if (!move_uploaded_file($_FILES["installPlugin"]["tmp_name"], $archivePath)) {
		$this->eso->message("notWritable", false, "plugins/");
		return false;
	}
	
	// Unzip the plugin. If we can't, show an error.
	if (!($files = unzip($archivePath))) {
		$this->eso->message("invalidPlugin");
		@unlink($archivePath);
		return false;
	}

	// Sanitize each entry's path and locate plugin.php (depth 0 or 1).
	$unsafePackage = false; $descriptor = null;
	foreach ($files as $k => $file) {

		// Strip out annoying Mac OS X files!
		if (substr($file["name"], 0, 9) == "__MACOSX/" or substr($file["name"], -9) == ".DS_Store") {
			unset($files[$k]);
			continue;
		}

		$safeName = $this->normalizePackageEntryPath($file["name"]);
		if ($safeName === false) {
			$unsafePackage = true;
			break;
		}
		$files[$k]["safeName"] = $safeName;

		// Identify plugin.php at the root of the package (or its single wrapping folder).
		if (!$file["directory"] and ($safeName === "plugin.php"
			or (substr($safeName, -11) === "/plugin.php" and substr_count($safeName, "/") === 1))) {
			$descriptor = $files[$k];
		}
	}

	if ($unsafePackage or !$descriptor) {
		$this->eso->message("invalidPlugin");
		@unlink($archivePath);
		return false;
	}

	// Derive the wrapping prefix from context.
	$slashPos = strpos($descriptor["safeName"], "/");
	$originalPrefix = $slashPos === false ? "" : substr($descriptor["safeName"], 0, $slashPos + 1);

	// Every other entry must live under that same prefix!
	foreach ($files as $file) {
		$name = $file["safeName"];
		if ($originalPrefix === "") {
			if (strpos($name, "/") !== false) {
				$this->eso->message("invalidPlugin");
				@unlink($archivePath);
				return false;
			}
		} elseif (substr($name, 0, strlen($originalPrefix)) !== $originalPrefix) {
			$this->eso->message("invalidPlugin");
			@unlink($archivePath);
			return false;
		}
	}

	// Obtain the class name from plugin.php and use it as the install directory.
	$className = $this->getPackageClassName($descriptor["content"], "Plugin");
	if (!$className) {
		$this->eso->message("invalidPlugin");
		@unlink($archivePath);
		return false;
	}

	// Refuse if a plugin with this class is already installed.
	if (is_dir("plugins/$className")) {
		$this->eso->message("pluginAlreadyInstalled", false, $className);
		@unlink($archivePath);
		return false;
	}

	foreach ($files as $k => $file) {
		$tail = $originalPrefix === "" ? $file["safeName"] : substr($file["safeName"], strlen($originalPrefix));
		$files[$k]["safeName"] = "$className/" . $tail;
	}

	// Loop through plugin files and write them to the plugins directory.
	$error = false;
	foreach ($files as $k => $file) {
		$targetPath = "plugins/{$file["safeName"]}";

		// Make a directory if it doesn't exist!
		if ($file["directory"]) {
			$directoryPath = rtrim($targetPath, "/");
			if ($directoryPath !== "" and !is_dir($directoryPath) and !mkdir($directoryPath, 0755, true)) {
				$this->eso->message("notWritable", false, $directoryPath);
				$error = true;
				break;
			}
		}

		// Write a file.
		else {
			$directoryPath = dirname($targetPath);
			if (!is_dir($directoryPath) and !mkdir($directoryPath, 0755, true)) {
				$this->eso->message("notWritable", false, $directoryPath);
				$error = true;
				break;
			}
			if (!writeFile($targetPath, $file["content"])) {
				$this->eso->message("notWritable", false, $targetPath);
				$error = true;
				break;
			}
		}
	}

	// Everything copied over correctly - success!
	if (!$error) $this->eso->message("pluginAdded");

	// Delete the temporarily uploaded plugin file.
	@unlink($archivePath);
}

var $skins = array();

// Get all the skins into an array.
function skinsInit()
{	
	global $language, $config;

	$preview = @$_GET["preview"];
	if (!empty($preview) and preg_match('/^[A-Za-z0-9_]+$/', $preview)
		and is_dir("skins/$preview") and file_exists("skins/$preview/skin.php")
		and file_exists("skins/$preview/styles.css")) {
		$this->previewSkin($preview);
		exit;
	}

	$this->title = $language["Skins"];
	$this->subView = "admin/skins.php";
	
	
	// If the 'add a new skin' form has been submitted, attempt to install the uploaded skin.
	if (isset($_FILES["installSkin"]) and $this->eso->validateToken(@$_POST["token"]) and !empty($config["uploadPackages"])) $this->installSkin();
	
	// Get the installed skins and their details by reading the skins/ directory.
	if ($handle = opendir("skins")) {
	    while (false !== ($file = readdir($handle))) {
		
			// Make sure the skin is valid, and set up its class.
	        if ($file[0] != "." and is_dir("skins/$file") and file_exists("skins/$file/skin.php") and (include_once "skins/$file/skin.php") and class_exists($file)) {
	        	$skin = new $file;
				if (isset($skin->preview) and file_exists("skins/$file/{$skin->preview}")) $preview = $skin->preview;
				elseif (file_exists("skins/$file/preview.jpg")) $preview = "preview.jpg";
				elseif (file_exists("skins/$file/preview.png")) $preview = "preview.png";
				elseif (file_exists("skins/$file/preview.gif")) $preview = "preview.gif";
				else $preview = "";
				$this->skins[$file] = array(
					"selected" => $config["skin"] == $file,
					"name" => $skin->name,
					"version" => $skin->version,
					"author" => $skin->author,
					"preview" => $preview,
					"livePreview" => !isset($skin->livePreview) || $skin->livePreview,
					"parents" => class_parents($skin)
				);
			}
			
	    }
	    closedir($handle);
	}
	ksort($this->skins);

	// Work out which skins can be deleted.
	$required = array();
	foreach ($this->skins as $skin) foreach ($skin["parents"] as $parent) $required[$parent] = true;
	foreach ($this->skins as $k => $skin)
		$this->skins[$k]["deletable"] = !$skin["selected"] && !empty($config["uploadPackages"]) && !is_link("skins/$k") && !isset($required[$k]);
	
	// Activate a skin in necessary.
	if (!empty($_GET["q3"]) and $this->eso->validateToken(@$_GET["token"])) $this->changeSkin($_GET["q3"]);
}

function previewSkin($name)
{
	global $config, $language;

	@include_once "skins/$name/skin.php";
	if (!class_exists($name)) return;
	$skin = new $name;

	$logoFile = "";
	if (isset($skin->logo) and file_exists("skins/$name/{$skin->logo}")) $logoFile = $skin->logo;
	elseif (file_exists("skins/$name/logo.svg")) $logoFile = "logo.svg";
	elseif (file_exists("skins/$name/logo.png")) $logoFile = "logo.png";
	$thumbFile = isset($skin->avatarThumb) ? $skin->avatarThumb : "avatarThumb.svg";

	$base = htmlspecialchars($config["baseURL"], ENT_QUOTES);
	$nameE = htmlspecialchars($name, ENT_QUOTES);
	$baseCssVer = @filemtime("skins/base.css") ?: 0;
	$skinCssVer = @filemtime("skins/$name/styles.css") ?: 0;
	$logoUrl = $logoFile ? $base . "skins/$nameE/" . htmlspecialchars($logoFile, ENT_QUOTES) : "";
	$thumbUrl = $base . "skins/$nameE/" . htmlspecialchars($thumbFile, ENT_QUOTES);

	$forumTitle = "e.g. Simon's Krav Maga Forum";

	$tags = $language["install"]["defaultTags"];
	$welcomeTags = array($tags["introduction"], $tags["welcome"]);
	$howToUseTags = array($tags["esobb"], $tags["faq"], $tags["howto"], $tags["tutorial"]);
	sort($welcomeTags);
	sort($howToUseTags);
	$tagCloud = array_merge($welcomeTags, $howToUseTags);
	sort($tagCloud);

	$gambits = array(
		$language["gambits"]["active last ? hours"] => "s4",
		$language["gambits"]["active last ? days"] => "s5",
		$language["gambits"]["active today"] => "s2",
		$language["gambits"]["author:"] . $language["gambits"]["member"] => "s5",
		$language["gambits"]["contributor:"] . $language["gambits"]["member"] => "s5",
		$language["gambits"]["dead"] => "s4",
		$language["gambits"]["has replies"] => "s2",
		$language["gambits"]["has &gt;10 posts"] => "s4",
		$language["gambits"]["limit:"] . $language["gambits"]["100"] => "s2",
		$language["gambits"]["locked"] => "s4 lockedText",
		$language["gambits"]["order by newest"] => "s4",
		$language["gambits"]["order by posts"] => "s2",
		$language["gambits"]["random"] => "s5",
		$language["gambits"]["reverse"] => "s4",
		$language["gambits"]["sticky"] => "s2 stickyText",
		$language["gambits"]["contributor:"] . $language["gambits"]["myself"] => "s4",
		$language["gambits"]["author:"] . $language["gambits"]["myself"] => "s2",
		$language["gambits"]["draft"] => "s1 draftText",
		$language["gambits"]["private"] => "s1 privateText",
		$language["gambits"]["starred"] => "s1 starredText",
		$language["gambits"]["unread"] => "s1"
	);
	ksort($gambits);

	while (ob_get_level()) ob_end_clean();
	header("Content-Type: text/html; charset={$language["charset"]}");
	header("X-Frame-Options: SAMEORIGIN");
?>
<!DOCTYPE html>
<html lang='en'>
<head>
<meta charset='<?php echo $language["charset"]; ?>'/>
<meta name='viewport' content='width=1100, initial-scale=1'/>
<title>Skin preview: <?php echo $nameE; ?></title>
<link rel='stylesheet' href='<?php echo $base; ?>skins/base.css?v=<?php echo $baseCssVer; ?>'/>
<link rel='stylesheet' href='<?php echo $base; ?>skins/<?php echo $nameE; ?>/styles.css?v=<?php echo $skinCssVer; ?>'/>
<style>
html,body{overflow:hidden}
body{pointer-events:none;user-select:none;-webkit-user-select:none}
a{cursor:default}
</style>
</head>
<body>
<div id='wrapper'>

<div id='header'>
<div id='hdr'>
<h1 id='hasForumDescription'>
<a href='#'>
<?php if ($logoUrl): ?><img src='<?php echo $logoUrl; ?>' alt=''/><?php endif; ?>
<span id='forumTitle'><?php echo $forumTitle; ?><small id='forumDescription'>e.g. Learn about Krav Maga.</small></span>
</a>
</h1>
<p id='stats'>
<span>3 <?php echo $language["posts"]; ?></span><br/>
<span>3 <?php echo $language["conversations"]; ?></span><br/>
<span>1 <a href='#'><?php echo $language["member online"]; ?></a></span>
</p>
</div>
<div id='bar'>
<ul class='fl'>
<li><a href='#'><span class='button buttonSmall'><input type='submit' value='<?php echo $language["Home"]; ?>'></span></a></li>
<li><a href='#'><span class='button buttonSmall'><input type='submit' value='<?php echo $language["My profile"]; ?>'></span></a></li>
<li><a href='#'><span class='button buttonSmall'><input type='submit' value='<?php echo $language["My settings"]; ?>'></span></a></li>
<li><a href='#'><span class='button buttonSmall'><input type='submit' value='<?php echo $language["Dashboard"]; ?>'></span></a></li>
<li><a href='#' id='logout' class='vl'><span class='button buttonSmall'><input type='submit' value='<?php echo $language["Log out"]; ?>'></span></a></li>
</ul>
</div>
</div>

<div id='body'>
<div id='body-content'>

<div id='tagArea'>
<p id='tags'>
<?php foreach ($tagCloud as $i => $tag): ?><a href='#' class='s<?php echo ceil(($i + 1) * 5 / count($tagCloud)); ?>'><?php echo str_replace(" ", "&nbsp;", $tag); ?></a> <?php endforeach; ?>
</p>
<p id='gambits'>
<?php foreach ($gambits as $gambit => $class): ?><a href='#' class='<?php echo $class; ?>'><?php echo str_replace(" ", "&nbsp;", $gambit); ?></a> <?php endforeach; ?>
</p>
</div>

<form id='search' class='withStartConversation' action='#'>
<div>
<input id='searchText' type='text' class='text' value='' spellcheck='false'/>
<div class='fr'>
<a id='reset' href='#'>x</a>
<span class='button big' id='submit'><input type='submit' value='<?php echo $language["Search"]; ?>'/></span>
<span class='button big' id='new'><input type='submit' value='<?php echo $language["Start a conversation"]; ?>'/></span>
</div>
</div>
</form>

<div id='searchResults'>
<table cellspacing='0' cellpadding='2' class='c'>
<thead>
<tr><th class='star'>&nbsp;</th><th class='avatar'>&nbsp;</th><th class='conversation'><?php echo $language["Conversation"]; ?></th><th class='posts'><?php echo $language["Posts"]; ?></th></tr>
</thead>
<tbody>
<tr class='c2 starred'>
<td class='star'><a href='#' class='star1'><?php echo $language["*"]; ?><span><?php echo $language["Starred"]; ?></span></a></td>
<td class='avatar'><a href='#' style='margin:0'><img src='<?php echo $thumbUrl; ?>' alt='' class='thumb'/></a></td>
<td class='conversation'><span class='labels'><span class='label sticky'><?php echo $language["labels"]["sticky"]; ?></span> </span><strong><a href='#'><?php echo sprintf($language["install"]["defaultWelcomeTitle"], $forumTitle); ?></a></strong><br/><small class='tags'><?php echo implode(", ", $welcomeTags); ?></small></td>
<td class='posts'><span class='postCount p3'>1</span></td>
</tr>
<tr class='c2'>
<td class='star'><a href='#' class='star0'><?php echo $language["*"]; ?><span><?php echo $language["Unstarred"]; ?></span></a></td>
<td class='avatar'><a href='#' style='margin:0'><img src='<?php echo $thumbUrl; ?>' alt='' class='thumb'/></a></td>
<td class='conversation'><span class='labels'><span class='label sticky'><?php echo $language["labels"]["sticky"]; ?></span> </span><strong><a href='#'><?php echo $language["install"]["conversationHowToUse"]; ?></a></strong><br/><small class='tags'><?php echo implode(", ", $howToUseTags); ?></small></td>
<td class='posts'><span class='postCount p3'>1</span></td>
</tr>
</tbody>
</table>
</div>

</div>
</div>

<div id='ftr'>
<div id='ftr-content'>
<p id='copyright'><?php echo $language["Powered by"]; ?> <a href='#'>esoBB</a></p>
</div>
</div>

</div>
</body>
</html>
<?php
}

// Handle the skins section's AJAX requests.
function skinsAjax(&$adminController)
{
	switch (@$_POST["action"]) {

		// Delete a skin.
		case "delete":
			if (!$this->eso->validateToken(@$_POST["token"])) return;
			return $this->deleteSkin(@$_POST["id"]);
	}
}

// Delete a skin's files.  Returns true if the skin was deleted.
function deleteSkin($skin)
{
	if (!is_string($skin) or !array_key_exists($skin, $this->skins) or !$this->skins[$skin]["deletable"]) return false;
	if (!deleteDir("skins/$skin")) {
		$this->eso->message("notWritable", false, "skins/$skin");
		return false;
	}
	return true;
}

function changeSkin($skin)
{
	// Make sure the skin we're trying to change to exists!
	if (!array_key_exists($skin, $this->skins)) return false;
	
	// Write the skin configuration file...
	writeConfigFile(PATH_CONFIG."/skin.php", '$config["skin"]', $skin);
	
	// ...and reload the page! All done!
	redirect("admin", "skins");
}

// Install an uploaded skin.
function installSkin()
{
	// If the uploaded file has any errors, don't proceed.
	if ($_FILES["installSkin"]["error"]) {
		$this->eso->message("invalidSkin");
		return false;
	}

	$filename = $this->getSafeUploadedFilename("installSkin");
	if (!$filename) {
		$this->eso->message("invalidSkin");
		return false;
	}
	$archivePath = "skins/$filename";

	// Temorarily move the uploaded skin into the skins directory so that we can read it.
	if (!move_uploaded_file($_FILES["installSkin"]["tmp_name"], $archivePath)) {
		$this->eso->message("notWritable", false, "skins/");
		return false;
	}

	// Unzip the skin. If we can't, show an error.
	if (!($files = unzip($archivePath))) {
		$this->eso->message("invalidSkin");
		@unlink($archivePath);
		return false;
	}

	// Sanitize each entry's path and locate skin.php (depth 0 or 1).
	$unsafePackage = false; $descriptor = null;
	foreach ($files as $k => $file) {

		// Strip out annoying Mac OS X files!
		if (substr($file["name"], 0, 9) == "__MACOSX/" or substr($file["name"], -9) == ".DS_Store") {
			unset($files[$k]);
			continue;
		}

		$safeName = $this->normalizePackageEntryPath($file["name"]);
		if ($safeName === false) {
			$unsafePackage = true;
			break;
		}
		$files[$k]["safeName"] = $safeName;

		// Identify skin.php at the root of the package (or its single wrapping folder).
		if (!$file["directory"] and ($safeName === "skin.php"
			or (substr($safeName, -9) === "/skin.php" and substr_count($safeName, "/") === 1))) {
			$descriptor = $files[$k];
		}
	}

	if ($unsafePackage or !$descriptor) {
		$this->eso->message("invalidSkin");
		@unlink($archivePath);
		return false;
	}

	// Derive the wrapping prefix from context.
	$slashPos = strpos($descriptor["safeName"], "/");
	$originalPrefix = $slashPos === false ? "" : substr($descriptor["safeName"], 0, $slashPos + 1);

	// Every other entry must live under that same prefix!
	foreach ($files as $file) {
		$name = $file["safeName"];
		if ($originalPrefix === "") {
			if (strpos($name, "/") !== false) {
				$this->eso->message("invalidSkin");
				@unlink($archivePath);
				return false;
			}
		} elseif (substr($name, 0, strlen($originalPrefix)) !== $originalPrefix) {
			$this->eso->message("invalidSkin");
			@unlink($archivePath);
			return false;
		}
	}

	// Obtain the class name from skin.php and use it as the install directory.
	$className = $this->getPackageClassName($descriptor["content"], "Skin");
	if (!$className) {
		$this->eso->message("invalidSkin");
		@unlink($archivePath);
		return false;
	}

	// Refuse if a skin with this class is already installed.
	if (is_dir("skins/$className")) {
		$this->eso->message("skinAlreadyInstalled", false, $className);
		@unlink($archivePath);
		return false;
	}

	foreach ($files as $k => $file) {
		$tail = $originalPrefix === "" ? $file["safeName"] : substr($file["safeName"], strlen($originalPrefix));
		$files[$k]["safeName"] = "$className/" . $tail;
	}

	// Loop through skin files and write them to the skins directory.
	$error = false;
	foreach ($files as $k => $file) {
		$targetPath = "skins/{$file["safeName"]}";

		// Make a directory if it doesn't exist!
		if ($file["directory"]) {
			$directoryPath = rtrim($targetPath, "/");
			if ($directoryPath !== "" and !is_dir($directoryPath) and !mkdir($directoryPath, 0755, true)) {
				$this->eso->message("notWritable", false, $directoryPath);
				$error = true;
				break;
			}
		}

		// Write a file.
		else {
			$directoryPath = dirname($targetPath);
			if (!is_dir($directoryPath) and !mkdir($directoryPath, 0755, true)) {
				$this->eso->message("notWritable", false, $directoryPath);
				$error = true;
				break;
			}
			if (!writeFile($targetPath, $file["content"])) {
				$this->eso->message("notWritable", false, $targetPath);
				$error = true;
				break;
			}
		}
	}

	// Everything copied over correctly - success!
	if (!$error) $this->eso->message("skinAdded");

	// Delete the temporarily uploaded skin file.
	@unlink($archivePath);
}
	
}

?>
