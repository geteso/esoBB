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
 * Exporter class: packs a forum into one file, which the Importer class
 * can turn back into a forum somewhere else.  A setup file is a template
 * for new forums, so it only has the forum's settings and styles in it.
 */
class Exporter extends Upgrader {

// How much of a table to put in each of its parts (in bytes).
const PART = 4194304;

protected $setupOnly;
protected $files = array();
protected $skipped = array();

function __construct($setupOnly = false)
{
	$this->setupOnly = $setupOnly;
	if (!$setupOnly) parent::__construct();
}

// Pack the forum into a file that's open for writing.
function export($handle)
{
	global $config;
	if (!$lock = lockForum()) throw new Exception("An upgrade is running, or the config folder isn't writeable.");
	if ($this->setupOnly and upgradePending()) throw new Exception("The forum needs to be upgraded first.");

	$version = $this->setupOnly ? ESO_VERSION : $this->schemaVersion();
	$this->findFiles();
	$settings = $this->settings();
	$tables = $this->setupOnly ? array() : $this->tables();

	$plugins = array();
	foreach ($settings["plugins"] as $v) $plugins[$v] = isset($settings["versions"][$v]) ? $settings["versions"][$v] : self::pluginVersion($v);
	$info = array("format" => Archive::FORMAT, "kind" => $this->setupOnly ? "setup" : "forum", "created" => gmdate("Y-m-d\TH:i:s\Z"), "version" => $version);
	if (!$this->setupOnly) $info += array("title" => desanitize($config["forumTitle"]), "address" => $config["baseURL"]);
	$info += array("language" => $config["language"], "skin" => $settings["skin"], "plugins" => (object)$plugins, "tables" => (object)$tables);

	$archive = new Archive($handle);
	$archive->create();
	$archive->addJSON("forum.json", $info);
	$archive->addJSON("settings.json", $settings);

	$rows = 0;
	foreach ($tables as $name => $table) $rows += $this->addRows($archive, $name, $table);
	if (!$this->setupOnly) {
		$this->query("UNLOCK TABLES");
		$this->query("COMMIT");
	}

	foreach ($this->files as $name => $v) {
		if ($archive->addFile("files/$name", PATH_INSTANCE . "/$name")) continue;
		$this->skipped[] = $name;
		unset($this->files[$name]);
	}
	if ($this->skipped) $this->warning("These files were left out, because they're links, scripts, hidden, unreadable or not part of esoBB: " . Archive::listNames($this->skipped));

	return array("size" => $archive->finish(), "version" => $version, "tables" => count($tables), "rows" => $rows, "files" => count($this->files));
}

// Work out which of the forum's files to pack.
protected function findFiles()
{
	global $config;
	if (is_dir(PATH_UPLOADS)) $this->findUploads("uploads");

	// Before 1.0.0e1, uploads were in other folders. The upgrader moves them after they've been imported.
	if (upgradePending()) {
		foreach (array("avatars", "config") as $folder) {
			foreach (is_dir(PATH_INSTANCE . "/$folder") ? scandir(PATH_INSTANCE . "/$folder") : array() as $file)
				if (Archive::allowsFile("$folder/$file", true) and $file != "custom.php") $this->findFile("$folder/$file");
		}
	}

	if (!$this->setupOnly and file_exists(PATH_INSTANCE . "/robots.txt")) $this->files["robots.txt"] = true;

	// Leave out custom.php if there's nothing in it but comments.
	$code = file_exists(PATH_CONFIG . "/custom.php") ? php_strip_whitespace(PATH_CONFIG . "/custom.php") : "";
	if (!preg_match("/^(?:<\?php\s*(?:if \(!defined\([\"']IN_ESO[\"']\)\) exit;)?\s*(?:\?>)?)?\s*$/D", $code)) $this->files["config/custom.php"] = true;
}

protected function findUploads($folder)
{
	global $config;
	$files = @scandir(PATH_INSTANCE . "/$folder");
	if ($files === false) $this->skipped[] = "$folder/";
	foreach ($files ? $files : array() as $file) {
		$name = "$folder/$file";
		if ($file == "." or $file == "..") continue;
		if ($this->setupOnly and !preg_match("/^uploads\/[^\/]+\.(" . self::UPLOADS . ")$/iD", $name)) continue;
		if ($file[0] != "." and is_dir(PATH_INSTANCE . "/$name") and !is_link(PATH_INSTANCE . "/$name")) $this->findUploads($name);
		else $this->findFile($name);
	}
}

protected function findFile($name)
{
	$path = PATH_INSTANCE . "/$name";
	if (Archive::allowsFile($name, true) and is_file($path) and !is_link($path)) $this->files[$name] = true;
	else $this->skipped[] = $name;
}

// Collect the settings to pack, from all of the forum's config files.
protected function settings()
{
	$loaded = $GLOBALS["config"];
	$config = $this->readConfig("config.php");
	foreach ($config as $k => $v) {
		if (in_array($k, Archive::LOCAL_SETTINGS, true) or ($this->setupOnly and Archive::isForumSetting($k))) unset($config[$k]);
		elseif (!Archive::allowsSetting($k, $v)) {
			$this->warning("$k was left out, because its name or value isn't one that esoBB can use.");
			unset($config[$k]);
		}
	}
	foreach (Archive::IMAGES as $k) {
		if (!isset($config[$k]) or Archive::allowsImage($config[$k], $this->files)) continue;
		if ($this->setupOnly and Archive::allowsFile($config[$k]) and is_file(PATH_INSTANCE . "/{$config[$k]}")) $this->files[$config[$k]] = true;
		else {
			$this->warning("$k was left out, because {$config[$k]} isn't one of the files that are exported.");
			unset($config[$k]);
		}
	}

	// Each plugin's settings are in a file of their own.
	$pluginSettings = array();
	foreach (scandir(PATH_CONFIG) as $file) {
		$name = preg_replace("/\.(php|html)$/", "", $file);
		if ($file[0] == "." or in_array($name, Archive::CONFIG_FILES) or isset($this->files["config/$file"])) continue;
		if (preg_match(Archive::NAME, $name) and preg_match("/^<\?php\s+\\\$config\[[\"']" . preg_quote($name, "/") . "[\"']\]\s*=/", (string)@file_get_contents(PATH_CONFIG . "/$file"))) {
			$settings = $this->readConfig($file);
			$pluginSettings[$name] = $this->setupOnly ? $this->blankSecrets($settings[$name]) : $settings[$name];
		}
		else $this->skipped[] = "config/$file";
	}

	$pluginVersions = array_filter($this->pluginVersions(), function($v, $k) {return is_string($v) && preg_match(Archive::NAME, $k);}, ARRAY_FILTER_USE_BOTH);
	return array("config" => $config, "skin" => $loaded["skin"], "plugins" => array_values(preg_grep(Archive::NAME, (array)@$loaded["loadedPlugins"])), "versions" => $pluginVersions, "pluginSettings" => $pluginSettings);
}

// Get what a config file puts in $config.
protected function readConfig($file)
{
	$config = array();
	include PATH_CONFIG . "/$file";
	return $config;
}

// Blank out anything in a plugin's settings that might be a password.
protected function blankSecrets($settings)
{
	foreach (is_array($settings) ? $settings : array() as $k => $v) {
		if (is_array($v)) $settings[$k] = $this->blankSecrets($v);
		elseif (preg_match(Archive::SECRET, $k)) $settings[$k] = "";
	}
	return $settings;
}

// Find a plugin's version without running it.
static function pluginVersion($plugin)
{
	$code = (string)@file_get_contents(PATH_PLUGINS . "/" . sanitizeFileName($plugin) . "/plugin.php");
	return preg_match("/^\s*(?:var|public)\s+\\\$version\s*=\s*[\"']([^\"']+)[\"']/m", $code, $matches) ? $matches[1] : null;
}

// Describe the forum's tables, and stop them from changing until they've been read.
protected function tables()
{
	global $config;
	$prefix = $config["tablePrefix"];
	$tables = array();
	$snapshot = true;

	$this->query("SET SESSION sql_mode='', sql_quote_show_create=1, time_zone='+00:00'");
	foreach ($this->forumTables($prefix) as $name => $type) {
		if ($type != "BASE TABLE") $this->warning("$prefix$name was left out, because it isn't an ordinary table.");
		else {
			$tables[$name] = $this->describeTable($name);
			if ($tables[$name]["engine"] != "InnoDB") $snapshot = false;
		}
	}
	if (!isset($tables["conversations"], $tables["members"], $tables["posts"])) throw new Exception("The forum's tables are missing from the database.");

	// Nobody has to wait for a snapshot, but only InnoDB has them.
	if ($snapshot) {
		$this->query("SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ");
		$this->query("START TRANSACTION WITH CONSISTENT SNAPSHOT");
	} else {
		try {
			$this->query("LOCK TABLES `$prefix" . implode("` READ, `$prefix", array_keys($tables)) . "` READ");
		} catch (Exception $e) {
			$this->warning("The forum's tables couldn't be locked, so something that was posted during the export might only be partly in the file. " . $e->getMessage());
			return $tables;
		}
	}
	foreach ($tables as $name => $table) $tables[$name]["rows"] = (int)$this->result("SELECT COUNT(*) FROM `$prefix$name`");
	return $tables;
}

// Describe a table, in a way that can be checked before it's made again.
protected function describeTable($name)
{
	global $config;
	$row = $this->fetchRow("SHOW CREATE TABLE `{$config["tablePrefix"]}$name`");
	$table = array("columns" => array(), "keys" => array());
	$mistake = "its options";
	if (preg_match("/^CREATE TABLE `[^`]+` \(\n(.+)\n\)(?: \/\*.*\*\/)? ENGINE=(\w+)(?: AUTO_INCREMENT=(\d+))? DEFAULT CHARSET=(\w+)(?: COLLATE=(\w+))?[^\n]*$/sD", $row[1], $matches)) {
		foreach (explode("\n", $matches[1]) as $line) {
			$line = preg_replace("/^ +|,$/", "", $line);
			if (preg_match("/^`(\w+)` (.+)$/D", $line, $parts)) $table["columns"][$parts[1]] = $parts[2];
			else $table["keys"][] = $line;
		}
		$table += array("engine" => $matches[2], "charset" => $matches[4], "collation" => isset($matches[5]) ? $matches[5] : $this->defaultCollation($matches[4]), "nextId" => $matches[3] ? (int)$matches[3] : null, "rows" => null);
		$mistake = Archive::findMistake($name, $table);
	}
	if ($mistake) throw new Exception("The table {$config["tablePrefix"]}$name can't be exported, because there's something in it that esoBB doesn't know how to copy: $mistake");
	return $table;
}

// MySQL doesn't mention a table's collation if it's the default, but other servers have different defaults.
protected function defaultCollation($charset)
{
	$row = $this->fetchAssoc("SHOW CHARACTER SET LIKE '$charset'");
	return $row ? $row["Default collation"] : null;
}

// Add a table's rows to the file. They're read one at a time, because there could be a lot of them.
protected function addRows($archive, $name, $table)
{
	global $config;
	$rows = $part = 0;
	$lines = "";
	$result = mysqli_query($this->link, "SELECT `" . implode("`, `", array_keys($table["columns"])) . "` FROM `{$config["tablePrefix"]}$name`", MYSQLI_USE_RESULT);
	if (!$result) throw new Exception($this->error());
	while ($row = mysqli_fetch_row($result)) {
		$line = Archive::encodeRow($row);
		if (strlen($line) > Archive::MAX_LENGTH) throw new Exception("The table {$config["tablePrefix"]}$name has a row in it that's too big to export.");
		$lines .= $line;
		$rows++;
		if (strlen($lines) < self::PART) continue;
		$archive->add("database/$name." . ++$part . ".jsonl", $lines);
		$lines = "";
	}
	if ($error = $this->error()) throw new Exception($error);
	mysqli_free_result($result);
	if ($lines !== "") $archive->add("database/$name." . ++$part . ".jsonl", $lines);
	if ($table["rows"] !== null and $rows != $table["rows"]) throw new Exception("Only $rows of the {$table["rows"]} rows in {$config["tablePrefix"]}$name could be read.");
	return $rows;
}

}

?>
