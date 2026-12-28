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
 * Installer class: checks the server, validates a new forum's settings,
 * and installs it.  Settings should be sanitized first, as request data
 * is.  An error is an array of its key in $language["install"], followed
 * by any arguments to fill in.
 */
class Installer {

var $queries = array();

// Is there already a forum here?
function isInstalled()
{
	return file_exists(PATH_CONFIG."/config.php") or file_exists(PATH_CONFIG."/lock.php");
}

// Turn an error into HTML.
function errorMessage($error)
{
	global $language;
	$key = array_shift($error);
	$message = $language["install"][$key];
	foreach ($error as $k => $v) $error[$k] = sanitizeHTML(is_array($v) ? implode(", ", $v) : $v);
	if ($key == "mysqlConnectionError") return "$message<br/> $error[0]";
	if ($key == "characterEncodingInvalid") return "$message $error[0]";
	return $error ? vsprintf($message, $error) : $message;
}

// Check whether a forum can be installed on this server.
function checks()
{
	$fatal = array();
	$warnings = array();

	// Check the PHP version.
	if (!version_compare(PHP_VERSION, "7.2.0", ">=")) $fatal[] = array("phpVersionError");
	
	// Check for the MySQLi extension.
	if (!extension_loaded("mysqli")) $fatal[] = array("mysqliError");
	
	// Check file permissions.
	$fileErrors = array();
	$filesToCheck = array("", "uploads/", "uploads/avatars/", "cache/", "sessions/", "config/");
	if (!INSTANCE_MODE) {
		foreach (array("plugins/", "skins/", "install/", "upgrade/") as $file) if (is_dir(PATH_ROOT . "/" . $file)) $filesToCheck[] = $file;
	}
	foreach ($filesToCheck as $file) {
		$path = PATH_INSTANCE . "/$file";
		while (!is_dir($path)) $path = dirname($path);
		if (!is_writable($path) and !@chmod($path, 0777)) $fileErrors[] = $file ? $file : basename(PATH_INSTANCE) . "/";
	}
	if (count($fileErrors)) $fatal[] = array("filePermissionsError", $fileErrors);
	
	// Check for PCRE UTF-8 support.
	if (!@preg_match("//u", "")) $fatal[] = array("pcreUtf8Error");
	
	// Check for the gd extension.
	if (!extension_loaded("gd") and !extension_loaded("gd2")) $fatal[] = array("gdExtensionError");

	// Can we open remote URLs as files?
	if (!ini_get("allow_url_fopen")) $warnings[] = array("allowUrlFopenWarning");

	return array("fatal" => $fatal, "warnings" => $warnings);
}

function prepareFolders()
{
	$errors = array();
	foreach (array("uploads/" => false, "uploads/avatars/" => false, "cache/" => true, "sessions/" => true, "config/" => true) as $folder => $private) {
		if (!prepareFolder(PATH_INSTANCE . "/$folder", $private)) $errors[] = $folder;
	}
	return $errors;
}

// Validate the settings for a new forum. Returns an array of field name => error.
function validate($settings)
{
	$errors = array();

	// Forum title must contain at least one character.
	if (!strlen($settings["forumTitle"])) $errors["forumTitle"] = array("forumTitleRequired");

	// Forum description also must contain at least one character.
	if (!strlen($settings["forumDescription"])) $errors["forumDescription"] = array("forumDescriptionRequired");
	
	// Username must not be reserved, and must not contain special characters.
	if (in_array(strtolower($settings["adminUser"]), array("guest", "member", "members", "moderator", "moderators", "administrator", "administrators", "suspended", "everyone", "myself"))) $errors["adminUser"] = array("nameReserved");
	if (!strlen($settings["adminUser"])) $errors["adminUser"] = array("nameRequired");
	if (preg_match("/[" . preg_quote("!/%+-", "/") . "]/", $settings["adminUser"])) $errors["adminUser"] = array("nameInvalidCharacters");
	
	// Email must be valid.
	if (!preg_match("/^[A-Z0-9._%-]+@[A-Z0-9.-]+\.[A-Z]{2,4}$/i", $settings["adminEmail"])) $errors["adminEmail"] = array("emailRequired");
	
	// Password must be at least 6 characters.
	if (strlen($settings["adminPass"]) < 6) $errors["adminPass"] = array("passwordTooShort");
	
	// Password confirmation must match.
	if ($settings["adminPass"] != $settings["adminConfirm"]) $errors["adminConfirm"] = array("passwordsDoNotMatch");
	
	// Validate SMTP port if provided.
	if (!empty($settings["smtpPort"]) && (!is_numeric($settings["smtpPort"]) || $settings["smtpPort"] < 1 || $settings["smtpPort"] > 65535)) {
		$errors["smtpPort"] = array("smtpPortInvalid");
	}
	
	// Validate hashing method.
	$allowedMethods = array("bcrypt", "md5");
	if (!empty($settings["hashingMethod"]) && !in_array($settings["hashingMethod"], $allowedMethods)) {
		$errors["hashingMethod"] = array("hashingMethodInvalid");
	}
	
	return $errors + $this->validateServer($settings, !count($errors));
}

// Validate the settings for a forum's address and database.
function validateServer($settings, $checkTables = false)
{
	$errors = array();

	// Validate table prefix format and length.
	if (!preg_match("/^[a-zA-Z0-9_]+$/", $settings["tablePrefix"])) {
		$errors["tablePrefix"] = array("tablePrefixInvalidChars");
	}
	if (strlen($settings["tablePrefix"]) > 20) {
		$errors["tablePrefix"] = array("tablePrefixTooLong");
	}
	if (strlen($settings["tablePrefix"]) < 1) {
		$errors["tablePrefix"] = array("tablePrefixRequired");
	}
	
	// Validate character encoding.
	$allowedEncodings = array("utf8", "utf8mb4", "latin1");
	if (!empty($settings["characterEncoding"]) && !in_array(strtolower($settings["characterEncoding"]), $allowedEncodings)) {
		$errors["characterEncoding"] = array("characterEncodingInvalid", $allowedEncodings);
	}
	
	// Validate base URL format.
	if (!empty($settings["baseURL"]) && !filter_var($settings["baseURL"], FILTER_VALIDATE_URL)) {
		$errors["baseURL"] = array("baseURLInvalid");
	}
	
	// Validate storage engine.
	$allowedEngines = array("InnoDB", "MyISAM");
	if (!empty($settings["storageEngine"]) && !in_array($settings["storageEngine"], $allowedEngines)) {
		$errors["storageEngine"] = array("storageEngineInvalid");
	}
	
	// Try and connect to the database.
	$db = @mysqli_connect(desanitize($settings["mysqlHost"]), desanitize($settings["mysqlUser"]), desanitize($settings["mysqlPass"]), desanitize($settings["mysqlDB"]));
	if (!$db) $errors["mysql"] = array("mysqlConnectionError", mysqli_connect_error());
	
	// Check to see if there are any conflicting tables already in the database.
	// If there are, they'll only be overwritten if confirmTablePrefix is set to the same prefix.
	elseif ($checkTables and $settings["tablePrefix"] != @$settings["confirmTablePrefix"] and !count($errors)) {
		$theirTables = array();
		$result = mysqli_query($db, "SHOW TABLES");
		while ($result and $row = mysqli_fetch_row($result)) $theirTables[] = $row[0];
		$ourTables = array("{$settings["tablePrefix"]}conversations", "{$settings["tablePrefix"]}posts", "{$settings["tablePrefix"]}status", "{$settings["tablePrefix"]}members", "{$settings["tablePrefix"]}tags");
		$conflictingTables = array_intersect($ourTables, $theirTables);
		if (count($conflictingTables)) $errors["tablePrefix"] = array("tablePrefixConflictError", $conflictingTables, $settings["tablePrefix"]);
	}
	
	return $errors;
}

// Install a forum: run the installation queries, and write the configuration files.
function install($settings)
{
	global $config;

	$this->queries = array();

	if ($folders = $this->prepareFolders()) return $this->failed("filePermissionsError", $folders);

	// If another installation is running, wait for it, so that this one finds the forum it made.
	if (!$lock = lockForum(true)) return $this->failed("filePermissionsError", "config/");
	if ($this->isInstalled()) return $this->failed("forumAlreadyInstalled");
	
	// Make sure the base URL has a trailing slash.
	if (substr($settings["baseURL"], -1) != "/") $settings["baseURL"] .= "/";
	
	// Validate and sanitize language filename to prevent path traversal.
	$language = basename($settings["language"]);
	if (!preg_match("/^[a-zA-Z0-9_() -]+$/", $language)) {
		$settings["language"] = "English (casual)";
	} else {
		$settings["language"] = $language;
	}
	if (!file_exists(PATH_LANGUAGES."/{$settings["language"]}.php")) {
		$settings["language"] = "English (casual)";
	}

	// Make sure there is a character set.
	if (empty($settings["characterEncoding"]))
		$settings["characterEncoding"] = "utf8mb4";
	
	// Prepare the $config variable with the installation settings.
	$config = array(
		"forumTitle" => $settings["forumTitle"],
		"forumDescription" => $settings["forumDescription"],
		"language" => $settings["language"],
		// DB settings
		"mysqlHost" => desanitize($settings["mysqlHost"]),
		"mysqlUser" => desanitize($settings["mysqlUser"]),
		"mysqlPass" => desanitize($settings["mysqlPass"]),
		"mysqlDB" => desanitize($settings["mysqlDB"]),
		// SMTP settings
		"emailFrom" => "do_not_reply@" . parse_url($settings["baseURL"], PHP_URL_HOST),
		"sendEmail" => !empty($settings["sendEmail"]),
		// Advanced settings
		"tablePrefix" => desanitize($settings["tablePrefix"]),
		"characterEncoding" => desanitize($settings["characterEncoding"]),
		"storageEngine" => desanitize($settings["storageEngine"]),
		"hashingMethod" => desanitize($settings["hashingMethod"]),
		"baseURL" => $settings["baseURL"],
		"cookieName" => generateCookieName(desanitize($settings["forumTitle"])),
		"useFriendlyURLs" => !empty($settings["friendlyURLs"]),
		"useModRewrite" => !empty($settings["friendlyURLs"]) && !empty($settings["modRewrite"])
	);
	$smtpConfig = array(
		"smtpAuth" => desanitize($settings["smtpAuth"]),
		"smtpHost" => desanitize($settings["smtpHost"]),
		"smtpPort" => desanitize($settings["smtpPort"]),
		"smtpUser" => desanitize($settings["smtpUser"]),
		"smtpPass" => desanitize($settings["smtpPass"]),
	);
	if (!empty($settings["smtpAuth"])) $config = array_merge($config, $smtpConfig);
	
	// Connect to the MySQL database.
	$db = @mysqli_connect($config["mysqlHost"], $config["mysqlUser"], $config["mysqlPass"], $config["mysqlDB"]);
	if (!$db) return $this->failed("mysqlConnectionError", mysqli_connect_error());
	mysqli_set_charset($db, $config["characterEncoding"]);
	
	// Run the queries one by one and halt if there's an error!
	include PATH_ROOT."/install/queries.php";
	
	// Execute DDL queries (CREATE TABLE, DROP TABLE, etc.) - these don't contain user data
	foreach ($queries as $query) {
		if (!$this->query($db, $query)) return $this->failed("queryError", mysqli_error($db), $query);
	}
	
	// Execute prepared statement queries (contain user-provided data)
	if (isset($preparedQueries)) {
		foreach ($preparedQueries as $preparedQuery) {
			if (!$this->queryPrepared($db, $preparedQuery["query"], $preparedQuery["types"], ...$preparedQuery["params"]))
				return $this->failed("queryError", mysqli_error($db), $preparedQuery["query"]);
		}
	}
	
	// Write the $config variable to config.php.
	if (!writeConfigFile(PATH_CONFIG."/config.php", '$config', $config)) return $this->failed("filePermissionsError", "config/config.php");
	
	// Write the versions.php file with the current version.
	include_once PATH_ROOT."/config.default.php";
	writeConfigFile(PATH_CONFIG."/versions.php", '$versions', array("eso" => ESO_VERSION, "schema" => ESO_VERSION));

	$this->writeFiles();
	
	// Return the administrator's details, so that they can be logged in.
	$adminUser = array(
		"memberId" => 1,
		"name" => $settings["adminUser"],
		"account" => "Administrator",
		"color" => $color,
		"emailOnPrivateAdd" => false,
		"emailOnStar" => false,
		"language" => $settings["language"],
		"avatarAlignment" => "alternate",
		"avatarFormat" => "",
		"disableJSEffects" => false,
		"disableLinkAlerts" => false,
		"showOnline" => true,
		"rememberMe" => "ask",
		"pageScroll" => "bar"
	);
	return array("ok" => true, "errors" => array(), "queries" => $this->queries, "adminUser" => $adminUser);
}

// Write the other files that a new forum needs, but keep any that are already there (apart from robots.txt).
function writeFiles($robots = true)
{
	global $config;

	// Lock the installer.
	writeConfigFile(PATH_CONFIG."/lock.php", '$installed', time());

	// Write the plugins.php file, which contains plugins enabled by default.
	$enabledPlugins = array("Emoticons", "Feeds");
	if ((extension_loaded("gd") or extension_loaded("gd2")) and function_exists("imagettftext"))
		$enabledPlugins[] = "Captcha";
	if (!file_exists(PATH_CONFIG."/plugins.php")) writeConfigFile(PATH_CONFIG."/plugins.php", '$config["loadedPlugins"]', $enabledPlugins);
	
	// Write the skin.php file, which contains the enabled skin, and custom.php.
	if (!file_exists(PATH_CONFIG."/skin.php")) writeConfigFile(PATH_CONFIG."/skin.php", '$config["skin"]', "Plastic");
	if (!file_exists(PATH_CONFIG."/custom.php")) writeFile(PATH_CONFIG."/custom.php", '<?php
if (!defined("IN_ESO")) exit;
// Any language declarations, messages, or anything else custom to this forum goes in this file.
// Examples:
// $language["My settings"] = "Preferences";
// $messages["incorrectLogin"]["message"] = "Oops! The login details you entered are incorrect. Did you make a typo?";
?>');
	// Write custom.css and index.html as empty files (if they're not already there.)
	if (!file_exists(PATH_UPLOADS."/custom.css") and !file_exists(PATH_CONFIG."/custom.css")) writeFile(PATH_UPLOADS."/custom.css", "");
	if (!file_exists(PATH_CONFIG."/index.html")) writeFile(PATH_CONFIG."/index.html", "");
	
	// Write a .htaccess file if they are using friendly URLs (and mod_rewrite).
	if ($config["useModRewrite"] and !INSTANCE_MODE) {
		$htaccess = PATH_ROOT."/.htaccess";
		$rules = "# Generated by esoBB (https://geteso.org)
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteCond %{REQUEST_FILENAME} !-f
RewriteRule ^(.*)$ index.php/$1 [QSA,L]
</IfModule>";
		if (!file_exists($htaccess)) writeFile($htaccess, $rules);
		elseif (($existing = @file_get_contents($htaccess)) !== false and !preg_match("/^\s*(RewriteRule|FallbackResource)\b.*\bindex\.php/mi", $existing))
			writeFile($htaccess, rtrim($existing) . "\n\n" . $rules . "\n");
	}
	
	// Write a robots.txt file.
	if ($robots) writeFile(PATH_INSTANCE."/robots.txt", "User-agent: *
Disallow: /search/
Disallow: /online/
Disallow: /join/
Disallow: /forgot-password/
Disallow: /conversation/new/
Disallow: /manifest.php
Sitemap: {$config["baseURL"]}sitemap.php");
}

// The result of an installation that couldn't be finished.
protected function failed(...$error)
{
	return array("ok" => false, "errors" => array($error), "queries" => $this->queries, "adminUser" => false);
}

// Perform a MySQL query, and log it.
protected function query($link, $query)
{	
	$result = mysqli_query($link, $query);
	$this->queries[] = $query;
	return $result;
}

// Execute a prepared statement query, and log it.
protected function queryPrepared($link, $query, $types, ...$params)
{
	$stmt = mysqli_prepare($link, $query);
	if (!$stmt) {
		$this->queries[] = $query . " [PREPARE ERROR: " . mysqli_error($link) . "]";
		return false;
	}
	
	// Bind parameters by reference (required by mysqli_stmt_bind_param)
	if (!empty($params)) {
		$refs = array();
		foreach ($params as $key => $value) {
			$refs[$key] = &$params[$key];
		}
		array_unshift($refs, $types);
		call_user_func_array(array($stmt, 'bind_param'), $refs);
	}
	
	// Execute the statement
	if (!mysqli_stmt_execute($stmt)) {
		$this->queries[] = $query . " [EXECUTE ERROR: " . mysqli_stmt_error($stmt) . "]";
		mysqli_stmt_close($stmt);
		return false;
	}
	
	// Log the query with parameter values for debugging
	$logQuery = $query;
	foreach ($params as $i => $param) {
		$type = isset($types[$i]) ? $types[$i] : 's';
		$value = $type == 'i' ? (int)$param : (is_string($param) ? "'" . addslashes($param) . "'" : $param);
		$logQuery = preg_replace('/\?/', $value, $logQuery, 1);
	}
	$this->queries[] = $logQuery;
	
	mysqli_stmt_close($stmt);
	return true;
}

}

?>
