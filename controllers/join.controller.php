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
 * Join controller: handles the 'join this forum' page. Defines form
 * data, validates it, adds the member to the database, and handles the
 * link from the verification email.
 */
class join extends Controller {

var $view = "join.view.php";

// Initialize: define the form contents, and check to see if form data was submitted.
function init()
{
	global $language, $config;

	// Set the title.
	$this->title = $language["Join this forum"];

	// Only respond to requests for verification emails if the forum sends email.
	if (!empty($config["sendEmail"]) && isset($_GET["q2"])) {
		
		startSession();
		
		// If the user is requesting that we resend their verification email...
		if ($_GET["q2"] == "sendVerification") {
			$memberId = (int)@$_GET["q3"];
			// Generate cryptographically secure random string for verification hash
			$rand = bin2hex(random_bytes(16));
			$userId = $this->eso->user ? (int)$this->eso->user["memberId"] : 0;
			// Limit how often verification emails can be sent, since anyone can ask for one.
			if (checkFloodControl("verificationEmail", $config["registrationsPerMinute"], "verificationEmails", "waitToSendEmail", $userId ?: null)) {
				$row = $this->eso->db->fetchRowPrepared("SELECT email, name, account FROM {$config["tablePrefix"]}members WHERE memberId=? AND emailVerified!=1 AND (account='Unvalidated' OR memberId=?)", "ii", $memberId, $userId);
				if ($row) {
					list($email, $name, $account) = $row;
					if ($this->eso->db->queryPrepared("UPDATE {$config["tablePrefix"]}members SET resetPassword=? WHERE memberId=?", "si", $rand, $memberId)) {
						$this->sendVerificationEmail($email, $name, $memberId . $rand, $account);
					}
				}
				$this->eso->message(($row and $account != "Unvalidated") ? "verificationEmailSent" : "verifyEmail", false);
			}
		// Otherwise, if there's a verification hash in the URL, attempt to verify the user.
		} else $this->validateMember($_GET["q2"]);
		// Make sure to redirect any requests from logged in users back to 'My settings'.
		if ($this->eso->user) redirect("settings");
		else redirect("");
		return;

	// If we're already logged in, go to 'My settings'.
	} elseif ($this->eso->user) redirect("settings");

	// If registration is disabled, kick them out.
	elseif (empty($config["registrationOpen"])) {
		$this->eso->message("registrationClosed");
		redirect("");
	}
	
	// Define the elements in the join form.
	$this->form = array(
		
		"accountInformation" => array(
			"legend" => $language["Account information"],
			100 => array(
				"id" => "name",
				"html" => @"<label>{$language["Username"]}</label> <input id='name' name='join[name]' type='text' class='text' autocomplete='username' value='{$_POST["join"]["name"]}' maxlength='16' tabindex='100'/>",
				"validate" => "validateName",
				"required" => true,
				"databaseField" => "name",
				"ajax" => true
			),
			200 => array(
				"id" => "email",
				"html" => @"<label>{$language["Email"]}</label> <input id='email' name='join[email]' type='text' class='text' autocomplete='email' value='{$_POST["join"]["email"]}' maxlength='63' tabindex='200'/>",
				"validate" => "validateEmail",
				"required" => true,
				"databaseField" => "email",
				"message" => "emailInfo",
				"ajax" => true
			),
			300 => array(
				"id" => "password",
				"html" => @"<label>{$language["Password"]}</label> <input id='password' name='join[password]' type='password' class='text' autocomplete='new-password' value='{$_POST["join"]["password"]}' tabindex='300'/>",
				"validate" => "validatePassword",
				"required" => true,
				"databaseField" => "password",
				"message" => "passwordInfo",
				"ajax" => true
			),
			400 => array(
				"id" => "confirm",
				"html" => @"<label>{$language["Confirm password"]}</label> <input id='confirm' name='join[confirm]' type='password' class='text' autocomplete='new-password' value='{$_POST["join"]["confirm"]}' tabindex='400'/>",
				"required" => true,
				"validate" => array($this, "validateConfirmPassword"),
				"ajax" => true
			)
		)
		
	);
	
	$this->callHook("init");
	
	// Make an array of just fields (without the enclosing fieldsets) for easy access.
	$this->fields = array();
	foreach ($this->form as $k => $fieldset) {
		if (!is_array($fieldset)) continue;
		foreach ($fieldset as $j => $field) {
			if (!is_array($field)) continue;
			$this->fields[$field["id"]] =& $this->form[$k][$j];
		}
	}
	
	// If the form has been submitted, validate it and add the member into the database.
	if (isset($_POST["join"]) and $this->addMember()) {
		if (!empty($config["sendEmail"]) && !empty($config["requireEmailApproval"])) {
			$this->eso->message("verifyEmail", false);
			redirect("");
		} elseif (!empty($config["requireManualApproval"])) {
			$this->eso->message("waitForApproval", false);
			redirect("");
		} else {
			$this->eso->login($_POST["join"]["name"], $_POST["join"]["password"], false);
			redirect("");
		}
	}
}

// Run AJAX actions.
function ajax()
{
	if ($return = $this->callHook("ajax", null, true)) return $return;
	
	switch ($_POST["action"]) {
		
		// Validate a form field.
		case "validate":
			if ($msg = @call_user_func_array($this->fields[$_POST["field"]]["validate"], array(&$_POST["value"])))
				return array("validated" => false, "message" => $this->eso->htmlMessage($msg));
			else return array("validated" => true, "message" => "");
	}
}

// Validate the form and add the member to the database.
function addMember()
{
	global $config;
	
	// Loop through the form fields and validate them.
	$validationError = false;
	foreach ($this->fields as $k => $field) {
		if (!is_array($field)) continue;
		$this->fields[$k]["input"] = @$_POST["join"][$field["id"]];
		
		// If this field is required, or if data has been entered (regardless of whether it's required), validate it
		// using the field's validation callback function.
		if ((!empty($field["required"]) or $this->fields[$k]["input"]) and !empty($field["validate"])
			and ($msg = @call_user_func_array($field["validate"], array(&$this->fields[$k]["input"])))) {
			
			// If there was a validation error, set the field's message.
			$validationError = true;
			$this->fields[$k]["message"] = $msg;
			$this->fields[$k]["error"] = true;
			
		} else $this->fields[$k]["success"] = true;
	}
	
	$this->callHook("validateForm", array(&$validationError));
	
	// If there was a validation error, don't continue.
	if ($validationError) return false;

	// If registration has been disabled, there's no need to go any further.
	if (($error = $this->canJoin()) !== true) return false;

	// If we're counting registrations per minute, impose some flood control measures.
	if (!checkFloodControl("join", $config["registrationsPerMinute"], "registrations", "waitToJoin", null)) return false;
	
	// Construct the data to insert the member into the database.
	// Loop through the form fields and use their "databaseField" and "input" attributes.
	$insertData = array();
	foreach ($this->fields as $field) {
		if (!is_array($field)) continue;
		if (!empty($field["databaseField"])) $insertData[$field["databaseField"]] = !empty($field["checkbox"])
			? ($field["input"] ? 1 : 0)
			: "'{$field["input"]}'";
	}
	
	// If neither manual approval nor email approval is required, validate the member.
	// Otherwise, leave the member as unvalidated (default behavior).
	if (empty($config["requireManualApproval"]) and (empty($config["sendEmail"]) or empty($config["requireEmailApproval"]))) {
		$insertData["account"] = "'Member'";
	}

	// We also need to generate a hash and salt and add them to the query.
	$salt = $config["hashingMethod"] == "bcrypt" ? "" : generateRandomString(32);
	$hash = hashPassword($_POST["join"]["password"], $salt ?: null, $config);
	$insertData["password"] = "'$hash'";
	$insertData["salt"] = $salt ? "'$salt'" : "''";

	// Add a few extra fields to the query.
	$insertData["color"] = "FLOOR(1 + (RAND() * {$this->eso->skin->numberOfColors}))";
	$insertData["language"] = "'" . $this->eso->db->escape($config["language"]) . "'";
	$insertData["avatarAlignment"] = "'{$_SESSION["avatarAlignment"]}'";
	$insertData["showOnline"] = $config["showOnline"] ? 1 : 0;
	$insertData["emailOnPrivateAdd"] = $config["emailPrivateAdd"] ? 1 : 0;
	$insertData["emailOnStar"] = $config["emailStarReply"] ? 1 : 0;
	$insertData["rememberMe"] = "'" . defaultRememberMe() . "'";
	$insertData["rememberHidePosts"] = $config["rememberHidePosts"] ? 1 : 0;
	$insertData["pageScroll"] = "'" . $this->eso->pageScroll() . "'";

	$this->callHook("beforeAddMember", array(&$insertData));
	
	// Build prepared statement parameters
	$fields = array();
	$placeholders = array();
	$values = array();
	$types = "";
	
	foreach ($insertData as $field => $value) {
		$fields[] = $field;
		if ($field == "color") {
			// Color is a SQL expression, embed directly
			$placeholders[] = $value;
		} else {
			// Remove quotes and escape, will be bound as parameter
			$cleanValue = trim($value, "'");
			$placeholders[] = "?";
			$values[] = $cleanValue;
			// Determine type
			if (is_numeric($cleanValue) && $cleanValue == (int)$cleanValue) {
				$types .= "i";
			} else {
				$types .= "s";
			}
		}
	}
	
	// Construct the REPLACE query
	$fieldsList = implode(", ", $fields);
	$placeholdersList = implode(", ", $placeholders);
	$query = "REPLACE INTO {$config["tablePrefix"]}members ($fieldsList) VALUES ($placeholdersList)";
	
	// Execute the query using prepared statement
	if (!empty($values)) {
		$stmt = $this->eso->db->prepare($query);
		if ($stmt) {
			$stmt->bindParams($types, ...$values);
			$stmt->execute();
			$memberId = $this->eso->db->lastInsertId();
		} else {
			return false;
		}
	} else {
		// No parameters to bind (shouldn't happen, but handle it)
		$this->eso->db->query($query);
		$memberId = $this->eso->db->lastInsertId();
	}
	
	$this->callHook("afterAddMember", array($memberId));
	
	// Email the member with a verification link so that they can verify their account.
	if (!empty($config["sendEmail"])) {
		// Update their record in the database with a special password reset hash.
		// Generate cryptographically secure random string for verification hash
		$rand = bin2hex(random_bytes(16));
		$this->eso->db->queryPrepared("UPDATE {$config["tablePrefix"]}members SET resetPassword=? WHERE memberId=?", "si", $rand, $memberId);
		$this->sendVerificationEmail($_POST["join"]["email"], $_POST["join"]["name"], $memberId . $rand, isset($insertData["account"]) ? "Member" : "Unvalidated");
	}
	
	return true;
}

// To join, registration must be open.
function canJoin() {
	global $config;
	if (empty($config["registrationOpen"])) return "registrationClosed";
	return true;
}

// Send a verification email.
function sendVerificationEmail($email, $name, $verifyHash, $account = "Unvalidated")
{
	global $language, $config;
	$text = ($account == "Unvalidated" and !empty($config["requireEmailApproval"])) ? $language["emails"]["join"] : $language["emails"]["confirmEmail"];
	sendEmail($email, sprintf($text["subject"], $name), sprintf($text["body"], $name, $config["forumTitle"], $config["baseURL"] . makeLink("join", $verifyHash)));
}

// Validate a member with the provided validation hash.
function validateMember($hash)
{
	global $config;
	
	// Split the hash into the member ID and password.
	$memberId = (int)substr($hash, 0, strlen($hash) - 32);
	$resetPassword = substr($hash, -32);
	
	// See if there is a member with this ID and password hash whose email address hasn't been verified. If there is,
	// verify it and log them in.
	$row = $this->eso->db->fetchAssocPrepared("SELECT name, password, account FROM {$config["tablePrefix"]}members WHERE memberId=? AND resetPassword=? AND emailVerified!=1", "is", $memberId, $resetPassword);
	if ($row) {
		$name = $row["name"];
		$password = $row["password"];
		if ($row["account"] == "Unvalidated" and empty($config["requireManualApproval"])) {
			$this->eso->db->queryPrepared("UPDATE {$config["tablePrefix"]}members SET account='Member', emailVerified=1 WHERE memberId=?", "i", $memberId);
		} else {
			$this->eso->db->queryPrepared("UPDATE {$config["tablePrefix"]}members SET emailVerified=1 WHERE memberId=?", "i", $memberId);
		}
		$this->eso->login($name, false, $password);
		if ($row["account"] != "Unvalidated") $this->eso->message("emailAddressVerified", false);
		elseif (empty($config["requireManualApproval"])) {
			$account = $this->eso->db->fetchOne("SELECT account FROM {$config["tablePrefix"]}members WHERE memberId=?", "i", $memberId);
			if ($account == "Member") $this->eso->message("accountValidated", false);
		}
	}
}

// Add an element to the page's form.
function addToForm($fieldset, $field, $position = false)
{
	return addToArray($this->form[$fieldset], $field, $position);
}

// Add a fieldset to the form.
function addFieldset($fieldset, $legend, $position = false)
{
	return addToArrayString($this->form, $fieldset, array("legend" => $legend), $position);
}

// Validate the confirm password field (see if it matches the password field.)
function validateConfirmPassword($password)
{
	if ($password != (defined("AJAX_REQUEST") ? $_POST["password"] : $_POST["join"]["password"]))
		return "passwordsDontMatch";
}
	
}

?>
