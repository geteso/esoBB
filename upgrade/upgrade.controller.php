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
 * Upgrade controller: lets the root administrator sign in and upgrade
 * the forum.  The Upgrader class does the work.
 */
class Upgrade {

var $eso;
var $upgrader;

function init()
{
	// If an upgrade has just been run, show how it went.
	if (isset($_SESSION["upgradeResult"])) {
		$result = $_SESSION["upgradeResult"];
		unset($_SESSION["upgradeResult"]);
		if ($result["ok"]) $this->success($result);
		else $this->error($result["error"], $result["failedQuery"]);
	}

	// If we don't need to upgrade, home we go!
	if (!upgradePending()) redirect("");

	// Signing in lasts for an hour.
	if (time() - (int)@$_SESSION["upgradeSignedIn"] > 3600) $this->signIn();

	if (!$lock = lockForum()) $this->running();
	fclose($lock);

	$this->upgrader = new Upgrader();
	try {
		$pending = $this->upgrader->pending();
	} catch (Throwable $e) {
		$this->error($e->getMessage(), $this->upgrader->failedQuery);
	}
	if (!$pending["ok"]) $this->mismatch($pending);
	if (isset($_POST["start"]) and @$_POST["token"] === $_SESSION["token"]) $this->start();
	$this->confirm($pending);
}

// Run the upgrade, and then reload the page to show how it went.
function start()
{
	global $config;

	// Keep going even if the browser gives up on waiting.
	ignore_user_abort(true);
	session_write_close();
	$result = $this->upgrader->run();

	session_name("{$config["cookieName"]}_Session");
	startSession();
	if (!$result["running"]) $_SESSION["upgradeResult"] = $result;
	if ($result["ok"]) unset($_SESSION["upgradeSignedIn"]);
	$this->reload();
}

function reload()
{
	global $config;
	header("Location: {$config["baseURL"]}upgrade/index.php");
	exit;
}

// Ask for the root administrator's password. As far as anyone else is concerned, this is the "upgrade in progress" page.
function signIn()
{
	$error = "";
	if (is_string(@$_POST["password"])) {
		if (@$_POST["token"] !== $_SESSION["token"]) $error = "Your session has expired. Enter your password again.";
		elseif (!is_writable(PATH_CONFIG)) $error = "Your password can't be checked, because the <code>config</code> folder isn't writeable. Try <code>chmod</code>ing it to <code>777</code>.";
		elseif (!$this->allowAttempt()) $error = "Woah, slow down! There have been too many incorrect passwords. Wait about 15 minutes and try again.";
		elseif ($this->checkPassword($_POST["password"])) {
			@unlink(PATH_CONFIG."/upgradeAttempts.php");
			regenerateToken();
			$_SESSION["upgradeSignedIn"] = time();
			$this->reload();
		}
		else $error = "That's not the right password.";
	}

	$this->eso->upgradeInProgress("<fieldset id='signin'><legend><a href='#' onclick='Settings.toggleFieldset(\"signin\");getById(\"password\").focus();return false'>Administrator sign-in</a></legend>
<div id='signinForm'>
<p>Enter the root administrator's password to finish the upgrade.</p>
<input type='hidden' name='token' value='{$_SESSION["token"]}'/>
<ul class='form'>
<li><label for='password'>Password</label> <input type='password' id='password' name='password' class='text' autocomplete='current-password'/>" . ($error ? " <div class='msg warning'>$error</div>" : "") . "</li>
<li><label></label> <input type='submit' class='button' value='Continue &#155;'/></li>
</ul>
</div>
</fieldset>
<script type='text/javascript'>
// <![CDATA[
if (" . ($error ? "true" : "false") . " || window.location.hash == \"#signin\") getById(\"password\").focus();
else Settings.hideFieldset(\"signin\");
// ]]>
</script>");
}

// Forums from before 1.0.0d1 keep the salt in config.php, and passwords are MD5 hashes until their owners next log in.
function checkPassword($password)
{
	global $config;
	$member = $this->eso->db->fetchAssocPrepared("SELECT * FROM {$config["tablePrefix"]}members WHERE memberId=?", "i", $config["rootAdmin"]);
	if (!$member) return false;
	$salt = isset($member["salt"]) ? $member["salt"] : @$config["salt"];
	return verifyPassword($password, $member["password"], $salt, array("hashingMethod" => strlen($member["password"]) == 32 ? "md5" : "bcrypt"));
}

// Allow each address 5 attempts at the password every 15 minutes. They're counted in a file, because the database
// might not have a table for them yet.
function allowAttempt()
{
	$header = "<?php exit; ?>\n";
	if (!$handle = @fopen(PATH_CONFIG."/upgradeAttempts.php", "c+")) return false;
	flock($handle, LOCK_EX);
	$addresses = (array)json_decode(substr(stream_get_contents($handle), strlen($header)), true);
	foreach ($addresses as $address => $times) {
		$addresses[$address] = array_filter($times, function($time) {return $time > time() - 900;});
		if (!$addresses[$address]) unset($addresses[$address]);
	}

	$address = hash("sha256", $_SERVER["REMOTE_ADDR"]);
	$allowed = !isset($addresses[$address]) || count($addresses[$address]) < 5;
	if ($allowed) $addresses[$address][] = time();
	ftruncate($handle, 0);
	rewind($handle);
	fwrite($handle, $header . json_encode($addresses));
	fclose($handle);
	return $allowed;
}

function confirm($pending)
{
	global $versions, $language;
	$new = "<strong>" . ESO_VERSION . "</strong>";
	$old = "<strong>" . sanitizeHTML($pending["from"]) . "</strong>";
	if ($versions["eso"] == ESO_VERSION) $lead = "Your forum's files have been updated to esoBB $new. Your database is marked as " . ESO_VERSION . " too, but it's still set up for $old: the old upgrader probably ran before all of the new files had finished uploading. Upgrading will finish the job.";
	else $lead = "Your forum's files have been updated to esoBB $new, but its database is still set up for $old. Upgrading will bring the database up to date.";

	$this->page(1, "Ready to upgrade", "<p class='lead'>$lead</p>
<p class='msg info'><strong>Back up your database and files before you start.</strong> The changes can't be undone if something goes wrong.</p>
<ul>
<li>Visitors will see a \"back in a few minutes\" page until the upgrade is finished.</li>
<li>Upgrading usually takes a few seconds, but it can take several minutes on a big forum. Keep this page open until it's finished.</li>
</ul>
<input type='hidden' name='token' value='{$_SESSION["token"]}'/>
<input type='hidden' name='start' value='1'/>
<p><input type='submit' class='button' id='start' value='Start upgrade &#155;'/><span id='upgrading' style='display:none'>This can take a few minutes. Keep this page open.</span></p>
<script type='text/javascript'>
// <![CDATA[
getById(\"start\").form.onsubmit = function() {
	var button = getById(\"start\"), steps = document.querySelectorAll(\".progress .step\");
	button.disabled = true;
	button.className = \"button disabled\";
	button.value = " . json(isset($language["Upgrading"]) ? $language["Upgrading"] : "Upgrading...") . ";
	getById(\"upgrading\").style.display = \"\";
	steps[0].className = \"step\";
	steps[1].className = \"step active\";
};
// ]]>
</script>", "", "upgrade/index.php");
}

function running()
{
	$this->page(2, "Hold on, an upgrade is already running", "<p class='lead'>Another upgrade of this forum started a moment ago and hasn't finished yet, maybe in another browser window. There's no need to start it again.</p>
<p>This page will check again in 10 seconds.</p>
<p><input type='button' class='button' value='Check now' onclick='window.location.reload()'/></p>", "<meta http-equiv='refresh' content='10'/>");
}

function success($result)
{
	global $config;
	$warnings = "";
	if ($result["warnings"]) $warnings = "<div class='msg info'><strong>There's something left for you to do:</strong>
<ul><li>" . implode("</li><li>", $result["warnings"]) . "</li></ul></div>";
	$queries = "";
	foreach ($result["queries"] as $query) $queries .= sanitizeHTML($query) . ";<br/><br/>";

	$this->page(3, "You're good to go!", "<p class='lead'>Your forum has been upgraded to esoBB " . ESO_VERSION . ", and it should be ready to go.</p>
$warnings
" . $this->toggle("advanced", "Show advanced information", "<strong>Queries run</strong>\n<pre>$queries</pre>") . "
<p style='text-align:center'><input type='button' class='button' value='Take me to my forum!' onclick='window.location.href=\"{$config["baseURL"]}\"'/></p>");
}

function mismatch($pending)
{
	$this->page(1, "Uh oh, something's not right!", "<p>The following problem was found with your forum's files. It must be resolved before you can continue the upgrade.</p>
<ul>
<li>Your database is set up for esoBB <strong>" . sanitizeHTML($pending["from"]) . "</strong>, but the upgrader doesn't know how to bring it to <strong>" . ESO_VERSION . "</strong>, the version of your forum's files. This usually means that the new release hasn't finished uploading. Upload all of the files from the esoBB " . ESO_VERSION . " download.</li>
</ul>
<p>If you run into any other problems or just want some help with the upgrade, feel free to join the <a href='https://forum.geteso.org' class='external' target='_blank'>esoBB support forum</a> where a bunch of friendly people will be happy to help you out.</p>
<p><input type='button' class='button' value='Try again' onclick='window.location.reload()'/></p>");
}

function error($error, $query)
{
	header("HTTP/1.1 500 Internal Server Error");
	$this->page(2, "Uh oh! It's a fatal error...", "<p class='msg warning'>The upgrader encountered an error.</p>
<p>The esoBB upgrader has encountered a nasty error which is making it impossible to upgrade your forum. But don't feel down, <strong>here are a few things you can try</strong>:</p>
<ul>
<li><strong>Try again.</strong> Everyone makes mistakes: maybe the computer made one this time. Any steps that already finished won't be run again.</li>
<li><strong>Get help.</strong> Go on the <a href='https://forum.geteso.org' class='external' target='_blank'>esoBB support forum</a> to see if anyone else is having the same problem as you are. If not, start a new conversation about it, including the error details below.</li>
</ul>
" . $this->toggle("error", "Show error information", sanitizeHTML($error) . ($query ? "\n<pre>" . sanitizeHTML($query) . "</pre>" : "")) . "
<p><input type='button' class='button' value='Try again' onclick='window.location.reload()'/></p>");
}

// A link that shows and hides some content.
function toggle($id, $label, $content)
{
	return "<a href='#' onclick='toggle(getById(\"$id\"), {animation: \"verticalSlide\"});return false'>$label</a>
<hr class='aboveToggle'/>
<div id='$id'>
$content
</div>
<script type='text/javascript'>hide(getById(\"$id\"));</script>";
}

// Display a page, with one of the three progress steps highlighted.
function page($messageStep, $messageTitle, $messageBody, $head = "", $messageForm = false)
{
	global $config, $language;
	$messageHead = "<meta name='robots' content='noindex'/>
<script type='text/javascript' src='js/eso.js'></script>
$head";
	$messageLogo = true;
	$messageIcon = $this->eso->skin->getForumIcon();
	$messageNote = "<span class='version'>esoBB version " . ESO_VERSION . "</span>";
	include "views/message.php";
	exit;
}

}

?>
