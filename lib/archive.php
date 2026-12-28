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
 * Archive class: reads and writes the .tar.gz files that forums are
 * exported to, a piece at a time so that it never needs much memory.
 * It also decides what's allowed to be in one, because a file that's
 * being imported could have been made by anybody.
 */
class Archive {

// The version of the file format. This needs to change if older versions of esoBB can't read the new files.
const FORMAT = 1;

// How much to read at once, and the longest that a row or a JSON file can be (in bytes).
const CHUNK = 262144;
const MAX_LENGTH = 67108864;

const DAMAGED = "It's damaged, or it isn't a file that esoBB exported.";
const INCOMPLETE = "It's incomplete.";

// Patterns for the parts of a table's description. A column is split into its type, character set, collation and the rest.
const TEXT = "'(?:[^'\\\\]|''|\\\\.)*+'";
const NOW = "(?:CURRENT_TIMESTAMP|current_timestamp)(?:\(\d?\))?";
const COLUMN = "/^((?:(?:tiny|small|medium|big)?int|decimal|float|double|(?:var)?(?:char|binary)|(?:tiny|medium|long)?(?:text|blob)|date|time|datetime|timestamp|year|enum|set|json)(?:\((?:\d+(?:,\d+)?|" . self::TEXT . "(?:," . self::TEXT . ")*)\))?(?: unsigned)?(?: zerofill)?)(?: CHARACTER SET (\w+))?(?: COLLATE (\w+))?((?: NOT NULL| NULL)?(?: DEFAULT (?:NULL|" . self::TEXT . "|-?\d+(?:\.\d+)?|" . self::NOW . "))?(?: ON UPDATE " . self::NOW . ")?(?: AUTO_INCREMENT)?(?: COMMENT " . self::TEXT . ")?)$/D";
const KEY = "/^(?:PRIMARY KEY|(?:UNIQUE |FULLTEXT )?KEY `\w+`) \(`\w+`(?:\(\d+\))?(?: DESC)?(?:,`\w+`(?:\(\d+\))?(?: DESC)?)*\)(?: USING (?:BTREE|HASH))?$/D";

// esoBB puts the values of these columns straight into queries and file names, so they can't be text.
const TABLES = array("conversations", "posts", "status", "members", "tags", "logins", "actions", "searches");
const NOT_TEXT = "/^(?:(?:conversation|post|member|login)Id|(?:start|lastPost|edit|delete)Member|(?:start|lastPost|lastAction|edit|join|first|last|login|search)?time|posts|account|color|avatar(?:Alignment|Format|Extension)|lastRead|lastSeen|markedAsRead)$/iD";

// Settings that belong to the server that a forum is on, and ones that belong to the forum itself (so aren't in a setup file).
const LOCAL_SETTINGS = array("mysqlHost", "mysqlUser", "mysqlPass", "mysqlDB", "tablePrefix", "baseURL", "connectionOptions", "resourceURL");
const FORUM_SETTINGS = array("forumTitle", "forumDescription", "rootAdmin", "cookieName", "cookieDomain", "characterEncoding", "storageEngine", "hashingMethod", "emailFrom", "sendEmail", "smtpAuth", "smtpHost", "smtpPort", "smtpUser", "smtpPass");
const IMAGES = array("forumLogo", "forumIcon", "shortcutIcon");
const SECRET = "/pass$|salt$|secret|token|api_?key/i";

// The names of settings, plugins, skins and language packs. They're used in file names.
const NAME = "/^[\w\\x80-\\xff][\w\\x80-\\xff .()-]*$/D";

// Files in the config folder that don't belong to a plugin.
const CONFIG_FILES = array("config", "versions", "lock", "plugins", "skin", "custom", "index", "lastUpdateCheck", "upgradeAttempts");

protected $handle;
protected $stream;
protected $name;
protected $buffer = "";
protected $offset = 0;
protected $left = 0;
protected $padding = 0;

function __construct($handle)
{
	if (!function_exists("deflate_init")) throw new Exception("PHP's zlib extension isn't enabled for the command line.");
	$this->handle = $handle;
}

// Start writing.
function create()
{
	$this->stream = deflate_init(ZLIB_ENCODING_GZIP);
}

// Add a file with the given contents.
function add($name, $contents)
{
	$this->addHeader($name, strlen($contents), time());
	$this->write($contents . $this->pad(strlen($contents)));
}

function addJSON($name, $data)
{
	$json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
	if ($json === false) throw new Exception("$name can't be made, because there's text in it that isn't UTF-8.");
	$this->add($name, "$json\n");
}

// Add a file from the disk. Returns false if it couldn't be read properly.
function addFile($name, $path)
{
	$file = is_file($path) ? @fopen($path, "rb") : false;
	$info = $file ? fstat($file) : false;
	if (!$info or $info["size"] > 077777777777) return false;

	$ok = true;
	$this->addHeader($name, $info["size"], $info["mtime"]);
	for ($left = $info["size"]; $left > 0; $left -= strlen($data)) {
		$data = $ok ? fread($file, min(self::CHUNK, $left)) : "";
		if ($data === false or $data === "") {
			$ok = false;
			$data = str_repeat("\0", min(self::CHUNK, $left));
		}
		$this->write($data);
	}
	fclose($file);
	$this->write($this->pad($info["size"]));
	return $ok;
}

// Finish writing, and return the size of the file.
function finish()
{
	$this->write(str_repeat("\0", 1024), ZLIB_FINISH);
	fflush($this->handle);
	$info = fstat($this->handle);
	return $info["size"];
}

// Write the header that goes before each file. A name that's too long for it goes in an extra entry first.
protected function addHeader($name, $size, $time, $type = "0")
{
	if (strlen($name) > 100) {
		$path = " path=$name\n";
		$length = strlen($path);
		while ($length != strlen($length . $path)) $length = strlen($length . $path);
		$this->addHeader("path", $length, $time, "x");
		$this->write($length . $path . $this->pad($length));
	}
	$header = pack("a100a8a8a8a12a12a8a1a100a6a2a32a32a8a8a155a12", substr($name, 0, 100), "0000600", "0000000", "0000000", sprintf("%011o", $size), sprintf("%011o", max(0, $time)), "        ", $type, "", "ustar", "00", "", "", "", "", "", "");
	$this->write(substr_replace($header, sprintf("%06o\0 ", $this->checksum($header)), 148, 8));
}

protected function checksum($header)
{
	return array_sum(unpack("C*", substr_replace($header, "        ", 148, 8)));
}

// Files are padded to a multiple of 512 bytes.
protected function pad($size)
{
	return str_repeat("\0", (512 - $size % 512) % 512);
}

protected function write($data, $flush = ZLIB_NO_FLUSH)
{
	$data = deflate_add($this->stream, $data, $flush);
	if ($data !== "" and @fwrite($this->handle, $data) !== strlen($data)) throw new Exception("The file couldn't be written. The disk might be full.");
}

// Start reading from the beginning.
function open()
{
	if (!@rewind($this->handle)) throw new Exception("It needs to be a file on this server, because it's read more than once.");
	$this->stream = inflate_init(ZLIB_ENCODING_GZIP);
	$this->buffer = "";
	$this->offset = $this->left = $this->padding = 0;
}

// Go to the next file. Returns its name, or false if there aren't any more.
function next()
{
	$name = null;
	while (true) {
		while ($this->left) $this->read();
		$this->take($this->padding);

		$header = $this->take(512);
		if (trim($header, "\0") === "") return $this->end();
		$size = $this->number(substr($header, 124, 12));
		if ($size === false or $this->number(substr($header, 148, 8)) !== $this->checksum($header)) throw new Exception(self::DAMAGED);
		$this->name = rtrim(substr($header, 0, 100), "\0");
		$this->left = $size;
		$this->padding = strlen($this->pad($size));

		// Other programs might have packed this, so understand the ways that they save long names, and skip folders.
		$type = $header[156];
		if ($type == "x") {
			if (preg_match("/^\d+ path=(.+)$/m", $this->contents(), $matches)) $name = $matches[1];
		}
		elseif ($type == "L") $name = rtrim($this->contents(), "\0");
		elseif ($type == "5") $name = null;
		elseif ($type == "0" or $type == "\0") {
			$prefix = rtrim(substr($header, 345, 155), "\0");
			if ($name === null) $name = ($prefix === "" ? "" : "$prefix/") . $this->name;
			return $this->name = preg_replace("/^(\.\/)+/", "", $name);
		}
		elseif ($type != "g") throw new Exception("It has a link in it, which isn't allowed: $this->name");
	}
}

// Read everything that's left, because the checksum is at the very end.
protected function end()
{
	do $this->offset = strlen($this->buffer);
	while ($this->fill(1));
	if (inflate_get_status($this->stream) != ZLIB_STREAM_END) throw new Exception(self::INCOMPLETE);
	return false;
}

// Get how much of the current file is left.
function size()
{
	return $this->left;
}

// Read the next piece of the current file. Returns "" at the end of it.
function read()
{
	$length = min(self::CHUNK, $this->left);
	$this->left -= $length;
	return $this->take($length);
}

// Read the whole of the current file.
function contents()
{
	if ($this->left > self::MAX_LENGTH) throw new Exception("$this->name is too big.");
	$contents = "";
	while ($this->left) $contents .= $this->read();
	return $contents;
}

function json()
{
	$data = json_decode($this->contents(), true);
	if (!is_array($data)) throw new Exception("$this->name can't be read.");
	return $data;
}

// Read the current file as rows from a table, one at a time.
function rows($columns)
{
	$line = "";
	while ($this->left) {
		$lines = explode("\n", $line . $this->read());
		$line = array_pop($lines);
		if (strlen($line) > self::MAX_LENGTH) throw new Exception("$this->name has a row in it that's too big.");
		foreach ($lines as $v) yield $this->decodeRow($v, $columns);
	}
	if ($line !== "") yield $this->decodeRow($line, $columns);
}

// Turn a row into a line of JSON. Anything that isn't UTF-8, like an IP address, is kept as base64.
static function encodeRow($row)
{
	$json = json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	if ($json === false) {
		foreach ($row as $k => $v) if ($v !== null and !preg_match("//u", $v)) $row[$k] = array("base64" => base64_encode($v));
		$json = json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	}
	return "$json\n";
}

protected function decodeRow($line, $columns)
{
	$row = json_decode($line, true, 3);
	$ok = is_array($row) && count($row) == $columns;
	foreach ($ok ? $row : array() as $k => $v) {
		if (is_array($v)) $row[$k] = $v = isset($v["base64"]) && is_string($v["base64"]) ? base64_decode($v["base64"], true) : false;
		if ($v !== null and !is_string($v)) $ok = false;
	}
	if (!$ok) throw new Exception("$this->name has a row in it that can't be read.");
	return array_values($row);
}

protected function take($length)
{
	if (!$this->fill($length)) throw new Exception(self::INCOMPLETE);
	$data = (string)substr($this->buffer, $this->offset, $length);
	$this->offset += $length;
	return $data;
}

// Decompress more of the file, until there are enough bytes to take. Returns false if the file ends first.
protected function fill($length)
{
	if (strlen($this->buffer) - $this->offset >= $length) return true;
	$this->buffer = (string)substr($this->buffer, $this->offset);
	$this->offset = 0;
	while (strlen($this->buffer) < $length) {
		$data = fread($this->handle, 16384);
		if ($data === false or $data === "") return false;
		$data = @inflate_add($this->stream, $data);
		if ($data === false) throw new Exception(self::DAMAGED);
		$this->buffer .= $data;
	}
	return true;
}

// Numbers in a header are in octal.
protected function number($text)
{
	$text = trim($text, "\0 ");
	return preg_match("/^[0-7]+$/D", $text) ? octdec($text) : false;
}

// List some names in a message, without letting it get too long.
static function listNames($names)
{
	$more = count($names) - 10;
	return implode(", ", array_slice($names, 0, 10)) . ($more > 0 ? " and $more more" : "");
}

// Can this file be in an export? Scripts and hidden files can't. Before 1.0.0e1, uploads were in other folders.
static function allowsFile($path, $old = false)
{
	if ($path === "robots.txt" or $path === "config/custom.php") return true;
	if (preg_match("/[\\x00-\\x1f\\\\]|(?:^|\/)(?:\.|\/|web\.config$|$)|\.(?:php\d*|phtml|phar|pht|phps|shtml|f?cgi|p[ly]|aspx?|jsp)\b/i", $path)) return false;
	return (bool)preg_match("/^(?:uploads\/." . ($old ? "|(?:avatars|config)\/[^\/]+\.(?i:" . Upgrader::UPLOADS . ")$" : "") . ")/D", $path);
}

// Can this setting be in an export? esoBB puts numbers straight into its queries, and these others into queries or file names.
static function allowsSetting($key, $value)
{
	global $defaultConfig;
	if (!preg_match(self::NAME, $key)) return false;
	if (is_numeric(@$defaultConfig[$key])) return is_string($value) ? $value === "" || is_numeric($value) : !is_array($value);
	if (in_array($key, array("characterEncoding", "storageEngine", "hashingMethod"), true)) return is_string($value) && preg_match("/^\w+$/D", $value);
	return $key !== "language" || (is_string($value) && preg_match(self::NAME, $value));
}

// Does this setting belong to one forum? If so, it can't be in a setup file.
static function isForumSetting($key)
{
	return in_array($key, self::FORUM_SETTINGS, true) || preg_match(self::SECRET, $key);
}

// Can this be the forum's logo or icon? The dashboard deletes the old file when it's changed, so it can't be just anything.
static function allowsImage($image, $files)
{
	if (empty($image)) return true;
	return is_string($image) && (isset($files[$image]) || preg_match("/^(?:https?:)?\/\/(?!.*\.\.)[^\\\\]+$/iD", $image));
}

// A table is made from its description, so everything in it has to match a pattern. Returns the first thing that doesn't.
static function findMistake($name, $table)
{
	if (!preg_match("/^\w{1,36}$/D", $name)) return "the name of the table";
	foreach (array("columns", "keys") as $part) if (!isset($table[$part]) or !is_array($table[$part])) return "its $part";
	if (!$table["columns"]) return "its columns";
	foreach ($table["columns"] as $column => $type) {
		if (!preg_match("/^\w+$/D", $column) or !is_string($type) or !preg_match(self::COLUMN, $type)) return "$column " . (is_string($type) ? $type : "");
		if (in_array($name, self::TABLES) and preg_match(self::NOT_TEXT, $column) and "$name.$column" != "status.memberId"
			and !preg_match("/^(?:(?:tiny|small|medium|big)?int|enum\('\w+'(?:,'\w+')*\))/", $type)) return "$column $type";
	}
	foreach ($table["keys"] as $key) if (!is_string($key) or !preg_match(self::KEY, $key)) return is_string($key) ? $key : "its keys";
	foreach (array("engine", "charset") as $k) if (!isset($table[$k]) or !is_string($table[$k]) or !preg_match("/^\w+$/D", $table[$k])) return "its $k";
	if (isset($table["collation"]) and (!is_string($table["collation"]) or !preg_match("/^\w+$/D", $table["collation"]))) return "its collation";
	foreach (array("nextId", "rows") as $k) if (isset($table[$k]) and !is_int($table[$k])) return "its $k";
	return false;
}

}

?>
