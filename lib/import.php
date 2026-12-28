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
 * Importer class: turns a file that the Exporter class made back into a
 * forum, or copies a setup file to a forum that has just been installed.
 * Anybody could have made the file, so everything in it is checked first.
 */
class Importer extends Database {

var $info;
var $warnings = array();
var $rows = 0;
var $files = array();
var $unpackedSize = 0;

// Whether to use the file's custom.php, which can do anything because it's PHP.
var $customCode = false;

protected $archive;
protected $settings;
protected $prefix;
protected $packet;
protected $collations = array();
protected $changed = array();

// Where files wait until everything is ready, and what has been put in place so far (so that it can be undone.)
protected $folder;
protected $ready = array();
protected $moves = array();
protected $replaced = array();
protected $swapped = false;

function __construct($handle)
{
	$this->archive = new Archive($handle);
	$this->folder = PATH_CACHE . "/import";
}

function connect($settings)
{
	$this->prefix = $settings["tablePrefix"];
	parent::__construct($settings["mysqlHost"], $settings["mysqlUser"], $settings["mysqlPass"], $settings["mysqlDB"]);
	if (!$this->link) throw new Exception("Couldn't connect to the database: " . mysqli_connect_error());
}

// Run a query. If it doesn't work, stop the import.
function query($query, $fatal = true)
{
	$result = mysqli_query($this->link, $query);
	if (!$result) throw new Exception($this->error());
	return $result;
}

function warning($code, $message)
{
	$this->warnings[] = array("code" => $code, "message" => $message);
}

// Read the whole file to make sure that it's complete, and that everything in it is allowed. $kind is "forum" or "setup".
function check($kind)
{
	// These two are at the start, unless another program has packed the file again.
	$found = array();
	$this->archive->open();
	while (count($found) < 2 and ($name = $this->archive->next()) !== false) {
		if ($name == "forum.json" or $name == "settings.json") $found[$name] = $this->archive->json();
	}
	if (count($found) < 2) throw new Exception(Archive::DAMAGED);

	$this->info = $found["forum.json"] + array("title" => "", "address" => "", "created" => "", "language" => "", "skin" => "");
	$this->settings = $found["settings.json"];
	foreach (array("kind", "version", "title", "address", "created", "language", "skin") as $k) if (!isset($this->info[$k]) or !is_string($this->info[$k])) throw new Exception(Archive::DAMAGED);
	foreach (array("plugins", "tables") as $k) if (!isset($this->info[$k]) or !is_array($this->info[$k])) throw new Exception(Archive::DAMAGED);

	if (@$this->info["format"] !== Archive::FORMAT or !$this->route()["ok"]) throw new Exception("It's from esoBB {$this->info["version"]}, which this version (" . ESO_VERSION . ") can't use. If that's newer, update the code first.");
	if ($this->info["kind"] != $kind) throw new Exception($kind == "forum" ? "It's a setup file, for \"bin/eso install --setup\"." : "It's a whole forum, for \"bin/eso import\".");

	$this->checkTables();
	$this->read();
	$this->checkSettings();
}

// List the steps that will upgrade the forum in the file to this version.
function route()
{
	return Upgrader::route($this->info["version"]);
}

protected function checkTables()
{
	$tables = $this->info["tables"];
	if ($this->info["kind"] == "setup" and $tables) throw new Exception(Archive::DAMAGED);
	foreach ($this->info["kind"] == "setup" ? array() : array("conversations", "members", "posts", "status", "tags") as $name) if (!isset($tables[$name])) throw new Exception("The $name table is missing from it.");
	foreach ($tables as $name => $table) {
		if ($mistake = Archive::findMistake($name, $table)) throw new Exception("The structure of the $name table isn't allowed: $mistake");
	}
}

protected function checkSettings()
{
	foreach (array("config", "plugins", "versions", "pluginSettings") as $k) if (!isset($this->settings[$k]) or !is_array($this->settings[$k])) throw new Exception(Archive::DAMAGED);

	foreach ($this->settings["config"] as $k => $v) {
		if (!Archive::allowsSetting($k, $v) or (in_array($k, Archive::IMAGES, true) and !Archive::allowsImage($v, $this->files))) throw new Exception("It has a setting in it that isn't allowed: $k");
	}

	$names = array_merge($this->settings["plugins"], array_keys($this->settings["versions"]), array_keys($this->settings["pluginSettings"]), array(@$this->settings["skin"]));
	foreach ($names as $v) if (!is_scalar($v) or !preg_match(Archive::NAME, $v)) throw new Exception("It has a plugin or skin in it whose name isn't allowed" . (is_scalar($v) ? ": $v" : "."));
	foreach ($this->settings["pluginSettings"] as $k => $v) if (in_array(strtolower($k), array_map("strtolower", Archive::CONFIG_FILES))) throw new Exception("It has settings in it for a plugin whose name isn't allowed: $k");
	foreach ($this->settings["versions"] as $k => $v) if (!is_string($v)) throw new Exception(Archive::DAMAGED);
}

// Go through the file. If $import is true, insert its rows and unpack its files. Otherwise, only check them.
protected function read($import = false)
{
	$rows = array_fill_keys(array_keys($this->info["tables"]), 0);
	$this->files = array();
	$this->unpackedSize = 0;
	$this->archive->open();
	while (($name = $this->archive->next()) !== false) {
		$this->unpackedSize += $this->archive->size();
		$path = substr($name, 6);
		if (preg_match("/^database\/(\w+)\.\d+\.jsonl$/D", $name, $matches) and isset($rows[$matches[1]])) $rows[$matches[1]] += $this->readRows($matches[1], $import);
		elseif (strpos($name, "files/") === 0 and !isset($this->files[$path]) and Archive::allowsFile($path, $this->info["version"] != ESO_VERSION)) {
			if ($import and $path == "config/custom.php" and !$this->customCode) continue;
			$this->files[$path] = true;
			if ($import) $this->unpack($path);
		}
		elseif ($name != "forum.json" and $name != "settings.json") throw new Exception("It has a file in it that isn't allowed: $name");
	}
	foreach ($this->info["tables"] as $name => $table) {
		if (isset($table["rows"]) and $table["rows"] != $rows[$name]) throw new Exception("It should have {$table["rows"]} rows from the $name table, but it has {$rows[$name]}.");
	}
	$this->rows = array_sum($rows);
	return $rows;
}

protected function readRows($name, $import)
{
	$columns = array_keys($this->info["tables"][$name]["columns"]);
	$start = "INSERT INTO `$this->prefix$name\$import` (`" . implode("`, `", $columns) . "`) VALUES ";
	$count = 0;
	$values = "";
	foreach ($this->archive->rows(count($columns)) as $row) {
		$count++;
		if (!$import) continue;
		$row = "(" . implode(",", array_map(array($this, "quote"), $row)) . ")";
		if ($values !== "" and strlen($values) + strlen($row) > $this->packet) {
			$this->insert($name, $start . $values);
			$values = "";
		}
		$values .= ($values === "" ? "" : ",") . $row;
	}
	if ($values !== "") $this->insert($name, $start . $values);
	return $count;
}

protected function insert($name, $query)
{
	if (!mysqli_query($this->link, $query)) {
		$error = $this->error();
		if (mysqli_errno($this->link) == 1062) $error = "This database treats two values as the same that the old one told apart. $error";
		throw new Exception("The rows from the $name table couldn't be saved. $error");
	}
	if (mysqli_warning_count($this->link)) $this->changed[$name] = true;
}

protected function quote($value)
{
	if ($value === null) return "NULL";
	return preg_match("//u", $value) ? "'" . $this->escape($value) . "'" : "x'" . bin2hex($value) . "'";
}

// Unpack the current file into the folder where it waits until everything else is ready.
protected function unpack($path)
{
	global $config;
	$target = $this->newPath($path);
	if ($path == "robots.txt") $ok = writeFile($target, str_replace($this->info["address"], $config["baseURL"], $this->archive->contents()));
	else {
		$file = @fopen($target, "w");
		$ok = (bool)$file;
		while ($ok and ($data = $this->archive->read()) !== "") $ok = fwrite($file, $data) === strlen($data);
		$ok = $ok && fclose($file);
	}
	if (!$ok) throw new Exception("$path couldn't be unpacked. The disk might be full.");
}

// Get the path to write a file to while it waits.
protected function newPath($path)
{
	$this->ready[] = $path;
	$target = "$this->folder/new/$path";
	if (!is_dir(dirname($target))) @mkdir(dirname($target), 0777, true);
	return $target;
}

// Mention anything that this server doesn't have, and what will be used instead.
function findMissing()
{
	foreach ($this->settings["plugins"] as $plugin) {
		$needed = isset($this->settings["versions"][$plugin]) ? $this->settings["versions"][$plugin] : "";
		$version = Exporter::pluginVersion($plugin);
		if (!file_exists(PATH_PLUGINS . "/$plugin/plugin.php")) $this->warning("missingPlugin", "The $plugin plugin isn't on this server. It will stay enabled, so that it works once it's added.");
		elseif ($needed and $version and version_compare($version, $needed, "<")) $this->warning("olderPlugin", "The $plugin plugin is older on this server ($version) than it was on the old one ($needed).");
	}
	$skin = $this->settings["skin"];
	if (!file_exists(PATH_SKINS . "/$skin/skin.php")) $this->warning("missingSkin", "The $skin skin isn't on this server. Plastic will be used, until $skin is added and chosen in the dashboard.");
	$language = @$this->settings["config"]["language"];
	if ($language and !file_exists(PATH_LANGUAGES . "/$language.php")) $this->warning("missingLanguage", "The $language language pack isn't on this server. English (casual) will be used, until $language is added and chosen in the dashboard.");
	if (isset($this->files["config/custom.php"]) and !$this->customCode) $this->warning("customCode", "There's a custom.php with code in it, which will be left out. If you trust it, add --custom-php, or copy it yourself after unpacking it with: tar -xzf FILE files/config/custom.php");
}

// List what's already in the way of an import: tables with the same prefix, and uploads.
function findConflicts()
{
	$tables = array_keys($this->forumTables($this->prefix), "BASE TABLE");
	foreach ($tables as $k => $v) $tables[$k] = $this->prefix . $v;
	return array("tables" => $tables, "uploads" => $this->uploads());
}

// List the files in the uploads folder. Links and hidden files are left alone.
protected function uploads()
{
	$files = array();
	if (!is_dir(PATH_UPLOADS)) return $files;
	$items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PATH_UPLOADS, FilesystemIterator::SKIP_DOTS));
	foreach ($items as $item) {
		$name = "uploads/" . str_replace("\\", "/", $items->getSubPathname());
		if (!$item->isLink() and !preg_match("/\/\./", $name)) $files[] = $name;
	}
	return $files;
}

