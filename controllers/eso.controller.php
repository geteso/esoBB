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
 * eso controller: handles global actions such as logging in/out,
 * preparing the bar, and collecting messages.
 */
class eso extends Controller {

var $db;
var $user;
var $action;
var $allowedActions = array("admin", "conversation", "forgot-password", "join", "online", "post", "profile", "search", "settings");
var $controller;
var $view = "wrapper.php";
var $language;
var $skin;
var $head = "";
var $scripts = array();
var $jsLanguage = array();
var $jsVars = array();
var $styleSheets = array();
var $footer = array();
var $labels = array(
	"sticky" => "IF(sticky=1,1,0)",
	"private" => "IF(private=1,1,0)",
	"locked" => "IF(locked=1,1,0)",
	"draft" => "IF(s.draft IS NOT NULL,1,0)"
);
var $memberGroups = array("Administrator", "Moderator", "Member", "Suspended");
var $bar = array("left" => array(), "right" => array());
var $plugins = array();
var $uploader;

// Class constructor: connect to the database and perform other initializations.
function __construct()
{	
	global $config;

	// Connect to the database by setting up the database class.
	$this->db = new Database($config["mysqlHost"], $config["mysqlUser"], $config["mysqlPass"], $config["mysqlDB"]);
	$this->db->eso =& $this;
	if ($this->db->connectError())
		$this->fatalError($config["verboseFatalErrors"] ? $this->db->connectError() : "", "mysql");
	
	// Clear messages in the SESSION messages variable.
	if (!isset($_SESSION["messages"]) or !is_array($_SESSION["messages"])) $_SESSION["messages"] = array();
	
	// Create an instance of the Formatter class.
	$this->formatter = new Formatter();
	
	// Create an instance of the Uploader class.
	$this->uploader = new Uploader();
}

// Initialize: set up the user and initialize the bar and other components of the page.
function init()
{
	global $language, $config, $wipedLoginId;

	$sessionEnded = false;

	// Log out if necessary.
	if (@$_GET["q1"] == "logout") {
		if ((isset($_SESSION["user"]) or $this->getLoginCookie()) and $this->validateToken(@$_GET["token"])) $this->logout();
		redirect("");
	}
	elseif (isset($_SESSION["user"])) {
		$loginId = (int)@$_SESSION["loginId"];
		$memberId = (int)$_SESSION["user"]["memberId"];
		$login = $this->db->fetchAssocPrepared("SELECT l.cookie, l.lastTime, m.account FROM {$config["tablePrefix"]}logins l INNER JOIN {$config["tablePrefix"]}members m ON (m.memberId=l.memberId) WHERE l.loginId=? AND l.memberId=?", "ii", $loginId, $memberId);
		if (!$login or $this->loginExpired($login)) {
			if ($login) $this->db->queryPrepared("DELETE FROM {$config["tablePrefix"]}logins WHERE loginId=?", "i", $loginId);
			$this->endSession();
			$sessionEnded = true;
		}
		else {
			$_SESSION["user"]["account"] = $login["account"];
			if (time() - $login["lastTime"] >= 60) {
				$this->db->queryPrepared("UPDATE {$config["tablePrefix"]}logins SET lastTime=UNIX_TIMESTAMP(), ip=?, userAgent=? WHERE loginId=?", "ssi", loginIp(), loginUserAgent(), $loginId);
				// A remembered login lasts for cookieExpire after it was last used, so keep its cookie going that long too.
				if ($login["cookie"] !== null and $cookie = $this->getLoginCookie()) setSecureCookie($config["cookieName"], $cookie, time() + $config["cookieExpire"], $config);
			}
		}
	}
	
	// Attempt to log in, and user assign data to the user array.
	$loginNameInput = isset($_POST["login"]["name"]) && is_scalar($_POST["login"]["name"]) ? (string)$_POST["login"]["name"] : null;
	$loginPasswordInput = isset($_POST["login"]["password"]) && is_scalar($_POST["login"]["password"]) ? (string)$_POST["login"]["password"] : null;
	if ($this->login($loginNameInput, $loginPasswordInput)) {
		$this->user = $_SESSION["user"];
		$this->updateUserRoleFlags();
		$this->user["color"] = min($this->user["color"], $this->skin->numberOfColors);
	}

	if ($wipedLoginId and (int)@$_SESSION["loginId"] != $wipedLoginId) {
		$this->db->queryPrepared("DELETE FROM {$config["tablePrefix"]}logins WHERE loginId=?", "i", $wipedLoginId);
		$sessionEnded = true;
	}

	// If this session has been logged out and hasn't just been logged in again (with a 'remember me' cookie), say so.
	if ($sessionEnded and !$this->user and !defined("AJAX_REQUEST")) $this->message("sessionEnded");
	if ($this->user and isset($_POST["rememberLogin"]) and !defined("AJAX_REQUEST") and $this->validateToken(@$_POST["token"])) {
		$this->answerRememberLogin(isset($_POST["rememberLogin"]["yes"]), !empty($_POST["rememberLogin"]["always"]));
		refresh();
	}
	if ($this->user and $this->rememberLoginPending() and (!defined("AJAX_REQUEST") or $loginNameInput !== null)) $this->askToRememberLogin();

	// Set the default avatarAlignment for logged out users.
	if (!isset($_SESSION["avatarAlignment"])) $_SESSION["avatarAlignment"] = $config["avatarAlignment"];
	
	// Star a conversation if necessary.
	if (isset($_GET["star"]) and $this->validateToken(@$_GET["token"])) $this->star($_GET["star"]);
	
	// If uploads/custom.css contains something, add it to be included in the page.
	if (@filesize(PATH_UPLOADS."/custom.css") > 0) $this->addCSS("uploads/custom.css");

	// Only do the following for non-ajax requests.
	if (!defined("AJAX_REQUEST")) {

		// If the user IS NOT logged in, add the login form and 'Join us' link to the bar.
		if (!$this->user) {
			$this->addToBar("left", "<form action='" . curLink() . "' method='post' id='login' class='vr'><div>
 <input id='loginName' name='login[name]' type='text' class='text' autocomplete='username' placeholder='" . (!empty($loginNameInput) ? $loginNameInput : $language["Username"]) . "'/>
 <input id='loginPassword' name='login[password]' type='password' class='text' autocomplete='current-password' placeholder='{$language["Password"]}'/>
 " . $this->skin->button(array("value" => $language["Log in"], "class" => "buttonSmall")) . "
 </div></form>", 100);
 			if (!empty($config["registrationOpen"])) $this->addToBar("left", "<a href='" . makeLink("join") . "' id='joinLink'><span class='button buttonSmall'><input type='submit' value='{$language["Join us"]}'></span></a>", 200);
 			if (!empty($config["sendEmail"])) $this->addToBar("left", "<a href='" . makeLink("forgot-password") . "' id='forgotPassword'><span class='button buttonSmall'><input type='submit' value='{$language["Forgot password"]}'></span></a>", 300);
		}
		
		// If the user IS logged in, we want to display their name and appropriate links.
		else {
						$this->addToBar("left", "<strong id='user'><a href='" . makeLink("profile") . "'>{$this->user["name"]}</a>:</strong>", 100);
						$this->addToBar("left", "<a href='{$config["baseURL"]}'><span class='button buttonSmall'><input type='submit' value='{$language["Home"]}'></span></a>", 200);
						$this->addToBar("left", "<a href='" . makeLink("profile") . "' id='profile'><span class='button buttonSmall'><input type='submit' value='{$language["My profile"]}'></span></a>", 300);
						$this->addToBar("left", "<a href='" . makeLink("settings") . "'><span class='button buttonSmall'><input type='submit' value='{$language["My settings"]}'></span></a>", 400);
						$this->addToBar("left", "<a href='" . makeLink("conversation", "new") . "' id='startConversation'><span class='button buttonSmall'><input type='submit' value='{$language["Start a conversation"]}'></span></a>", 500);
						$this->addToBar("left", "<a href='" . makeLink("logout", "?token={$_SESSION["token"]}") . "' id='logout' class='vl'><span class='button buttonSmall'><input type='submit' value='{$language["Log out"]}'></span></a>", 1100);
						if ($this->user["moderator"]) $this->addToBar("left", "<a href='" . makeLink("admin") . "'><span class='button buttonSmall'><input type='submit' value='{$language["Dashboard"]}'></span></a>", 700);
		}

		// Add "Forgot password" link to the footer,
		if (!$this->eso->user && !empty($config["sendEmail"])) $this->eso->addToFooter("<a href='" . makeLink("forgot-password") . "' id='forgotPassword'><span class='button buttonSmall'><input type='submit' value='{$language["Forgot your password"]}'></span></a>", 100);

		// Set up some default JavaScript files and language definitions.
		$this->addScript("js/eso.js", -1);
		$this->addLanguageToJS("ajaxRequestPending", "ajaxDisconnected", "confirmExternalLink", "Copied");
		
	}
	
	$this->callHook("init");
}

// Run AJAX actions.
function ajax()
{
	global $config;
	
	if ($return = $this->callHook("ajax", null, true)) return $return;
	
	switch (@$_POST["action"]) {
		
		// Star/unstar a conversation.
		case "star":
			if (!$this->validateToken(@$_POST["token"])) return;
			$this->star((int)$_POST["conversationId"]);
			break;

		// Answer the question of whether to stay logged in on this device.
		case "rememberLogin":
			if (!$this->validateToken(@$_POST["token"])) return;
			$this->answerRememberLogin(!empty($_POST["remember"]), !empty($_POST["always"]));

	}
}

// Attempt to login with argument data ($name and $password), with a cookie, or with a password hash ($hash).
// If $persist is false, the user is only logged in for this request: they aren't stored in the session, no cookies are
// set, the login isn't recorded in the logins table, and the page isn't refreshed.  (Used for HTTP authentication.)
function login($name = false, $password = false, $hash = false, $persist = true)
{
	global $config;
	
	// Are we already logged in?
	if (isset($_SESSION["user"])) return true;

	// If this is an attempt to log in with a name and password (rather than a cookie or a hash), look up the account
	// they're trying to log in to, and make sure there haven't been too many failed attempts lately.
	$attempt = ($name or $password) && $hash === false;
	$row = ($attempt and $name) ? $this->db->fetchAssocPrepared("SELECT memberId, salt, password FROM {$config["tablePrefix"]}members WHERE name=?", "s", $name) : false;
	$attemptMemberId = $row ? (int)$row["memberId"] : 0;
	if ($attempt and !$this->loginAllowed($attemptMemberId)) return false;

	// If a raw password was passed, convert it into a hash.
	if ($name and $password) {
		if ($row) {
			$salt = $row["salt"];
			$dbPassword = $row["password"];
			if (verifyPassword($password, $dbPassword, $salt, $config)) {
				$hash = $dbPassword;
			} else {
				$hash = hashPassword($password, $salt, $config);
			}
		}
	}
	
	// Otherwise attempt to get the member ID and password hash from a cookie.
	$memberId = false;
	$cookieLogin = false;
	if ($hash === false and isset($_COOKIE[$config["cookieName"]])) {
		$cookie = $this->getLoginCookie();
		$login = $cookie ? $this->db->fetchAssocPrepared("SELECT loginId, memberId, cookie, lastTime FROM {$config["tablePrefix"]}logins WHERE cookie=?", "s", hashLoginCookie($cookie)) : false;
		if ($login and !$this->loginExpired($login)) {
			$cookieLogin = (int)$login["loginId"];
			$memberId = $login["memberId"];
			$hash = $this->db->fetchOne("SELECT password FROM {$config["tablePrefix"]}members WHERE memberId=?", "i", $memberId);
		}
		else {
			if ($login) $this->db->queryPrepared("DELETE FROM {$config["tablePrefix"]}logins WHERE loginId=?", "i", (int)$login["loginId"]);
			$this->deleteLoginCookie();
		}
	}
	
	// If we successfully have a name or member ID, and a hash, then we attempt to login.
	if (($name or ($memberId = (int)$memberId)) and $hash !== false) {

		// Call hook with components for compatibility (though we're using prepared statements now)
		$components = array(
			"select" => array("*"),
			"from" => array("{$config["tablePrefix"]}members"),
			"where" => array($name ? "name=?" : "memberId=?", "password=?")
		);
		$this->callHook("beforeLogin", array(&$components));
		
		// Run the query and get the data if there is a matching user.
		// Use prepared statement for login query
		if ($name) {
			$data = $this->db->fetchAssocPrepared("SELECT * FROM {$config["tablePrefix"]}members WHERE name=? AND password=?", "ss", $name, $hash);
		} else {
			$data = $this->db->fetchAssocPrepared("SELECT * FROM {$config["tablePrefix"]}members WHERE memberId=? AND password=?", "is", $memberId, $hash);
		}
		
		if ($data) {

			$this->callHook("afterLogin", array(&$data));

			// If a raw password was passed, check if it is an md5 hash (only if we are using bcrypt) and update it.
			if ($password and $config["hashingMethod"] == "bcrypt" and !password_verify($hash, $data["password"]) and $hash == md5($data["salt"] . $password)) {
				// Generate cryptographically secure random string for resetPassword
				$rand = bin2hex(random_bytes(16));
				$newHash = hashPassword($password, null, $config);
				$memberId = (int)$data["memberId"];
				$this->db->queryPrepared("UPDATE {$config["tablePrefix"]}members SET resetPassword=?, password=? WHERE memberId=?", "ssi", $rand, $newHash, $memberId);
				$this->message("passwordUpgraded", false);
			}

			if ($data["account"] == "Unvalidated") {
				// If sendEmail is enabled and we're requiring email verification to login, show a message with a link to resend a verification email.
				if (!empty($config["sendEmail"]) and !empty($config["requireEmailApproval"]) and !$data["emailVerified"]) {
					$this->message("accountNotYetVerified", false, makeLink("join", "sendVerification", $data["memberId"]));
					return false;
				// If we're manually approving accounts, show a message that says to wait for approval.
				// Even if this forum doesn't require verification, accounts that were made before that change will need approval.
				} elseif (!empty($config["requireManualApproval"])) {
					$this->message("waitForApproval", false);
					return false;
				}
			}
			
			if (!$persist) {
				$this->user = $data;
				$this->updateUserRoleFlags($data["account"]);
				return true;
			}
			
			// Assign the user data to a SESSION variable, and as a property of the eso class.
			startSession();
			$_SESSION["user"] = $this->user = $data;
			$this->updateUserRoleFlags($data["account"]);
			
			// Regenerate the session ID and token.
			regenerateToken();

			// Set any necessary cookies and update the logins table.
			if ($cookieLogin) $this->resumeLogin($cookieLogin, $cookie);
			else {
				$this->startLogin($data["memberId"], $data["rememberMe"] == "always");
				// If the member wants to be asked each time, they'll be asked about this login.  (See init().)
				if ($data["rememberMe"] == "ask") $_SESSION["rememberPending"] = $_SESSION["loginId"];
			}

			// Ensure session is written before redirect to ensure new session ID cookie is sent
			// PHP saves sessions automatically at script end, but we want to ensure it's saved now
			// so the cookie header is sent with the redirect response
			if (!defined("AJAX_REQUEST")) {
				session_write_close();
				refresh();
			}
			return true;
		}

		// If the user was intentionally logging in but it didn't work, show an incorrect login details error.
		if (!$cookieLogin) $this->message("incorrectLogin", false);

	}
	
	// Didn't completely fill out the login form? Return an error.
	elseif ($name or $password)	$this->message("incorrectLogin", false);

	// If they were trying to log in with a name and password, count this as a failed attempt.
	if ($attempt) $this->recordFailedLogin($attemptMemberId);

	return false;
}

function loginAllowed($memberId)
{
	global $config;

	if ($wait = floodControlWait("login", $config["loginsPerMinute"])) {
		$this->message("waitToLogin", true, array($wait));
		return false;
	}
	if ($memberId and $wait = floodControlWait("loginFailed", $config["failedLoginsPerAccount"], $memberId, $config["failedLoginsWindow"])) {
		$this->message("waitToLoginAccount", true, array(ceil($wait / 60)));
		return false;
	}

	return true;
}

function recordFailedLogin($memberId)
{
	global $config;
	if ($config["loginsPerMinute"] > 0) recordFloodControl("login");
	if ($memberId and $config["failedLoginsPerAccount"] > 0) recordFloodControl("loginFailed", $memberId, $config["failedLoginsWindow"]);
}

function logout()
{
	global $config;

	if (!empty($_SESSION["loginId"])) $this->db->queryPrepared("DELETE FROM {$config["tablePrefix"]}logins WHERE loginId=?", "i", (int)$_SESSION["loginId"]);
	if ($cookie = $this->getLoginCookie()) $this->db->queryPrepared("DELETE FROM {$config["tablePrefix"]}logins WHERE cookie=?", "s", hashLoginCookie($cookie));
	if (isset($_COOKIE[$config["cookieName"]])) $this->deleteLoginCookie();

	$this->endSession();

	// Redirect to the home page.
	redirect("");
}

function endSession()
{
	unset($_SESSION["user"], $_SESSION["loginId"], $_SESSION["rememberPending"], $_SESSION["rememberAsked"]);
	$this->user = false;
	regenerateToken();

	$this->callHook("logout");
}

function startLogin($memberId, $remember = false)
{
	global $config;

	if ($cookie = $this->getLoginCookie()) $this->db->queryPrepared("DELETE FROM {$config["tablePrefix"]}logins WHERE cookie=?", "s", hashLoginCookie($cookie));

	$stmt = $this->db->queryPrepared("INSERT INTO {$config["tablePrefix"]}logins (ip, userAgent, memberId, firstTime, lastTime) VALUES (?, ?, ?, UNIX_TIMESTAMP(), UNIX_TIMESTAMP())", "ssi", loginIp(), loginUserAgent(), (int)$memberId);
	$_SESSION["loginId"] = (int)$stmt->insertId();

	if ($remember) $this->rememberLogin();
	elseif (isset($_COOKIE[$config["cookieName"]])) $this->deleteLoginCookie();

	$this->pruneLogins();

	if (($max = (int)$config["maxSessionsPerAccount"]) > 0) {
		$count = (int)$this->db->fetchOne("SELECT COUNT(*) FROM {$config["tablePrefix"]}logins WHERE memberId=?", "i", (int)$memberId);
		if ($count > $max) $this->db->queryPrepared("DELETE FROM {$config["tablePrefix"]}logins WHERE memberId=? AND loginId!=? ORDER BY lastTime, loginId LIMIT " . ($count - $max), "ii", (int)$memberId, $_SESSION["loginId"]);
	}
}

function resumeLogin($loginId, $cookie)
{
	global $config;

	$_SESSION["loginId"] = (int)$loginId;
	$this->db->queryPrepared("UPDATE {$config["tablePrefix"]}logins SET ip=?, userAgent=?, lastTime=UNIX_TIMESTAMP() WHERE loginId=?", "ssi", loginIp(), loginUserAgent(), (int)$loginId);
	setSecureCookie($config["cookieName"], $cookie, time() + $config["cookieExpire"], $config);

	$this->pruneLogins();
}

function rememberLogin()
{
	global $config;
	if (empty($_SESSION["loginId"])) return false;

	$cookie = bin2hex(random_bytes(16));
	$this->db->queryPrepared("UPDATE {$config["tablePrefix"]}logins SET cookie=? WHERE loginId=?", "si", hashLoginCookie($cookie), (int)$_SESSION["loginId"]);
	setSecureCookie($config["cookieName"], $cookie, time() + $config["cookieExpire"], $config);
	return true;
}

function rememberLoginPending()
{
	return !empty($_SESSION["rememberPending"]) and $_SESSION["rememberPending"] == @$_SESSION["loginId"];
}

function askToRememberLogin()
{
	global $language;

	foreach ($_SESSION["messages"] as $m) if ($m["message"] == "rememberLogin") return;
	if (@$_SESSION["rememberAsked"] == $_SESSION["loginId"]) return;
	$_SESSION["rememberAsked"] = $_SESSION["loginId"];

	$controls = "<form method='post' style='display:inline'><div style='display:inline'>"
		. "<input type='hidden' name='token' value='{$_SESSION["token"]}'/> "
		. "<input type='submit' name='rememberLogin[yes]' value='{$language["Yes"]}' onclick='return rememberLogin(true)'/> "
		. "<input type='submit' name='rememberLogin[no]' value='{$language["No"]}' onclick='return rememberLogin(false)'/> "
		. "<label for='rememberLoginAlways'><input type='checkbox' class='checkbox' id='rememberLoginAlways' name='rememberLogin[always]' value='1'/> {$language["Always do this"]}</label>"
		. "</div></form>";
	$this->message("rememberLogin", false, $controls);
}

// Answer the question of whether to stay logged in on this device: if $remember is true, remember this session's login
function answerRememberLogin($remember, $always = false)
{
	global $config;
	if (!$this->user or !$this->rememberLoginPending()) return false;
	unset($_SESSION["rememberPending"]);

	if ($remember) $this->rememberLogin();

	if ($always) {
		$rememberMe = $remember ? "always" : "never";
		$this->db->queryPrepared("UPDATE {$config["tablePrefix"]}members SET rememberMe=? WHERE memberId=?", "si", $rememberMe, (int)$this->user["memberId"]);
		$this->user["rememberMe"] = $_SESSION["user"]["rememberMe"] = $rememberMe;
		$this->message("changesSaved");
	}

	return true;
}

function getLogins($memberId)
{
	global $config;
	$this->pruneLogins();
	$result = $this->db->fetchPrepared("SELECT loginId, cookie IS NOT NULL AS remembered, ip, userAgent, firstTime, lastTime FROM {$config["tablePrefix"]}logins WHERE memberId=? ORDER BY loginId=? DESC, lastTime DESC", "ii", (int)$memberId, (int)@$_SESSION["loginId"]);
	$logins = array();
	while ($result and $login = $this->db->fetchAssoc($result)) $logins[] = $login;
	return $logins;
}

function endLogin($loginId, $memberId)
{
	global $config;
	if (!(int)$loginId or (int)$loginId == (int)@$_SESSION["loginId"]) return false;
	$stmt = $this->db->queryPrepared("DELETE FROM {$config["tablePrefix"]}logins WHERE loginId=? AND memberId=?", "ii", (int)$loginId, (int)$memberId);
	return $stmt and $stmt->affectedRows() > 0;
}

function endLogins($memberId, $except = 0)
{
	global $config;
	$stmt = $this->db->queryPrepared("DELETE FROM {$config["tablePrefix"]}logins WHERE memberId=? AND loginId!=?", "ii", (int)$memberId, (int)$except);
	return $stmt ? (int)$stmt->affectedRows() : 0;
}

// Delete logins that have expired.
function pruneLogins()
{
	global $config;
	$this->db->queryPrepared("DELETE FROM {$config["tablePrefix"]}logins WHERE lastTime IS NULL OR lastTime < IF(cookie IS NULL, ?, ?)", "ii", time() - $config["sessionExpire"], time() - $config["cookieExpire"]);
}

function loginExpired($login)
{
	global $config;
	return time() - (int)$login["lastTime"] > ($login["cookie"] === null ? $config["sessionExpire"] : $config["cookieExpire"]);
}

function getLoginCookie()
{
	global $config;
	$cookie = @$_COOKIE[$config["cookieName"]];
	return (is_string($cookie) and preg_match("/^[0-9a-f]{32}$/", $cookie)) ? $cookie : false;
}

function deleteLoginCookie()
{
	global $config;
	deleteSecureCookie($config["cookieName"], $config);
	unset($_COOKIE[$config["cookieName"]]);
}

// Validate $token against the actual token, $_SESSION["token"]. If it's incorrect, show a message.
function validateToken($token)
{
	if (!isset($_SESSION["token"]) || !is_string($token) || !hash_equals((string)$_SESSION["token"], $token)) {
		$this->message("noPermission");
		return false;
	}
	return true;
}

// Fetch forum statistics, returning them in an array of key => statistic_text.
function getStatistics()
{
	global $config, $language;
	$result = $this->db->query("SELECT (SELECT COUNT(*) FROM {$config["tablePrefix"]}posts),
		(SELECT COUNT(*) FROM {$config["tablePrefix"]}conversations),
		(SELECT COUNT(*) FROM {$config["tablePrefix"]}members),
		(SELECT COUNT(*) FROM {$config["tablePrefix"]}members WHERE UNIX_TIMESTAMP()-{$config["userOnlineExpire"]}<lastSeen AND showOnline=1)");
	list($posts, $conversations, $membersList, $membersOnline) = $this->db->fetchRow($result);
	$result = array(
		"posts" => number_format($posts) . " {$language["posts"]}",
		"conversations" => number_format($conversations) . " {$language["conversations"]}",
		"membersOnline" => (!empty($config["onlineMembers"]) ? number_format($membersOnline) . " " . "<a href='" . makeLink("online") . "'>" . ($language[$membersOnline == 1 ? "member online" : "members online"]) . "</a>" : number_format($membersList) . " " . lcfirst($language[$membersList == 1 ? "Member" : "Member-plural"]))
	);
	$this->callHook("getStatistics", array(&$result));
	
	return $result;
}

// Get an array of language packs from the languages/ directory.
function getLanguages()
{
	$languages = array();
	if ($handle = opendir("languages")) {
		while (false !== ($v = readdir($handle))) {
			if (!in_array($v, array(".", "..")) and substr($v, -4) == ".php" and $v[0] != ".") {
				$v = substr($v, 0, strrpos($v, "."));
				$languages[] = $v;
			}
		}
	}
	sort($languages);
	return $languages;
}

// Get the installed skins and their details by reading the skins/ directory.
function getSkins()
{
	global $language, $config;
	$skins = array();
	if ($handle = opendir("skins")) {
		while (false !== ($file = readdir($handle))) {
			// Make sure the skin is valid, and set up its class.
			if ($file[0] != "." and is_dir("skins/$file") and file_exists("skins/$file/skin.php") and (include_once "skins/$file/skin.php") and class_exists($file)) {
				// $file = substr($file, 0, strrpos($file, "."));
				$skins[] = $file;
			}
		}
		closedir($handle);
	}
	ksort($skins);
	return $skins;
}

// Check for updates to the software.
function lastUpdateCheck()
{
	global $config;
	
	$lastUpdateCheck = null;
	if (file_exists(PATH_CONFIG."/lastUpdateCheck.php")) include PATH_CONFIG."/lastUpdateCheck.php";
	if (!is_array($lastUpdateCheck) or time() - $lastUpdateCheck["time"] >= $config["updateCheckInterval"]) return false;
	return $lastUpdateCheck["version"];
}

// Check for updates to the software. If it's time for a new check, the browser sends us the latest version from geteso.org.
function checkForUpdates($latestVersion)
{
	global $config;
	
	if (empty($config["updateCheckInterval"])) return false;
	
	if (preg_match("/^\d+\.\d+[0-9a-z.-]*$/i", $latestVersion)) writeConfigFile(PATH_CONFIG."/lastUpdateCheck.php", '$lastUpdateCheck', array("time" => time(), "version" => $latestVersion));
	else $latestVersion = $this->lastUpdateCheck();
	if (!$latestVersion) return false;
	
	// Compare the installed version and the latest version. Return the latest version if it's newer.
	$normalize = function($version) {
		if (!preg_match("/[a-z]/i", $version)) return "$version.27";
		return preg_replace_callback("/[a-z]/i", function($m) { return "." . (ord(strtolower($m[0])) - 96) . "."; }, $version);
	};
	return version_compare($normalize(ESO_VERSION), $normalize($latestVersion), "<") ? $latestVersion : false;
}

// Check the first parameter of the URL against $name, and instigate the controller it refers to if they match.
function registerController($name, $file)
{
	$requested = defined("AJAX_REQUEST") ? @$_GET["controller"] : @$_GET["q1"];
	if (is_string($requested) and strtolower($requested) == $name) {
		require_once $file;
		$this->action = $name;
		$this->controller = new $name;
		$this->controller->eso =& $this;
	}
}

// Halt page execution and show a fatal error message.
function fatalError($message, $esoSearch = "")
{
	global $language, $config;
	$this->callHook("fatalError", array(&$message));
	if (http_response_code() < 400) header("HTTP/1.0 500 Internal Server Error");
	if (defined("AJAX_REQUEST")) {
		echo strip_tags("{$language["Fatal error"]} - $message");
	} else {
		$messageTitle = isset($language["Fatal error"]) ? $language["Fatal error"] : "Fatal error";
		$messageBody = sprintf($language["fatalErrorMessage"], $esoSearch) . ($message ? "<div class='info'>$message</div>" : "");
		include "views/message.php";
	}
	exit;
}

// Tell visitors that the forum is being upgraded, and send the root administrator to the upgrader.
function upgradeInProgress($signIn = "")
{
	global $language, $config;
	$rootAdmin = isset($_SESSION["user"]) && $_SESSION["user"]["memberId"] == $config["rootAdmin"];
	$upgrader = file_exists("upgrade/index.php");
	if ($rootAdmin and $upgrader and !$signIn and !defined("AJAX_REQUEST")) {
		header("Location: {$config["baseURL"]}upgrade/index.php#signin");
		exit;
	}

	header("HTTP/1.1 503 Service Unavailable");
	header("Retry-After: 300");
	if (defined("AJAX_REQUEST")) exit;

	// The language pack might be older than this version of esoBB.
	if (empty($language["upgradeInProgressMessage"])) include "languages/English (casual).php";

	$messageLogo = true;
	$messageIcon = $this->skin->getForumIcon();
	$tryAgain = "<p><input type='button' class='button' value='{$language["Try again"]}' onclick='window.location.reload()'/></p>";
	if ($rootAdmin and !$upgrader) {
		$messageTitle = "Uh oh, something's not right!";
		$messageStep = 1;
		$messageBody = "<p>The following problem was found with your forum's files. It must be resolved before you can continue the upgrade.</p>
<ul>
<li>Your forum's files have been updated to esoBB <strong>" . ESO_VERSION . "</strong>, but the <code>upgrade</code> folder is missing, so the database can't be upgraded to match. Upload the <code>upgrade</code> folder from the esoBB " . ESO_VERSION . " download.</li>
</ul>
<p>Visitors are seeing a \"{$language["Upgrade in progress"]}\" page in the meantime.</p>
$tryAgain";
	} else {
		$messageTitle = $language["Upgrade in progress"];
		$messageBody = "<p class='lead'>" . sprintf($language["upgradeInProgressMessage"], $config["forumTitle"]) . "</p>
$tryAgain
$signIn";
		if ($signIn) {
			$messageHead = "<script type='text/javascript' src='js/eso.js'></script>";
			$messageForm = "upgrade/index.php";
		}
		elseif ($upgrader) $messageNote = sprintf($language["upgradeAdminLink"], "{$config["baseURL"]}upgrade/index.php#signin");
	}
	include "views/message.php";
	exit;
}

// Add a message to the messages language definition array.
function addMessage($key, $class, $message)
{
	global $messages;
	if (!isset($messages[$key])) $messages[$key] = array("class" => $class, "message" => $message);
	return $key;
}

// Display a message (referred to by $key) on the page. $arguments will be used to fill out placeholders in a message.
function message($key, $disappear = true, $arguments = false)
{
	$this->callHook("message", array(&$key, &$disappear, &$arguments));
	$_SESSION["messages"][] = array("message" => $key, "arguments" => $arguments, "disappear" => $disappear);
}

// Generate the HTML of a single message.
function htmlMessage($key, $arguments = false)
{
	global $messages;
	if (!isset($messages[$key])) return "";
	$m = $messages[$key];
	if (!empty($arguments)) $m["message"] = is_array($arguments) ? vsprintf($m["message"], $arguments) : sprintf($m["message"], $arguments);
	return "<div class='msg {$m["class"]}'>{$m["message"]}</div>";
}

// Generate the HTML of all of the collected messages to be displayed at the top of the page.
function getMessages()
{
	global $messages;
	
	// Loop through the messages and append the HTML of each one.
	$html = "<div id='messages'>";
	foreach ($_SESSION["messages"] as $m) $html .= $this->htmlMessage($m["message"], $m["arguments"]) . "\n";
	$html .= "</div>";
	
	// Add JavaScript code to register the messages individually in the Messages object.
	$html .= "<script type='text/javascript'>
Messages.init();";
	foreach ($_SESSION["messages"] as $m) {
		if (!isset($messages[$m["message"]])) continue;
		if (!empty($m["arguments"])) $text = is_array($m["arguments"]) ? vsprintf($messages[$m["message"]]["message"], $m["arguments"]) : sprintf($messages[$m["message"]]["message"], $m["arguments"]);
		else $text = $messages[$m["message"]]["message"];
		$html .= "Messages.showMessage(\"{$m["message"]}\", \"{$messages[$m["message"]]["class"]}\", \"" . escapeDoubleQuotes($text) . "\", " . ($m["disappear"] ? "true" : "false") . ");\n";
	}
	$html .= "</script>";
	
	return $html;
}

// Add a definition to the language array, but only if it has not already been defined.
function addLanguage($key, $value)
{
	global $language;
	$definition =& $language;
	foreach ((array)$key as $k) $definition =& $definition[$k];
	if (isset($definition)) return false;
	$definition = $value;
}

// Set a language definition(s) to be accessible by JavaScript code on the page.
function addLanguageToJS()
{
	global $language;
	$args = func_get_args();
	foreach ($args as $key) {
		$definition =& $language;
		foreach ((array)$key as $k) $definition =& $definition[$k];
		$this->jsLanguage[$k] =& $definition;
	}
}

// Set a JavaScript variable so it can be accessed by JavaScript code on the page.
function addVarToJS($key, $val)
{
	$this->jsVars[$key] = $val;
}

// Add a JavaScript file to be included in the page.
function addScript($script, $position = false)
{
	if (in_array($script, $this->scripts)) return false;
	addToArray($this->scripts, $script, $position);
}

// Add a string of HTML to be outputted inside of the <head> tag.
function addToHead($string)
{
	$this->head .= "\n$string";
}

// Generate all of the HTML to be outputted inside of the <head> tag.
function head()
{
	global $config, $language;
	
	$head = "<!-- This page was generated by esoBB (https://geteso.org) -->\n";

	// Base URL.
	$head .= "<base href='{$config["baseURL"]}'/>\n";

	// Stylesheets.
	ksort($this->styleSheets);
	foreach ($this->styleSheets as $styleSheet) {
		// If media is ie6 or ie7, use conditional comments.
		if ($styleSheet["media"] == "ie6" or $styleSheet["media"] == "ie7")
			$head .= "<!--[if " . ($styleSheet["media"] == "ie6" ? "lte IE 6" : "IE 7") . "]><link rel='stylesheet' href='{$styleSheet["href"]}' type='text/css'/><![endif]-->\n";
		// If not, use media as an attribute for the link tag.
		else $head .= "<link rel='stylesheet' href='{$styleSheet["href"]}' type='text/css'" . (!empty($styleSheet["media"]) ? " media='{$styleSheet["media"]}'" : "") . "/>\n";
	}

	// Custom favicon if any or skin favicon.
	$favicon = "";
	if (!empty($config["shortcutIcon"])) {
		$favicon = $config["shortcutIcon"];
		if ($time = @filemtime(PATH_INSTANCE . "/$favicon")) $favicon .= "?v=$time";
	}
	elseif (empty($config["forumIcon"])) $favicon = "skins/{$config["skin"]}/" . (isset($this->skin->favicon) ? $this->skin->favicon : "favicon.ico");
	if ($favicon) $head .= "<link rel='shortcut icon' type='image/ico' href='$favicon'/>";

	// JavaScript: add the scripts collected in the $this->scripts array (via $this->addScript()).
 	ksort($this->scripts);
 	foreach ($this->scripts as $script) $head .= "<script type='text/javascript' src='$script'></script>\n";

 	// Conditional browser comments to detect IE.
 	$head .= "<!--[if lte IE 6]><script type='text/javascript' src='js/ie6TransparentPNG.js'></script><script type='text/javascript'>var isIE6=true</script><![endif]-->\n<!--[if IE 7]><script type='text/javascript'>var isIE7=true</script><![endif]-->";

 	// Output all necessary config variables and language definitions, as well as other variables.
	$esoJS = array(
		"baseURL" => $config["baseURL"],
		"user" => $this->user ? $this->user["name"] : false,
		"skin" => $config["skin"],
		"colors" => $this->skin->numberOfColors,
		"avatarLeft" => isset($this->skin->avatarLeft) ? $this->skin->avatarLeft : "avatarLeft.svg",
		"avatarRight" => isset($this->skin->avatarRight) ? $this->skin->avatarRight : "avatarRight.svg",
		"avatarThumb" => isset($this->skin->avatarThumb) ? $this->skin->avatarThumb : "avatarThumb.svg",
		"disableAnimation" => !empty($this->eso->user["disableJSEffects"]),
		"disableJSEffects" => !empty($this->eso->user["disableJSEffects"]),
		"disableLinkAlerts" => !empty($this->eso->user["disableLinkAlerts"]),
		"avatarAlignment" => !empty($this->eso->user["avatarAlignment"]) ? $this->eso->user["avatarAlignment"] : $_SESSION["avatarAlignment"],
		"messageDisplayTime" => $config["messageDisplayTime"],
		"maxUploadSize" => $this->uploader->maxUploadSize(),
		"language" => $this->jsLanguage,
		"token" => $_SESSION["token"]
	) + $this->jsVars;
	$head .= "<script type='text/javascript'>// <![CDATA[
var eso=" . json($esoJS) . ",isIE6,isIE7// ]]></script>\n";
	
	// Finally, append the custom HTML string constructed via $this->addToHead().
	$head .= $this->head;
	
	$this->callHook("head", array(&$head));

	return $head;
}

// Add a string of HTML to the bar.
function addToBar($side, $html, $position = false)
{
	if (!isset($this->bar[$side])) return false;
	addToArray($this->bar[$side], $html, $position);
	return true;
}

function htmlBar($side, $align = "left")
{
	ksort($this->bar[$side]);
	$html = "";
	$button = false;
	foreach ($this->bar[$side] as $item) {
		if (is_array($item)) $item = $this->htmlDropdown($button ? "More" : "Actions", $item, array("button" => true, "align" => $align));
		$html .= "<li>$item</li>";
		if (strpos($item, "<form") === false) $button = true;
	}
	return $html;
}

// Add a string of HTML to the page footer.
function addToFooter($html, $position = false)
{
	addToArray($this->footer, $html, $position);
}

// Add a CSS file to be included on the page.
function addCSS($styleSheet, $media = false, $position = false) 
{
	if (in_array(array("href" => $styleSheet, "media" => $media), $this->styleSheets)) return false;
	addToArray($this->styleSheets, array("href" => $styleSheet, "media" => $media), $position);
}

// Star/unstar a conversation.
function star($conversationId)
{
	if (!$this->user) return false;

	global $config;	
	$conversationId = (int)$conversationId;
	
	// If this is a new conversation (ie. no ID is specified), toggle the SESSION star variable.
	if (!$conversationId) $_SESSION["starred"] = !@$_SESSION["starred"];
	
	// Otherwise, toggle the database star field.
	else {
		$memberId = (int)$this->user["memberId"];
		$this->db->queryPrepared("INSERT INTO {$config["tablePrefix"]}status (conversationId, memberId, starred) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE starred=IF(starred=1,0,1)", "ii", $conversationId, $memberId);
		
		$this->callHook("star", array($conversationId));
	}
}

// Generate the HTML for a star.
function htmlStar($conversationId, $starred)
{
	global $language;
	
	// If the user is not logged in, return a blank star.
	if (!$this->user) return "<span class='star0'>&nbsp;</span>";
	
	// Otherwise, return a clickable star, depending on the starred state.
	else {
		$conversationId = (int)$conversationId;
		return "<a href='" . makeLink(@$_GET["q1"], @$_GET["q2"], @$_GET["q3"], "?star=$conversationId", "&token={$_SESSION["token"]}") . "' onclick='toggleStar($conversationId, this);return false' class='star" . ($starred ? "1" : "0") . "'>{$language["*"]}<span> " . ($starred ? $language["Starred"] : $language["Unstarred"]) . "</span></a>";
	}
}

// Return the path to a user's avatar, depending on its format.
function getAvatar($memberId, $avatarFormat, $type = false)
{
	$memberId = (int)$memberId;
	$avatarFormat = is_string($avatarFormat) ? preg_replace("/[^a-zA-Z0-9]/", "", $avatarFormat) : "";
	if ($return = $this->callHook("getAvatar", array($memberId, $avatarFormat, $type))) return $return;
	
	// If this is a full-sized gif avatar, we need to render it via avatar.php for security purposes.
	if ($avatarFormat == "gif" and $type != "thumb" and file_exists(PATH_UPLOADS."/avatars/$memberId.gif")) {
	 	return "avatar.php?id=$memberId";
	}
	
	// Otherwise, construct the avatar path from the provided information.
	elseif ($avatarFormat) {
		$file = "avatars/$memberId" . ($type == "thumb" ? "_thumb" : "") . ".$avatarFormat";
		if (file_exists(PATH_UPLOADS . "/" . $file)) return "uploads/$file";
	}
	
	// If the user doesn't have an avatar, return the default one.
	if (!$avatarFormat) {
		global $config;
		switch ($type) {
			case "l": return "skins/{$config["skin"]}/" . (isset($this->skin->avatarLeft) ? $this->skin->avatarLeft : "avatarLeft.svg");
			case "r": return "skins/{$config["skin"]}/" . (isset($this->skin->avatarRight) ? $this->skin->avatarRight : "avatarRight.svg");
			case "thumb": return "skins/{$config["skin"]}/" . (isset($this->skin->avatarThumb) ? $this->skin->avatarThumb : "avatarThumb.svg");
		}
	}
}

// How conversations render the page scrollbar.
function pageScroll()
{
	global $config;
	$navs = array("bar", "pages", "left", "right");
	if (!empty($this->user["pageScroll"]) and in_array($this->user["pageScroll"], $navs)) return $this->user["pageScroll"];
	return in_array(@$config["pageScroll"], $navs) ? $config["pageScroll"] : "bar";
}

// Update the user's last action.
function updateLastAction($action)
{
	if (!$this->user) return false;
	
	$this->callHook("updateLastAction", array(&$action));
	
	global $config;
	$action = is_scalar($action) ? substr((string)$action, 0, 255) : "";
	$lastSeen = time();
	$memberId = (int)$this->user["memberId"];
	$this->db->queryPrepared("UPDATE {$config["tablePrefix"]}members SET lastAction=?, lastSeen=? WHERE memberId=?", "sii", $action, $lastSeen, $memberId);
	$this->user["lastSeen"] = $_SESSION["user"]["lastSeen"] = $lastSeen;
	$this->user["lastAction"] = $_SESSION["user"]["lastAction"] = $action;
}

// Update user role flags based on account type
// This ensures consistency when account changes or is refreshed from database
function updateUserRoleFlags($account = null)
{
	if (!$this->user) return;
	
	// If account not provided, use current account from user object
	if ($account === null) {
		$account = $this->user["account"];
	}
	
	// Update all role flags based on account
	$this->user["admin"] = ($account == "Administrator");
	$this->user["moderator"] = ($account == "Moderator" || $account == "Administrator");
	$this->user["member"] = ($account == "Member");
	$this->user["suspended"] = ($account == "Suspended");
	$this->user["unvalidated"] = ($account == "Unvalidated" ? true : false);
	
	$this->callHook("updateUserRoleFlags", array(&$this->user, $account));
}

// Change a member's group.
function changeMemberGroup($memberId, $newGroup, $currentGroup = false)
{
	global $config;
	$memberId = (int)$memberId;
	
	// Make sure we have the member's current group (if it wasn't passed as an argument.)
	if (!$currentGroup) {
		$currentGroup = $this->db->fetchOne("SELECT account FROM {$config["tablePrefix"]}members WHERE memberId=?", "i", $memberId);
	}
	
	// Determine which groups the member can be changed to.
	if (!($possibleGroups = $this->canChangeGroup($memberId, $currentGroup)) or !in_array($newGroup, $possibleGroups)) return false;
	
	$this->callHook("changeMemberGroup", array(&$newGroup));
	
	// Change the group!
	$this->db->queryPrepared("UPDATE {$config["tablePrefix"]}members SET account=? WHERE memberId=?", "si", $newGroup, $memberId);
	
	// If this is the currently logged-in user, update their session and regenerate session ID
	if ($this->user && $this->user["memberId"] == $memberId && $currentGroup != $newGroup) {
		$_SESSION["user"]["account"] = $newGroup;
		$this->user["account"] = $newGroup;
		$this->updateUserRoleFlags($newGroup);
		regenerateToken();
	}
}

// To change $member's group $this->user must be an admin and $member != rootAdmin and $member != $this->user.
// If $this->user is a moderator and $member's $group is member or suspended, the group can be changed between member/suspended.
// This function will return an array of groups $member can be changed to.
function canChangeGroup($memberId, $group)
{
	global $config;
	if (!$this->user or !$this->user["moderator"] or $memberId == $this->user["memberId"] or $memberId == $config["rootAdmin"]) return false;
//	if ($this->user["admin"]) return $this->memberGroups;

	// If the $member's group is validated, return a complete list of $memberGroups.
	// Administrator, Moderator, Member, and Suspended.
	if ($this->user["admin"] and ($group != "Unvalidated")) return $this->memberGroups;
	//
	// If their $member's group is unvalidated, return that same list but add "Unvalidated."
	if ($this->user["admin"] and ($group == "Unvalidated")) {
		return array_merge($this->memberGroups, array("Unvalidated"));
	}

	// Moderators don't get to choose from a complete list.
	if ($this->user["moderator"] and ($group == "Member" or $group == "Suspended")) {
		return array("Member", "Suspended");
	//
	// Again, let's not forget about the unvalidated group...
	} elseif ($this->user["moderator"] and ($group == "Unvalidated")) {
		return array("Member", "Suspended", "Unvalidated");
	} else {
		return false;
	}
}

// Generate the HTML for a single member row (used by any view which lists members, such as the online list).
function htmlMember($member, $options = array())
{
	$memberId = (int)$member["memberId"];
	$profileLink = makeLink("profile", $memberId);

	if (!empty($options["group"])) $info = $this->htmlMemberGroup($member);
	else $info = isset($options["info"]) ? $options["info"] : "";

	$controls = array();
	if (!isset($options["controls"]) or $options["controls"]) {
		$this->callHook("getMemberControls", array($member, &$controls));
		ksort($controls);
	}

	return "<div class='p c{$member["color"]}' data-member-id='$memberId'><div class='hdr'>
<div class='thumb'><a href='$profileLink'><img src='" . $this->getAvatar($memberId, $member["avatarFormat"], "thumb") . "' alt=''/></a></div>
<h3><a href='$profileLink'>{$member["name"]}</a></h3>
$info" . (count($controls) ? "<div class='controls'>" . implode(" ", $controls) . "</div>" : "") . "
</div></div>\n";
}

// Generate the group for a member row.  If the user can change this member's group, generate a dropdown.
function htmlMemberGroup($member)
{
	global $language;

	$memberId = (int)$member["memberId"];
	$account = $member["account"];

	$groups = $this->canChangeGroup($memberId, $account);
	if (empty($groups)) return "<span>{$language[$account]}</span>";

	$options = "";
	foreach ($groups as $group)
		$options .= "<option value='$group'" . ($group == $account ? " selected='selected'" : "") . ">{$language[$group]}</option>";

	return "<form action='" . curLink() . "' method='post'><div style='display:inline'><select onchange='Conversation.changeMemberGroup($memberId,this.value)' name='group'>
$options</select></div> <noscript><div style='display:inline'><input name='saveGroup' type='submit' value='Save' class='save'/><input type='hidden' name='member' value='$memberId'/></div></noscript></form>";
}

// Flatten an array of controls into HTML to go inside a control row.
function htmlControls($controls, $options = array())
{
	if (empty($controls)) return "";

	// Separate plain controls from the dropdowns by putting them in position order.
	$plain = array();
	$dropdowns = array();
	foreach ($controls as $k => $v) {
		if (is_string($k)) $dropdowns[$k] = $v;
		else $plain[$k] = $v;
	}
	ksort($plain);

	$inner = $options;
	unset($inner["wrap"]);
	foreach ($plain as $k => $v) if (is_array($v)) $plain[$k] = $this->htmlControls($v, $inner);

	foreach ($dropdowns as $name => $items) {
		if (empty($items)) continue;
		$plain[] = $this->htmlDropdown($name, $items, $options);
	}

	if (empty($options["wrap"])) return implode(" ", $plain);

	$html = "";
	foreach ($plain as $control) $html .= "<{$options["wrap"]}>$control</{$options["wrap"]}>";
	return $html;
}

// Generate a dropdown menu containing $items.
function htmlDropdown($name, $items, $options = array())
{
	global $language;

	if (!is_array($items)) $items = array($items);
	ksort($items);

	$label = isset($language[$name]) ? $language[$name] : $name;
	$class = "dropdown" . (@$options["align"] == "right" ? " alignRight" : "") . (!empty($options["inline"]) ? " inline" : "");
	$toggleAttributes = array("class" => "dropdownToggle", "onclick" => "return Dropdown.toggle(this)");

	$toggle = !empty($options["button"])
		? $this->htmlButton("#", $label, $toggleAttributes)
		: $this->htmlLink("#", $label, $toggleAttributes);

	$inner = $options;
	unset($inner["wrap"], $inner["panel"], $inner["inline"]);

	return "<span class='$class'>$toggle<span class='dropdownMenu" . (!empty($options["panel"]) ? " panel" : "") . "'>" . $this->htmlControls($items, $inner) . "</span></span>";
}

// Generate a button link (used in lieu of the markup for sitting in a row of buttons).
function htmlButton($link, $label, $attributes = array())
{
	return $this->htmlLink($link, "<span class='button buttonSmall'><input type='submit' value='$label'/></span>", $attributes);
}

// Generate an <a> link with $attributes.
function htmlLink($link, $body, $attributes = array())
{
	$attr = "";
	foreach ($attributes as $k => $v) $attr .= " $k='$v'";
	return "<a href='$link'$attr>$body</a>";
}

// Returns whether or not the logged in user is suspended.
function isSuspended()
{
	return $this->user and !empty($this->user["suspended"]);
}

// Returns whether or not the logged in user has been validated or not.
// Does not return "Member", only "Unvalidated" if the user is unvalidated.
function isUnvalidated()
{
	if (!$this->user) return false;

	return $this->user["account"] == "Unvalidated";
}

}

?>
