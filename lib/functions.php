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
 * Functions: contains functions which are used all over the application.
 */
if (!defined("IN_ESO")) exit;

// Substitute sensitive characters with a replacement character.
function sanitize($value)
{
	if (!is_array($value)) {
		$replace = array("&" => "&amp;", "<" => "&lt;", ">" => "&gt;", "'" => "&#39;", "\"" => "&quot;", "\\" => "&#92;", "\x00" => "");
		return strtr(trim($value), $replace);
	} else {
		foreach ($value as $k => $v) $value[$k] = sanitize($v);
		return $value;
	}
}

// Replace sanitized sensitive characters with their raw values.
function desanitize($value)
{
	if (!is_array($value)) {
		$replace = array("&amp;" => "&", "&lt;" => "<", "&gt;" => ">", "&#39;" => "'", "&#039;" => "'", "&quot;" => "\"", "&#92;" => "\\", "&#092;" => "\\");
		return strtr($value, $replace);
	} else {
		foreach ($value as $k => $v) $value[$k] = desanitize($v);
		return $value;
	}
}

// Sanitize a string for outputting in a HTML context.
function sanitizeHTML($value)
{
	return htmlentities($value, ENT_QUOTES, "UTF-8");
}

// Sanitize HTTP header-sensitive characters (CR and LF.)
function sanitizeForHTTP($value)
{
	return str_replace(array("\r", "\n", "%0a", "%0d", "%0A", "%0D"), "", $value);
}

// Sanitize file-system sensitive characters - filter anything but [A-Za-z0-9.-].
function sanitizeFileName($value)
{
	return preg_replace("/(?:[\/:\\\]|\.{2,}|\\x00)/", "", $value);
}

// Add slashes before double quotes.
function escapeDoubleQuotes($value)
{
	return str_replace('"', '\"', $value);
}

// Create a conversation title slug from a given string. Any non-alphanumeric characters will be converted to "-".
function slug($string)
{
	// If there are any characters other than basic alphanumeric, space, punctuation, then we need to attempt transliteration.
	if (preg_match("/[^\x20-\x7f]/", $string)) {

		// Thanks to krakos for this code!
		if (function_exists('transliterator_transliterate')) {

			// Unicode decomposition rules states that these cannot be decomposed, hence we have to deal with them manually.
			// Note: even though "scharfe s" is commonly transliterated as "sz", in this context "ss" is preferred as it's the most popular method among German speakers.
			$src = array('œ', 'æ', 'đ', 'ø', 'ł', 'ß', 'Œ', 'Æ', 'Đ', 'Ø', 'Ł');
			$dst = array('oe','ae','d', 'o', 'l', 'ss', 'OE', 'AE', 'D', 'O', 'L');
			$string = str_replace($src, $dst, $string);

			// Using transliterator to get rid of accents and convert non-Latin to Latin.
			$string = transliterator_transliterate("Any-Latin; NFD; [:Nonspacing Mark:] Remove; NFC; [:Punctuation:] Remove; Lower();", $string);
		
		}
		else {

			// A fallback to the old method.
			// Convert special Latin letters and other characters to HTML entities.
			$string = htmlentities($string, ENT_NOQUOTES, "UTF-8");

			// With those HTML entities, either convert them back to a normal letter, or remove them.
			$string = preg_replace(array("/&([a-z]{1,2})(acute|cedil|circ|grave|lig|orn|ring|slash|th|tilde|uml|caron);/i", "/&[^;]{2,6};/"), array("$1", " "), $string);

		}
	}

	// Allow plugins to alter the slug.
	global $eso;
	if (!empty($eso)) $eso->callHook("GenerateSlug", array(&$string));

	// Now replace non-alphanumeric characters with a hyphen, and remove multiple hyphens.
	if (extension_loaded("mbstring")) {
		$slug = str_replace(' ','-',trim(preg_replace('~[^\\pL\d]+~u',' ',mb_strtolower($string, "UTF-8"))));
		return mb_substr($slug, 0, 63, "UTF-8");
	} else {
		$slug = strtolower(trim(preg_replace(array("/[^0-9a-z]/i", "/-+/"), "-", $string), "-"));
		return substr($slug, 0, 63);
	}

}

// Finds $words in $text and puts a span with class='highlight' around them.
function highlight($text, $words)
{
	foreach ($words as $word) {
		if (!$word = trim($word)) continue;
		$text = preg_replace("/(?<=[\s>]|^)(" . preg_quote($word, "/") . ")(?=[\s<,.?!:]|$)/i", "<span class='highlight'>$1</span>", $text);
	}
	return $text; 
}

// Returns an array of the parameters in a mod_rewrite or index.php/... request.
// ex. passing /eso/forum/index.php/conversation/123 returns [conversation, 123]
//     passing /base/path/to/forum/search/test?query=string returns [search, test]
function processRequestURI($requestURI)
{
	// Extract the path from the base URL.
	global $config;
	$path = parse_url($config["baseURL"]);
	$path = $path["path"];
	// Remove the base path from the request URI.
	$request = preg_replace("|^$path|", "", $requestURI);
	// If there is a querystring, remove it.
	if (($pos = strpos($request, "?")) !== false) $request = substr_replace($request, "", $pos);
	// Explode the request string. Make sure index.php is not included.
	$parts = explode("/", trim(urldecode($request), "/"));
	if ($parts[0] == "index.php") array_shift($parts);
	return $parts;
}

