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

// Get list of language files that have the $language["install"] array defined.
// Returns an array of language names (without .php extension).
function getInstallLanguages($langDir = "../languages") {
	global $language;
	$languages = array();
	
	if ($handle = opendir($langDir)) {
		while (false !== ($v = readdir($handle))) {
			if (!in_array($v, array(".", "..")) and substr($v, -4) == ".php" and $v[0] != ".") {
				$v = substr($v, 0, strrpos($v, "."));
				$langFile = "{$langDir}/{$v}.php";
				if (file_exists($langFile)) {
					// Save current $language state
					$savedLanguage = isset($language) ? $language : null;
					// Temporarily include the file to check for $language["install"] array
					include $langFile;
					if (isset($language["install"])) {
						$languages[] = $v;
					}
					// Restore original $language state
					if ($savedLanguage !== null) {
						$language = $savedLanguage;
					} else {
						unset($language);
					}
				}
			}
		}
		closedir($handle);
	}
	
	return $languages;
}

// Takes the user from the installer session to the forum session for auto-login after installation.
function initSession($config, $user) {
	// Destroy current installer session
	session_destroy();
	
	// Set session save path before starting new session
	session_save_path(PATH_SESSIONS);
	ini_set('session.gc_probability', 1);
	ini_set('session.gc_maxlifetime', $config["sessionExpire"]);

	// Set session name to match forum's cookie name
	session_name("{$config["cookieName"]}_Session");
	
	// Configure session cookie parameters (matching lib/init.php)
	$lifetime = 0; // Session cookie (expires when browser closes)
	$path = "/";
	$domain = $config["cookieDomain"] ?? "";
	$secure = !empty($config["https"]);
	$httponly = true;
	
	// session_set_cookie_params() array syntax requires PHP 7.3.0+
	if (PHP_VERSION_ID >= 70300) {
		session_set_cookie_params(array(
			"lifetime" => $lifetime,
			"path" => $path,
			"domain" => $domain,
			"secure" => $secure,
			"httponly" => $httponly,
			"samesite" => "Lax"
		));
	} else {
		// PHP 7.2.x compatibility: use individual parameters
		// Note: SameSite cannot be set for session cookies in PHP 7.2.x via session_set_cookie_params()
		session_set_cookie_params($lifetime, $path, $domain, $secure, $httponly);
	}
	
	// Start new forum session
	session_start();
	
	// Set user data
	$_SESSION["user"] = $user;
	$_SESSION["loginId"] = 1;
	$_SESSION["rememberPending"] = 1;
	
	// Set required session fields that the main application expects
	$_SESSION["ip"] = $_SERVER["REMOTE_ADDR"];
	$_SESSION["userAgent"] = md5($_SERVER["HTTP_USER_AGENT"]);
	
	// Generate token if needed (regenerateToken() will also update ip/userAgent, but that's fine)
	if (empty($_SESSION["token"])) regenerateToken();
}

/**
 * Install controller: takes the user through each step of installing a
 * forum.  The Installer class does the work.
 */