// Work out the new forum's settings from the ones in the file and the new address and database.
function newConfig($settings)
{
	$new = array_intersect_key($settings, array_flip(array("mysqlHost", "mysqlUser", "mysqlPass", "mysqlDB", "tablePrefix")));
	$new["baseURL"] = rtrim(sanitize($settings["baseURL"]), "/") . "/";
	$config = $new + $this->cleanSettings($new["baseURL"]);
	if (isset($settings["friendlyURLs"])) $config["useFriendlyURLs"] = $settings["friendlyURLs"];
	if (isset($settings["modRewrite"])) $config["useModRewrite"] = $settings["modRewrite"];

	// A copy at another address shouldn't email the real forum's members, or share its cookies.
	$plain = function($url) {return strtolower(preg_replace("/^https?:\/\/|\/+$/i", "", $url));};
	if ($plain($new["baseURL"]) != $plain($this->info["address"])) {
		if (!empty($config["sendEmail"]) and !isset($settings["sendEmail"])) {
			$config["sendEmail"] = false;
			$this->warning("emailOff", "Email will be turned off, because the address is different. Until it's back on, new accounts won't need to confirm their email address. To leave it on, add --send-email.");
		}
		$host = "@" . parse_url($this->info["address"], PHP_URL_HOST);
		if (@$config["emailFrom"] == "do_not_reply$host") $config["emailFrom"] = "do_not_reply@" . parse_url($new["baseURL"], PHP_URL_HOST);
		$config["cookieName"] = preg_replace("/_[0-9a-f]{6}$/D", "", @$config["cookieName"]) . "_" . bin2hex(random_bytes(3));
		$config["cookieDomain"] = "";
	}
	if (isset($settings["sendEmail"])) $config["sendEmail"] = $settings["sendEmail"];
	if (isset($settings["storageEngine"])) $config["storageEngine"] = $settings["storageEngine"];
	return $config;
}

