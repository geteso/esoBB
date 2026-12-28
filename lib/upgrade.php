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
 * Upgrader class: brings a forum's database up to date with the code.
 * $versions["schema"] is the version the database is set up for.
 */
class Upgrader extends Database {

// The types of files that can be in the uploads folder.
const UPLOADS = "jpe?g|png|gif|webp|svg|ico|css|woff2?|ttf|otf";

var $queries = array();
var $warnings = array();
var $failedQuery;

// Each version's upgrade function, and the version it leads to. Every release needs a step here, even if its database
// hasn't changed (in which case the function is false).
static $steps = array(
	"1.0.0a5" => array("upgrade_100b1", "1.0.0b1"),
	"1.0.0b1" => array("upgrade_100b2", "1.0.0b2"),
	"1.0.0b2" => array("upgrade_100b3", "1.0.0b3"),
	"1.0.0b3" => array(false, "beta-1.0"),
	"beta-1.0" => array("upgrade_100d1", "1.0.0d1"),
	"1.0.0d1" => array("upgrade_100d2", "1.0.0d2"),
	"1.0.0d2" => array("upgrade_100d3", "1.0.0d3"),
	"1.0.0d3" => array("upgrade_100e1", "1.0.0e1")
);

function __construct()
{
	global $config;
	parent::__construct($config["mysqlHost"], $config["mysqlUser"], $config["mysqlPass"], $config["mysqlDB"]);
}

// Work out which version the database is set up for.
function schemaVersion()
{
	global $config, $versions;
	if (!empty($versions["schema"])) return $versions["schema"];

	// Upgraders before 1.0.0e1 didn't save a schema version, and marked the forum as up to date even if they didn't know how to
	// upgrade it. So if it's marked as a version they couldn't reach, look at the database instead.
	if (in_array(@$versions["eso"], array("1.0.0a5", "1.0.0b1", "1.0.0b2", "1.0.0b3", "beta-1.0", "1.0.0d1", "1.0.0d2", "1.0.0d3"))) return $versions["eso"];
	if ($this->numRows("SHOW TABLES LIKE '{$config["tablePrefix"]}logins'") and $this->numRows("SHOW COLUMNS FROM {$config["tablePrefix"]}logins LIKE 'loginId'")) return "1.0.0d3";
	$column = $this->fetchAssoc($this->query("SHOW COLUMNS FROM {$config["tablePrefix"]}members LIKE 'password'"));
	if ($column and stripos($column["Type"], "char(60)") !== false) return "1.0.0d2";
	if ($this->numRows("SHOW COLUMNS FROM {$config["tablePrefix"]}members LIKE 'salt'")) return "1.0.0d1";
	return "beta-1.0";
}

// Get the plugins' versions. Before 1.0.0e1, they were next to the forum's.
function pluginVersions()
{
	global $versions;
	if (is_array(@$versions["plugins"])) return $versions["plugins"];
	return array_diff_key((array)$versions, array("eso" => "", "schema" => ""));
}

// List the steps that need to be run.
function pending()
{
	return self::route($this->schemaVersion());
}

// List the steps from another version to this one. If they don't lead to this version of the code, "ok" is false.
static function route($from)
{
	$to = $from;
	$steps = array();
	while ($to != ESO_VERSION and isset(self::$steps[$to])) {
		$steps[] = self::$steps[$to];
		$to = self::$steps[$to][1];
	}
	return array("ok" => $to == ESO_VERSION, "from" => $from, "to" => $to, "steps" => $steps);
}

// Run the pending steps. The version is saved after each one, so a failed upgrade can pick up where it left off.
function run()
{
	global $versions;
	$this->queries = $this->warnings = array();
	$this->failedQuery = null;
	$error = false;

	if (!$lock = lockForum()) return array("ok" => false, "running" => true);

	try {
		// Another upgrade might have finished since the versions were loaded.
		include PATH_CONFIG."/versions.php";
		$pending = $this->pending();
		if (!$pending["ok"]) throw new Exception("There is no way to upgrade from {$pending["from"]} to " . ESO_VERSION . ".");

		$this->saveVersion($pending["from"]);
		foreach ($pending["steps"] as $step) {
			if ($step[0]) $this->{$step[0]}();
			$this->saveVersion($step[1]);
		}

		// Try to remove the install directory in case the new version brought it back.
		removeInstall();
	} catch (Throwable $e) {
		$error = $e->getMessage();
	}

	return array("ok" => $error === false, "running" => false, "error" => $error, "failedQuery" => $this->failedQuery, "queries" => $this->queries, "warnings" => $this->warnings);
}

// Save the version that the database has been upgraded to.
protected function saveVersion($version)
{
	global $versions;
	$versions["eso"] = $versions["schema"] = $version;
	if (!writeConfigFile(PATH_CONFIG."/versions.php", '$versions', $versions)) throw new Exception("config/versions.php is not writeable. Try chmoding the config folder to 777.");
}

// Perform a MySQL query, and log it. If it doesn't work, stop the upgrade.
function query($query, $fatal = true)
{
	$this->queries[] = $query;
	$result = mysqli_query($this->link, $query);
	if (!$result) {
		$this->failedQuery = $query;
		throw new Exception($this->error());
	}
	return $result;
}

// Write a file. If it doesn't work, stop the upgrade.
function writeFile($file, $contents)
{
	if (!writeFile($file, $contents)) throw new Exception("$file is not writeable. Try chmoding it to 777, or if it doesn't exist, chmod the folder it is contained within.");
}

// Store a warning message to display at the end of the upgrade.
function warning($msg)
{
	$this->warnings[] = $msg;
}

// Move a file, unless it has already been moved. Returns true if it's in its new place.
function moveFile($from, $to)
{
	if (file_exists($to)) return true;
	if (!file_exists($from)) return false;
	if (@rename($from, $to) or @copy($from, $to)) return true;
	@unlink($to);
	return false;
}

// 1.0.0 delta 3 -> 1.0.0 epsilon 1
function upgrade_100e1()
{
	global $config, $versions;

	// Create the folders that are new in this version, before anything is changed.
	foreach (array("uploads", "uploads/avatars", "cache", "sessions", "config") as $folder) {
		if (!prepareFolder(PATH_INSTANCE . "/" . $folder, strpos($folder, "uploads") !== 0))
			throw new Exception("The $folder folder can't be created or isn't writeable. Create it if it doesn't exist, and try chmoding it to 777.");
	}

	// Add missing columns if they don't exist. (Only new installs of 1.0.0d3 had disableLinkAlerts, not upgraded forums.)
	if (!$this->numRows("SHOW COLUMNS FROM {$config["tablePrefix"]}members LIKE 'disableLinkAlerts'"))
		$this->query("ALTER TABLE {$config["tablePrefix"]}members ADD COLUMN disableLinkAlerts tinyint(1) NOT NULL default '1' AFTER disableJSEffects");
	if (!$this->numRows("SHOW COLUMNS FROM {$config["tablePrefix"]}members LIKE 'showOnline'"))
		$this->query("ALTER TABLE {$config["tablePrefix"]}members ADD COLUMN showOnline tinyint(1) NOT NULL default '1' AFTER disableLinkAlerts");

	if (!$this->numRows("SHOW INDEX FROM {$config["tablePrefix"]}actions WHERE Key_name='actions_member'"))
		$this->query("ALTER TABLE {$config["tablePrefix"]}actions ADD INDEX actions_member (action, memberId, time)");
	if (!$this->numRows("SHOW INDEX FROM {$config["tablePrefix"]}actions WHERE Key_name='actions_ip'"))
		$this->query("ALTER TABLE {$config["tablePrefix"]}actions ADD INDEX actions_ip (action, ip, time)");

	if (!$this->numRows("SHOW COLUMNS FROM {$config["tablePrefix"]}members LIKE 'rememberMe'")) {
		$this->query("ALTER TABLE {$config["tablePrefix"]}members ADD COLUMN rememberMe enum('ask','always','never') NOT NULL default 'ask' AFTER showOnline");
		$this->query("UPDATE {$config["tablePrefix"]}members SET rememberMe='" . defaultRememberMe() . "'");
	}
	if (!$this->numRows("SHOW COLUMNS FROM {$config["tablePrefix"]}members LIKE 'rememberHidePosts'"))
		$this->query("ALTER TABLE {$config["tablePrefix"]}members ADD COLUMN rememberHidePosts tinyint(1) NOT NULL default '1' AFTER rememberMe");
	if (!$this->numRows("SHOW COLUMNS FROM {$config["tablePrefix"]}members LIKE 'pageScroll'"))
		$this->query("ALTER TABLE {$config["tablePrefix"]}members ADD COLUMN pageScroll enum('bar','pages','left','right') NOT NULL default 'bar' AFTER rememberHidePosts");

	// Add indexes if they don't exist.
	if (!$this->numRows("SHOW INDEX FROM {$config["tablePrefix"]}members WHERE Key_name='members_lastSeen'"))
		$this->query("ALTER TABLE {$config["tablePrefix"]}members ADD INDEX members_lastSeen (lastSeen)");
	if (!$this->numRows("SHOW INDEX FROM {$config["tablePrefix"]}conversations WHERE Key_name='conversations_private_posts'"))
		$this->query("ALTER TABLE {$config["tablePrefix"]}conversations ADD INDEX conversations_private_posts (private, posts)");
	if (!$this->numRows("SHOW INDEX FROM {$config["tablePrefix"]}tags WHERE Key_name='tags_tag'"))
		$this->query("ALTER TABLE {$config["tablePrefix"]}tags ADD INDEX tags_tag (tag)");

	$versions = array("eso" => $versions["eso"], "schema" => $versions["schema"], "plugins" => $this->pluginVersions());

	// Lock the installer from outside of the install directory.
	if (!file_exists(PATH_CONFIG."/lock.php")) writeConfigFile(PATH_CONFIG."/lock.php", '$installed', time());

	// Enable the Feed plugin so that RSS functionality doesn't break.
	if (file_exists(PATH_CONFIG."/plugins.php")) {
		include PATH_CONFIG."/plugins.php";
		if (!in_array("Feeds", (array)@$config["loadedPlugins"])) {
			$config["loadedPlugins"][] = "Feeds";
			writeConfigFile(PATH_CONFIG."/plugins.php", '$config["loadedPlugins"]', $config["loadedPlugins"]);
		}
	}

	if ($config["cookieName"] === "") {
		$config["cookieName"] = generateCookieName(desanitize($config["forumTitle"]));
		if (!updateConfig(array("cookieName" => $config["cookieName"]))) throw new Exception("config/config.php is not writeable. Try chmoding the config folder to 777.");
	}

	$column = $this->fetchAssoc($this->query("SHOW COLUMNS FROM {$config["tablePrefix"]}logins LIKE 'cookie'"));
	if (stripos($column["Type"], "char(32)") !== false) {
		$this->query("ALTER TABLE {$config["tablePrefix"]}logins MODIFY COLUMN cookie char(64) default NULL");
		$this->query("UPDATE {$config["tablePrefix"]}logins SET cookie=SHA2(cookie, 256) WHERE cookie IS NOT NULL");
	}

	$column = $this->fetchAssoc($this->query("SHOW COLUMNS FROM {$config["tablePrefix"]}logins LIKE 'ip'"));
	if (stripos($column["Type"], "varbinary") === false)
		$this->query("ALTER TABLE {$config["tablePrefix"]}logins DROP COLUMN ip, ADD COLUMN ip varbinary(16) default NULL AFTER cookie");

	$column = $this->fetchAssoc($this->query("SHOW COLUMNS FROM {$config["tablePrefix"]}logins LIKE 'userAgent'"));
	if (stripos($column["Type"], "varchar(255)") === false) {
		$this->query("ALTER TABLE {$config["tablePrefix"]}logins MODIFY COLUMN userAgent varchar(255) default NULL");
		$this->query("UPDATE {$config["tablePrefix"]}logins SET userAgent=NULL");
	}

	// Add a column for hidden posts.
	if (!$this->numRows("SHOW COLUMNS FROM {$config["tablePrefix"]}status LIKE 'hidePosts'"))
		$this->query("ALTER TABLE {$config["tablePrefix"]}status ADD COLUMN hidePosts text AFTER draft");

	$this->moveUploads();
}

// Move avatars and the forum's logo, icon and styles into the uploads folder.
function moveUploads()
{
	global $config;
	$types = self::UPLOADS;

	$stuck = false;
	$avatars = PATH_INSTANCE . "/avatars";
	foreach (is_dir($avatars) ? scandir($avatars) : array() as $file) {
		if (preg_match("/\.($types)$/i", $file) and !$this->moveFile("$avatars/$file", PATH_UPLOADS . "/avatars/$file")) $stuck = true;
	}
	if ($stuck) $this->warning("Some avatars could not be moved. Please move everything that's left in <code>/avatars</code> to <code>/uploads/avatars</code>.");
	@unlink("$avatars/g.php");
	@rmdir($avatars);

	foreach (scandir(PATH_CONFIG) as $file) {
		if (preg_match("/\.($types)$/i", $file) and !$this->moveFile(PATH_CONFIG . "/$file", PATH_UPLOADS . "/$file"))
			$this->warning("Your forum could not move <code>/config/" . sanitizeHTML($file) . "</code>. Please move it to <code>/uploads</code>.");
	}

	$settings = array();
	foreach (array("forumLogo", "forumIcon", "shortcutIcon") as $key) {
		if (empty($config[$key]) or strpos($config[$key], "config/") !== 0) continue;
		$file = basename($config[$key]);
		$this->moveFile(PATH_INSTANCE . "/" . $config[$key], PATH_UPLOADS . "/$file");
		$settings[$key] = "uploads/$file";
	}
	if ($settings and !updateConfig($settings)) throw new Exception("config/config.php is not writeable. Try chmoding the config folder to 777.");

	foreach (array("uploads/custom.css", "config/custom.php") as $file) {
		if (preg_match("/\bconfig\/[\w.-]+\.($types)\b/i", (string)@file_get_contents(PATH_INSTANCE . "/$file")))
			$this->warning("<code>/$file</code> links to files in the <code>config</code> folder, which have been moved to <code>uploads</code>. Please update the links.");
	}

	// The sitemap and the web app manifest are kept in the cache folder now.
	foreach (scandir(PATH_INSTANCE) as $file) {
		if (preg_match("/^(sitemap(\.general|\.conversations\.\d+)?\.xml(\.gz)?|site\.webmanifest)$/", $file) and !@unlink(PATH_INSTANCE . "/$file"))
			$this->warning("Your forum could not delete <code>/$file</code>. Please delete it manually.");
	}
}

// 1.0.0 delta 2 -> 1.0.0 delta 3
function upgrade_100d3()
{
	global $config;
	
	// Restructure the logins table to support session management.
	// First, check if the table needs restructuring (if it doesn't have loginId column).
	if (!$this->numRows("SHOW COLUMNS FROM {$config["tablePrefix"]}logins LIKE 'loginId'")) {
		// Drop the old logins table and recreate it with the new structure.
		$this->query("DROP TABLE IF EXISTS {$config["tablePrefix"]}logins");
		$this->query("CREATE TABLE {$config["tablePrefix"]}logins (
			loginId int unsigned NOT NULL AUTO_INCREMENT,
			cookie char(32) default NULL,
			ip int unsigned NOT NULL,
			userAgent varchar(191) default NULL,
			memberId int unsigned NOT NULL,
			action varchar(63) NOT NULL default 'login',
			firstTime int unsigned default NULL,
			lastTime int unsigned default NULL,
			PRIMARY KEY  (loginId),
			KEY memberId_lastTime (memberId, lastTime),
			KEY cookie (cookie)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");
	} else {
		// Table exists but may need column updates.
		// Change IP back to int unsigned if it's still char(32).
		$columnInfo = $this->query("SHOW COLUMNS FROM {$config["tablePrefix"]}logins LIKE 'ip'");
		if ($this->numRows($columnInfo)) {
			$column = $this->fetchAssoc($columnInfo);
			if (isset($column["Type"]) && strpos($column["Type"], "char") !== false) {
				$this->query("ALTER TABLE {$config["tablePrefix"]}logins MODIFY COLUMN ip int unsigned NOT NULL");
			}
		}
		
		// Add missing columns if they don't exist.
		if (!$this->numRows("SHOW COLUMNS FROM {$config["tablePrefix"]}logins LIKE 'cookie'"))
			$this->query("ALTER TABLE {$config["tablePrefix"]}logins ADD COLUMN cookie char(32) default NULL AFTER loginId");
		if (!$this->numRows("SHOW COLUMNS FROM {$config["tablePrefix"]}logins LIKE 'userAgent'"))
			$this->query("ALTER TABLE {$config["tablePrefix"]}logins ADD COLUMN userAgent varchar(191) default NULL AFTER ip");
		if (!$this->numRows("SHOW COLUMNS FROM {$config["tablePrefix"]}logins LIKE 'memberId'"))
			$this->query("ALTER TABLE {$config["tablePrefix"]}logins ADD COLUMN memberId int unsigned NOT NULL AFTER userAgent");
		if (!$this->numRows("SHOW COLUMNS FROM {$config["tablePrefix"]}logins LIKE 'action'"))
			$this->query("ALTER TABLE {$config["tablePrefix"]}logins ADD COLUMN action varchar(63) NOT NULL default 'login' AFTER memberId");
		if (!$this->numRows("SHOW COLUMNS FROM {$config["tablePrefix"]}logins LIKE 'firstTime'"))
			$this->query("ALTER TABLE {$config["tablePrefix"]}logins ADD COLUMN firstTime int unsigned default NULL AFTER action");
		if (!$this->numRows("SHOW COLUMNS FROM {$config["tablePrefix"]}logins LIKE 'lastTime'"))
			$this->query("ALTER TABLE {$config["tablePrefix"]}logins ADD COLUMN lastTime int unsigned default NULL AFTER firstTime");
		
		if ($this->numRows("SHOW COLUMNS FROM {$config["tablePrefix"]}logins LIKE 'loginTime'"))
			$this->query("ALTER TABLE {$config["tablePrefix"]}logins DROP COLUMN loginTime");
		
		// Add indexes if they don't exist.
		if (!$this->numRows("SHOW INDEX FROM {$config["tablePrefix"]}logins WHERE Key_name='memberId_lastTime'"))
			$this->query("CREATE INDEX memberId_lastTime ON {$config["tablePrefix"]}logins (memberId, lastTime)");
		if (!$this->numRows("SHOW INDEX FROM {$config["tablePrefix"]}logins WHERE Key_name='cookie'"))
			$this->query("CREATE INDEX cookie ON {$config["tablePrefix"]}logins (cookie)");
	}
	
	// Create the actions table (replaces deprecated searches table).
	if (!$this->numRows("SHOW TABLES LIKE '{$config["tablePrefix"]}actions'"))
		$this->query("CREATE TABLE {$config["tablePrefix"]}actions (
			ip int unsigned NOT NULL,
			memberId int unsigned default NULL,
			action varchar(63) NOT NULL,
			time int unsigned NOT NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");
	
	// Add WebP support to avatarFormat enum.
	$columnInfo = $this->query("SHOW COLUMNS FROM {$config["tablePrefix"]}members LIKE 'avatarFormat'");
	if ($this->numRows($columnInfo)) {
		$column = $this->fetchAssoc($columnInfo);
		// Check if the enum definition includes 'webp'.
		if (isset($column["Type"]) && strpos($column["Type"], "'webp'") === false) {
			// Modify the enum to include 'webp'.
			$this->query("ALTER TABLE {$config["tablePrefix"]}members MODIFY COLUMN avatarFormat enum('jpg','png','gif','webp') default NULL");
		}
	}
	
	// Update salt column size from char(64) to char(32) if needed.
	$columnInfo = $this->query("SHOW COLUMNS FROM {$config["tablePrefix"]}members LIKE 'salt'");
	if ($this->numRows($columnInfo)) {
		$column = $this->fetchAssoc($columnInfo);
		if (isset($column["Type"]) && strpos($column["Type"], "char(64)") !== false) {
			$this->query("ALTER TABLE {$config["tablePrefix"]}members MODIFY COLUMN salt char(32) NOT NULL");
		}
	}
	
	// Add emailVerified column if it doesn't exist (for email verification feature).
	if (!$this->numRows("SHOW COLUMNS FROM {$config["tablePrefix"]}members LIKE 'emailVerified'")) {
		$this->query("ALTER TABLE {$config["tablePrefix"]}members ADD COLUMN emailVerified tinyint(1) NOT NULL default '0' AFTER avatarFormat");
		// Set emailVerified=1 for all existing validated members (accounts other than Unvalidated).
		$this->query("UPDATE {$config["tablePrefix"]}members SET emailVerified=1 WHERE account!='Unvalidated'");
	}
}

// 1.0.0 delta 1 -> 1.0.0 delta 2
function upgrade_100d2()
{
	global $config;

	// Change the default values of a couple columns in the members table.
	$this->query("ALTER TABLE {$config["tablePrefix"]}members
		MODIFY COLUMN password char(60) NOT NULL,
		MODIFY COLUMN cookieIP char(32) default NULL");
	// Change the default value of the IP field in the searches table.
	$this->query("ALTER TABLE {$config["tablePrefix"]}searches MODIFY COLUMN ip char(32) NOT NULL");
	// ...and the logins table!
	$this->query("ALTER TABLE {$config["tablePrefix"]}logins MODIFY COLUMN ip char(32) NOT NULL");
}

// 1.0.0 pre 1 -> 1.0.0 delta 1
function upgrade_100d1()
{
	global $config;

	// Add the salt column to the members table and populate it with the configured salt.
	if (!$this->numRows("SHOW COLUMNS FROM {$config["tablePrefix"]}members LIKE 'salt'")) {
		$this->query("ALTER TABLE {$config["tablePrefix"]}members ADD COLUMN salt char(64) NOT NULL AFTER password");
		$this->query("UPDATE {$config["tablePrefix"]}members SET salt='" . $this->escape((string)@$config["salt"]) . "'");
	}

	// Add a constraint to salt in the members table.
	if (!$this->numRows("SHOW INDEX FROM {$config["tablePrefix"]}members WHERE Key_name='members_salt'"))
		$this->query("CREATE INDEX members_salt ON {$config["tablePrefix"]}members (salt)");

	// Create the logins table, used for search flood control.
	if (!$this->numRows("SHOW TABLES LIKE '{$config["tablePrefix"]}logins'"))
		$this->query("CREATE TABLE {$config["tablePrefix"]}logins (
			ip int unsigned NOT NULL,
			loginTime int unsigned NOT NULL
		) ENGINE=MyISAM DEFAULT CHARSET=utf8");
	
	// Convert a few tables to InnoDB.
	$this->query("ALTER TABLE {$config["tablePrefix"]}status ENGINE=InnoDB");
	$this->query("ALTER TABLE {$config["tablePrefix"]}members ENGINE=InnoDB");
	$this->query("ALTER TABLE {$config["tablePrefix"]}tags ENGINE=InnoDB");

	$file = "service-worker.js";
	if (file_exists(PATH_ROOT."/$file")) @unlink(PATH_ROOT."/$file") or $this->warning("Your forum could not delete <code>/$file</code>. Please delete it manually.");
}

// 1.0.0 beta 2 -> 1.0.0 beta 3
function upgrade_100b3()
{
	global $config;
	
	// Change the default values of a few columns in the members table.
	$this->query("ALTER TABLE {$config["tablePrefix"]}members
		MODIFY COLUMN emailOnPrivateAdd tinyint(1) NOT NULL default '1',
		MODIFY COLUMN emailOnStar tinyint(1) NOT NULL default '1',
		MODIFY COLUMN language varchar(31) default ''");
	
	// Add the joinTime column to the members table.
	if (!$this->numRows("SHOW COLUMNS FROM {$config["tablePrefix"]}members LIKE 'joinTime'"))
		$this->query("ALTER TABLE {$config["tablePrefix"]}members ADD COLUMN joinTime int unsigned NOT NULL AFTER account");
	
	// Make the slug column in the conversations table default to NULL, and get rid of blank hyphen slugs.
	$this->query("ALTER TABLE {$config["tablePrefix"]}conversations MODIFY COLUMN slug varchar(63) default NULL");
	$this->query("UPDATE {$config["tablePrefix"]}conversations SET slug=NULL WHERE slug='-'");
		
	$file = "config/lastUpdateCheck.php";
	if (file_exists(PATH_INSTANCE . "/" . $file)) @unlink(PATH_INSTANCE . "/" . $file) or $this->warning("Your forum could not delete <code>/$file</code>. Please delete it manually.");
}

// 1.0.0 beta 1 -> 1.0.0 beta 2
function upgrade_100b2()
{
	global $config;

	// Make the cookieIP field in the members table an unsigned INT (rather than a signed one.)
	$this->query("ALTER TABLE {$config["tablePrefix"]}members MODIFY COLUMN cookieIP int unsigned default NULL");	
}

// 1.0.0 alpha 5 -> 1.0.0 beta 1
function upgrade_100b1()
{
	global $config;
	
	// Rewrite robots.txt (change forgotPassword to forgot-password).
	$this->writeFile(PATH_INSTANCE."/robots.txt", "User-agent: *
Disallow: /search/
Disallow: /online/
Disallow: /join/
Disallow: /forgot-password/
Disallow: /conversation/new/
Sitemap: {$config["baseURL"]}sitemap.php");
	
	// Add the markedAsRead field to the members table, used for the new 'Mark all conversations as read' feature.
	if (!$this->numRows("SHOW COLUMNS FROM {$config["tablePrefix"]}members LIKE 'markedAsRead'"))
		$this->query("ALTER TABLE {$config["tablePrefix"]}members ADD COLUMN markedAsRead int unsigned default NULL AFTER disableJSEffects");

	// Add the cookieIP field to the members table, used for extra security when logging in with cookies.
	if (!$this->numRows("SHOW COLUMNS FROM {$config["tablePrefix"]}members LIKE 'cookieIP'"))
		$this->query("ALTER TABLE {$config["tablePrefix"]}members ADD COLUMN cookieIP int default NULL AFTER resetPassword");	
		
	// Rename avatarExtension to avatarFormat in the members table.
	if ($this->numRows("SHOW COLUMNS FROM {$config["tablePrefix"]}members LIKE 'avatarExtension'"))
		$this->query("ALTER TABLE {$config["tablePrefix"]}members CHANGE COLUMN avatarExtension avatarFormat enum('jpg','png','gif') default NULL");
	
	// Add a unique constraint to email in the members table.
	if (!$this->numRows("SHOW INDEX FROM {$config["tablePrefix"]}members WHERE Key_name='members_email'"))
		$this->query("CREATE UNIQUE INDEX members_email ON {$config["tablePrefix"]}members (email)");
		
	// Fix NOT NULL bugs from 1.0.0a4 (oops!)
	$this->query("ALTER TABLE {$config["tablePrefix"]}conversations MODIFY lastPostMember int unsigned default NULL");
	$this->query("ALTER TABLE {$config["tablePrefix"]}posts MODIFY editMember int unsigned default NULL, MODIFY deleteMember int unsigned default NULL");
	
	// Create the searches table, used for search flood control.
	if (!$this->numRows("SHOW TABLES LIKE '{$config["tablePrefix"]}searches'"))
		$this->query("CREATE TABLE {$config["tablePrefix"]}searches (
			ip int unsigned NOT NULL,
			searchTime int unsigned NOT NULL
		) ENGINE=MyISAM DEFAULT CHARSET=utf8");
	
	// Add an index to the sticky column in the conversations table.
	if (!$this->numRows("SHOW INDEX FROM {$config["tablePrefix"]}conversations WHERE Key_name='conversations_sticky'"))		
		$this->query("CREATE INDEX conversations_sticky ON {$config["tablePrefix"]}conversations (sticky, lastPostTime)");
	if (!$this->numRows("SHOW INDEX FROM {$config["tablePrefix"]}conversations WHERE Key_name='conversations_startTime'"))		
		$this->query("CREATE INDEX conversations_startTime ON {$config["tablePrefix"]}conversations (startTime)");
		
	// Update posts with quote syntax changes.
	$this->query("UPDATE {$config["tablePrefix"]}posts SET content=REPLACE(content,'</cite>','</cite></p><p>')");
					
	// Delete init.php, classes.php, database.php, formatter.php, and functions.php from the root directory.
	$filesToDelete = array("init.php", "classes.php", "database.php", "functions.php");
	foreach ($filesToDelete as $file) {
		@unlink(PATH_ROOT."/$file") or $this->warning("eso could not delete <code>/$file</code>. Please delete it manually.");
	}
}

}

?>