class Install {

var $installer;
var $step;
var $errors = array();
var $languages = array();
var $smtpOptions = array();
var $storageEngines = array();
var $hashingMethods = array();

function __construct()
{
	$this->installer = new Installer();
}

// Initialize: perform an action depending on what step the user is at in the installation.
function init()
{
	global $language;

	// Determine which step we're on:
	// If there are fatal errors, then remain on the fatal error step.
	// Otherwise, use the step in the URL if it's available.
	// Otherwise, default to the start step.
	if ($this->errors = $this->fatalChecks()) $this->step = "fatalChecks";
	elseif (@$_GET["step"]) $this->step = $_GET["step"];
	else $this->step = "start";
	
	switch ($this->step) {
		
		// On the "start" step, handle language selection.
		case "start":
			// Get list of available languages from ../languages/ folder.
			$this->languages = getInstallLanguages();
			
			// Handle "Next step" button click - proceed to warningChecks.
			// Check this FIRST before checking for language changes.
			if (isset($_POST["next"])) {
				// If no language in session, default to "English (casual)".
				if (empty($_SESSION["installLanguage"])) {
					$_SESSION["installLanguage"] = "English (casual)";
				}
				$this->step("warningChecks");
			}
			// If language selected via POST (but not via Next button), store in session but stay on start step.
			elseif (isset($_POST["language"])) {
				// Validate CSRF token.
				if (!isset($_POST["token"]) || $_POST["token"] !== $_SESSION["token"]) {
					$this->errors[1] = $language["install"]["invalidSecurityToken"];
					return;
				}
				
				// Validate and sanitize language name.
				$selectedLanguage = sanitizeFileName($_POST["language"]);
				if (in_array($selectedLanguage, $this->languages) && file_exists("../languages/{$selectedLanguage}.php")) {
					$_SESSION["installLanguage"] = $selectedLanguage;
					// Reload language file.
					include "../languages/{$selectedLanguage}.php";
					// Regenerate token after successful form submission.
					regenerateToken();
					// Stay on start step - page will update via JavaScript
				} else {
					$this->errors[1] = $language["install"]["invalidSecurityToken"];
				}
			}
			// If language already selected in session, skip to warningChecks.
			// But only if user didn't explicitly navigate to start step (e.g., via back button).
			elseif (!empty($_SESSION["installLanguage"]) && @$_GET["step"] != "start") {
				$this->step("warningChecks");
			}
			break;
		
		// If on the warning checks step and there are no warnings or the user has clicked "Next", go to the next step.
		case "warningChecks":
			if (!($this->errors = $this->warningChecks()) or isset($_POST["next"])) $this->step("info");
			break;
			
		
		// On the "Specify setup information" step, handle the form processing.
		case "info":
		
			// Handle back button - go back to start step.
			if (isset($_POST["back"])) {
				$this->step("start");
				return;
			}
		
			// Prepare a list of language packs in the ../languages folder.
			$this->languages = getInstallLanguages();
			// Prepare a list of SMTP email authentication options.
			$this->smtpOptions = array(
				false => "None at all (internal email)",
				"ssl" => "SSL",
				"tls" => "TLS"
			);
			// Prepare a list of MySQL storage engines.
			$this->storageEngines = array(
				"InnoDB" => "InnoDB (recommended)",
				"MyISAM" => "MyISAM (less efficient, smaller)"
			);
			// Prepare a list of hashing algorithms.
			$this->hashingMethods = array(
				"bcrypt" => "bcrypt (recommended)",
				"md5" => "MD5 (less secure, faster)"
			);
			
			// If the form has been submitted...
			if (isset($_POST["forumTitle"])) {
				
				// Validate CSRF token.
				global $language;
				if (!isset($_POST["token"]) || $_POST["token"] !== $_SESSION["token"]) {
					$this->errors[1] = $language["install"]["invalidSecurityToken"];
					return;
				}
				
				// Validate the form data - do not continue if there were errors!
				if ($this->errors = $this->validateInfo()) return;
				
				// Put all the POST data into the session and proceed to the install step.
				$_SESSION["install"] = array(
					"forumTitle" => $_POST["forumTitle"],
					"forumDescription" => $_POST["forumDescription"],
					"language" => $_POST["language"],
					// DB settings
					"mysqlHost" => $_POST["mysqlHost"],
					"mysqlUser" => $_POST["mysqlUser"],
					"mysqlPass" => $_POST["mysqlPass"],
					"mysqlDB" => $_POST["mysqlDB"],
					// SMTP settings
					"sendEmail" => $_POST["sendEmail"],
					"smtpAuth" => $_POST["smtpAuth"],
					"smtpHost" => $_POST["smtpHost"],
					"smtpPort" => $_POST["smtpPort"],
					"smtpUser" => $_POST["smtpUser"],
					"smtpPass" => $_POST["smtpPass"],
					// Root user settings
					"adminUser" => $_POST["adminUser"],
					"adminEmail" => $_POST["adminEmail"],
					"adminPass" => $_POST["adminPass"],
					"adminConfirm" => $_POST["adminConfirm"],
					// Advanced settings
					"tablePrefix" => $_POST["tablePrefix"],
					"characterEncoding" => $_POST["characterEncoding"],
					"storageEngine" => $_POST["storageEngine"],
					"hashingMethod" => $_POST["hashingMethod"],
					"baseURL" => $_POST["baseURL"],
					"friendlyURLs" => !empty($_POST["friendlyURLs"]),
					"modRewrite" => !empty($_POST["modRewrite"])
				);
				// Regenerate token after successful form submission.
				regenerateToken();
				$this->step("install");
			}
			
			// If the form hasn't been submitted but there's form data in the session, fill out the form with it.
			elseif (isset($_SESSION["install"])) $_POST = $_SESSION["install"];
			break;
			
		
		// Run the actual installation.
		case "install":
		
			// Go back to the previous step if it hasn't been completed.
			if (isset($_POST["back"]) or empty($_SESSION["install"])) $this->step("info");
			
			// Do the installation. If there are errors, do not continue.
			$result = $this->installer->install($_SESSION["install"]);
			if (!$result["ok"]) {
				$this->errors[1] = $this->errorMessage($result["errors"][0]);
				return;
			}
			
			// Clear sensitive data from the session.
			unset($_SESSION["install"]["mysqlPass"], $_SESSION["install"]["adminPass"], $_SESSION["install"]["adminConfirm"], $_SESSION["install"]["smtpPass"]);
			
			// Prepare to log in the administrator.
			// Don't actually log them in, because the current session gets renamed during the final step.
			$_SESSION["user"] = $result["adminUser"];
			
			// Log queries to the session and proceed to the final step.
			$_SESSION["queries"] = $result["queries"];
			$_SESSION["installComplete"] = true;
			$this->step("finish");
			break;
			
		
		// Finalise the installation and redirect to the forum.
		case "finish":
		
		// If they clicked the 'go to my forum' button, log them in as the administrator and redirect to the forum.
		if (isset($_POST["finish"])) {
			// Load default config and merge with user config (matching lib/init.php)
			require PATH_ROOT."/config.default.php";
			@include PATH_CONFIG."/config.php";
			if (!isset($config)) {
				// Config file doesn't exist, this shouldn't happen but handle it
				header("Location: ../");
				exit;
			}
			// Combine config.default.php and config/config.php into $config (the latter will overwrite the former.)
			$config = array_merge($defaultConfig, $config);
			
			// Save user data before destroying the installer session
			$adminUser = $_SESSION["user"];
			initSession($config, $adminUser);
			
			// Write session data before redirecting
			session_write_close();
			
			// The installer isn't needed anymore, so try to remove it.
			removeInstall();
			
			header("Location: ../");
			exit;
		}
	}

}

// Obtain the hardcoded version of eso (ESO_VERSION).
function getVersion()
{
	include "../config.default.php";
	$version = ESO_VERSION;
	return $version;
}

// Generate a default value for the baseURL based on server environment variables.
function suggestBaseUrl()
{
	$dir = substr($_SERVER["PHP_SELF"], 0, strrpos($_SERVER["PHP_SELF"], "/"));
	$dir = substr($dir, 0, strrpos($dir, "/"));
	return (isHttpsRequest() ? "https" : "http") . "://{$_SERVER["HTTP_HOST"]}{$dir}/";
}

// Generate a default value for whether or not to use friendly URLs, depending on if the REQUEST_URI variable is available.
function suggestFriendlyUrls()
{
	return !empty($_SERVER["REQUEST_URI"]);
}

// Validate the information entered in the 'Specify setup information' form.
function validateInfo()
{
	$errors = $this->installer->validate($_POST);

	if (array_intersect_key($errors, array_flip(array("tablePrefix", "characterEncoding", "storageEngine", "hashingMethod", "baseURL")))) $_POST["showAdvanced"] = true;
	if (isset($errors["smtpPort"])) $_POST["showSmtpConfig"] = "1";

	return array_map(array($this, "errorMessage"), $errors);
}

// Turn one of the Installer class's errors into HTML.
function errorMessage($error)
{
	global $language;
	$key = array_shift($error);
	$message = $language["install"][$key];
	foreach ($error as $k => $v) $error[$k] = sanitizeHTML(is_array($v) ? implode(", ", $v) : $v);
	if ($key == "mysqlConnectionError") return "$message<br/> $error[0]";
	if ($key == "characterEncodingInvalid") return "$message $error[0]";
	return $error ? vsprintf($message, $error) : $message;
}

// Redirect to a specific step.
function step($step)
{
	header("Location: index.php?step=$step");
	exit;
}

// Check for fatal errors.
function fatalChecks()
{
	// Make sure the forum isn't already installed.
	if ($this->installer->isInstalled() and !(@$_GET["step"] == "finish" and !empty($_SESSION["installComplete"])))
		return array($this->errorMessage(array("forumAlreadyInstalled")));

	$checks = $this->installer->checks();
	return array_map(array($this, "errorMessage"), $checks["fatal"]);
}

// Perform checks which will throw a warning.
function warningChecks()
{
	$checks = $this->installer->checks();
	return array_map(array($this, "errorMessage"), $checks["warnings"]);
}

// Helper function to format validation error messages as HTML.
function htmlMessage($text) {
	return "<div class='msg warning'>" . htmlspecialchars($text, ENT_QUOTES, "UTF-8") . "</div>";
}

// Test database connection with rate limiting.
// Returns array with "validated" (bool) and "message" (string).
// This function is available for later implementation (e.g., optional connection testing).
function testDatabaseConnection($mysqlHost, $mysqlUser, $mysqlPass, $mysqlDB)
{
	global $language;
	
	// Rate limiting: check last validation time.
	$lastCheck = @$_SESSION["install"]["lastDbCheck"];
	$cachedResult = @$_SESSION["install"]["dbCheckResult"];
	
	// If checked within last 5 seconds, return cached result.
	if ($lastCheck && (time() - $lastCheck) < 5 && isset($cachedResult)) {
		return $cachedResult;
	}
	
	// Attempt connection.
	$db = @mysqli_connect($mysqlHost, $mysqlUser, $mysqlPass, $mysqlDB);
	if (!$db) {
		$result = array("validated" => false, "message" => htmlMessage($language["install"]["mysqlConnectionError"] . " " . mysqli_connect_error()));
	} else {
		$result = array("validated" => true, "message" => "");
		mysqli_close($db);
	}
	
	// Cache result.
	$_SESSION["install"]["lastDbCheck"] = time();
	$_SESSION["install"]["dbCheckResult"] = $result;
	
	return $result;
}

// Handle AJAX validation requests.
function ajax()
{
	global $language;
	
	if (empty($_POST["action"])) {
		return null;
	}
	
	// Handle language change via AJAX.
	if ($_POST["action"] == "changeLanguage") {
		// Validate CSRF token.
		if (!isset($_POST["token"]) || $_POST["token"] !== $_SESSION["token"]) {
			return array("success" => false, "message" => $language["install"]["invalidSecurityToken"]);
		}
		
		// Get list of available languages.
		// Only include languages that have the $install array defined.
		$languages = getInstallLanguages();
		
		// Validate and sanitize language name.
		$selectedLanguage = sanitizeFileName($_POST["language"]);
		if (in_array($selectedLanguage, $languages) && file_exists("../languages/{$selectedLanguage}.php")) {
			$_SESSION["installLanguage"] = $selectedLanguage;
			// Reload language file.
			include "../languages/{$selectedLanguage}.php";
			// Regenerate token after successful change.
			regenerateToken();
			return array("success" => true, "token" => $_SESSION["token"]);
		} else {
			return array("success" => false, "message" => $language["install"]["invalidSecurityToken"]);
		}
	}
	
	if ($_POST["action"] != "validate") {
		return null;
	}
	
	$field = @$_POST["field"];
	$value = @$_POST["value"];
	
	switch ($field) {
		case "forumTitle":
			if (!strlen($value)) {
				return array("validated" => false, "message" => $this->htmlMessage($language["install"]["forumTitleRequired"]));
			}
			return array("validated" => true, "message" => "");
			
		case "forumDescription":
			if (!strlen($value)) {
				return array("validated" => false, "message" => $this->htmlMessage($language["install"]["forumDescriptionRequired"]));
			}
			return array("validated" => true, "message" => "");
			
		case "adminUser":
			if (!strlen($value)) {
				return array("validated" => false, "message" => $this->htmlMessage($language["install"]["nameRequired"]));
			}
			if (in_array(strtolower($value), array("guest", "member", "members", "moderator", "moderators", "administrator", "administrators", "suspended", "everyone", "myself"))) {
				return array("validated" => false, "message" => $this->htmlMessage($language["install"]["nameReserved"]));
			}
			if (preg_match("/[" . preg_quote("!/%+-", "/") . "]/", $value)) {
				return array("validated" => false, "message" => $this->htmlMessage($language["install"]["nameInvalidCharacters"]));
			}
			return array("validated" => true, "message" => "");
			
		case "adminEmail":
			if (!preg_match("/^[A-Z0-9._%-]+@[A-Z0-9.-]+\.[A-Z]{2,4}$/i", $value)) {
				return array("validated" => false, "message" => $this->htmlMessage($language["install"]["emailRequired"]));
			}
			return array("validated" => true, "message" => "");
			
		case "adminPass":
			if (strlen($value) < 6) {
				return array("validated" => false, "message" => $this->htmlMessage($language["install"]["passwordTooShort"]));
			}
			return array("validated" => true, "message" => "");
			
		case "adminConfirm":
			// Check for password from JavaScript (sent as "password" parameter) or fallback to "adminPass"
			$adminPass = @$_POST["password"] ?: @$_POST["adminPass"] ?: "";
			if ($value != $adminPass) {
				return array("validated" => false, "message" => $this->htmlMessage($language["install"]["passwordsDoNotMatch"]));
			}
			return array("validated" => true, "message" => "");
			
		case "mysqlHost":
		case "mysqlUser":
		case "mysqlDB":
		case "mysqlPass":
			// Basic format check - just ensure it's not empty (mysqlPass can be empty).
			// Note: Database connection testing has been moved to testDatabaseConnection() 
			// for later implementation, so validation only checks if fields have values.
			if ($field != "mysqlPass" && !strlen($value)) {
				return array("validated" => false, "message" => "");
			}
			// Field has a value (or is mysqlPass which can be empty), so it's valid.
			return array("validated" => true, "message" => "");
			
		case "tablePrefix":
			if (!strlen($value)) {
				return array("validated" => false, "message" => $this->htmlMessage($language["install"]["tablePrefixRequired"]));
			}
			if (!preg_match("/^[a-zA-Z0-9_]+$/", $value)) {
				return array("validated" => false, "message" => $this->htmlMessage($language["install"]["tablePrefixInvalidChars"]));
			}
			if (strlen($value) > 20) {
				return array("validated" => false, "message" => $this->htmlMessage($language["install"]["tablePrefixTooLong"]));
			}
			return array("validated" => true, "message" => "");
			
		case "characterEncoding":
			$allowedEncodings = array("utf8", "utf8mb4", "latin1");
			if (!empty($value) && !in_array(strtolower($value), $allowedEncodings)) {
				return array("validated" => false, "message" => $this->htmlMessage($language["install"]["characterEncodingInvalid"] . " " . implode(", ", $allowedEncodings)));
			}
			return array("validated" => true, "message" => "");
			
		case "baseURL":
			if (!empty($value) && !filter_var($value, FILTER_VALIDATE_URL)) {
				return array("validated" => false, "message" => $this->htmlMessage($language["install"]["baseURLInvalid"]));
			}
			return array("validated" => true, "message" => "");
			
		case "smtpPort":
			if (!empty($value) && (!is_numeric($value) || $value < 1 || $value > 65535)) {
				return array("validated" => false, "message" => $this->htmlMessage($language["install"]["smtpPortInvalid"]));
			}
			return array("validated" => true, "message" => "");
	}
	
	return null;
}

}

?>