// Get the settings that the file is allowed to change.
protected function cleanSettings($baseURL)
{
	$config = array_diff_key($this->settings["config"], array_flip(Archive::LOCAL_SETTINGS), array("skin" => 1, "plugins" => 1, "loadedPlugins" => 1));
	if (!empty($config["language"]) and !file_exists(PATH_LANGUAGES . "/{$config["language"]}.php")) unset($config["language"]);
	if (!empty($config["https"]) and stripos($baseURL, "https://") !== 0) $config["https"] = false;
	return $config;
}

// Import the forum. Everything is put next to where it belongs first, so that it can all be moved into place at once.
function import($settings, $newConfig)
{
	global $config, $defaultConfig;
	$config = $newConfig + $defaultConfig;
	$installer = new Installer();
	if ($folders = $installer->prepareFolders()) throw new Exception("These folders can't be created or aren't writeable: " . implode(", ", $folders) . ".");
	if (!$lock = lockForum(true)) throw new Exception("The config folder isn't writeable.");
	if ($installer->isInstalled()) throw new Exception("A forum has just been installed here.");

	if (!$this->result("SELECT GET_LOCK('esoBB " . md5(strtolower("{$settings["mysqlDB"]}.$this->prefix")) . "', 0)")) throw new Exception("Another forum is being imported to this database with the same prefix.");

	// If any other tables have appeared since we checked, renaming ours will fail.
	$tables = array_keys($this->info["tables"]);
	$replace = @$settings["confirmTablePrefix"] === $this->prefix;
	if ($replace) $this->replaced = array_keys($this->forumTables($this->prefix), "BASE TABLE");
	$this->query("SET SESSION sql_mode='NO_AUTO_VALUE_ON_ZERO', time_zone='+00:00', wait_timeout=28800");
	$this->packet = (int)min(1000000, $this->result("SELECT @@max_allowed_packet") * 0.9);
	$engines = $this->engines();
	$newConfig["storageEngine"] = isset($engines[strtolower($config["storageEngine"])]) ? $config["storageEngine"] : "InnoDB";
	$this->clearUp();

	try {
		foreach ($this->info["tables"] as $name => $table) {
			$engine = isset($settings["storageEngine"]) ? $settings["storageEngine"] : $table["engine"];
			$this->createTable($name, $table, isset($engines[strtolower($engine)]) ? $engine : "InnoDB");
		}
		$rows = $this->read(true);
		foreach ($this->info["tables"] as $name => $table) {
			foreach (preg_grep("/^FULLTEXT/", $table["keys"]) as $key) $this->query("ALTER TABLE `$this->prefix$name\$import` ADD $key");
			$count = $this->result("SELECT COUNT(*) FROM `$this->prefix$name\$import`");
			if ($count != $rows[$name]) throw new Exception("Only $count of the {$rows[$name]} rows from the $name table were saved.");
		}
		if ($this->changed) $this->warning("changedRows", "The database changed something in these tables, because it couldn't be saved as it was: " . implode(", ", array_keys($this->changed)));

		$this->writeConfig(array("eso" => $this->info["version"], "schema" => $this->info["version"], "plugins" => $this->settings["versions"]));
		if (!writeConfigFile($this->newPath("config/config.php"), '$config', $newConfig)) throw new Exception("config/config.php couldn't be written.");

		$renames = array();
		foreach ($this->replaced as $name) $renames[] = "`$this->prefix$name` TO `$this->prefix$name\$old`";
		foreach ($tables as $name) $renames[] = "`$this->prefix$name\$import` TO `$this->prefix$name`";
		$this->query("RENAME TABLE " . implode(", ", $renames));
		$this->swapped = true;

		foreach ($replace ? $this->uploads() : array() as $name) $this->move(PATH_INSTANCE . "/$name", "$this->folder/old/$name");

		// If there was a forum here before, its sessions could match the wrong members now.
		foreach (scandir(PATH_SESSIONS) as $v) if (strpos($v, "sess_") === 0) @unlink(PATH_SESSIONS . "/$v");
		$this->placeFiles();
	} catch (Throwable $e) {
		$this->undo();
		throw $e;
	}

	$installer->writeFiles(!isset($this->files["robots.txt"]));
	try {
		$this->clearUp();
	} catch (Exception $e) {
		$this->warning("notDeleted", "The tables that were here before couldn't be deleted. Their names end with \$old. " . $e->getMessage());
	}
}

