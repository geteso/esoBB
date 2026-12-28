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
define("IN_ESO", 1);

/**
 * Manifest: generates a web app manifest and outputs site.webmanifest.
 */

// Include our config files.
require "lib/paths.php";
require PATH_ROOT."/config.default.php";
@include PATH_CONFIG."/config.php";
@include PATH_CONFIG."/skin.php";
if (!isset($config)) exit;
// Combine config.default.php and config/config.php into $config.  The latter will override the former.
$config = array_merge($defaultConfig, $config);

require PATH_LIBRARY."/functions.php";
require PATH_LIBRARY."/classes.php";

if (!$config["forumIcon"]) $icon = "skins/{$config["skin"]}/icon.png";
else $icon = "{$config["forumIcon"]}";

// If site.webmanifest is recent then we'll just use the cached version.
// Otherwise, we'll regenerate the manifest.
$manifestFile = PATH_INSTANCE."/site.webmanifest";
if (!file_exists($manifestFile) or filemtime($manifestFile) < time() - $config["manifestCacheTime"] - 200) {
		writeFile($manifestFile,
		"{
		\"name\": \"{$config["forumTitle"]}\",
		\"description\": \"{$config["forumDescription"]}\",
		\"icons\": [
		{
				\"src\": \"{$config["baseURL"]}" . $icon . "\",
				\"sizes\": \"256x256\"
		}
		],
		\"start_url\": \"{$config["baseURL"]}\",
		\"display\": \"{$config["manifestDisplay"]}\"
}");
}

header("Content-type: application/manifest+json");
$handle = fopen($manifestFile, "r");
echo fread($handle, filesize($manifestFile));
fclose($handle);

?>
