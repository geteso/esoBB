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
define("UPGRADER", 1);

/**
 * Upgrader: brings the forum's database up to date with the version of
 * the code in config.default.php.  Sets up the Upgrade controller.
 */

// No timeout.
@set_time_limit(0);

// Basic page initialization, without any plugins.
chdir("..");
require "lib/init.php";
startSession();

require PATH_LIBRARY."/upgrade.php";
require "upgrade/upgrade.controller.php";

// Set up the upgrade controller.
$upgrade = new Upgrade();
$upgrade->eso =& $eso;
$upgrade->init();

?>