// Copy the setup to a forum that has just been installed.
function applySetup($baseURL)
{
	if (!$lock = lockForum(true)) throw new Exception("The config folder isn't writeable.");
	deleteDir($this->folder);
	try {
		$this->read(true);
		$this->writeConfig();
		$this->placeFiles();

		// The installer already knows about these, and they might have been changed.
		$config = array_diff_key($this->cleanSettings($baseURL), array("language" => 1, "useFriendlyURLs" => 1, "useModRewrite" => 1));
		foreach ($config as $k => $v) if (Archive::isForumSetting($k)) unset($config[$k]);
		if (!updateConfig($config)) throw new Exception("config/config.php isn't writeable.");
	} catch (Throwable $e) {
		$this->undo();
		throw $e;
	}
	deleteDir($this->folder);
}

// Get the settings in a setup file that the installer needs to know about.
function setupDefaults()
{
	$config = $this->cleanSettings("https://");
	$defaults = array();
	foreach (array("language" => "language", "useFriendlyURLs" => "friendlyURLs", "useModRewrite" => "modRewrite") as $k => $v) if (isset($config[$k])) $defaults[$v] = $config[$k];
	return $defaults;
}

// Write the config files that keep the enabled skin and plugins, and each plugin's settings.
protected function writeConfig($versions = false)
{
	$skin = $this->settings["skin"];
	$files = array(
		"plugins" => array('$config["loadedPlugins"]', array_values($this->settings["plugins"])),
		"skin" => array('$config["skin"]', file_exists(PATH_SKINS . "/$skin/skin.php") ? $skin : "Plastic")
	);
	if ($versions) $files["versions"] = array('$versions', $versions);
	foreach ($this->settings["pluginSettings"] as $k => $v) $files[$k] = array('$config["' . $k . '"]', $v);
	foreach ($files as $k => $v) if (!writeConfigFile($this->newPath("config/$k.php"), $v[0], $v[1])) throw new Exception("config/$k.php couldn't be written.");
}

