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

/**
 * GIF avatar loader: displays an unresized gif with secure headers.
 */
define("IN_ESO", 1);
require "../lib/paths.php";

if (!$memberId = (int)@$_GET["id"]) exit;
$filename = "$memberId.gif";
$file = PATH_INSTANCE."/avatars/$filename";
if (!file_exists($file)) exit;
header("Content-Type: image/gif");
header("Content-Description: File Transfer");
header("Content-Disposition: attachment; filename=\"$filename\""); // The filename.
header("Content-Transfer-Encoding: binary");
header("Expires: 0");
header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
header("Pragma: public");
header("Content-Length: " . filesize($file));
set_time_limit(0);
ob_clean();
flush();
readfile($file);
exit;

?>
