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
 * Paths: defines where the forum's code and data are kept.  They share
 * a folder unless the web server sets ESO_INSTANCE to the absolute path
 * of a data folder, which lets many forums share one copy of the code.
 */
if (!defined("PATH_ROOT")) define("PATH_ROOT", realpath(__DIR__ . "/.."));
if (!defined("PATH_INSTANCE")) {
	if (empty($_SERVER["ESO_INSTANCE"])) define("PATH_INSTANCE", PATH_ROOT);
	elseif (is_dir($_SERVER["ESO_INSTANCE"])) define("PATH_INSTANCE", realpath($_SERVER["ESO_INSTANCE"]));
	else {
		header("HTTP/1.1 500 Internal Server Error");
		exit("The folder set as ESO_INSTANCE doesn't exist.");
	}
}
define("INSTANCE_MODE", PATH_INSTANCE !== PATH_ROOT);

if (!defined("PATH_CONFIG")) define("PATH_CONFIG", PATH_INSTANCE."/config");
if (!defined("PATH_SESSIONS")) define("PATH_SESSIONS", PATH_INSTANCE."/sessions");
if (!defined("PATH_CACHE")) define("PATH_CACHE", PATH_INSTANCE."/cache");
if (!defined("PATH_UPLOADS")) define("PATH_UPLOADS", PATH_INSTANCE."/uploads");

if (!defined("PATH_CONTROLLERS")) define("PATH_CONTROLLERS", PATH_ROOT."/controllers");
if (!defined("PATH_LANGUAGES")) define("PATH_LANGUAGES", PATH_ROOT."/languages");
if (!defined("PATH_LIBRARY")) define("PATH_LIBRARY", PATH_ROOT."/lib");
if (!defined("PATH_PLUGINS")) define("PATH_PLUGINS", PATH_ROOT."/plugins");
if (!defined("PATH_SKINS")) define("PATH_SKINS", PATH_ROOT."/skins");
if (!defined("PATH_VIEWS")) define("PATH_VIEWS", PATH_ROOT."/views");

?>