// Make a table under a temporary name, without its full-text keys, because it's quicker to add them after the rows.
protected function createTable($name, $table, $engine)
{
	$lines = array();
	foreach ($table["columns"] as $k => $v) {
		preg_match(Archive::COLUMN, $v, $matches);
		$charset = $this->charset(@$matches[2], @$matches[3]);
		$lines[] = "`$k` $matches[1]" . ($charset[0] ? " CHARACTER SET $charset[0]" : "") . ($charset[1] ? " COLLATE $charset[1]" : "") . @$matches[4];
	}
	$lines = array_merge($lines, preg_grep("/^FULLTEXT/", $table["keys"], PREG_GREP_INVERT));
	$charset = $this->charset($table["charset"], @$table["collation"]);
	$this->query("CREATE TABLE `$this->prefix$name\$import` (" . implode(", ", $lines) . ") ENGINE=$engine" . (empty($table["nextId"]) ? "" : " AUTO_INCREMENT={$table["nextId"]}") . " DEFAULT CHARSET=$charset[0]" . ($charset[1] ? " COLLATE=$charset[1]" : ""));
}

// Find a character set and collation that this server has. MySQL and MariaDB each have some that the other doesn't, and utf8 has
// two names. If there's nothing like the old collation, use the server's default.
protected function charset($charset, $collation)
{
	if ($collation and !isset($this->collations[$collation])) {
		$this->collations[$collation] = array("", "");
		$similar = strtok($collation, "_") . (preg_match("/_(bin|cs)$/D", $collation) ? "_bin" : "_unicode_520_ci");
		foreach (array($collation, preg_replace("/^utf8_/", "utf8mb3_", $collation), preg_replace("/^utf8mb3_/", "utf8_", $collation), $similar) as $v) {
			if (!mysqli_query($this->link, "SELECT CONVERT('' USING " . strtok($v, "_") . ") COLLATE $v")) continue;
			$this->collations[$collation] = array(strtok($v, "_"), $v);
			break;
		}
	}
	if ($collation and $this->collations[$collation][0]) return array($charset ? $this->collations[$collation][0] : "", $this->collations[$collation][1]);
	return array($charset == "utf8mb3" ? "utf8" : $charset, "");
}

