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
 * Sitemap: generates the sitemap files and outputs the sitemap index, or
 * one of the sitemaps that it lists (sitemap.php?part=general|1|2...)
 */

// Include our config files.
require "lib/paths.php";
require PATH_ROOT."/config.default.php";
@include PATH_CONFIG."/config.php";
if (!isset($config)) exit;
// Combine config.default.php and config/config.php into $config.  The latter will override the former.
$config = array_merge($defaultConfig, $config);

// Compare the hardcoded software version (ESO_VERSION) to the installed one ($versions["eso"]).
// If they're out-of-date, stop page execution.
require PATH_CONFIG."/versions.php";
// if ($versions["eso"] != ESO_VERSION) exit;

require PATH_LIBRARY."/functions.php";

// If sitemap.xml is recent then we'll just use the cached version.
// Otherwise, we'll regenerate all the sitemap files.
$sitemapFile = PATH_CACHE."/sitemap.xml";
define("ZLIB", extension_loaded("zlib") ? ".gz" : null);
if (!file_exists($sitemapFile) or filemtime($sitemapFile) < time() - $config["sitemapCacheTime"] - 200) {

	// If there are lots of conversations, this might take a while.
	set_time_limit(0);
	prepareFolder(PATH_CACHE, true);

	// Connect to the database.
	$db = @mysqli_connect($config["mysqlHost"], $config["mysqlUser"], $config["mysqlPass"], $config["mysqlDB"]);
	mysqli_set_charset($db, $config["characterEncoding"]);

	writeFile(PATH_CACHE."/sitemap.general.xml", "<?xml version='1.0' encoding='UTF-8'?><urlset xmlns='http://www.sitemaps.org/schemas/sitemap/0.9'><url><loc>{$config["baseURL"]}</loc><changefreq>hourly</changefreq><priority>1.0</priority></url></urlset>");

	// Initiate the counter and some settings.
	$i = 1;
	define("URLS_PER_SITEMAP", 40000); // 40,000 almost definitely will not exceed the 10MB sitemap limit.

	// Generate conversation sitemap files until we run out of conversations.
	while (true) {

		// Set the filename with the counter.
		$filename = PATH_CACHE."/sitemap.conversations.$i.xml" . ZLIB;

		// Get the next batch of public conversations from the database.
		$r = mysqli_query($db, "SELECT conversationId, slug, posts / ((UNIX_TIMESTAMP() - startTime) / 86400) AS postsPerDay, IF(lastActionTime, lastActionTime, startTime) AS lastUpdated, posts FROM {$config["tablePrefix"]}conversations WHERE !private LIMIT " . (($i - 1) * URLS_PER_SITEMAP) . "," . URLS_PER_SITEMAP);

		// If there are no conversations left, break from the loop.
		if (!mysqli_num_rows($r)) break;

		// Otherwise let's make the sitemap file.
		else {
			$urlset = "<?xml version='1.0' encoding='UTF-8'?><urlset xmlns='http://www.sitemaps.org/schemas/sitemap/0.9'>";

			// Create a <url> tag for each conversation in the result set.
			while (list($conversationId, $slug, $postsPerDay, $lastUpdated, $posts) = mysqli_fetch_row($r)) {
				
				$urlset .= "<url><loc>{$config["baseURL"]}" . makeLink($conversationId, $slug) . "</loc><lastmod>" . gmdate("Y-m-d\TH:i:s+00:00", $lastUpdated) . "</lastmod><changefreq>";
				
				// How often should we tell them to check for updates?
				if ($postsPerDay < 0.006) $urlset .= "yearly";
				elseif ($postsPerDay < 0.07) $urlset .= "monthly";
				elseif ($postsPerDay < 0.3) $urlset .= "weekly";
				elseif ($postsPerDay < 3) $urlset .= "daily";
				else $urlset .= "hourly";
				$urlset .= "</changefreq>";
				
				// Estimate the conversation's importance based upon the number of posts.
				if ($posts < 50) ; // Default priority is 0.5, so specifying it is redundant.
				elseif ($posts < 100) $urlset .= "<priority>0.6</priority>";
				elseif ($posts < 500) $urlset .= "<priority>0.7</priority>";
				elseif ($posts < 1000) $urlset .= "<priority>0.8</priority>";
				else $urlset .= "<priority>0.9</priority>";
				$urlset .= "</url>";
				
			}

			// [Encode, and] write out the file.
			$urlset .= "</urlset>";
			if (ZLIB) $urlset = gzencode($urlset, 9);
			writeFile($filename, $urlset);

			// And increment the counter for the next cycle.
			$i++;
		}
	}

	// Delete any files left over from when there were more public conversations.
	for ($j = $i; file_exists(PATH_CACHE."/sitemap.conversations.$j.xml" . ZLIB); $j++) @unlink(PATH_CACHE."/sitemap.conversations.$j.xml" . ZLIB);

	// Now we're gonna generate the sitemap index.
	$sitemap = "<?xml version='1.0' encoding='UTF-8'?><sitemapindex xmlns='http://www.sitemaps.org/schemas/sitemap/0.9'><sitemap><loc>{$config["baseURL"]}sitemap.php?part=general</loc></sitemap>";
	// For each conversation sitemap that we wrote, up until we break'd, add a <sitemap> entry to the index.
	for ($j = 1; $j < $i; $j++) $sitemap .= "<sitemap><loc>{$config["baseURL"]}sitemap.php?part=$j</loc><lastmod>" . gmdate("Y-m-d\TH:i:s+00:00") . "</lastmod></sitemap>";
	$sitemap .= "</sitemapindex>";
	
	// And write out.
	writeFile($sitemapFile, $sitemap);
}

// Whether we generated new sitemaps or are using a cached version, let's serve the one that was asked for as xml.
if (!isset($_GET["part"])) $file = $sitemapFile;
elseif ($_GET["part"] === "general") $file = PATH_CACHE."/sitemap.general.xml";
else $file = PATH_CACHE."/sitemap.conversations." . (int)$_GET["part"] . ".xml" . ZLIB;
if (!file_exists($file)) {
	header("HTTP/1.1 404 Not Found");
	exit;
}
header("Content-type: text/xml");
if (ZLIB) readgzfile($file);
else readfile($file);

?>