// Generate a salt of $numOfChars characters long containing random letters, numbers, and symbols.
function generateRandomString($numOfChars, $possibleChars = "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ1234567890~!@#%^&*()_+=-{}[]:;<,>.?/`")
{
	$salt = "";
	$maxIndex = strlen($possibleChars) - 1;
	for ($i = 0; $i < $numOfChars; $i++) {
		$salt .= $possibleChars[random_int(0, $maxIndex)];
	}
	return $salt;
}

// Make a name for a forum's cookies from its title, or a random one if there aren't any characters in it that can be used.
function generateCookieName($title)
{
	$name = preg_replace(array("/\s+/", "/[^\w]/"), array("_", ""), $title);
	return trim($name, "_") === "" ? "eso_" . bin2hex(random_bytes(3)) : $name;
}

// Encodes JSON (JavaScript Object Notation) representations of values and returns a JSON string.
function json($array)
{
	// Use PHP's built-in json_encode for strict JSON compliance (required for JSON.parse() in JavaScript)
	// This replaces the old JavaScript object notation output with proper JSON
	return json_encode($array, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
}

// Function to quickly translate a string by using the $language variable.
function translate($string)
{
	global $language;
	return array_key_exists($string, $language) ? $language[$string] : $string;
}

// Translate a stored lastAction key to the current user's language.
// Handles format: "key" or "key|param1|param2|..." for actions with dynamic content.
// Returns translated text with HTML links reconstructed as needed.
// Maintains backward compatibility: if input doesn't match key format, returns as-is (legacy data).
function translateLastAction($action)
{
	if (empty($action)) return "";
	
	global $language;
	
	// Backward compatibility: if action contains HTML tags or doesn't look like a key, return as-is
	if (strpos($action, "<") !== false or strpos($action, ">") !== false) {
		return $action;
	}
	
	// Parse action key and parameters
	$parts = explode("|", $action);
	$key = $parts[0];
	$params = array_slice($parts, 1);
	
	// Handle different action types
	switch ($key) {
		case "Starting a conversation":
			return isset($language[$key]) ? $language[$key] : $action;
		
		case "viewing_conversation":
			// Format: viewing_conversation|{id}|{slug}|{title}|{isPrivate}
			if (count($params) >= 4) {
				list($id, $slug, $title, $isPrivate) = $params;
				$id = (int)$id;
				$viewingText = isset($language["Viewing"]) ? $language["Viewing"] : "Viewing:";
				
				// Security: Verify current permissions before showing title
				// Check if conversation is currently private and if current viewer has access
				global $config, $eso;
				$canViewTitle = true;
				
				// Query to check if conversation is private and if current user can view it
				if ($id > 0) {
					$conversation = $eso->db->fetchAssocPrepared("SELECT private, startMember, posts FROM {$config["tablePrefix"]}conversations WHERE conversationId=?", "i", $id);
					if ($conversation) {
						$isCurrentlyPrivate = (int)$conversation["private"];
						$startMember = (int)$conversation["startMember"];
						$posts = (int)$conversation["posts"];
						
						// If conversation is private or has no posts, check permissions
						if ($isCurrentlyPrivate == 1 or $posts == 0) {
							$canViewTitle = false;
							
							// Check if current user can view this conversation
							if ($eso->user) {
								$memberId = (int)$eso->user["memberId"];
								// User can view if: they started it, OR they're allowed, OR they're admin/moderator
								if ($startMember == $memberId) {
									$canViewTitle = true;
								} elseif ($posts > 0) {
									// Check if user is explicitly allowed
									$allowed = $eso->db->fetchOne("SELECT allowed FROM {$config["tablePrefix"]}status WHERE conversationId=? AND (memberId=? OR memberId=?) LIMIT 1", "iis", $id, $memberId, $eso->user["account"]);
									if ($allowed) {
										$canViewTitle = true;
									} elseif ($eso->user["moderator"]) {
										// Moderators/admins can view
										$canViewTitle = true;
									}
								}
							}
						}
					} else {
						// Conversation doesn't exist - don't show title
						$canViewTitle = false;
					}
				}
				
				// If user can't view the title, show generic "private conversation" text
				if (!$canViewTitle) {
					$privateText = isset($language["a private conversation"]) ? $language["a private conversation"] : "a private conversation";
					return "$viewingText $privateText";
				} else {
					// User can view - show the title
					$link = makeLink($id, $slug);
					if (strpos($title, '&#') !== false) {
						$title = desanitize($title);
					}
					$escapedTitle = htmlspecialchars($title, ENT_QUOTES, "UTF-8");
					return "$viewingText <a href='$link'>$escapedTitle</a>";
				}
			}
			return $action;
		
		case "viewing_profile":
			// Format: viewing_profile|{memberId}|{title}
			if (count($params) >= 2) {
				list($memberId, $title) = $params;
				$viewingText = isset($language["Viewing"]) ? $language["Viewing"] : "Viewing:";
				$link = makeLink("profile", $memberId);
				$escapedTitle = htmlspecialchars($title, ENT_QUOTES, "UTF-8");
				return "$viewingText <a href='$link'>$escapedTitle</a>";
			}
			return $action;
		
		default:
			// Simple action key - try to translate it
			if (isset($language[$key])) {
				return $language[$key];
			}
			// If not found, return as-is (might be legacy data or unknown key)
			return $action;
	}
}

// Generate a relative URL based on a variable number of arguments passed to the function.
// The exact output of the function depends on the values of $config["useFriendlyURLs"] and $config["useModRewrite"].
// ex. makeLink(123, "?start=4") -> "123?start=4", "index.php/123?start=4", "?q1=123&start=4"
// another ex. makeLink(61, "test-conversation", "?editPost=425", "&start=20", "#p425")
function makeLink()
{
	global $config;
	$link = "";
	$args = func_get_args();
	// Loop through the arguments.
	foreach ($args as $k => $q) {
		// Skip empty arrays, empty strings, false, null (but allow numeric 0 as it's a valid ID)
		if ($q === [] or $q === false or $q === null or ($q === "" and !is_numeric($q))) continue;
		// If we are using friendly URLs, append a "/" to the argument if it's not prefixed with "#", "?", or "&".
		if (!empty($config["useFriendlyURLs"])) {
			// Check if the argument is a string and starts with a special character (query string, anchor, etc.)
			if (is_string($q) and strlen($q) > 0 and ($q[0] == "#" or $q[0] == "?" or $q[0] == "&")) {
				$link .= $q;
			} else {
				$link .= "$q/";
			}
		}
		// Otherwise, convert anything not prefixed with "#", "?", or "&" to a "?q1=x" argument.
		else {
			// Convert "?" to "&" for non-first arguments
			if (is_string($q) and strlen($q) > 0 and $q[0] == "?" and $k != 0) {
				$q = "&" . substr($q, 1);
			}
			// If it starts with a special character, append as-is
			if (is_string($q) and strlen($q) > 0 and ($q[0] == "#" or $q[0] == "?" or $q[0] == "&")) {
				$link .= $q;
			} else {
				$link .= ($k == 0 ? "?" : "&") . "q" . ($k + 1) . "=$q";
			}
		}
	}
	// If we're not using mod_rewrite, we need to prepend "index.php/" to the link.
	if (!empty($config["useFriendlyURLs"]) and empty($config["useModRewrite"])) $link = "index.php/$link";
	return $link;
}

function cookieIp()
{
	$ip = isset($_SERVER["REMOTE_ADDR"]) ? $_SERVER["REMOTE_ADDR"] : "";

	$long = ip2long($ip);
	if ($long !== false) return sprintf("%u", $long);

	$packed = @inet_pton($ip);
	if ($packed === false or strlen($packed) != 16) return "0";

	if (substr($packed, 0, 12) === "\0\0\0\0\0\0\0\0\0\0\xff\xff") {
		$long = unpack("N", substr($packed, 12));
		return sprintf("%u", $long[1]);
	}

	return sprintf("%u", crc32(substr($packed, 0, 8)));
}

// Work out whether this request came in over HTTPS.
function isHttpsRequest()
{
	$server = function($key) {return isset($_SERVER[$key]) ? strtolower(trim((string)$_SERVER[$key])) : "";};

	if ($server("HTTPS") !== "" and $server("HTTPS") != "off") return true;
	if ($server("SERVER_PORT") == "443" or $server("REQUEST_SCHEME") == "https") return true;

	// X-Forwarded-Proto can return a list of protocols when behind several proxies, so use the first one.
	$proto = explode(",", $server("HTTP_X_FORWARDED_PROTO"));
	if (trim($proto[0]) == "https") return true;
	if ($server("HTTP_X_FORWARDED_SSL") == "on") return true;
	if (preg_match("/^[^,]*\bproto=\"?https\b/", $server("HTTP_FORWARDED"))) return true;

	return false;
}

// Get the user's IP address in binary form (4 bytes for IPv4, 16 for IPv6) for storing in logins.
function loginIp()
{
	$packed = isset($_SERVER["REMOTE_ADDR"]) ? @inet_pton($_SERVER["REMOTE_ADDR"]) : false;
	return $packed === false ? null : $packed;
}

// Get their user agent.
function loginUserAgent()
{
	$userAgent = isset($_SERVER["HTTP_USER_AGENT"]) ? preg_replace("/[^\x20-\x7E]/", "", $_SERVER["HTTP_USER_AGENT"]) : "";
	return $userAgent === "" ? null : substr($userAgent, 0, 255);
}

// Returns an array of browser, version, system and device (default false).
function parseUserAgent($userAgent)
{
	$info = array("browser" => false, "version" => false, "system" => false, "device" => false);
	if (!$userAgent) return $info;

	$browsers = array(
		"Edge" => "(?:Edge?|EdgA|EdgiOS)/(\d+)",
		"Opera" => "(?:OPR|OPiOS)/(\d+)",
		"Samsung Internet" => "SamsungBrowser/(\d+)",
		"Vivaldi" => "Vivaldi/(\d+)",
		"Firefox" => "(?:Firefox|FxiOS)/(\d+)",
		"Chrome" => "(?:CriOS|Chrome)/(\d+)",
		"Safari" => "Version/(\d+).*Safari/",
		"Internet Explorer" => "(?:MSIE |Trident/.*rv:)(\d+)"
	);
	foreach ($browsers as $browser => $pattern) {
		if (!preg_match("#$pattern#", $userAgent, $match)) continue;
		$info["browser"] = $browser;
		$info["version"] = $match[1];
		break;
	}

	$systems = array(
		array("iOS", "iPhone", "iPhone"),
		array("iPadOS", "iPad", "iPad"),
		array("iOS", "iPod", "iPod"),
		array("Android", false, "Android"),
		array("ChromeOS", false, "CrOS"),
		array("Windows", false, "Windows"),
		array("macOS", false, "Macintosh|Mac OS X"),
		array("Linux", false, "Linux")
	);
	foreach ($systems as $system) {
		if (!preg_match("#{$system[2]}#", $userAgent)) continue;
		$info["system"] = $system[0];
		$info["device"] = $system[1];
		break;
	}

	return $info;
}

// Hash a 'remember me' cookie for storing/looking up from logins.
function hashLoginCookie($cookie)
{
	return hash("sha256", (string)$cookie);
}

function validateRememberMe(&$rememberMe)
{
	if (!in_array($rememberMe, array("ask", "always", "never"), true)) $rememberMe = defaultRememberMe();
}

function defaultRememberMe()
{
	global $config;
	$rememberMe = isset($config["rememberMe"]) ? $config["rememberMe"] : "ask";
	if ($rememberMe === true) return "always";
	if ($rememberMe === false) return "never";
	return in_array($rememberMe, array("ask", "always", "never"), true) ? $rememberMe : "ask";
}

// Generate a link to the current page. To get a form to submit to the same page: <form action='curLink()'.
function curLink()
{
	// Remove the base path from the request URI, and return it as the curLink.
	global $curLink, $config;
	$path = parse_url($config["baseURL"]);
	$path = $path["path"];
	$curLink = preg_replace("|^$path|", "", $_SERVER["REQUEST_URI"]);
	return $curLink;
}

// Send a HTTP Location header to redirect to a specific page. (Uses the same argument syntax as makeLink().)
function redirect($return = false)
{
	global $config;
	$args = func_get_args();
	if (!empty($_SESSION["messages"])) startSession();
	header("Location: " . sanitizeForHTTP($config["baseURL"] . call_user_func_array("makeLink", $args)));
	flush(); // Opera sometimes displays a blank "redirection" page if this isn't here. :/
	exit;
}

// Refresh the page by redirect()ing to the curLink() URL.
function refresh()
{
	global $config;
	if (!empty($_SESSION["messages"])) startSession();
	header("Location: " . sanitizeForHTTP($config["baseURL"] . curLink()));
	flush(); // Again, Opera sometimes displays a blank "redirection" page if this isn't here. :/
	exit;
}

// Validate an email field: check it against a regular expression and make sure no validated account is using it.
function validateEmail(&$email, $memberId = false)
{
	global $eso, $config;
	$email = substr($email, 0, 63);
	$others = $memberId ? "memberId!=" . (int)$memberId : "account!='Unvalidated'";
	if (!preg_match("/^[A-Z0-9._%-+.-]+@[A-Z0-9.-]+\.[A-Z]{2,4}$/i", $email)) return "invalidEmail";
	elseif ($eso->db->numRows($eso->db->query("SELECT 1 FROM {$config["tablePrefix"]}members WHERE email='" . $eso->db->escape($email) . "' AND $others"))) return "emailTaken";
}

// Validate the name field: make sure it's not reserved, is long enough, doesn't contain invalid characters, and is not already taken by another member.
function validateName(&$name, $memberId = false)
{
	global $eso, $config;
	$reservedNames = $config["reservedNames"];

	if (!empty($eso)) $eso->callHook("beforeValidateName", array(&$name));

	// Make sure the name isn't a reserved word.
	if (in_array(strtolower($name), $reservedNames)) return "nameTaken";

	// Make sure the name is not too small or large.
	if (extension_loaded("mbstring")) $length = mb_strlen($name, "UTF-8");
	else $length = strlen($name);
	if ($length < 3 or $length > 20) return "nameEmpty";

	// It can't be empty either!
	if (!strlen($name)) return "nameEmpty";
	if (is_numeric($name) && (int)$name === 0) return "nameEmpty";

	// If we're not allowing weird characters, match anything outside of the non-extended ASCII alphabet.
	if (empty($config["nonAsciiCharacters"])) {
		if (preg_match("/[^[:print:]]/", $name)) return "invalidCharacters";
	}
	
	$others = $memberId ? "memberId!=" . (int)$memberId : "account!='Unvalidated'";
	if (@$eso->db->result($eso->db->query("SELECT 1 FROM {$config["tablePrefix"]}members WHERE name='" . $eso->db->escape($name) . "' AND $others"), 0))
		return "nameTaken";
}

// Validate a password field: make sure it's not too long, then encrypt it with a salt.
function validatePassword(&$password)
{
	global $config;
	if (strlen($password) < $config["minPasswordLength"]) return "passwordTooShort";
//	$hash = md5($salt . $password);
//	return $hash;
}

// Work out the relative difference between the current time and a given timestamp.
// Returns a human-friendly string, ex. '1 hour ago', or for a time that's yet to come, ex. '4 weeks from now'.
function relativeTime($then)
{
	global $language;
	
	// If there is no $then, we can only assume that whatever it is never happened...
	if (!$then) return $language["Never"];
	
	// Work out how many seconds it has been since/until $then.
	$ago = time() - $then;
	
	// If $then happened less than 1 second ago (or is yet to happen,) say "Just now".
	if ($ago < 1 and $ago > -60) return $language["Just now"];
	$suffix = $ago < 0 ? " from now" : " ago";
	$ago = abs($ago);

	// 31536000 seconds = 1 year
	if ($ago >= 31536000) {
		$years = floor($ago / 31536000);
		return sprintf($language[($years == 1 ? "year" : "years") . $suffix], $years);
	}
	// 2626560 seconds = 1 month
	elseif ($ago >= 2626560) {
		$months = floor($ago / 2626560);
		return sprintf($language[($months == 1 ? "month" : "months") . $suffix], $months);
	}
	// 604800 seconds = 1 week
	elseif ($ago >= 604800) {
		$weeks = floor($ago / 604800);
		return sprintf($language[($weeks == 1 ? "week" : "weeks") . $suffix], $weeks);
	}
	// 86400 seconds = 1 day
	elseif ($ago >= 86400) {
		$days = floor($ago / 86400);
		return sprintf($language[($days == 1 ? "day" : "days") . $suffix], $days);
	}
	// 3600 seconds = 1 hour
	elseif ($ago >= 3600) {
		$hours = floor($ago / 3600);
		return sprintf($language[($hours == 1 ? "hour" : "hours") . $suffix], $hours);
	}
	// 60 seconds = 1 minute
	elseif ($ago >= 60) {
		$minutes = floor($ago / 60);
		return sprintf($language[($minutes == 1 ? "minute" : "minutes") . $suffix], $minutes);
	}
	// 1 second = 1 second. Duh.
	elseif ($ago >= 1) {
		$seconds = floor($ago / 1);
		return sprintf($language[($seconds == 1 ? "second" : "seconds") . $suffix], $seconds);
	}
}

// Minify a JavaScript string using JSMin.
function minifyJS($js)
{
	require_once PATH_LIBRARY."/vendor/jsmin.php";
	return \JSMin\JSMin::minify($js);
}

// Send an email with proper headers.
function sendEmail($to, $subject, $body)
{
	global $config, $language, $eso;
	if (empty($config["sendEmail"])) return false;
	if (!preg_match("/^[A-Z0-9._%-+]+@[A-Z0-9.-]+.[A-Z]{2,4}$/i", $to)) return false;

	try {
		require_once(PATH_LIBRARY.'/vendor/Exception.php');
		require_once(PATH_LIBRARY.'/vendor/PHPMailer.php');
		require_once(PATH_LIBRARY.'/vendor/SMTP.php');
		$mail = new PHPMailer\PHPMailer\PHPMailer(true);

		if (isset($eso) and ($return = $eso->callHook("sendEmail", array(&$to, &$subject, &$body), true)) !== null)
			return $return;

		if ($config["smtpAuth"]) {
			$mail->isSMTP();
			$mail->SMTPAuth = true;
			$mail->SMTPSecure = $config["SMTP"]["auth"];
			if ($config["smtpHost"]) $mail->Host = $config["smtpHost"];
			if ($config["smtpPort"]) $mail->Port = $config["smtpPort"];
			if ($config["smtpUser"]) $mail->Username = $config["smtpUser"];
			if ($config["smtpPass"]) $mail->Password = $config["smtpPass"];
		}
		$mail->CharSet = 'UTF-8';
		$mail->isHTML(true);
		$mail->addAddress($to);
		$mail->setFrom($config["emailFrom"], sanitizeForHTTP($config["forumTitle"]));
		$mail->Subject = sanitizeForHTTP(desanitize($subject));
		$mail->AltBody = strip_tags($body);
		$mail->Body = $body;
		$mail->Encoding = 'quoted-printable';

		return $mail->send();
	} catch (PHPMailer\PHPMailer\Exception $e) {
		return false;
	} catch (Exception $e) {
		return false;
	}
}

// Return a list of files and their contents from a zip file.
function unzip($filename)
{
	$files = array();
	$handle = fopen($filename, "rb");
	if (!$handle) return false;

	$size = filesize($filename);
	// Error checking.
	if ($size < 22) {fclose($handle); return false;}
	// Scan backwards through the last ~64 KiB for the 0x06054b50 signature.
	$scanLen = min($size, 22 + 0xFFFF);
	@fseek($handle, $size - $scanLen);
	$tail = fread($handle, $scanLen);
	$eocdPos = strrpos($tail, "\x50\x4b\x05\x06");
	if ($eocdPos === false) {fclose($handle); return false;}
	@fseek($handle, $size - $scanLen + $eocdPos + 4);

	// Extract the central directory information.
	$centralDir = unpack("vdisk/vdiskStart/vdiskEntries/ventries/Vsize/Voffset/vcommentSize", fread($handle, 18));
	$pos = $centralDir["offset"];

	// Loop through each entry in the zip file.
	for ($i = 0; $i < $centralDir["entries"]; $i++) {
		
		// Read next central directory structure header.
		@rewind($handle);
		@fseek($handle, $pos + 4);
		$header = unpack("vversion/vversionExtracted/vflag/vcompression/vmtime/vmdate/Vcrc/VcompressedSize/Vsize/vfilenameLen/vextraLen/vcommentLen/vdisk/vinternal/Vexternal/Voffset", fread($handle, 42));
		
		// Get the filename.
		$header["filename"] = $header["filenameLen"] ? fread($handle, $header["filenameLen"]) : "";
		
		// Save the position.
		$pos = ftell($handle) + $header["extraLen"] + $header["commentLen"];

		// Go to the position of the file.
		@rewind($handle);
		@fseek($handle, $header["offset"] + 4);

		// Read the local file header to get the filename length.
		$localHeader = unpack("vversion/vflag/vcompression/vmtime/vmdate/Vcrc/VcompressedSize/Vsize/vfilenameLen/vextraLen", fread($handle, 26));

		// Get the filename.
		$localHeader["filename"] = fread($handle, $localHeader["filenameLen"]);
		// Skip the extra bit.
		if ($localHeader["extraLen"] > 0) fread($handle, $localHeader["extraLen"]);
		
		// Extract the file (if it's not a folder.)
		$directory = substr($header["filename"], -1) == "/";
		if (!$directory and $header["compressedSize"] > 0) {
			if ($header["compression"] == 0) $content = fread($handle, $header["compressedSize"]);
			else $content = gzinflate(fread($handle, $header["compressedSize"]));
	    } else $content = "";
		
		// Add to the files array.
		$files[] = array(
			"name" => $header["filename"],
			"size" => $header["size"],
			"directory" => $directory,
			"content" => !$directory ? $content : false
		);
		
	}

	fclose($handle);
	
	// Return an array of files that were extracted.
	return $files;
}

// Add an element to an array after a specifed a position.
// ex. $test = array(0 => "test", 3 => "asdf")
// addToArray($test, "foo", 2) : array(0 => "test", 2 => "foo", 3 => "asdf")
// addToArray($test, "foo", 3) : array(0 => "test", 3 => "asdf", 4 => "foo")
function addToArray(&$array, $add, $position = false)
{
	// If no position is specified, add it to the end and return the key
	if ($position === false) {
		$array[] = $add;
		end($array);
		ksort($array);
		return key($array);
	}
	// Else, until we can get ahold of a position (starting from the specified one), keep on going!
	do {
		if (isset($array[$position])) {
			$position++;
			continue;
		}
		$array[$position] = $add;
		ksort($array);
		return $position;
	} while (true);
}

// Add an element to an array using a string for a key but in a specified position.
// ex. $test = array("foo" => 1, "bar" => 2)
// addToArrayString($test, "test", 3, 0) : array("test" => 3, "foo" => 1, "bar" => 2)
// addToArrayString($test, "test", 3, 2) : array("foo" => 1, "test" => 3, "bar" => 2)
function addToArrayString(&$array, $key, $value, $position = false)
{
	// If we're intending to add it to the end of the array, that's easy.
	$count = count($array) + 1;
	if ($position >= $count or $position === false) {
		$array[$key] = $value;
		return;
	}
	// Otherwise, loop through the array one-by-one, constructing a new array as we go.
	// When we reach $position, add our new element, and then continue adding the elements from the old array.
	$newArray = array();
	for ($i = 0, reset($array); $i < $count; $i++) {
		if ($i == $position) $newArray[$key] = $value;
		else {
			$newArray[key($array)] = current($array);
			next($array);
		}
	}
	// Replace the old array with our new one.
	$array = $newArray;
}

// Convert a PHP variable to text so it can be outputted to a file and included later.
function variableToText($variable, $indent = "")
{
	$text = "";
	
	// If the variable is an array...
	if (is_array($variable)) {
		
		// Loop through the array and check if the keys are all consecutive integers starting from 0.
		// If they are, we can omit the keys.
		$noKeys = true;
		for ($i = 0, reset($variable); $i < count($variable); $i++, next($variable)) {
			if (key($variable) !== $i) {
				$noKeys = false;
				break;
			}
		}
		// Now loop through the array again, this time adding each key/value's string representation to $text.
		$text .= "array(\n";
		foreach ($variable as $k => $v) {
			$text .= $indent;
			if (!$noKeys) $text .= (is_string($k) ? variableToText($k) : $k) . " => ";
			$text .= variableToText($v, "$indent\t") . ",\n";
		}
		$text = rtrim($text, ",\n") . "\n" . substr($indent, 1) . ")";
	}
	
	// If the variable is of another type, add its appropriate text representation.
	elseif (is_string($variable)) $text .= "\"" . addcslashes($variable, "\\\"\$") . "\"";
	elseif (is_bool($variable)) $text .= $variable ? "true" : "false";
	elseif (is_null($variable)) $text .= "null";
	elseif (!is_object($variable) and !is_resource($variable)) $text .= $variable;
	return $text;
}

// Write a standard config.php file containing an array.
function writeConfigFile($file, $variable, $settings)
{
	return writeFile($file, "<?php\n$variable = " . variableToText($settings, "\t") . ";\n?>");
}

// A shorthand version of fopen/fwrite/fclose. Returns false if the file can't be opened for writing;
// failed/partial write leaves the original file untouched (write to temp, then rename).
function writeFile($file, $contents)
{
	$temp = $file . ".tmp." . getmypid();
	if (($handle = @fopen($temp, "w")) === false) return false;
	if (fwrite($handle, $contents) === false || !fflush($handle)) {
		fclose($handle);
		@unlink($temp);
		return false;
	}
	fclose($handle);
	if (!@rename($temp, $file)) {
		@unlink($temp);
		return false;
	}
	if (function_exists("opcache_invalidate")) @opcache_invalidate($file, true);
	return true;
}

// Lock the forum, so that installs, upgrades and config changes can't overlap. The lock lasts until the returned handle is
// closed or PHP finishes. Unless $wait is true, returns false if something else has the lock.
function lockForum($wait = false)
{
	$file = PATH_CONFIG . "/.lock";
	if (!($handle = @fopen($file, "c")) and !($handle = @fopen($file, "r"))) return false;
	return flock($handle, $wait ? LOCK_EX : LOCK_EX | LOCK_NB) ? $handle : false;
}

// Is the database waiting to be upgraded to this version of the code?
function upgradePending()
{
	global $versions;
	return @$versions["eso"] != ESO_VERSION or @$versions["schema"] != ESO_VERSION;
}

// Work out whether a directory and everything in it can be deleted.
function canDeleteDir($dir)
{
	if (!is_writable(dirname($dir)) or !is_writable($dir)) return false;
	try {
		$items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
		foreach ($items as $item) {
			if ($item->isDir() and !$item->isLink() and !$item->isWritable()) return false;
		}
	} catch (Exception $e) {
		return false;
	}
	return true;
}

// Safely delete a directory and everything in it.  Returns true if the directory was deleted.
function deleteDir($dir)
{
	if (is_link($dir) or !is_dir($dir) or !canDeleteDir($dir)) return false;

	$hidden = dirname($dir) . "/." . basename($dir) . "-" . bin2hex(random_bytes(8));
	if (!@rename($dir, $hidden)) return false;

	$deleted = true;
	try {
		$items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($hidden, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
		foreach ($items as $item) {
			$deleted = ($item->isDir() and !$item->isLink()) ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
			if (!$deleted) break;
		}
	} catch (Exception $e) {
		$deleted = false;
	}
	if ($deleted and @rmdir($hidden)) return true;
	@rename($hidden, $dir);
	return false;
}

// Change settings in config.php. A setting that's null is removed, so that its default applies again.
function updateConfig($settings)
{
	include PATH_CONFIG . "/config.php";
	foreach ($settings as $k => $v) {
		if ($v === null) unset($config[$k]);
		else $config[$k] = $v;
	}
	return writeConfigFile(PATH_CONFIG . "/config.php", '$config', $config);
}

// Make sure that a folder exists and is writeable. If it's private, stop Apache from serving its files.
function prepareFolder($path, $private = false)
{
	if ((!is_dir($path) and !@mkdir($path)) or (!is_writable($path) and !@chmod($path, 0777))) return false;
	if ($private and !file_exists("$path/.htaccess")) writeFile("$path/.htaccess", "# Generated by esoBB (https://geteso.org)
<IfModule mod_authz_core.c>
Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
Deny from all
</IfModule>
");
	return true;
}

// Attempt to rename and then delete the install directory (unless other forums might be sharing it).
function removeInstall()
{
	if (!INSTANCE_MODE) deleteDir(PATH_ROOT."/install");
}

// Validate a remote URL to prevent SSRF attacks.
// Returns the validated URL if safe, or false if unsafe.
function validateRemoteUrl($url)
{
	// Decode HTML entities and normalize spaces
	$url = str_replace(" ", "%20", html_entity_decode($url));
	
	// Validate URL format
	if (!filter_var($url, FILTER_VALIDATE_URL)) return false;
	
	// Parse the URL to check scheme and host
	$parsed = parse_url($url);
	if (!$parsed || !isset($parsed["scheme"]) || !isset($parsed["host"])) return false;
	
	// Only allow http:// and https:// schemes
	$allowedSchemes = array("http", "https");
	if (!in_array(strtolower($parsed["scheme"]), $allowedSchemes)) return false;
	
	// Block file://, ftp://, and other non-HTTP schemes (extra check)
	if (preg_match("/^(file|ftp|gopher|ldap|ldaps|php|data):/i", $url)) return false;
	
	$host = $parsed["host"];
	
	// Resolve hostname to IP to check for internal addresses
	$ip = @gethostbyname($host);
	
	// Block if hostname resolution failed or returned the hostname itself (likely invalid)
	if ($ip === $host && !filter_var($host, FILTER_VALIDATE_IP)) return false;
	
	// Convert to long for comparison
	$ipLong = ip2long($ip);
	if ($ipLong === false) return false;
	
	// Block private/internal IP ranges:
	// 10.0.0.0/8, 172.16.0.0/12, 192.168.0.0/16, 127.0.0.0/8, 169.254.0.0/16, ::1
	$privateRanges = array(
		array(ip2long("10.0.0.0"), ip2long("10.255.255.255")),
		array(ip2long("172.16.0.0"), ip2long("172.31.255.255")),
		array(ip2long("192.168.0.0"), ip2long("192.168.255.255")),
		array(ip2long("127.0.0.0"), ip2long("127.255.255.255")),
		array(ip2long("169.254.0.0"), ip2long("169.254.255.255"))
	);
	
	foreach ($privateRanges as $range) {
		if ($ipLong >= $range[0] && $ipLong <= $range[1]) return false;
	}
	
	// Block IPv6 localhost (simplified check - full IPv6 validation would be more complex)
	if (strpos($host, "::1") !== false || strtolower($host) === "localhost") return false;
	
	// Block 0.0.0.0
	if ($ipLong === 0) return false;
	
	return $url;
}

function floodControlWait($action, $rateLimit, $memberId = null, $window = 60)
{
	global $eso, $config;
	if ($rateLimit <= 0) return 0;

	$since = time() - $window;
	if ($memberId) $row = $eso->db->fetchRowPrepared("SELECT COUNT(*), MIN(time) FROM {$config["tablePrefix"]}actions WHERE action=? AND memberId=? AND time>?", "sii", $action, (int)$memberId, $since);
	else $row = $eso->db->fetchRowPrepared("SELECT COUNT(*), MIN(time) FROM {$config["tablePrefix"]}actions WHERE action=? AND memberId IS NULL AND ip=? AND time>?", "sii", $action, cookieIp(), $since);

	if (!$row or $row[0] < $rateLimit) return 0;
	return max(1, $row[1] - $since);
}

function recordFloodControl($action, $memberId = null, $window = 60)
{
	global $eso, $config;
	$time = time();
	$eso->db->queryPrepared("INSERT INTO {$config["tablePrefix"]}actions (ip, memberId, action, time) VALUES (?, ?, ?, ?)", "iisi", cookieIp(), $memberId ? (int)$memberId : null, $action, $time);
	$eso->db->queryPrepared("DELETE FROM {$config["tablePrefix"]}actions WHERE action=? AND time<?", "si", $action, $time - $window);
}

function clearFloodControl($action, $memberId)
{
	global $eso, $config;
	$eso->db->queryPrepared("DELETE FROM {$config["tablePrefix"]}actions WHERE action=? AND memberId=?", "si", $action, (int)$memberId);
}

function checkFloodControl($action, $rateLimit, $sessionKey, $errorMessage, $memberId = null)
{
	global $eso, $config;
	if ($rateLimit <= 0) return true;

	if ($wait = floodControlWait($action, $rateLimit, $memberId)) {
		$eso->message($errorMessage, true, array($wait));
		return false;
	}

	recordFloodControl($action, $memberId);

	return true;
}

// Set a secure cookie with proper security flags (Secure, HttpOnly, SameSite).
// Handles PHP 7.2.x compatibility for SameSite attribute.
function setSecureCookie($name, $value, $expires, $config)
{
	$path = "/";
	$domain = $config["cookieDomain"] ? $config["cookieDomain"] : "";
	$secure = !empty($config["https"]);
	$httponly = true;
	
	if (PHP_VERSION_ID >= 70300) {
		setcookie($name, sanitizeForHTTP($value), array(
			"expires" => $expires,
			"path" => $path,
			"domain" => $domain,
			"secure" => $secure,
			"httponly" => $httponly,
			"samesite" => "Lax"
		));
	} else {
		// PHP 7.2.x compatibility: set cookie and add SameSite via header
		setcookie($name, sanitizeForHTTP($value), $expires, $path, $domain, $secure, $httponly);
		// Set SameSite attribute manually for PHP 7.2.x
		header("Set-Cookie: $name=" . sanitizeForHTTP($value) . "; Expires=" . gmdate("D, d M Y H:i:s", $expires) . " GMT; Path=$path" . ($domain ? "; Domain=$domain" : "") . ($secure ? "; Secure" : "") . "; HttpOnly; SameSite=Lax", false);
	}
}

// Delete a secure cookie with proper security flags.
// Handles PHP 7.2.x compatibility for SameSite attribute.
function deleteSecureCookie($name, $config)
{
	$expires = -1;
	$path = "/";
	$domain = $config["cookieDomain"] ? $config["cookieDomain"] : "";
	$secure = !empty($config["https"]);
	$httponly = true;
	
	if (PHP_VERSION_ID >= 70300) {
		setcookie($name, "", array(
			"expires" => $expires,
			"path" => $path,
			"domain" => $domain,
			"secure" => $secure,
			"httponly" => $httponly,
			"samesite" => "Lax"
		));
	} else {
		// PHP 7.2.x compatibility
		setcookie($name, "", $expires, $path, $domain, $secure, $httponly);
		header("Set-Cookie: $name=; Expires=" . gmdate("D, d M Y H:i:s", 0) . " GMT; Path=$path" . ($domain ? "; Domain=$domain" : "") . ($secure ? "; Secure" : "") . "; HttpOnly; SameSite=Lax", false);
	}
}

// Hash a password using the configured hashing method (bcrypt or md5).
// Returns the hashed password.
function hashPassword($password, $salt, $config)
{
	if ($config["hashingMethod"] == "bcrypt") {
		return password_hash($password, PASSWORD_DEFAULT);
	} else {
		if ($salt === null) {
			$salt = generateRandomString(32);
		}
		return md5($salt . $password);
	}
}

// Verify a password against a hash using the configured hashing method.
// Returns true if password matches, false otherwise.
function verifyPassword($password, $hash, $salt, $config)
{
	if ($config["hashingMethod"] == "bcrypt") {
		return password_verify($password, $hash);
	} else {
		return $hash === md5($salt . $password);
	}
}

// Start a session if this request doesn't have one yet (see init.php), keeping what's been put in $_SESSION so far.
function startSession()
{
	if (session_status() == PHP_SESSION_ACTIVE) return;
	$data = $_SESSION;
	session_start();
	$_SESSION = $data;
}

// Regenerate the session token.
function regenerateToken()
{
	if (session_status() == PHP_SESSION_ACTIVE) session_regenerate_id(true);
	// Generate a cryptographically secure token using random_bytes (32 hex characters = 128 bits entropy)
	$_SESSION["token"] = bin2hex(random_bytes(16));
	$_SESSION["userAgent"] = md5($_SERVER["HTTP_USER_AGENT"]);
	// Update IP address to match current request to prevent session validation issues
	$_SESSION["ip"] = $_SERVER["REMOTE_ADDR"];
}

?>