// List the storage engines that this server has. Tables that use any others are changed to InnoDB.
protected function engines()
{
	$engines = array();
	$result = $this->query("SHOW ENGINES");
	while ($row = $this->fetchAssoc($result)) {
		if (in_array($row["Engine"], array("InnoDB", "MyISAM", "Aria")) and in_array($row["Support"], array("YES", "DEFAULT"))) $engines[strtolower($row["Engine"])] = true;
	}
	return $engines;
}

// Move all of the files that are ready into place. Anything that they replace is kept until the import has finished.
protected function placeFiles()
{
	foreach ($this->ready as $name) {
		$path = PATH_INSTANCE . "/$name";
		if (file_exists($path)) $this->move($path, "$this->folder/old/$name");
		$this->move("$this->folder/new/$name", $path);
	}
}

protected function move($from, $to)
{
	if (!is_dir(dirname($to))) @mkdir(dirname($to), 0777, true);
	if (!@rename($from, $to)) throw new Exception("$from couldn't be moved to $to.");
	$this->moves[] = array($from, $to);
}

// Put everything back how it was.
protected function undo()
{
	$ok = true;
	foreach (array_reverse($this->moves) as $v) $ok = @rename($v[1], $v[0]) && $ok;
	if (!$ok) $this->warning("notUndone", "Some of the files that were here before couldn't be put back. They're in $this->folder/old.");
	try {
		if ($this->swapped) {
			$renames = array();
			foreach ($this->info["tables"] as $name => $table) $renames[] = "`$this->prefix$name` TO `$this->prefix$name\$import`";
			foreach ($this->replaced as $name) $renames[] = "`$this->prefix$name\$old` TO `$this->prefix$name`";
			$this->query("RENAME TABLE " . implode(", ", $renames));
		}
		if ($this->link) $this->dropTables(array_keys($this->info["tables"]), "\$import");
	} catch (Exception $e) {
		$this->warning("notUndone", $this->swapped ? "The tables that were here before couldn't be put back. Their names end with \$old now." : "Some of the new tables couldn't be deleted. Their names end with \$import, and they'll be deleted the next time a forum is imported with this prefix.");
	}
	if ($ok) deleteDir($this->folder);
}

// Delete what isn't needed any more, or what was left behind if an import was interrupted.
protected function clearUp()
{
	$this->dropTables(array_keys($this->info["tables"]), "\$import");
	$this->dropTables(array_merge($this->replaced, array_keys($this->info["tables"])), "\$old");
	deleteDir($this->folder);
}

protected function dropTables($names, $suffix)
{
	if ($names) $this->query("DROP TABLE IF EXISTS `$this->prefix" . implode("$suffix`, `$this->prefix", $names) . "$suffix`");
}

}

?>
